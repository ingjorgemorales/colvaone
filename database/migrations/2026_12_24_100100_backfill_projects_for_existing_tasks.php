<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Recover legacy activities created before groups became mandatory.
        DB::table('tasks')->whereNull('project_id')->whereNull('group_id')->get()->groupBy('created_by')->each(function ($tasks, $creatorId) {
            $groupId = DB::table('groups')->insertGetId([
                'name' => 'Actividades existentes - usuario '.$creatorId,
                'status' => 'active', 'created_by' => $creatorId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $taskIds = $tasks->pluck('id');
            $userIds = DB::table('task_assignments')->whereIn('task_id', $taskIds)->pluck('user_id')
                ->merge($tasks->pluck('responsible_user_id')->filter())->push($creatorId)->unique();
            foreach ($userIds as $userId) {
                DB::table('group_user')->insert([
                    'group_id' => $groupId, 'user_id' => $userId,
                    'member_type' => (int) $userId === (int) $creatorId ? 'manager' : 'member',
                    'is_active' => true, 'assigned_by' => $creatorId, 'joined_at' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('tasks')->whereIn('id', $taskIds)->update(['group_id' => $groupId]);
        });

        DB::table('tasks')->whereNull('project_id')->select('group_id')->distinct()->get()->each(function ($row) {
            if (!$row->group_id) return;
            $task = DB::table('tasks')->where('group_id', $row->group_id)->whereNull('project_id')->orderBy('id')->first();
            if (!$task) return;
            $group = DB::table('groups')->where('id', $row->group_id)->first();
            $id = DB::table('projects')->insertGetId([
                'created_by' => $task->created_by,
                'group_id' => $row->group_id,
                'name' => 'Proyecto general - ' . ($group->name ?? 'Grupo'),
                'description' => 'Proyecto creado automaticamente para conservar las tareas existentes.',
                'start_date' => DB::table('tasks')->where('group_id', $row->group_id)->min('start_date'),
                'end_date' => DB::table('tasks')->where('group_id', $row->group_id)->max('end_date'),
                'status' => 'en_progreso',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tasks')->where('group_id', $row->group_id)->whereNull('project_id')->update(['project_id' => $id]);
        });
    }

    public function down(): void
    {
        // Los vinculos se conservan para no perder la relacion de las tareas existentes.
    }
};
