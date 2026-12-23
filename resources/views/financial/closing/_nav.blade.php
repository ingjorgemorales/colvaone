@php
    $navUser = auth()->user();
    $yearParam = isset($schedule) && $schedule ? ['anio' => $schedule->anio] : [];
    $navTabs = [
        ['route' => 'financial.closing.index', 'active' => 'financial.closing.index', 'label' => 'Cronograma', 'icon' => 'calendar-range', 'permission' => \App\Models\ClosingActivity::VIEW_PERMISSIONS, 'gate' => 'closing.cc-access', 'params' => $yearParam],
        ['route' => 'financial.closing.alerts', 'active' => 'financial.closing.alerts', 'label' => 'Historial de alertas', 'icon' => 'mail-check', 'permission' => 'closing.alerts', 'params' => []],
        ['route' => 'financial.closing.settings.index', 'active' => 'financial.closing.settings.*', 'label' => 'Ajustes', 'icon' => 'settings', 'permission' => 'closing.settings', 'params' => []],
    ];
@endphp

<div class="closing-nav">
    <nav class="closing-tabs" aria-label="Cronograma de cierre">
        @foreach($navTabs as $navTab)
            @if($navUser->hasAnyPermission((array) $navTab['permission']) || (! empty($navTab['gate']) && \Illuminate\Support\Facades\Gate::allows($navTab['gate'])))
                <a href="{{ route($navTab['route'], $navTab['params']) }}" class="closing-tab {{ request()->routeIs($navTab['active']) ? 'active' : '' }}">
                    <i data-lucide="{{ $navTab['icon'] }}"></i>
                    <span>{{ $navTab['label'] }}</span>
                </a>
            @endif
        @endforeach
    </nav>

    <div class="closing-actions">
        @if(request()->routeIs('financial.closing.index') && $navUser->hasPermission('closing.export') && isset($schedule) && $schedule)
            <a href="{{ route('financial.closing.export', request()->query() + $yearParam) }}" class="btn-pill-secondary" data-no-spinner="true" download>
                <i data-lucide="download"></i>
                <span>Exportar Excel</span>
            </a>
        @endif
        @if($navUser->hasPermission('closing.create') && ! request()->routeIs('financial.closing.create', 'financial.closing.edit'))
            <a href="{{ route('financial.closing.create', $yearParam) }}" class="btn-pill-primary">
                <i data-lucide="plus"></i>
                <span>Nueva actividad</span>
            </a>
        @endif
    </div>
</div>

@if(session('success'))
    <div class="alert-box alert-success"><i data-lucide="check-circle-2"></i><span>{{ session('success') }}</span></div>
@endif

@if(session('error'))
    <div class="alert-box alert-error"><i data-lucide="alert-circle"></i><span>{{ session('error') }}</span></div>
@endif

@if($errors->any() && ! ($hideErrorSummary ?? false))
    <div class="alert-box alert-error">
        <i data-lucide="alert-circle"></i>
        <div>@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    </div>
@endif
