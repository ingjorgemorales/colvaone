<?php

namespace App\Services;

use App\Models\ClosingActivity;
use App\Models\ClosingAlert;
use App\Models\ClosingDeadline;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Programa (o recalcula) las alertas de cada vencimiento (ClosingAlert::OFFSETS):
 *  - "previa": exactamente 5 días calendario antes.
 *  - "previa_1": exactamente 1 día antes.
 *  - "vencimiento": el mismo día.
 * Si el día de una alerta ya pasó cuando se registra la fecha, esa alerta no se programa
 * (no se envía tarde, p. ej. a 3 días del vencimiento).
 *
 * Las alertas están siempre activas y no se configuran desde la interfaz. Se recalculan
 * automáticamente al guardar un vencimiento y al activar/desactivar una actividad o un cronograma.
 * Las alertas ya enviadas nunca se borran ni se reenvían para la misma fecha.
 */
class ClosingAlertScheduler
{
    public function syncDeadline(ClosingDeadline $deadline, ?CarbonInterface $today = null): void
    {
        $deadline->loadMissing('activity.schedule');
        // Fecha principal y segunda fecha (si existe): cada una con sus propias alertas.
        $dates = $deadline->dueDates();

        $eligible = $deadline->isAlertable()
            && $deadline->activity?->is_active
            && $deadline->activity?->schedule?->is_active;

        // Elimina las alertas pendientes que ya no corresponden (fecha cambiada o quitada, N/A, completado, inactivo).
        $deadline->alerts()
            ->scheduled()
            ->when($eligible, fn ($q) => $q->whereNotIn(
                \Illuminate\Support\Facades\DB::raw('DATE(fecha_vencimiento)'),
                array_map(fn (Carbon $d) => $d->toDateString(), $dates)
            ))
            ->delete();

        if (! $eligible) {
            return;
        }

        $today = Carbon::instance(($today ?? today())->toDateTime())->startOfDay();

        foreach ($dates as $date) {
            if ($date->lt($today)) {
                continue;
            }

            foreach (ClosingAlert::OFFSETS as $type => $daysBefore) {
                $sendOn = $date->copy()->subDays($daysBefore);

                // Solo se programa si su día exacto aún no pasó. Las pendientes cuyo día ya pasó
                // las marca como omitidas el envío diario (no se envían tarde).
                if ($sendOn->gte($today)) {
                    $this->schedule($deadline, $type, $date, $sendOn);
                }
            }
        }
    }

    /** Programa las alertas que falten a los vencimientos de los próximos días (p. ej. "Falta 1 día" en fechas ya registradas). */
    public function syncUpcoming(CarbonInterface $today): int
    {
        $today = Carbon::instance($today->toDateTime())->startOfDay();
        $count = 0;

        ClosingDeadline::query()
            ->with('activity.schedule')
            ->where(function ($q) use ($today): void {
                $from = $today->toDateString();
                $to = $today->copy()->addDays(max(ClosingAlert::OFFSETS))->toDateString();
                $q->where(fn ($a) => $a->whereDate('fecha_vencimiento', '>=', $from)->whereDate('fecha_vencimiento', '<=', $to));

                if (ClosingDeadline::secondDateEnabled()) {
                    $q->orWhere(fn ($b) => $b->whereDate('fecha_vencimiento_2', '>=', $from)->whereDate('fecha_vencimiento_2', '<=', $to));
                }
            })
            ->chunkById(200, function ($deadlines) use ($today, &$count): void {
                foreach ($deadlines as $deadline) {
                    $this->syncDeadline($deadline, $today);
                    $count++;
                }
            }, 'id_vencimientos_cierre');

        return $count;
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
                    ->when(ClosingDeadline::secondDateEnabled(), fn ($s) => $s->orWhereDate('fecha_vencimiento_2', '>=', today()->toDateString()))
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
