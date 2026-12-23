<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alerta por correo de un vencimiento. Se programa al guardar la fecha y se envía
 * con el comando diario. La llave (vencimiento, tipo, fecha) impide duplicados.
 *
 * Hay tres alertas por vencimiento y cada una sale solo en su día exacto:
 * faltan 5 días, falta 1 día y vence hoy. Nunca antes, nunca después.
 */
class ClosingAlert extends BaseModel
{
    public const TYPE_BEFORE = 'previa';
    public const TYPE_DAY_BEFORE = 'previa_1';
    public const TYPE_DUE = 'vencimiento';

    /** Días calendario de anticipación del primer recordatorio (fijo, siempre activo). */
    public const DAYS_BEFORE = 5;

    public const TYPES = [
        self::TYPE_BEFORE => 'Faltan ' . self::DAYS_BEFORE . ' días',
        self::TYPE_DAY_BEFORE => 'Falta 1 día',
        self::TYPE_DUE => 'Vence hoy',
    ];

    /** Días antes del vencimiento en que se envía cada alerta (solo ese día). */
    public const OFFSETS = [
        self::TYPE_BEFORE => self::DAYS_BEFORE,
        self::TYPE_DAY_BEFORE => 1,
        self::TYPE_DUE => 0,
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
