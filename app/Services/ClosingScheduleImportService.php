<?php

namespace App\Services;

use App\Models\ClosingActivity;
use App\Models\ClosingArea;
use App\Models\ClosingDeadline;
use App\Models\ClosingField;
use App\Models\ClosingResponsible;
use App\Models\ClosingSchedule;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Importa la hoja "CRONOGRAMA {año}" del Excel de cierre contable.
 *
 * Casos contemplados (todos presentes en el archivo real):
 *  - Solo se lee la hoja visible del cronograma: las hojas históricas u ocultas se ignoran.
 *  - Varias personas en la columna "Responsable" ("/", ",", "y", "-").
 *  - Celdas vacías (sin vencimiento) y "N/A" (no aplica, sin alertas).
 *  - Comentarios de celda (horarios, instrucciones) → observaciones del vencimiento.
 *  - Fórmulas (=+D17, =D27+5): se guarda el valor calculado y la fórmula de origen.
 *  - Fechas de otro mes o año que el período de la columna: se conservan y se marcan para revisión.
 *  - Filas combinadas con una segunda línea de fechas (p. ej. dos cortes de radicación).
 *  - Títulos de sección ("ANEXOS PARA IMPUESTOS") y notas al pie del archivo.
 *
 * Reimportar el mismo archivo actualiza las actividades existentes en lugar de duplicarlas
 * y conserva el estado (completado, en proceso) de los vencimientos.
 */
class ClosingScheduleImportService
{
    private const MONTH_ALIASES = [
        'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6,
        'julio' => 7, 'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10,
        'noviembre' => 11, 'diciembre' => 12,
    ];

    private const NOT_APPLICABLE_VALUES = ['n/a', 'na', 'n.a', 'n.a.', 'no aplica', 'n / a'];

    /**
     * Lee el archivo sin guardar nada.
     *
     * @return array{year:int, sheet:string, ignored_sheets:array<int,string>, activities:array<int,array>, notes:array<int,string>, warnings:array<int,string>, errors:array<int,string>}
     */
    public function parse(string $path, ?int $year = null): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $spreadsheet = $reader->load($path);

