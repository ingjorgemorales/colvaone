<?php

namespace App\Services;

use App\Mail\ClosingActivityCreatedMail;
use App\Models\ClosingActivity;
use App\Models\ClosingResponsible;
use App\Models\User;
use App\Notifications\ClosingActivityBellNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Avisa a responsables y usuarios en copia cuando se crea una actividad del cronograma de cierre:
 * un correo (Para: responsables, CC: copias) y una notificación en la campana de ColvaOne.
 * Quien está como responsable y en copia recibe un solo aviso por canal. Un error no impide guardar.
 */
class ClosingActivityNotifier
{
    /** @return array{mail: bool, bell: int} */
    public function created(ClosingActivity $activity, User $createdBy): array
    {
        $activity->load(array_merge(
            ['schedule', 'area', 'deadlines', 'responsibles.user'],
            ClosingActivity::ccEnabled() ? ['ccUsers'] : []
        ));

        return [
            'mail' => $this->sendMail($activity, $createdBy),
            'bell' => $this->sendBell($activity),
        ];
    }

    private function sendMail(ClosingActivity $activity, User $createdBy): bool
    {
        ['to' => $to, 'cc' => $cc] = $activity->mailRecipients();

        if (! $to && ! $cc) {
            return false;
        }

        try {
            $mail = $to ? Mail::to($to) : Mail::cc($cc);
            if ($to && $cc) {
                $mail->cc($cc);
            }
            $mail->send(new ClosingActivityCreatedMail($activity, ClosingResponsible::userFullName($createdBy)));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private function sendBell(ClosingActivity $activity): int
    {
        $sent = 0;

        foreach ($this->bellRecipients($activity) as $user) {
            try {
                $user->notify(new ClosingActivityBellNotification($activity));
                $sent++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $sent;
    }

    /** Usuarios de ColvaOne activos vinculados a los responsables y usuarios en copia, sin repetir. */
    private function bellRecipients(ClosingActivity $activity): Collection
    {
        $users = $activity->responsibles
            ->where('is_active', true)
            ->map(fn (ClosingResponsible $responsible) => $responsible->user);

        if (ClosingActivity::ccEnabled()) {
            $users = $users->concat($activity->ccUsers);
        }

        return $users->filter(fn (?User $user) => $user && $user->is_active)->unique('id')->values();
    }
}
