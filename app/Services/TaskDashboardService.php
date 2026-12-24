<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaskDashboardService
{
    public const ACTIVITY_SCOPES = [
        'completed' => 'Finalizadas / completadas',
        'measurable' => 'Incluidas en el avance',
        'overdue' => 'Retrasadas',
    ];

    public function filters(Request $request): array
    {
        return array_filter($request->validate([
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('date_from') ? ['after_or_equal:date_from'] : [])],
            'project_id' => 'nullable|integer|min:1', 'group_id' => 'nullable|integer|min:1',
            'assignee' => 'nullable|string|max:150',
            'activity_status' => ['nullable', Rule::in([...array_keys(Task::STATUSES), 'retrasada'])],
            'activity_scope' => ['nullable', Rule::in(array_keys(self::ACTIVITY_SCOPES))],
            'project_status' => ['nullable', Rule::in(array_keys(Project::STATUSES))],
        ]), fn ($value) => $value !== null && $value !== '');
    }

    public function tasks(User $user, array $filters): Builder
    {
        $query = Task::visibleFor($user);
        foreach (['group_id', 'project_id'] as $key) {
            if (isset($filters[$key])) $query->where('tasks.'.$key, $filters[$key]);
        }
        if (isset($filters['date_from'])) $query->whereDate('tasks.end_date', '>=', $filters['date_from']);
        if (isset($filters['date_to'])) $query->whereDate('tasks.start_date', '<=', $filters['date_to']);
        if (isset($filters['project_status'])) {
            $query->whereHas('project', fn ($q) => $q->where('status', $filters['project_status']));
        }
        if (($filters['activity_status'] ?? '') === 'retrasada') {
            $this->overdue($query);
        } elseif (isset($filters['activity_status'])) {
            $query->where('tasks.status', $filters['activity_status']);
        }
        if (($filters['activity_scope'] ?? '') === 'completed') {
            $query->whereIn('tasks.status', ['finalizada', 'completada']);
        } elseif (($filters['activity_scope'] ?? '') === 'measurable') {
            $query->whereNotIn('tasks.status', ['cancelada', 'archivada', 'inactiva']);
        } elseif (($filters['activity_scope'] ?? '') === 'overdue') {
            $this->overdue($query);
        }
        if (!empty($filters['assignee'])) {
            $terms = preg_split('/\s+/u', trim($filters['assignee']), -1, PREG_SPLIT_NO_EMPTY);
            $query->whereHas('assignees', function ($members) use ($terms) {
                foreach ($terms as $term) {
                    $members->where(fn ($names) => $names->where('users.name', 'like', '%'.$term.'%')->orWhere('users.last_name', 'like', '%'.$term.'%'));
                }
            });
        }
        return $query;
    }

    public function projects(User $user, array $filters): Builder
    {
        $query = Project::visibleFor($user);
        if (!$user->hasPermission('group_tasks.projects.view')) return $query->whereRaw('1 = 0');
        if (isset($filters['project_id'])) $query->whereKey($filters['project_id']);
        if (isset($filters['group_id'])) $query->where('group_id', $filters['group_id']);
        if (isset($filters['project_status'])) $query->where('status', $filters['project_status']);
        $matchingTasks = $this->tasks($user, $filters)->select('tasks.project_id');
        if (!empty($filters['assignee']) || isset($filters['activity_status']) || isset($filters['activity_scope'])) {
            $query->whereIn('projects.id', $matchingTasks);
        } elseif (isset($filters['date_from']) || isset($filters['date_to'])) {
            $query->where(function ($range) use ($filters, $matchingTasks) {
                $range->where(function ($dates) use ($filters) {
                    if (isset($filters['date_from'])) $dates->whereDate('end_date', '>=', $filters['date_from']);
                    if (isset($filters['date_to'])) $dates->whereDate('start_date', '<=', $filters['date_to']);
                })->orWhereIn('projects.id', $matchingTasks);
            });
        }
        return $query;
    }

    public function projectProgress(User $user, array $filters): Builder
    {
        $visibleTaskIds = $this->tasks($user, $filters)->select('tasks.id');
        return $this->projects($user, $filters)->with('group')
            ->withCount(['tasks as activity_count' => fn ($q) => $q->whereIn('tasks.id', clone $visibleTaskIds)])
            ->withAvg(['tasks as average_progress' => fn ($q) => $q->whereIn('tasks.id', clone $visibleTaskIds)->whereNotIn('status', ['cancelada', 'archivada', 'inactiva'])], 'progress');
    }

    public function summary(User $user, array $filters): array
    {
        $tasks = $this->tasks($user, $filters);
        $projects = $this->projects($user, $filters);
        $activityCounts = (clone $tasks)->selectRaw('tasks.status, COUNT(*) as total')->groupBy('tasks.status')->pluck('total', 'status');
        $projectCounts = (clone $projects)->selectRaw('projects.status, COUNT(*) as total')->groupBy('projects.status')->pluck('total', 'status');
        $total = (int) $activityCounts->sum();
        $completed = (int) ($activityCounts->get('finalizada', 0) + $activityCounts->get('completada', 0));
        $average = (clone $tasks)->whereNotIn('tasks.status', ['cancelada', 'archivada', 'inactiva'])->avg('progress');
        return [
            'total_activities' => $total, 'total_projects' => (int) $projectCounts->sum(),
            'completed' => $completed, 'overdue' => $this->overdue(clone $tasks)->count(),
            'average_progress' => $average === null ? null : round((float) $average, 1),
            'completion_rate' => $total ? round($completed * 100 / $total, 1) : 0,
            'activity_states' => collect(Task::STATUSES)->map(fn ($state, $key) => $state + ['key' => $key, 'count' => (int) $activityCounts->get($key, 0)])->values()->all(),
            'project_states' => collect(Project::STATUSES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => (int) $projectCounts->get($key, 0)])->values()->all(),
        ];
    }

    public function overdue(Builder $query): Builder
    {
        return $query->whereDate('tasks.end_date', '<', today())->whereNotIn('tasks.status', Task::LOCKED_STATUSES);
    }

    public function report(User $user, array $filters): array
    {
        return [
            'summary' => $this->summary($user, $filters), 'filters' => $filters,
            'activities' => $this->tasks($user, $filters)->with('project', 'group', 'creator', 'assignees')->orderBy('end_date')->orderBy('id')->get(),
            'projects' => $this->projectProgress($user, $filters)->orderBy('name')->get(),
            'canViewProjects' => $user->hasPermission('group_tasks.projects.view'),
            'user' => $user, 'generatedAt' => now(),
        ];
    }

    public function filterLabels(User $user, array $filters): array
    {
        $labels = [];
        if (isset($filters['date_from'])) $labels[] = 'Desde: '.$filters['date_from'];
        if (isset($filters['date_to'])) $labels[] = 'Hasta: '.$filters['date_to'];
        if (isset($filters['assignee'])) $labels[] = 'Persona: '.$filters['assignee'];
        if (isset($filters['activity_status'])) $labels[] = 'Actividad: '.(Task::STATUSES[$filters['activity_status']]['label'] ?? 'Retrasada');
        if (isset($filters['activity_scope'])) $labels[] = 'Actividades: '.self::ACTIVITY_SCOPES[$filters['activity_scope']];
        if (isset($filters['project_status'])) $labels[] = 'Proyecto: '.Project::STATUSES[$filters['project_status']];
        if (isset($filters['project_id'])) {
            $name = Project::visibleFor($user)
                ->when(!$user->hasPermission('group_tasks.projects.view'), fn ($q) => $q->whereHas('tasks', fn ($tasks) => $tasks->visibleFor($user)))
                ->find($filters['project_id'])?->name;
            $labels[] = 'Proyecto: '.($name ?? 'Sin coincidencias');
        }
        if (isset($filters['group_id'])) {
            $group = \App\Models\Group::whereKey($filters['group_id'])->where(function ($q) use ($user) {
                $q->whereHas('tasks', fn ($tasks) => $tasks->visibleFor($user));
                if ($user->hasPermission('group_tasks.projects.view')) $q->orWhereHas('projects', fn ($projects) => $projects->visibleFor($user));
            })->first();
            $labels[] = 'Grupo: '.($group?->name ?? 'Sin coincidencias');
        }
        return $labels;
    }
}
