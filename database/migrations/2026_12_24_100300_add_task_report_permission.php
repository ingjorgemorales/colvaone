<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $role = DB::table('roles')->where('slug', 'admin')->first();
        if (!$role || $role->permissions === null) return;
        $permissions = json_decode($role->permissions, true) ?: [];
        DB::table('roles')->where('id', $role->id)->update([
            'permissions' => json_encode(array_values(array_unique([...$permissions, 'group_tasks.export']))), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Keep permissions explicitly assigned by administrators.
    }
};