        try {
            [$sheet, $ignored] = $this->pickSheet($spreadsheet->getAllSheets());
            $year ??= $this->detectYear($sheet) ?? (int) now()->year;

            [$headerRow, $columns] = $this->detectHeader($sheet);

            $warnings = [];
            $errors = [];
            $notes = [];
            $activities = [];
            [$mergedParents, $continuationRows] = $this->mergedInfo($sheet, $columns);
            $comments = $sheet->getComments();
            $section = null;
            $highestRow = $sheet->getHighestDataRow();
            $continuationCount = [];

            for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
                $area = $this->textAt($sheet, $columns['area'], $row, $mergedParents);
                $responsibles = $columns['responsable'] ? $this->textAt($sheet, $columns['responsable'], $row, $mergedParents) : '';
                $concept = $this->textAt($sheet, $columns['concepto'], $row, $mergedParents);

                $months = [];
                foreach ($columns['meses'] as $month => $column) {
                    $coordinate = $column . $row;
                    $parsed = $this->parseDeadlineCell($sheet->getCell($coordinate), $month, $year);

                    if (isset($comments[$coordinate])) {
                        $text = $comments[$coordinate]->getText()->getPlainText();
                        // Archivos exportados antes: la segunda fecha venía en el comentario.
                        $parsed['fecha_2'] ??= $parsed['tipo'] === 'fecha' ? $this->secondDateFromComment($text) : null;
                        $parsed['observaciones'] = $this->commentText($text);
                    }

                    if ($parsed['tipo'] !== 'vacio' || ! empty($parsed['observaciones'])) {
                        $months[$month] = $parsed;
                    }
                }

                if ($area === '' && $responsibles === '' && $concept === '' && empty($months)) {
                    continue;
                }

                // Fila de texto sin fechas: título de sección o nota del archivo.
                if (empty($months) && ($responsibles === '' || $concept === '')) {
                    $text = trim(implode(' ', array_filter([$area, $responsibles, $concept])));

                    if ($area !== '' && $responsibles === '' && $concept === '' && ! str_starts_with($area, '*') && mb_strlen($area) <= 80) {
                        $section = Str::upper($area);
                    } else {
                        $notes[] = $text;
                        $warnings[] = "Fila {$row}: nota del archivo guardada en las observaciones del cronograma (\"" . Str::limit($text, 70) . '").';
                    }

                    continue;
                }

                $review = [];
                $conceptValue = $concept;

                if (isset($continuationRows[$row])) {
                    // Segunda línea de fechas de una actividad combinada: se registra como un corte adicional.
                    $parentRow = $continuationRows[$row];
                    $continuationCount[$parentRow] = ($continuationCount[$parentRow] ?? 1) + 1;
                    $conceptValue = "{$concept} ({$continuationCount[$parentRow]}.º corte)";
                    $warnings[] = "Fila {$row}: segunda línea de fechas de la actividad de la fila {$parentRow} (celdas combinadas); se importó como \"{$conceptValue}\".";
                }

                if ($conceptValue === '' || $this->isNotApplicable($conceptValue)) {
                    $conceptValue = $area !== '' ? $area : ($responsibles !== '' ? $responsibles : "Actividad fila {$row}");
                    $review[] = 'El concepto está vacío o como N/A en el Excel; se usó el texto del área.';
                }

                if ($area === '') {
                    $review[] = 'El área está vacía en el Excel.';
                }

                if (mb_strlen($area) > 200) {
                    $errors[] = "Fila {$row}: el área supera 200 caracteres; la fila no se importó.";
                    continue;
                }

                if (mb_strlen($conceptValue) > 2000) {
                    $conceptValue = mb_substr($conceptValue, 0, 2000);
                    $warnings[] = "Fila {$row}: el concepto se recortó a 2000 caracteres.";
                }

                foreach ($months as $month => $data) {
                    if ($data['tipo'] === 'texto') {
                        $warnings[] = "Fila {$row}, " . ClosingDeadline::MONTHS[$month] . ": el valor \"{$data['texto']}\" no es una fecha; se guardó como observación para revisión.";
                    }
                }

                $conceptCell = $mergedParents[$columns['concepto'] . $row] ?? $columns['concepto'] . $row;
                $activityNotes = isset($comments[$conceptCell]) ? $this->commentText($comments[$conceptCell]->getText()->getPlainText()) : '';

                $extra = [];
                foreach ($columns['extra'] as $key => $column) {
                    $value = $this->textAt($sheet, $column, $row, $mergedParents);
                    if ($value !== '') {
                        $extra[$key] = $value;
                    }
                }

                $activities[] = [
                    'fila' => $row,
                    'seccion' => $section,
                    'area' => $area !== '' ? $area : 'Sin área',
                    'responsables_texto' => $responsibles,
                    'responsables' => ClosingResponsible::splitNames($responsibles),
                    'concepto' => $conceptValue,
                    'campos_extra' => $extra,
                    'observaciones' => $activityNotes !== '' ? $activityNotes : null,
                    'requiere_revision' => ! empty($review),
                    'nota_revision' => $review ? implode(' ', $review) : null,
                    'meses' => $months,
                ];
            }

            if (empty($activities)) {
                throw new RuntimeException('No se encontraron actividades para importar en la hoja "' . $sheet->getTitle() . '".');
            }

