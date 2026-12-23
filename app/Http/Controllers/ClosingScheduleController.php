<?php

namespace App\Http\Controllers;

use App\Models\ClosingActivity;
use App\Models\ClosingAlert;
use App\Models\ClosingArea;
use App\Models\ClosingDeadline;
use App\Models\ClosingField;
use App\Models\ClosingResponsible;
use App\Models\ClosingSchedule;
use App\Models\ClosingStatus;
use App\Models\User;
use App\Services\ClosingAlertScheduler;
use App\Services\ClosingAlertService;
use App\Services\ClosingScheduleExcelService;
use App\Services\ClosingScheduleImportService;
use App\Services\ClosingActivityNotifier;
use App\Services\ClosingStatusNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Financiera → Cronograma Cierre.
 */
class ClosingScheduleController extends Controller
{
    /** Cambios de estado del guardado en curso (se avisan por correo al terminar). */
    private ?ClosingStatusNotifier $statusNotifier = null;

    public const INDICATOR_FILTERS = [
        'vencido' => 'Vencidos',
        'hoy' => 'Vencen hoy',
        'proximo' => 'Próximos a vencer',
        'abierto' => 'Pendientes / en proceso',
        'completado' => 'Completados',
        'sin_fecha' => 'Sin fecha programada',
        'no_aplica' => 'No aplica',
        'revision' => 'Requieren revisión',
    ];

    // ---------------------------------------------------------------------
    // Cronograma (vista tipo Excel)
    // ---------------------------------------------------------------------

    public function index(Request $request): View
    {
        // Con permiso de ver (propias o todas) o estando en copia de alguna actividad (solo consulta).
        abort_unless(
            $request->user()->hasAnyPermission(ClosingActivity::VIEW_PERMISSIONS) || ClosingActivity::hasCcAccess($request->user()),
            403
        );

        $schedule = $this->selectedSchedule($request);
        $filters = $this->filters($request);

        $activities = collect();
        $summary = null;

        if ($schedule) {
            [$activities, $summary] = $this->filteredActivities($schedule, $filters, $request->user());
        }

        $showSection = ClosingField::isEnabled('seccion');

        return view('financial.closing.index', [
            'schedule' => $schedule,
            // Generales primero y luego cada sección una sola vez con todos sus conceptos.
            'groups' => $showSection
                ? ClosingActivity::groupBySection($activities)
                : collect($activities->isEmpty() ? [] : [['seccion' => null, 'actividades' => $activities]]),
            'schedules' => ClosingSchedule::query()->orderByDesc('anio')->get(),
            'days' => ClosingAlert::DAYS_BEFORE,
            'activities' => $activities,
            'summary' => $summary,
            'filters' => $filters,
            'areas' => ClosingArea::query()->orderBy('nombre')->get(),
            'responsibles' => ClosingResponsible::query()->active()->orderBy('nombre')->get(),
            'statuses' => ClosingStatus::assignable(),
            'customFields' => ClosingField::activeCustom()->where('mostrar_en_tabla', true)->values(),
            'showSection' => $showSection,
            // "Mostrar en la tabla" de Ajustes > Campos para Sección y Observaciones.
            'sectionsInTable' => $showSection && ClosingField::showsInTable('seccion'),
            'notesInTable' => ClosingField::showsInTable('observaciones'),
            'visibility' => ClosingActivity::visibilityFor($request->user()),
            'today' => today(),
        ]);
    }

