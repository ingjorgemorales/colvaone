<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Área del cronograma de cierre (catálogo parametrizable).
 */
class ClosingArea extends BaseModel
{
    protected $table = 'areas_cierre';

    protected $primaryKey = 'id_areas_cierre';

    protected $fillable = ['nombre', 'nombre_normalizado', 'is_active', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $area): void {
            $area->nombre = ClosingResponsible::clean($area->nombre);
            $area->nombre_normalizado = ClosingResponsible::normalize($area->nombre);
        });
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ClosingActivity::class, 'id_areas_cierre');
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(ClosingAreaAlias::class, 'id_areas_cierre', 'id_areas_cierre')->orderBy('nombre');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Devuelve una función que traduce el nombre de un área (del Excel o del formulario)
     * al nombre vigente: un área existente gana; si no existe, se aplica el alias de un
     * área fusionada o renombrada. Los nombres desconocidos se conservan.
     *
     * @return \Closure(string): string
     */
    public static function nameResolver(): \Closure
    {
        $existing = self::query()->pluck('nombre', 'nombre_normalizado');
        $aliases = ClosingAreaAlias::query()
            ->join('areas_cierre as a', 'a.id_areas_cierre', '=', 'alias_areas_cierre.id_areas_cierre')
            ->pluck('a.nombre', 'alias_areas_cierre.nombre_normalizado');

        return function (string $name) use ($existing, $aliases): string {
            $key = ClosingResponsible::normalize($name);

            return $existing[$key] ?? $aliases[$key] ?? ClosingResponsible::clean($name);
        };
    }

    /** Guarda el nombre anterior como alias para que una reimportación no recree el área. */
    public static function rememberAlias(string $oldName, self $area, ?int $userId = null): void
    {
        $key = ClosingResponsible::normalize($oldName);

        if ($key === '' || $key === $area->nombre_normalizado) {
            return;
        }

        ClosingAreaAlias::query()->updateOrCreate(
            ['nombre_normalizado' => $key],
            ['nombre' => $oldName, 'id_areas_cierre' => $area->id_areas_cierre, 'created_by' => $userId]
        );
    }

    public static function findOrCreateByName(string $name, ?int $userId = null): self
    {
        $name = ClosingResponsible::clean($name);

        return self::query()->firstOrCreate(
            ['nombre_normalizado' => ClosingResponsible::normalize($name)],
            ['nombre' => $name, 'is_active' => true, 'created_by' => $userId, 'updated_by' => $userId]
        );
    }
}
