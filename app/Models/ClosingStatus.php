<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Estado de un vencimiento mensual (Pendiente, En proceso, Completado, Vencido...).
 */
class ClosingStatus extends BaseModel
{
    public const PENDING = 'pendiente';
    public const IN_PROGRESS = 'en_proceso';
    public const COMPLETED = 'completado';
    public const OVERDUE = 'vencido';

    public const TYPE_OPEN = 'abierto';
    public const TYPE_CLOSED = 'cerrado';
    public const TYPE_COMPUTED = 'calculado';

    public const TYPES = [
        self::TYPE_OPEN => 'Abierto (genera alertas)',
        self::TYPE_CLOSED => 'Cerrado (actividad cumplida)',
        self::TYPE_COMPUTED => 'Calculado por el sistema',
    ];

    protected $table = 'estados_cierre';

    protected $primaryKey = 'id_estados_cierre';

    protected $fillable = ['clave', 'nombre', 'color', 'tipo', 'es_sistema', 'orden', 'is_active'];

    private static ?Collection $cache = null;

    protected function casts(): array
    {
        return [
            'es_sistema' => 'boolean',
            'is_active' => 'boolean',
            'orden' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$cache = null);
        static::deleted(fn () => self::$cache = null);
    }

    public function deadlines(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ClosingDeadline::class, 'id_estados_cierre');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Todos los estados, en caché durante la petición. */
    public static function catalog(): Collection
    {
        return self::$cache ??= self::query()->orderBy('orden')->orderBy('id_estados_cierre')->get();
    }

    public static function flushCache(): void
    {
        self::$cache = null;
    }

    public static function byKey(string $key): ?self
    {
        return self::catalog()->firstWhere('clave', $key);
    }

    public static function byId(?int $id): ?self
    {
        return $id ? self::catalog()->firstWhere('id_estados_cierre', $id) : null;
    }

    public static function pendingId(): int
    {
        return (int) self::byKey(self::PENDING)?->id_estados_cierre;
    }

    public static function completedId(): int
    {
        return (int) self::byKey(self::COMPLETED)?->id_estados_cierre;
    }

    /** Estados que el usuario puede asignar a un vencimiento (no los calculados). */
    public static function assignable(): Collection
    {
        return self::catalog()->where('is_active', true)->where('tipo', '!=', self::TYPE_COMPUTED)->values();
    }

    public function isClosed(): bool
    {
        return $this->tipo === self::TYPE_CLOSED;
    }
}