    /** Edición directa de una celda mensual desde la tabla (fecha, N/A, estado, observaciones). */
    public function updateCell(Request $request, ClosingActivity $activity, int $month): JsonResponse
    {
        abort_unless($month >= 1 && $month <= 12, 404);

        $user = $request->user();
        $this->authorizeManage($user, $activity);
        $canEdit = $user->hasPermission('closing.edit');
        $canStatus = $canEdit || $user->hasPermission('closing.status');
        abort_unless($canStatus, 403);

        $data = $request->validate([
            'fecha' => 'nullable|date',
            'fecha_2' => 'nullable|date',
            'no_aplica' => 'nullable|boolean',
            'id_estados_cierre' => ['nullable', 'integer', Rule::in(ClosingStatus::assignable()->pluck('id_estados_cierre')->all())],
            'observaciones' => 'nullable|string|max:1000',
            'validar' => 'nullable|boolean',
            'filtros' => 'nullable|array',
        ], [
            'fecha.date' => 'La fecha no es válida.',
            'fecha_2.date' => 'La segunda fecha no es válida.',
            'id_estados_cierre.in' => 'El estado seleccionado no es válido.',
            'observaciones.max' => 'Las observaciones no pueden superar 1000 caracteres.',
        ]);

        $deadline = $activity->deadlines()->where('mes', $month)->first();
        $year = $activity->schedule->anio;

        $date = filled($data['fecha'] ?? null) ? Carbon::parse($data['fecha'])->startOfDay() : null;
        // Segunda fecha: si la petición no la trae, se conserva la registrada.
        $date2 = ClosingDeadline::secondDateEnabled() && $request->exists('fecha_2')
            ? (filled($data['fecha_2'] ?? null) ? Carbon::parse($data['fecha_2'])->startOfDay() : null)
            : $deadline?->fecha_vencimiento_2?->copy()->startOfDay();
        $notApplicable = (bool) ($data['no_aplica'] ?? false);
        $notes = filled($data['observaciones'] ?? null) ? trim($data['observaciones']) : null;
        $statusId = $data['id_estados_cierre'] ?? null;
        [$date, $date2] = $this->normalizeDates($notApplicable ? null : $date, $notApplicable ? null : $date2);

        $structuralChange = $deadline
            ? ($deadline->fecha_vencimiento?->toDateString() !== $date?->toDateString()
                || $deadline->fecha_vencimiento_2?->toDateString() !== $date2?->toDateString()
                || $deadline->no_aplica !== $notApplicable
                || (string) $deadline->observaciones !== (string) $notes
                || (! empty($data['validar']) && ($deadline->requiere_revision || $deadline->es_propuesta)))
            : ($date || $notApplicable || $notes);

        if ($structuralChange && ! $canEdit) {
            return response()->json(['message' => 'Solo puedes cambiar el estado de este vencimiento.'], 403);
        }

        if ($notApplicable) {
            $date = null;
        }

        if (! $date && ! $notApplicable && ! $notes) {
            $deadline?->delete();

            return response()->json($this->cellPayload($activity->fresh(), $month, 'Vencimiento eliminado: la celda queda sin fecha programada.', $request));
        }

        $deadline ??= new ClosingDeadline(['id_actividades_cierre' => $activity->id_actividades_cierre, 'mes' => $month]);
        $dateChanged = $deadline->fecha_vencimiento?->toDateString() !== $date?->toDateString();
        $secondChanged = $deadline->fecha_vencimiento_2?->toDateString() !== $date2?->toDateString();

        $deadline->fill([
            'fecha_vencimiento' => $date?->toDateString(),
            'no_aplica' => $notApplicable,
            'observaciones' => $notes,
            'updated_by' => $user->id,
        ]);
        if (ClosingDeadline::secondDateEnabled()) {
            $deadline->fecha_vencimiento_2 = $date2?->toDateString();
        }

        if ($dateChanged) {
            $deadline->es_calculada = false;
            $deadline->formula_origen = null;
            // Al registrar la fecha manualmente el usuario la valida (deja de ser propuesta).
            $deadline->es_propuesta = false;
        }

        if ($dateChanged || $secondChanged) {
            [$deadline->requiere_revision, $deadline->nota_revision] = $this->periodReview([$date, $date2], $month, $year);
        }

        if (! empty($data['validar'])) {
            $deadline->requiere_revision = false;
            $deadline->nota_revision = null;
            $deadline->es_propuesta = false;
        }

        $existed = $deadline->exists;
        $previousStatus = $existed ? (int) $deadline->getOriginal('id_estados_cierre') : null;
        $this->applyStatus($deadline, $statusId, $user->id);
        $deadline->save();

        // Aviso inmediato al responsable y a los usuarios en copia si el estado cambió.
        $notifier = new ClosingStatusNotifier();
        $notifier->record($deadline, $previousStatus, $existed);
        $notifier->flush($user);

        $message = $deadline->requiere_revision
            ? 'Guardado. ' . $deadline->nota_revision
            : 'Vencimiento de ' . $deadline->monthName() . ' actualizado.';

        return response()->json($this->cellPayload($activity->fresh(), $month, $message, $request));
    }

    // ---------------------------------------------------------------------
    // Agregar / editar / desactivar actividad
    // ---------------------------------------------------------------------

    public function create(Request $request): View
    {
        $year = $request->integer('anio') ?: ($this->selectedSchedule($request)?->anio ?? (int) now()->year);
        $activity = new ClosingActivity(['is_active' => true]);

        // Desde el cronograma: "Agregar concepto" de una sección o "Nueva sección".
        $section = ClosingResponsible::clean(is_string($request->query('seccion')) ? $request->query('seccion') : '');
        if ($section !== '' && ClosingField::isEnabled('seccion')) {
            $activity->seccion = $this->existingSection($section) ?? mb_strtoupper($section);
        }

        return view('financial.closing.form', array_merge($this->formData($activity, $year), [
            'startNewSection' => $request->boolean('nueva_seccion'),
        ]));
    }

    /** Registra uno o varios conceptos en la misma sección (o como actividades generales). */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateNewActivities($request);
        $userId = $request->user()->id;
        $section = $data['seccion'];
        $this->statusNotifier = new ClosingStatusNotifier();

        $created = DB::transaction(function () use ($data, $section, $userId): array {
            $schedule = ClosingSchedule::forYear($data['anio'], $userId);
            $created = [];

            foreach ($data['conceptos'] as $concept) {
                $activity = $schedule->activities()->create([
                    'id_areas_cierre' => $concept['id_areas_cierre'],
                    'seccion' => $section,
                    'concepto' => $concept['concepto'],
                    'observaciones' => $concept['observaciones'],
                    'campos_extra' => $concept['campos_extra'],
                    'orden' => $this->nextOrder($schedule, $section),
                    'is_active' => true,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);

                $this->saveActivityDetails($activity, $concept + ['anio' => $data['anio']], $userId);
                $created[] = $activity;
            }

            return $created;
        });

        $this->statusNotifier->flush($request->user());

        // Aviso de nueva actividad a responsables y usuarios en copia (correo + campana).
        $activityNotifier = app(ClosingActivityNotifier::class);
        foreach ($created as $activity) {
            $activityNotifier->created($activity, $request->user());
        }

        $count = count($created);
        $message = $count === 1
            ? "Actividad \"{$created[0]->concepto}\" registrada correctamente" . ($section ? " en la sección \"{$section}\"." : ' como actividad general.')
            : "Se registraron {$count} conceptos" . ($section ? " en la sección \"{$section}\"." : ' como actividades generales.');

        if ($data['seccion_existente']) {
            $message .= " La sección \"{$section}\" ya existía: los conceptos se agregaron a ella sin duplicarla.";
        }

        return redirect()
            ->to($this->scheduleUrl($data['anio'], $section))
            ->with('success', $message);
    }