            return [
                'year' => $year,
                'sheet' => $sheet->getTitle(),
                'ignored_sheets' => $ignored,
                'activities' => $activities,
                'notes' => $notes,
                'warnings' => $warnings,
                'errors' => $errors,
            ];
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * Guarda en la base de datos las actividades leídas.
     *
     * @return array{created:int, updated:int, unchanged:int, deadlines:int, not_applicable:int, empty:int, review:int, new_responsibles:int, responsibles_without_email:array<int,string>, not_in_file:int}
     */
    public function persist(array $parsed, ?int $userId = null): array
    {
        return DB::transaction(function () use ($parsed, $userId): array {
            $schedule = ClosingSchedule::forYear($parsed['year'], $userId);

            if (! empty($parsed['notes'])) {
                $schedule->update(['observaciones' => implode("\n", $parsed['notes']), 'updated_by' => $userId]);
            }

            $existingByKey = $schedule->activities()
                ->with(['area', 'responsibles'])
                ->orderBy('orden')
                ->orderBy('id_actividades_cierre')
                ->get()
                ->groupBy(fn (ClosingActivity $a) => $this->activityKey(
                    $a->seccion,
                    $a->area?->nombre,
                    $a->responsibles->pluck('nombre')->all(),
                    $a->concepto
                ));

            $responsibleIdsBefore = ClosingResponsible::query()->pluck('id_responsables_cierre')->all();
            // Nombres de responsables fusionados o reemplazados en Ajustes se traducen a los vigentes.
            $resolveNames = ClosingResponsible::nameResolver();
            $resolveArea = ClosingArea::nameResolver();
            $stats = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'deadlines' => 0, 'not_applicable' => 0, 'empty' => 0, 'review' => 0];
            $occurrences = [];
            $touched = [];
            $order = 0;

            foreach ($parsed['activities'] as $item) {
                $order++;
                $item['responsables'] = $resolveNames($item['responsables']);
                $item['area'] = $resolveArea($item['area']);
                $key = $this->activityKey($item['seccion'], $item['area'], $item['responsables'], $item['concepto']);
                $occurrence = $occurrences[$key] = ($occurrences[$key] ?? 0) + 1;

                /** @var ClosingActivity|null $activity */
                $activity = $existingByKey->get($key)?->values()->get($occurrence - 1);
                $area = ClosingArea::findOrCreateByName($item['area'], $userId);

                $attributes = [
                    'seccion' => $item['seccion'],
                    'id_areas_cierre' => $area->id_areas_cierre,
                    'concepto' => $item['concepto'],
                    'orden' => $order,
                    'requiere_revision' => $item['requiere_revision'],
                    'nota_revision' => $item['nota_revision'],
                ];

                if (! empty($item['observaciones'])) {
                    $attributes['observaciones'] = $item['observaciones'];
                }

                // La marca de revisión de la actividad solo se quita al editarla en ColvaOne, no al reimportar.
                if ($activity?->requiere_revision && ! $item['requiere_revision']) {
                    unset($attributes['requiere_revision'], $attributes['nota_revision']);
                }

                if ($item['campos_extra']) {
                    $attributes['campos_extra'] = array_merge($activity?->campos_extra ?? [], $item['campos_extra']);
                }

                $isNew = ! $activity;

                if ($isNew) {
                    $activity = $schedule->activities()->create($attributes + [
                        'is_active' => true,
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);
                } else {
                    $activity->fill($attributes);
                }

                $changed = $activity->isDirty();

                if ($changed) {
                    $activity->updated_by = $userId;
                    $activity->save();
                }

                $responsibleIds = collect($item['responsables'])
                    ->map(fn (string $name) => ClosingResponsible::findOrCreateByName($name, $userId)->id_responsables_cierre)
                    ->all();
                $sync = $activity->responsibles()->sync($responsibleIds);
                $changed = $changed || ! empty($sync['attached']) || ! empty($sync['detached']);

                $changed = $this->syncDeadlines($activity, $item['meses'], $userId, $stats) || $changed;
                $touched[] = $activity->id_actividades_cierre;

                if ($item['requiere_revision']) {
                    $stats['review']++;
                }

                if ($isNew) {
                    $stats['created']++;
                } elseif ($changed) {
                    $stats['updated']++;
                } else {
                    $stats['unchanged']++;
                }
            }

            $stats['review'] += ClosingDeadline::query()
                ->whereIn('id_actividades_cierre', $touched)
                ->where('requiere_revision', true)
                ->count();

            $stats['not_in_file'] = $schedule->activities()->whereNotIn('id_actividades_cierre', $touched)->count();
            $stats['new_responsibles'] = ClosingResponsible::query()->whereNotIn('id_responsables_cierre', $responsibleIdsBefore)->count();
            $stats['responsibles_without_email'] = ClosingResponsible::query()
                ->with('user')
                ->active()
                ->whereHas('activities', fn ($q) => $q->where('id_cronogramas_cierre', $schedule->id_cronogramas_cierre))
                ->orderBy('nombre')
                ->get()
                ->filter(fn (ClosingResponsible $r) => $r->alertEmails() === [])
                ->pluck('nombre')
                ->values()
                ->all();

            return $stats;
        });
    }

