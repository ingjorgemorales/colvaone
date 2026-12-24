<?php

require __DIR__.'/../../vendor/autoload.php';

$path = str_replace('\\', '/', getenv('DB_DATABASE') ?: '');
if (getenv('DB_CONNECTION') !== 'sqlite' || $path !== str_replace('\\', '/', dirname(__DIR__, 2).'/storage/framework/testing/calendar-browser.sqlite')) {
    throw new RuntimeException('Browser tests require their isolated SQLite database.');
}
if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
if (!file_exists($path)) touch($path);
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (config('database.default') !== 'sqlite' || str_replace('\\', '/', config('database.connections.sqlite.database')) !== $path) {
    throw new RuntimeException('Cached configuration points outside the isolated browser database. Clear config before testing.');
}
Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
$user = App\Models\User::updateOrCreate(['email' => 'calendar-browser@example.test'], [
    'name' => 'Clara', 'last_name' => 'Pruebas', 'password' => 'Calendar-Test-2026!',
    'role' => 'superadmin', 'is_active' => true, 'must_change_password' => false, 'email_verified_at' => now(),
]);
$group = App\Models\Group::firstOrCreate(['name' => 'Equipo QA'], ['created_by' => $user->id, 'status' => 'active']);
$group->users()->syncWithoutDetaching([$user->id => ['member_type' => 'manager', 'is_active' => true, 'assigned_by' => $user->id, 'joined_at' => now()]]);
$member = App\Models\User::firstOrCreate(['email' => 'calendar-member@example.test'], [
    'name' => 'Daniel', 'last_name' => 'Equipo QA', 'password' => Illuminate\Support\Str::random(32),
    'role' => 'operador', 'is_active' => true, 'must_change_password' => false, 'email_verified_at' => now(),
]);
$group->users()->syncWithoutDetaching([$member->id => ['member_type' => 'member', 'is_active' => true, 'assigned_by' => $user->id, 'joined_at' => now()]]);
$project = App\Models\Project::firstOrCreate(['name' => 'Proyecto de calendario QA'], [
    'created_by' => $user->id, 'group_id' => $group->id, 'area' => 'Tecnologia',
    'start_date' => '2020-01-01', 'end_date' => '2030-12-31', 'status' => 'en_progreso',
]);
$task = App\Models\Task::updateOrCreate(['title' => 'Actividad QA de varios dias'], [
    'created_by' => $user->id, 'group_id' => $group->id, 'project_id' => $project->id,
    'start_date' => today()->startOfMonth()->addDays(8)->toDateString(),
    'end_date' => today()->startOfMonth()->addDays(10)->toDateString(),
    'priority' => 'media', 'status' => 'asignada',
]);
$task->assignees()->syncWithoutDetaching([$user->id]);

$memberRole = App\Models\Role::updateOrCreate(['slug' => 'browser-assigned-only'], [
    'name' => 'QA solo asignadas', 'is_active' => true,
    'permissions' => ['group_tasks.view', 'group_tasks.projects.view', 'group_tasks.export'],
]);
$member->update(['password' => 'Task-Member-Test-2026!', 'role' => $memberRole->slug]);
foreach ([['Proyecto asignado QA', $member, 'Actividad exclusiva de Daniel QA', 'en_progreso', 55],
    ['Proyecto privado QA', $user, 'Actividad solo del propietario QA', 'finalizada', 100]] as [$name, $assignee, $title, $status, $progress]) {
    $demoProject = App\Models\Project::firstOrCreate(['name' => $name], [
        'created_by' => $user->id, 'group_id' => $group->id, 'area' => 'Tecnologia',
        'start_date' => '2018-01-01', 'end_date' => '2030-12-31', 'status' => $status === 'finalizada' ? 'finalizado' : 'en_progreso',
    ]);
    $demoTask = App\Models\Task::updateOrCreate(['title' => $title], [
        'created_by' => $user->id, 'group_id' => $group->id, 'project_id' => $demoProject->id,
        'start_date' => '2018-01-01', 'end_date' => '2018-01-10', 'priority' => 'media', 'status' => $status, 'progress' => $progress,
    ]);
    $demoTask->assignees()->sync([$assignee->id]);
}
