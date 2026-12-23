<?php

namespace App\Http\Controllers;

use App\Models\ClosingActivity;
use App\Models\ClosingArea;
use App\Models\ClosingAreaAlias;
use App\Models\ClosingDeadline;
use App\Models\ClosingField;
use App\Models\ClosingResponsible;
use App\Models\ClosingResponsibleAlias;
use App\Models\ClosingSchedule;
use App\Models\ClosingStatus;
use App\Models\User;
use App\Services\ClosingAlertScheduler;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Financiera → Cronograma Cierre → Ajustes.
 */
class ClosingScheduleSettingsController extends Controller
{
    public const TABS = [
        'anios' => ['label' => 'Años', 'icon' => 'calendar-days'],
        'areas' => ['label' => 'Áreas', 'icon' => 'building-2'],
        'responsables' => ['label' => 'Responsables y correos', 'icon' => 'users'],
        'campos' => ['label' => 'Campos', 'icon' => 'list-plus'],
        'estados' => ['label' => 'Estados', 'icon' => 'tags'],
    ];

    public function index(Request $request): View
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'anios';
        $search = trim((string) $request->query('buscar', ''));

        if ($tab === 'estados') {
            // Las condiciones calculadas siempre quedan disponibles para configurar su color.
            ClosingStatus::ensureConditions();
        }

