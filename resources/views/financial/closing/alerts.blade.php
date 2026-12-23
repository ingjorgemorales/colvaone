<x-layouts.app title="Historial de alertas | Cronograma Cierre | {{ config('app.name') }}" heading="Financiera" subheading="Cronograma de cierre · Historial de alertas">
    @include('financial.closing._styles')

    @php
        $badge = [
            'programada' => 'badge-info', 'enviada' => 'badge-ok', 'error' => 'badge-error',
            'sin_destinatarios' => 'badge-warn', 'omitida' => 'badge-muted',
        ];
    @endphp

    <div class="closing-page">
        @include('financial.closing._nav')

        <div class="alert-box alert-info">
            <i data-lucide="info"></i>
            <span>
                Las alertas se envían automáticamente todos los días a las 7:00 a. m. (hora Colombia) con el servicio de correo de ColvaOne:
                <strong>faltan {{ $days }} días</strong>, <strong>falta 1 día</strong> y <strong>vence hoy</strong>,
                dirigidas a los responsables asignados a cada actividad, a sus correos registrados en el sistema.
                Cada alerta se envía una sola vez y solo en su día exacto: si ese día ya pasó (por ejemplo, la fecha se registró con poca anticipación), no se envía tarde.
                Si la fecha cambia, las alertas pendientes se recalculan.
            </span>
        </div>

        <div class="closing-kpis" style="grid-template-columns: repeat(auto-fit, minmax(150px, 1fr))">
            @foreach(\App\Models\ClosingAlert::STATUSES as $key => $label)
                <a class="closing-kpi" href="{{ route('financial.closing.alerts', $status === $key ? [] : ['estado' => $key]) }}"
                   style="border-left-color: {{ ['programada' => '#2563eb', 'enviada' => '#16a34a', 'error' => '#dc2626', 'sin_destinatarios' => '#d97706', 'omitida' => '#94a3b8'][$key] }}">
                    <div class="kpi-label">{{ $label }}</div>
                    <div class="kpi-value">{{ $counts[$key] ?? 0 }}</div>
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('financial.closing.alerts') }}" class="closing-filters">
            <div class="filter-pill search">
                <i data-lucide="search"></i>
                <input type="text" name="search" value="{{ $search }}" placeholder="Correo, responsable o concepto...">
            </div>
            <div class="filter-pill">
                <label for="estado">Estado:</label>
                <select id="estado" name="estado">
                    <option value="">Todos</option>
                    @foreach(\App\Models\ClosingAlert::STATUSES as $key => $label)
                        <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-pill">
                <label for="tipo">Tipo:</label>
                <select id="tipo" name="tipo">
                    <option value="">Todos</option>
                    @foreach(\App\Models\ClosingAlert::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="filter-pill"><label for="desde">Desde:</label><input type="date" id="desde" name="desde" value="{{ $from }}"></div>
            <div class="filter-pill"><label for="hasta">Hasta:</label><input type="date" id="hasta" name="hasta" value="{{ $to }}"></div>
            <button type="submit" class="btn-pill-secondary"><i data-lucide="filter"></i> Filtrar</button>
            @if($search !== '' || $status !== '' || $type !== '' || $from || $to)
                <a href="{{ route('financial.closing.alerts') }}" class="btn-pill-danger"><i data-lucide="x"></i> Limpiar</a>
            @endif
        </form>

        <div class="closing-card">
            <div class="closing-card-header">
                <div>
                    <h3>Notificaciones del cronograma</h3>
                    <p>Primero las programadas; luego las procesadas, de la más reciente a la más antigua.</p>
                </div>
                @if(auth()->user()->hasPermission('closing.settings'))
                    <form method="POST" action="{{ route('financial.closing.alerts.run') }}" style="margin: 0"
                          onsubmit="return confirm('¿Enviar ahora las alertas programadas para hoy? Las ya enviadas no se repiten.')">
                        @csrf
                        <button type="submit" class="btn-pill-secondary btn-pill-sm"><i data-lucide="send"></i> Enviar alertas pendientes de hoy</button>
                    </form>
                @endif
            </div>
            <div class="closing-table-wrap">
                <table class="closing-table">
                    <thead>
                        <tr>
                            <th>Programada</th>
                            <th>Tipo</th>
                            <th>Actividad</th>
                            <th>Vencimiento</th>
                            <th>Destinatarios</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($alerts as $alert)
                            @php $activity = $alert->deadline?->activity; @endphp
                            <tr>
                                <td style="white-space: nowrap">
                                    <div style="font-weight: 600">{{ $alert->fecha_programada->format('d/m/Y') }}</div>
                                    @if($alert->enviado_at)<div class="muted" style="font-size: 11.5px">Enviada {{ $alert->enviado_at->format('d/m/Y H:i') }}</div>@endif
                                </td>
                                <td style="white-space: nowrap">{{ \App\Models\ClosingAlert::TYPES[$alert->tipo] ?? $alert->tipo }}</td>
                                <td style="min-width: 240px">
                                    <div style="font-weight: 600; color: #1e293b">{{ $activity?->concepto ?? '—' }}</div>
                                    <div class="muted" style="font-size: 11.5px">{{ $activity?->area?->nombre }} · {{ $activity?->responsibleNames(', ') }}</div>
                                </td>
                                <td style="white-space: nowrap">
                                    {{ $alert->fecha_vencimiento->format('d/m/Y') }}
                                    @if($alert->deadline)<div class="muted" style="font-size: 11.5px">Período {{ $alert->deadline->monthName() }} {{ $activity?->schedule?->anio }}</div>@endif
                                </td>
                                <td style="min-width: 200px; font-size: 12.5px">
                                    @php $shown = $alert->displayRecipients(); @endphp
                                    @forelse($shown['recipients'] as $recipient)
                                        <div>{{ $recipient['email'] }} <span class="muted">{{ ! empty($recipient['responsable']) ? '· ' . $recipient['responsable'] : '' }}{{ ($recipient['tipo'] ?? 'para') === 'copia' ? ' (CC)' : '' }}</span></div>
                                    @empty
                                        @if($shown['live'])
                                            <span style="color: #b45309">Sin responsables con correo</span>
                                        @else
                                            <span class="muted">—</span>
                                        @endif
                                    @endforelse
                                    @if($shown['without_email'])
                                        <div style="font-size: 11.5px; color: #b45309; margin-top: 2px">Sin correo: {{ implode(', ', $shown['without_email']) }}</div>
                                    @endif
                                </td>
                                <td style="min-width: 160px">
                                    <span class="status-badge {{ $badge[$alert->estado] ?? 'badge-muted' }}">{{ \App\Models\ClosingAlert::STATUSES[$alert->estado] ?? $alert->estado }}</span>
                                    @if($alert->intentos > 1)<span class="muted" style="font-size: 11px">{{ $alert->intentos }} intentos</span>@endif
                                    @if($alert->mensaje_error)
                                        <div style="font-size: 11.5px; color: {{ $alert->estado === 'enviada' ? '#92400e' : '#991b1b' }}; margin-top: 4px">{{ \Illuminate\Support\Str::limit($alert->mensaje_error, 180) }}</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <div class="closing-empty">
                                        <div class="icon"><i data-lucide="mail" style="width: 24px; height: 24px"></i></div>
                                        <strong>No hay alertas registradas</strong>
                                        <span>Las alertas se programan automáticamente al registrar fechas de vencimiento.</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($alerts->hasPages())
                <div style="padding: 16px 20px; border-top: 1px solid #e2e8f0; background: #fafbfc">
                    {{ $alerts->links('vendor.pagination.colvaone') }}
                </div>
            @endif
        </div>
    </div>
</x-layouts.app>
