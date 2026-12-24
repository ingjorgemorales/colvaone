<?php

namespace Database\Seeders;

use App\Models\DataPolicy;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        DataPolicy::query()->updateOrCreate(
            ['version' => '2026.07'],
            [
                'published_at' => '2026-07-31',
                'is_active' => true,
                'content' => 'La organizacion tratara los datos personales de los usuarios internos para autenticacion, autorizacion, trazabilidad, seguridad, notificaciones y gestion administrativa. El acceso esta limitado a personal autorizado y toda actividad sensible podra ser auditada.',
            ],
        );

        $roles = [
            ['name' => 'Super Administrador', 'slug' => 'superadmin', 'description' => 'Control total del sistema', 'permissions' => null],
            ['name' => 'Administrador', 'slug' => 'admin', 'description' => 'Administracion general del sistema', 'permissions' => ['dashboard.view', 'users.view', 'users.create', 'users.edit', 'users.toggle', 'roles.view', 'roles.create', 'roles.edit', 'roles.toggle', 'audit.view', 'settings.view', 'settings.edit', 'ai_chat.view', 'ai_chat.clear_own', 'ai_chat.configure', 'groups.view', 'groups.view_all', 'groups.create', 'groups.update', 'groups.disable', 'groups.manage_members', 'groups.assign_manager', 'committees.view', 'committees.view_all', 'committees.create', 'committees.edit', 'committees.toggle', 'applications.view', 'applications.create', 'applications.edit', 'applications.toggle', 'indicators.view', 'indicators.view_all', 'indicators.category_i', 'indicators.category_ii', 'indicators.category_iii', 'indicators.category_iv', 'indicators.create', 'indicators.edit', 'indicators.toggle', 'indicators.results', 'indicators.settings', 'financial.view', 'closing.view_all', 'closing.create', 'closing.edit', 'closing.status', 'closing.toggle', 'closing.export', 'closing.alerts', 'closing.settings', 'reciprocals.view', 'reciprocals.create', 'reciprocals.edit', 'reciprocals.delete', 'reciprocals.export', 'reciprocals.import', 'group_tasks.view', 'group_tasks.view_group', 'group_tasks.view_all', 'group_tasks.create', 'group_tasks.assign', 'group_tasks.reassign', 'group_tasks.update', 'group_tasks.update_progress', 'group_tasks.manage_progress', 'group_tasks.comment', 'group_tasks.complete', 'group_tasks.cancel', 'group_tasks.archive']],
            ['name' => 'Gerente', 'slug' => 'gerente', 'description' => 'Gestion y supervision', 'permissions' => ['dashboard.view', 'users.view', 'users.create', 'users.edit', 'audit.view', 'indicators.view', 'indicators.category_i', 'indicators.category_ii', 'indicators.category_iii', 'indicators.category_iv', 'indicators.create', 'indicators.edit', 'indicators.toggle', 'indicators.results', 'budgets.view', 'budgets.create', 'budgets.edit', 'financial.view', 'closing.view_all', 'closing.create', 'closing.edit', 'closing.status', 'closing.toggle', 'closing.export', 'closing.alerts', 'reciprocals.view', 'reciprocals.create', 'reciprocals.edit', 'reciprocals.export', 'reciprocals.import', 'groups.view', 'groups.create', 'groups.update', 'groups.manage_members', 'committees.view', 'committees.create', 'committees.edit', 'committees.toggle', 'applications.view', 'applications.create', 'applications.edit', 'applications.toggle', 'group_tasks.view', 'group_tasks.view_group', 'group_tasks.create', 'group_tasks.assign', 'group_tasks.reassign', 'group_tasks.update', 'group_tasks.update_progress', 'group_tasks.comment', 'group_tasks.complete', 'group_tasks.cancel']],
            ['name' => 'Jefe', 'slug' => 'jefe', 'description' => 'Gestion de equipo', 'permissions' => ['dashboard.view', 'users.view', 'users.create', 'audit.view', 'groups.view', 'groups.create', 'committees.view', 'committees.create', 'committees.edit', 'applications.view', 'applications.create', 'applications.edit', 'indicators.view', 'indicators.category_i', 'indicators.category_ii', 'indicators.category_iii', 'indicators.category_iv', 'indicators.create', 'indicators.edit', 'indicators.results', 'financial.view', 'closing.view_all', 'closing.status', 'closing.export', 'closing.alerts', 'reciprocals.view', 'reciprocals.create', 'reciprocals.edit', 'reciprocals.export', 'group_tasks.view', 'group_tasks.view_group', 'group_tasks.create', 'group_tasks.assign', 'group_tasks.update', 'group_tasks.update_progress', 'group_tasks.comment', 'group_tasks.complete']],
            ['name' => 'Operador', 'slug' => 'operador', 'description' => 'Operaciones diarias', 'permissions' => ['dashboard.view', 'groups.view', 'committees.view', 'applications.view', 'indicators.view', 'indicators.category_i', 'indicators.category_ii', 'indicators.category_iii', 'indicators.category_iv', 'indicators.results', 'financial.view', 'closing.view_all', 'closing.status', 'reciprocals.view', 'reciprocals.create', 'group_tasks.view', 'group_tasks.create', 'group_tasks.update', 'group_tasks.update_progress', 'group_tasks.comment', 'group_tasks.complete', 'group_tasks.cancel', 'savings.view', 'savings.create', 'savings.edit']],
            ['name' => 'Auditor', 'slug' => 'auditor', 'description' => 'Auditoria y reportes', 'permissions' => ['dashboard.view', 'audit.view', 'indicators.view', 'indicators.category_i', 'indicators.category_ii', 'indicators.category_iii', 'indicators.category_iv', 'financial.view', 'closing.view_all', 'closing.export', 'closing.alerts', 'reciprocals.view', 'reciprocals.export', 'users.view', 'applications.view']],
        ];

        foreach ($roles as $role) {
            if ($role['slug'] === 'admin') {
                $role['permissions'] = array_merge($role['permissions'], [
                    'group_tasks.projects.view', 'group_tasks.projects.create', 'group_tasks.projects.update',
                    'group_tasks.projects.archive', 'group_tasks.projects.toggle', 'group_tasks.schedule.manage',
                    'group_tasks.export',
                ]);
            }
            Role::query()->updateOrCreate(
                ['name' => $role['name']],
                $role
            );
        }

        if (User::withTrashed()->where('email', 'admin@crm.test')->exists()) {
            User::withTrashed()->where('email', 'admin@crm.test')->first()->update([
                'name' => 'Administrador',
                'last_name' => 'Principal',
                'email_verified_at' => now(),
                'password' => Hash::make('TempPass!2026'),
                'is_active' => true,
                'must_change_password' => true,
                'role' => 'admin',
                'position' => 'Superadministrador',
                'area' => 'Administracion',
                'department' => 'Tecnologia',
            ]);
        } else {
            User::create([
                'email' => 'admin@crm.test',
                'name' => 'Administrador',
                'last_name' => 'Principal',
                'email_verified_at' => now(),
                'password' => Hash::make('TempPass!2026'),
                'is_active' => true,
                'must_change_password' => true,
                'role' => 'admin',
                'position' => 'Superadministrador',
                'area' => 'Administracion',
                'department' => 'Tecnologia',
            ]);
        }
    }
}