    public function edit(Request $request, ClosingActivity $activity): View
    {
        $this->authorizeManage($request->user(), $activity);
        $activity->load(array_merge(['deadlines', 'responsibles.user', 'schedule', 'area'], ClosingActivity::ccEnabled() ? ['ccUsers'] : []));

        return view('financial.closing.form', $this->formData($activity, $activity->schedule->anio));
    }

    public function update(Request $request, ClosingActivity $activity): RedirectResponse
    {
        $this->authorizeManage($request->user(), $activity);
        $data = $this->validateActivity($request, $activity);
        $userId = $request->user()->id;
        $this->statusNotifier = new ClosingStatusNotifier();

        DB::transaction(function () use ($activity, $data, $userId): void {
            $attributes = [
                'id_areas_cierre' => $data['id_areas_cierre'],
                'seccion' => $data['seccion'],
                'concepto' => $data['concepto'],
                'observaciones' => $data['observaciones'],
                'campos_extra' => $data['campos_extra'],
                'requiere_revision' => false,
                'nota_revision' => null,
                'updated_by' => $userId,
            ];

            // Si cambia de sección, el concepto pasa al final de la nueva sección.
            if ($data['seccion'] !== $activity->seccion) {
                $attributes['orden'] = $this->nextOrder($activity->schedule, $data['seccion']);
            }

            $activity->update($attributes);

            $this->saveActivityDetails($activity, $data, $userId);
        });

        // Avisos de cambio de estado, después de guardar.
        $this->statusNotifier->flush($request->user());

        return redirect()
            ->to($this->scheduleUrl($activity->schedule->anio, $activity->seccion))
            ->with('success', "Actividad \"{$activity->concepto}\" actualizada correctamente.");
    }

    public function toggle(Request $request, ClosingActivity $activity, ClosingAlertScheduler $scheduler): RedirectResponse
    {
        $this->authorizeManage($request->user(), $activity);
        $activity->update([
            'is_active' => ! $activity->is_active,
            'updated_by' => $request->user()->id,
        ]);

        $scheduler->syncActivity($activity);

        $estado = $activity->is_active ? 'activada' : 'desactivada (no generará alertas)';

        return back()->with('success', "Actividad \"{$activity->concepto}\" {$estado}.");
    }

    // ---------------------------------------------------------------------
    // Importar / exportar Excel
    // ---------------------------------------------------------------------

    public function importForm(): View
    {
        return view('financial.closing.import', [
            'schedules' => ClosingSchedule::query()->withCount('activities')->orderByDesc('anio')->get(),
            'defaultYear' => (int) now()->year,
        ]);
    }

    public function import(Request $request, ClosingScheduleImportService $service): RedirectResponse
    {
        $request->validate([
            'archivo' => 'required|file|mimes:xlsx,xls|max:10240',
            'anio' => 'nullable|integer|min:2000|max:2100',
        ], [
            'archivo.required' => 'Debes seleccionar el archivo Excel del cronograma.',
            'archivo.file' => 'El archivo seleccionado no es válido.',
            'archivo.uploaded' => 'El archivo no pudo subirse al servidor. Verifica que sea un Excel válido y no exceda 10 MB.',
            'archivo.mimes' => 'El archivo debe estar en formato Excel (.xlsx o .xls).',
            'archivo.max' => 'El tamaño máximo permitido es 10 MB.',
            'anio.integer' => 'El año debe ser un número.',
        ]);

        try {
            $parsed = $service->parse($request->file('archivo')->getRealPath(), $request->integer('anio') ?: null);
            $stats = $service->persist($parsed, $request->user()->id);
        } catch (\Throwable $e) {
            report($e);

            return back()
                ->withErrors(['archivo' => 'No fue posible importar el archivo: ' . $e->getMessage()])
                ->withInput();
        }

        $total = count($parsed['activities']);

        return redirect()
            ->route('financial.closing.import.form')
            ->with('success', "Se importaron {$total} actividades del cronograma {$parsed['year']} (hoja \"{$parsed['sheet']}\").")
            ->with('import_report', [
                'year' => $parsed['year'],
                'sheet' => $parsed['sheet'],
                'ignored_sheets' => $parsed['ignored_sheets'],
                'activities' => $total,
                'warnings' => $parsed['warnings'],
                'errors' => $parsed['errors'],
            ] + $stats);
    }

    public function template(Request $request, ClosingScheduleExcelService $excel): BinaryFileResponse
    {
        $year = $request->integer('anio') ?: (int) now()->year;

        return $this->download($excel->buildTemplate($year), "Plantilla-Cronograma-Cierre-{$year}.xlsx");
    }

    public function export(Request $request, ClosingScheduleExcelService $excel): BinaryFileResponse|RedirectResponse
    {
        $schedule = $this->selectedSchedule($request);

        if (! $schedule) {
            return redirect()->route('financial.closing.index')->with('error', 'No hay un cronograma para exportar.');
        }

        $filters = $this->filters($request);
        [$activities] = $this->filteredActivities($schedule, $filters, $request->user());

        $labels = array_values(array_filter([
            $filters['search'] !== '' ? "Concepto: {$filters['search']}" : null,
            $filters['area'] ? 'Área: ' . ClosingArea::find($filters['area'])?->nombre : null,
            $filters['responsable'] ? 'Responsable: ' . ClosingResponsible::find($filters['responsable'])?->nombre : null,
            $filters['mes'] ? 'Mes: ' . ClosingDeadline::MONTHS[$filters['mes']] : null,
            $filters['indicador'] ? 'Indicador: ' . self::INDICATOR_FILTERS[$filters['indicador']] : null,
        ]));

        $spreadsheet = $excel->build($schedule, $activities, $labels, $request->user());

        return $this->download($spreadsheet, "Cronograma-Cierre-{$schedule->anio}-" . now()->format('Ymd-His') . '.xlsx');
    }

