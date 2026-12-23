{{--
    Datos de un concepto (una fila del cronograma): área, concepto, responsables, observaciones,
    campos adicionales y fechas de enero a diciembre.

    $prefix     ''  (edición: name="concepto") o 'conceptos[KEY]' (registro múltiple: name="conceptos[KEY][concepto]")
    $dotPrefix  ''  o 'conceptos.KEY.' (para old() y errores)
    $uid        sufijo único para los id de los campos
    $useOld     false en la plantilla de "+ Agregar concepto"
    $multiple   true en el registro de varios conceptos (muestra número y botón Quitar)
--}}
@php
    $n = fn (string $key): string => $prefix === '' ? $key : $prefix . preg_replace('/^([^\[]+)/', '[$1]', $key);
    $o = fn (string $key, $default = null) => $useOld ? old($dotPrefix . $key, $default) : $default;
    $err = fn (string $key): ?string => $useOld ? $errors->first($dotPrefix . $key) : null;
    $cardUsers = collect($o('usuarios', $selectedUsers))->map(fn ($id) => (int) $id)->all();
    $cardCc = collect($o('copias', $selectedCc ?? []))->map(fn ($id) => (int) $id)->all();
    $cardKept = collect($o('responsables', $keptResponsibles->pluck('id_responsables_cierre')->all()))->map(fn ($id) => (int) $id)->all();