    /** Crea, actualiza o elimina los vencimientos según las celdas del Excel. Devuelve true si hubo cambios. */
    private function syncDeadlines(ClosingActivity $activity, array $months, ?int $userId, array &$stats): bool
    {
        $existing = $activity->deadlines()->get()->keyBy('mes');
        $changed = false;

        foreach (array_keys(ClosingDeadline::MONTHS) as $month) {
            $data = $months[$month] ?? null;
            /** @var ClosingDeadline|null $deadline */
            $deadline = $existing->get($month);

            if (! $data) {
                $stats['empty']++;

                // Celda vacía en el Excel: se elimina el vencimiento salvo que ya esté cumplido.
                if ($deadline && ! $deadline->isClosed()) {
                    $deadline->delete();
                    $changed = true;
                }

                continue;
            }

            $attributes = [
                'fecha_vencimiento' => $data['fecha'],
                'no_aplica' => $data['tipo'] === 'no_aplica',
                'es_calculada' => $data['es_calculada'],
                'formula_origen' => $data['formula'],
                'requiere_revision' => $data['requiere_revision'],
                'nota_revision' => $data['nota_revision'],
                'es_propuesta' => false,
            ];

            // Sin comentario en el Excel se conservan las observaciones registradas en ColvaOne.
            if (! empty($data['observaciones'])) {
                $attributes['observaciones'] = $data['observaciones'];
            }

            // La celda define las fechas del mes: con una sola fecha se quita la segunda.
            if (ClosingDeadline::secondDateEnabled()) {
                $attributes['fecha_vencimiento_2'] = $data['fecha_2'] ?? null;
            }

            $data['tipo'] === 'no_aplica' ? $stats['not_applicable']++ : $stats['deadlines']++;

            // Un archivo exportado trae valores en lugar de fórmulas: si la fecha no cambió se conserva la referencia.
            if ($deadline && ! $data['es_calculada'] && $deadline->es_calculada
                && $deadline->fecha_vencimiento?->toDateString() === $data['fecha']) {
                unset($attributes['es_calculada'], $attributes['formula_origen']);
            }

            // Una fecha fuera del período que ya fue validada en ColvaOne no vuelve a marcarse para revisión.
            if ($deadline && $data['requiere_revision'] && ! $deadline->requiere_revision && ! $deadline->es_propuesta
                && $data['fecha'] !== null && $deadline->fecha_vencimiento?->toDateString() === $data['fecha']) {
                unset($attributes['requiere_revision'], $attributes['nota_revision']);
            }

            if ($deadline) {
                $deadline->fill($attributes);

                if ($deadline->isDirty()) {
                    $deadline->updated_by = $userId;
                    $deadline->save();
                    $changed = true;
                }
            } else {
                $activity->deadlines()->create($attributes + ['mes' => $month, 'updated_by' => $userId]);
                $changed = true;
            }
        }

        return $changed;
    }