    // ---------------------------------------------------------------------
    // Historial de alertas
    // ---------------------------------------------------------------------

    public function alerts(Request $request): View
    {
        $status = (string) $request->query('estado', '');
        $type = (string) $request->query('tipo', '');
        $from = $request->query('desde');
        $to = $request->query('hasta');
        $search = trim((string) $request->query('search', ''));
        $user = $request->user();
        // Solo las alertas de las actividades que el usuario puede ver según su rol.
        $visible = fn (Builder $q) => $q->whereHas('deadline.activity', fn (Builder $a) => $a->visibleTo($user));

        $alerts = ClosingAlert::query()
            ->tap($visible)
            ->with(array_merge(
                ['deadline.activity.schedule', 'deadline.activity.area', 'deadline.activity.responsibles.user'],
                ClosingActivity::ccEnabled() ? ['deadline.activity.ccUsers'] : []
            ))
            ->when(array_key_exists($status, ClosingAlert::STATUSES), fn (Builder $q) => $q->where('estado', $status))
            ->when(array_key_exists($type, ClosingAlert::TYPES), fn (Builder $q) => $q->where('tipo', $type))
            ->when($from, fn (Builder $q) => $q->whereDate('fecha_programada', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('fecha_programada', '<=', $to))
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $s) use ($search): void {
                $s->where('destinatarios', 'like', "%{$search}%")
                    ->orWhereHas('deadline.activity', fn ($a) => $a->where('concepto', 'like', "%{$search}%"))
                    ->orWhereHas('deadline.activity.responsibles', fn ($r) => $r->where('nombre', 'like', "%{$search}%"))
                    // Las programadas muestran los correos actuales de los responsables.
                    ->orWhere(fn (Builder $p) => $p->where('estado', ClosingAlert::STATUS_SCHEDULED)
                        ->whereHas('deadline.activity.responsibles', fn ($r) => $r->where('responsables_cierre.is_active', true)
                            ->where(fn ($e) => $e->where('correos', 'like', "%{$search}%")
                                ->orWhereHas('user', fn ($u) => $u->where('is_active', true)->where('email', 'like', "%{$search}%")))))
                    ->when(ClosingActivity::ccEnabled(), fn (Builder $c) => $c->orWhere(fn (Builder $p) => $p->where('estado', ClosingAlert::STATUS_SCHEDULED)
                        ->whereHas('deadline.activity.ccUsers', fn ($u) => $u->where('users.is_active', true)
                            ->where(fn ($e) => $e->where('users.email', 'like', "%{$search}%")->orWhere('users.name', 'like', "%{$search}%")->orWhere('users.last_name', 'like', "%{$search}%")))));
            }))
            ->orderByRaw('CASE WHEN estado = ? THEN 1 ELSE 0 END', [ClosingAlert::STATUS_SCHEDULED])
            ->orderByDesc('fecha_programada')
            ->orderByDesc('id_alertas_cierre')
            ->paginate(25)
            ->withQueryString();

        return view('financial.closing.alerts', [
            'alerts' => $alerts,
            'counts' => ClosingAlert::query()->tap($visible)->select('estado', DB::raw('COUNT(*) as total'))->groupBy('estado')->pluck('total', 'estado'),
            'status' => $status,
            'type' => $type,
            'from' => $from,
            'to' => $to,
            'search' => $search,
            'days' => ClosingAlert::DAYS_BEFORE,
        ]);
    }

    public function runAlerts(ClosingAlertService $service): RedirectResponse
    {
        $stats = $service->run();

        return redirect()
            ->route('financial.closing.alerts')
            ->with('success', "Alertas procesadas: {$stats['sent']} enviadas, {$stats['errors']} con error, {$stats['without_recipients']} sin destinatarios, {$stats['skipped']} omitidas.");
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /** Una actividad que el usuario no puede ver tampoco puede consultarse ni modificarse. */
    /** Editar, cambiar estados o activar/desactivar: con "ver todas" o siendo responsable (no estando solo en copia). */
    private function authorizeManage(User $user, ClosingActivity $activity): void
    {
        abort_unless($activity->canBeManagedBy($user), 403, 'No tienes permiso para modificar esta actividad del cronograma.');
    }

    /** Cronograma del año solicitado; si no se indica, el del año actual o el más reciente. */
    private function selectedSchedule(Request $request): ?ClosingSchedule
    {
        $year = $request->integer('anio');

        if ($year) {
            return ClosingSchedule::query()->where('anio', $year)->first();
        }

        return ClosingSchedule::query()->where('anio', now()->year)->first()
            ?? ClosingSchedule::query()->orderByDesc('anio')->first();
    }

    private function filters(Request $request): array
    {
        $month = $request->integer('mes');
        $indicator = (string) $request->query('indicador', '');

        return [
            'search' => trim((string) $request->query('search', '')),
            'area' => $request->integer('area') ?: null,
            'responsable' => $request->integer('responsable') ?: null,
            'mes' => $month >= 1 && $month <= 12 ? $month : null,
            'indicador' => array_key_exists($indicator, self::INDICATOR_FILTERS) ? $indicator : null,
            'inactivas' => $request->boolean('inactivas'),
        ];
    }

    /**
     * Actividades del cronograma con los filtros aplicados y el resumen de indicadores.
     *
     * @return array{0:Collection<int, ClosingActivity>, 1:array<string,int>}
     */
    private function filteredActivities(ClosingSchedule $schedule, array $filters, User $user): array
    {
        $today = today();
        $days = ClosingAlert::DAYS_BEFORE;
        $month = $filters['mes'];

        $activities = $schedule->activities()
            ->with(array_merge(['area', 'responsibles', 'deadlines.completedBy'], ClosingActivity::ccEnabled() ? ['ccUsers'] : []))
            // Todas, solo las propias o ninguna, según los permisos del rol.
            ->visibleTo($user)
            // "Ver inactivas" muestra únicamente las actividades desactivadas.
            ->when(
                $filters['inactivas'],
                fn (Builder $q) => $q->where('actividades_cierre.is_active', false),
                fn (Builder $q) => $q->active()
            )
            ->search($filters['search'])
            ->when($filters['area'], fn (Builder $q, $id) => $q->where('id_areas_cierre', $id))
            ->when($filters['responsable'], fn (Builder $q, $id) => $q->whereHas('responsibles', fn ($r) => $r->where('responsables_cierre.id_responsables_cierre', $id)))
            ->orderBy('orden')
            ->orderBy('id_actividades_cierre')
            ->get()
            ->each(fn (ClosingActivity $a) => $a->setRelation('schedule', $schedule));

        $months = $month ? [$month] : array_keys(ClosingDeadline::MONTHS);
        $summary = array_fill_keys(array_keys(self::INDICATOR_FILTERS), 0);

        // Indicadores por actividad (para el resumen y el filtro).
        $keysByActivity = [];

        foreach ($activities as $activity) {
            $byMonth = $activity->deadlinesByMonth();
            $keys = [];

            foreach ($months as $m) {
                $deadline = $byMonth[$m] ?? null;
                $key = $deadline ? $deadline->indicator($today, $days)['key'] : 'sin_fecha';
                $keys[$key] = true;

                if ($deadline && ($deadline->requiere_revision || $deadline->es_propuesta)) {
                    $keys['revision'] = true;
                }

                if ($activity->is_active) {
                    $summary[$key]++;
                    if ($deadline && ($deadline->requiere_revision || $deadline->es_propuesta)) {
                        $summary['revision']++;
                    }
                }
            }

            if ($activity->requiere_revision) {
                $keys['revision'] = true;
            }

            $keysByActivity[$activity->id_actividades_cierre] = $keys;
        }

        $activities = $activities->filter(function (ClosingActivity $activity) use ($filters, $month, $keysByActivity): bool {
            $keys = $keysByActivity[$activity->id_actividades_cierre];

            if ($filters['indicador']) {
                return isset($keys[$filters['indicador']]);
            }

            // Filtro por mes: actividades con vencimiento (fecha o N/A) en ese período.
            if ($month) {
                return isset($activity->deadlinesByMonth()[$month]);
            }

            return true;
        })->values();

        return [$activities, $summary];
    }

    private function cellPayload(ClosingActivity $activity, int $month, string $message, Request $request): array
    {
        $activity->load(['deadlines', 'schedule']);
        $deadline = $activity->deadlinesByMonth()[$month] ?? null;

        // Totales de las tarjetas de indicadores con los mismos filtros de la página.
        $filters = $this->filters(Request::create('/', 'GET', array_filter((array) $request->input('filtros', []), 'is_string')));
        $summary = $filters['inactivas'] ? null : $this->filteredActivities($activity->schedule, $filters, $request->user())[1];

        return [
            'message' => $message,
            'summary' => $summary,
            'warning' => (bool) $deadline?->requiere_revision,
            'html' => view('financial.closing._cell', [
                'activity' => $activity,
                'month' => $month,
                'deadline' => $deadline,
                'today' => today(),
                'days' => ClosingAlert::DAYS_BEFORE,
                'canEditCell' => true,
                'showNotes' => ClosingField::showsInTable('observaciones'),
            ])->render(),
        ];
    }

    private function applyStatus(ClosingDeadline $deadline, ?int $statusId, int $userId): void
    {
        if ($statusId === null) {
            $deadline->id_estados_cierre ??= ClosingStatus::pendingId();

            return;
        }

        if ((int) $deadline->id_estados_cierre === $statusId && $deadline->exists) {
            return;
        }

        $deadline->id_estados_cierre = $statusId;
        $closed = (bool) ClosingStatus::byId($statusId)?->isClosed();
        $deadline->fecha_cumplimiento = $closed ? now() : null;
        $deadline->completado_por = $closed ? $userId : null;
    }

    private function formData(ClosingActivity $activity, int $year): array
    {
        return [
            'activity' => $activity,
            'year' => $year,
            'deadlines' => $activity->exists ? $activity->deadlinesByMonth() : [],
            'users' => User::query()->where('is_active', true)->orderBy('name')->orderBy('last_name')->get(['id', 'name', 'last_name', 'email', 'position']),
            // Usuarios ya asignados (vía su responsable vinculado) y responsables sin usuario activo que se conservan.
            'selectedUsers' => $activity->exists
                ? $activity->responsibles->filter(fn (ClosingResponsible $r) => $r->user?->is_active)->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->values()->all()
                : [],
            // Usuarios en copia (CC) de la actividad.
            'selectedCc' => $activity->exists && ClosingActivity::ccEnabled()
                ? $activity->ccUsers->pluck('id')->map(fn ($id) => (int) $id)->all()
                : [],
            'ccEnabled' => ClosingActivity::ccEnabled(),
            'keptResponsibles' => $activity->exists
                ? $activity->responsibles->reject(fn (ClosingResponsible $r) => $r->user?->is_active)->values()
                : collect(),
            // Usuarios cuyo responsable está desactivado en Ajustes (no reciben alertas).
            'inactiveResponsibleUsers' => array_values(array_diff(
                ClosingResponsible::query()->where('is_active', false)->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
                ClosingResponsible::query()->where('is_active', true)->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
            )),
            'areas' => ClosingArea::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($activity->id_areas_cierre, fn ($o) => $o->orWhere('id_areas_cierre', $activity->id_areas_cierre)))
                ->orderBy('nombre')
                ->get(),
            'sections' => $this->sectionOptions($activity->seccion),
            'startNewSection' => false,
            'statuses' => ClosingStatus::assignable(),
            'customFields' => ClosingField::activeCustom(),
            'sectionField' => ClosingField::system('seccion'),
            'notesField' => ClosingField::system('observaciones'),
        ];
    }

    /** Valida la edición de una actividad (un solo concepto, campos sin prefijo). */
    private function validateActivity(Request $request, ClosingActivity $activity): array
    {
        $customFields = ClosingField::activeCustom();

        $validator = Validator::make(
            $request->all(),
            $this->sectionRules() + $this->conceptRules(''),
            $this->conceptMessages('')
        );

        $validator->after(function ($v) use ($request, $activity, $customFields): void {
            $this->checkSection($v, $request, $activity);
            $this->checkConcept($v, $request->all(), '', '', $activity, $customFields);
        });

        $data = $validator->validate();
        [$section] = $this->resolveSection($request, $activity);

        return $this->normalizeConcept($data, $activity, $customFields) + [
            'anio' => $activity->schedule->anio,
            'seccion' => $section,
        ];
    }

    /**
     * Valida el registro de varios conceptos: comparten año y sección, y cada uno tiene
     * su propia área, responsables, fechas y demás datos (conceptos[n][...]).
     */
    private function validateNewActivities(Request $request): array
    {
        $customFields = ClosingField::activeCustom();

        $validator = Validator::make(
            $request->all(),
            [
                'anio' => 'required|integer|min:2000|max:2100',
                'conceptos' => 'required|array|min:1|max:50',
            ] + $this->sectionRules() + $this->conceptRules('conceptos.*.'),
            [
                'anio.required' => 'El año del cronograma es obligatorio.',
                'conceptos.required' => 'Agrega al menos un concepto.',
                'conceptos.min' => 'Agrega al menos un concepto.',
                'conceptos.max' => 'Puedes registrar máximo 50 conceptos a la vez.',
            ] + $this->conceptMessages('conceptos.*.')
        );

        $validator->after(function ($v) use ($request, $customFields): void {
            $this->checkSection($v, $request);

            $position = 0;
            foreach ((array) $request->input('conceptos', []) as $key => $concept) {
                $position++;
                if (is_array($concept)) {
                    $this->checkConcept($v, $concept, "conceptos.{$key}.", "Concepto {$position}: ", null, $customFields);
                }
            }
        });

        $data = $validator->validate();
        [$section, $existing] = $this->resolveSection($request);

        return [
            'anio' => (int) $data['anio'],
            'seccion' => $section,
            'seccion_existente' => $existing,
            'conceptos' => array_map(
                fn (array $concept) => $this->normalizeConcept($concept, null, $customFields),
                array_values($data['conceptos'])
            ),
        ];
    }

    private function sectionRules(): array
    {
        return [
            'seccion' => 'nullable|string|max:150',
            'nueva_seccion' => 'nullable|string|max:150',
        ];
    }

    /** Reglas de los datos propios de un concepto. $p: '' (edición) o 'conceptos.*.' (registro múltiple). */
    private function conceptRules(string $p): array
    {
        return [
            "{$p}id_areas_cierre" => ['required', 'integer', Rule::exists('areas_cierre', 'id_areas_cierre')],
            "{$p}concepto" => 'required|string|max:2000',
            "{$p}observaciones" => (ClosingField::isRequired('observaciones') ? 'required' : 'nullable') . '|string|max:2000',
            "{$p}usuarios" => 'nullable|array',
            "{$p}usuarios.*" => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            "{$p}copias" => 'nullable|array',
            "{$p}copias.*" => ['integer', Rule::exists('users', 'id')->where('is_active', true)],
            "{$p}responsables" => 'nullable|array',
            "{$p}responsables.*" => ['integer', Rule::exists('responsables_cierre', 'id_responsables_cierre')],
            "{$p}campos" => 'nullable|array',
            "{$p}meses" => 'nullable|array',
            "{$p}meses.*.fecha" => 'nullable|date',
            "{$p}meses.*.fecha_2" => 'nullable|date',
            "{$p}meses.*.no_aplica" => 'nullable|boolean',
            "{$p}meses.*.observaciones" => 'nullable|string|max:1000',
            "{$p}meses.*.id_estados_cierre" => ['nullable', 'integer', Rule::in(ClosingStatus::assignable()->pluck('id_estados_cierre')->all())],
            "{$p}meses.*.validar" => 'nullable|boolean',
        ];
    }

    private function conceptMessages(string $p): array
    {
        // En el registro múltiple cada mensaje indica el número del concepto (:position).
        $text = fn (string $message): string => $p === '' ? Str::ucfirst($message) : "Concepto :position: {$message}";

        return [
            "{$p}concepto.required" => $text('el concepto de la actividad es obligatorio.'),
            "{$p}concepto.max" => $text('el concepto no puede superar 2000 caracteres.'),
            "{$p}observaciones.required" => $text('las observaciones son obligatorias.'),
            "{$p}meses.*.fecha.date" => $text('una de las fechas mensuales no tiene un formato válido.'),
            "{$p}meses.*.fecha_2.date" => $text('una de las segundas fechas mensuales no tiene un formato válido.'),
            "{$p}responsables.*.exists" => $text('uno de los responsables seleccionados no existe.'),
            "{$p}usuarios.*.exists" => $text('uno de los usuarios seleccionados no existe o está inactivo.'),
            "{$p}copias.*.exists" => $text('uno de los usuarios en copia no existe o está inactivo.'),
            "{$p}id_areas_cierre.required" => $text('selecciona un área.'),
            "{$p}id_areas_cierre.exists" => $text('el área seleccionada no existe.'),
        ];
    }

    /** Reglas de negocio de un concepto: se validan junto con las anteriores para mostrar todos los errores a la vez. */
    private function checkConcept($validator, array $input, string $key, string $label, ?ClosingActivity $activity, Collection $customFields): void
    {
        $text = fn (string $message): string => $label === '' ? Str::ucfirst($message) : $label . $message;
        $areaId = is_numeric($input['id_areas_cierre'] ?? null) ? (int) $input['id_areas_cierre'] : null;

        if ($areaId) {
            $area = ClosingArea::find($areaId);
            if ($area && ! $area->is_active && (int) $activity?->id_areas_cierre !== $areaId) {
                $validator->errors()->add("{$key}id_areas_cierre", $text('el área seleccionada está inactiva.'));
            }
        }

        if (empty($input['usuarios']) && empty($input['responsables'])) {
            $validator->errors()->add("{$key}responsables", $text('selecciona al menos un responsable de la lista de usuarios.'));
        }

        foreach ($customFields as $field) {
            $value = $input['campos'][$field->clave] ?? null;
            if ($message = $field->validateValue(is_string($value) ? trim($value) : $value)) {
                $validator->errors()->add("{$key}campos.{$field->clave}", $label . $message);
            }
        }
    }

    private function checkSection($validator, Request $request, ?ClosingActivity $activity = null): void
    {
        if (ClosingField::isRequired('seccion') && $this->resolveSection($request, $activity)[0] === null) {
            $validator->errors()->add('seccion', 'La sección es obligatoria: selecciónala de la lista o crea una nueva.');
        }
    }

    private function normalizeConcept(array $input, ?ClosingActivity $activity, Collection $customFields): array
    {
        $extra = $activity?->campos_extra ?? [];
        foreach ($customFields as $field) {
            $value = $input['campos'][$field->clave] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            $extra[$field->clave] = ($value === '' ? null : $value);
        }

        return [
            'id_areas_cierre' => (int) $input['id_areas_cierre'],
            'concepto' => trim($input['concepto']),
            'observaciones' => filled($input['observaciones'] ?? null) ? trim($input['observaciones']) : null,
            'campos_extra' => array_filter($extra, fn ($v) => $v !== null) ?: null,
            'usuarios' => $input['usuarios'] ?? [],
            'copias' => $input['copias'] ?? [],
            'responsables' => $input['responsables'] ?? [],
            'meses' => $input['meses'] ?? [],
        ];
    }

    /**
     * Sección elegida en la lista o escrita con "+ Nueva sección". Si el nombre nuevo ya existe
     * (sin importar mayúsculas, tildes o espacios) se reutiliza la existente para no duplicarla.
     *
     * @return array{0:?string, 1:bool} [sección, si el nombre nuevo correspondía a una sección existente]
     */
    private function resolveSection(Request $request, ?ClosingActivity $activity = null): array
    {
        if (! ClosingField::isEnabled('seccion')) {
            return [$activity?->seccion, false];
        }

        $text = fn (string $key): string => ClosingResponsible::clean(is_string($request->input($key)) ? $request->input($key) : '');
        $new = $text('nueva_seccion');
        $name = $new !== '' ? $new : $text('seccion');

        if ($name === '') {
            return [null, false];
        }

        $existing = $this->existingSection($name);

        return [$existing ?? mb_strtoupper($name), $new !== '' && $existing !== null];
    }

    private function existingSection(string $name): ?string
    {
        $key = ClosingResponsible::normalize($name);

        return $this->sectionOptions()->first(fn (string $section) => ClosingResponsible::normalize($section) === $key);
    }

    /** Secciones registradas (de todos los años), sin repetir. */
    private function sectionOptions(?string $current = null): Collection
    {
        return ClosingActivity::query()
            ->whereNotNull('seccion')
            ->where('seccion', '!=', '')
            ->distinct()
            ->pluck('seccion')
            ->push($current)
            ->filter()
            ->unique(fn (string $section) => ClosingResponsible::normalize($section))
            ->sort(fn (string $a, string $b) => strnatcasecmp($a, $b))
            ->values();
    }

    private function scheduleUrl(int $year, ?string $section): string
    {
        return route('financial.closing.index', ['anio' => $year]) . ($section ? '#' . ClosingActivity::sectionAnchor($section) : '');
    }

    /** Guarda responsables y los 12 vencimientos mensuales del formulario. */
    private function saveActivityDetails(ClosingActivity $activity, array $data, int $userId): void
    {
        // Responsables sin usuario activo: solo se conservan los que ya estaban asignados a la actividad.
        $current = $activity->responsibles()->pluck('responsables_cierre.id_responsables_cierre')->map(fn ($id) => (int) $id)->all();
        $ids = collect($data['responsables'] ?? [])->map(fn ($id) => (int) $id)->intersect($current);

        // Usuarios de ColvaOne: cada uno se asigna mediante su responsable vinculado (se crea si no existe).
        User::query()->whereKey($data['usuarios'] ?? [])->where('is_active', true)->get()
            ->each(fn (User $user) => $ids->push(ClosingResponsible::forUser($user, $userId)->id_responsables_cierre));

        $activity->responsibles()->sync($ids->unique()->values()->all());

        // Usuarios en copia (CC).
        if (ClosingActivity::ccEnabled()) {
            $activity->ccUsers()->sync(
                User::query()->whereKey($data['copias'] ?? [])->where('is_active', true)->pluck('id')->all()
            );
        }

        $existing = $activity->deadlines()->get()->keyBy('mes');
        $year = $data['anio'];

        foreach (array_keys(ClosingDeadline::MONTHS) as $month) {
            $input = $data['meses'][$month] ?? [];
            $notApplicable = ! empty($input['no_aplica']);
            $date = ! $notApplicable && filled($input['fecha'] ?? null) ? Carbon::parse($input['fecha'])->startOfDay() : null;
            $date2 = ! $notApplicable && filled($input['fecha_2'] ?? null) ? Carbon::parse($input['fecha_2'])->startOfDay() : null;
            [$date, $date2] = $this->normalizeDates($date, $date2);
            $notes = filled($input['observaciones'] ?? null) ? trim($input['observaciones']) : null;
            /** @var ClosingDeadline|null $deadline */
            $deadline = $existing->get($month);

            if (! $notApplicable && ! $date && ! $notes) {
                $deadline?->delete();
                continue;
            }

            $deadline ??= new ClosingDeadline(['id_actividades_cierre' => $activity->id_actividades_cierre, 'mes' => $month]);
            $dateChanged = $deadline->fecha_vencimiento?->toDateString() !== $date?->toDateString();
            $secondChanged = $deadline->fecha_vencimiento_2?->toDateString() !== $date2?->toDateString();

            $deadline->fill([
                'fecha_vencimiento' => $date?->toDateString(),
                'no_aplica' => $notApplicable,
                'observaciones' => $notes,
                'updated_by' => $userId,
            ]);
            if (ClosingDeadline::secondDateEnabled()) {
                $deadline->fecha_vencimiento_2 = $date2?->toDateString();
            }

            if ($dateChanged || ! $deadline->exists) {
                $deadline->es_calculada = false;
                $deadline->formula_origen = null;
                $deadline->es_propuesta = false;
            }

            if ($dateChanged || $secondChanged || ! $deadline->exists) {
                [$review, $note] = $this->periodReview([$date, $date2], $month, $year);
                $deadline->requiere_revision = $review && empty($input['validar']);
                $deadline->nota_revision = $deadline->requiere_revision ? $note : null;
            }

            if (! empty($input['validar'])) {
                $deadline->requiere_revision = false;
                $deadline->nota_revision = null;
                $deadline->es_propuesta = false;
            }

            $statusId = isset($input['id_estados_cierre']) && $input['id_estados_cierre'] !== '' ? (int) $input['id_estados_cierre'] : null;
            $existed = $deadline->exists;
            $previousStatus = $existed ? (int) $deadline->getOriginal('id_estados_cierre') : null;
            $this->applyStatus($deadline, $statusId, $userId);
            $deadline->save();
            $this->statusNotifier?->record($deadline, $previousStatus, $existed);
        }
    }

    /**
     * Fecha principal y segunda fecha del mes: si solo se diligenció la segunda pasa a ser la
     * principal, y si ambas son iguales se conserva una sola (evita alertas duplicadas).
     *
     * @return array{0:?Carbon, 1:?Carbon}
     */
    private function normalizeDates(?Carbon $date, ?Carbon $date2): array
    {
        if (! ClosingDeadline::secondDateEnabled()) {
            return [$date, null];
        }

        if (! $date) {
            return [$date2, null];
        }

        return [$date, $date2 && ! $date2->isSameDay($date) ? $date2 : null];
    }

    /**
     * Revisión por fecha fuera del período, considerando ambas fechas del mes.
     *
     * @param  array<int, ?Carbon>  $dates
     * @return array{0:bool, 1:?string}
     */
    private function periodReview(array $dates, int $month, int $year): array
    {
        foreach (array_filter($dates) as $date) {
            if (ClosingDeadline::isOutsidePeriod($date, $month, $year)) {
                return [true, ClosingDeadline::periodNote($date, $month, $year)];
            }
        }

        return [false, null];
    }

    private function nextOrder(ClosingSchedule $schedule, ?string $section): int
    {
        // Las actividades nuevas se ubican al final de su sección (o del bloque general).
        $last = $schedule->activities()
            ->when($section, fn ($q) => $q->where('seccion', $section), fn ($q) => $q->whereNull('seccion'))
            ->max('orden');

        if ($last === null) {
            return (int) $schedule->activities()->max('orden') + 1;
        }

        $schedule->activities()->where('orden', '>', $last)->increment('orden');

        return $last + 1;
    }

    private function download($spreadsheet, string $filename): BinaryFileResponse
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'closing_xlsx_');
        (new Xlsx($spreadsheet))->save($tempFile);
        $spreadsheet->disconnectWorksheets();

        return response()->download($tempFile, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ])->deleteFileAfterSend(true);
    }
}
