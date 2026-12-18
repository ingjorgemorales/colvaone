@php
    /** @var \App\Models\ClosingDeadline|null $deadline */
    $indicator = $deadline
        ? $deadline->indicator($today, $days)
        : ['key' => 'sin_fecha', 'label' => 'Sin fecha programada', 'color' => $sinFechaColor = \App\Models\ClosingStatus::indicatorColor('sin_fecha'), 'background' => \App\Models\ClosingStatus::indicatorBackground('sin_fecha', $sinFechaColor), 'status' => null, 'status_key' => null];
    $needsReview = $deadline && ($deadline->requiere_revision || $deadline->es_propuesta);
    $canEditDates = $canEditDates ?? auth()->user()->hasPermission('closing.edit');
    $canEditStatus = $canEditStatus ?? ($canEditDates || auth()->user()->hasPermission('closing.status'));
    $editable = $canEditStatus && ($deadline || $canEditDates) && $activity->is_active;
    $monthName = \App\Models\ClosingDeadline::MONTHS[$month];

    $payload = [
        'url' => route('financial.closing.cell', [$activity, $month]),
        'mes' => $monthName . ' ' . $activity->schedule->anio,
        'concepto' => \Illuminate\Support\Str::limit($activity->concepto, 90),
        'fecha' => $deadline?->fecha_vencimiento?->toDateString(),
        'noAplica' => (bool) $deadline?->no_aplica,
        'estado' => $deadline?->id_estados_cierre,
        'observaciones' => $deadline?->observaciones,
        'revision' => $deadline?->requiere_revision ? $deadline->nota_revision : null,
        'propuesta' => (bool) $deadline?->es_propuesta,
        'formula' => $deadline?->es_calculada ? $deadline->formula_origen : null,
        'cumplimiento' => $deadline?->fecha_cumplimiento
            ? 'Completado el ' . $deadline->fecha_cumplimiento->format('d/m/Y H:i') . ($deadline->completedBy ? ' por ' . $deadline->completedBy->name : '')
            : null,
        'indicador' => $indicator['label'],
        'existe' => (bool) $deadline,
    ];

    $tooltip = collect([
        $monthName . ': ' . ($deadline?->fecha_vencimiento ? \App\Models\ClosingDeadline::spanishDate($deadline->fecha_vencimiento) : ($deadline?->no_aplica ? 'No aplica' : 'Sin fecha programada')),
        $indicator['label'] . ($indicator['status'] && $indicator['status'] !== $indicator['label'] ? ' · ' . $indicator['status'] : ''),
        $deadline?->observaciones ? 'Obs.: ' . $deadline->observaciones : null,
        $deadline?->requiere_revision ? 'Revisión: ' . $deadline->nota_revision : null,
        $deadline?->es_propuesta ? 'Fecha propuesta pendiente de validación (sin alertas).' : null,
    ])->filter()->implode("\n");
@endphp
<td class="cell-month ind-{{ $indicator['key'] }} {{ $needsReview ? 'has-review' : '' }} {{ ($highlightMonth ?? null) === $month ? 'is-month' : '' }}"
    data-cell="{{ json_encode($payload) }}"
    @if($editable) data-editable="1" tabindex="0" role="button" aria-label="Editar {{ $monthName }}: {{ \Illuminate\Support\Str::limit($activity->concepto, 40) }}" @endif
    style="--ind: {{ $indicator['color'] }}; --ind-bg: {{ $indicator['background'] }}"
    title="{{ $tooltip }}">
    @if($deadline?->no_aplica)
        <span class="cell-na">N/A</span>
    @elseif($deadline?->fecha_vencimiento)
        <span class="cell-date">{{ $deadline->fecha_vencimiento->format('d/m/Y') }}</span>
        <span class="cell-meta">
            {{ mb_substr(\App\Models\ClosingDeadline::WEEKDAYS[$deadline->fecha_vencimiento->dayOfWeek], 0, 3) }}
            @if(in_array($indicator['key'], ['vencido', 'hoy', 'proximo', 'completado'], true))
                · <strong>{{ $indicator['label'] }}</strong>
            @elseif($indicator['status'] && $indicator['key'] === 'abierto' && $indicator['status_key'] !== \App\Models\ClosingStatus::PENDING)
                · <span style="color: {{ $indicator['color'] }}; font-weight: 700">{{ $indicator['label'] }}</span>
            @endif
        </span>
    @else
        <span class="cell-empty">—</span>
    @endif
    @if($needsReview || $deadline?->observaciones || $deadline?->es_calculada)
        <span class="cell-flags">
            @if($needsReview)<i data-lucide="alert-triangle" class="flag-review"></i>@endif
            @if($deadline?->observaciones)<i data-lucide="message-square-text" class="flag-note"></i>@endif
            @if($deadline?->es_calculada)<i data-lucide="sigma" class="flag-formula"></i>@endif
        </span>
    @endif
</td>