    /**
     * @return array{tipo:string, fecha:?string, texto:?string, es_calculada:bool, formula:?string, requiere_revision:bool, nota_revision:?string, observaciones?:string}
     */
    private function parseDeadlineCell(Cell $cell, int $month, int $year): array
    {
        $result = [
            'tipo' => 'vacio',
            'fecha' => null,
            'texto' => null,
            'es_calculada' => false,
            'formula' => null,
            'requiere_revision' => false,
            'nota_revision' => null,
            'fecha_2' => null,
        ];

        $raw = $cell->getValue();

        if ($cell->isFormula()) {
            $result['es_calculada'] = true;
            $result['formula'] = Str::limit((string) $raw, 250, '');

            try {
                $value = $cell->getCalculatedValue();
            } catch (\Throwable) {
                $value = null;
            }

            if ($value === null || (is_string($value) && str_starts_with($value, '#'))) {
                $value = $cell->getOldCalculatedValue();
            }
        } else {
            $value = $raw instanceof RichText ? $raw->getPlainText() : $raw;
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            $result['es_calculada'] = false;
            $result['formula'] = null;

            return $result;
        }

        if (is_string($value) && $this->isNotApplicable($value)) {
            $result['tipo'] = 'no_aplica';

            return $result;
        }

        // Dos fechas en la misma celda, una por línea (así las exporta ColvaOne).
        $second = null;
        if (is_string($value) && count($lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $value)), 'strlen'))) === 2) {
            $first = $this->toDate($lines[0]);
            $second = $first ? $this->toDate($lines[1]) : null;
            if ($first && $second) {
                $value = $lines[0];
            } else {
                $second = null;
            }
        }

        $date = $this->toDate($value);

        if (! $date) {
            $result['tipo'] = 'texto';
            $result['texto'] = Str::limit(trim((string) $value), 200);
            $result['observaciones'] = 'Valor original en el Excel: ' . $result['texto'];
            $result['requiere_revision'] = true;
            $result['nota_revision'] = 'El valor de la celda no es una fecha válida.';

            return $result;
        }

        $result['tipo'] = 'fecha';
        $result['fecha'] = $date->toDateString();
        $result['fecha_2'] = $second && ! $second->isSameDay($date) ? $second->toDateString() : null;

        foreach (array_filter([$date, $result['fecha_2'] ? $second : null]) as $checked) {
            if (ClosingDeadline::isOutsidePeriod($checked, $month, $year)) {
                $result['requiere_revision'] = true;
                $result['nota_revision'] = ClosingDeadline::periodNote($checked, $month, $year);
                break;
            }
        }

        return $result;
    }

    private function toDate(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }

        // Número de serie de Excel (1954 – 2119).
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->startOfDay();
        }

        if (! is_string($value)) {
            return null;
        }

        $text = trim($value);

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y', 'j/n/Y'] as $format) {
            $date = \DateTime::createFromFormat('!' . $format, $text);
            if ($date && $date->format($format) === $text) {
                return Carbon::instance($date)->startOfDay();
            }
        }

        // "lunes, 23 de noviembre de 2026" o "23 de noviembre de 2026".
        $normalized = ClosingResponsible::normalize($text);
        if (preg_match('/(\d{1,2})\s+de\s+([a-z]+)\s+(?:de|del)\s+(\d{4})/', $normalized, $m) && isset(self::MONTH_ALIASES[$m[2]])) {
            if (checkdate(self::MONTH_ALIASES[$m[2]], (int) $m[1], (int) $m[3])) {
                return Carbon::create((int) $m[3], self::MONTH_ALIASES[$m[2]], (int) $m[1])->startOfDay();
            }
        }

        return null;
    }

    /**
     * Elige la hoja visible del cronograma. Las hojas ocultas (históricas) nunca se importan.
     *
     * @param Worksheet[] $sheets
     * @return array{0:Worksheet, 1:array<int,string>}
     */
    private function pickSheet(array $sheets): array
    {
        $visible = array_values(array_filter($sheets, fn (Worksheet $s) => $s->getSheetState() === Worksheet::SHEETSTATE_VISIBLE));
        $ignored = array_values(array_map(
            fn (Worksheet $s) => $s->getTitle(),
            array_filter($sheets, fn (Worksheet $s) => $s->getSheetState() !== Worksheet::SHEETSTATE_VISIBLE)
        ));

        $byName = array_values(array_filter($visible, fn (Worksheet $s) => preg_match('/cronograma/i', $s->getTitle())));
        usort($byName, fn (Worksheet $a, Worksheet $b) => (int) preg_match('/20\d{2}/', $b->getTitle()) <=> (int) preg_match('/20\d{2}/', $a->getTitle()));

        foreach ([...$byName, ...$visible] as $sheet) {
            try {
                $this->detectHeader($sheet);

                return [$sheet, $ignored];
            } catch (RuntimeException) {
                continue;
            }
        }

        throw new RuntimeException('No se encontró una hoja visible con las columnas Área, Responsable, Concepto y los meses (Enero a Diciembre). Las hojas ocultas no se importan.');
    }

    private function detectYear(Worksheet $sheet): ?int
    {
        foreach ([$sheet->getTitle(), (string) $sheet->getCell('A1')->getValue()] as $text) {
            if (preg_match('/\b(20\d{2})\b/', $text, $m)) {
                return (int) $m[1];
            }
        }

        return null;
    }

    /**
     * @return array{0:int, 1:array{area:string, responsable:?string, concepto:string, meses:array<int,string>, extra:array<string,string>}}
     */
    private function detectHeader(Worksheet $sheet): array
    {
        $maxRow = min(25, $sheet->getHighestDataRow());
        $maxCol = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $customFields = ClosingField::activeCustom()->keyBy(fn (ClosingField $f) => ClosingResponsible::normalize($f->etiqueta));

        for ($row = 1; $row <= $maxRow; $row++) {
            $columns = ['area' => null, 'responsable' => null, 'concepto' => null, 'meses' => [], 'extra' => []];

            for ($col = 1; $col <= $maxCol; $col++) {
                $letter = Coordinate::stringFromColumnIndex($col);
                $value = ClosingResponsible::normalize((string) $sheet->getCell($letter . $row)->getValue());

                if ($value === '') {
                    continue;
                }

                if ($columns['area'] === null && str_starts_with($value, 'area')) {
                    $columns['area'] = $letter;
                } elseif ($columns['responsable'] === null && str_starts_with($value, 'responsable')) {
                    $columns['responsable'] = $letter;
                } elseif ($columns['concepto'] === null && str_starts_with($value, 'concepto')) {
                    $columns['concepto'] = $letter;
                } elseif (isset(self::MONTH_ALIASES[$value])) {
                    $columns['meses'][self::MONTH_ALIASES[$value]] = $letter;
                } elseif ($customFields->has($value)) {
                    $columns['extra'][$customFields->get($value)->clave] = $letter;
                }
            }

            if ($columns['concepto'] && $columns['area'] && count($columns['meses']) >= 1) {
                ksort($columns['meses']);

                return [$row, $columns];
            }
        }

        throw new RuntimeException('No se encontró la fila de encabezados (Área, Responsable, Concepto, Enero … Diciembre).');
    }

    /**
     * Mapa celda → celda superior izquierda de los rangos combinados y filas que continúan
     * una actividad combinada (fila → fila donde inicia la combinación).
     *
     * @return array{0:array<string,string>, 1:array<int,int>}
     */
    private function mergedInfo(Worksheet $sheet, array $columns): array
    {
        $map = [];
        $continuation = [];
        $keyColumns = array_filter([$columns['area'], $columns['concepto']]);

        foreach ($sheet->getMergeCells() as $range) {
            $cells = Coordinate::extractAllCellReferencesInRange($range);
            $parent = array_shift($cells);
            [, $parentRow] = Coordinate::coordinateFromString($parent);

            foreach ($cells as $cell) {
                $map[$cell] = $parent;
                [$column, $row] = Coordinate::coordinateFromString($cell);

                if ((int) $row !== (int) $parentRow && in_array($column, $keyColumns, true)) {
                    $continuation[(int) $row] = (int) $parentRow;
                }
            }
        }

        return [$map, $continuation];
    }

    private function textAt(Worksheet $sheet, string $column, int $row, array $mergedParents): string
    {
        $coordinate = $mergedParents[$column . $row] ?? $column . $row;

        // En un rango combinado horizontalmente el texto pertenece solo a la primera columna
        // (p. ej. "ANEXOS PARA IMPUESTOS" en A66:B67 no es también un responsable).
        if (Coordinate::coordinateFromString($coordinate)[0] !== $column) {
            return '';
        }
        $cell = $sheet->getCell($coordinate);
        $value = $cell->getValue();

        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }

        if ($cell->isFormula()) {
            $value = $cell->getOldCalculatedValue() ?? '';
        }

        return ClosingResponsible::clean((string) $value);
    }

    /**
     * Limpia el texto de un comentario: quita las líneas de revisión que agrega la exportación
     * y mueve el autor ("Nombre Apellido:") que Excel antepone al final, entre paréntesis.
     */
    /** "Segunda fecha: dd/mm/aaaa" del comentario de una celda, como AAAA-MM-DD. */
    private function secondDateFromComment(string $text): ?string
    {
        if (! preg_match('/^\s*' . preg_quote(ClosingScheduleExcelService::SECOND_DATE_PREFIX, '/') . '\s*(\d{1,2})\/(\d{1,2})\/(\d{4})/mu', $text, $m)
            || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }

    private function commentText(string $text): string
    {
        $lines = array_values(array_filter(
            preg_split('/\R/u', trim($text)) ?: [],
            fn ($line) => ! preg_match('/^\s*(Revisión:|Fecha propuesta pendiente|' . preg_quote(ClosingScheduleExcelService::SECOND_DATE_PREFIX, '/') . ')/u', $line)
        ));
        $author = null;

        if ($lines && preg_match('/^((?:\p{Lu}[\p{L}.]*\s+){1,5}\p{Lu}[\p{L}.]*):\s*(.*)$/u', trim($lines[0]), $m)) {
            $author = trim($m[1]);
            $lines[0] = $m[2];
        }

        $body = ClosingResponsible::clean(implode(' ', $lines));

        return Str::limit($author ? "{$body} ({$author})" : $body, 1000);
    }

    private function isNotApplicable(string $value): bool
    {
        return in_array(mb_strtolower(trim($value)), self::NOT_APPLICABLE_VALUES, true);
    }

    private function activityKey(?string $section, ?string $area, array $responsibles, string $concept): string
    {
        $names = array_map(fn ($n) => ClosingResponsible::normalize($n), $responsibles);
        sort($names);

        return md5(implode('|', [
            ClosingResponsible::normalize($section),
            ClosingResponsible::normalize($area),
            implode(',', $names),
            ClosingResponsible::normalize($concept),
        ]));
    }
}
