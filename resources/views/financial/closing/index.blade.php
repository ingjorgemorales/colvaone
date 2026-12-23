<x-layouts.app title="Cronograma Cierre | {{ config('app.name') }}" heading="Financiera" subheading="Cronograma de cierre contable">
    @include('financial.closing._styles')

    <style>
        /*
         * Responsividad de la grilla
         * - Los anchos de columna se definen una sola vez (variables + <colgroup>) con table-layout: fixed,
         *   así encabezados y datos quedan siempre alineados y ninguna columna se comprime.
         * - Las columnas fijas (sticky) dependen del ancho disponible de la tarjeta (container queries),
         *   no del ancho de la ventana, para considerar también el menú lateral:
         *     · Angosto (celulares / tablets en vertical): solo "Concepto" queda fija.
         *     · Medio (tablets / portátiles):              solo "Concepto" queda fija, columnas más anchas.
         *     · Amplio (escritorio):                       Área, Responsable y Concepto quedan fijas.
         * - Siempre hay scroll horizontal para recorrer los 12 meses.
         */
        .grid-card { padding: 0; container-type: inline-size; container-name: closing-grid; }
        .grid-wrap {
            --w-area: 104px; --w-resp: 124px; --w-concept: 150px; --w-month: 98px;
            width: 100%; overflow: auto; max-height: 75vh; -webkit-overflow-scrolling: touch; overscroll-behavior-x: contain;
            scrollbar-width: thin; scrollbar-color: #9bb8db #f1f5f9;
        }
        .grid-wrap::-webkit-scrollbar { height: 10px; width: 10px; }
        .grid-wrap::-webkit-scrollbar-track { background: #f1f5f9; }
        .grid-wrap::-webkit-scrollbar-thumb { background: #9bb8db; border-radius: 999px; border: 2px solid #f1f5f9; }

        .closing-grid {
            border-collapse: separate; border-spacing: 0; table-layout: fixed; font-size: 12px;
            width: calc(var(--w-area) + var(--w-resp) + var(--w-concept) + (12 * var(--w-month))); min-width: 100%;
        }
        .closing-grid col.c-area { width: var(--w-area); }
        .closing-grid col.c-resp { width: var(--w-resp); }
        .closing-grid col.c-concept { width: var(--w-concept); }
        .closing-grid col.c-month { width: var(--w-month); }
        .closing-grid th, .closing-grid td { border-right: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0; overflow-wrap: anywhere; word-break: normal; }
        .closing-grid thead th {
            position: sticky; top: 0; z-index: 3; background: #dbe7f5; color: #0f2f52; font-weight: 700; font-size: 11.5px;
            padding: 10px 6px; text-align: center; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; border-bottom: 2px solid #9bb8db;
        }
        .closing-grid thead th.is-month { background: #123f6e; color: #fff; }

        /* Columnas descriptivas: por defecto no son fijas, excepto Concepto. */
        .col-area, .col-resp, .col-concept { background: #fff; text-align: left !important; vertical-align: top; }
        .closing-grid td.col-area, .closing-grid td.col-resp, .closing-grid td.col-concept { padding: 8px; white-space: normal; }
        .col-concept { position: sticky; left: 0; z-index: 2; box-shadow: 3px 0 0 rgba(18,63,110,.12); }
        .closing-grid thead .col-area, .closing-grid thead .col-resp, .closing-grid thead .col-concept { background: #dbe7f5; text-align: left !important; }
        .closing-grid thead .col-concept { z-index: 4; }

        /* Medio: tablets en horizontal y portátiles. */
        @container closing-grid (min-width: 760px) {
            .grid-wrap { --w-area: 124px; --w-resp: 150px; --w-concept: 210px; --w-month: 108px; }
            .closing-grid { font-size: 12.5px; }
            .closing-grid td.col-area, .closing-grid td.col-resp, .closing-grid td.col-concept { padding: 8px 10px; }
        }

        /* Amplio: escritorio. Las tres columnas descriptivas quedan fijas y aún se ven al menos 5 meses. */
        @container closing-grid (min-width: 1240px) {
            .grid-wrap { --w-area: 132px; --w-resp: 160px; --w-concept: 240px; --w-month: 112px; max-height: 72vh; }
            .col-area, .col-resp { position: sticky; z-index: 2; }
            .col-area { left: 0; }
            .col-resp { left: var(--w-area); }
            .col-concept { left: calc(var(--w-area) + var(--w-resp)); }
            .closing-grid thead .col-area, .closing-grid thead .col-resp { z-index: 4; }
        }

        .area-name { font-weight: 700; color: #123f6e; }
        .resp-list { display: flex; flex-direction: column; gap: 2px; color: #334155; line-height: 1.3; }
        .resp-list span { overflow-wrap: anywhere; }
        .concept-text { color: #1e293b; font-weight: 500; line-height: 1.35; }
        .concept-actions { display: flex; gap: 4px; margin-top: 6px; flex-wrap: wrap; align-items: center; }
        .concept-actions .action-btn { width: 26px; height: 26px; border-radius: 7px; }
        .concept-actions .action-btn svg { width: 13px; height: 13px; }
        tr.row-inactive td { background-color: #f8fafc; }
        /* Actividad abierta desde una notificación. */
        tr.row-focus td { animation: row-focus 4s ease-out 1; }
        @keyframes row-focus { 0%, 60% { background-color: #fff4c2; } 100% { background-color: inherit; } }
        tr.row-inactive .concept-text, tr.row-inactive .area-name { color: #94a3b8; text-decoration: line-through; }

        .cell-month {
            position: relative; padding: 7px 6px 7px 8px; vertical-align: top; text-align: left; white-space: normal;
            background: var(--ind-bg); border-left: 3px solid var(--ind) !important; transition: box-shadow .12s ease;
        }
        .cell-month[data-editable] { cursor: pointer; }
        .cell-month[data-editable]:hover, .cell-month[data-editable]:focus { outline: none; box-shadow: inset 0 0 0 2px #123f6e; }
        .cell-month.is-month { box-shadow: inset 0 0 0 1px rgba(18,63,110,.35); }
        /* .cell-month.has-review y .flag-review toman el color de "Requiere revisión" (Ajustes > Estados). */
        .cell-date { display: block; font-weight: 700; color: #0f172a; font-variant-numeric: tabular-nums; font-size: 12.5px; }
        .cell-date-2 { font-weight: 600; color: #334155; border-top: 1px dashed rgba(100,116,139,.35); margin-top: 2px; padding-top: 2px; }
        .cell-meta { display: block; font-size: 11px; color: #64748b; margin-top: 1px; text-transform: capitalize; }
        .cell-meta strong { color: var(--ind); text-transform: none; }
        /* Estado asignado (Pendiente, En proceso, Completado...) con su color de Ajustes > Estados. */
        .cell-status {
            display: inline-block; max-width: 100%; margin-top: 3px; padding: 1px 7px; border-radius: 999px; border: 1px solid;
            font-size: 10.5px; font-weight: 700; line-height: 1.5; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .cell-na { display: inline-block; font-weight: 700; color: #94a3b8; letter-spacing: .04em; }
        .cell-empty { color: #cbd5e1; }
        /* En flujo (debajo de la fecha) para que nunca se superpongan con ella en columnas angostas. */
        .cell-flags { display: flex; flex-wrap: wrap; gap: 3px; margin-top: 3px; }
        .cell-flags svg { width: 12px; height: 12px; }
        .flag-note { color: #2563eb; } .flag-formula { color: #94a3b8; }

        .section-row td { background: #eef4fb; border-bottom: 1px solid #bfd3ea; padding: 7px 10px; scroll-margin-top: 60px; }
        .section-row.is-general td { background: #f4f6f9; border-bottom-color: #dbe2ea; }
        /* La barra de sección queda visible al desplazarse y nunca más ancha que la tarjeta. */
        .section-bar { position: sticky; left: 10px; display: inline-flex; gap: 10px; align-items: center; flex-wrap: wrap; max-width: calc(100vw - 80px); max-width: calc(100cqw - 24px); }
        .section-row .section-label { font-weight: 800; color: #123f6e; letter-spacing: .04em; font-size: 12px; text-transform: uppercase; display: inline-flex; gap: 6px; align-items: center; }
        .section-row.is-general .section-label { color: #475569; }
        .section-count { font-size: 11.5px; color: #64748b; font-weight: 600; }
        .section-add { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; border: 1px solid #9bb8db; background: #fff; color: #123f6e; font-size: 11.5px; font-weight: 700; text-decoration: none; }
        .section-add:hover, .section-add:focus-visible { background: #123f6e; color: #fff; border-color: #123f6e; }
        .section-add svg { width: 12px; height: 12px; }
        .section-row:target td { box-shadow: inset 0 0 0 2px #123f6e; }
        .grid-header-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
    </style>

    @php
        $user = auth()->user();
        $canEdit = $user->hasPermission('closing.edit');
        $canStatus = $canEdit || $user->hasPermission('closing.status');
        $canToggle = $user->hasPermission('closing.toggle');
        $canCreate = $user->hasPermission('closing.create');
        $baseQuery = array_filter([
            'anio' => $schedule?->anio,
            'search' => $filters['search'] ?: null,
            'area' => $filters['area'],
            'responsable' => $filters['responsable'],
            'mes' => $filters['mes'],
            'inactivas' => $filters['inactivas'] ? 1 : null,
        ]);
        $kpiColors = [
            'vencido' => 'ind-vencido', 'hoy' => 'ind-hoy', 'proximo' => 'ind-proximo', 'abierto' => 'ind-abierto',
            'completado' => 'ind-completado', 'sin_fecha' => 'ind-sin_fecha', 'no_aplica' => 'ind-no_aplica', 'revision' => 'ind-revision',
        ];
        $hasFilters = $filters['search'] !== '' || $filters['area'] || $filters['responsable'] || $filters['mes'] || $filters['indicador'] || $filters['inactivas'];
    @endphp

    <div class="closing-page">
        @include('financial.closing._nav')

        @if($visibility === 'own')
            <div class="alert-box alert-info">
                <i data-lucide="user-check"></i>
                <span>Estás viendo únicamente las actividades en las que estás asignado como responsable o en copia. Las actividades en copia son solo de consulta.</span>
            </div>
        @elseif($visibility === 'none')
            <div class="alert-box alert-info">
                <i data-lucide="mail"></i>
                <span>Estás viendo las actividades en las que estás en copia. Son solo de consulta: puedes ver sus fechas y estados, pero no modificarlas.</span>
            </div>
        @endif

        @if(! $schedule)
            <div class="closing-card">
                <div class="closing-empty">
                    <div class="icon"><i data-lucide="calendar-x" style="width: 26px; height: 26px"></i></div>
                    <strong>Aún no hay un cronograma de cierre registrado</strong>
                    <p style="margin: 0 0 16px">Registra la primera actividad o crea el año desde Ajustes.</p>
                    <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap">
                        @if($user->hasPermission('closing.create'))
                            <a href="{{ route('financial.closing.create') }}" class="btn-pill-primary"><i data-lucide="plus"></i> Nueva actividad</a>
                        @endif
                        @if($user->hasPermission('closing.settings'))
                            <a href="{{ route('financial.closing.settings.index', ['tab' => 'anios']) }}" class="btn-pill-secondary"><i data-lucide="calendar-plus"></i> Crear año</a>
                        @endif
                    </div>
                </div>
            </div>
        @else
            @if(! $schedule->is_active)
                <div class="alert-box alert-warning"><i data-lucide="pause-circle"></i><span>El cronograma {{ $schedule->anio }} está desactivado: sus vencimientos no generan alertas.</span></div>
            @endif

            @if($filters['inactivas'])
                <div class="alert-box alert-warning">
                    <i data-lucide="archive"></i>
                    <span>Mostrando únicamente las actividades <strong>inactivas</strong> del cronograma {{ $schedule->anio }}. No generan alertas.
                        Desmarca "Ver inactivas" para volver a las actividades activas.</span>
                </div>
            @endif

            {{-- Indicadores (de actividades activas) --}}
            @unless($filters['inactivas'])
            <div class="closing-kpis">
                @foreach(\App\Http\Controllers\ClosingScheduleController::INDICATOR_FILTERS as $key => $label)
                    @php $active = $filters['indicador'] === $key; @endphp
                    <a href="{{ route('financial.closing.index', $active ? $baseQuery : $baseQuery + ['indicador' => $key]) }}"
                       class="closing-kpi {{ $kpiColors[$key] }} {{ $active ? 'active' : '' }}" style="border-left-color: var(--ind)"
                       title="{{ $filters['mes'] ? 'Vencimientos de ' . \App\Models\ClosingDeadline::MONTHS[$filters['mes']] : 'Vencimientos de todo el año' }}">
                        <div class="kpi-label">{{ $label }}</div>
                        <div class="kpi-value" data-kpi="{{ $key }}">{{ $summary[$key] ?? 0 }}</div>
                    </a>
                @endforeach
            </div>
            @endunless

            {{-- Filtros --}}
            <form method="GET" action="{{ route('financial.closing.index') }}" class="closing-filters">
                <div class="filter-pill">
                    <i data-lucide="calendar"></i>
                    <label for="f-anio">Año:</label>
                    <select id="f-anio" name="anio" onchange="this.form.submit()">
                        @foreach($schedules as $s)
                            <option value="{{ $s->anio }}" @selected($s->anio === $schedule->anio)>{{ $s->anio }}{{ $s->is_active ? '' : ' (inactivo)' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filter-pill search">
                    <i data-lucide="search"></i>
                    <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Buscar por concepto..." aria-label="Buscar por concepto">
                </div>
                <div class="filter-pill">
                    <label for="f-area">Área:</label>
                    <select id="f-area" name="area">
                        <option value="">Todas</option>
                        @foreach($areas as $a)
                            <option value="{{ $a->id_areas_cierre }}" @selected($filters['area'] === $a->id_areas_cierre)>{{ $a->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filter-pill">
                    <label for="f-resp">Responsable:</label>
                    <select id="f-resp" name="responsable">
                        <option value="">Todos</option>
                        @foreach($responsibles as $r)
                            <option value="{{ $r->id_responsables_cierre }}" @selected($filters['responsable'] === $r->id_responsables_cierre)>{{ $r->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filter-pill">
                    <label for="f-mes">Mes:</label>
                    <select id="f-mes" name="mes">
                        <option value="">Todos</option>
                        @foreach(\App\Models\ClosingDeadline::MONTHS as $m => $name)
                            <option value="{{ $m }}" @selected($filters['mes'] === $m)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filter-pill">
                    <label for="f-ind">Indicador:</label>
                    <select id="f-ind" name="indicador">
                        <option value="">Todos</option>
                        @foreach(\App\Http\Controllers\ClosingScheduleController::INDICATOR_FILTERS as $key => $label)
                            <option value="{{ $key }}" @selected($filters['indicador'] === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <label class="filter-check"><input type="checkbox" name="inactivas" value="1" @checked($filters['inactivas'])> Ver inactivas</label>
                <button type="submit" class="btn-pill-secondary"><i data-lucide="filter"></i> Filtrar</button>
                @if($hasFilters)
                    <a href="{{ route('financial.closing.index', ['anio' => $schedule->anio]) }}" class="btn-pill-danger"><i data-lucide="x"></i> Limpiar</a>
                @endif
            </form>

            <div class="closing-card grid-card">
                <div class="closing-card-header">
                    <div>
                        <h3>{{ $schedule->nombre }}</h3>
                        <p>
                            {{ $activities->count() }} actividad(es){{ $filters['inactivas'] ? ' inactiva(s)' : '' }}.
                            @if($canEdit || $canStatus) Haz clic en una fecha para editarla. @endif
                            El mes de la columna es el período contable; la fecha puede corresponder a otro mes o año.
                        </p>
                    </div>
                    @if($canCreate && $showSection && ! $filters['inactivas'])
                        <div class="grid-header-actions">
                            <a href="{{ route('financial.closing.create', ['anio' => $schedule->anio, 'nueva_seccion' => 1]) }}" class="btn-pill-secondary btn-pill-sm"><i data-lucide="folder-plus"></i> Nueva sección</a>
                        </div>
                    @endif
                </div>

                @if($activities->isEmpty())
                    <div class="closing-empty">
                        <div class="icon"><i data-lucide="search-x" style="width: 24px; height: 24px"></i></div>
                        @if($filters['inactivas'])
                            <strong>No hay actividades inactivas</strong>
                            <span>No hay registros disponibles{{ $filters['search'] !== '' || $filters['area'] || $filters['responsable'] || $filters['mes'] || $filters['indicador'] ? ' con los filtros seleccionados' : ' en el cronograma ' . $schedule->anio }}.</span>
                        @elseif($visibility === 'own' && ! ($filters['search'] !== '' || $filters['area'] || $filters['responsable'] || $filters['mes'] || $filters['indicador']))
                            <strong>No tienes actividades asignadas</strong>
                            <span>No eres responsable de ninguna actividad del cronograma {{ $schedule->anio }}.</span>
                        @else
                            <strong>No hay actividades que coincidan con los filtros</strong>
                        @endif
                    </div>
                @else
                    <div class="grid-wrap">
                        <table class="closing-grid">
                            <colgroup>
                                <col class="c-area">
                                <col class="c-resp">
                                <col class="c-concept">
                                @foreach(\App\Models\ClosingDeadline::MONTHS as $m => $name)
                                    <col class="c-month">
                                @endforeach
                            </colgroup>
                            <thead>
                                <tr>
                                    <th class="col-area">Área</th>
                                    <th class="col-resp">Responsable</th>
                                    <th class="col-concept">Concepto</th>
                                    @foreach(\App\Models\ClosingDeadline::MONTHS as $m => $name)
                                        <th class="{{ $filters['mes'] === $m ? 'is-month' : '' }}">{{ $name }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @php $hasSections = $groups->contains(fn ($group) => $group['seccion'] !== null); @endphp
                                @foreach($groups as $group)
                                    @php $section = $group['seccion']; $count = $group['actividades']->count(); @endphp
                                    {{-- Título de la sección (y de las actividades generales cuando hay secciones). --}}
                                    @if($sectionsInTable && ($section !== null || $hasSections))
                                        <tr class="section-row {{ $section === null ? 'is-general' : '' }}" id="{{ \App\Models\ClosingActivity::sectionAnchor($section) }}">
                                            <td colspan="15">
                                                <div class="section-bar">
                                                    <span class="section-label">
                                                        <i data-lucide="{{ $section === null ? 'list' : 'folder-open' }}" style="width: 14px; height: 14px"></i>
                                                        {{ $section ?? 'Actividades generales (sin sección)' }}
                                                    </span>
                                                    <span class="section-count">{{ $count }} {{ $count === 1 ? 'concepto' : 'conceptos' }}</span>
                                                    @if($canCreate && ! $filters['inactivas'])
                                                        <a href="{{ route('financial.closing.create', array_filter(['anio' => $schedule->anio, 'seccion' => $section])) }}" class="section-add"
                                                           title="{{ $section === null ? 'Registrar otra actividad general' : 'Agregar otro concepto a la sección ' . $section }}">
                                                            <i data-lucide="plus"></i> {{ $section === null ? 'Agregar actividad general' : 'Agregar concepto' }}
                                                        </a>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endif
                                    @foreach($group['actividades'] as $activity)
                                    @php
                                        $byMonth = $activity->deadlinesByMonth();
                                        // En copia (sin ser responsable ni ver todas): solo consulta.
                                        $manageable = $activity->canBeManagedBy($user);
                                    @endphp
                                    <tr id="actividad-{{ $activity->id_actividades_cierre }}" class="{{ $activity->is_active ? '' : 'row-inactive' }} {{ (int) request('actividad') === $activity->id_actividades_cierre ? 'row-focus' : '' }}">
                                        <td class="col-area"><span class="area-name">{{ $activity->area?->nombre }}</span></td>
                                        <td class="col-resp">
                                            <div class="resp-list">
                                                @forelse($activity->responsibles as $responsible)
                                                    <span>{{ $responsible->nombre }}</span>
                                                @empty
                                                    <span class="muted">Sin responsable</span>
                                                @endforelse
                                            </div>
                                        </td>
                                        <td class="col-concept">
                                            <div class="concept-text">{{ $activity->concepto }}</div>
                                            @if(! $manageable || $activity->requiere_revision || ! $activity->is_active || ($notesInTable && $activity->observaciones) || $customFields->isNotEmpty())
                                                <div style="margin-top: 4px">
                                                    @if(! $activity->is_active)<span class="chip">Inactiva</span>@endif
                                                    @if(! $manageable)<span class="chip" title="Estás en copia de esta actividad: puedes consultarla, pero no modificarla."><i data-lucide="mail" style="width: 11px; height: 11px"></i> En copia</span>@endif
                                                    @if($activity->requiere_revision)<span class="chip warn" title="{{ $activity->nota_revision }}"><i data-lucide="alert-triangle" style="width: 11px; height: 11px"></i> Revisar</span>@endif
                                                    @if($notesInTable && $activity->observaciones)<span class="chip" title="{{ $activity->observaciones }}"><i data-lucide="message-square-text" style="width: 11px; height: 11px"></i> Obs.</span>@endif
                                                    @foreach($customFields as $field)
                                                        @if(filled($activity->customValue($field->clave)))
                                                            <span class="chip" title="{{ $field->etiqueta }}">{{ $field->etiqueta }}: {{ $activity->customValue($field->clave) }}</span>
                                                        @endif
                                                    @endforeach
                                                </div>
                                            @endif
                                            @if($manageable && ($canEdit || $canToggle))
                                                <div class="concept-actions">
                                                    @if($canEdit)
                                                        <a href="{{ route('financial.closing.edit', $activity) }}" class="action-btn" title="Editar área, responsables, concepto y fechas"><i data-lucide="pencil"></i></a>
                                                    @endif
                                                    @if($canToggle)
                                                        <form method="POST" action="{{ route('financial.closing.toggle', $activity) }}" style="margin: 0"
                                                              onsubmit="return confirm('{{ $activity->is_active ? '¿Desactivar esta actividad? Dejará de generar alertas.' : '¿Activar nuevamente esta actividad?' }}')">
                                                            @csrf
                                                            <button type="submit" class="action-btn {{ $activity->is_active ? 'danger' : '' }}" title="{{ $activity->is_active ? 'Desactivar' : 'Activar' }}">
                                                                <i data-lucide="{{ $activity->is_active ? 'power-off' : 'power' }}"></i>
                                                            </button>
                                                        </form>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                        @foreach(\App\Models\ClosingDeadline::MONTHS as $m => $name)
                                            @include('financial.closing._cell', [
                                                'activity' => $activity,
                                                'month' => $m,
                                                'deadline' => $byMonth[$m] ?? null,
                                                'highlightMonth' => $filters['mes'],
                                                'canEditDates' => $canEdit && $manageable,
                                                'canEditStatus' => $canStatus && $manageable,
                                                'showNotes' => $notesInTable,
                                            ])
                                        @endforeach
                                    </tr>
                                    @endforeach
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @if(filled($schedule->observaciones))
                <div class="closing-card">
                    <div class="closing-card-header"><div><h3>Notas del cronograma</h3><p>Notas recuperadas del archivo Excel.</p></div></div>
                    <div class="closing-card-body" style="font-size: 13px; color: #475569; white-space: pre-line">{{ $schedule->observaciones }}</div>
                </div>
            @endif
        @endif
    </div>

    {{-- Editor de celda --}}
    @if($schedule && $canStatus)
        <div id="cell-modal" class="closing-modal-backdrop" style="display: none" role="dialog" aria-modal="true" aria-labelledby="cell-modal-title">
            <form id="cell-form" class="closing-modal" novalidate>
                <div class="closing-modal-header">
                    <div>
                        <h4 id="cell-modal-title">Vencimiento</h4>
                        <p id="cell-modal-concept"></p>
                    </div>
                    <button type="button" class="action-btn" data-close aria-label="Cerrar"><i data-lucide="x"></i></button>
                </div>
                <div class="closing-modal-body">
                    <div id="cell-review" class="alert-box alert-warning" style="display: none; margin: 0">
                        <i data-lucide="alert-triangle"></i>
                        <div>
                            <div id="cell-review-text"></div>
                            <label class="form-check" style="margin-top: 8px"><input type="checkbox" id="cell-validar"> Confirmo que la fecha es correcta</label>
                        </div>
                    </div>
                    <div>
                        <label class="form-label" for="cell-fecha">Fecha de vencimiento</label>
                        <input type="date" id="cell-fecha" class="form-input" @disabled(! $canEdit)>
                        <div class="form-help">La fecha se guarda tal como se registra, aunque sea de otro mes o año.</div>
                    </div>
                    @if(\App\Models\ClosingDeadline::secondDateEnabled())
                        {{-- Segunda fecha opcional del mes (tiene sus propias alertas). --}}
                        <div id="cell-second" style="display: none">
                            <label class="form-label" for="cell-fecha-2">Segunda fecha (opcional)</label>
                            <div style="display: flex; gap: 6px; align-items: center">
                                <input type="date" id="cell-fecha-2" class="form-input" style="flex: 1; min-width: 0" @disabled(! $canEdit)>
                                @if($canEdit)
                                    <button type="button" id="cell-remove-date" class="action-btn danger" title="Quitar la segunda fecha" aria-label="Quitar la segunda fecha"><i data-lucide="x"></i></button>
                                @endif
                            </div>
                        </div>
                        @if($canEdit)
                            <div><button type="button" id="cell-add-date" class="btn-pill-secondary btn-pill-sm" style="display: none"><i data-lucide="plus"></i> Agregar otra fecha</button></div>
                        @endif
                    @endif
                    <label class="form-check"><input type="checkbox" id="cell-na" @disabled(! $canEdit)> No aplica (N/A) — no genera alertas</label>
                    <div>
                        <label class="form-label" for="cell-estado">Estado</label>
                        <select id="cell-estado" class="form-select">
                            @foreach($statuses as $status)
                                <option value="{{ $status->id_estados_cierre }}">{{ $status->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="cell-obs">Observaciones</label>
                        <textarea id="cell-obs" rows="3" class="form-textarea" maxlength="1000" @disabled(! $canEdit) placeholder="Horario de entrega, instrucciones..."></textarea>
                    </div>
                    <div id="cell-info" class="form-help" style="margin: 0"></div>
                    <div id="cell-error" class="form-error" style="display: none; margin: 0"></div>
                </div>
                <div class="closing-modal-footer">
                    @if($canEdit)
                        <button type="button" class="btn-pill-danger btn-pill-sm" id="cell-clear" title="Deja la celda sin fecha programada"><i data-lucide="eraser"></i> Quitar fecha</button>
                    @endif
                    <button type="button" class="btn-pill-secondary btn-pill-sm" data-close>Cancelar</button>
                    <button type="submit" class="btn-pill-primary btn-pill-sm" id="cell-save"><i data-lucide="save"></i> Guardar</button>
                </div>
            </form>
        </div>

        <script>
            // Enlace desde una notificación: centra y resalta la actividad.
            document.querySelector('tr.row-focus')?.scrollIntoView({ block: 'center' });
            (function () {
                const modal = document.getElementById('cell-modal');
                const form = document.getElementById('cell-form');
                const $ = (id) => document.getElementById(id);
                const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                const pendingId = @json(\App\Models\ClosingStatus::pendingId());
                let currentCell = null;
                let current = null;

                const second = $('cell-second');
                const addDate = $('cell-add-date');

                // Muestra u oculta la segunda fecha; al ocultarla (o con N/A) se vacía.
                function setSecond(visible) {
                    if (!second) return;
                    const na = $('cell-na').checked;
                    visible = visible && !na;
                    if (!visible) $('cell-fecha-2').value = '';
                    second.style.display = visible ? '' : 'none';
                    if (addDate) addDate.style.display = !visible && !na ? '' : 'none';
                }

                function syncNa() {
                    const na = $('cell-na').checked;
                    $('cell-fecha').disabled = na || {{ $canEdit ? 'false' : 'true' }};
                    if (second) setSecond(second.style.display !== 'none');
                }

                if (addDate) addDate.addEventListener('click', () => { setSecond(true); $('cell-fecha-2').focus(); });
                if ($('cell-remove-date')) $('cell-remove-date').addEventListener('click', () => { setSecond(false); if (addDate) addDate.focus(); });

                function open(cell) {
                    currentCell = cell;
                    current = JSON.parse(cell.dataset.cell);
                    $('cell-modal-title').textContent = 'Vencimiento · ' + current.mes;
                    $('cell-modal-concept').textContent = current.concepto;
                    $('cell-fecha').value = current.fecha || '';
                    $('cell-na').checked = !!current.noAplica;
                    if (second) {
                        $('cell-fecha-2').value = current.fecha2 || '';
                        setSecond(!!current.fecha2);
                    }
                    $('cell-estado').value = current.estado || pendingId;
                    $('cell-obs').value = current.observaciones || '';
                    $('cell-validar').checked = false;
                    const review = current.revision || (current.propuesta ? 'Fecha propuesta al copiar el año anterior: valídela para activar las alertas.' : null);
                    $('cell-review').style.display = review ? 'flex' : 'none';
                    $('cell-review-text').textContent = review || '';
                    $('cell-info').textContent = [current.indicador ? 'Estado actual: ' + current.indicador : null, current.formula ? 'Calculada en Excel: ' + current.formula : null, current.cumplimiento].filter(Boolean).join(' · ');
                    $('cell-error').style.display = 'none';
                    syncNa();
                    modal.style.display = 'flex';
                    setTimeout(() => ($('cell-fecha').disabled ? $('cell-estado') : $('cell-fecha')).focus(), 30);
                }

                function close() {
                    modal.style.display = 'none';
                    if (currentCell && document.body.contains(currentCell)) currentCell.focus();
                    currentCell = null;
                }

                function toast(message, warning) {
                    const el = document.createElement('div');
                    el.className = 'closing-toast ' + (warning ? 'alert-warning' : 'alert-success');
                    el.textContent = message;
                    document.body.appendChild(el);
                    setTimeout(() => el.remove(), warning ? 6000 : 3500);
                }

                async function save(body) {
                    $('cell-save').disabled = true;
                    $('cell-error').style.display = 'none';
                    try {
                        const response = await fetch(current.url, {
                            method: 'PATCH',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                            body: JSON.stringify(Object.assign({ filtros: Object.fromEntries(new URLSearchParams(window.location.search)) }, body)),
                        });
                        const json = await response.json().catch(() => ({}));
                        if (!response.ok) {
                            const first = json.errors ? Object.values(json.errors)[0][0] : null;
                            throw new Error(first || json.message || 'No fue posible guardar el vencimiento.');
                        }
                        const template = document.createElement('template');
                        template.innerHTML = json.html.trim();
                        const newCell = template.content.firstElementChild;
                        if (currentCell.classList.contains('is-month')) newCell.classList.add('is-month');
                        currentCell.replaceWith(newCell);
                        currentCell = newCell;
                        if (window.lucide) lucide.createIcons();
                        // Tarjetas de indicadores con los totales recalculados.
                        Object.entries(json.summary || {}).forEach(([key, total]) => {
                            const kpi = document.querySelector('[data-kpi="' + key + '"]');
                            if (kpi) kpi.textContent = total;
                        });
                        close();
                        toast(json.message, json.warning);
                    } catch (error) {
                        $('cell-error').textContent = error.message;
                        $('cell-error').style.display = 'block';
                    } finally {
                        $('cell-save').disabled = false;
                    }
                }

                document.addEventListener('click', (event) => {
                    const cell = event.target.closest('td[data-editable]');
                    if (cell) open(cell);
                });
                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && modal.style.display !== 'none') return close();
                    const cell = event.target.closest && event.target.closest('td[data-editable]');
                    if (cell && (event.key === 'Enter' || event.key === ' ')) { event.preventDefault(); open(cell); }
                });
                modal.addEventListener('click', (event) => { if (event.target === modal || event.target.closest('[data-close]')) close(); });
                $('cell-na').addEventListener('change', syncNa);

                form.addEventListener('submit', (event) => {
                    event.preventDefault();
                    save({
                        fecha: $('cell-na').checked ? null : ($('cell-fecha').value || null),
                        ...(second ? { fecha_2: $('cell-na').checked || second.style.display === 'none' ? null : ($('cell-fecha-2').value || null) } : {}),
                        no_aplica: $('cell-na').checked,
                        id_estados_cierre: parseInt($('cell-estado').value, 10) || null,
                        observaciones: $('cell-obs').value.trim() || null,
                        validar: $('cell-validar').checked,
                    });
                });

                const clear = $('cell-clear');
                if (clear) clear.addEventListener('click', () => {
                    if (!confirm('¿Quitar la fecha de ' + current.mes + '? La celda quedará sin fecha programada y se cancelarán sus alertas pendientes.')) return;
                    save({ fecha: null, no_aplica: false, observaciones: null, id_estados_cierre: null });
                });
            })();
        </script>
    @endif
</x-layouts.app>
