<?php

namespace App\Services;

use App\Models\ClosingActivity;
use App\Models\ClosingDeadline;
use App\Models\ClosingField;
use App\Models\ClosingSchedule;
use App\Models\User;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Genera el Excel del cronograma con la misma estructura del archivo original
 * (título, Área, Responsable, Concepto y Enero…Diciembre). El archivo exportado
 * puede volver a importarse sin cambios.
 */
class ClosingScheduleExcelService
{
    /** Línea de comentario con la segunda fecha que usaban archivos exportados antes (la importación aún la reconoce). */
    public const SECOND_DATE_PREFIX = 'Segunda fecha:';

    /** Formato de cada fecha cuando el mes tiene dos (una por línea dentro de la celda). */
    public const SHORT_DATE_FORMAT = 'd/m/Y';

    /** Alto en puntos de una línea de texto (Calibri 11). */
    private const LINE_HEIGHT = 15;

    private const DATE_FORMAT = '[$-240A]dddd, d "de" mmmm "de" yyyy';
    private const HEADER_FILL = '9BC2E6';
    private const SECTION_FILL = 'DDEBF7';
    private const REVIEW_FILL = 'FFFF00';
    private const NOT_APPLICABLE_FILL = 'F2F2F2';

    /**
     * @param Collection<int, ClosingActivity> $activities (con area, responsibles y deadlines cargados)
     */
    public function build(ClosingSchedule $schedule, Collection $activities, array $filterLabels = [], ?User $user = null): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr("CRONOGRAMA {$schedule->anio}", 0, 31));

        $customFields = ClosingField::activeCustom();
        $lastColumn = $this->writeHeader($sheet, $schedule->anio, $customFields);

        $row = 3;
        $currentSection = null;

        // Generales primero y luego cada sección con todos sus conceptos (una sola fila de título por sección).
        $ordered = ClosingActivity::groupBySection($activities)->flatMap(fn (array $group) => $group['actividades']);

        foreach ($ordered as $activity) {
            if ($activity->seccion && $activity->seccion !== $currentSection) {
                // Fila en blanco + título de sección, como en el Excel original ("ANEXOS PARA IMPUESTOS").
                $row++;
                $sheet->setCellValue("A{$row}", $activity->seccion);
                $sheet->getStyle("A{$row}:C{$row}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '123F6E']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::SECTION_FILL]],
                ]);
                $row++;
            }
            $currentSection = $activity->seccion ?: $currentSection;

            $this->writeActivity($sheet, $row, $activity, $customFields);
            $row++;
        }

        $lastDataRow = max(3, $row - 1);
        $sheet->getStyle("A2:{$lastColumn}{$lastDataRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('BFBFBF');
        $sheet->setAutoFilter("A2:{$lastColumn}{$lastDataRow}");
        $sheet->freezePane('D3');

        if (filled($schedule->observaciones)) {
            $row += 1;
            foreach (preg_split('/\R/u', (string) $schedule->observaciones) as $note) {
                // La indicación de "comentarios adjuntos de las celdas resaltadas" no se exporta.
                if (trim($note) === '' || self::isExcludedNote($note)) {
                    continue;
                }
                // Las notas se exportan con "*" para que la importación las reconozca como notas.
                $sheet->setCellValue("A{$row}", str_starts_with(trim($note), '*') ? trim($note) : '* ' . trim($note));
                $sheet->getStyle("A{$row}")->getFont()->setItalic(true)->getColor()->setRGB('C00000');
                $row++;
            }
        }

        $this->writeInfoSheet($spreadsheet, $schedule, $activities->count(), $filterLabels, $user);
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /** Notas del cronograma que no se incluyen en el archivo exportado. */
    private static function isExcludedNote(string $note): bool
    {
        $text = (string) \Illuminate\Support\Str::of($note)->ascii()->lower()->squish();

        return str_contains($text, 'por favor ver comentarios adjuntos de las celdas resaltadas');
    }

    /** Plantilla vacía con la estructura de importación y una hoja de instrucciones. */
    public function buildTemplate(int $year): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle("CRONOGRAMA {$year}");
        $customFields = ClosingField::activeCustom();
        $lastColumn = $this->writeHeader($sheet, $year, $customFields);
        $sheet->getStyle("A3:{$lastColumn}60")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D9D9D9');
        $sheet->getStyle("D3:O60")->getNumberFormat()->setFormatCode(self::DATE_FORMAT);
        $sheet->freezePane('D3');

        $help = $spreadsheet->createSheet();
        $help->setTitle('Instrucciones');
        $lines = [
            ['Instrucciones para importar el cronograma de cierre', true],
            ['1. Diligencie la hoja "CRONOGRAMA ' . $year . '" desde la fila 3. No cambie los encabezados de la fila 2.', false],
            ['2. Área, Responsable y Concepto son obligatorios. Varios responsables se separan con "/", "," o " y ".', false],
            ['3. En cada mes escriba la fecha de vencimiento (dd/mm/aaaa o formato fecha de Excel). La fecha puede ser de otro mes o año: no se modifica.', false],
            ['4. Deje la celda vacía si la actividad no tiene vencimiento ese mes, o escriba N/A si no aplica (no genera alertas).', false],
            ['5. Los comentarios de las celdas de fecha se guardan como observaciones del vencimiento.', false],
            ['6. Para crear una sección (p. ej. ANEXOS PARA IMPUESTOS) escriba solo su nombre en la columna Área, en una fila sin fechas.', false],
            ['7. Reimportar el archivo actualiza las actividades existentes: no se crean duplicados.', false],
            ['8. Solo se importa la hoja visible del cronograma; las hojas ocultas se ignoran.', false],
            ['', false],
            ['Ejemplo', true],
        ];

        foreach ($lines as $i => [$text, $bold]) {
            $help->setCellValue('A' . ($i + 1), $text);
            $help->getStyle('A' . ($i + 1))->getFont()->setBold($bold);
        }

        $exampleRow = count($lines) + 1;
        $headers = ['Área', 'Responsable', 'Concepto', 'Enero', 'Febrero', 'Marzo'];
        foreach ($headers as $i => $header) {
            $help->setCellValue(Coordinate::stringFromColumnIndex($i + 1) . $exampleRow, $header);
        }
        $help->getStyle("A{$exampleRow}:F{$exampleRow}")->getFont()->setBold(true);
        $help->fromArray(['Operaciones', 'Dugar Burgos / John Chacon', 'Provisiones de ingresos', '23/01/' . $year, '24/02/' . $year, 'N/A'], null, 'A' . ($exampleRow + 1));
        $help->getColumnDimension('A')->setWidth(30);
        foreach (['B', 'C', 'D', 'E', 'F'] as $col) {
            $help->getColumnDimension($col)->setWidth(24);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /** Escribe el título (fila 1) y los encabezados (fila 2). Devuelve la última columna. */
    private function writeHeader(Worksheet $sheet, int $year, Collection $customFields): string
    {
        $headers = ['Area', 'Responsable', 'Concepto', ...array_values(ClosingDeadline::MONTHS)];
        foreach ($customFields as $field) {
            $headers[] = $field->etiqueta;
        }

        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));

        $sheet->setCellValue('A1', "CRONOGRAMA {$year}");
        $sheet->mergeCells('A1:C1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        foreach ($headers as $i => $header) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1) . '2', $header);
        }

        $sheet->getStyle("A2:{$lastColumn}2")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::HEADER_FILL]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet->getColumnDimension('A')->setWidth(32);
        $sheet->getColumnDimension('B')->setWidth(34);
        $sheet->getColumnDimension('C')->setWidth(48);
        for ($i = 4; $i <= count($headers); $i++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i))->setWidth($i <= 15 ? 30 : 22);
        }

        return $lastColumn;
    }

    private function writeActivity(Worksheet $sheet, int $row, ClosingActivity $activity, Collection $customFields): void
    {
        $sheet->setCellValue("A{$row}", $activity->area?->nombre);
        $sheet->setCellValue("B{$row}", $activity->responsibleNames());
        $sheet->setCellValue("C{$row}", $activity->concepto);
        $sheet->getStyle("A{$row}:C{$row}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);

        if ($activity->requiere_revision || filled($activity->observaciones)) {
            $text = trim(implode("\n", array_filter([$activity->observaciones, $activity->requiere_revision ? 'Revisión: ' . $activity->nota_revision : null])));
            $sheet->getComment("C{$row}")->getText()->createTextRun($text);
        }

        $deadlines = $activity->deadlinesByMonth();
        $hasTwoDates = false;

        foreach (ClosingDeadline::MONTHS as $month => $name) {
            $coordinate = Coordinate::stringFromColumnIndex($month + 3) . $row;
            /** @var ClosingDeadline|null $deadline */
            $deadline = $deadlines[$month] ?? null;

            if (! $deadline) {
                continue;
            }

            $style = $sheet->getStyle($coordinate);
            $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            if ($deadline->no_aplica) {
                $sheet->setCellValue($coordinate, 'N/A');
                $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::NOT_APPLICABLE_FILL);
            } elseif ($deadline->fecha_vencimiento && $deadline->fecha_vencimiento_2) {
                // Dos fechas: visibles en la misma celda, una debajo de la otra.
                $sheet->setCellValueExplicit($coordinate, collect($deadline->dueDates())
                    ->map(fn ($date) => $date->format(self::SHORT_DATE_FORMAT))
                    ->implode("\n"), DataType::TYPE_STRING);
                $style->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
                $hasTwoDates = true;
            } elseif ($deadline->fecha_vencimiento) {
                $sheet->setCellValue($coordinate, ExcelDate::PHPToExcel($deadline->fecha_vencimiento->copy()->startOfDay()));
                $style->getNumberFormat()->setFormatCode(self::DATE_FORMAT);
            }

            if ($deadline->requiere_revision || $deadline->es_propuesta) {
                $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::REVIEW_FILL);
            }

            if ($deadline->isClosed()) {
                $style->getFont()->getColor()->setRGB('548235');
            }

            $comment = array_filter([
                $deadline->observaciones,
                $deadline->requiere_revision ? 'Revisión: ' . $deadline->nota_revision : null,
                $deadline->es_propuesta ? 'Fecha propuesta pendiente de validación.' : null,
            ]);

            if ($comment) {
                $sheet->getComment($coordinate)->getText()->createTextRun(implode("\n", $comment));
            }
        }

        foreach ($customFields->values() as $i => $field) {
            $value = $activity->customValue($field->clave);
            if ($value !== null && $value !== '') {
                $sheet->setCellValue(Coordinate::stringFromColumnIndex(16 + $i) . $row, $value);
            }
        }

        if ($hasTwoDates) {
            $this->fitRowHeight($sheet, $row, 2);
        }
    }

    /**
     * Alto suficiente para $minLines líneas sin recortar el texto ajustado de Área, Responsable y Concepto.
     * (Un alto fijo anula el autoajuste de Excel, por eso se calcula también para esas columnas.)
     */
    private function fitRowHeight(Worksheet $sheet, int $row, int $minLines): void
    {
        $lines = $minLines;

        foreach (['A', 'B', 'C'] as $column) {
            $text = (string) $sheet->getCell("{$column}{$row}")->getValue();
            $perLine = max(1, (int) floor($sheet->getColumnDimension($column)->getWidth() * 1.1));
            $needed = 0;
            foreach (preg_split('/\R/u', $text) as $line) {
                $needed += max(1, (int) ceil(mb_strlen($line) / $perLine));
            }
            $lines = max($lines, $needed);
        }

        $sheet->getRowDimension($row)->setRowHeight($lines * self::LINE_HEIGHT + 2);
    }

    private function writeInfoSheet(Spreadsheet $spreadsheet, ClosingSchedule $schedule, int $count, array $filterLabels, ?User $user): void
    {
        $info = $spreadsheet->createSheet();
        $info->setTitle('Información');
        $rows = [
            ['Cronograma', $schedule->nombre],
            ['Año', $schedule->anio],
            ['Actividades exportadas', $count],
            ['Filtros', $filterLabels ? implode(' · ', $filterLabels) : 'Ninguno'],
            ['Generado por', $user ? trim($user->name . ' ' . $user->last_name) : '-'],
            ['Fecha de generación', now()->format('d/m/Y H:i')],
        ];

        foreach ($rows as $i => [$label, $value]) {
            $info->setCellValue('A' . ($i + 1), $label);
            $info->setCellValue('B' . ($i + 1), $value);
            $info->getStyle('A' . ($i + 1))->getFont()->setBold(true);
        }

        $info->getColumnDimension('A')->setWidth(26);
        $info->getColumnDimension('B')->setWidth(70);
    }
}