@endphp
<div class="closing-card concept-card" data-concept>
    <div class="closing-card-header">
        <div>
            @if($multiple)
                <h3><span class="concept-number" data-number>1</span> Concepto</h3>
                <p>Fila independiente del cronograma, con sus propios responsables y fechas.</p>
            @else
                <h3>Datos de la actividad</h3>
                <p>Área, concepto, responsables y fechas de vencimiento.</p>
            @endif
        </div>
        @if($multiple)
            <button type="button" class="btn-pill-danger btn-pill-sm" data-remove title="Quitar este concepto del formulario"><i data-lucide="trash-2"></i> Quitar</button>
        @endif
    </div>
    <div class="closing-card-body">
        <div class="form-grid">
            <div>
                <label class="form-label" for="area-{{ $uid }}">Área <span class="req">*</span></label>
                <select id="area-{{ $uid }}" name="{{ $n('id_areas_cierre') }}" class="form-select">
                    <option value="">Seleccione un área…</option>
                    @foreach($areas as $area)
                        <option value="{{ $area->id_areas_cierre }}" @selected((int) $o('id_areas_cierre', $activity->id_areas_cierre) === $area->id_areas_cierre)>
                            {{ $area->nombre }}{{ $area->is_active ? '' : ' (inactiva)' }}
                        </option>
                    @endforeach
                </select>
                <div class="form-help">Las áreas se administran en Ajustes → Áreas.</div>
                @if($message = $err('id_areas_cierre'))<div class="form-error">{{ $message }}</div>@endif
            </div>

            <div class="full">
                <label class="form-label" for="concepto-{{ $uid }}">Concepto <span class="req">*</span></label>
                <textarea id="concepto-{{ $uid }}" name="{{ $n('concepto') }}" rows="2" class="form-textarea" maxlength="2000" required data-concept-text>{{ $o('concepto', $activity->concepto) }}</textarea>
                @if($message = $err('concepto'))<div class="form-error">{{ $message }}</div>@endif
            </div>

            <div class="full">
                <label class="form-label">Responsable(s) <span class="req">*</span></label>
                <input type="search" class="form-input" style="margin-bottom: 6px" placeholder="Buscar usuario por nombre o correo…" aria-label="Buscar usuario" oninput="filterResponsibles(this)">
                <div class="resp-box">
                    @foreach($keptResponsibles as $responsible)
                        <label data-name="{{ \App\Models\ClosingResponsible::normalize($responsible->nombre . ' ' . $responsible->correos) }}">
                            <input type="checkbox" name="{{ $n('responsables[]') }}" value="{{ $responsible->id_responsables_cierre }}" @checked(in_array($responsible->id_responsables_cierre, $cardKept, true))>
                            <span class="resp-name">{{ $responsible->nombre }}</span>
                            <span class="chip" title="Responsable registrado en el cronograma sin usuario activo de ColvaOne. Vincúlalo en Ajustes → Responsables.">sin usuario</span>
                            <span class="resp-mail">{{ implode(', ', $responsible->alertEmails()) ?: 'sin correo' }}</span>
                        </label>
                    @endforeach
                    @forelse($users as $u)
                        @php $fullName = \App\Models\ClosingResponsible::userFullName($u); @endphp
                        <label data-name="{{ \App\Models\ClosingResponsible::normalize($fullName . ' ' . $u->email) }}">
                            <input type="checkbox" name="{{ $n('usuarios[]') }}" value="{{ $u->id }}" @checked(in_array($u->id, $cardUsers, true))>
                            <span class="resp-name">{{ $fullName }}@if($u->position)<small> · {{ $u->position }}</small>@endif</span>
                            @if(in_array($u->id, $inactiveResponsibleUsers, true))<span class="chip warn" title="Desactivado en Ajustes → Responsables: no recibirá alertas">alertas desactivadas</span>@endif
                            <span class="resp-mail">{{ $u->email }}</span>
                        </label>
                    @empty
                        <div class="muted" style="padding: 8px 0; font-size: 13px">No hay usuarios activos registrados.</div>
                    @endforelse
                </div>
                <div class="form-help">Lista de usuarios de ColvaOne. Las alertas se envían al correo de cada usuario seleccionado.</div>
                @if($message = $err('responsables'))<div class="form-error">{{ $message }}</div>@endif
                @if($message = $err('usuarios.*'))<div class="form-error">{{ $message }}</div>@endif
            </div>

            @if($ccEnabled ?? false)
                <div class="full">
                    <label class="form-label">Enviar copia a (CC)</label>
                    <input type="search" class="form-input" style="margin-bottom: 6px" placeholder="Buscar usuario por nombre o correo…" aria-label="Buscar usuario para enviar copia" oninput="filterResponsibles(this)">
                    <div class="resp-box">
                        @foreach($users as $u)
                            @php $fullName = \App\Models\ClosingResponsible::userFullName($u); @endphp
                            <label data-name="{{ \App\Models\ClosingResponsible::normalize($fullName . ' ' . $u->email) }}">
                                <input type="checkbox" name="{{ $n('copias[]') }}" value="{{ $u->id }}" @checked(in_array($u->id, $cardCc, true))>
                                <span class="resp-name">{{ $fullName }}@if($u->position)<small> · {{ $u->position }}</small>@endif</span>
                                <span class="resp-mail">{{ $u->email }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div class="form-help">Opcional. Reciben en copia las alertas de vencimiento y los avisos de cambio de estado, y pueden consultar la actividad en el cronograma, sin editarla. Si un responsable también está en copia, recibe un solo correo.</div>
                    @if($message = $err('copias.*'))<div class="form-error">{{ $message }}</div>@endif
                </div>
            @endif

            @if($notesField?->is_active)
                <div class="full">
                    <label class="form-label" for="observaciones-{{ $uid }}">Observaciones @if($notesField->obligatorio)<span class="req">*</span>@endif</label>
                    <textarea id="observaciones-{{ $uid }}" name="{{ $n('observaciones') }}" rows="2" class="form-textarea" maxlength="2000">{{ $o('observaciones', $activity->observaciones) }}</textarea>
                    @if($message = $err('observaciones'))<div class="form-error">{{ $message }}</div>@endif
                </div>
            @endif

            @foreach($customFields as $field)
                @php $value = $o('campos.' . $field->clave, $activity->customValue($field->clave)); $name = $n("campos[{$field->clave}]"); $id = "campo-{$field->clave}-{$uid}"; @endphp
                <div class="{{ $field->tipo === 'texto_largo' ? 'full' : '' }}">
                    <label class="form-label" for="{{ $id }}">{{ $field->etiqueta }} @if($field->obligatorio)<span class="req">*</span>@endif</label>
                    @switch($field->tipo)
                        @case('texto_largo')
                            <textarea id="{{ $id }}" name="{{ $name }}" rows="2" class="form-textarea" maxlength="2000">{{ $value }}</textarea>
                            @break
                        @case('numero')
                            <input type="number" step="any" id="{{ $id }}" name="{{ $name }}" class="form-input" value="{{ $value }}">
                            @break
                        @case('fecha')
                            <input type="date" id="{{ $id }}" name="{{ $name }}" class="form-input" value="{{ $value }}">
                            @break
                        @case('seleccion')
                            <select id="{{ $id }}" name="{{ $name }}" class="form-select">
                                <option value="">Seleccione…</option>
                                @foreach($field->opciones ?? [] as $option)
                                    <option value="{{ $option }}" @selected((string) $value === (string) $option)>{{ $option }}</option>
                                @endforeach
                            </select>
                            @break
                        @default
                            <input type="text" id="{{ $id }}" name="{{ $name }}" class="form-input" maxlength="2000" value="{{ $value }}">
                    @endswitch
                    @if($message = $err('campos.' . $field->clave))<div class="form-error">{{ $message }}</div>@endif
                </div>
            @endforeach
        </div>

        <details class="months-block" open>
            <summary>
                <span>Fechas de vencimiento (enero a diciembre)</span>
                <small>Todas son opcionales. Cada mes es el período contable; la fecha puede ser de otro mes o año y se guarda sin modificarse. Marca N/A cuando no aplica.</small>
            </summary>
            <div class="months-grid">
                @foreach(\App\Models\ClosingDeadline::MONTHS as $m => $monthName)
                    @php
                        $deadline = $deadlines[$m] ?? null;
                        $na = (bool) $o("meses.$m.no_aplica", $deadline?->no_aplica);
                        $needsReview = $deadline && ($deadline->requiere_revision || $deadline->es_propuesta);
                        $secondDate = $o("meses.$m.fecha_2", $deadline?->fecha_vencimiento_2?->toDateString());
                    @endphp
                    <div class="month-card {{ $needsReview ? 'review' : '' }}" data-month-card>
                        <h4>
                            <span>{{ $monthName }}</span>
                            <label class="form-check" style="font-size: 12px; font-weight: 600">
                                <input type="checkbox" name="{{ $n("meses[$m][no_aplica]") }}" value="1" @checked($na) data-na> N/A
                            </label>
                        </h4>
                        <input type="date" name="{{ $n("meses[$m][fecha]") }}" class="form-input" aria-label="Fecha {{ $monthName }}"
                               value="{{ $o("meses.$m.fecha", $deadline?->fecha_vencimiento?->toDateString()) }}" @disabled($na) data-date>
                        @if(\App\Models\ClosingDeadline::secondDateEnabled())
                            {{-- Segunda fecha opcional del mes (alertas propias). --}}
                            <div class="second-date" data-second-date @if(! filled($secondDate)) hidden @endif>
                                <label class="second-date-label">Segunda fecha (opcional)</label>
                                <div class="second-date-row">
                                    <input type="date" name="{{ $n("meses[$m][fecha_2]") }}" class="form-input" aria-label="Segunda fecha {{ $monthName }}"
                                           value="{{ $secondDate }}" @disabled($na || ! filled($secondDate)) data-date-2>
                                    <button type="button" class="action-btn danger" title="Quitar la segunda fecha" aria-label="Quitar la segunda fecha de {{ $monthName }}" data-remove-date><i data-lucide="x"></i></button>
                                </div>
                            </div>
                            <button type="button" class="add-date-btn" data-add-date @if(filled($secondDate) || $na) hidden @endif><i data-lucide="plus"></i> Agregar otra fecha</button>
                        @endif
                        <select name="{{ $n("meses[$m][id_estados_cierre]") }}" class="form-select" aria-label="Estado {{ $monthName }}">
                            @foreach($statuses as $status)
                                <option value="{{ $status->id_estados_cierre }}" @selected((int) $o("meses.$m.id_estados_cierre", $deadline?->id_estados_cierre ?? \App\Models\ClosingStatus::pendingId()) === $status->id_estados_cierre)>{{ $status->nombre }}</option>
                            @endforeach
                        </select>
                        <input type="text" name="{{ $n("meses[$m][observaciones]") }}" class="form-input" maxlength="1000" placeholder="Observaciones"
                               value="{{ $o("meses.$m.observaciones", $deadline?->observaciones) }}" aria-label="Observaciones {{ $monthName }}">
                        @if($needsReview)
                            <div class="form-help" style="color: #92400e">
                                <i data-lucide="alert-triangle" style="width: 12px; height: 12px"></i>
                                {{ $deadline->es_propuesta ? 'Fecha propuesta pendiente de validación (sin alertas).' : $deadline->nota_revision }}
                            </div>
                            <label class="form-check" style="font-size: 12px"><input type="checkbox" name="{{ $n("meses[$m][validar]") }}" value="1"> Confirmo que la fecha es correcta</label>
                        @endif
                        @if($message = $err("meses.$m.fecha"))<div class="form-error">{{ $message }}</div>@endif
                        @if($message = $err("meses.$m.fecha_2"))<div class="form-error">{{ $message }}</div>@endif
                    </div>
                @endforeach
            </div>
        </details>
    </div>
</div>
