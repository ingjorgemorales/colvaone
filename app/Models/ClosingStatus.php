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

    /**
     * Condiciones que calcula el sistema según la fecha y los datos del vencimiento (no se
     * asignan a mano). Clave del indicador => clave en estados_cierre, nombre, color por
     * defecto y cuándo aplica. Su color se configura en Ajustes > Estados.
     */
    public const CONDITIONS = [
        'vencido' => ['clave' => self::OVERDUE, 'nombre' => 'Vencido', 'color' => '#dc2626', 'regla' => 'La fecha ya pasó y el estado sigue abierto.'],
        'hoy' => ['clave' => 'ind_hoy', 'nombre' => 'Vence hoy', 'color' => '#ea580c', 'regla' => 'La fecha es hoy y el estado sigue abierto.'],
        'proximo' => ['clave' => 'ind_proximo', 'nombre' => 'Próximo a vencer', 'color' => '#d97706', 'regla' => 'Vence en los próximos ' . ClosingAlert::DAYS_BEFORE . ' días y el estado sigue abierto.'],
        'sin_fecha' => ['clave' => 'ind_sin_fecha', 'nombre' => 'Sin fecha programada', 'color' => '#cbd5e1', 'regla' => 'El mes no tiene fecha registrada.'],
        'no_aplica' => ['clave' => 'ind_no_aplica', 'nombre' => 'No aplica', 'color' => '#94a3b8', 'regla' => 'El mes está marcado como N/A.'],
        'revision' => ['clave' => 'ind_revision', 'nombre' => 'Requiere revisión', 'color' => '#ca8a04', 'regla' => 'La fecha está marcada para revisión o es una fecha propuesta sin validar.'],
    ];

    /** Indicadores que no se tiñen de fondo (se ven sobre blanco, como hasta ahora). */
    private const PLAIN_BACKGROUND = ['abierto', 'sin_fecha'];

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

    /**
     * Garantiza que cada condición calculada tenga su registro (para guardar su color).
     * Crea solo las que falten, con su color de fábrica; no toca las existentes.
     */
    public static function ensureConditions(): void
    {
        $existing = self::query()->whereIn('clave', array_column(self::CONDITIONS, 'clave'))->pluck('clave')->all();
        $orden = 10;

        foreach (self::CONDITIONS as $condition) {
            if (! in_array($condition['clave'], $existing, true)) {
                self::query()->create([
                    'clave' => $condition['clave'],
                    'nombre' => $condition['nombre'],
                    'color' => $condition['color'],
                    'tipo' => self::TYPE_COMPUTED,
                    'es_sistema' => true,
                    'orden' => $orden,
                    'is_active' => true,
                ]);
            }
            $orden++;
        }

        self::flushCache();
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

    public function isComputed(): bool
    {
        return $this->tipo === self::TYPE_COMPUTED;
    }

    /** Clave del indicador (vencido, hoy, ...) si este registro es una condición calculada. */
    public function conditionKey(): ?string
    {
        foreach (self::CONDITIONS as $key => $condition) {
            if ($condition['clave'] === $this->clave) {
                return $key;
            }
        }

        return null;
    }

    /** Color de una condición calculada (el configurado en Ajustes o el de fábrica). */
    public static function conditionColor(string $indicatorKey): string
    {
        $condition = self::CONDITIONS[$indicatorKey] ?? null;

        if (! $condition) {
            return '#94a3b8';
        }

        return self::safeColor(self::byKey($condition['clave'])?->color, $condition['color']);
    }

    /** Color del indicador de la tabla y de su tarjeta de resumen. */
    public static function indicatorColor(string $indicatorKey, ?self $status = null): string
    {
        return match ($indicatorKey) {
            'abierto' => self::safeColor($status?->color ?? self::byKey(self::PENDING)?->color, '#2563eb'),
            'completado' => self::safeColor($status?->color ?? self::byKey(self::COMPLETED)?->color, '#16a34a'),
            default => self::conditionColor($indicatorKey),
        };
    }

    /** Fondo suave derivado del color (blanco para "Pendiente / en proceso" y "Sin fecha"). */
    public static function indicatorBackground(string $indicatorKey, string $color): string
    {
        return in_array($indicatorKey, self::PLAIN_BACKGROUND, true) ? '#ffffff' : self::tint($color, 0.07);
    }

    /**
     * Variables CSS de cada indicador (--ind / --ind-bg) a partir de los colores de
     * Ajustes > Estados, para la tabla, las tarjetas de resumen y las marcas de revisión.
     */
    public static function indicatorCss(): string
    {
        $css = '';

        foreach (['vencido', 'hoy', 'proximo', 'abierto', 'completado', 'sin_fecha', 'no_aplica', 'revision'] as $key) {
            $color = self::indicatorColor($key);
            $css .= ".ind-{$key} { --ind: {$color}; --ind-bg: " . self::indicatorBackground($key, $color) . "; }\n";
        }

        $review = self::conditionColor('revision');
        $css .= ".flag-review { color: {$review}; }\n";
        $css .= ".cell-month.has-review { background-image: linear-gradient(135deg, {$review}59 0, {$review}59 10px, transparent 10px); }\n";

        return $css;
    }

    /** Color de texto legible sobre fondo claro: los colores muy claros se oscurecen. */
    public static function readableText(string $hex): string
    {
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim(self::safeColor($hex, '#475569'), '#'), 2));

        return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 170 ? '#475569' : self::safeColor($hex, '#475569');
    }

    /** Mezcla el color con blanco (ratio = proporción del color). */
    public static function tint(string $hex, float $ratio): string
    {
        $hex = ltrim(self::safeColor($hex, '#94a3b8'), '#');

        return '#' . collect(str_split($hex, 2))
            ->map(fn (string $c) => str_pad(dechex((int) round(255 - (255 - hexdec($c)) * $ratio)), 2, '0', STR_PAD_LEFT))
            ->implode('');
    }

    /** Solo colores #RRGGBB (se imprimen dentro de estilos). */
    private static function safeColor(?string $color, string $fallback): string
    {
        return is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? mb_strtolower($color) : $fallback;
    }
}
