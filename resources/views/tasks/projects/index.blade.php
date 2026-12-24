<x-layouts.app title="Proyectos | {{ config('app.name') }}" heading="Proyectos" subheading="Gestiona los proyectos y su cronograma de actividades">
    @include('tasks.partials.navigation')
    @php
        $activityFilters = $filters;
        if (isset($activityFilters['activity_status'])) { $activityFilters['status'] = $activityFilters['activity_status']; unset($activityFilters['activity_status']); }
        $activityFilters['include_archived'] = 1;
    @endphp
    @if(session('success'))<p role="status" style="padding:12px;color:#047857">{{ session('success') }}</p>@endif
    <form style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:18px">
        @foreach($contextFilters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        <input class="input-field" style="max-width:300px" aria-label="Buscar proyecto" name="search" value="{{ request('search') }}" placeholder="Buscar proyecto...">
        <select name="status" class="input-field" style="max-width:200px" aria-label="Estado"><option value="">Todos los estados</option>@foreach(\App\Models\Project::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['project_status'] ?? '') === $value)>{{ $label }}</option>@endforeach</select>
        <a href="{{ route('tasks.projects.index') }}" class="btn-secondary" title="Limpiar filtros" aria-label="Limpiar filtros"><i data-lucide="x" style="width:16px;height:16px"></i></a>
    </form>
    @if($filterLabels)<div aria-label="Filtros activos" style="display:flex;flex-wrap:wrap;gap:6px 14px;margin:0 0 16px;font-size:12px;color:#475569">@foreach($filterLabels as $label)<span>{{ $label }}</span>@endforeach</div>@endif
    <div style="overflow:auto"><table class="project-table" style="width:100%;border-collapse:collapse;min-width:800px;font-size:13px"><thead><tr><th>Proyecto / area</th><th>Grupo</th><th>Fechas</th><th>Estado</th><th>Actividades</th><th>Acciones</th></tr></thead><tbody>
    @forelse($projects as $project)
        <tr><td><strong>{{ $project->name }}</strong><br><small>{{ $project->area ?: 'Sin area' }}</small></td><td>{{ $project->group->name }}</td><td>{{ $project->start_date->format('d/m/Y') }} - {{ $project->end_date->format('d/m/Y') }}</td><td>{{ $project->status_label }}</td><td>{{ $project->tasks_count }}</td>
        <td><div style="display:flex;gap:6px">
            <a class="btn-secondary" title="Ver actividades" aria-label="Ver actividades de {{ $project->name }}" href="{{ route('tasks.list', array_replace($activityFilters, ['project_id' => $project->id])) }}"><i data-lucide="list-checks" style="width:16px;height:16px"></i></a>
            <a class="btn-secondary" title="Ver calendario" aria-label="Ver calendario de {{ $project->name }}" href="{{ route('tasks.calendar', ['project_id' => $project->id]) }}"><i data-lucide="calendar-days" style="width:16px;height:16px"></i></a>
            @if(auth()->user()->hasPermission('group_tasks.create') && !in_array($project->status, ['archivado', 'inactivo']))<a class="btn-secondary" title="Nueva actividad" aria-label="Nueva actividad" href="{{ route('tasks.create', ['project_id' => $project->id]) }}"><i data-lucide="plus" style="width:16px;height:16px"></i></a>@endif
            @if(auth()->user()->hasPermission('group_tasks.projects.update') && !in_array($project->status, ['archivado', 'inactivo']))<a class="btn-secondary" title="Editar proyecto" aria-label="Editar proyecto" href="{{ route('tasks.projects.edit', $project) }}"><i data-lucide="pencil" style="width:16px;height:16px"></i></a>@endif
            @if(auth()->user()->hasPermission('group_tasks.projects.toggle') && $project->status !== 'archivado')
                <form method="POST" action="{{ route('tasks.projects.toggle', $project) }}" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ $project->status === 'inactivo' ? 'Se recuperaran los estados anteriores. Las fechas no cambiaran; revisalas antes de retomar.' : 'El proyecto y todas sus actividades quedaran inactivos, sin avisos. Se conservaran los avances y las fechas. Continuar?' }}">
                    @csrf<input type="hidden" name="active" value="{{ $project->status === 'inactivo' ? 1 : 0 }}">
                    <button class="btn-secondary" title="{{ $project->status === 'inactivo' ? 'Reactivar proyecto y actividades' : 'Inactivar proyecto y actividades' }}" aria-label="{{ $project->status === 'inactivo' ? 'Reactivar proyecto y actividades' : 'Inactivar proyecto y actividades' }}"><i data-lucide="{{ $project->status === 'inactivo' ? 'play' : 'pause' }}" style="width:16px;height:16px"></i></button>
                </form>
            @endif
            @if(auth()->user()->hasPermission('group_tasks.projects.archive') && $project->status !== 'inactivo')<form method="POST" action="{{ route('tasks.projects.archive', $project) }}">@csrf<button class="btn-secondary" title="{{ $project->status === 'archivado' ? 'Restaurar' : 'Archivar' }}" aria-label="{{ $project->status === 'archivado' ? 'Restaurar proyecto' : 'Archivar proyecto' }}"><i data-lucide="{{ $project->status === 'archivado' ? 'archive-restore' : 'archive' }}" style="width:16px;height:16px"></i></button></form>@endif
        </div></td></tr>
    @empty<tr><td colspan="6" style="text-align:center;padding:28px;color:#64748b">No hay proyectos registrados.</td></tr>@endforelse
    </tbody></table></div>
    <div style="margin-top:18px">{{ $projects->links() }}</div><script>
        setTimeout(() => lucide.createIcons(), 300);
        (() => {
            const form = document.querySelector('form[style*="margin-bottom:18px"]');
            if (!form) return;
            let timer;
            form.querySelector('select[name="status"]')?.addEventListener('change', () => form.requestSubmit());
            form.querySelector('input[name="search"]')?.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(() => form.requestSubmit(), 450);
            });
        })();
    </script>
    <style>.project-table th,.project-table td{padding:14px;text-align:left;border-bottom:1px solid #dbe4ed;vertical-align:middle}.project-table th{color:#475569}</style>
</x-layouts.app>
