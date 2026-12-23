<?php

namespace App\Models;

use App\Services\ClosingAlertScheduler;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Vencimiento de una actividad para un período contable (mes de la columna).
 *
 * El mes es el período; la fecha de vencimiento puede caer en otro mes o año y
 * nunca se ajusta automáticamente. Las fechas sospechosas solo se marcan para revisión.
 */
class ClosingDeadline extends BaseModel
{
    public const MONTHS = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
    ];

    public const WEEKDAYS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

    /** Indicadores visuales (estado que ve el usuario en la tabla). */
    public const INDICATORS = [
        'vencido' => 'Vencido',
        'hoy' => 'Vence hoy',
        'proximo' => 'Próximo a vencer',
        'abierto' => 'Pendiente / en proceso',
        'completado' => 'Completado',
        'sin_fecha' => 'Sin fecha programada',
        'no_aplica' => 'No aplica',
    ];

    protected $table = 'vencimientos_cierre';

    protected $primaryKey = 'id_vencimientos_cierre';

    protected $fillable = [
        'id_actividades_cierre',
        'mes',
        'fecha_vencimiento',
        'fecha_vencimiento_2',
        'no_aplica',
        'id_estados_cierre',
        'es_calculada',
        'formula_origen',
        'observaciones',
        'requiere_revision',
        'nota_revision',
        'es_propuesta',
        'fecha_cumplimiento',
        'completado_por',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'mes' => 'integer',
            'fecha_vencimiento' => 'date',
            'fecha_vencimiento_2' => 'date',
            'no_aplica' => 'boolean',
            'es_calculada' => 'boolean',
            'requiere_revision' => 'boolean',
            'es_propuesta' => 'boolean',
            'fecha_cumplimiento' => 'datetime',
        ];
    }

    private static ?bool $secondDateColumn = null;

    protected static function booted(): void
    {
        static::creating(function (self $deadline): void {
            $deadline->id_estados_cierre ??= ClosingStatus::pendingId();
        });

        // Segunda fecha: solo con fecha principal; si es igual a la principal se descarta (sin alertas duplicadas).
        static::saving(function (self $deadline): void {
            if (! self::secondDateEnabled()) {
                return;
            }

            $second = $deadline->fecha_vencimiento_2;

            if ($deadline->no_aplica) {
                $deadline->fecha_vencimiento_2 = null;
            } elseif (! $deadline->fecha_vencimiento && $second) {
                // Solo se diligenció la segunda: pasa a ser la principal.
                $deadline->fecha_vencimiento = $second;
                $deadline->fecha_vencimiento_2 = null;
            } elseif ($second && $deadline->fecha_vencimiento->isSameDay($second)) {
                $deadline->fecha_vencimiento_2 = null;
            }
        });

        // Cada cambio de fecha, estado o "no aplica" recalcula las alertas pendientes.
        static::saved(function (self $deadline): void {
            if ($deadline->wasRecentlyCreated || $deadline->wasChanged(['fecha_vencimiento', 'fecha_vencimiento_2', 'no_aplica', 'id_estados_cierre', 'es_propuesta'])) {
                app(ClosingAlertScheduler::class)->syncDeadline($deadline);
            }
        });
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(ClosingActivity::class, 'id_actividades_cierre');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(ClosingStatus::class, 'id_estados_cierre');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completado_por');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(ClosingAlert::class, 'id_vencimientos_cierre');
    }

    /** Vencimientos con fecha, que aplican y cuyo estado sigue abierto. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('vencimientos_cierre.no_aplica', false)
            ->whereNotNull('vencimientos_cierre.fecha_vencimiento')
            ->whereIn('vencimientos_cierre.id_estados_cierre', ClosingStatus::catalog()->where('tipo', '!=', ClosingStatus::TYPE_CLOSED)->pluck('id_estados_cierre')->all());
    }

    public function currentStatus(): ?ClosingStatus
    {
        return ClosingStatus::byId($this->id_estados_cierre);
    }

    public function isClosed(): bool
    {
        return (bool) $this->currentStatus()?->isClosed();
    }

    /** La columna de la segunda fecha existe (evita errores si la migración aún no se ha ejecutado). */
    public static function secondDateEnabled(): bool
    {
        return self::$secondDateColumn ??= Schema::hasColumn('vencimientos_cierre', 'fecha_vencimiento_2');
    }

    /**
     * Fechas de vencimiento del mes: la principal y, si existe, la segunda (distinta), en orden.
     *
     * @return array<int, Carbon>
     */
    public function dueDates(): array
    {
        $dates = [];

        foreach ([$this->fecha_vencimiento, $this->fecha_vencimiento_2] as $date) {
            if ($date && ! collect($dates)->contains(fn (Carbon $d) => $d->isSameDay($date))) {
                $dates[] = $date->copy()->startOfDay();
            }
        }

        usort($dates, fn (Carbon $a, Carbon $b) => $a <=> $b);

        return $dates;
    }

    /** Indica si este vencimiento debe generar alertas por correo. */
    public function isAlertable(): bool
    {
        return ! $this->no_aplica
            && $this->fecha_vencimiento !== null
            && ! $this->es_propuesta
            && ! $this->isClosed();
    }

    /**
     * Estado que se muestra en la tabla. "No aplica", "Sin fecha", "Vencido", "Vence hoy" y
     * "Próximo a vencer" los calcula el sistema; "Pendiente / en proceso" y "Completado"
     * muestran el estado asignado. El color sale de Ajustes > Estados.
     *
     * @return array{key:string, label:string, color:string, background:string, status:?string, status_key:?string}
     */
    public function indicator(?CarbonInterface $today = null, int $daysAhead = 5): array
    {
        $status = $this->currentStatus();
        $result = fn (string $key, string $label, ?ClosingStatus $colorFrom = null): array => [
            'key' => $key,
            'label' => $label,
            'color' => $color = ClosingStatus::indicatorColor($key, $colorFrom),
            'background' => ClosingStatus::indicatorBackground($key, $color),
            'status' => $status?->nombre,
            'status_key' => $status?->clave,
            'status_color' => $status ? ClosingStatus::indicatorColor($status->isClosed() ? 'completado' : 'abierto', $status) : null,
        ];

        if ($this->no_aplica) {
            return ['status' => null, 'status_key' => null] + $result('no_aplica', 'No aplica');
        }

        if (! $this->fecha_vencimiento) {
            return $result('sin_fecha', 'Sin fecha programada');
        }

        if ($status?->isClosed()) {
            return $result('completado', $status->nombre, $status);
        }

        $today = Carbon::instance(($today ?? today())->toDateTime())->startOfDay();
        // Con dos fechas manda la próxima pendiente; si ambas pasaron, está vencido.
        $date = collect($this->dueDates())->first(fn (Carbon $d) => $d->gte($today)) ?? $this->fecha_vencimiento->copy()->startOfDay();

        if ($date->lt($today)) {
            return $result('vencido', ClosingStatus::byKey(ClosingStatus::OVERDUE)?->nombre ?? 'Vencido');
        }

        if ($date->eq($today)) {
            return $result('hoy', 'Vence hoy');
        }

        if ($date->lte($today->copy()->addDays($daysAhead))) {
            return $result('proximo', 'Próximo a vencer');
        }

        return $result('abierto', $status?->nombre ?? 'Pendiente', $status);
    }

    public function monthName(): string
    {
        return self::MONTHS[$this->mes] ?? (string) $this->mes;
    }

    /** "viernes, 23 de enero de 2026" sin depender del locale del servidor. */
    public static function spanishDate(?CarbonInterface $date, bool $withWeekday = true): string
    {
        if (! $date) {
            return '';
        }

        $text = $date->day . ' de ' . mb_strtolower(self::MONTHS[$date->month]) . ' de ' . $date->year;

        return $withWeekday ? self::WEEKDAYS[$date->dayOfWeek] . ', ' . $text : $text;
    }

    /** Meses de diferencia entre la fecha y el período (0 = mismo mes, 1 = mes siguiente). */
    public static function monthsFromPeriod(CarbonInterface $date, int $month, int $year): int
    {
        return ($date->year * 12 + $date->month) - ($year * 12 + $month);
    }

    /**
     * Una fecha requiere revisión si es anterior al período de su columna o posterior
     * al mes siguiente. Vencer en el mes siguiente al período es lo habitual en un cierre.
     */
    public static function isOutsidePeriod(?CarbonInterface $date, int $month, int $year): bool
    {
        if (! $date) {
            return false;
        }

        $diff = self::monthsFromPeriod($date, $month, $year);

        return $diff < 0 || $diff > 1;
    }

    public static function periodNote(CarbonInterface $date, int $month, int $year): string
    {
        $period = (self::MONTHS[$month] ?? $month) . ' ' . $year;
        $diff = self::monthsFromPeriod($date, $month, $year);
        $formatted = $date->format('d/m/Y');

        if ($diff < 0 && $date->year < $year + ($month === 12 ? 1 : 0)) {
            return "La fecha {$formatted} es anterior al período {$period}. Posiblemente corresponde al año " . ($date->year + 1) . '.';
        }

        if ($diff < 0) {
            return "La fecha {$formatted} es anterior al período {$period}. Verifique el mes.";
        }

        return "La fecha {$formatted} está más de un mes después del período {$period}. Verifique el mes o el año.";
    }
}
