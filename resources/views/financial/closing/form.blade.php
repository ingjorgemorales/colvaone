@php
    $isEdit = $activity->exists;
    $title = $isEdit ? 'Editar actividad' : 'Nueva actividad';
    $schedule = $isEdit ? $activity->schedule : null;
    $normalize = fn (?string $text): string => \App\Models\ClosingResponsible::normalize($text);

    // Sección: lista de existentes o "+ Nueva sección".
    $sectionValue = old('seccion', $activity->seccion);
    $newSectionValue = old('nueva_seccion');
    $newSectionMode = filled($newSectionValue) || ($startNewSection && ! $errors->any());
    $sectionRequired = (bool) $sectionField?->obligatorio;

    // Registro múltiple: una tarjeta por concepto (se conservan las enviadas si hubo errores).
    $conceptKeys = $isEdit ? [null] : (array_keys((array) old('conceptos', [0 => []])) ?: [0]);
    $shared = [
        'activity' => $activity,
        'deadlines' => $deadlines,
        'selectedUsers' => $selectedUsers,
        'selectedCc' => $selectedCc,
        'keptResponsibles' => $keptResponsibles,
        'multiple' => ! $isEdit,
    ];
@endphp
<x-layouts.app title="{{ $title }} | Cronograma Cierre | {{ config('app.name') }}" heading="Financiera" subheading="Cronograma de cierre · {{ $title }}">
    @include('financial.closing._styles')

    <style>
        [hidden] { display: none !important; }
        .resp-box { border: 1px solid #cbd5e1; border-radius: 10px; max-height: 220px; overflow-y: auto; padding: 6px 10px; background: #fff; }
        .resp-box label { display: flex; align-items: center; gap: 8px; padding: 5px 2px; font-size: 13px; cursor: pointer; border-bottom: 1px dashed #eef2f7; }
        .resp-box label:last-child { border-bottom: none; }
        .resp-box input { width: 16px; height: 16px; accent-color: #123f6e; flex-shrink: 0; }
        .resp-box .resp-name { font-weight: 600; color: #1e293b; }
        .resp-box .resp-name small { font-weight: 400; color: #64748b; }
        .resp-box .resp-mail { margin-left: auto; font-size: 12px; color: #64748b; overflow-wrap: anywhere; text-align: right; }
        @media (max-width: 640px) { .resp-box label { flex-wrap: wrap; } .resp-box .resp-mail { margin-left: 24px; width: 100%; text-align: left; } }
        .months-block { margin-top: 18px; border-top: 1px solid #e2e8f0; padding-top: 14px; }
        .months-block summary { cursor: pointer; display: flex; flex-direction: column; gap: 2px; margin-bottom: 12px; list-style: none; }
        .months-block summary::-webkit-details-marker { display: none; }
        .months-block summary span { font-weight: 800; color: #123f6e; font-size: 14px; }
        .months-block summary span::before { content: '▸ '; display: inline-block; transition: transform .15s; }
        .months-block[open] summary span::before { content: '▾ '; }
        .months-block summary small { color: #64748b; font-size: 12px; }
        .months-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; }
        @media (max-width: 1200px) { .months-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 860px) { .months-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 520px) { .months-grid { grid-template-columns: minmax(0, 1fr); } }
        .month-card { border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px; background: #fafbfc; display: grid; gap: 8px; align-content: start; }
        .month-card h4 { margin: 0; font-size: 13px; font-weight: 800; color: #123f6e; display: flex; justify-content: space-between; align-items: center; gap: 6px; }
        .month-card .form-input, .month-card .form-select { padding: 8px 10px; font-size: 13px; }
        .month-card.review { border-color: #facc15; background: #fefce8; }
        .second-date { display: grid; gap: 4px; }
        .second-date-label { font-size: 11.5px; font-weight: 700; color: #475569; }
        .second-date-row { display: flex; gap: 6px; align-items: center; }
        .second-date-row .form-input { flex: 1; min-width: 0; }
        .add-date-btn {
            display: inline-flex; align-items: center; gap: 4px; justify-self: start; padding: 4px 10px; border-radius: 999px;
            border: 1px dashed #9bb8db; background: #fff; color: #123f6e; font-size: 12px; font-weight: 700; cursor: pointer;
        }
        .add-date-btn:hover, .add-date-btn:focus-visible { background: #eef4fb; border-color: #123f6e; }
        .add-date-btn svg { width: 12px; height: 12px; }
        .section-picker > div { display: flex; gap: 8px; align-items: stretch; flex-wrap: wrap; }
        .section-picker .form-select, .section-picker .form-input { flex: 1 1 280px; }
        .section-picker .btn-pill-secondary { white-space: nowrap; }
        .concept-card { border-left: 4px solid #123f6e; }
        .concept-number { display: inline-flex; align-items: center; justify-content: center; min-width: 24px; height: 24px; padding: 0 6px; margin-right: 4px; border-radius: 999px; background: #123f6e; color: #fff; font-size: 12px; }
        .add-concept-bar { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin: -4px 0 18px; padding: 14px 16px; border: 2px dashed #bfd3ea; border-radius: 14px; background: #f5f9fd; }
        .add-concept-bar .form-help { margin: 0; flex: 1 1 260px; }
    </style>

    <div class="closing-page" style="max-width: 1280px">
        @include('financial.closing._nav', ['hideErrorSummary' => false])

        <form method="POST" id="activity-form" action="{{ $isEdit ? route('financial.closing.update', $activity) : route('financial.closing.store') }}">
            @csrf
            @if($isEdit) @method('PUT') @endif

            <div class="closing-card">
                <div class="closing-card-header">
                    <div>
                        <h3>{{ $title }}</h3>
                        <p>
                            {{ $isEdit ? 'Cronograma ' . $year . '.' : 'Elige la sección y agrega uno o varios conceptos; cada concepto tiene sus propios responsables y fechas.' }}
                            Los campos con <span style="color: #dc2626">*</span> son obligatorios.
                        </p>
                    </div>
                    @if($isEdit && $activity->requiere_revision)
                        <span class="chip warn" title="{{ $activity->nota_revision }}"><i data-lucide="alert-triangle" style="width: 12px; height: 12px"></i> {{ $activity->nota_revision }}</span>
                    @endif
                </div>
                <div class="closing-card-body">
                    <div class="form-grid">
                        @unless($isEdit)
                            <div>
                                <label class="form-label" for="anio">Año del cronograma <span class="req">*</span></label>
                                <input type="number" id="anio" name="anio" class="form-input" min="2000" max="2100" required value="{{ old('anio', $year) }}">
                                <div class="form-help">Si el cronograma del año no existe, se crea automáticamente.</div>
                                @error('anio')<div class="form-error">{{ $message }}</div>@enderror
                            </div>
                        @endunless

                        @if($sectionField?->is_active)
                            <div class="full">
                                <label class="form-label" for="{{ $newSectionMode ? 'nueva_seccion' : 'seccion' }}">Sección @if($sectionRequired)<span class="req">*</span>@endif</label>
                                <div class="section-picker" data-section-picker>
                                    <div data-section-existing @if($newSectionMode) hidden @endif>
                                        <select id="seccion" name="seccion" class="form-select" @disabled($newSectionMode)>
                                            <option value="">{{ $sectionRequired ? 'Seleccione una sección…' : 'Sin sección — actividad general' }}</option>
                                            @foreach($sections as $section)
                                                <option value="{{ $section }}" @selected($normalize($section) === $normalize($sectionValue))>{{ $section }}</option>
                                            @endforeach
                                        </select>
                                        <button type="button" class="btn-pill-secondary" data-new-section><i data-lucide="folder-plus"></i> Nueva sección</button>
                                    </div>
                                    <div data-section-new @unless($newSectionMode) hidden @endunless>
                                        <input type="text" id="nueva_seccion" name="nueva_seccion" class="form-input" maxlength="150" value="{{ $newSectionValue }}"
                                               placeholder="Nombre de la nueva sección. Ej.: ANEXOS PARA IMPUESTOS" @disabled(! $newSectionMode)>
                                        <button type="button" class="btn-pill-secondary" data-pick-section><i data-lucide="list"></i> Elegir existente</button>
                                    </div>
                                </div>
                                <div class="form-help">
                                    @if($isEdit)
                                        Si cambias la sección, el concepto pasa al final de la sección elegida.
                                        @if($activity->seccion && auth()->user()->hasPermission('closing.create'))
                                            <a href="{{ route('financial.closing.create', ['anio' => $year, 'seccion' => $activity->seccion]) }}">Agregar otro concepto a esta sección</a>
                                        @endif
                                    @else
                                        Todos los conceptos de este formulario quedan en la misma sección.
                                        @unless($sectionRequired) Elige "Sin sección" para registrar actividades generales. @endunless
                                        Si escribes una sección que ya existe, se usa la existente.
                                    @endif
                                </div>
                                @error('seccion')<div class="form-error">{{ $message }}</div>@enderror
                                @error('nueva_seccion')<div class="form-error">{{ $message }}</div>@enderror
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <div id="concepts" data-next="{{ $isEdit ? 0 : max(array_map('intval', $conceptKeys)) + 1 }}">
                @foreach($conceptKeys as $key)
                    @include('financial.closing._concept', $shared + [
                        'prefix' => $isEdit ? '' : "conceptos[{$key}]",
                        'dotPrefix' => $isEdit ? '' : "conceptos.{$key}.",
                        'uid' => $isEdit ? 'edit' : "c{$key}",
                        'useOld' => true,
                    ])
                @endforeach
            </div>

            @unless($isEdit)
                <div class="add-concept-bar">
                    <button type="button" class="btn-pill-secondary" id="add-concept"><i data-lucide="plus"></i> Agregar concepto</button>
                    <span class="form-help">Agrega otro concepto a la misma sección sin repetirla. Cada concepto se guarda como una fila del cronograma con sus propios responsables y fechas.</span>
                </div>

                <template id="concept-template">
                    @include('financial.closing._concept', [
                        'activity' => new \App\Models\ClosingActivity(),
                        'deadlines' => [],
                        'selectedUsers' => [],
                        'selectedCc' => [],
                        'keptResponsibles' => collect(),
                        'multiple' => true,
                        'prefix' => 'conceptos[__IDX__]',
                        'dotPrefix' => 'conceptos.__IDX__.',
                        'uid' => 'c__IDX__',
                        'useOld' => false,
                    ])
                </template>
            @endunless

            <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap; margin-bottom: 30px">
                <a href="{{ route('financial.closing.index', ['anio' => $year]) }}" class="btn-pill-secondary">Cancelar</a>
                <button type="submit" class="btn-pill-primary"><i data-lucide="save"></i> <span data-save-label>{{ $isEdit ? 'Guardar cambios' : 'Guardar actividad' }}</span></button>
            </div>
        </form>
    </div>

    <script>
        function filterResponsibles(input) {
            const value = input.value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
            // Filtra solo la lista que acompaña al buscador (responsables o copia).
            input.parentElement.querySelectorAll('.resp-box label[data-name]').forEach((label) => {
                label.style.display = !value || label.dataset.name.includes(value) || label.querySelector('input').checked ? '' : 'none';
            });
        }

        (function () {
            const form = document.getElementById('activity-form');

            // N/A deshabilita la fecha del mes (también en los conceptos agregados después).
            form.addEventListener('change', (event) => {
                if (!event.target.matches('[data-na]')) return;
                const card = event.target.closest('[data-month-card]');
                card.querySelector('[data-date]').disabled = event.target.checked;
                // N/A: sin segunda fecha.
                const second = card.querySelector('[data-second-date]');
                const add = card.querySelector('[data-add-date]');
                if (second) {
                    const input = second.querySelector('[data-date-2]');
                    if (event.target.checked) { input.value = ''; input.disabled = true; second.hidden = true; }
                    add.hidden = event.target.checked || !second.hidden;
                }
            });

            // "+ Agregar otra fecha" / quitar la segunda fecha (la principal no cambia).
            form.addEventListener('click', (event) => {
                const addButton = event.target.closest('[data-add-date]');
                const removeButton = event.target.closest('[data-remove-date]');
                if (!addButton && !removeButton) return;
                const card = event.target.closest('[data-month-card]');
                const second = card.querySelector('[data-second-date]');
                const input = second.querySelector('[data-date-2]');
                const add = card.querySelector('[data-add-date]');
                if (addButton) {
                    second.hidden = false; input.disabled = false; add.hidden = true; input.focus();
                } else {
                    input.value = ''; input.disabled = true; second.hidden = true; add.hidden = false; add.focus();
                }
            });

            // Sección: lista de existentes o nueva.
            const picker = document.querySelector('[data-section-picker]');
            if (picker) {
                const existing = picker.querySelector('[data-section-existing]');
                const fresh = picker.querySelector('[data-section-new]');
                const select = existing.querySelector('select');
                const input = fresh.querySelector('input');
                const setMode = (isNew) => {
                    existing.hidden = isNew;
                    fresh.hidden = !isNew;
                    select.disabled = isNew;
                    input.disabled = !isNew;
                    (isNew ? input : select).focus();
                };
                picker.querySelector('[data-new-section]').addEventListener('click', () => setMode(true));
                picker.querySelector('[data-pick-section]').addEventListener('click', () => { input.value = ''; setMode(false); });
            }

            // Conceptos: agregar / quitar tarjetas.
            const list = document.getElementById('concepts');
            const template = document.getElementById('concept-template');
            if (!template) return;

            const saveLabel = form.querySelector('[data-save-label]');
            let next = Number(list.dataset.next) || 1;

            const renumber = () => {
                const cards = list.querySelectorAll('[data-concept]');
                cards.forEach((card, index) => {
                    card.querySelector('[data-number]').textContent = index + 1;
                    card.querySelector('[data-remove]').hidden = cards.length === 1;
                });
                saveLabel.textContent = cards.length === 1 ? 'Guardar actividad' : 'Guardar ' + cards.length + ' conceptos';
            };

            document.getElementById('add-concept').addEventListener('click', () => {
                list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__IDX__', String(next++)));
                const card = list.lastElementChild;
                if (window.lucide) lucide.createIcons();
                renumber();
                card.scrollIntoView({ behavior: 'smooth', block: 'start' });
                card.querySelector('select').focus({ preventScroll: true });
            });

            list.addEventListener('click', (event) => {
                const button = event.target.closest('[data-remove]');
                if (!button) return;
                const card = button.closest('[data-concept]');
                if (card.querySelector('[data-concept-text]').value.trim() !== '' && !confirm('¿Quitar este concepto del formulario? Se perderán los datos que escribiste en él.')) return;
                card.remove();
                renumber();
            });

            // Numeración consecutiva al enviar: los mensajes "Concepto N" coinciden con el orden en pantalla.
            form.addEventListener('submit', () => {
                list.querySelectorAll('[data-concept]').forEach((card, index) => {
                    card.querySelectorAll('[name]').forEach((field) => {
                        if (field.name.startsWith('conceptos[')) {
                            field.name = field.name.replace(/^conceptos\[[^\]]+\]/, 'conceptos[' + index + ']');
                        }
                    });
                });
            });

            renumber();
        })();
    </script>
</x-layouts.app>
