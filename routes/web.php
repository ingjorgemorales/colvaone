<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\Auth\PasswordCodeController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\AiChatController;
use App\Http\Controllers\AiChatSettingController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\CommitteeController;
use App\Http\Controllers\ProcessController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\IndicatorController;
use App\Http\Controllers\ManualController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\ClosingScheduleController;
use App\Http\Controllers\ClosingScheduleSettingsController;
use App\Http\Controllers\FinancialReciprocalController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\IncidentOptionController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('dashboard');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
    Route::get('/password/code', [PasswordCodeController::class, 'show'])->name('password.code');
    Route::post('/password/code', [PasswordCodeController::class, 'verify'])->name('password.code.verify');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
    Route::get('/password/change', [PasswordChangeController::class, 'forcedEdit'])->name('password.change.edit');
    Route::put('/password/change', [PasswordChangeController::class, 'forcedUpdate'])->name('password.change.update');
    Route::get('/password/profile', [PasswordChangeController::class, 'edit'])->name('password.profile.edit');
    Route::put('/password/profile', [PasswordChangeController::class, 'update'])->name('password.profile.update');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/manual', [ManualController::class, 'show'])->name('manual.show');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');

    Route::get('/ai-chat/bootstrap', [AiChatController::class, 'bootstrap'])->name('ai-chat.bootstrap')->middleware('permission:ai_chat.view');
    Route::post('/ai-chat/messages', [AiChatController::class, 'send'])->name('ai-chat.messages.send')->middleware('permission:ai_chat.view');
    Route::delete('/ai-chat/history', [AiChatController::class, 'clear'])->name('ai-chat.history.clear')->middleware('permission:ai_chat.clear_own');

    Route::resource('users', UserController::class)->except(['show'])->middleware('permission:users.view');
    Route::post('users/{user}/toggle', [UserController::class, 'toggle'])->name('users.toggle')->middleware('permission:users.edit');

    Route::resource('roles', RoleController::class)->except(['show'])->middleware('permission:roles.view');
    Route::post('roles/{role}/toggle', [RoleController::class, 'toggle'])->name('roles.toggle')->middleware('permission:roles.edit');

    Route::resource('groups', GroupController::class)->except(['show'])->middleware('permission:groups.view');
    Route::get('groups/{group}', [GroupController::class, 'show'])->name('groups.show')->middleware('permission:groups.view');
    Route::post('groups/{group}/toggle', [GroupController::class, 'toggle'])->name('groups.toggle')->middleware('permission:groups.disable');
    Route::post('groups/{group}/members', [GroupController::class, 'addMember'])->name('groups.members.add')->middleware('permission:groups.manage_members');
    Route::delete('groups/{group}/members/{user}', [GroupController::class, 'removeMember'])->name('groups.members.remove')->middleware('permission:groups.manage_members');

    Route::get('audit', [AuditController::class, 'index'])->name('audit.index')->middleware('permission:audit.view');

    Route::prefix('indicadores/ajustes')
        ->where(['type' => 'procesos|subprocesos|perspectivas-bsc|objetivos-calidad', 'id' => '[0-9]+'])
        ->group(function (): void {
        Route::get('/', [ProcessController::class, 'index'])->name('processes.index')->middleware('permission:indicators.settings');
        Route::post('{type}', [ProcessController::class, 'store'])->name('processes.store')->middleware('permission:indicators.settings');
        Route::put('{type}/{id}', [ProcessController::class, 'update'])->name('processes.update')->middleware('permission:indicators.settings');
        Route::post('{type}/{id}/toggle', [ProcessController::class, 'toggle'])->name('processes.toggle')->middleware('permission:indicators.settings');
        Route::post('{type}/{id}/move', [ProcessController::class, 'move'])->name('processes.move')->middleware('permission:indicators.settings');
    });

    Route::get('configuracion/chat-ia', [AiChatSettingController::class, 'edit'])->name('ai-chat.settings.edit')->middleware('permission:ai_chat.configure');
    Route::put('configuracion/chat-ia', [AiChatSettingController::class, 'update'])->name('ai-chat.settings.update')->middleware('permission:ai_chat.configure');

    Route::get('indicators', [IndicatorController::class, 'index'])->name('indicators.index')->middleware('permission:indicators.view,indicators.view_all,indicators.category_i,indicators.category_ii,indicators.category_iii,indicators.category_iv');
    Route::get('indicators/listado', [IndicatorController::class, 'list'])->name('indicators.list')->middleware('permission:indicators.view,indicators.view_all,indicators.category_i,indicators.category_ii,indicators.category_iii,indicators.category_iv');
    Route::get('indicators/create', [IndicatorController::class, 'create'])->name('indicators.create')->middleware('permission:indicators.create');
    Route::post('indicators', [IndicatorController::class, 'store'])->name('indicators.store')->middleware('permission:indicators.create');
    Route::get('indicators/{indicator}', [IndicatorController::class, 'show'])->name('indicators.show')->middleware('permission:indicators.view,indicators.view_all,indicators.category_i,indicators.category_ii,indicators.category_iii,indicators.category_iv');
    Route::get('indicators/{indicator}/exportar', [IndicatorController::class, 'export'])->name('indicators.export')->middleware('permission:indicators.view,indicators.view_all,indicators.category_i,indicators.category_ii,indicators.category_iii,indicators.category_iv');
    Route::get('indicators/{indicator}/edit', [IndicatorController::class, 'edit'])->name('indicators.edit')->middleware('permission:indicators.edit');
    Route::put('indicators/{indicator}', [IndicatorController::class, 'update'])->name('indicators.update')->middleware('permission:indicators.edit');
    Route::post('indicators/{indicator}/toggle', [IndicatorController::class, 'toggle'])->name('indicators.toggle')->middleware('permission:indicators.toggle');
    Route::post('indicators/{indicator}/results', [IndicatorController::class, 'storeResult'])->name('indicators.results.store')->middleware('permission:indicators.results');
    Route::put('indicators/{indicator}/results/{result}', [IndicatorController::class, 'updateResult'])->name('indicators.results.update')->middleware('permission:indicators.view,indicators.view_all,indicators.category_i,indicators.category_ii,indicators.category_iii,indicators.category_iv');
    Route::post('indicators/{indicator}/results/{result}/toggle', [IndicatorController::class, 'toggleResult'])->name('indicators.results.toggle')->middleware('permission:indicators.view,indicators.view_all,indicators.category_i,indicators.category_ii,indicators.category_iii,indicators.category_iv');

    Route::get('applications', [ApplicationController::class, 'index'])->name('applications.index')->middleware('permission:applications.view');
    Route::get('applications/create', [ApplicationController::class, 'create'])->name('applications.create')->middleware('permission:applications.create');
    Route::post('applications', [ApplicationController::class, 'store'])->name('applications.store')->middleware('permission:applications.create');
    Route::get('applications/{application}/edit', [ApplicationController::class, 'edit'])->name('applications.edit')->middleware('permission:applications.edit');
    Route::put('applications/{application}', [ApplicationController::class, 'update'])->name('applications.update')->middleware('permission:applications.edit');
    Route::post('applications/{application}/toggle', [ApplicationController::class, 'toggle'])->name('applications.toggle')->middleware('permission:applications.toggle');

    Route::get('committees', [CommitteeController::class, 'index'])->name('committees.index')->middleware('permission:committees.view,committees.view_all');
    Route::get('committees/create', [CommitteeController::class, 'create'])->name('committees.create')->middleware('permission:committees.create');
    Route::post('committees', [CommitteeController::class, 'store'])->name('committees.store')->middleware('permission:committees.create');
    Route::post('committees/{committee}/reports', [CommitteeController::class, 'addReport'])->name('committees.reports.add')->middleware('permission:committees.edit');
    Route::get('committees/{committee}', [CommitteeController::class, 'show'])->name('committees.show')->middleware('permission:committees.view,committees.view_all');
    Route::get('committees/{committee}/edit', [CommitteeController::class, 'edit'])->name('committees.edit')->middleware('permission:committees.edit');
    Route::put('committees/{committee}', [CommitteeController::class, 'update'])->name('committees.update')->middleware('permission:committees.edit');
    Route::post('committees/{committee}/toggle', [CommitteeController::class, 'toggle'])->name('committees.toggle')->middleware('permission:committees.toggle');

    Route::prefix('incidents')->name('incidents.')->group(function (): void {
        Route::get('ajustes', [IncidentOptionController::class, 'index'])->name('settings')->middleware('permission:incidents.settings');
        Route::post('ajustes', [IncidentOptionController::class, 'store'])->name('options.store')->middleware('permission:incidents.settings');
        Route::put('ajustes/{option}', [IncidentOptionController::class, 'update'])->name('options.update')->middleware('permission:incidents.settings');
        Route::post('ajustes/{option}/toggle', [IncidentOptionController::class, 'toggle'])->name('options.toggle')->middleware('permission:incidents.settings');

        Route::middleware('permission:incidents.view,incidents.view_all')->group(function (): void {
            Route::get('/', [IncidentController::class, 'index'])->name('index');
            Route::get('create', [IncidentController::class, 'create'])->name('create')->middleware('permission:incidents.create');
            Route::post('/', [IncidentController::class, 'store'])->name('store')->middleware('permission:incidents.create');
            Route::get('reportes', [IncidentController::class, 'reports'])->name('reports');
            Route::get('reportes/exportar/excel', [IncidentController::class, 'exportExcel'])->name('reports.excel');
            Route::get('reportes/exportar/pdf', [IncidentController::class, 'exportPdf'])->name('reports.pdf');
        });

        Route::get('{incident}', [IncidentController::class, 'show'])->name('show')->whereNumber('incident');
        Route::get('{incident}/edit', [IncidentController::class, 'edit'])->name('edit')->middleware('permission:incidents.edit');
        Route::put('{incident}', [IncidentController::class, 'update'])->name('update')->middleware('permission:incidents.edit');
        Route::post('{incident}/toggle', [IncidentController::class, 'toggle'])->name('toggle')->middleware('permission:incidents.toggle');
        Route::post('{incident}/archive', [IncidentController::class, 'archive'])->name('archive')->middleware('permission:incidents.archive');
        Route::get('{incident}/evidencias/{attachment}', [IncidentController::class, 'attachment'])->name('attachments.download');
        Route::get('{incident}/evidencias/{attachment}/ver', [IncidentController::class, 'preview'])->name('attachments.preview');
        Route::get('{incident}/pdf', [IncidentController::class, 'pdf'])->name('pdf');
        Route::post('{incident}/comentarios', [IncidentController::class, 'addComment'])->name('comments.add');
    });

    Route::prefix('financiera/cronograma-cierre')->name('financial.closing.')->group(function (): void {
        // Acceso con permiso de ver (propias o todas) o estando en copia de alguna actividad: se valida en el controlador.
        Route::get('/', [ClosingScheduleController::class, 'index'])->name('index');
        Route::get('/exportar', [ClosingScheduleController::class, 'export'])->name('export')->middleware('permission:closing.export');
        Route::get('/actividades/crear', [ClosingScheduleController::class, 'create'])->name('create')->middleware('permission:closing.create');
        Route::post('/actividades', [ClosingScheduleController::class, 'store'])->name('store')->middleware('permission:closing.create');
        Route::get('/actividades/{activity}/editar', [ClosingScheduleController::class, 'edit'])->name('edit')->whereNumber('activity')->middleware('permission:closing.edit');
        Route::put('/actividades/{activity}', [ClosingScheduleController::class, 'update'])->name('update')->whereNumber('activity')->middleware('permission:closing.edit');
        Route::post('/actividades/{activity}/toggle', [ClosingScheduleController::class, 'toggle'])->name('toggle')->whereNumber('activity')->middleware('permission:closing.toggle');
        Route::patch('/actividades/{activity}/meses/{month}', [ClosingScheduleController::class, 'updateCell'])->name('cell')->whereNumber(['activity', 'month'])->middleware('permission:closing.edit,closing.status');
        Route::get('/importar', [ClosingScheduleController::class, 'importForm'])->name('import.form')->middleware('permission:closing.import');
        Route::post('/importar', [ClosingScheduleController::class, 'import'])->name('import')->middleware('permission:closing.import');
        Route::get('/plantilla', [ClosingScheduleController::class, 'template'])->name('template')->middleware('permission:closing.import');
        Route::get('/alertas', [ClosingScheduleController::class, 'alerts'])->name('alerts')->middleware('permission:closing.alerts');
        Route::post('/alertas/ejecutar', [ClosingScheduleController::class, 'runAlerts'])->name('alerts.run')->middleware('permission:closing.settings');

        Route::prefix('ajustes')->name('settings.')->middleware('permission:closing.settings')->group(function (): void {
            Route::get('/', [ClosingScheduleSettingsController::class, 'index'])->name('index');
            Route::post('/anios', [ClosingScheduleSettingsController::class, 'storeYear'])->name('years.store');
            Route::post('/anios/{schedule}/toggle', [ClosingScheduleSettingsController::class, 'toggleYear'])->name('years.toggle')->whereNumber('schedule');
            Route::post('/anios/{schedule}/validar-propuestas', [ClosingScheduleSettingsController::class, 'validateProposals'])->name('years.validate')->whereNumber('schedule');
            Route::post('/areas', [ClosingScheduleSettingsController::class, 'storeArea'])->name('areas.store');
            Route::put('/areas/{area}', [ClosingScheduleSettingsController::class, 'updateArea'])->name('areas.update')->whereNumber('area');
            Route::post('/areas/fusionar', [ClosingScheduleSettingsController::class, 'mergeAreas'])->name('areas.merge');
            Route::delete('/areas/alias/{alias}', [ClosingScheduleSettingsController::class, 'destroyAreaAlias'])->name('areas.alias.destroy')->whereNumber('alias');
            Route::post('/areas/{area}/toggle', [ClosingScheduleSettingsController::class, 'toggleArea'])->name('areas.toggle')->whereNumber('area');
            Route::post('/responsables', [ClosingScheduleSettingsController::class, 'storeResponsible'])->name('responsibles.store');
            Route::put('/responsables/{responsible}', [ClosingScheduleSettingsController::class, 'updateResponsible'])->name('responsibles.update')->whereNumber('responsible');
            Route::post('/responsables/fusionar', [ClosingScheduleSettingsController::class, 'mergeResponsibles'])->name('responsibles.merge');
            Route::delete('/responsables/alias/{alias}', [ClosingScheduleSettingsController::class, 'destroyAlias'])->name('responsibles.alias.destroy')->whereNumber('alias');
            Route::post('/responsables/{responsible}/toggle', [ClosingScheduleSettingsController::class, 'toggleResponsible'])->name('responsibles.toggle')->whereNumber('responsible');
            Route::post('/campos', [ClosingScheduleSettingsController::class, 'storeField'])->name('fields.store');
            Route::put('/campos/{field}', [ClosingScheduleSettingsController::class, 'updateField'])->name('fields.update')->whereNumber('field');
            Route::post('/campos/{field}/toggle', [ClosingScheduleSettingsController::class, 'toggleField'])->name('fields.toggle')->whereNumber('field');
            Route::post('/estados', [ClosingScheduleSettingsController::class, 'storeStatus'])->name('statuses.store');
            Route::put('/estados/{status}', [ClosingScheduleSettingsController::class, 'updateStatus'])->name('statuses.update')->whereNumber('status');
            Route::post('/estados/{status}/toggle', [ClosingScheduleSettingsController::class, 'toggleStatus'])->name('statuses.toggle')->whereNumber('status');
        });
    });

    Route::prefix('financiera/reciprocas')->name('financial.reciprocals.')->group(function (): void {
        Route::get('/', [FinancialReciprocalController::class, 'index'])->name('index')->middleware('permission:reciprocals.view');
        Route::get('/ajustes', [FinancialReciprocalController::class, 'settings'])->name('settings')->middleware('permission:reciprocals.view');
        Route::put('/ajustes', [FinancialReciprocalController::class, 'updateSettings'])->name('settings.update')->middleware('permission:reciprocals.edit');
        Route::post('/ajustes/entidades', [FinancialReciprocalController::class, 'storeEntity'])->name('entities.store')->middleware('permission:reciprocals.edit');
        Route::put('/ajustes/entidades/{entity}', [FinancialReciprocalController::class, 'updateEntity'])->name('entities.update')->middleware('permission:reciprocals.edit');
        Route::post('/ajustes/entidades/{entity}/toggle', [FinancialReciprocalController::class, 'toggleEntity'])->name('entities.toggle')->middleware('permission:reciprocals.edit');
        Route::get('/entidades/buscar', [FinancialReciprocalController::class, 'searchEntities'])->name('entities.search')->middleware('permission:reciprocals.view');
        Route::get('/crear', [FinancialReciprocalController::class, 'create'])->name('create')->middleware('permission:reciprocals.create');
        Route::post('/', [FinancialReciprocalController::class, 'store'])->name('store')->middleware('permission:reciprocals.create');
        Route::get('/exportar', [FinancialReciprocalController::class, 'export'])->name('export')->middleware('permission:reciprocals.export');
        Route::post('/importar', [FinancialReciprocalController::class, 'import'])->name('import')->middleware('permission:reciprocals.import');
        Route::get('/plantilla', [FinancialReciprocalController::class, 'downloadTemplate'])->name('template')->middleware('permission:reciprocals.import');
        Route::get('/{reciprocal}', [FinancialReciprocalController::class, 'show'])->name('show')->whereNumber('reciprocal')->middleware('permission:reciprocals.view');
        Route::get('/{reciprocal}/editar', [FinancialReciprocalController::class, 'edit'])->name('edit')->whereNumber('reciprocal')->middleware('permission:reciprocals.edit');
        Route::put('/{reciprocal}', [FinancialReciprocalController::class, 'update'])->name('update')->whereNumber('reciprocal')->middleware('permission:reciprocals.edit');
        Route::post('/{reciprocal}/toggle', [FinancialReciprocalController::class, 'toggleActive'])->name('toggle')->whereNumber('reciprocal')->middleware('permission:reciprocals.toggle');
    });

    Route::get('tasks', [\App\Http\Controllers\TaskDashboardController::class, 'index'])->name('tasks.index')->middleware('permission:group_tasks.view,group_tasks.view_group,group_tasks.view_all');
    Route::get('tasks/list', [TaskController::class, 'index'])->name('tasks.list')->middleware('permission:group_tasks.view,group_tasks.view_group,group_tasks.view_all');
    Route::get('tasks/report', [\App\Http\Controllers\TaskDashboardController::class, 'export'])->name('tasks.report')->middleware(['permission:group_tasks.view,group_tasks.view_group,group_tasks.view_all', 'permission:group_tasks.export']);
    Route::resource('tasks', TaskController::class)->except(['index', 'destroy'])->middleware('permission:group_tasks.view,group_tasks.view_group,group_tasks.view_all');
    Route::get('tasks-projects', [\App\Http\Controllers\ProjectController::class, 'index'])->name('tasks.projects.index')->middleware('permission:group_tasks.projects.view');
    Route::get('tasks-projects/create', [\App\Http\Controllers\ProjectController::class, 'create'])->name('tasks.projects.create')->middleware('permission:group_tasks.projects.create');
    Route::post('tasks-projects', [\App\Http\Controllers\ProjectController::class, 'store'])->name('tasks.projects.store')->middleware('permission:group_tasks.projects.create');
    Route::get('tasks-projects/{project}/edit', [\App\Http\Controllers\ProjectController::class, 'edit'])->name('tasks.projects.edit')->middleware('permission:group_tasks.projects.update');
    Route::put('tasks-projects/{project}', [\App\Http\Controllers\ProjectController::class, 'update'])->name('tasks.projects.update')->middleware('permission:group_tasks.projects.update');
    Route::post('tasks-projects/{project}/archive', [\App\Http\Controllers\ProjectController::class, 'archive'])->name('tasks.projects.archive')->middleware('permission:group_tasks.projects.archive');
    Route::post('tasks-projects/{project}/activity', [\App\Http\Controllers\ProjectController::class, 'toggle'])->name('tasks.projects.toggle')->middleware('permission:group_tasks.projects.toggle');
    Route::get('tasks-calendar', [\App\Http\Controllers\TaskCalendarController::class, 'index'])->name('tasks.calendar')->middleware('permission:group_tasks.projects.view');
    Route::get('tasks-calendar/events', [\App\Http\Controllers\TaskCalendarController::class, 'events'])->name('tasks.calendar.events')->middleware('permission:group_tasks.projects.view');
    Route::patch('tasks/{task}/schedule', [\App\Http\Controllers\TaskCalendarController::class, 'update'])->name('tasks.schedule.update')->middleware('permission:group_tasks.schedule.manage');
    Route::get('tasks-group-members/{group}', [TaskController::class, 'getGroupMembers'])->name('tasks.group-members')->middleware('auth');
    Route::post('tasks/{task}/progress', [TaskController::class, 'updateProgress'])->name('tasks.progress.update')->middleware('permission:group_tasks.update_progress');
    Route::post('tasks/{task}/comment', [TaskController::class, 'addComment'])->name('tasks.comments.add')->middleware('permission:group_tasks.comment');
    Route::put('tasks/{task}/comments/{comment}', [TaskController::class, 'updateComment'])->name('tasks.comments.update')->middleware('permission:group_tasks.comment.edit');
    Route::delete('tasks/{task}/comments/{comment}', [TaskController::class, 'deleteComment'])->name('tasks.comments.delete')->middleware('permission:group_tasks.comment.delete');
    Route::get('tasks/{task}/attachments/{attachment}', [TaskController::class, 'attachment'])->name('tasks.attachments.download');
    Route::get('tasks/{task}/attachments/{attachment}/preview', [TaskController::class, 'preview'])->name('tasks.attachments.preview');
    Route::post('tasks/{task}/status', [TaskController::class, 'updateStatus'])->name('tasks.status.update')->middleware('permission:group_tasks.update');
    Route::post('tasks/{task}/archive', [TaskController::class, 'archive'])->name('tasks.archive')->middleware('permission:group_tasks.archive');
});

