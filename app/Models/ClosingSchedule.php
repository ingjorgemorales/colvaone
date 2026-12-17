<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Cronograma de cierre de un año (equivale a la hoja "CRONOGRAMA {año}").
 */
class ClosingSchedule extends BaseModel
{
    protected $table = 'cronogramas_cierre';

    protected $primaryKey = 'id_cronogramas_cierre';

    protected $fillable = ['anio', 'nombre', 'observaciones', 'is_active', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ClosingActivity::class, 'id_cronogramas_cierre');
    }

    public function deadlines(): HasManyThrough
    {
        return $this->hasManyThrough(
            ClosingDeadline::class,
            ClosingActivity::class,
            'id_cronogramas_cierre',
            'id_actividades_cierre',
            'id_cronogramas_cierre',
            'id_actividades_cierre'
        );
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function forYear(int $year, ?int $userId = null): self
    {
        return self::query()->firstOrCreate(['anio' => $year], [
            'nombre' => "CRONOGRAMA {$year}",
            'is_active' => true,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
    }
}
