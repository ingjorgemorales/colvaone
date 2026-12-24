<?php

namespace Tests\Feature;

use App\Mail\TaskAssignedMail;
use App\Mail\TaskNotificationMail;
use App\Mail\TaskOverdueReminderMail;
use App\Models\Group;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TaskEmailProjectTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $creator = User::factory()->create();
        $assignee = User::factory()->create();
        $group = Group::create(['name' => 'Equipo de soporte', 'created_by' => $creator->id, 'status' => 'active']);
        $project = Project::create([
            'name' => 'Modernizacion de plataformas', 'created_by' => $creator->id, 'group_id' => $group->id,
            'area' => 'TI', 'status' => 'en_progreso', 'start_date' => today()->subMonth(), 'end_date' => today()->addMonth(),
        ]);
        $task = Task::create([
            'title' => 'Revisar configuracion', 'created_by' => $creator->id, 'group_id' => $group->id,
            'project_id' => $project->id, 'start_date' => today()->subDays(5), 'end_date' => today()->subDays(2),
            'status' => 'asignada', 'priority' => 'media',
        ]);
        $task->assignees()->attach($assignee->id);
        return [$task, $project, $creator, $assignee];
    }

    private function mails(Task $task, User $creator, User $assignee): array
    {
        return [
            new TaskAssignedMail($task, $assignee),
            new TaskNotificationMail($task, $assignee, 'assigned', 'Tarea asignada', 'tienes una tarea asignada.', $creator),
            new TaskOverdueReminderMail($task, $assignee, 2, false),
            new TaskOverdueReminderMail($task, $creator, 2, true),
        ];
    }

    public function test_all_task_notification_actions_include_the_project_name(): void
    {
        [$task, $project, $creator, $assignee] = $this->fixture();
        foreach (['assigned', 'created', 'progress', 'comment', 'status', 'rescheduled'] as $action) {
            $freshTask = $task->fresh();
            $this->assertFalse($freshTask->relationLoaded('project'));
            $mail = new TaskNotificationMail($freshTask, $assignee, $action, 'Aviso de tarea', 'se actualizo la actividad.', $creator);
            $html = $mail->render();
            $this->assertStringContainsString('>Proyecto</p>', $html);
            $this->assertSame(1, substr_count($html, $project->name));
            $this->assertStringContainsString($task->title, $html);
            $this->assertStringContainsString(route('tasks.show', $task), $html);
            $this->assertTrue($freshTask->relationLoaded('project'));
        }
    }

    public function test_assignment_and_both_reminder_variants_include_the_project(): void
    {
        [$task, $project, $creator, $assignee] = $this->fixture();
        foreach ($this->mails($task, $creator, $assignee) as $mail) {
            $html = $mail->render();
            $this->assertStringContainsString('>Proyecto</p>', $html);
            $this->assertSame(1, substr_count($html, $project->name));
        }
    }

    public function test_old_tasks_without_a_project_render_a_safe_fallback_in_every_template(): void
    {
        [$task, , $creator, $assignee] = $this->fixture();
        $task->update(['project_id' => null]);
        foreach ($this->mails($task, $creator, $assignee) as $mail) {
            $this->assertStringContainsString('Sin proyecto', $mail->render());
        }
    }

    public function test_archived_project_names_are_escaped_and_still_shown_in_every_template(): void
    {
        [$task, $project, $creator, $assignee] = $this->fixture();
        $name = '<strong>Proyecto especial</strong> & Operaciones';
        $project->update(['name' => $name, 'status' => 'archivado']);
        foreach ($this->mails($task, $creator, $assignee) as $mail) {
            $html = $mail->render();
            $this->assertStringContainsString(e($name), $html);
            $this->assertStringNotContainsString($name, $html);
        }
    }

    public function test_notification_service_sends_project_details_without_changing_the_recipient(): void
    {
        Mail::fake();
        Notification::fake();
        [$task, $project, $creator, $assignee] = $this->fixture();
        app(TaskNotificationService::class)->send($assignee, $task, 'rescheduled', 'Fechas actualizadas', 'se reprogramo la actividad.', $creator);
        Mail::assertSent(TaskNotificationMail::class, 1);
        Mail::assertSent(TaskNotificationMail::class, fn ($mail) => $mail->hasTo($assignee->email) && str_contains($mail->render(), $project->name));
    }

    public function test_daily_reminders_include_the_project_and_keep_the_24_hour_guard(): void
    {
        Mail::fake();
        [$task, $project, $creator, $assignee] = $this->fixture();
        $this->artisan('tasks:send-overdue-reminders')->assertSuccessful();
        Mail::assertSent(TaskOverdueReminderMail::class, 2);
        foreach ([$creator, $assignee] as $recipient) {
            Mail::assertSent(TaskOverdueReminderMail::class, fn ($mail) => $mail->hasTo($recipient->email)
                && $mail->isCreator === $recipient->is($creator) && $mail->task->relationLoaded('project')
                && str_contains($mail->render(), $project->name));
            $this->assertDatabaseHas('task_overdue_reminders', ['task_id' => $task->id, 'user_id' => $recipient->id]);
        }
        $this->artisan('tasks:send-overdue-reminders')->assertSuccessful();
        Mail::assertSent(TaskOverdueReminderMail::class, 2);
    }
}
