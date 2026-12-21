<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Campo del formulario de actividades. Los campos esenciales (área, responsable,
 * concepto y meses) no se pueden desactivar para no afectar la importación.
 */
class ClosingField extends BaseModel
{
    public const TYPES = [
        'texto' => 'Texto corto',
        'texto_largo' => 'Texto largo',
        'numero' => 'Número',
        'fecha' => 'Fecha',
        'seleccion' => 'Lista de opciones',
    ];

    protected $table = 'campos_cierre';

    protected $primaryKey = 'id_campos_cierre';

    protected $fillable = ['clave', 'etiqueta', 'tipo', 'opciones', 'obligatorio', 'es_sistema', 'es_esencial', 'mostrar_en_tabla', 'orden', 'is_active'];

    protected function casts(): array
    {
        return [
            'opciones' => 'array',
            'obligatorio' => 'boolean',
            'es_sistema' => 'boolean',
            'es_esencial' => 'boolean',
            'mostrar_en_tabla' => 'boolean',
            'is_active' => 'boolean',
            'orden' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeCustom(Builder $query): Builder
    {
        return $query->where('es_sistema', false);
    }

    /** Campos adicionales activos, en orden. */
    public static function activeCustom(): Collection
    {
        return self::query()->custom()->active()->orderBy('orden')->orderBy('id_campos_cierre')->get();
    }

    public static function system(string $key): ?self
    {
        return self::query()->where('clave', $key)->where('es_sistema', true)->first();
    }

    /** Indica si un campo de sistema opcional (sección, observaciones) está activo. */
    public static function isEnabled(string $key): bool
    {
        return (bool) (self::system($key)?->is_active ?? true);
    }

    /**
     * Indica si un campo de sistema opcional (sección, observaciones) se muestra en la tabla
     * del cronograma: debe estar activo y con "Mostrar en la tabla" marcado.
     */
    public static function showsInTable(string $key): bool
    {
        $field = self::system($key);

        return $field ? ($field->is_active && $field->mostrar_en_tabla) : true;
    }

    public static function isRequired(string $key): bool
    {
        $field = self::system($key);

        return (bool) ($field?->is_active && $field?->obligatorio);
    }

    /** Valida el valor de un campo adicional. Devuelve el mensaje de error o null. */
    public function validateValue(mixed $value): ?string
    {
        $blank = $value === null || (is_string($value) && trim($value) === '');

        if ($blank) {
            return $this->obligatorio ? "El campo \"{$this->etiqueta}\" es obligatorio." : null;
        }

        return match ($this->tipo) {
            'numero' => is_numeric($value) ? null : "El campo \"{$this->etiqueta}\" debe ser un número.",
            'fecha' => strtotime((string) $value) !== false ? null : "El campo \"{$this->etiqueta}\" debe ser una fecha válida.",
            'seleccion' => in_array((string) $value, $this->opciones ?? [], true) ? null : "El valor de \"{$this->etiqueta}\" no está entre las opciones configuradas.",
            default => mb_strlen((string) $value) > 2000 ? "El campo \"{$this->etiqueta}\" no puede superar 2000 caracteres." : null,
        };
    }
}
