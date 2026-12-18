<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alerta por correo de un vencimiento. Se programa al guardar la fecha y se envía
 * con el comando diario. La llave (vencimiento, tipo, fecha) impide duplicados.
 */
class ClosingAlert extends BaseModel
{
    public const TYPE_BEFORE = 'previa';
    public const TYPE_DUE = 'vencimiento';

    public const TYPES = [
        self::TYPE_BEFORE => 'Recordatorio previo',
        self::TYPE_DUE => 'Día del vencimiento',
    ];

    public const STATUS_SCHEDULED = 'programada';
    public const STATUS_SENT = 'enviada';
    public const STATUS_ERROR = 'error';
    public const STATUS_NO_RECIPIENTS = 'sin_destinatarios';
    public const STATUS_SKIPPED = 'omitida';

    public const STATUSES = [
        self::STATUS_SCHEDULED => 'Programada',
        self::STATUS_SENT => 'Enviada',
        self::STATUS_ERROR => 'Error',
        self::STATUS_NO_RECIPIENTS => 'Sin destinatarios',
        self::STATUS_SKIPPED => 'Omitida',
    ];

    public const MAX_ATTEMPTS = 3;

    /** Días calendario de anticipación del recordatorio previo (fijo, siempre activo). */
    public const DAYS_BEFORE = 5;

    protected $table = 'alertas_cierre';

    protected $primaryKey = 'id_alertas_cierre';

    protected $fillable = [
        'id_vencimientos_cierre',
        'tipo',
        'fecha_vencimiento',
        'fecha_programada',
        'estado',
        'destinatarios',
        'mensaje_error',
        'intentos',
        'enviado_at',
    ];

    protected function casts(): array
    {
        return [
            'fecha_vencimiento' => 'date',
            'fecha_programada' => 'date',
            'destinatarios' => 'array',
            'intentos' => 'integer',
            'enviado_at' => 'datetime',
        ];
    }

    public function deadline(): BelongsTo
    {
        return $this->belongsTo(ClosingDeadline::class, 'id_vencimientos_cierre');
    }

    public function scopeScheduled(Builder $query): Builder
    {
        return $query->where('estado', self::STATUS_SCHEDULED);
    }

    /**
     * Destinatarios que muestra el historial. Una alerta programada aún no se envía, así que
     * se calculan en vivo con los responsables y correos actuales de la actividad (los mismos
     * que usará el envío). Las demás muestran lo guardado al procesarlas: a quién se envió.
     *
     * @return array{recipients: array<int, array{email:string, responsable:?string, tipo:string}>, without_email: array<int, string>, live: bool}
     */
    public function displayRecipients(): array
    {
        $activity = $this->deadline?->activity;

        if ($this->estado === self::STATUS_SCHEDULED && $activity) {
            return $activity->alertRecipients() + ['live' => true];
        }

        return ['recipients' => array_values($this->destinatarios ?? []), 'without_email' => [], 'live' => false];
    }

    public function recipientEmails(): array
    {
        return collect($this->destinatarios ?? [])->pluck('email')->filter()->values()->all();
    }
}