        $responsibles = ClosingResponsible::query()
            ->with(['user', 'aliases'])
            ->withCount('activities')
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $s) => $s->where('nombre', 'like', "%{$search}%")->orWhere('correos', 'like', "%{$search}%")))
            ->orderBy('nombre')
            ->get();

        return view('financial.closing.settings', [
            'tab' => $tab,
            'tabs' => self::TABS,
            'search' => $search,
            'schedules' => ClosingSchedule::query()
                ->withCount(['activities', 'deadlines'])
                ->withCount(['deadlines as proposals_count' => fn ($q) => $q->where('es_propuesta', true)])
                ->orderByDesc('anio')
                ->get(),
            'areas' => ClosingArea::query()->with('aliases')->withCount('activities')->orderBy('nombre')->get(),
            'responsibles' => $responsibles,
            'mergeOptions' => $search === '' ? $responsibles : ClosingResponsible::query()->withCount('activities')->orderBy('nombre')->get(),
            'withoutEmail' => ClosingResponsible::query()->with('user')->active()->get()->filter(fn ($r) => $r->alertEmails() === [])->count(),
            'users' => User::query()->where('is_active', true)->orderBy('name')->orderBy('last_name')->get(['id', 'name', 'last_name', 'email', 'position']),
            'linkedUserIds' => ClosingResponsible::query()->where('is_active', true)->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all(),
            'systemFields' => ClosingField::query()->where('es_sistema', true)->orderBy('orden')->get(),
            'customFields' => ClosingField::query()->custom()->orderBy('orden')->orderBy('id_campos_cierre')->get(),
            'statuses' => ClosingStatus::query()->where('tipo', '!=', ClosingStatus::TYPE_COMPUTED)->withCount('deadlines')->orderBy('orden')->orderBy('id_estados_cierre')->get(),
            // Condiciones calculadas, en el orden en que el sistema las evalúa.
            'conditions' => collect(ClosingStatus::CONDITIONS)->map(fn (array $c, string $key) => [
                'key' => $key,
                'regla' => $c['regla'],
                'status' => ClosingStatus::byKey($c['clave']),
                'default' => $c,
            ]),
        ]);
    }

    // ------------------------------------------------------------------ Años

    public function storeYear(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'anio' => ['required', 'integer', 'min:2000', 'max:2100', Rule::unique('cronogramas_cierre', 'anio')],
            'copiar_de' => ['nullable', 'integer', Rule::exists('cronogramas_cierre', 'id_cronogramas_cierre')],
            'fechas' => ['nullable', Rule::in(['ninguna', 'proponer'])],
        ], [
            'anio.required' => 'Indica el año del nuevo cronograma.',
            'anio.unique' => 'Ya existe un cronograma para ese año.',
        ]);

        $userId = $request->user()->id;
        $year = (int) $data['anio'];
        $copied = 0;

        DB::transaction(function () use ($data, $userId, $year, &$copied): void {
            $schedule = ClosingSchedule::forYear($year, $userId);

            if (empty($data['copiar_de'])) {
                return;
            }

            $source = ClosingSchedule::query()->findOrFail($data['copiar_de']);
            $offset = $year - $source->anio;
            $propose = ($data['fechas'] ?? 'ninguna') === 'proponer';

            $activities = $source->activities()->active()->with(['responsibles', 'deadlines'])->orderBy('orden')->get();

            foreach ($activities as $activity) {
                /** @var ClosingActivity $copy */
                $copy = $schedule->activities()->create([
                    'id_areas_cierre' => $activity->id_areas_cierre,
                    'seccion' => $activity->seccion,
                    'concepto' => $activity->concepto,
                    'observaciones' => $activity->observaciones,
                    'campos_extra' => $activity->campos_extra,
                    'orden' => $activity->orden,
                    'is_active' => true,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
                $copy->responsibles()->sync($activity->responsibles->pluck('id_responsables_cierre')->all());
                // También se conservan los usuarios en copia (CC).
                if (ClosingActivity::ccEnabled()) {
                    $copy->ccUsers()->sync($activity->ccUsers()->pluck('users.id')->all());
                }
                $copied++;

                if (! $propose) {
                    continue;
                }

                // Las fechas se proponen desplazadas al nuevo año y quedan pendientes de validación (sin alertas).
                foreach ($activity->deadlines as $deadline) {
                    $date = $deadline->fecha_vencimiento?->copy()->addYears($offset);
                    $date2 = $deadline->fecha_vencimiento_2?->copy()->addYears($offset);

                    $copy->deadlines()->create([
                        'mes' => $deadline->mes,
                        'fecha_vencimiento' => $deadline->no_aplica ? null : $date?->toDateString(),
                        ...(ClosingDeadline::secondDateEnabled() ? ['fecha_vencimiento_2' => $deadline->no_aplica ? null : $date2?->toDateString()] : []),
                        'no_aplica' => $deadline->no_aplica,
                        'observaciones' => $deadline->observaciones,
                        'es_propuesta' => ! $deadline->no_aplica && $date !== null,
                        'requiere_revision' => ! $deadline->no_aplica && $date !== null,
                        'nota_revision' => ! $deadline->no_aplica && $date !== null
                            ? "Fecha propuesta a partir del cronograma {$source->anio}. Valídela para activar las alertas."
                            : null,
                        'updated_by' => $userId,
                    ]);
                }
            }
        });

        $message = "Cronograma {$year} creado.";
        if ($copied) {
            $message .= " Se copiaron {$copied} actividades" . (($data['fechas'] ?? '') === 'proponer'
                ? ' con fechas propuestas que deben validarse antes de generar alertas.'
                : ' sin fechas de vencimiento.');
        }

        return redirect()->route('financial.closing.settings.index', ['tab' => 'anios'])->with('success', $message);
    }

    public function toggleYear(Request $request, ClosingSchedule $schedule, ClosingAlertScheduler $scheduler): RedirectResponse
    {
        $schedule->update(['is_active' => ! $schedule->is_active, 'updated_by' => $request->user()->id]);
        $schedule->activities()->get()->each(fn (ClosingActivity $a) => $scheduler->syncActivity($a));

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'anios'])
            ->with('success', "Cronograma {$schedule->anio} " . ($schedule->is_active ? 'activado.' : 'desactivado: no generará alertas.'));
    }

    public function validateProposals(Request $request, ClosingSchedule $schedule): RedirectResponse
    {
        $deadlines = $schedule->deadlines()->where('es_propuesta', true)->get();

        foreach ($deadlines as $deadline) {
            $outside = ClosingDeadline::isOutsidePeriod($deadline->fecha_vencimiento, $deadline->mes, $schedule->anio);
            $deadline->update([
                'es_propuesta' => false,
                'requiere_revision' => $outside,
                'nota_revision' => $outside ? ClosingDeadline::periodNote($deadline->fecha_vencimiento, $deadline->mes, $schedule->anio) : null,
                'updated_by' => $request->user()->id,
            ]);
        }

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'anios'])
            ->with('success', "Se validaron {$deadlines->count()} fechas propuestas del cronograma {$schedule->anio}; sus alertas quedaron programadas.");
    }

    // ------------------------------------------------------------------ Áreas

    public function storeArea(Request $request): RedirectResponse
    {
        $data = $request->validate(['nombre' => 'required|string|max:200'], ['nombre.required' => 'El nombre del área es obligatorio.']);

        if (ClosingArea::query()->where('nombre_normalizado', ClosingResponsible::normalize($data['nombre']))->exists()) {
            return back()->withErrors(['nombre' => 'Ya existe un área con ese nombre.'])->withInput();
        }

        ClosingArea::query()->create($data + ['is_active' => true, 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
        ClosingAreaAlias::query()->where('nombre_normalizado', ClosingResponsible::normalize($data['nombre']))->delete();

        return redirect()->route('financial.closing.settings.index', ['tab' => 'areas'])->with('success', 'Área creada correctamente.');
    }

    public function updateArea(Request $request, ClosingArea $area): RedirectResponse
    {
        $data = $request->validate(['nombre' => 'required|string|max:200'], ['nombre.required' => 'El nombre del área es obligatorio.']);

        $duplicate = ClosingArea::query()
            ->where('nombre_normalizado', ClosingResponsible::normalize($data['nombre']))
            ->whereKeyNot($area->getKey())
            ->exists();

        if ($duplicate) {
            return back()->withErrors(['nombre' => 'Ya existe otra área con ese nombre.'])->withInput();
        }

        $oldName = $area->nombre;
        $area->update($data + ['updated_by' => $request->user()->id]);
        ClosingAreaAlias::query()->where('nombre_normalizado', $area->nombre_normalizado)->delete();
        // El nombre anterior queda como alias: el Excel sin corregir se seguirá importando en esta área.
        ClosingArea::rememberAlias($oldName, $area, $request->user()->id);

        return redirect()->route('financial.closing.settings.index', ['tab' => 'areas'])->with('success', "Área \"{$area->nombre}\" actualizada.");
    }

    /**
     * Fusiona áreas duplicadas o mal escritas: las actividades de todos los años pasan al
     * área de destino, las de origen se eliminan y su nombre queda como alias para la importación.
     */
    public function mergeAreas(Request $request): RedirectResponse
    {
        $table = (new ClosingArea())->getTable();
        $data = $request->validate([
            'origen' => 'required|array|min:1',
            'origen.*' => ['integer', 'distinct', Rule::exists($table, 'id_areas_cierre')],
            'destino' => ['required', 'integer', Rule::exists($table, 'id_areas_cierre')],
        ], [
            'origen.required' => 'Selecciona al menos un área para fusionar.',
            'destino.required' => 'Selecciona el área que se conserva.',
            'origen.*.exists' => 'Una de las áreas a fusionar ya no existe.',
            'destino.exists' => 'El área de destino ya no existe.',
        ]);

        $sourceIds = array_map('intval', $data['origen']);
        $targetId = (int) $data['destino'];

        if (in_array($targetId, $sourceIds, true)) {
            return back()
                ->withErrors(['destino' => 'El área que se conserva no puede estar también entre las áreas a fusionar.'])
                ->withInput()
                ->with('merge_open', true);
        }

        $userId = $request->user()->id;

        [$sources, $target, $activitiesCount] = DB::transaction(function () use ($sourceIds, $targetId, $userId): array {
            $sources = ClosingArea::query()->whereKey($sourceIds)->orderBy('nombre')->get();
            $target = ClosingArea::query()->findOrFail($targetId);

            $activitiesCount = ClosingActivity::query()
                ->whereIn('id_areas_cierre', $sourceIds)
                ->update(['id_areas_cierre' => $targetId, 'updated_by' => $userId, 'updated_at' => now()]);

            // Los alias de las áreas fusionadas y sus nombres apuntan ahora al destino.
            ClosingAreaAlias::query()->whereIn('id_areas_cierre', $sourceIds)->update(['id_areas_cierre' => $targetId]);
            ClosingArea::query()->whereKey($sourceIds)->delete();

            foreach ($sources as $source) {
                ClosingArea::rememberAlias($source->nombre, $target, $userId);
            }

            return [$sources, $target, $activitiesCount];
        });

        $from = $sources->pluck('nombre')->map(fn ($n) => "\"{$n}\"")->implode(', ');

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'areas'])
            ->with('success', "Se fusionó {$from} en \"{$target->nombre}\" ({$activitiesCount} actividad(es) movidas).");
    }

    public function destroyAreaAlias(ClosingAreaAlias $alias): RedirectResponse
    {
        $alias->delete();

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'areas'])
            ->with('success', "Se quitó el nombre anterior \"{$alias->nombre}\".");
    }

    public function toggleArea(Request $request, ClosingArea $area): RedirectResponse
    {
        $area->update(['is_active' => ! $area->is_active, 'updated_by' => $request->user()->id]);

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'areas'])
            ->with('success', "Área \"{$area->nombre}\" " . ($area->is_active ? 'activada.' : 'desactivada: no se podrá asignar a nuevas actividades.'));
    }

    // ------------------------------------------------------------------ Responsables

    /** Registra como responsable a un usuario de ColvaOne: nombre y correo se toman del usuario. */
    public function storeResponsible(Request $request): RedirectResponse
    {
        $data = $this->validateResponsible($request, true);
        $user = User::query()->findOrFail($data['user_id']);

        $existing = ClosingResponsible::query()->where('user_id', $user->id)->where('is_active', true)->first();
        if ($existing) {
            return back()->withErrors(['user_id' => "{$existing->nombre} ya está registrado como responsable."])->withInput();
        }

        $responsible = ClosingResponsible::forUser($user, $request->user()->id);
        $responsible->update([
            'is_active' => true,
            'correos' => $this->mergeEmails($responsible->correos, $data['correos']),
            'updated_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'responsables'])
            ->with('success', "Responsable \"{$responsible->nombre}\" agregado. Recibirá las alertas en " . implode(', ', $responsible->load('user')->alertEmails()) . '.');
    }

    /** Vincula (o cambia) el usuario de ColvaOne del responsable y sus correos adicionales. */
    public function updateResponsible(Request $request, ClosingResponsible $responsible): RedirectResponse
    {
        $data = $this->validateResponsible($request, false);
        $userId = $request->user()->id;

        if ($data['user_id']) {
            $other = ClosingResponsible::query()->where('user_id', $data['user_id'])->whereKeyNot($responsible->getKey())->first();
            if ($other) {
                return back()->withErrors(['user_id' => "Ese usuario ya está vinculado al responsable \"{$other->nombre}\". Usa \"Fusionar o reemplazar responsables\" para unirlos."])->withInput();
            }

            $responsible->linkUser(User::query()->findOrFail($data['user_id']), $userId);
        } elseif ($responsible->user_id) {
            $responsible->user_id = null;
        }

        $responsible->correos = $data['correos'];
        $responsible->updated_by = $userId;
        $responsible->save();

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'responsables', 'buscar' => $request->input('buscar')])
            ->with('success', "Responsable \"{$responsible->nombre}\" actualizado.");
    }

    /**
     * Fusiona o reemplaza responsables: las actividades de los responsables de origen pasan a
     * los de destino, los de origen se eliminan y su nombre queda como alias para que la
     * próxima importación del Excel no los vuelva a crear.
     */
    public function mergeResponsibles(Request $request): RedirectResponse
    {
        $table = (new ClosingResponsible())->getTable();
        $data = $request->validate([
            'origen' => 'required|array|min:1',
            'origen.*' => ['integer', 'distinct', Rule::exists($table, 'id_responsables_cierre')],
            'destino' => 'required|array|min:1',
            'destino.*' => ['integer', 'distinct', Rule::exists($table, 'id_responsables_cierre')],
        ], [
            'origen.required' => 'Selecciona al menos un responsable para reemplazar.',
            'destino.required' => 'Selecciona al menos un responsable de destino.',
            'origen.*.exists' => 'Uno de los responsables a reemplazar ya no existe.',
            'destino.*.exists' => 'Uno de los responsables de destino ya no existe.',
        ]);

        $sourceIds = array_map('intval', $data['origen']);
        $targetIds = array_map('intval', $data['destino']);

        if (array_intersect($sourceIds, $targetIds)) {
            return back()
                ->withErrors(['destino' => 'Un responsable no puede estar a la vez en "reemplazar" y en "reemplazar por".'])
                ->withInput()
                ->with('merge_open', true);
        }

        $userId = $request->user()->id;

        [$sources, $targets, $activitiesCount] = DB::transaction(function () use ($sourceIds, $targetIds, $userId): array {
            $sources = ClosingResponsible::query()->with('aliases')->whereKey($sourceIds)->orderBy('nombre')->get();
            $targets = ClosingResponsible::query()->whereKey($targetIds)->orderBy('nombre')->get();

            $activities = ClosingActivity::query()
                ->whereHas('responsibles', fn (Builder $q) => $q->whereKey($sourceIds))
                ->get();

            foreach ($activities as $activity) {
                $activity->responsibles()->syncWithoutDetaching($targetIds);
                $activity->responsibles()->detach($sourceIds);
            }

            // Con un solo destino, este hereda los correos y el usuario de los reemplazados si no tenía.
            if ($targets->count() === 1) {
                $target = $targets->first();
                $emails = collect(ClosingResponsible::parseEmails($target->correos))
                    ->merge($sources->flatMap(fn (ClosingResponsible $s) => ClosingResponsible::parseEmails($s->correos)))
                    ->unique()
                    ->values();
                $users = $sources->pluck('user_id')->filter()->unique();

                $target->correos = $emails->isNotEmpty() ? Str::limit($emails->implode(', '), 1000, '') : null;
                $target->user_id = $target->user_id ?: ($users->count() === 1 ? $users->first() : null);
                $target->updated_by = $userId;
                $target->save();
            }

            // Alias: el nombre del reemplazado y sus alias anteriores apuntan ahora a los destinos.
            $aliasNames = $sources->flatMap(fn (ClosingResponsible $s) => $s->aliases->pluck('nombre')->prepend($s->nombre))
                ->unique(fn ($name) => ClosingResponsible::normalize($name));

            foreach ($aliasNames as $name) {
                foreach ($targets as $target) {
                    if (ClosingResponsible::normalize($name) === $target->nombre_normalizado) {
                        continue;
                    }

                    ClosingResponsibleAlias::query()->firstOrCreate(
                        ['nombre_normalizado' => ClosingResponsible::normalize($name), 'id_responsables_cierre' => $target->id_responsables_cierre],
                        ['nombre' => $name, 'created_by' => $userId]
                    );
                }
            }

            ClosingResponsible::query()->whereKey($sourceIds)->delete();

            return [$sources, $targets, $activities->count()];
        });

        $from = $sources->pluck('nombre')->map(fn ($n) => "\"{$n}\"")->implode(', ');
        $to = $targets->pluck('nombre')->map(fn ($n) => "\"{$n}\"")->implode(', ');

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'responsables'])
            ->with('success', "Se reemplazó {$from} por {$to} en {$activitiesCount} actividad(es).");
    }

    public function destroyAlias(ClosingResponsibleAlias $alias): RedirectResponse
    {
        $alias->delete();

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'responsables'])
            ->with('success', "Se quitó el nombre anterior \"{$alias->nombre}\".");
    }

    public function toggleResponsible(Request $request, ClosingResponsible $responsible): RedirectResponse
    {
        $responsible->update(['is_active' => ! $responsible->is_active, 'updated_by' => $request->user()->id]);

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'responsables'])
            ->with('success', "Responsable \"{$responsible->nombre}\" " . ($responsible->is_active ? 'activado.' : 'desactivado: dejará de recibir alertas.'));
    }

    // ------------------------------------------------------------------ Campos

    public function storeField(Request $request): RedirectResponse
    {
        $data = $this->validateField($request);
        $key = Str::slug($data['etiqueta'], '_');
        $base = $key !== '' ? Str::limit($key, 50, '') : 'campo';
        $key = $base;
        $i = 2;

        while (ClosingField::query()->where('clave', $key)->exists() || in_array($key, ['area', 'responsables', 'concepto', 'meses', 'seccion', 'observaciones'], true)) {
            $key = "{$base}_{$i}";
            $i++;
        }

        ClosingField::query()->create($data + [
            'clave' => $key,
            'es_sistema' => false,
            'es_esencial' => false,
            'is_active' => true,
            'orden' => (int) ClosingField::query()->max('orden') + 1,
        ]);

        return redirect()->route('financial.closing.settings.index', ['tab' => 'campos'])->with('success', "Campo \"{$data['etiqueta']}\" creado.");
    }

    public function updateField(Request $request, ClosingField $field): RedirectResponse
    {
        if ($field->es_esencial) {
            return back()->with('error', 'Los campos esenciales del cronograma no se pueden modificar para no afectar la importación.');
        }

        if ($field->es_sistema) {
            // Sección y Observaciones: solo se configura si son obligatorias y si se muestran en la tabla.
            $field->update([
                'obligatorio' => $request->boolean('obligatorio'),
                'mostrar_en_tabla' => $request->boolean('mostrar_en_tabla'),
            ]);
        } else {
            $field->update($this->validateField($request));
        }

        return redirect()->route('financial.closing.settings.index', ['tab' => 'campos'])->with('success', "Campo \"{$field->etiqueta}\" actualizado.");
    }

    public function toggleField(ClosingField $field): RedirectResponse
    {
        if ($field->es_esencial) {
            return back()->with('error', 'Los campos esenciales del cronograma no se pueden desactivar.');
        }

        $field->update(['is_active' => ! $field->is_active]);

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'campos'])
            ->with('success', "Campo \"{$field->etiqueta}\" " . ($field->is_active ? 'activado.' : 'desactivado. Los valores registrados se conservan.'));
    }

    // ------------------------------------------------------------------ Estados

    public function storeStatus(Request $request): RedirectResponse
    {
        $data = $this->validateStatus($request);
        $key = Str::slug($data['nombre'], '_') ?: 'estado';
        $base = Str::limit($key, 40, '');
        $i = 2;

        while (ClosingStatus::query()->where('clave', $key)->exists()) {
            $key = "{$base}_{$i}";
            $i++;
        }

        ClosingStatus::query()->create($data + [
            'clave' => $key,
            'es_sistema' => false,
            'is_active' => true,
            'orden' => (int) ClosingStatus::query()->max('orden') + 1,
        ]);

        return redirect()->route('financial.closing.settings.index', ['tab' => 'estados'])->with('success', "Estado \"{$data['nombre']}\" creado.");
    }

    public function updateStatus(Request $request, ClosingStatus $status, ClosingAlertScheduler $scheduler): RedirectResponse
    {
        $data = $this->validateStatus($request, $status);
        $typeChanged = isset($data['tipo']) && $data['tipo'] !== $status->tipo;

        $status->update($data);

        if ($typeChanged) {
            ClosingStatus::flushCache();
            $scheduler->syncAll();
        }

        return redirect()->route('financial.closing.settings.index', ['tab' => 'estados'])->with('success', "Estado \"{$status->nombre}\" actualizado.");
    }

    public function toggleStatus(ClosingStatus $status): RedirectResponse
    {
        if ($status->es_sistema) {
            return back()->with('error', 'Los estados del sistema (Pendiente, Completado) y las condiciones calculadas no se pueden desactivar.');
        }

        $status->update(['is_active' => ! $status->is_active]);

        return redirect()
            ->route('financial.closing.settings.index', ['tab' => 'estados'])
            ->with('success', "Estado \"{$status->nombre}\" " . ($status->is_active ? 'activado.' : 'desactivado: no se podrá asignar a nuevos vencimientos.'));
    }

    // ------------------------------------------------------------------ Validaciones

    private function validateResponsible(Request $request, bool $userRequired): array
    {
        $data = $request->validate([
            'user_id' => [$userRequired ? 'required' : 'nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'correos' => 'nullable|string|max:1000',
        ], [
            'user_id.required' => 'Selecciona un usuario de ColvaOne.',
            'user_id.exists' => 'El usuario seleccionado no existe o está inactivo.',
        ]);

        $emails = ClosingResponsible::parseEmails($data['correos'] ?? '');
        $invalid = array_filter($emails, fn ($email) => ! filter_var($email, FILTER_VALIDATE_EMAIL));

        if ($invalid) {
            throw \Illuminate\Validation\ValidationException::withMessages(['correos' => 'Correos no válidos: ' . implode(', ', $invalid)]);
        }

        return [
            'user_id' => isset($data['user_id']) ? (int) $data['user_id'] : null,
            'correos' => $emails ? implode(', ', $emails) : null,
        ];
    }

    private function mergeEmails(?string ...$lists): ?string
    {
        $emails = collect($lists)->flatMap(fn ($list) => ClosingResponsible::parseEmails($list))->unique()->values();

        return $emails->isNotEmpty() ? $emails->implode(', ') : null;
    }

    private function validateField(Request $request): array
    {
        $data = $request->validate([
            'etiqueta' => 'required|string|max:120',
            'tipo' => ['required', Rule::in(array_keys(ClosingField::TYPES))],
            'opciones' => 'nullable|string|max:5000',
        ], [
            'etiqueta.required' => 'El nombre del campo es obligatorio.',
            'tipo.in' => 'El tipo de campo no es válido.',
        ]);

        $options = collect(preg_split('/\R/u', (string) ($data['opciones'] ?? '')) ?: [])
            ->map(fn ($o) => trim($o))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($data['tipo'] === 'seleccion' && count($options) < 1) {
            throw \Illuminate\Validation\ValidationException::withMessages(['opciones' => 'Una lista de opciones necesita al menos una opción (una por línea).']);
        }

        return [
            'etiqueta' => trim($data['etiqueta']),
            'tipo' => $data['tipo'],
            'opciones' => $data['tipo'] === 'seleccion' ? $options : null,
            'obligatorio' => $request->boolean('obligatorio'),
            'mostrar_en_tabla' => $request->boolean('mostrar_en_tabla'),
        ];
    }

    private function validateStatus(Request $request, ?ClosingStatus $status = null): array
    {
        // Condiciones calculadas (Vencido, Vence hoy...): el sistema decide cuándo aplican;
        // desde Ajustes solo se cambia su color.
        if ($status?->isComputed()) {
            $data = $request->validate(
                ['color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/']],
                ['color.regex' => 'El color debe tener el formato #RRGGBB.']
            );

            return ['color' => mb_strtolower($data['color'])];
        }

        $rules = [
            'nombre' => 'required|string|max:100',
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'orden' => 'nullable|integer|min:0|max:999',
        ];

        // El tipo de los estados del sistema es fijo.
        if (! $status?->es_sistema) {
            $rules['tipo'] = ['required', Rule::in([ClosingStatus::TYPE_OPEN, ClosingStatus::TYPE_CLOSED])];
        }

        $data = $request->validate($rules, [
            'nombre.required' => 'El nombre del estado es obligatorio.',
            'color.regex' => 'El color debe tener el formato #RRGGBB.',
            'tipo.in' => 'El tipo de estado no es válido.',
        ]);

        $data['nombre'] = trim($data['nombre']);
        $data['color'] = mb_strtolower($data['color']);
        $data['orden'] = (int) ($data['orden'] ?? $status?->orden ?? 0);

        return $data;
    }
}
