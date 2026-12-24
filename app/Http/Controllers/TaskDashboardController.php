<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\AuthEventService;
use App\Services\TaskDashboardService;
use App\Services\TaskReportService;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class TaskDashboardController extends Controller
{
    public function index(Request $request, TaskDashboardService $dashboard)
    {
        $user = $request->user();
        $filters = $dashboard->filters($request);
        $summary = $dashboard->summary($user, $filters);
        $canViewProjects = $user->hasPermission('group_tasks.projects.view');
        $projectOptions = Project::visibleFor($user)
            ->when(!$canViewProjects, fn ($q) => $q->whereHas('tasks', fn ($tasks) => $tasks->visibleFor($user)))
            ->orderBy('name')->get(['id', 'name']);
        $groups = Group::where(function ($q) use ($user, $canViewProjects) {
            $q->whereHas('tasks', fn ($tasks) => $tasks->visibleFor($user));
            if ($canViewProjects) $q->orWhereHas('projects', fn ($projects) => $projects->visibleFor($user));
        })->orderBy('name')->get(['id', 'name']);
        $people = User::where('is_active', true)->whereHas('assignedTasks', fn ($q) => $q->visibleFor($user))->orderBy('name')->get(['name', 'last_name']);
        $projects = $dashboard->projectProgress($user, $filters)->orderBy('end_date')->orderBy('id')->paginate(6, ['*'], 'project_page')->withQueryString();
        $overdue = $dashboard->overdue($dashboard->tasks($user, $filters))->with('project')->orderBy('end_date')->orderBy('id')->limit(5)->get();
        $upcoming = $dashboard->tasks($user, $filters)->whereNotIn('tasks.status', Task::LOCKED_STATUSES)
            ->whereDate('end_date', '>=', today())->whereDate('end_date', '<=', today()->addDays(7))
            ->with('project')->orderBy('end_date')->orderBy('id')->limit(5)->get();
        return view('tasks.dashboard', compact('filters', 'summary', 'canViewProjects', 'projectOptions', 'groups', 'people', 'projects', 'overdue', 'upcoming'));
    }

    public function export(Request $request, TaskDashboardService $dashboard, TaskReportService $reporter, AuthEventService $events)
    {
        $request->validate(['format' => 'required|in:xlsx,pdf']);
        $filters = $dashboard->filters($request);
        $data = $dashboard->report($request->user(), $filters);
        $data['filterLabels'] = $dashboard->filterLabels($request->user(), $filters);
        $filename = 'Reporte-Proyectos-Actividades-'.now()->format('Ymd-His');
        $events->record($request, 'task_report_exported', true, reason: 'Reporte de tareas exportado en '.$request->format);
        if ($request->format === 'pdf') {
            return response($reporter->pdf($data), 200, [
                'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
                'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            ]);
        }
        $spreadsheet = $reporter->spreadsheet($data);
        return response()->streamDownload(function () use ($spreadsheet) {
            try { (new Xlsx($spreadsheet))->save('php://output'); }
            finally { $spreadsheet->disconnectWorksheets(); }
        }, $filename.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
