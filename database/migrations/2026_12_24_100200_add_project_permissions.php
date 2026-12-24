<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PERMISSIONS = [
        'group_tasks.projects.view', 'group_tasks.projects.create', 'group_tasks.projects.update',
        'group_tasks.projects.archive', 'group_tasks.schedule.manage',
    ];

    public function up(): void
    {
        $role = DB::table('roles')->where('slug', 'admin')->first();
        if (!$role || $role->permissions === null) return;
        $permissions = json_decode($role->permissions, true) ?: [];
        DB::table('roles')->where('id', $role->id)->update([
            'permissions' => json_encode(array_values(array_unique([...$permissions, ...self::PERMISSIONS]))),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Preserve permissions explicitly assigned by an administrator.
    }
};
