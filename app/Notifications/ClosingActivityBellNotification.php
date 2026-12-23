<?php

namespace App\Notifications;

use App\Models\ClosingActivity;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

/**
 * Notificación de la campana de ColvaOne (mismos canales que las de Tareas) para el cronograma de cierre.
 */
class ClosingActivityBellNotification extends Notification
{
    use Queueable;

    public function __construct(
        public ClosingActivity $activity,
        public string $title = 'Nueva actividad asignada',
        public string $body = 'Se te ha asignado una actividad en el Cronograma de Cierre Contable.',
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'broadcast'];
    }

    public function toDatabase(object $notifiable): array
    {
        return $this->payload();
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return (new BroadcastMessage($this->payload()))->onConnection('sync');
    }

    public function databaseType(object $notifiable): string
    {
        return 'closing_activity';
    }

    public function broadcastType(): string
    {
        return 'closing_activity';
    }

    private function payload(): array
    {
        return [
            'activity_id' => $this->activity->id_actividades_cierre,
            'title' => $this->title,
            'body' => $this->body,
            'extra' => trim($this->activity->concepto . ($this->activity->area ? ' · ' . $this->activity->area->nombre : '')),
            'action' => 'closing_activity_created',
            'url' => $this->activity->url(),
            'created_at' => now()->toISOString(),
        ];
    }
}
