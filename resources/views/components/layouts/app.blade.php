<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name') }}</title>
    <script>
        (function () {
            try {
                var saved = JSON.parse(localStorage.getItem('colvaoneAccessibility') || '{}');
                if (saved.largeText) document.documentElement.classList.add('a11y-large-text');
                if (saved.highContrast) document.documentElement.classList.add('a11y-high-contrast');
                if (saved.reducedMotion) document.documentElement.classList.add('a11y-reduced-motion');
            } catch (e) {}
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <style>
        * { font-family: 'Inter', sans-serif; box-sizing: border-box; margin: 0; padding: 0; }
        body { background: #f0f4f8; min-height: 100vh; }

        .app-bg { position: fixed; inset: 0; overflow: hidden; z-index: -1; pointer-events: none; }
        .app-grid { position: absolute; inset: 0; background-image: linear-gradient(rgba(18,63,110,0.015) 1px,transparent 1px),linear-gradient(90deg,rgba(18,63,110,0.015) 1px,transparent 1px); background-size: 60px 60px; }
        .app-orb { position: absolute; border-radius: 50%; filter: blur(100px); }
        .app-orb-1 { width: 400px; height: 400px; background: rgba(18,63,110,0.06); top: -10%; left: -5%; animation: orb1 25s ease-in-out infinite; }
        .app-orb-2 { width: 300px; height: 300px; background: rgba(5,150,105,0.05); bottom: -10%; right: -5%; animation: orb2 22s ease-in-out infinite; }
        @keyframes orb1 { 0%,100%{transform:translate(0,0)} 50%{transform:translate(50px,40px)} }
        @keyframes orb2 { 0%,100%{transform:translate(0,0)} 50%{transform:translate(-40px,-50px)} }

        .layout { display: flex; min-height: 100vh; }

        /* Sidebar */
        .sidebar {
            position: fixed; top: 0; left: 0; bottom: 0; width: 260px; z-index: 50;
            background: rgba(255,255,255,0.9); backdrop-filter: blur(20px);
            border-right: 1px solid rgba(18,63,110,0.06);
            display: flex; flex-direction: column;
            transition: width 0.3s ease, transform 0.3s ease;
        }
        @media (min-width: 1024px) {
            .sidebar { transform: translateX(0) !important; }
        }
        .sidebar.mobile-closed { transform: translateX(-100%); }

        /* Collapsed sidebar */
        .sidebar.collapsed { width: 72px; overflow: hidden; }
        .sidebar.collapsed .sidebar-header .logo-text,
        .sidebar.collapsed .nav-label { display: none; }
        .sidebar.collapsed .sidebar-header { justify-content: center; padding: 16px 8px; }
        .sidebar.collapsed .sidebar-header img { height: 32px; width: 32px; object-fit: contain; }
        .sidebar.collapsed .nav-link { justify-content: center; padding: 10px; gap: 0; }
        .sidebar.collapsed .sidebar-footer { padding: 12px 8px; }

        .sidebar-header {
            display: flex; align-items: center; gap: 12px;
            padding: 16px 20px; border-bottom: 1px solid rgba(18,63,110,0.06);
            min-height: 64px;
        }
        .sidebar-header img { height: 36px; width: auto; transition: height 0.3s; }
        .sidebar-close {
            margin-left: auto; background: none; border: none; cursor: pointer;
            padding: 6px; border-radius: 6px; color: #94a3b8; display: flex; align-items: center; justify-content: center;
        }
        .sidebar-close:hover { background: rgba(0,0,0,0.05); }

        .sidebar-nav { flex: 1; overflow-y: auto; overflow-x: hidden; padding: 12px; }
        .nav-link {
            display: flex; align-items: center; gap: 12px; padding: 10px 14px;
            border-radius: 10px; font-size: 14px; font-weight: 500;
            color: #475569; text-decoration: none; transition: all 0.2s;
        }
        .nav-link:hover { background: rgba(18,63,110,0.04); color: #123f6e; }
        .nav-link.active { background: rgba(18,63,110,0.08); color: #123f6e; font-weight: 600; }
        .nav-link i { width: 20px; height: 20px; flex-shrink: 0; }

        /* Submenu */
        .nav-sub-toggle {
            margin-left: auto; display: flex; align-items: center; justify-content: center;
            width: 20px; height: 20px; border-radius: 6px; color: #94a3b8;
            transition: transform 0.2s, background 0.2s; flex-shrink: 0;
        }
        .nav-sub-toggle i { width: 14px !important; height: 14px !important; }
        .nav-sub-toggle:hover { background: rgba(18,63,110,0.08); color: #123f6e; }
        .nav-sub-toggle.is-open { transform: rotate(180deg); }
        .nav-sub { display: flex; flex-direction: column; gap: 4px; padding: 6px 0 4px 34px; }
        .nav-sub-link {
            display: block; padding: 7px 12px; border-radius: 8px;
            font-size: 12px; font-weight: 600; letter-spacing: 0.02em;
            color: #475569; text-decoration: none;
            background: rgba(18,63,110,0.04);
            border: 1px solid rgba(18,63,110,0.06);
            transition: all 0.2s; white-space: nowrap;
            overflow: hidden; text-overflow: ellipsis;
        }
        .nav-sub-link:hover { background: rgba(18,63,110,0.08); color: #123f6e; }
        .nav-sub-link.active {
            background: rgba(18,63,110,0.10); color: #123f6e;
            border-color: rgba(18,63,110,0.22); font-weight: 700;
            box-shadow: inset 3px 0 0 #123f6e;
        }
        .sidebar.collapsed .nav-sub { display: none; }

        .sidebar-footer {
            padding: 16px; border-top: 1px solid rgba(18,63,110,0.06);
            position: relative; overflow: hidden;
        }
        .sidebar-footer .expand-icon {
            display: flex; align-items: center; justify-content: center;
            width: 32px; height: 32px; margin: 0 auto; border-radius: 8px;
            background: rgba(18,63,110,0.04); color: #94a3b8; cursor: pointer;
            transition: all 0.3s ease;
        }
        .sidebar-footer .expand-icon:hover { background: rgba(18,63,110,0.08); color: #123f6e; transform: scale(1.1); }
        .sidebar-footer .expand-icon:active { transform: scale(0.95); }

        /* Main area */
        .main-area { flex: 1; min-width: 0; display: flex; flex-direction: column; transition: margin-left 0.3s ease; }
        @media (min-width: 1024px) {
            .main-area { margin-left: 260px; }
            .main-area.sidebar-collapsed { margin-left: 72px; }
        }

        /* Header */
        .header {
            position: sticky; top: 0; z-index: 40;
            display: flex; align-items: center; gap: 12px;
            height: 64px; padding: 0 24px;
            background: rgba(255,255,255,0.8); backdrop-filter: blur(20px);
            border-bottom: 1px solid rgba(18,63,110,0.06);
        }
        .hamburger {
            display: flex; align-items: center; justify-content: center;
            width: 40px; height: 40px; border-radius: 10px;
            background: none; border: none; cursor: pointer;
            color: #475569; transition: background 0.2s; flex-shrink: 0;
        }
        .hamburger:hover { background: rgba(18,63,110,0.04); }
        .header-title { flex: 1; min-width: 0; overflow: hidden; }
        .header-title h1 { font-size: 17px; font-weight: 600; color: #1e293b; line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .header-title p { font-size: 13px; color: #94a3b8; line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .header-actions { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }

        @media (max-width: 640px) {
            .header { padding: 0 12px; gap: 8px; }
            .hamburger { width: 36px; height: 36px; }
            .header-title h1 { font-size: 15px; }
            .header-title p { font-size: 11.5px; margin-top: 1px; }
            .header-actions { gap: 6px; }
            .user-menu-trigger { padding: 2px; gap: 0; }
            .user-menu-trigger .user-menu-chevron { display: none; }
            /* Espacio inferior para que los botones flotantes (accesibilidad y chat) no tapen el contenido. */
            .content { padding: 16px 12px 150px; }
            .form-actions { flex-direction: column; align-items: stretch !important; }
            .form-actions.form-actions-reverse { flex-direction: column-reverse; }
            .form-actions > .btn-primary,
            .form-actions > .btn-secondary { width: 100%; }
        }

        .content { flex: 1; padding: 24px; max-width: 1200px; width: 100%; margin: 0 auto; }

        .card {
            background: rgba(255,255,255,0.75); backdrop-filter: blur(16px);
            border: 1px solid rgba(255,255,255,0.6); border-radius: 16px;
            box-shadow: 0 4px 20px rgba(18,63,110,0.04);
        }

        .btn-primary {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            padding: 10px 20px; border-radius: 10px; border: none;
            white-space: nowrap; flex-shrink: 0;
            font-weight: 600; font-size: 14px; cursor: pointer; color: white;
            background: linear-gradient(135deg, #123f6e, #1d5f99);
            text-decoration: none; transition: all 0.3s;
        }
        .btn-primary:hover { transform: translateY(-1px); box-shadow: 0 4px 15px rgba(18,63,110,0.2); }
        .btn-secondary {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            padding: 10px 20px; border-radius: 10px;
            white-space: nowrap; flex-shrink: 0;
            border: 1px solid rgba(18,63,110,0.12);
            font-weight: 500; font-size: 14px; cursor: pointer; color: #123f6e;
            background: rgba(18,63,110,0.04); text-decoration: none; transition: all 0.3s;
        }
        .btn-secondary:hover { background: rgba(18,63,110,0.08); }

        .avatar {
            background: linear-gradient(135deg, #123f6e, #1d5f99);
            color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 12px; flex-shrink: 0;
        }

        .user-menu-trigger {
            display: flex; align-items: center; gap: 8px;
            background: none; border: none; cursor: pointer;
            padding: 4px 8px; border-radius: 10px; transition: background 0.2s;
        }
        .user-menu-trigger:hover { background: rgba(18,63,110,0.04); }
        .user-menu {
            position: absolute; right: 0; top: 100%; margin-top: 8px;
            width: 240px; border-radius: 12px; padding: 4px;
            border: 1px solid rgba(18,63,110,0.08);
            background: rgba(255,255,255,0.95); backdrop-filter: blur(20px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.08); z-index: 50;
        }
        .user-menu-item {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 14px; border-radius: 8px; font-size: 13px;
            color: #475569; text-decoration: none; transition: background 0.2s;
        }
        .user-menu-item:hover { background: rgba(18,63,110,0.04); }
        .user-menu-item i { width: 16px; height: 16px; color: #94a3b8; }

        .sidebar-overlay {
            position: fixed; inset: 0; background: rgba(18,63,110,0.3);
            backdrop-filter: blur(4px); z-index: 40;
        }

        .input-field {
            width: 100%; padding: 10px 14px; border-radius: 10px;
            border: 1px solid rgba(18,63,110,0.12); background: rgba(255,255,255,0.7);
            color: #1e293b; font-size: 14px; outline: none; transition: all 0.3s;
        }
        .input-field:focus { border-color: rgba(18,63,110,0.35); box-shadow: 0 0 0 3px rgba(18,63,110,0.06); }

        /* Tooltip for collapsed sidebar */
        .nav-tooltip {
            position: absolute; left: 100%; top: 50%; transform: translateY(-50%);
            margin-left: 8px; padding: 6px 12px; border-radius: 8px;
            background: #1e293b; color: white; font-size: 12px; font-weight: 500;
            white-space: nowrap; pointer-events: none; opacity: 0;
            transition: opacity 0.2s; z-index: 60;
        }
        .nav-link:hover .nav-tooltip { opacity: 1; }

        /* Spinner */
        #app-spinner {
            position: fixed; inset: 0; z-index: 9999;
            background: rgba(240,244,248,0.85); backdrop-filter: blur(6px);
            display: flex; align-items: center; justify-content: center;
            transition: opacity 0.3s ease;
        }
        #app-spinner.hidden { opacity: 0; pointer-events: none; }
        .spinner-logo-wrap {
            position: relative; width: 80px; height: 80px;
            display: flex; align-items: center; justify-content: center;
        }
        .spinner-logo-wrap img { width: 40px; height: 40px; object-fit: contain; position: relative; z-index: 1; }
        .spinner-ring {
            position: absolute; inset: 0; border-radius: 50%;
            border: 3px solid rgba(18,63,110,0.08);
            border-top-color: #123f6e; border-right-color: #1d5f99;
            animation: spin 1s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        .upload-spinner { width:14px;height:14px;border:2px solid rgba(255,255,255,.45);border-top-color:#fff;border-radius:50%;animation:spin .7s linear infinite;display:inline-block; }

        /* Preferencias de accesibilidad aplicadas globalmente. */
        html.a11y-large-text {
            zoom: 1.18;
            font-size: 118%;
        }
        @supports not (zoom: 1.18) {
            html.a11y-large-text body,
            html.a11y-large-text .content,
            html.a11y-large-text .main-area,
            html.a11y-large-text .sidebar {
                font-size: 16px;
            }
            html.a11y-large-text :is(p, span, a, label, input, select, textarea, button, th, td, li, dd, dt, h1, h2, h3, h4, h5, h6, strong, b, small) {
                font-size: 1.15em !important;
            }
        }
        html.a11y-high-contrast body { background: #fff; color: #111827; }
        html.a11y-high-contrast .card,
        html.a11y-high-contrast .header,
        html.a11y-high-contrast .sidebar { background: #fff; border-color: #334155; }
        html.a11y-high-contrast .nav-link,
        html.a11y-high-contrast .nav-sub-link { color: #111827; }
        html.a11y-high-contrast .nav-link.active,
        html.a11y-high-contrast .nav-sub-link.active { background: #dbeafe; color: #0f172a; }
        html.a11y-high-contrast .input-field,
        html.a11y-high-contrast select,
        html.a11y-high-contrast textarea { border-color: #334155 !important; background: #fff !important; color: #111827 !important; }
        html.a11y-reduced-motion *,
        html.a11y-reduced-motion *::before,
        html.a11y-reduced-motion *::after {
            animation-duration: .01ms !important;
            animation-iteration-count: 1 !important;
            scroll-behavior: auto !important;
            transition-duration: .01ms !important;
        }
        /* Se ubica encima del boton del chat para mantener ambos accesibles. */
        .a11y-launcher { position: fixed; right: 20px; bottom: 86px; z-index: 9000; }
        .a11y-launcher > button {
            width: 48px; height: 48px; border: 0; border-radius: 14px; cursor: pointer;
            display: grid; place-items: center; color: #fff; background: #123f6e;
            box-shadow: 0 8px 24px rgba(18,63,110,.25);
        }
        .a11y-panel {
            position: absolute; right: 0; bottom: 58px; width: min(300px, calc(100vw - 32px));
            padding: 16px; border: 1px solid rgba(18,63,110,.12); border-radius: 14px;
            background: #fff; box-shadow: 0 14px 40px rgba(15,23,42,.18); color: #1e293b;
        }
        .a11y-panel h2 { font-size: 15px; margin: 0 0 12px; }
        .a11y-panel button { width: 100%; min-height: 40px; margin-top: 8px; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 9px; background: #fff; color: #1e293b; cursor: pointer; text-align: left; }
        .a11y-panel button:hover, .a11y-panel button:focus-visible { background: #eff6ff; border-color: #123f6e; }
        .a11y-panel button[aria-pressed="true"] { background: #eff6ff; border-color: #123f6e; color: #123f6e; font-weight: 600; }
        .a11y-panel .a11y-status { font-size: 12px; color: #64748b; margin: 10px 0 0; line-height: 1.4; }
        :focus-visible { outline: 3px solid #f59e0b !important; outline-offset: 2px; }
        @media (max-width: 640px) {
            .a11y-launcher { right: 14px; bottom: 82px; }
            .a11y-panel { right: 0; bottom: 58px; }
        }
    </style>
</head>
<body>
    <div id="app-spinner">
        <div class="spinner-logo-wrap">
            <div class="spinner-ring"></div>
            <img src="{{ asset('images/logo_icono.png') }}" alt="ColvaOne">
        </div>
    </div>

    <div class="app-bg">
        <div class="app-grid"></div>
        <div class="app-orb app-orb-1"></div>
        <div class="app-orb app-orb-2"></div>
    </div>

    <div x-data="{
        sidebarOpen: false,
        collapsed: localStorage.getItem('sidebarCollapsed') === 'true',
        toggleCollapse() {
            this.collapsed = !this.collapsed;
            localStorage.setItem('sidebarCollapsed', this.collapsed);
            const sb = document.getElementById('sidebar');
            const ma = document.querySelector('.main-area');
            if (this.collapsed) { sb.classList.add('collapsed'); ma.classList.add('sidebar-collapsed'); }
            else { sb.classList.remove('collapsed'); ma.classList.remove('sidebar-collapsed'); }
            this.$nextTick(() => lucide.createIcons());
        }
    }" class="layout">
        <!-- Overlay movil -->
        <template x-if="sidebarOpen">
            <div class="sidebar-overlay" @click="sidebarOpen = false" x-transition.opacity></div>
        </template>

        <!-- Sidebar -->
        <aside class="sidebar" id="sidebar" :class="(window.innerWidth < 1024 && !sidebarOpen) ? 'mobile-closed' : (collapsed ? 'collapsed' : '')">
            <div class="sidebar-header">
                <img :src="collapsed ? '{{ asset('images/logo_icono.png') }}' : '{{ asset('images/logo-login.png') }}'" alt="Logo" style="transition:all 0.3s ease">
                <span class="logo-text" style="font-size:16px;font-weight:700;color:#123f6e;white-space:nowrap">ONE</span>
                <button class="sidebar-close" @click="sidebarOpen = false" style="display:none" x-init="$watch('sidebarOpen', v => $el.style.display = (window.innerWidth < 1024 && v) ? 'flex' : 'none')">
                    <i data-lucide="x" style="width:20px;height:20px"></i>
                </button>
            </div>
            <nav class="sidebar-nav">
                @foreach ($navigationItems ?? collect(config('navigation.items'))->where('enabled', true)->sortBy('order') as $item)
                    @php
                        $isLinked = filled($item['route']);
                        $children = $item['children'] ?? [];
                        $routeIndicator = request()->route('indicator');
                        $defaultIndicatorCategory = auth()->check()
                            ? array_key_first(\App\Models\Indicator::allowedCategoriesFor(auth()->user()))
                            : 'I';
                        $currentIndicatorCategory = request('categoria')
                            ?: ($routeIndicator?->category)
                            ?: ((request()->routeIs('indicators.index') || request()->routeIs('indicators.list')) ? $defaultIndicatorCategory : null);
                        $childIsActive = function (array $child) use ($currentIndicatorCategory): bool {
                            $childRoute = $child['route'] ?? null;

                            if (! filled($childRoute)) {
                                return false;
                            }

                            $childParams = $child['params'] ?? [];
                            $childActiveRoute = $child['active_route'] ?? null;
                            $matchesConfiguredRoute = (request()->routeIs($childRoute) || ($childActiveRoute && request()->routeIs($childActiveRoute)))
                                && collect($childParams)->every(fn ($v, $k) => (string) request($k) === (string) $v);

                            if ($matchesConfiguredRoute) {
                                return true;
                            }

                            return str_starts_with((string) $childRoute, 'indicators.')
                                && request()->routeIs('indicators.*')
                                && isset($childParams['categoria'])
                                && (string) $currentIndicatorCategory === (string) $childParams['categoria'];
                        };
                        $isActive = $isLinked && request()->routeIs($item['active_route'] ?? $item['route']);
                        foreach ($children as $child) {
                            if ($childIsActive($child)) {
                                $isActive = true;
                            }
                        }
                        $permissions = $item['permission'] ?? null;
                        $hasPermission = empty($permissions)
                            || (is_array($permissions)
                                ? auth()->user()->hasAnyPermission($permissions)
                                : auth()->user()->hasPermission($permissions))
                            || (! empty($item['gate']) && \Illuminate\Support\Facades\Gate::allows($item['gate']));
                    @endphp
                    @if($hasPermission)
                    <div @if($children) x-data="{ openSub: {{ $isActive ? 'true' : 'false' }} }" @endif>
                        <a href="{{ $isLinked ? route($item['route']) : '#' }}"
                            class="nav-link {{ $isActive ? 'active' : '' }}"
                            @click="{{ $children && ! $isLinked ? '$event.preventDefault(); openSub = !openSub' : 'if(window.innerWidth < 1024) sidebarOpen = false' }}"
                            style="position:relative">
                            <i data-lucide="{{ $item['icon'] }}"></i>
                            <span class="nav-label">{{ $item['name'] }}</span>
                            @if($children)
                                <span class="nav-label nav-sub-toggle" @click.prevent.stop="openSub = !openSub" :class="openSub ? 'is-open' : ''">
                                    <i data-lucide="chevron-down"></i>
                                </span>
                            @endif
                            <span class="nav-tooltip" x-show="collapsed && window.innerWidth >= 1024" x-cloak>{{ $item['name'] }}</span>
                        </a>
                        @if($children)
                            <div class="nav-sub" x-show="openSub && !collapsed" x-transition x-cloak>
                                @foreach($children as $child)
                                    @php
                                        $childLinked = filled($child['route'] ?? null);
                                        $childParams = $child['params'] ?? [];
                                        $childPermissions = $child['permission'] ?? null;
                                        $childHasPermission = empty($childPermissions)
                                            || (is_array($childPermissions)
                                                ? auth()->user()->hasAnyPermission($childPermissions)
                                                : auth()->user()->hasPermission($childPermissions))
                                            || (! empty($child['gate']) && \Illuminate\Support\Facades\Gate::allows($child['gate']));
                                        $childActive = $childIsActive($child);
                                    @endphp
                                    @if($childHasPermission)
                                    <a href="{{ $childLinked ? route($child['route'], $childParams) : '#' }}"
                                        class="nav-sub-link {{ $childActive ? 'active' : '' }}"
                                        @if($childActive) aria-current="page" @endif
                                        @click="if(window.innerWidth < 1024) sidebarOpen = false"
                                        @if(!$childLinked) @click.prevent @endif>
                                        {{ $child['name'] }}
                                    </a>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                    </div>
                    @endif
                @endforeach
            </nav>
            <div class="sidebar-footer">
                <div class="expand-icon" @click="toggleCollapse()">
                    <i data-lucide="chevrons-left" x-show="!collapsed" style="width:18px;height:18px;transition:transform 0.3s ease"></i>
                    <i data-lucide="chevrons-right" x-show="collapsed" x-cloak style="width:18px;height:18px;transition:transform 0.3s ease"></i>
                </div>
            </div>
        </aside>

        <!-- Main -->
        <div class="main-area" :class="collapsed ? 'sidebar-collapsed' : ''">
            <header class="header">
                <button class="hamburger" @click="if(window.innerWidth < 1024) { sidebarOpen = !sidebarOpen } else { toggleCollapse() }">
                    <i data-lucide="menu" style="width:22px;height:22px"></i>
                </button>
                <div class="header-title">
                    <h1>{{ $heading ?? 'Dashboard' }}</h1>
                    @if (!empty($subheading))
                        <p>{{ $subheading }}</p>
                    @endif
                </div>
                @auth
                    @php
                        $bellNotifications = auth()->user()->notifications()->latest()->take(10)->get()->map(fn ($notification) => [
                            'id' => $notification->id,
                            'title' => $notification->data['title'] ?? 'Notificacion',
                            'body' => $notification->data['body'] ?? '',
                            'extra' => $notification->data['extra'] ?? null,
                            'url' => $notification->data['url'] ?? '#',
                            'read' => $notification->read_at !== null,
                            'created_at' => $notification->created_at?->diffForHumans(),
                        ])->values();
                    @endphp

                    <div class="header-actions">
                    <a href="{{ \App\Http\Controllers\ManualController::publicUrl() }}" target="_blank" rel="noopener noreferrer" title="Manual de usuario" class="header-manual" style="width:36px;height:36px;border-radius:10px;border:1px solid rgba(18,63,110,0.08);background:white;display:grid;place-items:center;cursor:pointer;transition:all 0.2s;text-decoration:none;flex-shrink:0" onmouseover="this.style.background='rgba(18,63,110,0.04)'" onmouseout="this.style.background='white'">
                        <i data-lucide="circle-help" style="width:18px;height:18px;color:#64748b"></i>
                    </a>

                    <div style="position:relative" x-data="notificationBell({ userId: @js(auth()->id()), unreadCount: @js(auth()->user()->unreadNotifications()->count()), notifications: @js($bellNotifications) })" x-init="init()" @click.outside="open = false">
                        <button @click="open = !open" style="position:relative;width:36px;height:36px;border-radius:10px;border:1px solid rgba(18,63,110,0.08);background:white;display:grid;place-items:center;cursor:pointer;transition:all 0.2s" onmouseover="this.style.background='rgba(18,63,110,0.04)'" onmouseout="this.style.background='white'">
                            <i data-lucide="bell" style="width:18px;height:18px;color:#64748b"></i>
                            <span x-cloak x-show="unreadCount > 0" x-text="unreadCount > 9 ? '9+' : unreadCount" style="position:absolute;top:-6px;right:-6px;min-width:18px;height:18px;padding:0 5px;border-radius:999px;background:#ef4444;border:2px solid white;color:white;font-size:10px;font-weight:700;line-height:14px;text-align:center"></span>
                        </button>
                        <div x-cloak x-show="open" x-transition style="position:absolute;right:0;top:calc(100% + 8px);width:min(360px,calc(100vw - 32px));background:white;border-radius:14px;box-shadow:0 10px 40px rgba(18,63,110,0.12),0 0 0 1px rgba(18,63,110,0.06);z-index:50;overflow:hidden">
                            <div style="padding:14px 16px;border-bottom:1px solid rgba(18,63,110,0.06);display:flex;align-items:center;justify-content:space-between">
                                <h4 style="font-size:14px;font-weight:600;color:#1e293b;margin:0">Notificaciones</h4>
                                <button x-show="unreadCount > 0" @click="markAllRead()" type="button" style="font-size:11px;color:#123f6e;background:none;border:none;cursor:pointer;font-weight:600">Marcar leidas</button>
                                <span x-show="unreadCount === 0" style="font-size:11px;color:#94a3b8">0 sin leer</span>
                            </div>
                            <div x-show="notifications.length === 0" style="padding:40px 16px;text-align:center">
                                <div style="width:48px;height:48px;border-radius:50%;display:grid;place-items:center;background:rgba(18,63,110,0.04);margin:0 auto 12px">
                                    <i data-lucide="bell-off" style="width:22px;height:22px;color:#94a3b8"></i>
                                </div>
                                <p style="font-size:13px;color:#94a3b8;margin:0">No hay notificaciones nuevas</p>
                                <p style="font-size:11px;color:#cbd5e1;margin:4px 0 0">Las apareceran aqui cuando las tengas</p>
                            </div>
                            <div x-show="notifications.length > 0" style="max-height:360px;overflow-y:auto">
                                <template x-for="notification in notifications" :key="notification.id">
                                    <button type="button" @click="openNotification(notification)" style="width:100%;display:flex;gap:10px;padding:12px 16px;border:0;border-bottom:1px solid rgba(18,63,110,0.05);background:white;text-align:left;cursor:pointer">
                                        <span style="width:34px;height:34px;border-radius:10px;display:grid;place-items:center;flex-shrink:0;background:rgba(18,63,110,0.06)">
                                            <i data-lucide="clipboard-check" style="width:17px;height:17px;color:#123f6e"></i>
                                        </span>
                                        <span style="min-width:0;flex:1">
                                            <span style="display:flex;align-items:center;gap:6px;margin-bottom:3px">
                                                <span x-text="notification.title" style="font-size:12px;font-weight:700;color:#1e293b;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
                                                <span x-show="!notification.read" style="width:7px;height:7px;border-radius:50%;background:#ef4444;flex-shrink:0"></span>
                                            </span>
                                            <span x-text="notification.body" style="display:block;font-size:12px;color:#475569;line-height:1.4"></span>
                                            <span x-show="notification.extra" x-text="notification.extra" style="display:block;margin-top:4px;font-size:11px;color:#64748b;line-height:1.35;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"></span>
                                            <span x-text="notification.created_at" style="display:block;margin-top:6px;font-size:11px;color:#94a3b8"></span>
                                        </span>
                                    </button>
                                </template>
                            </div>
                            <div style="padding:10px 16px;border-top:1px solid rgba(18,63,110,0.06);text-align:center">
                                <span x-text="unreadCount + ' sin leer'" style="font-size:12px;color:#94a3b8"></span>
                            </div>
                        </div>
                    </div>

                    <div style="position:relative" x-data="{ userMenu: false }" @click.outside="userMenu = false">
                        <button class="user-menu-trigger" @click="userMenu = !userMenu">
                            <div class="avatar" style="width:36px;height:36px">{{ auth()->user()->initials }}</div>
                            <i data-lucide="chevron-down" class="user-menu-chevron" style="width:16px;height:16px;color:#94a3b8"></i>
                        </button>
                        <div x-cloak x-show="userMenu" x-transition class="user-menu">
                            <div style="padding:12px 14px;border-bottom:1px solid rgba(18,63,110,0.06)">
                                <p style="font-size:13px;font-weight:600;color:#1e293b">{{ auth()->user()->name }} {{ auth()->user()->last_name }}</p>
                                <p style="font-size:11px;color:#94a3b8;margin-top:2px">{{ auth()->user()->email }}</p>
                                <span style="display:inline-block;margin-top:6px;padding:2px 8px;border-radius:20px;font-size:10px;font-weight:600;color:white;background:linear-gradient(135deg,#123f6e,#1d5f99)">{{ auth()->user()->role_label }}</span>
                            </div>
                            <div style="padding:4px">
                                <a href="{{ route('profile.edit') }}" class="user-menu-item">
                                    <i data-lucide="user"></i> Mi perfil
                                </a>
                                <a href="{{ route('password.profile.edit') }}" class="user-menu-item">
                                    <i data-lucide="key-round"></i> Cambiar contrasena
                                </a>
                            </div>
                            <div style="border-top:1px solid rgba(18,63,110,0.06);padding:4px">
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="user-menu-item" style="width:100%;border:none;background:none;cursor:pointer;color:#dc2626">
                                        <i data-lucide="log-out"></i> Cerrar sesion
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    </div>
                @endauth
            </header>
            <main class="content">
                {{ $slot }}
            </main>
        </div>
    </div>

    @auth
        @if(auth()->user()->hasPermission('ai_chat.view'))
            @include('ai-chat.widget')
        @endif
    @endauth

    <div class="a11y-launcher" x-data="accessibilityTools()" @click.outside="open = false">
        <button type="button" @click="open = !open" :aria-expanded="open.toString()" aria-controls="accessibility-panel" aria-label="Abrir opciones de accesibilidad" title="Opciones de accesibilidad">
            <i data-lucide="accessibility" style="width:22px;height:22px"></i>
        </button>
        <div id="accessibility-panel" class="a11y-panel" x-show="open" x-transition x-cloak role="dialog" aria-labelledby="accessibility-title">
            <h2 id="accessibility-title">Accesibilidad</h2>
            <button type="button" @click="speakPage()"><span aria-hidden="true">🔊</span> Leer esta pantalla</button>
            <button type="button" @click="stopSpeaking()"><span aria-hidden="true">⏹</span> Detener lectura</button>
            <button type="button" @click="largeText = !largeText; save()" :aria-pressed="largeText.toString()"><span aria-hidden="true">A</span> Texto grande: <strong x-text="largeText ? 'Activado' : 'Desactivado'"></strong></button>
            <button type="button" @click="highContrast = !highContrast; save()" :aria-pressed="highContrast.toString()"><span aria-hidden="true">◐</span> Alto contraste: <strong x-text="highContrast ? 'Activado' : 'Desactivado'"></strong></button>
            <button type="button" @click="reducedMotion = !reducedMotion; save()" :aria-pressed="reducedMotion.toString()"><span aria-hidden="true">◌</span> Reducir movimiento: <strong x-text="reducedMotion ? 'Activado' : 'Desactivado'"></strong></button>
            <p class="a11y-status" role="status">Las preferencias se guardan en este navegador.</p>
        </div>
    </div>



    <script>
        window.accessibilityTools = function () {
            const saved = JSON.parse(localStorage.getItem('colvaoneAccessibility') || '{}');

            return {
                open: false,
                largeText: Boolean(saved.largeText),
                highContrast: Boolean(saved.highContrast),
                reducedMotion: Boolean(saved.reducedMotion),
                init() { this.apply(); },
                save() {
                    localStorage.setItem('colvaoneAccessibility', JSON.stringify({
                        largeText: this.largeText,
                        highContrast: this.highContrast,
                        reducedMotion: this.reducedMotion,
                    }));
                    this.apply();
                },
                apply() {
                    document.documentElement.classList.toggle('a11y-large-text', this.largeText);
                    document.documentElement.classList.toggle('a11y-high-contrast', this.highContrast);
                    document.documentElement.classList.toggle('a11y-reduced-motion', this.reducedMotion);
                },
                speakPage() {
                    if (!('speechSynthesis' in window)) {
                        window.alert('Este navegador no admite lectura en voz alta.');
                        return;
                    }
                    window.speechSynthesis.cancel();
                    const main = document.querySelector('main');
                    const text = (main?.innerText || document.body.innerText || '').replace(/\s+/g, ' ').trim();
                    if (text) window.speechSynthesis.speak(new SpeechSynthesisUtterance(text.slice(0, 12000)));
                },
                stopSpeaking() {
                    if ('speechSynthesis' in window) window.speechSynthesis.cancel();
                },
            };
        };

        window.notificationBell = function ({ userId, unreadCount, notifications }) {
            return {
                open: false,
                unreadCount,
                notifications,
                init() {
                    this.listen();
                },
                listen() {
                    if (!userId || !window.Echo) return;
                    window.ColvaOneNotificationListeners ??= {};
                    const channelName = `App.Models.User.${userId}`;

                    if (window.ColvaOneNotificationListeners[channelName]) return;
                    window.ColvaOneNotificationListeners[channelName] = true;

                    window.Echo.private(channelName)
                        .notification((notification) => {
                            window.dispatchEvent(new CustomEvent('colvaone-notification', { detail: notification }));
                        });

                    window.addEventListener('colvaone-notification', (event) => {
                        this.addNotification(event.detail);
                    });
                },
                addNotification(notification) {
                    if (this.notifications.some((current) => current.id === notification.id)) return;

                    const item = {
                        id: notification.id,
                        title: notification.title ?? 'Notificacion',
                        body: notification.body ?? '',
                        extra: notification.extra ?? null,
                        url: notification.url ?? '#',
                        read: false,
                        created_at: 'Ahora',
                    };

                    this.notifications = [
                        item,
                        ...this.notifications.filter((current) => current.id !== item.id),
                    ].slice(0, 10);
                    this.unreadCount += 1;
                    this.$nextTick(() => lucide.createIcons());
                },
                async markRead(notification) {
                    if (notification.read) return;

                    try {
                        const response = await window.axios.patch(`/notifications/${notification.id}/read`);
                        notification.read = true;
                        this.unreadCount = response.data.unread_count ?? Math.max(this.unreadCount - 1, 0);
                    } catch (error) {
                        console.error('No se pudo marcar la notificacion como leida.', error);
                    }
                },
                async markAllRead() {
                    if (this.unreadCount === 0) return;

                    try {
                        await window.axios.patch('/notifications/read-all');
                        this.unreadCount = 0;
                        this.notifications = this.notifications.map((notification) => ({ ...notification, read: true }));
                    } catch (error) {
                        console.error('No se pudieron marcar las notificaciones como leidas.', error);
                    }
                },
                async openNotification(notification) {
                    await this.markRead(notification);
                    this.open = false;

                    if (notification.url && notification.url !== '#') {
                        showSpinner(() => { window.location.href = notification.url; });
                    }
                },
            };
        };

        if (localStorage.getItem('sidebarCollapsed') === 'true' && window.innerWidth >= 1024) {
            document.getElementById('sidebar').classList.add('collapsed');
            document.querySelector('.main-area').classList.add('sidebar-collapsed');
        }

        // Hide spinner on page load
        window.addEventListener('load', () => {
            const spinner = document.getElementById('app-spinner');
            if (spinner) { spinner.classList.add('hidden'); setTimeout(() => spinner.remove(), 300); }
            lucide.createIcons();
        });

        // Show spinner on navigation (clicks only)
        document.addEventListener('DOMContentLoaded', () => {
            lucide.createIcons();

            // Muestra el progreso de subida y el spinner solo cuando hay archivos.
            document.addEventListener('submit', (event) => {
                const form = event.target.closest('form[data-upload-form]');
                if (!form) return;

                const fileCount = [...form.querySelectorAll('input[type="file"]')]
                    .reduce((count, input) => count + input.files.length, 0);
                if (fileCount === 0) return;

                const submit = form.querySelector('button[type="submit"]');
                if (submit) {
                    submit.disabled = true;
                    submit.innerHTML = '<span style="display:inline-flex;align-items:center;gap:8px"><span class="upload-spinner" aria-hidden="true"></span> Subiendo archivos...</span>';
                }
                showSpinner();
            });

            // Intercept all link clicks
            document.addEventListener('click', (e) => {
                const link = e.target.closest('a[href]');
                if (!link) return;
                const href = link.getAttribute('href');
                if (!href || href.startsWith('#') || href.startsWith('javascript:') || link.target === '_blank') return;
                if (link.hasAttribute('data-no-spinner')) return;
                // Una descarga no cambia de pagina, asi que el spinner se quedaria girando.
                if (link.hasAttribute('download')) return;
                if (link.closest('form')) return;
                e.preventDefault();
                showSpinner(() => { window.location.href = href; });
            });

            // Ensure spinner is hidden on bfcache restore (back/forward)
            window.addEventListener('pageshow', () => {
                const spinner = document.getElementById('app-spinner');
                if (spinner) { spinner.classList.add('hidden'); setTimeout(() => spinner.remove(), 300); }
            });
        });

        function showSpinner(callback) {
            let spinner = document.getElementById('app-spinner');
            if (!spinner) {
                spinner = document.createElement('div');
                spinner.id = 'app-spinner';
                spinner.innerHTML = '<div class="spinner-logo-wrap"><div class="spinner-ring"></div><img src="{{ asset("images/logo_icono.png") }}" alt="ColvaOne"></div>';
                document.body.appendChild(spinner);
            }
            spinner.classList.remove('hidden');
            setTimeout(() => { if (callback) callback(); }, 100);
        }

        window.filterMemberList = function(input) {
            const target = document.querySelector(input.dataset.memberSearch);
            if (!target) return;

            const term = input.value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim();

            target.querySelectorAll('[data-member-item]').forEach(item => {
                const text = (item.dataset.search || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
                item.style.display = text.includes(term) ? 'flex' : 'none';
            });
        };

        document.addEventListener('input', (event) => {
            if (event.target.matches('[data-member-search]')) {
                window.filterMemberList(event.target);
            }
        });
    </script>
    @livewireScripts
</body>
</html>
