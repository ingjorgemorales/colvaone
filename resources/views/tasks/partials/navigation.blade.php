<nav aria-label="Vistas de tareas" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:20px">
    <a class="{{ request()->routeIs('tasks.index') ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('tasks.index') }}"><i data-lucide="layout-dashboard" style="width:16px;height:16px"></i> Resumen</a>
    <a class="{{ request()->routeIs('tasks.list') ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('tasks.list') }}"><i data-lucide="list-checks" style="width:16px;height:16px"></i> Actividades</a>
    @if(auth()->user()->hasPermission('group_tasks.projects.view'))
        <a class="{{ request()->routeIs('tasks.calendar') ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('tasks.calendar') }}"><i data-lucide="calendar-days" style="width:16px;height:16px"></i> Calendario</a>
        <a class="{{ request()->routeIs('tasks.projects.*') ? 'btn-primary' : 'btn-secondary' }}" href="{{ route('tasks.projects.index') }}"><i data-lucide="folder-kanban" style="width:16px;height:16px"></i> Proyectos</a>
    @endif
    @if(auth()->user()->hasPermission('group_tasks.projects.create'))
        <a class="btn-secondary" href="{{ route('tasks.projects.create') }}"><i data-lucide="folder-plus" style="width:16px;height:16px"></i> Nuevo proyecto</a>
    @endif
</nav>
