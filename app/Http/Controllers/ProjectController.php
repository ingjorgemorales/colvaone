<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Project;
use App\Services\TaskDashboardService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    public function index(Request $request, TaskDashboardService $dashboard)
    {
        $request->validate(['search' => 'nullable|string|max:255', 'status' => ['nullable', Rule::in(array_keys(Project::STATUSES))]]);
        $filters = $dashboard->filters($request);
        if ($request->has('status')) {
            unset($filters['project_status']);
            if ($request->filled('status')) $filters['project_status'] = $request->status;
        }
        $visibleTasks = $dashboard->tasks($request->user(), $filters)->select('tasks.id');
        $projects = $dashboard->projects($request->user(), $filters)->with('group')
            ->withCount(['tasks' => fn ($q) => $q->whereIn('tasks.id', $visibleTasks)])
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$request->search.'%'))
            ->orderBy('name')->paginate(15)->withQueryString();
        $filterLabels = $dashboard->filterLabels($request->user(), $filters);
        $contextFilters = $filters;
        unset($contextFilters['project_status']);
        return view('tasks.projects.index', compact('projects', 'contextFilters', 'filterLabels', 'filters'));
    }

    public function create()
    {
        return view('tasks.projects.form', ['project' => new Project(['status' => 'planificado']), 'groups' => $this->groups()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['created_by'] = $request->user()->id;
        Project::create($data);
        return redirect()->route('tasks.projects.index')->with('success', 'Proyecto creado correctamente.');
    }

    public function edit(Project $project)
    {
        $this->authorizeProject($project);
        abort_if($project->status === 'archivado', 403, 'Restaura el proyecto antes de editarlo.');
        return view('tasks.projects.form', ['project' => $project, 'groups' => $this->groups()]);
    }

    public function update(Request $request, Project $project)
    {
        $this->authorizeProject($project);
        abort_if($project->status === 'archivado', 403);
        $data = $this->validated($request);
        if ((int) $data['group_id'] !== (int) $project->group_id && $project->tasks()->exists()) {
            return back()->withInput()->withErrors(['group_id' => 'No puedes cambiar el grupo de un proyecto que ya tiene actividades.']);
        }
        $project->update($data);
        return redirect()->route('tasks.projects.index')->with('success', 'Proyecto actualizado. Las fechas de sus actividades se conservan.');
    }

    public function archive(Project $project)
    {
        $this->authorizeProject($project);
        $project->update(['status' => $project->status === 'archivado' ? 'planificado' : 'archivado']);
        return back()->with('success', $project->status === 'archivado' ? 'Proyecto archivado. Sus actividades se conservan.' : 'Proyecto restaurado.');
    }

    private function authorizeProject(Project $project): void
    {
        abort_unless(Project::visibleFor(auth()->user())->whereKey($project->id)->exists(), 403);
    }

    private function groups()
    {
        return Group::where('status', 'active')
            ->when(!auth()->user()->hasPermission('group_tasks.view_all'), fn ($q) => $q->whereHas('users', fn ($members) => $members->where('users.id', auth()->id())->where('group_user.is_active', true)))
            ->orderBy('name')->get();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'description' => 'nullable|string|max:10000',
            'area' => 'required|string|max:255', 'group_id' => 'required|integer|exists:groups,id',
            'start_date' => 'required|date', 'end_date' => 'required|date|after_or_equal:start_date',
            'status' => ['required', Rule::in(['planificado', 'en_progreso', 'finalizado', 'cancelado'])],
        ]);
        abort_unless($this->groups()->contains('id', (int) $data['group_id']), 403, 'No tienes acceso a este grupo.');
        return $data;
    }
}
