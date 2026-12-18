<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Registra en el catálogo de estados las condiciones que calcula el sistema (además de
 * "Vencido", que ya existía) para que su color se pueda configurar desde Ajustes > Estados.
 * Son de tipo "calculado": no se asignan a mano ni cambian la lógica de las alertas.
 */
return new class extends Migration
{
    private const CONDITIONS = [
        ['clave' => 'ind_hoy', 'nombre' => 'Vence hoy', 'color' => '#ea580c', 'orden' => 10],
        ['clave' => 'ind_proximo', 'nombre' => 'Próximo a vencer', 'color' => '#d97706', 'orden' => 11],
        ['clave' => 'ind_sin_fecha', 'nombre' => 'Sin fecha programada', 'color' => '#cbd5e1', 'orden' => 12],
        ['clave' => 'ind_no_aplica', 'nombre' => 'No aplica', 'color' => '#94a3b8', 'orden' => 13],
        ['clave' => 'ind_revision', 'nombre' => 'Requiere revisión', 'color' => '#ca8a04', 'orden' => 14],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::CONDITIONS as $condition) {
            if (DB::table('estados_cierre')->where('clave', $condition['clave'])->exists()) {
                continue;
            }

            DB::table('estados_cierre')->insert($condition + [
                'tipo' => 'calculado',
                'es_sistema' => true,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('estados_cierre')
            ->whereIn('clave', array_column(self::CONDITIONS, 'clave'))
            ->where('tipo', 'calculado')
            ->delete();
    }
};
