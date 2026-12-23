<?php

namespace App\Services;

use App\Mail\ClosingDeadlineAlertMail;
use App\Models\ClosingAlert;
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

        if (! $dryRun) {
            // Completa las alertas de los vencimientos cercanos (p. ej. "Falta 1 día" de fechas registradas antes de existir esa alerta).
            app(ClosingAlertScheduler::class)->syncUpcoming($today);
        }

        $alerts = ClosingAlert::query()
            ->where(function ($q): void {
                $q->where('estado', ClosingAlert::STATUS_SCHEDULED)
                    ->orWhere(fn ($e) => $e->where('estado', ClosingAlert::STATUS_ERROR)->where('intentos', '<', ClosingAlert::MAX_ATTEMPTS));
            })
            ->whereDate('fecha_programada', '<=', $today->toDateString())
            ->with(array_merge(
                ['deadline.activity.schedule', 'deadline.activity.area', 'deadline.activity.responsibles.user'],
                \App\Models\ClosingActivity::ccEnabled() ? ['deadline.activity.ccUsers'] : []
            ))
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
            // La alerta corresponde a la fecha principal o a la segunda fecha vigente del mes.
            && collect($deadline->dueDates())->contains(fn ($date) => $date->isSameDay($alert->fecha_vencimiento));

        if (! $stillValid) {
            $stats['skipped']++;
            if (! $dryRun) {
                $alert->delete();
            }

            return;
        }

        $dueDate = $alert->fecha_vencimiento->copy()->startOfDay();
        $daysBefore = ClosingAlert::OFFSETS[$alert->tipo] ?? null;
        $sendOn = $daysBefore === null ? null : $dueDate->copy()->subDays($daysBefore);

        // Programada antes de su día (datos anteriores a este ajuste): se corrige y espera su día.
        if ($sendOn && $today->lt($sendOn)) {
            $stats['processed']--;
            if (! $dryRun) {
                $alert->update(['fecha_programada' => $sendOn->toDateString()]);
            }

            return;
        }

        // Cada alerta se envía solo en su día exacto: nunca tarde (ni después del vencimiento).
        if (! $sendOn || $today->gt($sendOn)) {
            $stats['skipped']++;
            if (! $dryRun) {
                $previous = $alert->estado === ClosingAlert::STATUS_ERROR && $alert->mensaje_error ? ' Último error: ' . $alert->mensaje_error : '';
                $alert->update([
                    'estado' => ClosingAlert::STATUS_SKIPPED,
                    'mensaje_error' => mb_substr('No se envió porque ya pasó el día previsto' . ($sendOn ? ' (' . $sendOn->format('d/m/Y') . ')' : '') . '. Esta alerta solo se envía ese día.' . $previous, 0, 1000),
                ]);
            }

            return;
        }

        // Para: responsables. CC: usuarios en copia (sin repetir a quien ya es responsable).
        ['recipients' => $list, 'without_email' => $withoutEmail, 'to' => $to, 'cc' => $cc] = $activity->mailRecipients();
        $recipients = collect($list)->keyBy('email')->all();

        $note = $withoutEmail ? 'Responsables sin correo configurado: ' . implode(', ', $withoutEmail) . '.' : null;

        if (! $recipients) {
            $stats['without_recipients']++;
            if (! $dryRun) {
                $alert->update([
                    'estado' => ClosingAlert::STATUS_NO_RECIPIENTS,
                    'destinatarios' => [],
                    'mensaje_error' => $note ?? 'La actividad no tiene responsables activos ni usuarios en copia con correo.',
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
            $mail = $to ? Mail::to($to) : Mail::cc($cc);
            if ($to && $cc) {
                $mail->cc($cc);
            }
            $mail->send(new ClosingDeadlineAlertMail($deadline, $alert->tipo, $daysLeft, $dueDate));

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
