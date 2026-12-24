<x-layouts.app title="Tareas | {{ config('app.name') }}" heading="Tareas" subheading="Gestion y asignacion de tareas por grupo de trabajo">
    @include('tasks.partials.navigation')
    <style>
        .content { max-width: none; }
        .tasks-toolbar { width: 100%; display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 12px; align-items: center; }
        .tasks-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap: 8px; align-items: center; min-width: 0; }
        .tasks-filter-field { width: 100% !important; min-width: 0; }
        .tasks-filters .btn-secondary { width: 100%; justify-content: center; }
        .tasks-new-button { justify-self: end; }
        .tasks-table-wrap { width: 100%; overflow-x: auto; }
        .tasks-table { width: 100%; min-width: 1180px; table-layout: auto; }
        .tasks-table th, .tasks-table td { padding-left: 14px !important; padding-right: 14px !important; vertical-align: middle; }
        .task-title-cell { min-width: 260px; }
        .task-title-link { display: block; line-height: 1.35; }
        .group-cell { min-width: 104px; }
        .assignees-cell { min-width: 128px; }
        .date-cell { min-width: 112px; white-space: nowrap; }
        .delay-cell { min-width: 94px; }
        .progress-cell { min-width: 110px; }
        .status-cell { min-width: 116px; }
        .actions-cell { min-width: 156px; }
        .assignee-search-wrap { position:relative;min-width:0; }
        .assignee-suggestions { position:absolute;z-index:20;top:calc(100% + 4px);left:0;right:0;max-height:220px;overflow-y:auto;background:white;border:1px solid rgba(18,63,110,.12);border-radius:10px;box-shadow:0 10px 24px rgba(18,63,110,.12); }
        .assignee-suggestion { display:block;width:100%;padding:9px 12px;border:0;background:white;text-align:left;color:#475569;font-size:12px;cursor:pointer; }
        .assignee-suggestion:hover { background:rgba(18,63,110,.06);color:#123f6e; }
        @media (max-width: 640px) {
            .tasks-toolbar { grid-template-columns: 1fr; align-items: stretch; }
            .tasks-new-button { justify-self: stretch; justify-content: center; }
        }
    </style>

    <div class="tasks-toolbar" style="margin-bottom:20px">
        <form method="GET" class="tasks-filters">
            @if(request()->boolean('include_archived'))<input type="hidden" name="include_archived" value="1">@endif
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="input-field tasks-filter-field" aria-label="Desde">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="input-field tasks-filter-field" aria-label="Hasta">
            @if(request()->filled('project_status'))<input type="hidden" name="project_status" value="{{ request('project_status') }}">@endif
            <select name="activity_scope" aria-label="Tipo de actividades" class="input-field tasks-filter-field"><option value="">Todas las actividades</option>@foreach(\App\Services\TaskDashboardService::ACTIVITY_SCOPES as $value => $label)<option value="{{ $value }}" @selected(request('activity_scope') === $value)>{{ $label }}</option>@endforeach</select>
            <select name="project_id" aria-label="Proyecto" class="input-field tasks-filter-field"><option value="">Todos los proyectos</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected(request('project_id') == $project->id)>{{ $project->name }}</option>@endforeach</select>
            <input class="tasks-filter-field" type="text" name="search" value="{{ request('search') }}" placeholder="Buscar tarea..." style="padding:9px 14px;border-radius:10px;border:1px solid rgba(18,63,110,0.12);background:white;font-size:13px;outline:none">
            <select class="tasks-filter-field" name="group_id" style="padding:9px 14px;border-radius:10px;border:1px solid rgba(18,63,110,0.12);background:white;font-size:13px;color:#475569;outline:none;cursor:pointer">
                <option value="">Todos los grupos</option>
                @foreach($groups as $g)
                    <option value="{{ $g->id }}" {{ request('group_id')==$g->id?'selected':'' }}>{{ $g->name }}</option>
                @endforeach
            </select>
            <select class="tasks-filter-field" name="status" aria-label="Estado de actividad" style="padding:9px 14px;border-radius:10px;border:1px solid rgba(18,63,110,0.12);background:white;font-size:13px;color:#475569;outline:none;cursor:pointer">
                <option value="">Todos los estados</option>
                @foreach(\App\Models\Task::STATUSES as $value => $state)<option value="{{ $value }}" @selected(request('status', request('activity_status')) === $value)>{{ $state['label'] }}</option>@endforeach
                <option value="retrasada" {{ request('status')=='retrasada'?'selected':'' }}>Retrasadas</option>
            </select>
            <select class="tasks-filter-field" name="priority" style="padding:9px 14px;border-radius:10px;border:1px solid rgba(18,63,110,0.12);background:white;font-size:13px;color:#475569;outline:none;cursor:pointer">
                <option value="">Todas las prioridades</option>
                <option value="baja" {{ request('priority')=='baja'?'selected':'' }}>Baja</option>
                <option value="media" {{ request('priority')=='media'?'selected':'' }}>Media</option>
                <option value="alta" {{ request('priority')=='alta'?'selected':'' }}>Alta</option>
                <option value="urgente" {{ request('priority')=='urgente'?'selected':'' }}>Urgente</option>
            </select>
            <div class="assignee-search-wrap" data-assignee-search>
                <input class="tasks-filter-field" type="text" name="assignee" value="{{ request('assignee') }}" placeholder="Buscar usuario asignado..." autocomplete="off" style="padding:9px 14px;border-radius:10px;border:1px solid rgba(18,63,110,0.12);background:white;font-size:13px;outline:none">
                <div class="assignee-suggestions" data-assignee-suggestions hidden></div>
            </div>
            @if(request()->hasAny(['search','status','priority','group_id','assignee','project_id','date_from','date_to','project_status','include_archived','activity_scope']))
                <a href="{{ route('tasks.list') }}" class="btn-secondary" style="padding:9px 16px;font-size:13px;color:#dc2626">
                    <i data-lucide="x" style="width:14px;height:14px"></i> Limpiar
                </a>
            @endif
        </form>
        @if(auth()->user()->hasPermission('group_tasks.create'))
        <a href="{{ route('tasks.create') }}" class="btn-primary tasks-new-button">
            <i data-lucide="plus" style="width:16px;height:16px"></i> Nueva tarea
        </a>
        @endif
    </div>

    <script>
        (() => {
            const form = document.querySelector('.tasks-filters');
            if (!form) return;
            let timer;
            form.querySelectorAll('select, input[type="date"]').forEach(field => field.addEventListener('change', () => form.requestSubmit()));
            form.querySelectorAll('input[type="text"]').forEach(field => field.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(() => form.requestSubmit(), 450);
            }));
            form.addEventListener('submit', () => {
                if (!form.querySelector('[name="status"]')?.value) form.querySelector('[name="status"]')?.removeAttribute('name');
            }, { once: true });
        })();
    </script>

    @if(session('success'))
        <div style="margin-bottom:16px;padding:12px 16px;border-radius:10px;font-size:13px;color:#065f46;background:rgba(5,150,105,0.08);border:1px solid rgba(5,150,105,0.15)">{{ session('success') }}</div>
    @endif

    @if($filterLabels)<div aria-label="Filtros activos" style="display:flex;flex-wrap:wrap;gap:6px 14px;margin:0 0 16px;font-size:12px;color:#475569">@foreach($filterLabels as $label)<span>{{ $label }}</span>@endforeach</div>@endif

    <div class="tasks-table-wrap" style="overflow-x:auto">
        <table class="tasks-table" style="width:100%;border-collapse:separate;border-spacing:0;font-size:13px">
            <thead>
                <tr>
                    <th style="text-align:left;padding:12px 16px;font-weight:600;color:#475569;border-bottom:2px solid rgba(18,63,110,0.06)">Tarea</th>
                    <th style="text-align:left;padding:12px 16px;font-weight:600;color:#475569;border-bottom:2px solid rgba(18,63,110,0.06)">Grupo</th>
                    <th style="text-align:left;padding:12px 16px;font-weight:600;color:#475569;border-bottom:2px solid rgba(18,63,110,0.06)">Asignados</th>
                    <th style="text-align:left;padding:12px 16px;font-weight:600;color:#475569;border-bottom:2px solid rgba(18,63,110,0.06)">Fecha inicio</th>
                    <th style="text-align:left;padding:12px 16px;font-weight:600;color:#475569;border-bottom:2px solid rgba(18,63,110,0.06)">Fecha fin</th>
                    <th style="text-align:left;padding:12px 16px;font-weight:600;color:#475569;border-bottom:2px solid rgba(18,63,110,0.06)">Retraso</th>
                    <th style="text-align:left;padding:12px 16px;font-weight:600;color:#475569;border-bottom:2px solid rgba(18,63,110,0.06)">Progreso</th>
                    <th style="text-align:left;padding:12px 16px;font-weight:600;color:#475569;border-bottom:2px solid rgba(18,63,110,0.06)">Estado</th>
                    <th style="text-align:left;padding:12px 16px;font-weight:600;color:#475569;border-bottom:2px solid rgba(18,63,110,0.06)">Acciones</th>
                </tr>
            </thead>
            <tbody>
                @forelse($tasks as $task)
                    <tr style="transition:background 0.15s" onmouseover="this.style.background='rgba(18,63,110,0.02)'" onmouseout="this.style.background='transparent'">
                        <td class="task-title-cell" style="padding:14px 16px;border-bottom:1px solid rgba(18,63,110,0.04)">
                            <div style="display:flex;align-items:center;gap:10px">
                                <span style="width:8px;height:8px;border-radius:50%;background:{{ $task->priority_color }};flex-shrink:0" title="{{ ucfirst($task->priority) }}"></span>
                                <a href="{{ route('tasks.show', $task) }}" class="task-title-link" style="font-weight:600;color:#1e293b;text-decoration:none">{{ $task->title }}</a>
                            </div>
                            <small style="display:block;color:#64748b;margin:5px 0 0 18px">{{ $task->project?->name ?? 'Sin proyecto' }}</small>
                        </td>
                        <td class="group-cell" style="padding:14px 16px;border-bottom:1px solid rgba(18,63,110,0.04)">
                            <span style="display:inline-flex;padding:3px 8px;border-radius:6px;font-size:11px;font-weight:500;color:#123f6e;background:rgba(18,63,110,0.06)">{{ $task->group->name ?? '—' }}</span>
                        </td>
                        <td class="assignees-cell" style="padding:14px 16px;border-bottom:1px solid rgba(18,63,110,0.04)">
                            <div style="display:flex;flex-wrap:wrap;gap:4px">
                                @foreach($task->assignees->take(3) as $a)
                                    <span style="display:inline-flex;align-items:center;gap:4px;padding:2px 8px;border-radius:20px;font-size:11px;font-weight:500;color:#475569;background:rgba(18,63,110,0.04)">{{ $a->name }}</span>
                                @endforeach
                                @if($task->assignees->count() > 3)
                                    <span style="padding:2px 8px;border-radius:20px;font-size:11px;color:#94a3b8;background:rgba(18,63,110,0.04)">+{{ $task->assignees->count() - 3 }}</span>
                                @endif
                            </div>
                        </td>
                        <td class="date-cell" style="padding:14px 16px;border-bottom:1px solid rgba(18,63,110,0.04);color:#64748b;font-weight:500">{{ $task->start_date->format('d/m/Y') }}</td>
                        <td class="date-cell" style="padding:14px 16px;border-bottom:1px solid rgba(18,63,110,0.04);color:{{ $task->isDelayed() ? '#ef4444' : '#64748b' }};font-weight:{{ $task->isDelayed() ? '600' : '400' }}">{{ $task->end_date->format('d/m/Y') }}</td>
                        <td class="delay-cell" style="padding:14px 16px;border-bottom:1px solid rgba(18,63,110,0.04)">
                            @if($task->isDelayed() || $task->days_delayed > 0)
                                <span style="display:inline-flex;align-items:center;gap:4px;padding:3px 8px;border-radius:6px;font-size:11px;font-weight:600;color:#ef4444;background:rgba(239,68,68,0.08)">
                                    <i data-lucide="alert-triangle" style="width:11px;height:11px"></i> {{ $task->days_delayed }}{{ $task->days_delayed === 1 ? ' dia' : ' dias' }}
                                </span>
                            @else
                                <span style="font-size:12px;color:#94a3b8">—</span>
                            @endif
                        </td>
                        <td class="progress-cell" style="padding:14px 16px;border-bottom:1px solid rgba(18,63,110,0.04)">
                            <div style="display:flex;align-items:center;gap:8px">
                                <div style="flex:1;max-width:80px;height:6px;border-radius:3px;background:rgba(18,63,110,0.06);overflow:hidden">
                                    <div style="height:100%;width:{{ $task->progress }}%;border-radius:3px;background:{{ $task->progress >= 100 ? '#059669' : ($task->progress >= 50 ? '#6366f1' : '#f59e0b') }};transition:width 0.3s"></div>
                                </div>
                                <span style="font-size:12px;font-weight:600;color:#475569;min-width:32px">{{ $task->progress }}%</span>
                            </div>
                        </td>
                        <td class="status-cell" style="padding:14px 16px;border-bottom:1px solid rgba(18,63,110,0.04)">
                            <span style="display:inline-flex;padding:4px 10px;border-radius:6px;font-size:11px;font-weight:600;color:white;background:{{ $task->status_color }}">{{ $task->status_label }}</span>
                        </td>
                        <td class="actions-cell" style="padding:14px 16px;border-bottom:1px solid rgba(18,63,110,0.04)">
                            <div style="display:flex;gap:6px">
                                <a href="{{ route('tasks.show', $task) }}" style="width:32px;height:32px;border-radius:8px;display:grid;place-items:center;background:rgba(18,63,110,0.04);color:#123f6e;text-decoration:none;transition:background 0.15s" onmouseover="this.style.background='rgba(18,63,110,0.1)'" onmouseout="this.style.background='rgba(18,63,110,0.04)'" title="Ver">
                                    <i data-lucide="eye" style="width:15px;height:15px"></i>
                                </a>
                                @if(auth()->user()->hasPermission('group_tasks.update') && !$task->isLocked())
                                <a href="{{ route('tasks.edit', $task) }}" style="width:32px;height:32px;border-radius:8px;display:grid;place-items:center;background:rgba(18,63,110,0.04);color:#6366f1;text-decoration:none;transition:background 0.15s" onmouseover="this.style.background='rgba(18,63,110,0.1)'" onmouseout="this.style.background='rgba(18,63,110,0.04)'" title="Editar">
                                    <i data-lucide="pencil" style="width:15px;height:15px"></i>
                                </a>
                                @endif
                                @php
                                    $canCancel = !$task->isLocked() && (Auth::id() === $task->created_by || Auth::user()->role === 'superadmin');
                                @endphp
                                @if($canCancel && auth()->user()->hasPermission('group_tasks.cancel'))
                                <form method="POST" action="{{ route('tasks.status.update', $task) }}" onsubmit="return confirm('Cancelar esta tarea?')">
                                    @csrf
                                    <input type="hidden" name="status" value="cancelada">
                                    <button type="submit" style="width:32px;height:32px;border-radius:8px;display:grid;place-items:center;background:rgba(239,68,68,0.04);color:#ef4444;border:none;cursor:pointer;transition:background 0.15s" onmouseover="this.style.background='rgba(239,68,68,0.1)'" onmouseout="this.style.background='rgba(239,68,68,0.04)'" title="Cancelar">
                                        <i data-lucide="x-circle" style="width:15px;height:15px"></i>
                                    </button>
                                </form>
                                @endif
                                @if(auth()->user()->hasPermission('group_tasks.archive') && in_array($task->status, ['finalizada', 'completada', 'cancelada'], true))
                                <form method="POST" action="{{ route('tasks.archive', $task) }}" onsubmit="return confirm('Archivar esta tarea?')">
                                    @csrf
                                    <button type="submit" style="width:32px;height:32px;border-radius:8px;display:grid;place-items:center;background:rgba(100,116,139,0.06);color:#64748b;border:none;cursor:pointer;transition:background 0.15s" onmouseover="this.style.background='rgba(100,116,139,0.14)'" onmouseout="this.style.background='rgba(100,116,139,0.06)'" title="Archivar">
                                        <i data-lucide="archive" style="width:15px;height:15px"></i>
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" style="padding:40px 16px;text-align:center;color:#94a3b8">
                            <div style="display:flex;flex-direction:column;align-items:center;gap:8px">
                                <i data-lucide="list-checks" style="width:32px;height:32px;color:#cbd5e1"></i>
                                No hay tareas registradas
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top:16px">{{ $tasks->links() }}</div>

    <script>
        setTimeout(() => lucide.createIcons(), 300);
        document.addEventListener('DOMContentLoaded', () => {
            const wrap = document.querySelector('[data-assignee-search]');
            const input = wrap?.querySelector('input[name="assignee"]');
            const suggestions = wrap?.querySelector('[data-assignee-suggestions]');
            const users = @json($assignees->map(fn ($user) => trim($user->name.' '.($user->last_name ?? '')))->values());
            if (!input || !suggestions) return;

            const normalize = value => value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            const render = () => {
                const term = normalize(input.value.trim());
                const matches = term.length < 2 ? [] : users.filter(user => normalize(user).includes(term)).slice(0, 8);
                suggestions.innerHTML = matches.map(user => `<button type="button" class="assignee-suggestion" data-assignee-value="${user.replace(/"/g, '&quot;')}">${user}</button>`).join('');
                suggestions.hidden = matches.length === 0;
                suggestions.querySelectorAll('[data-assignee-value]').forEach(button => button.addEventListener('click', () => {
                    input.value = button.dataset.assigneeValue;
                    suggestions.hidden = true;
                }));
            };
            input.addEventListener('input', render);
            input.addEventListener('focus', render);
            document.addEventListener('click', event => { if (!wrap.contains(event.target)) suggestions.hidden = true; });
        });
    </script>
</x-layouts.app>
