<?php

namespace App\Services;

use App\Mail\TaskNotificationMail;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskBellNotification;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TaskNotificationService
{
    public function send(
        User $recipient,
        Task $task,
        string $action,
        string $actionLabel,
        string $actionDetail,
        User $actedBy,
        ?string $extra = null,
    ): void {
        if ($task->fresh()?->isInactive()) return;

        Mail::to($recipient->email)->send(new TaskNotificationMail(
            $task,
            $recipient,
            $action,
            $actionLabel,
            $actionDetail,
            $actedBy,
            $extra,
        ));

        try {
            $recipient->notify(new TaskBellNotification(
                $task,
                $action,
                $actionLabel,
                $actionDetail,
                $actedBy,
                $extra,
            ));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
