<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('status', 20)->default('planificado')->change();
            $table->string('status_before_pause', 20)->nullable();
        });
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('status_before_pause', 20)->nullable();
        });

        $role = DB::table('roles')->where('slug', 'admin')->first();
        if ($role && $role->permissions !== null) {
            $permissions = json_decode($role->permissions, true) ?: [];
            DB::table('roles')->where('id', $role->id)->update([
                'permissions' => json_encode(array_values(array_unique([...$permissions, 'group_tasks.projects.toggle']))),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('tasks')->where('status', 'inactiva')->update(['status' => DB::raw("COALESCE(status_before_pause, 'asignada')")]);
        DB::table('projects')->where('status', 'inactivo')->update(['status' => DB::raw("COALESCE(status_before_pause, 'planificado')")]);
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('status_before_pause'));
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('status_before_pause');
            $table->enum('status', ['planificado', 'en_progreso', 'finalizado', 'cancelado', 'archivado'])->default('planificado')->change();
        });
    }
};
