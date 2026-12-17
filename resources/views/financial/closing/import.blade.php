<x-layouts.app title="Importar Excel | Cronograma Cierre | {{ config('app.name') }}" heading="Financiera" subheading="Cronograma de cierre · Importar Excel">
    @include('financial.closing._styles')

    @php $report = session('import_report'); @endphp

    <div class="closing-page" style="max-width: 1200px">
        @include('financial.closing._nav')

        @if($report)
            <div class="closing-card">
                <div class="closing-card-header">
                    <div>
                        <h3>Resultado de la importación · Cronograma {{ $report['year'] }}</h3>
                        <p>Hoja importada: "{{ $report['sheet'] }}".
                            @if(! empty($report['ignored_sheets'])) Hojas ocultas ignoradas: {{ implode(', ', $report['ignored_sheets']) }}. @endif
                        </p>
                    </div>
                    <a href="{{ route('financial.closing.index', ['anio' => $report['year']]) }}" class="btn-pill-primary btn-pill-sm"><i data-lucide="calendar-range"></i> Ver cronograma</a>
                </div>
                <div class="closing-card-body">
                    <div class="closing-kpis" style="grid-template-columns: repeat(auto-fit, minmax(140px, 1fr))">
                        @foreach([
                            ['Actividades leídas', $report['activities'], 'ind-abierto'],
                            ['Nuevas', $report['created'], 'ind-completado'],
                            ['Actualizadas', $report['updated'], 'ind-proximo'],
                            ['Sin cambios (no duplicadas)', $report['unchanged'], 'ind-no_aplica'],
                            ['Fechas importadas', $report['deadlines'], 'ind-abierto'],
                            ['Celdas N/A', $report['not_applicable'], 'ind-no_aplica'],
                            ['Celdas vacías', $report['empty'], 'ind-sin_fecha'],
                            ['Requieren revisión', $report['review'], 'ind-revision'],
                        ] as [$label, $value, $class])
                            <div class="closing-kpi {{ $class }}" style="border-left-color: var(--ind)">
                                <div class="kpi-label">{{ $label }}</div>
                                <div class="kpi-value">{{ $value }}</div>
                            </div>
                        @endforeach
                    </div>

                    @if(! empty($report['errors']))
                        <div class="alert-box alert-error">
                            <i data-lucide="x-circle"></i>
                            <div><strong>Filas no importadas ({{ count($report['errors']) }}):</strong>
                                <ul style="margin: 6px 0 0 18px">@foreach($report['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
                            </div>
                        </div>
                    @endif

                    @if($report['not_in_file'] > 0)
                        <div class="alert-box alert-info">
                            <i data-lucide="info"></i>
                            <span>{{ $report['not_in_file'] }} actividad(es) del cronograma {{ $report['year'] }} no están en el archivo. No se modificaron ni se eliminaron; puedes desactivarlas desde el cronograma si ya no aplican.</span>
                        </div>
                    @endif

                    @if(! empty($report['responsibles_without_email']))
                        <div class="alert-box alert-warning">
                            <i data-lucide="mail-warning"></i>
                            <div>
                                <strong>{{ count($report['responsibles_without_email']) }} responsable(s) sin correo para alertas</strong>
                                ({{ $report['new_responsibles'] }} nuevos en esta importación). El Excel solo trae nombres:
                                vincúlalos con un usuario de ColvaOne o configura su correo en
                                @if(auth()->user()->hasPermission('closing.settings'))
                                    <a href="{{ route('financial.closing.settings.index', ['tab' => 'responsables']) }}">Ajustes → Responsables</a>.
                                @else
                                    Ajustes → Responsables.
                                @endif
                                <div style="margin-top: 6px">@foreach($report['responsibles_without_email'] as $name)<span class="chip warn">{{ $name }}</span>@endforeach</div>
                            </div>
                        </div>
                    @endif

                    @if(! empty($report['warnings']))
                        <details>
                            <summary style="cursor: pointer; font-weight: 700; color: #123f6e; font-size: 13px">Advertencias de la importación ({{ count($report['warnings']) }})</summary>
                            <ul style="margin: 10px 0 0 18px; font-size: 12.5px; color: #475569; line-height: 1.6">
                                @foreach($report['warnings'] as $warning)<li>{{ $warning }}</li>@endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            </div>
        @endif

        <div class="closing-card">
            <div class="closing-card-header">
                <div>
                    <h3>Importar cronograma desde Excel</h3>
                    <p>Se lee la hoja visible "CRONOGRAMA {año}" con las columnas Área, Responsable, Concepto y Enero a Diciembre.</p>
                </div>
                <a href="{{ route('financial.closing.template', ['anio' => $defaultYear]) }}" class="btn-pill-secondary btn-pill-sm" data-no-spinner="true" download>
                    <i data-lucide="file-spreadsheet"></i> Descargar plantilla
                </a>
            </div>
            <div class="closing-card-body">
                <form method="POST" action="{{ route('financial.closing.import') }}" enctype="multipart/form-data" onsubmit="this.querySelector('button[type=submit]').disabled = true">
                    @csrf
                    <div class="form-grid">
                        <div class="full">
                            <label class="form-label" for="archivo">Archivo Excel (.xlsx, .xls) <span class="req">*</span></label>
                            <input type="file" id="archivo" name="archivo" accept=".xlsx,.xls" class="form-input" required>
                            @error('archivo')<div class="form-error">{{ $message }}</div>@enderror
                        </div>
                        <div>
                            <label class="form-label" for="anio">Año del cronograma</label>
                            <input type="number" id="anio" name="anio" min="2000" max="2100" class="form-input" value="{{ old('anio') }}" placeholder="Automático (desde el nombre de la hoja)">
                            <div class="form-help">Déjalo vacío para tomar el año del nombre de la hoja (p. ej. "CRONOGRAMA 2026").</div>
                        </div>
                    </div>
                    <div style="display: flex; justify-content: flex-end; margin-top: 18px">
                        <button type="submit" class="btn-pill-primary"><i data-lucide="upload"></i> Importar</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="closing-card">
            <div class="closing-card-header"><div><h3>¿Cómo se interpreta el archivo?</h3></div></div>
            <div class="closing-card-body" style="font-size: 13px; color: #475569; line-height: 1.65">
                <ul style="margin: 0 0 0 18px">
                    <li><strong>Hojas:</strong> solo se importa la hoja visible del cronograma. Las hojas históricas u ocultas (2004, 2013, REEMBOLSABLES…) se ignoran.</li>
                    <li><strong>Fechas:</strong> cada celda mensual es un vencimiento independiente. Se guardan tal como están, aunque correspondan a otro mes o año; las que parecen inconsistentes con el período se marcan <em>para revisión</em>.</li>
                    <li><strong>Celdas vacías y N/A:</strong> vacía = sin fecha programada; N/A = no aplica. Ninguna genera alertas.</li>
                    <li><strong>Fórmulas</strong> (por ejemplo <code>=D27+5</code>): se guarda el valor calculado y se conserva la fórmula como referencia.</li>
                    <li><strong>Comentarios</strong> de las celdas (horarios, instrucciones): se guardan como observaciones del vencimiento.</li>
                    <li><strong>Varios responsables</strong> separados por "/", ",", "-" o "y" se registran por separado.</li>
                    <li><strong>Secciones</strong> como "ANEXOS PARA IMPUESTOS" y las notas al pie se conservan.</li>
                    <li><strong>Sin duplicados:</strong> reimportar el archivo actualiza las actividades existentes y conserva su estado (completado, en proceso).</li>
                </ul>
            </div>
        </div>

        @if($schedules->isNotEmpty())
            <div class="closing-card">
                <div class="closing-card-header"><div><h3>Cronogramas registrados</h3></div></div>
                <div class="closing-table-wrap">
                    <table class="closing-table">
                        <thead><tr><th>Año</th><th>Nombre</th><th>Actividades</th><th>Última actualización</th><th></th></tr></thead>
                        <tbody>
                            @foreach($schedules as $s)
                                <tr>
                                    <td style="font-weight: 700">{{ $s->anio }}</td>
                                    <td>{{ $s->nombre }}</td>
                                    <td>{{ $s->activities_count }}</td>
                                    <td>{{ $s->updated_at?->format('d/m/Y H:i') }}</td>
                                    <td><a href="{{ route('financial.closing.index', ['anio' => $s->anio]) }}" class="action-btn" title="Ver"><i data-lucide="eye"></i></a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</x-layouts.app>
