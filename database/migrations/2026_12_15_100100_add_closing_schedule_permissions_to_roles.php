<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ALL = [
        'closing.view_own',
        'closing.view_all',
        'closing.create',
        'closing.edit',
        'closing.status',
        'closing.toggle',
        'closing.export',
        'closing.alerts',
        'closing.settings',
    ];

    private array $permissionsByRole = [
        'admin' => ['financial.view', 'closing.view_all', 'closing.create', 'closing.edit', 'closing.status', 'closing.toggle', 'closing.export', 'closing.alerts', 'closing.settings'],
        'gerente' => ['financial.view', 'closing.view_all', 'closing.create', 'closing.edit', 'closing.status', 'closing.toggle', 'closing.export', 'closing.alerts'],
        'jefe' => ['financial.view', 'closing.view_all', 'closing.status', 'closing.export', 'closing.alerts'],
        'operador' => ['financial.view', 'closing.view_all', 'closing.status'],
        'auditor' => ['financial.view', 'closing.view_all', 'closing.export', 'closing.alerts'],
    ];

    public function up(): void
    {
        foreach ($this->permissionsByRole as $slug => $permissionsToAdd) {
            $role = DB::table('roles')->where('slug', $slug)->first();

            if (! $role || $role->permissions === null) {
                continue;
            }

            $permissions = json_decode($role->permissions, true) ?: [];
            $permissions = array_values(array_unique([...$permissions, ...$permissionsToAdd]));

            DB::table('roles')->where('id', $role->id)->update([
                'permissions' => json_encode($permissions),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('roles')
            ->whereNotNull('permissions')
            ->orderBy('id')
            ->get()
            ->each(function ($role): void {
                $permissions = json_decode($role->permissions, true) ?: [];
                $filtered = array_values(array_diff($permissions, self::ALL));

                if (count($filtered) !== count($permissions)) {
                    DB::table('roles')->where('id', $role->id)->update([
                        'permissions' => json_encode($filtered),
                        'updated_at' => now(),
                    ]);
                }
            });
    }
};
