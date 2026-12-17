<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cronograma Cierre: el permiso "closing.view" se reemplaza por
 * "closing.view_own" (ver actividades propias) y "closing.view_all" (ver todas).
 *
 * Los roles que ya consultaban el cronograma conservan el mismo alcance que tenían
 * (todas las actividades). Desde Roles y permisos se puede cambiar a "propias".
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->replace('closing.view', ['closing.view_all']);
    }

    public function down(): void
    {
        $this->replace('closing.view_all', ['closing.view']);
        $this->replace('closing.view_own', ['closing.view']);
    }

    private function replace(string $old, array $new): void
    {
        DB::table('roles')
            ->whereNotNull('permissions')
            ->orderBy('id')
            ->get()
            ->each(function ($role) use ($old, $new): void {
                $permissions = json_decode($role->permissions, true) ?: [];

                if (! in_array($old, $permissions, true)) {
                    return;
                }

                $permissions = array_values(array_unique([...array_diff($permissions, [$old]), ...$new]));

                DB::table('roles')->where('id', $role->id)->update([
                    'permissions' => json_encode($permissions),
                    'updated_at' => now(),
                ]);
            });
    }
};
