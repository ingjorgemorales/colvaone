<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nombre anterior de un área fusionada o renombrada; apunta al área vigente.
 */
class ClosingAreaAlias extends BaseModel
{
    protected $table = 'alias_areas_cierre';

    protected $primaryKey = 'id_alias_areas_cierre';

    protected $fillable = ['id_areas_cierre', 'nombre', 'nombre_normalizado', 'created_by'];

    protected static function booted(): void
    {
        static::saving(function (self $alias): void {
            $alias->nombre = ClosingResponsible::clean($alias->nombre);
            $alias->nombre_normalizado = ClosingResponsible::normalize($alias->nombre);
        });
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(ClosingArea::class, 'id_areas_cierre', 'id_areas_cierre');
    }
}
