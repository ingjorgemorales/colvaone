<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Migrations\Migration;

/**
 * Cronograma Cierre: la importación desde Excel se quitó de la interfaz, por lo que el
 * permiso "closing.import" deja de ofrecerse en Roles y permisos y se retira de los roles.
 */
return new class extends Migration
{
    private const PERMISSION = 'closing.import';

    public function up(): void
    {
        DB::table('roles')
            ->whereNotNull('permissions')
            ->orderBy('id')
            ->get()
            ->each(function ($role): void {
                $permissions = json_decode($role->permissions, true) ?: [];

                if (! in_array(self::PERMISSION, $permissions, true)) {
                    return;
                }

                DB::table('roles')->where('id', $role->id)->update([
                    'permissions' => json_encode(array_values(array_diff($permissions, [self::PERMISSION]))),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        // No se restaura: la importación ya no está disponible en la interfaz.
    }
};
