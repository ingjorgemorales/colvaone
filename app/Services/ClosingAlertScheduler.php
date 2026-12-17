<?php

namespace App\Services;

use App\Models\ClosingActivity;
use App\Models\ClosingAlert;
use App\Models\ClosingDeadline;
use Illuminate\Support\Carbon;

/**
 * Programa (o recalcula) las alertas de cada vencimiento:
 *  - "previa": 5 días calendario antes (ClosingAlert::DAYS_BEFORE).
 *  - "vencimiento": el mismo día.
 *
 * Las alertas están siempre activas y no se configuran desde la interfaz. Se recalculan
 * automáticamente al guardar un vencimiento y al activar/desactivar una actividad o un cronograma.
 * Las alertas ya enviadas nunca se borran ni se reenvían para la misma fecha.
 */
class ClosingAlertScheduler
{
    public function syncDeadline(ClosingDeadline $deadline): void
    {
        $deadline->loadMissing('activity.schedule');
        $date = $deadline->fecha_vencimiento?->copy()->startOfDay();

        $eligible = $deadline->isAlertable()
            && $deadline->activity?->is_active
            && $deadline->activity?->schedule?->is_active;

        // Elimina las alertas pendientes que ya no corresponden (fecha cambiada, N/A, completado, inactivo).
        $deadline->alerts()
            ->scheduled()
            ->when($eligible, fn ($q) => $q->whereDate('fecha_vencimiento', '!=', $date->toDateString()))
            ->delete();

        if (! $eligible) {
            return;
        }

        $today = today();

        if ($date->lt($today)) {
            return;
        }

        $this->schedule($deadline, ClosingAlert::TYPE_DUE, $date, $date);

        $days = ClosingAlert::DAYS_BEFORE;

        if ($days > 0 && $date->gt($today)) {
            // Si la fecha se registró con menos de N días de anticipación, el recordatorio sale en la próxima ejecución.
            $planned = $date->copy()->subDays($days);
            $this->schedule($deadline, ClosingAlert::TYPE_BEFORE, $date, $planned->lt($today) ? $today : $planned);
        } else {
            $deadline->alerts()->scheduled()->where('tipo', ClosingAlert::TYPE_BEFORE)->delete();
        }
    }

    public function syncActivity(ClosingActivity $activity): void
    {
        $activity->loadMissing('schedule');

        foreach ($activity->deadlines()->get() as $deadline) {
            $deadline->setRelation('activity', $activity);
            $this->syncDeadline($deadline);
        }
    }

    /** Recalcula todas las alertas pendientes. */
    public function syncAll(): int
    {
        $count = 0;

        ClosingDeadline::query()
            ->with('activity.schedule')
            ->where(function ($q): void {
                $q->whereDate('fecha_vencimiento', '>=', today()->toDateString())
                    ->orWhereHas('alerts', fn ($a) => $a->scheduled());
            })
            ->chunkById(200, function ($deadlines) use (&$count): void {
                foreach ($deadlines as $deadline) {
                    $this->syncDeadline($deadline);
                    $count++;
                }
            }, 'id_vencimientos_cierre');

        return $count;
    }

    private function schedule(ClosingDeadline $deadline, string $type, Carbon $dueDate, Carbon $sendOn): void
    {
        // Si ya existe una alerta de este tipo para esta fecha (enviada o no), no se crea otra.
        $alert = ClosingAlert::query()
            ->where('id_vencimientos_cierre', $deadline->id_vencimientos_cierre)
            ->where('tipo', $type)
            ->whereDate('fecha_vencimiento', $dueDate->toDateString())
            ->first();

        if (! $alert) {
            ClosingAlert::query()->create([
                'id_vencimientos_cierre' => $deadline->id_vencimientos_cierre,
                'tipo' => $type,
                'fecha_vencimiento' => $dueDate->toDateString(),
                'fecha_programada' => $sendOn->toDateString(),
                'estado' => ClosingAlert::STATUS_SCHEDULED,
            ]);

            return;
        }

        if ($alert->estado === ClosingAlert::STATUS_SCHEDULED && ! $alert->fecha_programada->isSameDay($sendOn)) {
            $alert->update(['fecha_programada' => $sendOn->toDateString()]);
        }
    }
}
