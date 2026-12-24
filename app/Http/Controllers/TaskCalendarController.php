<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\AuthEventService;
use App\Services\TaskNotificationService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Throwable;

class TaskCalendarController extends Controller
{
    public function index(Request $request)
    {
        $projects = Project::visibleFor($request->user())->with('group')->orderBy('name')->get();
        $users = User::where('is_active', true)->whereHas('assignedTasks', fn ($q) => $q->visibleFor($request->user()))->orderBy('name')->get();
        $legend = collect(Task::STATUSES)->except('archivada')->groupBy('color')
            ->map(fn ($states, $color) => ['color' => $color, 'label' => $states->pluck('label')->implode(' / ')])->values();
        return view('tasks.calendar', compact('projects', 'users', 'legend'));
    }

    public function events(Request $request)
    {
        $data = $request->validate([
            'start' => 'required|date', 'end' => 'required|date|after:start',
            'project_id' => 'nullable|integer', 'user_id' => 'nullable|integer', 'user_search' => 'nullable|string|max:255',
        ]);
        abort_if(Carbon::parse($data['start'])->diffInDays(Carbon::parse($data['end'])) > 370, 422, 'El rango maximo es de un ano.');
        $tasks = Task::visibleFor($request->user())->with('project', 'assignees')
            ->where('status', '!=', 'archivada')
            ->whereDate('start_date', '<', Carbon::parse($data['end'])->toDateString())
            ->whereDate('end_date', '>=', Carbon::parse($data['start'])->toDateString())
            ->when(!empty($data['project_id']), fn ($q) => $q->where('project_id', $data['project_id']))
            ->when(!empty($data['user_id']), fn ($q) => $q->whereHas('assignees', fn ($members) => $members->where('users.id', $data['user_id'])))
            ->when(!empty($data['user_search']), fn ($q) => $q->whereHas('assignees', fn ($members) => $members->where(function ($names) use ($data) {
                $names->where('users.name', 'like', '%'.$data['user_search'].'%')->orWhere('users.last_name', 'like', '%'.$data['user_search'].'%');
            })))
            ->get();
        return response()->json($tasks->map(fn ($task) => [
            'id' => (string) $task->id, 'title' => $task->title,
            'start' => $task->start_date->toDateString(),
            // FullCalendar's end is exclusive; task dates are inclusive.
            'end' => $task->end_date->copy()->addDay()->toDateString(), 'allDay' => true,
            'color' => $task->status_color,
            'editable' => $request->user()->hasPermission('group_tasks.schedule.manage') && !$task->isLocked() && $task->project?->status !== 'archivado',
            'extendedProps' => [
                'project' => $task->project?->name, 'status' => $task->status_label,
                'assignees' => $task->assignees->map(fn ($u) => trim($u->name.' '.$u->last_name))->values(),
                'start_date' => $task->start_date->toDateString(), 'end_date' => $task->end_date->toDateString(),
                'show_url' => route('tasks.show', $task), 'schedule_url' => route('tasks.schedule.update', $task),
                'edit_url' => $request->user()->hasPermission('group_tasks.update') && !$task->isLocked() ? route('tasks.edit', $task) : null,
            ],
        ]));
    }

    public function update(Request $request, Task $task, AuthEventService $events, TaskNotificationService $notifications)
    {
        abort_unless(Task::visibleFor($request->user())->whereKey($task->id)->exists(), 403);
        abort_if($task->isLocked() || $task->project?->status === 'archivado', 403, 'No puedes reprogramar una actividad cerrada o de un proyecto archivado.');
        $data = $request->validate(['start_date' => 'required|date', 'end_date' => 'required|date|after_or_equal:start_date']);
        $previousStart = $task->start_date->format('d/m/Y');
        $previousEnd = $task->end_date->format('d/m/Y');
        $task->update($data);
        if (!$task->wasChanged(['start_date', 'end_date'])) {
            return response()->json(['message' => 'Las fechas no cambiaron.']);
        }
        $events->record($request, 'task_rescheduled', true, reason: "Fechas de tarea {$task->id} actualizadas");
        $task->loadMissing('creator', 'assignees', 'group');
        $recipients = $task->assignees->concat([$task->creator])->filter()->unique('id');
        $detail = "Inicio anterior: {$previousStart}\nFin anterior: {$previousEnd}\n"
            ."Nuevo inicio: {$task->start_date->format('d/m/Y')}\nNuevo fin: {$task->end_date->format('d/m/Y')}";
        $failed = false;
        foreach ($recipients as $recipient) {
            try {
                $notifications->send($recipient, $task, 'rescheduled', 'Fechas de actividad actualizadas',
                    'se actualizaron las fechas de la actividad desde el calendario.', $request->user(), $detail);
            } catch (Throwable $exception) {
                // A mail failure must not turn a saved date change into a failed calendar move.
                report($exception);
                $failed = true;
            }
        }
        return response()->json([
            'message' => 'Fechas actualizadas.',
            'notification_warning' => $failed ? 'Las fechas se guardaron, pero no se pudieron enviar todos los avisos por correo.' : null,
        ]);
    }
}
