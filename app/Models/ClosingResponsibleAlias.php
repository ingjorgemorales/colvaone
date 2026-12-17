<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nombre anterior de un responsable fusionado o reemplazado. Un mismo nombre puede
 * apuntar a varios responsables (p. ej. "Erica Paez Katherin Baron" → dos personas).
 */
class ClosingResponsibleAlias extends BaseModel
{
    protected $table = 'alias_responsables_cierre';

    protected $primaryKey = 'id_alias_responsables_cierre';

    protected $fillable = ['id_responsables_cierre', 'nombre', 'nombre_normalizado', 'created_by'];

    protected static function booted(): void
    {
        static::saving(function (self $alias): void {
            $alias->nombre = ClosingResponsible::clean($alias->nombre);
            $alias->nombre_normalizado = ClosingResponsible::normalize($alias->nombre);
        });
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(ClosingResponsible::class, 'id_responsables_cierre', 'id_responsables_cierre');
    }
}
