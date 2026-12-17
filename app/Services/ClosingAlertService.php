<?php

namespace App\Services;

use App\Mail\ClosingDeadlineAlertMail;
use App\Models\ClosingAlert;
use App\Models\ClosingResponsible;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * Envía las alertas programadas del cronograma de cierre usando el servicio de
 * correo general de ColvaOne (Mail / configuración MAIL_* existente).
 *
 * Un correo por alerta, dirigido a todos los responsables activos de la actividad con el
 * correo registrado en el sistema. Las alertas están siempre activas (sin configuración
 * en la interfaz). Es seguro ejecutarlo varias veces:
 * una alerta enviada no se vuelve a enviar y los errores se reintentan hasta 3 veces.
 */
class ClosingAlertService
{
    /**
     * @return array{processed:int, sent:int, errors:int, without_recipients:int, skipped:int}
     */
    public function run(?CarbonInterface $today = null, bool $dryRun = false): array
    {
        $today = Carbon::instance(($today ?? today())->toDateTime())->startOfDay();
        $stats = ['processed' => 0, 'sent' => 0, 'errors' => 0, 'without_recipients' => 0, 'skipped' => 0];

        $alerts = ClosingAlert::query()
            ->where(function ($q): void {
                $q->where('estado', ClosingAlert::STATUS_SCHEDULED)
                    ->orWhere(fn ($e) => $e->where('estado', ClosingAlert::STATUS_ERROR)->where('intentos', '<', ClosingAlert::MAX_ATTEMPTS));
            })
            ->whereDate('fecha_programada', '<=', $today->toDateString())
            ->with(['deadline.activity.schedule', 'deadline.activity.area', 'deadline.activity.responsibles.user'])
            ->orderBy('fecha_programada')
            ->orderBy('id_alertas_cierre')
            ->get();

        foreach ($alerts as $alert) {
            $stats['processed']++;
            $this->process($alert, $today, $dryRun, $stats);
        }

        return $stats;
    }

    private function process(ClosingAlert $alert, Carbon $today, bool $dryRun, array &$stats): void
    {
        $deadline = $alert->deadline;
        $activity = $deadline?->activity;

        $stillValid = $deadline
            && $deadline->isAlertable()
            && $activity?->is_active
            && $activity->schedule?->is_active
            && $deadline->fecha_vencimiento->isSameDay($alert->fecha_vencimiento);

        if (! $stillValid) {
            $stats['skipped']++;
            if (! $dryRun) {
                $alert->delete();
            }

            return;
        }

        $dueDate = $alert->fecha_vencimiento->copy()->startOfDay();
        $missed = $alert->tipo === ClosingAlert::TYPE_DUE ? $today->gt($dueDate) : $today->gte($dueDate);

        if ($missed) {
            $stats['skipped']++;
            if (! $dryRun) {
                $alert->update([
                    'estado' => ClosingAlert::STATUS_SKIPPED,
                    'mensaje_error' => 'No se envió porque el proceso de alertas no se ejecutó dentro del plazo.',
                ]);
            }

            return;
        }

        $recipients = [];
        $withoutEmail = [];

        foreach ($activity->responsibles->where('is_active', true) as $responsible) {
            /** @var ClosingResponsible $responsible */
            $emails = $responsible->alertEmails();

            if (! $emails) {
                $withoutEmail[] = $responsible->nombre;
            }

            foreach ($emails as $email) {
                $recipients[$email] ??= ['email' => $email, 'responsable' => $responsible->nombre, 'tipo' => 'para'];
            }
        }

        $note = $withoutEmail ? 'Responsables sin correo configurado: ' . implode(', ', $withoutEmail) . '.' : null;

        if (! $recipients) {
            $stats['without_recipients']++;
            if (! $dryRun) {
                $alert->update([
                    'estado' => ClosingAlert::STATUS_NO_RECIPIENTS,
                    'destinatarios' => [],
                    'mensaje_error' => $note ?? 'La actividad no tiene responsables activos con correo.',
                    'intentos' => $alert->intentos + 1,
                ]);
            }

            return;
        }

        if ($dryRun) {
            $stats['sent']++;

            return;
        }

        $daysLeft = (int) $today->diffInDays($dueDate, false);

        try {
            Mail::to(array_keys($recipients))->send(new ClosingDeadlineAlertMail($deadline, $alert->tipo, $daysLeft));

            $alert->update([
                'estado' => ClosingAlert::STATUS_SENT,
                'destinatarios' => array_values($recipients),
                'mensaje_error' => $note,
                'intentos' => $alert->intentos + 1,
                'enviado_at' => now(),
            ]);
            $stats['sent']++;
        } catch (\Throwable $e) {
            report($e);

            $alert->update([
                'estado' => ClosingAlert::STATUS_ERROR,
                'destinatarios' => array_values($recipients),
                'mensaje_error' => mb_substr($e->getMessage(), 0, 1000),
                'intentos' => $alert->intentos + 1,
            ]);
            $stats['errors']++;
        }
    }
}
