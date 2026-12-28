<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Task;
use App\Models\Project;
use App\Models\TaskAttachment;
use App\Models\User;
use App\Services\AuthEventService;
use App\Services\TaskNotificationService;
use App\Services\TaskDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function __construct(
        protected AuthEventService $events
    ) {}
    public function index(Request $request, TaskDashboardService $dashboard)
    {
        $request->validate([
            'status' => ['nullable', Rule::in([...array_keys(Task::STATUSES), 'retrasada'])],
            'search' => 'nullable|string|max:255', 'priority' => 'nullable|in:baja,media,alta,urgente',
        ]);
        $user = $request->user();
        $filters = $dashboard->filters($request);
        if ($request->has('status')) {
            unset($filters['activity_status']);
            if ($request->filled('status')) $filters['activity_status'] = $request->status;
        }
        $query = $dashboard->tasks($user, $filters)->with(['creator', 'assignees', 'group', 'project']);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('area', 'like', "%{$search}%");
            });
        }

        if (!isset($filters['activity_status']) && !$request->boolean('include_archived')) {
            $query->withoutArchived();
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        $query->orderBy('end_date', 'asc')->orderBy('id');

        $tasks = $query->paginate(15)->withQueryString();

        $groups = $this->availableGroups();

        $assignees = User::where('is_active', true)
            ->orderBy('name')
            ->orderBy('last_name')
            ->get(['id', 'name', 'last_name']);

        $projects = Project::visibleFor($user)->orderBy('name')->get();
        $filterLabels = $dashboard->filterLabels($user, $filters);
        return view('tasks.index', compact('tasks', 'groups', 'assignees', 'projects', 'filterLabels'));
    }

    public function create()
    {
        $user = Auth::user();
        abort_unless($user->hasPermission('group_tasks.create'), 403);

        if ($user->hasPermission('group_tasks.view_all') || $user->hasPermission('group_tasks.create')) {
            $groups = $this->availableGroups();
        } else {
            $groups = collect();
        }

        $selectedProject = Project::visibleFor($user)->find(request('project_id'));
        $groupId = old('group_id', $selectedProject?->group_id ?? request('group_id'));
        $users = collect();

        if ($groupId) {
            $group = Group::find($groupId);
            if ($group && ($group->isMember($user) || $user->hasPermission('group_tasks.view_all'))) {
                $users = $group->activeMembers()->orderBy('name')->get();
            }
        }

        $projects = Project::visibleFor($user)->with('group')->whereIn('group_id', $groups->pluck('id'))->whereNotIn('status', ['archivado', 'inactivo'])->orderBy('name')->get();
        return view('tasks.create', compact('users', 'groups', 'groupId', 'projects'));
    }

    public function getGroupMembers(Group $group): JsonResponse
    {
        $user = Auth::user();

        if (!$group->isMember($user) && !$user->hasPermission('group_tasks.view_all')) {
            return response()->json(['error' => 'No tienes acceso a este grupo.'], 403);
        }

        $members = $group->activeMembers()
            ->where('users.is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name . ' ' . ($m->last_name ?? ''),
                'email' => $m->email,
                'document_type' => $m->document_type,
                'document_number' => $m->document_number,
                'role' => $m->role_label,
                'initials' => strtoupper(substr($m->name, 0, 1) . substr($m->last_name ?? '', 0, 1)),
            ]);

        return response()->json($members);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->hasPermission('group_tasks.create'), 403);
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'area' => 'nullable|string|max:255',
            'group_id' => 'required|exists:groups,id',
            'project_id' => 'required|exists:projects,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'priority' => 'required|in:baja,media,alta,urgente',
            'observations' => 'nullable|string',
            'assignees' => 'required|array|min:1',
            'assignees.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'attachments' => 'nullable|array|max:20',
            'attachments.*' => 'file|max:51200',
        ]);

        $user = Auth::user();
        $group = Group::find($validated['group_id']);
        $project = Project::whereKey($validated['project_id'])->where('group_id', $group->id)->first();
        if (!$project || in_array($project->status, ['archivado', 'inactivo'])) return back()->withInput()->withErrors(['project_id' => 'Selecciona un proyecto activo y disponible del grupo.']);

        if (!$group->isActive()) {
            return back()->withInput()->with('error', 'El grupo seleccionado esta inactivo.');
        }

        if (!$group->isMember($user) && !$user->hasPermission('group_tasks.view_all')) {
            abort(403, 'No tienes acceso a este grupo.');
        }

        foreach ($validated['assignees'] as $assigneeId) {
            if (!$group->hasMember(User::find($assigneeId))) {
                return back()->withInput()->with('error', 'Uno o mas usuarios seleccionados no pertenecen a este grupo.');
            }
        }

        $task = Task::create([
            'created_by' => Auth::id(),
            'group_id' => $validated['group_id'],
            'project_id' => $validated['project_id'],
            'assigned_by' => Auth::id(),
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'area' => $project->area,
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'priority' => $validated['priority'],
            'status' => 'asignada',
            'observations' => $validated['observations'] ?? null,
        ]);

        $task->assignees()->attach($validated['assignees']);
        $this->storeAttachments($task, $request->file('attachments', []));

        $assignedUsers = User::whereIn('id', $validated['assignees'])->get();
        foreach ($assignedUsers as $u) {
            $this->notifyTask(
                $u,
                $task,
                'assigned', 'Nueva tarea asignada',
                'te han asignado la tarea que creaste en ColvaOne.',
                Auth::user()
            );
        }

        $this->events->record($request, 'task_created', true, reason: "Tarea '{$task->title}' creada");

        return redirect()->route('tasks.index')->with('success', 'Tarea creada y notificaciones enviadas.');
    }

    public function show(Task $task)
    {
        $this->authorizeTask($task);

        $task->load(['creator', 'assignees', 'attachments.uploader', 'comments.user', 'comments.attachments.uploader', 'group', 'project']);
        $users = User::orderBy('name')->get();

        return view('tasks.show', compact('task', 'users'));
    }

    public function edit(Task $task)
    {
        abort_unless(Auth::user()->hasPermission('group_tasks.update'), 403);
        $this->authorizeTask($task);

        if ($task->isLocked()) {
            return redirect()->route('tasks.show', $task)->with('error', 'No se puede editar una tarea ' . $task->status . '.');
        }

        $task->load('assignees');
        $user = Auth::user();

        $groups = $this->availableGroups();

        $users = collect();
        if ($task->group_id) {
            $users = $task->group->activeMembers()->orderBy('name')->get();
        }

        $projects = Project::visibleFor($user)->with('group')->whereIn('group_id', $groups->pluck('id'))->whereNotIn('status', ['archivado', 'inactivo'])->orderBy('name')->get();
        return view('tasks.edit', compact('task', 'users', 'groups', 'projects'));
    }

    public function update(Request $request, Task $task)
    {
        abort_unless($request->user()->hasPermission('group_tasks.update'), 403);
        $this->authorizeTask($task);
        $this->ensureTaskIsEditable($task);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'area' => 'nullable|string|max:255',
            'group_id' => 'required|exists:groups,id',
            'project_id' => 'required|exists:projects,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'priority' => 'required|in:baja,media,alta,urgente',
            'observations' => 'nullable|string',
            'assignees' => 'required|array|min:1',
            'assignees.*' => ['integer', 'distinct', Rule::exists('users', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'attachments' => 'nullable|array|max:20',
            'attachments.*' => 'file|max:51200',
        ]);

        $user = Auth::user();
        $group = Group::find($validated['group_id']);
        $project = Project::whereKey($validated['project_id'])->where('group_id', $group->id)->first();
        if (!$project || in_array($project->status, ['archivado', 'inactivo'])) return back()->withInput()->withErrors(['project_id' => 'Selecciona un proyecto activo y disponible del grupo.']);
        abort_unless($group->isActive(), 422, 'El grupo esta inactivo.');

        if (!$group->isMember($user) && !$user->hasPermission('group_tasks.view_all')) {
            abort(403, 'No tienes acceso a este grupo.');
        }

        foreach ($validated['assignees'] as $assigneeId) {
            if (!$group->hasMember(User::find($assigneeId))) {
                return back()->withInput()->with('error', 'Uno o mas usuarios seleccionados no pertenecen a este grupo.');
            }
        }

        $task->update([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'area' => $project->area,
            'group_id' => $validated['group_id'],
            'project_id' => $validated['project_id'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'priority' => $validated['priority'],
            'observations' => $validated['observations'] ?? null,
        ]);

        $task->assignees()->sync($validated['assignees']);
        $this->storeAttachments($task, $request->file('attachments', []));

        $notified = [Auth::id()];
        foreach ($validated['assignees'] as $assigneeId) {
            if (!in_array($assigneeId, $notified)) {
                $u = User::find($assigneeId);
                if ($u) {
                    $this->notifyTask(
                        $u,
                        $task,
                        'assigned', 'Tarea actualizada',
                        'la tarea que tienes asignada fue actualizada.',
                        Auth::user()
                    );
                    $notified[] = $assigneeId;
                }
            }
        }

        $this->events->record($request, 'task_updated', true, reason: "Tarea '{$task->title}' actualizada");

        return redirect()->route('tasks.index')->with('success', 'Tarea actualizada.');
    }

    public function archive(Task $task)
    {
        $this->authorizeTask($task);
        $this->ensureTaskIsArchivable($task);

        $task->update(['status' => 'archivada']);

        $this->events->record(request(), 'task_archived', true, reason: "Tarea '{$task->title}' archivada");

        return redirect()->route('tasks.index')->with('success', 'Tarea archivada.');
    }

    public function updateProgress(Request $request, Task $task)
    {
        $this->authorizeTask($task);
        $this->ensureTaskIsEditable($task);

        $validated = $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'progress' => 'required|integer|min:0|max:100',
        ]);

        $user = Auth::user();
        $canManageAllProgress = $this->canManageAllProgress($task, $user);
        $targetUserId = $canManageAllProgress
            ? (int) ($validated['user_id'] ?? $user->id)
            : $user->id;

        $assignment = $task->assignees()
            ->where('users.id', $targetUserId)
            ->first();

        if (!$assignment) {
            abort(403, 'Solo se puede actualizar el progreso de un usuario asignado a esta tarea.');
        }

        if (!$canManageAllProgress && $targetUserId !== $user->id) {
            abort(403, 'Solo puedes actualizar tu propio progreso.');
        }

        if ($validated['progress'] < (int) $assignment->pivot->progress) {
            return back()->with('error', 'No puedes disminuir el progreso de la tarea.');
        }

        $task->assignees()->updateExistingPivot($targetUserId, [
            'progress' => $validated['progress'],
            'status' => $validated['progress'] >= 100 ? 'completada' : ($validated['progress'] > 0 ? 'en_progreso' : 'pendiente'),
        ]);

        $avgProgress = $task->assignees()->pluck('task_assignments.progress')->avg();
        $newProgress = round($avgProgress);

        if ($newProgress >= 100) {
            $delayed = $task->days_delayed;
            $task->update(['progress' => 100, 'status' => 'finalizada', 'days_delayed' => $delayed]);
        } elseif ($newProgress > 0) {
            $task->update(['progress' => $newProgress, 'status' => 'en_progreso']);
        } else {
            $task->update(['progress' => 0, 'status' => 'asignada']);
        }

        if ($task->creator && $task->creator->id !== Auth::id()) {
            $this->notifyTask(
                $task->creator,
                $task,
                'progress', 'Progreso actualizado',
                "el usuario {$user->name} actualizo el progreso de {$assignment->name} a {$validated['progress']}%.",
                $user,
                "Progreso: {$validated['progress']}%"
            );
        }

        $this->events->record($request, 'task_progress_updated', true, reason: "Progreso de tarea '{$task->title}' actualizado a {$validated['progress']}%");

        return back()->with('success', 'Progreso actualizado.');
    }

    public function addComment(Request $request, Task $task)
    {
        $this->authorizeTask($task);
        abort_if($task->isInactive(), 403, 'Reactiva el proyecto antes de agregar comentarios.');

        $validated = $request->validate([
            'comment' => 'required|string',
            'parent_id' => 'nullable|exists:task_comments,id',
            'attachments' => 'nullable|array|max:20',
            'attachments.*' => 'file|max:51200',
        ]);

        $comment = $task->comments()->create([
            'user_id' => Auth::id(),
            'comment' => $validated['comment'],
            'parent_id' => $validated['parent_id'] ?? null,
        ]);
        $this->storeAttachments($task, $request->file('attachments', []), $comment);

        $notified = [Auth::id()];
        $actors = collect();

        if ($task->creator && !in_array($task->creator->id, $notified)) {
            $actors->push($task->creator);
            $notified[] = $task->creator->id;
        }

        foreach ($task->assignees as $a) {
            if (!in_array($a->id, $notified)) {
                $actors->push($a);
                $notified[] = $a->id;
            }
        }

        foreach ($actors as $actor) {
            $this->notifyTask(
                $actor,
                $task,
                'comment', 'Nuevo comentario',
                'se agrego un comentario en la tarea.',
                Auth::user(),
                $validated['comment']
            );
        }

        $this->events->record($request, 'task_comment_added', true, reason: "Comentario agregado en tarea '{$task->title}'");

        return back()->with('success', 'Comentario agregado.');
    }

    public function updateComment(Request $request, Task $task, \App\Models\TaskComment $comment)
    {
        $this->authorizeTask($task);
        abort_unless((int) $comment->task_id === (int) $task->id, 404);
        abort_if($task->isInactive(), 403, 'Reactiva el proyecto antes de editar comentarios.');
        abort_unless((int) $comment->user_id === (int) $request->user()->id
            || $request->user()->role === 'superadmin', 403, 'Solo puedes editar tus propios comentarios.');

        $data = $request->validate(['comment' => 'required|string|max:10000']);
        $comment->update(['comment' => $data['comment']]);
        $this->events->record($request, 'task_comment_updated', true, reason: "Comentario editado en tarea '{$task->title}'");

        return back()->with('success', 'Comentario actualizado.');
    }

    public function deleteComment(Request $request, Task $task, \App\Models\TaskComment $comment)
    {
        $this->authorizeTask($task);
        abort_unless((int) $comment->task_id === (int) $task->id, 404);
        abort_if($task->isInactive(), 403, 'Reactiva el proyecto antes de eliminar comentarios.');
        abort_unless((int) $comment->user_id === (int) $request->user()->id
            || $request->user()->role === 'superadmin', 403, 'Solo puedes eliminar tus propios comentarios.');

        $paths = $comment->attachments()->pluck('path')->all();
        \Illuminate\Support\Facades\DB::transaction(fn () => $comment->delete());
        Storage::disk('local')->delete($paths);
        $this->events->record($request, 'task_comment_deleted', true, reason: "Comentario eliminado en tarea '{$task->title}'");

        return back()->with('success', 'Comentario eliminado.');
    }

    public function attachment(Request $request, Task $task, TaskAttachment $attachment)
    {
        $this->authorizeTask($task);
        abort_unless($attachment->task_id === $task->id, 404);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function preview(Request $request, Task $task, TaskAttachment $attachment)
    {
        $this->authorizeTask($task);
        abort_unless($attachment->task_id === $task->id, 404);
        abort_unless($attachment->is_previewable, 415);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime_type ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.addslashes($attachment->original_name).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updateStatus(Request $request, Task $task)
    {
        $this->authorizeTask($task);
        $this->ensureTaskIsEditable($task);

        $validated = $request->validate([
            'status' => 'required|in:asignada,en_progreso,finalizada,cancelada,archivada',
        ]);

        $oldStatus = $task->status;
        $task->update(['status' => $validated['status']]);

        if (in_array($validated['status'], ['finalizada', 'completada'])) {
            $delayed = $task->days_delayed;
            $task->assignees()->updateExistingPivot(
                $task->assignees()->pluck('users.id')->toArray(),
                ['progress' => 100, 'status' => 'completada']
            );
            $task->update(['progress' => 100, 'days_delayed' => $delayed]);
        }

        $statusLabels = ['pendiente'=>'Pendiente','asignada'=>'Asignada','en_progreso'=>'En progreso','bloqueada'=>'Bloqueada','en_revision'=>'En revision','finalizada'=>'Finalizada','cancelada'=>'Cancelada','archivada'=>'Archivada'];
        $notified = [Auth::id()];
        $actors = collect();

        if ($task->creator && !in_array($task->creator->id, $notified)) {
            $actors->push($task->creator);
            $notified[] = $task->creator->id;
        }

        foreach ($task->assignees as $a) {
            if (!in_array($a->id, $notified)) {
                $actors->push($a);
                $notified[] = $a->id;
            }
        }

        foreach ($actors as $actor) {
            $this->notifyTask(
                $actor,
                $task,
                'status', 'Estado actualizado',
                'el estado de la tarea cambio de "' . ($statusLabels[$oldStatus] ?? $oldStatus) . '" a "' . ($statusLabels[$validated['status']] ?? $validated['status']) . '".',
                Auth::user()
            );
        }

        $statusLabel = $statusLabels[$validated['status']] ?? $validated['status'];
        $this->events->record($request, 'task_status_updated', true, reason: "Estado de tarea '{$task->title}' cambiado a {$statusLabel}");

        return back()->with('success', 'Estado actualizado.');
    }

    private function authorizeTask(Task $task): void
    {
        $user = Auth::user();

        if ($user->hasPermission('group_tasks.view_all')) {
            return;
        }

        if ($task->created_by === $user->id) {
            return;
        }

        if ($task->responsible_user_id === $user->id) {
            return;
        }

        if ($task->assignees->contains($user->id)) {
            return;
        }

        if ($user->hasPermission('group_tasks.view_group') && $task->group && $task->group->isManager($user)) {
            return;
        }

        abort(403, 'No tienes acceso a esta tarea.');
    }

    private function availableGroups()
    {
        return Group::where('status', 'active')
            ->when(!Auth::user()->hasPermission('group_tasks.view_all'), fn ($q) => $q->whereHas('users', fn ($members) => $members->where('users.id', Auth::id())->where('group_user.is_active', true)))
            ->orderBy('name')->get();
    }

    private function storeAttachments(Task $task, array $files, ?\App\Models\TaskComment $comment = null): void
    {
        foreach ($files as $file) {
            $path = $file->store('tasks/'.$task->id, 'local');
            $task->allAttachments()->create([
                'task_comment_id' => $comment?->id,
                'uploaded_by' => Auth::id(),
                'path' => $path,
                'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
            ]);
        }
    }

    private function ensureTaskIsEditable(Task $task): void
    {
        if ($task->isLocked()) {
            abort(403, 'No se puede modificar una tarea pausada, finalizada, cancelada o archivada.');
        }
    }

    private function ensureTaskIsArchivable(Task $task): void
    {
        if (!in_array($task->status, ['finalizada', 'completada', 'cancelada'], true)) {
            abort(403, 'Solo se pueden archivar tareas finalizadas o canceladas.');
        }
    }

    private function canManageAllProgress(Task $task, User $user): bool
    {
        return (int) $task->created_by === (int) $user->id
            || $user->hasPermission('group_tasks.manage_progress');
    }

    private function notifyTask(
        User $recipient,
        Task $task,
        string $action,
        string $actionLabel,
        string $actionDetail,
        User $actedBy,
        ?string $extra = null,
    ): void {
        app(TaskNotificationService::class)->send(
            $recipient,
            $task,
            $action,
            $actionLabel,
            $actionDetail,
            $actedBy,
            $extra,
        );
    }
}
