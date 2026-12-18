<x-layouts.app title="Ajustes | Cronograma Cierre | {{ config('app.name') }}" heading="Financiera" subheading="Cronograma de cierre · Ajustes">
    @include('financial.closing._styles')

    <style>
        .settings-subtabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 18px; border-bottom: 2px solid #e2e8f0; padding-bottom: 12px; }
        .settings-subtab { display: inline-flex; align-items: center; gap: 7px; padding: 8px 16px; border-radius: 9999px; font-size: 13px; font-weight: 600; text-decoration: none; color: #64748b; background: #fff; border: 1px solid #e2e8f0; }
        .settings-subtab:hover { color: #123f6e; border-color: #123f6e; }
        .settings-subtab.active { background: rgba(18,63,110,.08); color: #123f6e; border-color: #123f6e; }
        .settings-subtab svg, .settings-subtab i { width: 14px; height: 14px; }
        .settings-subtab .count { background: #fef3c7; color: #92400e; border-radius: 9999px; padding: 0 7px; font-size: 11px; }
        .inline-form { display: grid; gap: 8px; align-items: center; }
        .inline-form .form-input, .inline-form .form-select { padding: 8px 10px; font-size: 13px; }
        .add-grid { display: grid; gap: 12px; align-items: end; }
        .grid-area { grid-template-columns: minmax(0, 1fr) auto; }
        .grid-resp-user { grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) auto; }
        .resp-title { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px; font-size: 13.5px; color: #1e293b; }
        .grid-field { grid-template-columns: minmax(0, 1fr) 170px minmax(0, 1fr) auto; }
        .grid-field.no-options { grid-template-columns: minmax(0, 1fr) 170px auto; }
        .grid-status { grid-template-columns: minmax(0, 1fr) 70px 200px 80px auto; }
        .grid-year { grid-template-columns: 120px minmax(0, 1fr) minmax(0, 1fr) auto; }
        @media (max-width: 960px) {
            .grid-resp-user, .grid-field, .grid-field.no-options, .grid-status, .grid-year { grid-template-columns: minmax(0, 1fr); }
            .add-grid .btn-pill-primary, .inline-form .btn-pill-primary { width: 100%; }
        }
        .row-actions { display: flex; gap: 6px; align-items: center; justify-content: flex-end; }
        input[type=color].form-input { padding: 3px; height: 38px; cursor: pointer; }
        .merge-card summary { list-style: none; cursor: pointer; }
        .merge-card summary::-webkit-details-marker { display: none; }
        .merge-card summary .chevron { transition: transform .15s; width: 18px; height: 18px; color: #64748b; }
        .merge-card[open] summary .chevron { transform: rotate(180deg); }
        .merge-grid { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); gap: 16px; align-items: start; }
        .merge-arrow { align-self: center; color: #123f6e; }
        @media (max-width: 960px) { .merge-grid { grid-template-columns: minmax(0, 1fr); } .merge-arrow { transform: rotate(90deg); justify-self: center; } }
        .pick-box { border: 1px solid #cbd5e1; border-radius: 10px; max-height: 260px; overflow-y: auto; padding: 6px 10px; background: #fff; }
        .pick-box label { display: flex; align-items: center; gap: 8px; padding: 5px 2px; font-size: 13px; cursor: pointer; border-bottom: 1px dashed #eef2f7; }
        .pick-box label:last-child { border-bottom: none; }
        .pick-box input { width: 16px; height: 16px; accent-color: #123f6e; flex-shrink: 0; }
        .pick-box .count { margin-left: auto; font-size: 11px; color: #94a3b8; white-space: nowrap; }
        .merge-summary { margin-top: 14px; padding: 10px 14px; border-radius: 10px; background: #f8fafc; border: 1px dashed #cbd5e1; font-size: 13px; color: #334155; }
        .alias-list { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 6px; font-size: 11.5px; color: #64748b; }
        .alias-chip { display: inline-flex; align-items: center; gap: 4px; padding: 2px 4px 2px 9px; border-radius: 9999px; background: #f1f5f9; border: 1px solid #e2e8f0; color: #334155; }
        .alias-chip form { margin: 0; display: inline-flex; }
        .alias-chip button { border: none; background: none; padding: 0 2px; cursor: pointer; color: #94a3b8; display: inline-flex; }
        .alias-chip button:hover { color: #dc2626; }
        .alias-chip svg, .alias-chip i { width: 12px; height: 12px; }
    </style>

    <div class="closing-page" style="max-width: 1300px">
        @include('financial.closing._nav')

        <nav class="settings-subtabs" aria-label="Ajustes del cronograma">
            @foreach($tabs as $key => $item)
                <a href="{{ route('financial.closing.settings.index', ['tab' => $key]) }}" class="settings-subtab {{ $tab === $key ? 'active' : '' }}">
                    <i data-lucide="{{ $item['icon'] }}"></i>
                    <span>{{ $item['label'] }}</span>
                    @if($key === 'responsables' && $withoutEmail > 0)
                        <span class="count" title="Responsables activos sin correo">{{ $withoutEmail }}</span>
                    @endif
                </a>
            @endforeach
        </nav>

        {{-- ============================ AÑOS ============================ --}}
        @if($tab === 'anios')
            <div class="closing-card">
                <div class="closing-card-header">
                    <div>
                        <h3>Crear cronograma de un año</h3>
                        <p>Puedes copiar la estructura de actividades (área, responsables, concepto) de un año anterior. Las fechas no se copian sin validación.</p>
                    </div>
                </div>
                <div class="closing-card-body">
                    <form method="POST" action="{{ route('financial.closing.settings.years.store') }}" class="add-grid grid-year">
                        @csrf
                        <div>
                            <label class="form-label" for="anio">Año <span class="req">*</span></label>
                            <input type="number" id="anio" name="anio" min="2000" max="2100" required class="form-input" value="{{ old('anio', ($schedules->max('anio') ?? now()->year - 1) + 1) }}">
                        </div>
                        <div>
                            <label class="form-label" for="copiar_de">Copiar actividades de</label>
                            <select id="copiar_de" name="copiar_de" class="form-select">
                                <option value="">No copiar (cronograma vacío)</option>
                                @foreach($schedules as $s)
                                    <option value="{{ $s->id_cronogramas_cierre }}" @selected((int) old('copiar_de', $schedules->first()?->id_cronogramas_cierre) === $s->id_cronogramas_cierre)>Cronograma {{ $s->anio }} ({{ $s->activities_count }} actividades)</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label" for="fechas">Fechas de vencimiento</label>
                            <select id="fechas" name="fechas" class="form-select">
                                <option value="ninguna" @selected(old('fechas') === 'ninguna')>No copiar fechas</option>
                                <option value="proponer" @selected(old('fechas') === 'proponer')>Proponer fechas del año anterior (+1 año), pendientes de validación</option>
                            </select>
                        </div>
                        <button type="submit" class="btn-pill-primary"><i data-lucide="calendar-plus"></i> Crear</button>
                    </form>
                    <div class="form-help" style="margin-top: 10px">Las fechas propuestas aparecen resaltadas en la tabla y <strong>no generan alertas</strong> hasta que se validen (una por una desde la tabla o todas con el botón "Validar propuestas").</div>
                </div>
            </div>

            <div class="closing-card">
                <div class="closing-card-header"><div><h3>Cronogramas por año</h3></div></div>
                <div class="closing-table-wrap">
                    <table class="closing-table">
                        <thead><tr><th>Año</th><th>Actividades</th><th>Vencimientos</th><th>Fechas propuestas sin validar</th><th>Estado</th><th></th></tr></thead>
                        <tbody>
                            @forelse($schedules as $s)
                                <tr class="{{ $s->is_active ? '' : 'is-inactive' }}">
                                    <td style="font-weight: 700"><a href="{{ route('financial.closing.index', ['anio' => $s->anio]) }}" style="color: #123f6e">{{ $s->nombre }}</a></td>
                                    <td>{{ $s->activities_count }}</td>
                                    <td>{{ $s->deadlines_count }}</td>
                                    <td>@if($s->proposals_count)<span class="status-badge badge-warn">{{ $s->proposals_count }}</span>@else<span class="muted">0</span>@endif</td>
                                    <td><span class="status-badge {{ $s->is_active ? 'badge-ok' : 'badge-muted' }}">{{ $s->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                                    <td>
                                        <div class="row-actions">
                                            @if($s->proposals_count)
                                                <form method="POST" action="{{ route('financial.closing.settings.years.validate', $s) }}" style="margin: 0"
                                                      onsubmit="return confirm('¿Validar las {{ $s->proposals_count }} fechas propuestas del {{ $s->anio }}? Se programarán sus alertas.')">
                                                    @csrf
                                                    <button type="submit" class="btn-pill-secondary btn-pill-sm"><i data-lucide="check-check"></i> Validar propuestas</button>
                                                </form>
                                            @endif
                                            <form method="POST" action="{{ route('financial.closing.settings.years.toggle', $s) }}" style="margin: 0"
                                                  onsubmit="return confirm('{{ $s->is_active ? '¿Desactivar el cronograma ' . $s->anio . '? No generará alertas.' : '¿Activar el cronograma ' . $s->anio . '?' }}')">
                                                @csrf
                                                <button type="submit" class="action-btn {{ $s->is_active ? 'danger' : '' }}" title="{{ $s->is_active ? 'Desactivar' : 'Activar' }}"><i data-lucide="{{ $s->is_active ? 'power-off' : 'power' }}"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6"><div class="closing-empty"><strong>Aún no hay cronogramas</strong><span>Crea un año para empezar.</span></div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- ============================ ÁREAS ============================ --}}
        @if($tab === 'areas')
            <div class="closing-card">
                <div class="closing-card-header"><div><h3>Nueva área</h3><p>Solo las áreas activas se pueden asignar a nuevas actividades.</p></div></div>
                <div class="closing-card-body">
                    <form method="POST" action="{{ route('financial.closing.settings.areas.store') }}" class="add-grid grid-area">
                        @csrf
                        <div>
                            <label class="form-label" for="area-nombre">Nombre <span class="req">*</span></label>
                            <input type="text" id="area-nombre" name="nombre" maxlength="200" required class="form-input" value="{{ old('nombre') }}">
                        </div>
                        <button type="submit" class="btn-pill-primary"><i data-lucide="plus"></i> Crear área</button>
                    </form>
                </div>
            </div>

            @php
                $oldSources = array_map('intval', (array) old('origen', []));
                $oldTarget = (int) old('destino');
                $mergeOpen = $errors->has('origen') || $errors->has('destino') || $errors->has('origen.*') || session('merge_open');
            @endphp
            <details class="closing-card merge-card" @if($mergeOpen) open @endif>
                <summary class="closing-card-header">
                    <div>
                        <h3>Fusionar áreas</h3>
                        <p>Une áreas duplicadas o mal escritas (p. ej. "Contol Interno" → "CONTROL INTERNO"). Aplica a las actividades de todos los años.</p>
                    </div>
                    <i data-lucide="chevron-down" class="chevron"></i>
                </summary>
                <div class="closing-card-body">
                    <form method="POST" action="{{ route('financial.closing.settings.areas.merge') }}" id="merge-form"
                          onsubmit="return confirm(document.getElementById('merge-summary').dataset.confirm || '¿Aplicar la fusión?')">
                        @csrf
                        <div class="merge-grid">
                            <div>
                                <label class="form-label">Áreas a fusionar <span class="req">*</span></label>
                                <input type="search" class="form-input" style="margin-bottom: 6px" placeholder="Filtrar…" oninput="filterPick('pick-origen', this.value)">
                                <div class="pick-box" id="pick-origen">
                                    @foreach($areas as $option)
                                        <label data-name="{{ \App\Models\ClosingResponsible::normalize($option->nombre) }}">
                                            <input type="checkbox" name="origen[]" value="{{ $option->id_areas_cierre }}" data-label="{{ $option->nombre }}" data-activities="{{ $option->activities_count }}" @checked(in_array($option->id_areas_cierre, $oldSources, true))>
                                            <span>{{ $option->nombre }}</span>
                                            <span class="count">{{ $option->activities_count }} act.</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('origen')<div class="form-error">{{ $message }}</div>@enderror
                                @error('origen.*')<div class="form-error">{{ $message }}</div>@enderror
                            </div>
                            <i data-lucide="arrow-right" class="merge-arrow"></i>
                            <div>
                                <label class="form-label">Área que se conserva <span class="req">*</span></label>
                                <input type="search" class="form-input" style="margin-bottom: 6px" placeholder="Filtrar…" oninput="filterPick('pick-destino', this.value)">
                                <div class="pick-box" id="pick-destino">
                                    @foreach($areas as $option)
                                        <label data-name="{{ \App\Models\ClosingResponsible::normalize($option->nombre) }}">
                                            <input type="radio" name="destino" value="{{ $option->id_areas_cierre }}" data-label="{{ $option->nombre }}" @checked($option->id_areas_cierre === $oldTarget)>
                                            <span>{{ $option->nombre }}</span>
                                            @unless($option->is_active)<span class="count">inactiva</span>@endunless
                                        </label>
                                    @endforeach
                                </div>
                                <div class="form-help">Para dejar un nombre nuevo, renombra primero el área que se conserva en la tabla de abajo.</div>
                                @error('destino')<div class="form-error">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div class="merge-summary" id="merge-summary">Selecciona a la izquierda las áreas a eliminar y a la derecha el área que se conserva.</div>
                        <ul class="form-help" style="margin: 10px 0 14px 18px; list-style: disc">
                            <li>Las actividades de las áreas fusionadas pasan al área que se conserva; fechas, responsables, estados y alertas no cambian.</li>
                            <li>Las áreas fusionadas se eliminan y su nombre queda registrado como nombre anterior del área que se conserva.</li>
                        </ul>
                        <button type="submit" class="btn-pill-primary"><i data-lucide="git-merge"></i> Fusionar áreas</button>
                    </form>
                </div>
            </details>

            <div class="closing-card">
                <div class="closing-card-header"><div><h3>Áreas ({{ $areas->count() }})</h3><p>Edita el nombre y presiona guardar.</p></div></div>
                <div class="closing-table-wrap">
                    <table class="closing-table">
                        <thead><tr><th style="min-width: 320px">Nombre</th><th>Actividades</th><th>Estado</th><th></th></tr></thead>
                        <tbody>
                            @forelse($areas as $area)
                                <tr class="{{ $area->is_active ? '' : 'is-inactive' }}">
                                    <td>
                                        <form method="POST" action="{{ route('financial.closing.settings.areas.update', $area) }}" class="inline-form" style="grid-template-columns: minmax(0, 1fr) auto">
                                            @csrf @method('PUT')
                                            <input type="text" name="nombre" maxlength="200" required class="form-input" value="{{ $area->nombre }}" aria-label="Nombre del área">
                                            <button type="submit" class="action-btn" title="Guardar"><i data-lucide="save"></i></button>
                                        </form>
                                        @if($area->aliases->isNotEmpty())
                                            <div class="alias-list">
                                                <span>Nombres anteriores:</span>
                                                @foreach($area->aliases as $alias)
                                                    <span class="alias-chip">{{ $alias->nombre }}
                                                        <form method="POST" action="{{ route('financial.closing.settings.areas.alias.destroy', $alias) }}"
                                                              data-confirm="¿Quitar el nombre anterior &quot;{{ $alias->nombre }}&quot;?" onsubmit="return confirm(this.dataset.confirm)">
                                                            @csrf @method('DELETE')
                                                            <button type="submit" title="Quitar alias"><i data-lucide="x"></i></button>
                                                        </form>
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td>{{ $area->activities_count }}</td>
                                    <td><span class="status-badge {{ $area->is_active ? 'badge-ok' : 'badge-muted' }}">{{ $area->is_active ? 'Activa' : 'Inactiva' }}</span></td>
                                    <td>
                                        <form method="POST" action="{{ route('financial.closing.settings.areas.toggle', $area) }}" style="margin: 0" class="row-actions">
                                            @csrf
                                            <button type="submit" class="action-btn {{ $area->is_active ? 'danger' : '' }}" title="{{ $area->is_active ? 'Desactivar' : 'Activar' }}"><i data-lucide="{{ $area->is_active ? 'power-off' : 'power' }}"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4"><div class="closing-empty"><strong>No hay áreas registradas</strong></div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <script>
                (function () {
                    const form = document.getElementById('merge-form');
                    const summary = document.getElementById('merge-summary');

                    function updateSummary() {
                        const sources = Array.from(form.querySelectorAll('input[name="origen[]"]:checked'));
                        const sourceIds = sources.map((i) => i.value);

                        // El área que se conserva no puede estar entre las fusionadas.
                        form.querySelectorAll('input[name="destino"]').forEach((input) => {
                            input.disabled = sourceIds.includes(input.value);
                            if (input.disabled) { input.checked = false; }
                        });

                        const target = form.querySelector('input[name="destino"]:checked');
                        if (!sources.length || !target) {
                            summary.textContent = 'Selecciona a la izquierda las áreas a eliminar y a la derecha el área que se conserva.';
                            summary.dataset.confirm = '';
                            return;
                        }

                        const activities = sources.reduce((total, i) => total + Number(i.dataset.activities || 0), 0);
                        const text = 'Se fusionará ' + sources.map((i) => '"' + i.dataset.label + '"').join(', ') + ' en "' + target.dataset.label + '": '
                            + activities + ' actividad(es) cambiarán de área y ' + (sources.length === 1 ? 'el área fusionada se eliminará.' : 'las áreas fusionadas se eliminarán.');
                        summary.textContent = text;
                        summary.dataset.confirm = text + ' ¿Continuar?';
                    }

                    form.addEventListener('change', updateSummary);
                    updateSummary();
                })();

                function filterPick(id, term) {
                    const value = term.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
                    document.querySelectorAll('#' + id + ' label[data-name]').forEach((label) => {
                        label.style.display = !value || label.dataset.name.includes(value) || label.querySelector('input').checked ? '' : 'none';
                    });
                }
            </script>
        @endif

        {{-- ============================ RESPONSABLES ============================ --}}
        @if($tab === 'responsables')
            <template id="closing-user-options">
                <option value="">— Sin usuario de ColvaOne —</option>
                @foreach($users as $u)
                    <option value="{{ $u->id }}">{{ \App\Models\ClosingResponsible::userFullName($u) }} — {{ $u->email }}</option>
                @endforeach
            </template>

            @if($withoutEmail > 0)
                <div class="alert-box alert-warning">
                    <i data-lucide="mail-warning"></i>
                    <span><strong>{{ $withoutEmail }} responsable(s) activo(s) no recibirán alertas porque no tienen correo.</strong>
                        Vincula cada uno con su usuario de ColvaOne: las alertas se envían al correo registrado del usuario.</span>
                </div>
            @endif

            <div class="closing-card">
                <div class="closing-card-header"><div><h3>Agregar responsable</h3><p>Selecciona un usuario de ColvaOne: el nombre y el correo para las alertas se toman de su registro.</p></div></div>
                <div class="closing-card-body">
                    @php $availableUsers = $users->reject(fn ($u) => in_array($u->id, $linkedUserIds, true)); @endphp
                    <form method="POST" action="{{ route('financial.closing.settings.responsibles.store') }}" class="add-grid grid-resp-user">
                        @csrf
                        <div>
                            <label class="form-label" for="resp-user">Usuario de ColvaOne <span class="req">*</span></label>
                            <select id="resp-user" name="user_id" class="form-select" required>
                                <option value="">{{ $availableUsers->isEmpty() ? 'Todos los usuarios ya son responsables' : 'Seleccione un usuario…' }}</option>
                                @foreach($availableUsers as $u)
                                    <option value="{{ $u->id }}" @selected((int) old('user_id') === $u->id)>{{ \App\Models\ClosingResponsible::userFullName($u) }} — {{ $u->email }}{{ $u->position ? ' · ' . $u->position : '' }}</option>
                                @endforeach
                            </select>
                            @error('user_id')<div class="form-error">{{ $message }}</div>@enderror
                        </div>
                        <div>
                            <label class="form-label" for="resp-correos">Correos adicionales (opcional)</label>
                            <input type="text" id="resp-correos" name="correos" maxlength="1000" class="form-input" value="{{ old('correos') }}" placeholder="Solo si debe copiarse a otro buzón">
                            @error('correos')<div class="form-error">{{ $message }}</div>@enderror
                        </div>
                        <button type="submit" class="btn-pill-primary" @disabled($availableUsers->isEmpty())><i data-lucide="plus"></i> Agregar</button>
                    </form>
                </div>
            </div>

            @php
                $oldSources = array_map('intval', (array) old('origen', []));
                $oldTargets = array_map('intval', (array) old('destino', []));
                $mergeOpen = $errors->has('origen') || $errors->has('destino') || $errors->has('origen.*') || $errors->has('destino.*') || session('merge_open');
            @endphp
            <details class="closing-card merge-card" @if($mergeOpen) open @endif>
                <summary class="closing-card-header">
                    <div>
                        <h3>Fusionar o reemplazar responsables</h3>
                        <p>Corrige nombres duplicados o mal escritos (p. ej. "Dugar" → "Dugar Burgos") o separa un nombre que agrupa a varias personas
                            (p. ej. "Erica Paez Katherin Baron" → "Erica Paez" y "Katherin Baron").</p>
                    </div>
                    <i data-lucide="chevron-down" class="chevron"></i>
                </summary>
                <div class="closing-card-body">
                    <form method="POST" action="{{ route('financial.closing.settings.responsibles.merge') }}" id="merge-form"
                          onsubmit="return confirm(document.getElementById('merge-summary').dataset.confirm || '¿Aplicar el cambio?')">
                        @csrf
                        <div class="merge-grid">
                            <div>
                                <label class="form-label">Reemplazar <span class="req">*</span></label>
                                <input type="search" class="form-input" style="margin-bottom: 6px" placeholder="Filtrar…" oninput="filterPick('pick-origen', this.value)">
                                <div class="pick-box" id="pick-origen">
                                    @foreach($mergeOptions as $option)
                                        <label data-name="{{ \App\Models\ClosingResponsible::normalize($option->nombre) }}">
                                            <input type="checkbox" name="origen[]" value="{{ $option->id_responsables_cierre }}" data-label="{{ $option->nombre }}" data-activities="{{ $option->activities_count }}" @checked(in_array($option->id_responsables_cierre, $oldSources, true))>
                                            <span>{{ $option->nombre }}</span>
                                            <span class="count">{{ $option->activities_count }} act.</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('origen')<div class="form-error">{{ $message }}</div>@enderror
                                @error('origen.*')<div class="form-error">{{ $message }}</div>@enderror
                            </div>
                            <i data-lucide="arrow-right" class="merge-arrow"></i>
                            <div>
                                <label class="form-label">Reemplazar por <span class="req">*</span></label>
                                <input type="search" class="form-input" style="margin-bottom: 6px" placeholder="Filtrar…" oninput="filterPick('pick-destino', this.value)">
                                <div class="pick-box" id="pick-destino">
                                    @foreach($mergeOptions as $option)
                                        <label data-name="{{ \App\Models\ClosingResponsible::normalize($option->nombre) }}">
                                            <input type="checkbox" name="destino[]" value="{{ $option->id_responsables_cierre }}" data-label="{{ $option->nombre }}" @checked(in_array($option->id_responsables_cierre, $oldTargets, true))>
                                            <span>{{ $option->nombre }}</span>
                                            @unless($option->is_active)<span class="count">inactivo</span>@endunless
                                        </label>
                                    @endforeach
                                </div>
                                <div class="form-help">¿La persona no aparece? Agrégala primero desde "Agregar responsable" con su usuario de ColvaOne.</div>
                                @error('destino')<div class="form-error">{{ $message }}</div>@enderror
                                @error('destino.*')<div class="form-error">{{ $message }}</div>@enderror
                            </div>
                        </div>
                        <div class="merge-summary" id="merge-summary">Selecciona a la izquierda los nombres a eliminar y a la derecha el responsable o responsables que los reemplazan.</div>
                        <ul class="form-help" style="margin: 10px 0 14px 18px; list-style: disc">
                            <li>Las actividades de los responsables reemplazados pasan a los de destino; las fechas, estados y alertas no cambian.</li>
                            <li>Los responsables reemplazados se eliminan y su nombre queda registrado como nombre anterior de los de destino.</li>
                            <li>Con un solo destino, este conserva sus correos y suma los de los reemplazados (y su usuario, si no tenía).</li>
                        </ul>
                        <button type="submit" class="btn-pill-primary"><i data-lucide="git-merge"></i> Aplicar reemplazo</button>
                    </form>
                </div>
            </details>

            <form method="GET" action="{{ route('financial.closing.settings.index') }}" class="closing-filters">
                <input type="hidden" name="tab" value="responsables">
                <div class="filter-pill search"><i data-lucide="search"></i><input type="text" name="buscar" value="{{ $search }}" placeholder="Buscar por nombre o correo..."></div>
                <button type="submit" class="btn-pill-secondary"><i data-lucide="filter"></i> Buscar</button>
                @if($search !== '')
                    <a href="{{ route('financial.closing.settings.index', ['tab' => 'responsables']) }}" class="btn-pill-danger"><i data-lucide="x"></i> Limpiar</a>
                @endif
            </form>

            <div class="closing-card">
                <div class="closing-card-header"><div><h3>Responsables ({{ $responsibles->count() }})</h3><p>Vincula cada responsable con su usuario de ColvaOne y presiona guardar: toma el nombre y el correo del usuario.</p></div></div>
                <div class="closing-table-wrap">
                    <table class="closing-table">
                        <thead><tr><th style="min-width: 560px">Responsable · Usuario de ColvaOne · Correos adicionales</th><th>Recibe alertas en</th><th>Actividades</th><th>Estado</th><th></th></tr></thead>
                        <tbody>
                            @forelse($responsibles as $responsible)
                                @php $emails = $responsible->alertEmails(); @endphp
                                <tr class="{{ $responsible->is_active ? '' : 'is-inactive' }}">
                                    <td>
                                        <div class="resp-title">
                                            <strong>{{ $responsible->nombre }}</strong>
                                            @if($responsible->user)
                                                <span class="status-badge badge-ok" title="{{ $responsible->user->email }}"><i data-lucide="user-check" style="width: 11px; height: 11px"></i> Usuario ColvaOne{{ $responsible->user->is_active ? '' : ' (inactivo)' }}</span>
                                            @else
                                                <span class="status-badge badge-warn">Sin usuario</span>
                                            @endif
                                        </div>
                                        <form method="POST" action="{{ route('financial.closing.settings.responsibles.update', $responsible) }}" class="inline-form" style="grid-template-columns: minmax(220px, 1.3fr) minmax(170px, 1fr) auto">
                                            @csrf @method('PUT')
                                            <input type="hidden" name="buscar" value="{{ $search }}">
                                            <select name="user_id" class="form-select js-user-select" data-selected="{{ $responsible->user?->is_active ? $responsible->user_id : '' }}" aria-label="Usuario de ColvaOne"></select>
                                            <input type="text" name="correos" maxlength="1000" class="form-input" value="{{ $responsible->correos }}" placeholder="Correos adicionales (opcional)" aria-label="Correos adicionales">
                                            <button type="submit" class="action-btn" title="Guardar"><i data-lucide="save"></i></button>
                                        </form>
                                        @if($responsible->aliases->isNotEmpty())
                                            <div class="alias-list">
                                                <span>Nombres anteriores:</span>
                                                @foreach($responsible->aliases as $alias)
                                                    <span class="alias-chip">{{ $alias->nombre }}
                                                        <form method="POST" action="{{ route('financial.closing.settings.responsibles.alias.destroy', $alias) }}"
                                                              data-confirm="¿Quitar el nombre anterior &quot;{{ $alias->nombre }}&quot;?" onsubmit="return confirm(this.dataset.confirm)">
                                                            @csrf @method('DELETE')
                                                            <button type="submit" title="Quitar alias"><i data-lucide="x"></i></button>
                                                        </form>
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td style="font-size: 12px">
                                        @forelse($emails as $email)<div>{{ $email }}</div>@empty<span class="status-badge badge-warn">Sin correo</span>@endforelse
                                    </td>
                                    <td style="text-align: center">{{ $responsible->activities_count }}</td>
                                    <td><span class="status-badge {{ $responsible->is_active ? 'badge-ok' : 'badge-muted' }}">{{ $responsible->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                                    <td>
                                        <form method="POST" action="{{ route('financial.closing.settings.responsibles.toggle', $responsible) }}" style="margin: 0"
                                              onsubmit="return confirm('{{ $responsible->is_active ? '¿Desactivar este responsable? Dejará de recibir alertas.' : '¿Activar este responsable?' }}')">
                                            @csrf
                                            <button type="submit" class="action-btn {{ $responsible->is_active ? 'danger' : '' }}" title="{{ $responsible->is_active ? 'Desactivar' : 'Activar' }}"><i data-lucide="{{ $responsible->is_active ? 'user-x' : 'user-check' }}"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><div class="closing-empty"><strong>No hay responsables registrados</strong><span>Agrega un usuario de ColvaOne como responsable o asígnalo al registrar una actividad.</span></div></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <script>
                (function () {
                    const template = document.getElementById('closing-user-options');
                    document.querySelectorAll('.js-user-select').forEach(function (select) {
                        select.appendChild(template.content.cloneNode(true));
                        select.value = select.dataset.selected || '';
                    });

                    const form = document.getElementById('merge-form');
                    const summary = document.getElementById('merge-summary');
                    const checked = (name) => Array.from(form.querySelectorAll('input[name="' + name + '[]"]:checked'));
                    const quote = (inputs) => inputs.map((i) => '"' + i.dataset.label + '"').join(', ');

                    function updateSummary() {
                        const sources = checked('origen');
                        const targets = checked('destino');
                        const sourceIds = sources.map((i) => i.value);

                        // Un responsable no puede ser origen y destino a la vez.
                        form.querySelectorAll('input[name="destino[]"]').forEach((input) => {
                            input.disabled = sourceIds.includes(input.value);
                            if (input.disabled) { input.checked = false; }
                        });

                        if (!sources.length || !checked('destino').length) {
                            summary.textContent = 'Selecciona a la izquierda los nombres a eliminar y a la derecha el responsable o responsables que los reemplazan.';
                            summary.dataset.confirm = '';
                            return;
                        }

                        const activities = sources.reduce((total, i) => total + Number(i.dataset.activities || 0), 0);
                        const text = 'Se reemplazará ' + quote(sources) + ' por ' + quote(checked('destino')) + ' en ' + activities
                            + ' asignación(es) de actividades. ' + (sources.length === 1 ? 'El responsable reemplazado se eliminará.' : 'Los responsables reemplazados se eliminarán.');
                        summary.textContent = text;
                        summary.dataset.confirm = text + ' ¿Continuar?';
                    }

                    form.addEventListener('change', updateSummary);
                    updateSummary();
                })();

                function filterPick(id, term) {
                    const value = term.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
                    document.querySelectorAll('#' + id + ' label[data-name]').forEach((label) => {
                        label.style.display = !value || label.dataset.name.includes(value) || label.querySelector('input').checked ? '' : 'none';
                    });
                }
            </script>
        @endif

        {{-- ============================ CAMPOS ============================ --}}
        @if($tab === 'campos')
            <div class="closing-card">
                <div class="closing-card-header"><div><h3>Campos del cronograma</h3><p>Área, Responsable, Concepto y las fechas mensuales son esenciales: no se pueden desactivar.</p></div></div>
                <div class="closing-table-wrap">
                    <table class="closing-table">
                        <thead><tr><th>Campo</th><th>Tipo</th><th>Configuración</th><th>Estado</th><th></th></tr></thead>
                        <tbody>
                            @foreach($systemFields as $field)
                                <tr class="{{ $field->is_active ? '' : 'is-inactive' }}">
                                    <td style="font-weight: 600">{{ $field->etiqueta }} @if($field->es_esencial)<span class="chip"><i data-lucide="lock" style="width: 11px; height: 11px"></i> Esencial</span>@endif</td>
                                    <td>{{ \App\Models\ClosingField::TYPES[$field->tipo] ?? $field->tipo }}</td>
                                    <td>
                                        @if($field->es_esencial)
                                            <span class="muted">{{ $field->obligatorio ? 'Obligatorio' : 'Opcional' }} · siempre visible</span>
                                        @else
                                            <form method="POST" action="{{ route('financial.closing.settings.fields.update', $field) }}" style="display: flex; gap: 14px; align-items: center; flex-wrap: wrap; margin: 0">
                                                @csrf @method('PUT')
                                                <label class="form-check"><input type="checkbox" name="obligatorio" value="1" @checked($field->obligatorio)> Obligatorio</label>
                                                <label class="form-check"><input type="checkbox" name="mostrar_en_tabla" value="1" @checked($field->mostrar_en_tabla)> Mostrar en la tabla</label>
                                                <button type="submit" class="action-btn" title="Guardar"><i data-lucide="save"></i></button>
                                            </form>
                                        @endif
                                    </td>
                                    <td><span class="status-badge {{ $field->is_active ? 'badge-ok' : 'badge-muted' }}">{{ $field->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                                    <td>
                                        @unless($field->es_esencial)
                                            <form method="POST" action="{{ route('financial.closing.settings.fields.toggle', $field) }}" style="margin: 0">
                                                @csrf
                                                <button type="submit" class="action-btn {{ $field->is_active ? 'danger' : '' }}" title="{{ $field->is_active ? 'Desactivar' : 'Activar' }}"><i data-lucide="{{ $field->is_active ? 'power-off' : 'power' }}"></i></button>
                                            </form>
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="closing-card">
                <div class="closing-card-header"><div><h3>Nuevo campo adicional</h3><p>Los campos adicionales aparecen en el formulario de actividades y en la exportación a Excel.</p></div></div>
                <div class="closing-card-body">
                    @php $newFieldIsList = old('tipo') === 'seleccion'; @endphp
                    <form method="POST" action="{{ route('financial.closing.settings.fields.store') }}" id="new-field-form" class="add-grid grid-field {{ $newFieldIsList ? '' : 'no-options' }}">
                        @csrf
                        <div>
                            <label class="form-label" for="field-etiqueta">Nombre del campo <span class="req">*</span></label>
                            <input type="text" id="field-etiqueta" name="etiqueta" maxlength="120" required class="form-input" value="{{ old('etiqueta') }}" placeholder="Ej.: Medio de entrega">
                        </div>
                        <div>
                            <label class="form-label" for="field-tipo">Tipo</label>
                            <select id="field-tipo" name="tipo" class="form-select">
                                @foreach(\App\Models\ClosingField::TYPES as $key => $label)
                                    <option value="{{ $key }}" @selected(old('tipo') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        {{-- Solo se muestra (y es obligatorio) cuando el tipo es "Lista de opciones". --}}
                        <div id="field-opciones-wrap" @unless($newFieldIsList) hidden @endunless>
                            <label class="form-label" for="field-opciones">Opciones (una por línea, solo para listas) <span class="req">*</span></label>
                            <textarea id="field-opciones" name="opciones" rows="2" class="form-textarea" placeholder="Athento&#10;Correo&#10;Invoway" @if($newFieldIsList) required @else disabled @endif>{{ old('opciones') }}</textarea>
                        </div>
                        <div style="display: grid; gap: 6px">
                            <label class="form-check"><input type="checkbox" name="obligatorio" value="1" @checked(old('obligatorio'))> Obligatorio</label>
                            <label class="form-check"><input type="checkbox" name="mostrar_en_tabla" value="1" @checked(old('mostrar_en_tabla'))> Ver en la tabla</label>
                            <button type="submit" class="btn-pill-primary btn-pill-sm"><i data-lucide="plus"></i> Crear</button>
                        </div>
                    </form>
                </div>
            </div>

            <script>
                (function () {
                    const form = document.getElementById('new-field-form');
                    const type = document.getElementById('field-tipo');
                    const wrap = document.getElementById('field-opciones-wrap');
                    const options = document.getElementById('field-opciones');

                    function syncOptions() {
                        const isList = type.value === 'seleccion';
                        wrap.hidden = !isList;
                        options.disabled = !isList;
                        options.required = isList;
                        form.classList.toggle('no-options', !isList);
                    }

                    type.addEventListener('change', syncOptions);
                    syncOptions();
                })();
            </script>

            @if($customFields->isNotEmpty())
                <div class="closing-card">
                    <div class="closing-card-header"><div><h3>Campos adicionales ({{ $customFields->count() }})</h3></div></div>
                    <div class="closing-table-wrap">
                        <table class="closing-table">
                            <thead><tr><th style="min-width: 760px">Configuración</th><th>Estado</th><th></th></tr></thead>
                            <tbody>
                                @foreach($customFields as $field)
                                    <tr class="{{ $field->is_active ? '' : 'is-inactive' }}">
                                        <td>
                                            <form method="POST" action="{{ route('financial.closing.settings.fields.update', $field) }}" class="inline-form" style="grid-template-columns: minmax(140px, 1fr) 150px minmax(160px, 1fr) auto auto auto">
                                                @csrf @method('PUT')
                                                <input type="text" name="etiqueta" maxlength="120" required class="form-input" value="{{ $field->etiqueta }}" aria-label="Nombre">
                                                <select name="tipo" class="form-select" aria-label="Tipo">
                                                    @foreach(\App\Models\ClosingField::TYPES as $key => $label)
                                                        <option value="{{ $key }}" @selected($field->tipo === $key)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                                <textarea name="opciones" rows="1" class="form-textarea" style="padding: 6px 10px; font-size: 12.5px" aria-label="Opciones" placeholder="Opciones (una por línea)">{{ implode("\n", $field->opciones ?? []) }}</textarea>
                                                <label class="form-check" style="font-size: 12px"><input type="checkbox" name="obligatorio" value="1" @checked($field->obligatorio)> Oblig.</label>
                                                <label class="form-check" style="font-size: 12px"><input type="checkbox" name="mostrar_en_tabla" value="1" @checked($field->mostrar_en_tabla)> Tabla</label>
                                                <button type="submit" class="action-btn" title="Guardar"><i data-lucide="save"></i></button>
                                            </form>
                                        </td>
                                        <td><span class="status-badge {{ $field->is_active ? 'badge-ok' : 'badge-muted' }}">{{ $field->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                                        <td>
                                            <form method="POST" action="{{ route('financial.closing.settings.fields.toggle', $field) }}" style="margin: 0">
                                                @csrf
                                                <button type="submit" class="action-btn {{ $field->is_active ? 'danger' : '' }}" title="{{ $field->is_active ? 'Desactivar' : 'Activar' }}"><i data-lucide="{{ $field->is_active ? 'power-off' : 'power' }}"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @endif

        {{-- ============================ ESTADOS ============================ --}}
        @if($tab === 'estados')
            <div class="closing-card">
                <div class="closing-card-header">
                    <div>
                        <h3>Estados configurables</h3>
                        <p>Son los estados que se asignan a cada vencimiento mensual: una actividad puede estar completada en enero y pendiente en febrero. Su color se usa en la tabla del cronograma y en las tarjetas "Pendientes / en proceso" y "Completados".</p>
                    </div>
                </div>
                <div class="closing-table-wrap">
                    <table class="closing-table">
                        <thead><tr><th style="min-width: 600px">Nombre · Color · Tipo · Orden</th><th>Vencimientos</th><th>Estado</th><th></th></tr></thead>
                        <tbody>
                            @foreach($statuses as $status)
                                <tr class="{{ $status->is_active ? '' : 'is-inactive' }}">
                                    <td>
                                        <form method="POST" action="{{ route('financial.closing.settings.statuses.update', $status) }}" class="inline-form" style="grid-template-columns: minmax(140px, 1fr) 60px 210px 70px auto">
                                            @csrf @method('PUT')
                                            <input type="text" name="nombre" maxlength="100" required class="form-input" value="{{ $status->nombre }}" aria-label="Nombre">
                                            <input type="color" name="color" class="form-input" value="{{ $status->color }}" aria-label="Color">
                                            @if($status->es_sistema)
                                                <span class="muted" style="font-size: 12px">{{ \App\Models\ClosingStatus::TYPES[$status->tipo] }} · sistema</span>
                                            @else
                                                <select name="tipo" class="form-select" aria-label="Tipo">
                                                    <option value="abierto" @selected($status->tipo === 'abierto')>{{ \App\Models\ClosingStatus::TYPES['abierto'] }}</option>
                                                    <option value="cerrado" @selected($status->tipo === 'cerrado')>{{ \App\Models\ClosingStatus::TYPES['cerrado'] }}</option>
                                                </select>
                                            @endif
                                            <input type="number" name="orden" min="0" max="999" class="form-input" value="{{ $status->orden }}" aria-label="Orden">
                                            <button type="submit" class="action-btn" title="Guardar"><i data-lucide="save"></i></button>
                                        </form>
                                    </td>
                                    <td>{{ $status->deadlines_count }}</td>
                                    <td><span class="status-badge" style="background: {{ $status->color }}1a; color: {{ $status->color }}; border-color: {{ $status->color }}55">{{ $status->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                                    <td>
                                        @unless($status->es_sistema)
                                            <form method="POST" action="{{ route('financial.closing.settings.statuses.toggle', $status) }}" style="margin: 0">
                                                @csrf
                                                <button type="submit" class="action-btn {{ $status->is_active ? 'danger' : '' }}" title="{{ $status->is_active ? 'Desactivar' : 'Activar' }}"><i data-lucide="{{ $status->is_active ? 'power-off' : 'power' }}"></i></button>
                                            </form>
                                        @endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="closing-card">
                <div class="closing-card-header">
                    <div>
                        <h3>Condiciones calculadas por el sistema</h3>
                        <p>El sistema las asigna solo, según la fecha y los datos de cada vencimiento; no se eligen manualmente ni cambian las alertas. Solo se configura su color, que se aplica en la tabla del cronograma y en las tarjetas de indicadores.</p>
                    </div>
                </div>
                <div class="closing-table-wrap">
                    <table class="closing-table">
                        <thead><tr><th>Condición</th><th style="min-width: 260px">Cuándo aplica</th><th>Color</th></tr></thead>
                        <tbody>
                            @foreach($conditions as $condition)
                                @php $color = \App\Models\ClosingStatus::conditionColor($condition['key']); @endphp
                                <tr>
                                    <td style="white-space: nowrap">
                                        <span class="status-badge" style="background: {{ $color }}1a; color: {{ \App\Models\ClosingStatus::readableText($color) }}; border-color: {{ $color }}55">{{ $condition['status']?->nombre ?? $condition['default']['nombre'] }}</span>
                                        <div class="muted" style="font-size: 11.5px; margin-top: 4px">Calculado por el sistema</div>
                                    </td>
                                    <td class="muted" style="font-size: 12.5px">{{ $condition['regla'] }}</td>
                                    <td>
                                        @if($condition['status'])
                                            <form method="POST" action="{{ route('financial.closing.settings.statuses.update', $condition['status']) }}" class="inline-form" style="grid-template-columns: 60px auto">
                                                @csrf @method('PUT')
                                                <input type="color" name="color" class="form-input" value="{{ $color }}" aria-label="Color de {{ $condition['status']->nombre }}">
                                                <button type="submit" class="action-btn" title="Guardar color"><i data-lucide="save"></i></button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="closing-card">
                <div class="closing-card-header"><div><h3>Nuevo estado</h3><p>Abierto: sigue generando alertas (p. ej. "En revisión"). Cerrado: la actividad se considera cumplida (p. ej. "Entregado parcialmente").</p></div></div>
                <div class="closing-card-body">
                    <form method="POST" action="{{ route('financial.closing.settings.statuses.store') }}" class="add-grid grid-status">
                        @csrf
                        <div><label class="form-label" for="status-nombre">Nombre <span class="req">*</span></label><input type="text" id="status-nombre" name="nombre" maxlength="100" required class="form-input" value="{{ old('nombre') }}"></div>
                        <div><label class="form-label" for="status-color">Color</label><input type="color" id="status-color" name="color" class="form-input" value="{{ old('color', '#0ea5e9') }}"></div>
                        <div>
                            <label class="form-label" for="status-tipo">Tipo</label>
                            <select id="status-tipo" name="tipo" class="form-select">
                                <option value="abierto">{{ \App\Models\ClosingStatus::TYPES['abierto'] }}</option>
                                <option value="cerrado">{{ \App\Models\ClosingStatus::TYPES['cerrado'] }}</option>
                            </select>
                        </div>
                        <div><label class="form-label" for="status-orden">Orden</label><input type="number" id="status-orden" name="orden" min="0" max="999" class="form-input" value="{{ old('orden') }}"></div>
                        <button type="submit" class="btn-pill-primary"><i data-lucide="plus"></i> Crear</button>
                    </form>
                </div>
            </div>
        @endif
    </div>
</x-layouts.app>
