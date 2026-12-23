<?php

namespace App\Services;

use App\Mail\ClosingStatusChangedMail;
use App\Models\ClosingActivity;
use App\Models\ClosingDeadline;
use App\Models\ClosingResponsible;
use App\Models\ClosingStatus;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Avisa por correo, en el momento de guardar, cuando cambia el estado de un vencimiento:
 * Para: responsables de la actividad. CC: usuarios en copia (sin repetir destinatarios).
 * Es independiente de las alertas de vencimiento. Un error de correo no impide guardar.
 */
class ClosingStatusNotifier
{
    /** @var array<int, array{deadline: ClosingDeadline, from: ?int, to: int}> */
    private array $pending = [];

    /**
     * Registra el cambio si el estado realmente cambió (un vencimiento nuevo no cuenta).
     * Se envía con flush(), después de guardar.
     */
    public function record(ClosingDeadline $deadline, ?int $previousStatusId, bool $existed): void
    {
        $newStatusId = (int) $deadline->id_estados_cierre;

        if (! $existed || ! $newStatusId || (int) $previousStatusId === $newStatusId) {
            return;
        }

        $key = (int) $deadline->id_vencimientos_cierre;
        // Si cambia varias veces en el mismo guardado, se conserva el estado inicial y el final.
        $from = $this->pending[$key]['from'] ?? $previousStatusId;

        if ((int) $from === $newStatusId) {
            unset($this->pending[$key]);

            return;
        }

        $this->pending[$key] = ['deadline' => $deadline, 'from' => $from, 'to' => $newStatusId];
    }

    /** Envía los avisos registrados. Devuelve cuántos correos se enviaron. */
    public function flush(User $changedBy): int
    {
        $sent = 0;
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as $change) {
            $sent += $this->send($change['deadline'], $change['from'], $change['to'], $changedBy) ? 1 : 0;
        }

        return $sent;
    }

    private function send(ClosingDeadline $deadline, ?int $fromId, int $toId, User $changedBy): bool
    {
        $deadline->load(array_merge(
            ['activity.schedule', 'activity.area', 'activity.responsibles.user'],
            ClosingActivity::ccEnabled() ? ['activity.ccUsers'] : []
        ));

        ['to' => $to, 'cc' => $cc] = $deadline->activity->mailRecipients();

        if (! $to && ! $cc) {
            return false;
        }

        $mailable = new ClosingStatusChangedMail(
            $deadline,
            ClosingStatus::byId($fromId)?->nombre ?? 'Sin estado',
            ClosingStatus::byId($toId)?->nombre ?? 'Sin estado',
            ClosingResponsible::userFullName($changedBy),
            now(),
        );

        try {
            $mail = $to ? Mail::to($to) : Mail::cc($cc);
            if ($to && $cc) {
                $mail->cc($cc);
            }
            $mail->send($mailable);

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
