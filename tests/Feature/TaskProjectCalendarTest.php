<?php

namespace Tests\Feature;

use App\Mail\TaskNotificationMail;
use App\Models\Group;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\User;
use App\Notifications\TaskBellNotification;
use App\Services\TaskNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TaskProjectCalendarTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $permissions): User
    {
        $slug = 'calendar-test-'.Role::count();
        Role::create(['name' => $slug, 'slug' => $slug, 'permissions' => $permissions, 'is_active' => true]);
        return User::factory()->create(['role' => $slug]);
    }

    private function fixture(?User $user = null): array
    {
        $user ??= User::factory()->create(['role' => 'superadmin']);
        $group = Group::create(['name' => 'Equipo de proyecto', 'status' => 'active', 'created_by' => $user->id]);
        $group->users()->attach($user->id, ['is_active' => true, 'member_type' => 'manager', 'assigned_by' => $user->id, 'joined_at' => now()]);
        $project = Project::create(['created_by' => $user->id, 'group_id' => $group->id, 'name' => 'Proyecto de prueba', 'area' => 'Tecnologia', 'start_date' => '2020-01-01', 'end_date' => '2020-12-31', 'status' => 'en_progreso']);
        $task = Task::create($this->taskData($project) + ['created_by' => $user->id, 'status' => 'asignada']);
        $task->assignees()->attach($user->id);
        return [$user, $group, $project, $task];
    }

    private function taskData(Project $project): array
    {
        return ['title' => 'Actividad historica', 'group_id' => $project->group_id, 'project_id' => $project->id, 'start_date' => '2020-02-01', 'end_date' => '2020-02-04', 'priority' => 'media'];
    }

    private function projectData(Group $group): array
    {
        return ['name' => 'Proyecto nuevo', 'area' => 'TI', 'group_id' => $group->id, 'start_date' => '2019-01-01', 'end_date' => '2019-02-01', 'status' => 'planificado'];
    }

    private function feed(array $filters = []): string
    {
        return route('tasks.calendar.events', $filters + ['start' => '2020-02-01', 'end' => '2020-03-01']);
    }

    public function test_all_pages_render_and_project_is_preselected(): void
    {
        [$user, , $project, $task] = $this->fixture();
        $this->actingAs($user);
        foreach (['tasks.index', 'tasks.list', 'tasks.projects.index', 'tasks.projects.create', 'tasks.calendar'] as $route) $this->get(route($route))->assertOk();
        $this->get(route('tasks.create', ['project_id' => $project->id]))->assertOk()->assertSee('task-project');
        $this->get(route('tasks.edit', $task))->assertOk()->assertSee($project->name);
        $this->get(route('tasks.projects.edit', $project))->assertOk();
        $this->get(route('tasks.show', $task))->assertOk()->assertSee($project->name);
    }

    public function test_project_creation_and_editing_accept_historical_dates(): void
    {
        [$user, $group] = $this->fixture();
        $this->actingAs($user)->post(route('tasks.projects.store'), $this->projectData($group))->assertRedirect(route('tasks.projects.index'));
        $project = Project::where('name', 'Proyecto nuevo')->firstOrFail();
        $this->put(route('tasks.projects.update', $project), array_replace($this->projectData($group), ['name' => 'Proyecto editado']))->assertRedirect();
        $this->assertDatabaseHas('projects', ['id' => $project->id, 'name' => 'Proyecto editado']);
    }

    public function test_activity_requires_project_accepts_old_dates_and_multiple_assignees_with_files(): void
    {
        Mail::fake(); Notification::fake(); Storage::fake('local');
        [$user, $group, $project] = $this->fixture();
        $other = User::factory()->create();
        $group->users()->attach($other->id, ['is_active' => true, 'member_type' => 'member', 'assigned_by' => $user->id, 'joined_at' => now()]);
        $data = $this->taskData($project) + ['assignees' => [$user->id, $other->id], 'attachments' => [UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf')]];
        $missing = $data; unset($missing['project_id']);
        $this->actingAs($user)->post(route('tasks.store'), $missing)->assertSessionHasErrors('project_id');
        $this->post(route('tasks.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $task = Task::latest('id')->first();
        $this->assertSame(2, $task->assignees()->count());
        $this->assertSame('2020-02-01', $task->start_date->toDateString());
        $this->assertSame('Tecnologia', $task->area);
        Storage::disk('local')->assertExists($task->attachments()->first()->path);
        $this->put(route('tasks.update', $task), array_replace($data, ['start_date' => '2018-01-01', 'end_date' => '2018-01-04', 'attachments' => []]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('2018-01-01', $task->fresh()->start_date->toDateString());
    }

    public function test_invalid_date_order_and_wrong_project_group_are_rejected(): void
    {
        [$user, , $project] = $this->fixture();
        [, $otherGroup] = $this->fixture();
        $data = $this->taskData($project) + ['assignees' => [$user->id]];
        $this->actingAs($user)->post(route('tasks.store'), array_replace($data, ['end_date' => '2019-01-01']))->assertSessionHasErrors('end_date');
        $this->post(route('tasks.store'), array_replace($data, ['group_id' => $otherGroup->id]))->assertSessionHasErrors('project_id');
    }

    public function test_creation_and_edit_permissions_are_enforced_on_direct_requests(): void
    {
        $reader = $this->userWith(['group_tasks.view', 'group_tasks.projects.view']);
        [, $group, $project, $task] = $this->fixture($reader);
        $this->actingAs($reader)->get(route('tasks.create'))->assertForbidden();
        $this->post(route('tasks.store'), $this->taskData($project))->assertForbidden();
        $this->get(route('tasks.edit', $task))->assertForbidden();
        $this->put(route('tasks.update', $task), $this->taskData($project))->assertForbidden();
        $this->get(route('tasks.projects.create'))->assertForbidden();
        $this->post(route('tasks.projects.store'), $this->projectData($group))->assertForbidden();
        $this->get(route('tasks.projects.edit', $project))->assertForbidden();
        $this->put(route('tasks.projects.update', $project), $this->projectData($group))->assertForbidden();
        $this->post(route('tasks.projects.archive', $project))->assertForbidden();
    }

    public function test_project_scope_blocks_foreign_groups_even_with_action_permissions(): void
    {
        $user = $this->userWith(['group_tasks.view', 'group_tasks.projects.view', 'group_tasks.projects.create', 'group_tasks.projects.update', 'group_tasks.projects.archive']);
        [, $group, $project] = $this->fixture();
        $this->actingAs($user)->get(route('tasks.projects.index'))->assertOk()->assertDontSee($project->name);
        $this->get(route('tasks.projects.edit', $project))->assertForbidden();
        $this->put(route('tasks.projects.update', $project), $this->projectData($group))->assertForbidden();
        $this->post(route('tasks.projects.archive', $project))->assertForbidden();
        $this->post(route('tasks.projects.store'), $this->projectData($group))->assertForbidden();
    }

    public function test_project_can_be_archived_and_restored_without_losing_activities(): void
    {
        [$user, , $project, $task] = $this->fixture();
        $this->actingAs($user)->post(route('tasks.projects.archive', $project))->assertRedirect();
        $this->assertSame('archivado', $project->fresh()->status);
        $this->assertDatabaseHas('tasks', ['id' => $task->id, 'project_id' => $project->id]);
        $this->patchJson(route('tasks.schedule.update', $task), ['start_date' => '2019-01-01', 'end_date' => '2019-01-02'])->assertForbidden();
        $this->post(route('tasks.projects.archive', $project))->assertRedirect();
        $this->assertSame('planificado', $project->fresh()->status);
    }

    public function test_inactivating_project_pauses_all_activities_and_reactivation_restores_state_without_changing_dates_or_progress(): void
    {
        Mail::fake(); Notification::fake();
        [$user, , $project, $task] = $this->fixture();
        $task->update(['progress' => 42, 'status' => 'en_progreso']);
        $task->assignees()->updateExistingPivot($user->id, ['progress' => 42, 'status' => 'en_progreso']);
        $originalStart = $task->start_date->toDateString();
        $originalEnd = $task->end_date->toDateString();

        $this->actingAs($user)->post(route('tasks.projects.toggle', $project), ['active' => 0])->assertRedirect();
        $this->assertSame('inactivo', $project->fresh()->status);
        $this->assertSame('en_progreso', $project->fresh()->status_before_pause);
        $this->assertSame('inactiva', $task->fresh()->status);
        $this->assertSame('Pausada', $task->fresh()->status_label);
        $this->assertSame(42, (int) $task->fresh()->progress);
        $this->assertFalse($task->fresh()->isDelayed());
        $this->getJson($this->feed())->assertOk()->assertJsonCount(1)->assertJsonPath('0.editable', false);
        $this->patchJson(route('tasks.schedule.update', $task), ['start_date' => '2019-01-01', 'end_date' => '2019-01-02'])->assertForbidden();

        $this->post(route('tasks.projects.toggle', $project), ['active' => 1])->assertRedirect();
        $task->refresh();
        $this->assertSame('en_progreso', $task->status);
        $this->assertSame(42, (int) $task->progress);
        $this->assertSame($originalStart, $task->start_date->toDateString());
        $this->assertSame($originalEnd, $task->end_date->toDateString());
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
    }

    public function test_project_pause_requires_its_own_permission(): void
    {
        $user = $this->userWith(['group_tasks.view', 'group_tasks.projects.view']);
        [, , $project] = $this->fixture($user);
        $this->actingAs($user)->post(route('tasks.projects.toggle', $project), ['active' => 0])->assertForbidden();
    }

    public function test_comment_author_can_edit_own_comment_and_superadmin_can_edit_any_comment(): void
    {
        $author = $this->userWith(['group_tasks.view', 'group_tasks.comment.edit']);
        [, , , $task] = $this->fixture($author);
        $comment = $task->comments()->create(['user_id' => $author->id, 'comment' => 'Texto inicial']);
        $this->actingAs($author)->put(route('tasks.comments.update', [$task, $comment]), ['comment' => 'Texto corregido'])->assertRedirect();
        $this->assertSame('Texto corregido', $comment->fresh()->comment);

        $other = User::factory()->create(['role' => 'superadmin']);
        $this->actingAs($other)->put(route('tasks.comments.update', [$task, $comment]), ['comment' => 'Corregido por admin'])->assertRedirect();
        $this->assertSame('Corregido por admin', $comment->fresh()->comment);

        $foreignComment = TaskComment::create(['task_id' => $task->id, 'user_id' => $other->id, 'comment' => 'Ajeno']);
        $this->actingAs($author)->put(route('tasks.comments.update', [$task, $foreignComment]), ['comment' => 'No autorizado'])->assertForbidden();
    }

    public function test_comment_author_can_delete_own_comment_and_superadmin_can_delete_any_comment(): void
    {
        Storage::fake('local');
        $author = $this->userWith(['group_tasks.view', 'group_tasks.comment.delete']);
        [, , , $task] = $this->fixture($author);
        $comment = $task->comments()->create(['user_id' => $author->id, 'comment' => 'Borrar este texto']);
        $path = 'tasks/'.$task->id.'/comentario.txt';
        Storage::disk('local')->put($path, 'adjunto');
        $comment->attachments()->create(['task_id' => $task->id, 'uploaded_by' => $author->id, 'path' => $path, 'original_name' => 'comentario.txt', 'mime_type' => 'text/plain', 'size' => 7]);

        $this->actingAs($author)->delete(route('tasks.comments.delete', [$task, $comment]))->assertRedirect();
        $this->assertDatabaseMissing('task_comments', ['id' => $comment->id]);
        Storage::disk('local')->assertMissing($path);

        $other = User::factory()->create(['role' => 'superadmin']);
        $foreignComment = $task->comments()->create(['user_id' => $author->id, 'comment' => 'Comentario de otro']);
        $this->actingAs($other)->delete(route('tasks.comments.delete', [$task, $foreignComment]))->assertRedirect();
        $this->assertDatabaseMissing('task_comments', ['id' => $foreignComment->id]);

        $protected = $task->comments()->create(['user_id' => $other->id, 'comment' => 'No borrar']);
        $this->actingAs($author)->delete(route('tasks.comments.delete', [$task, $protected]))->assertForbidden();
        $this->assertDatabaseHas('task_comments', ['id' => $protected->id]);
    }

    public function test_project_group_cannot_change_if_it_has_activities(): void
    {
        [$user, , $project] = $this->fixture();
        [, $group] = $this->fixture();
        $this->actingAs($user)->put(route('tasks.projects.update', $project), $this->projectData($group))->assertSessionHasErrors('group_id');
    }

    public function test_calendar_feed_has_inclusive_dates_filters_and_scoped_visibility(): void
    {
        $reader = $this->userWith(['group_tasks.view', 'group_tasks.projects.view']);
        [, , $project, $task] = $this->fixture($reader);
        [, , $foreignProject] = $this->fixture();
        $this->actingAs($reader)->getJson($this->feed())->assertOk()->assertJsonCount(1)->assertJsonPath('0.end', '2020-02-05')->assertJsonPath('0.editable', false);
        $this->getJson($this->feed(['project_id' => $foreignProject->id]))->assertExactJson([]);
        $this->getJson($this->feed(['project_id' => $project->id, 'user_id' => $reader->id]))->assertJsonPath('0.id', (string) $task->id);
        $this->getJson($this->feed(['user_search' => 'nadie-coincide']))->assertExactJson([]);
        $this->getJson($this->feed(['start' => '2020-02-04', 'end' => '2020-02-05']))->assertJsonCount(1);
        $this->getJson($this->feed(['start' => '2020-02-05', 'end' => '2020-02-06']))->assertExactJson([]);
        $this->getJson($this->feed(['start' => '2020-01-01', 'end' => '2023-01-01']))->assertUnprocessable();
    }

    public function test_calendar_access_and_schedule_permission_are_independent(): void
    {
        $user = $this->userWith(['group_tasks.view', 'group_tasks.projects.view']);
        [, , , $task] = $this->fixture($user);
        $dates = ['start_date' => '2018-01-01', 'end_date' => '2018-01-03'];
        $this->actingAs($user)->patchJson(route('tasks.schedule.update', $task), $dates)->assertForbidden();
        $user->roleObject->update(['permissions' => ['group_tasks.view', 'group_tasks.projects.view', 'group_tasks.schedule.manage']]);
        $this->patchJson(route('tasks.schedule.update', $task), $dates)->assertOk();
        $this->assertSame('2018-01-01', $task->fresh()->start_date->toDateString());
        $this->patchJson(route('tasks.schedule.update', $task), array_replace($dates, ['end_date' => '2017-01-01']))->assertUnprocessable();
        $this->get(route('tasks.edit', $task))->assertForbidden();
    }

    public function test_schedule_permissions_never_bypass_visibility_or_locked_status(): void
    {
        $user = $this->userWith(['group_tasks.view', 'group_tasks.projects.view', 'group_tasks.schedule.manage']);
        [, , , $own] = $this->fixture($user);
        [, , , $foreign] = $this->fixture();
        $dates = ['start_date' => '2018-01-01', 'end_date' => '2018-01-02'];
        $this->actingAs($user)->patchJson(route('tasks.schedule.update', $foreign), $dates)->assertForbidden();
        $own->update(['status' => 'finalizada']);
        $this->patchJson(route('tasks.schedule.update', $own), $dates)->assertForbidden();
    }

    public function test_calendar_and_project_permission_are_required_even_for_task_global_readers(): void
    {
        $user = $this->userWith(['group_tasks.view_all']);
        $this->actingAs($user)->get(route('tasks.calendar'))->assertForbidden();
        $this->getJson($this->feed())->assertForbidden();
        $this->get(route('tasks.projects.index'))->assertForbidden();
    }

    public function test_member_endpoint_enforces_scope_and_project_filter_only_returns_its_tasks(): void
    {
        $reader = $this->userWith(['group_tasks.view']);
        [, $group, $project, $task] = $this->fixture($reader);
        [, $foreignGroup, $foreignProject] = $this->fixture();
        $this->actingAs($reader)->get(route('tasks.list', ['project_id' => $project->id]))->assertOk()->assertSee($task->title);
        $this->get(route('tasks.list', ['project_id' => $foreignProject->id]))->assertOk()->assertViewHas('tasks', fn ($tasks) => $tasks->isEmpty());
        $this->getJson(route('tasks.group-members', $group))->assertOk()->assertJsonPath('0.id', $reader->id);
        $this->getJson(route('tasks.group-members', $foreignGroup))->assertForbidden();
    }

    public function test_backfill_keeps_legacy_tasks_and_is_idempotent(): void
    {
        [, , , $task] = $this->fixture();
        $task->update(['project_id' => null]);
        $migration = require database_path('migrations/2026_12_24_100100_backfill_projects_for_existing_tasks.php');
        $before = Project::count();
        $migration->up();
        $this->assertNotNull($task->fresh()->project_id);
        $this->assertSame($before + 1, Project::count());
        $migration->up();
        $this->assertSame($before + 1, Project::count());
    }

    public function test_admin_permission_migration_preserves_existing_permissions(): void
    {
        $admin = Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Administrador', 'is_active' => true]);
        $admin->update(['permissions' => ['custom.permission']]);
        $migration = require database_path('migrations/2026_12_24_100200_add_project_permissions.php');
        $migration->up();
        $this->assertContains('custom.permission', $admin->fresh()->permissions);
        $this->assertContains('group_tasks.schedule.manage', $admin->fresh()->permissions);
        $this->assertContains('group_tasks.projects.create', $admin->fresh()->permissions);
    }

    public function test_legacy_tasks_without_groups_also_receive_a_project(): void
    {
        [, , , $task] = $this->fixture();
        $task->update(['project_id' => null, 'group_id' => null]);
        $migration = require database_path('migrations/2026_12_24_100100_backfill_projects_for_existing_tasks.php');
        $migration->up();
        $task->refresh();
        $this->assertNotNull($task->project_id);
        $this->assertNotNull($task->group_id);
        $this->assertSame($task->group_id, $task->project->group_id);
        $this->assertSame(1, $task->assignees()->count());
    }

    public function test_rescheduling_emails_creator_and_all_assignees_once_with_previous_and_new_dates(): void
    {
        Mail::fake();
        Notification::fake();
        [$owner, , , $task] = $this->fixture();
        $assignees = User::factory()->count(2)->create();
        $task->assignees()->attach($assignees->modelKeys());
        $dates = ['start_date' => '2018-01-01', 'end_date' => '2018-01-03'];

        $this->actingAs($owner)->patchJson(route('tasks.schedule.update', $task), $dates)
            ->assertOk()->assertJsonPath('notification_warning', null);

        Mail::assertSent(TaskNotificationMail::class, 3);
        foreach ($assignees->concat([$owner]) as $recipient) {
            Mail::assertSent(TaskNotificationMail::class, function ($mail) use ($recipient, $owner) {
                return $mail->hasTo($recipient->email)
                    && $mail->action === 'rescheduled'
                    && $mail->actedBy->is($owner)
                    && str_contains($mail->extra, 'Inicio anterior: 01/02/2020')
                    && str_contains($mail->extra, 'Fin anterior: 04/02/2020')
                    && str_contains($mail->extra, 'Nuevo inicio: 01/01/2018')
                    && str_contains($mail->extra, 'Nuevo fin: 03/01/2018');
            });
            Notification::assertSentTo($recipient, TaskBellNotification::class);
        }
        $this->assertStringContainsString('01/02/2020', Mail::sent(TaskNotificationMail::class)->first()->render());
        $this->patchJson(route('tasks.schedule.update', $task), $dates)->assertOk();
        Mail::assertSent(TaskNotificationMail::class, 3);
    }

    public function test_creator_is_not_required_to_be_an_assignee_to_receive_reschedule_mail(): void
    {
        Mail::fake();
        Notification::fake();
        [$owner, , , $task] = $this->fixture();
        $assignee = User::factory()->create();
        $task->assignees()->sync([$assignee->id]);
        $this->actingAs($owner)->patchJson(route('tasks.schedule.update', $task), ['start_date' => '2018-01-01', 'end_date' => '2018-01-03'])->assertOk();
        Mail::assertSent(TaskNotificationMail::class, 2);
        Mail::assertSent(TaskNotificationMail::class, fn ($mail) => $mail->hasTo($owner->email));
        Mail::assertSent(TaskNotificationMail::class, fn ($mail) => $mail->hasTo($assignee->email));
    }

    public function test_forbidden_invalid_and_unchanged_dates_do_not_send_mail(): void
    {
        Mail::fake();
        Notification::fake();
        $reader = $this->userWith(['group_tasks.view']);
        [, , , $task] = $this->fixture($reader);
        $dates = ['start_date' => '2018-01-01', 'end_date' => '2018-01-03'];
        $this->actingAs($reader)->patchJson(route('tasks.schedule.update', $task), $dates)->assertForbidden();
        $reader->roleObject->update(['permissions' => ['group_tasks.view', 'group_tasks.schedule.manage']]);
        $this->patchJson(route('tasks.schedule.update', $task), array_replace($dates, ['end_date' => '2017-01-01']))->assertUnprocessable();
        $this->patchJson(route('tasks.schedule.update', $task), ['start_date' => '2020-02-01', 'end_date' => '2020-02-04'])->assertOk();
        $task->update(['status' => 'finalizada']);
        $this->patchJson(route('tasks.schedule.update', $task), $dates)->assertForbidden();
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_mail_failure_keeps_saved_dates_and_continues_notifying_other_recipients(): void
    {
        [$owner, , , $task] = $this->fixture();
        $assignee = User::factory()->create();
        $task->assignees()->attach($assignee->id);
        $attempts = [];
        $this->mock(TaskNotificationService::class)->shouldReceive('send')->twice()->andReturnUsing(function ($recipient) use (&$attempts, $owner) {
            $attempts[] = $recipient->id;
            if ($recipient->is($owner)) throw new \RuntimeException('Simulated SMTP failure');
        });
        $this->actingAs($owner)->patchJson(route('tasks.schedule.update', $task), ['start_date' => '2018-01-01', 'end_date' => '2018-01-03'])
            ->assertOk()->assertJsonPath('notification_warning', 'Las fechas se guardaron, pero no se pudieron enviar todos los avisos por correo.');
        $this->assertEqualsCanonicalizing([$owner->id, $assignee->id], $attempts);
        $this->assertSame('2018-01-01', $task->fresh()->start_date->toDateString());
    }

    public function test_calendar_legend_uses_the_same_colors_as_activity_events(): void
    {
        [$user] = $this->fixture();
        $this->actingAs($user)->get(route('tasks.calendar'))->assertOk()
            ->assertSee('Colores por estado')->assertSee('Finalizada / Completada')
            ->assertSee('Bloqueada / Vencida')
            ->assertViewHas('legend', fn ($legend) => $legend->count() === 8
                && $legend->contains(fn ($state) => $state['color'] === Task::STATUSES['asignada']['color'] && $state['label'] === 'Asignada'));
        $this->getJson($this->feed())->assertJsonPath('0.color', Task::STATUSES['asignada']['color']);
    }
}