Route::get('/dashboard', function () {
    $user = Auth::user();
    $isAdmin = in_array($user->role, ['superadmin', 'admin']);
    $isGerente = $user->role === 'gerente';

    $data = ['navigationItems' => collect(config('navigation.items'))->where('enabled', true)->sortBy('order')->values()];

    if ($isAdmin) {
        $data['totalUsers'] = \App\Models\User::count();
        $data['totalTasks'] = \App\Models\Task::count();
        $data['activeTasks'] = \App\Models\Task::whereIn('status', ['pendiente', 'asignada', 'en_progreso'])->count();
        $data['completedTasks'] = \App\Models\Task::whereIn('status', ['finalizada', 'completada'])->count();
        $data['totalGroups'] = \App\Models\Group::count();
        $data['tasksByStatus'] = \App\Models\Task::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $data['tasksByGroup'] = \App\Models\Task::join('groups', 'tasks.group_id', '=', 'groups.id')->selectRaw('groups.name as group_name, count(*) as total')->groupBy('groups.name')->pluck('total', 'group_name');
        $data['recentTasks'] = \App\Models\Task::with(['creator', 'assignees', 'group'])->latest()->take(5)->get();
        $data['eventsToday'] = \App\Models\AuthEvent::where('occurred_at', '>=', now()->startOfDay())->count();
        $data['totalEvents'] = \App\Models\AuthEvent::count();
    } elseif ($isGerente) {
        $groupIds = $user->groups()->wherePivot('is_active', true)->pluck('groups.id');
        $visibleTasks = \App\Models\Task::visibleFor($user);

        $data['myGroups'] = \App\Models\Group::whereIn('id', $groupIds)->count();
        $data['teamTasks'] = (clone $visibleTasks)->count();
        $data['activeTeamTasks'] = (clone $visibleTasks)->whereIn('tasks.status', ['pendiente', 'asignada', 'en_progreso'])->count();
        $data['completedTeamTasks'] = (clone $visibleTasks)->whereIn('tasks.status', ['finalizada', 'completada'])->count();
        $data['myCreatedTasks'] = \App\Models\Task::where('created_by', $user->id)->count();
        $data['tasksByStatus'] = (clone $visibleTasks)->selectRaw('tasks.status as status, count(*) as total')->groupBy('tasks.status')->pluck('total', 'status');
        $data['tasksByGroup'] = (clone $visibleTasks)->join('groups', 'tasks.group_id', '=', 'groups.id')->selectRaw('groups.name as group_name, count(*) as total')->groupBy('groups.name')->pluck('total', 'group_name');
        $data['recentTasks'] = (clone $visibleTasks)->with(['creator', 'assignees', 'group'])->latest()->take(5)->get();
    } else {
        $visibleTasks = \App\Models\Task::visibleFor($user);

        $data['myAssignedTasks'] = (clone $visibleTasks)->count();
        $data['myActiveTasks'] = (clone $visibleTasks)->whereIn('tasks.status', ['pendiente', 'asignada', 'en_progreso'])->count();
        $data['myCompletedTasks'] = (clone $visibleTasks)->whereIn('tasks.status', ['finalizada', 'completada'])->count();
        $data['myDelayedTasks'] = (clone $visibleTasks)->whereDate('tasks.end_date', '<', today())->whereNotIn('tasks.status', \App\Models\Task::LOCKED_STATUSES)->count();
        $data['myTasksByStatus'] = (clone $visibleTasks)->selectRaw('tasks.status as status, count(*) as total')->groupBy('tasks.status')->pluck('total', 'status');
        $data['myRecentTasks'] = (clone $visibleTasks)->with(['creator', 'group'])->latest()->take(5)->get();
        $data['myGroups'] = $user->groups()->wherePivot('is_active', true)->get();
    }

    return view('dashboard', $data);
})->middleware(['auth', 'verified', 'password.changed'])->name('dashboard');

Route::view('/politica-tratamiento-datos', 'legal.data-policy')
    ->name('legal.data-policy');

Route::view('/terminos', 'legal.terms')
    ->name('legal.terms');
