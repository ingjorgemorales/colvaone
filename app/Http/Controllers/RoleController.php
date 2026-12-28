<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Services\AuthEventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RoleController extends Controller
{
    public function index(): View
    {
        $roles = Role::withCount('users')->latest()->paginate(15);
        return view('roles.index', compact('roles'));
    }

    public function create(): View
    {
        $permissions = self::permissions();
        return view('roles.create', compact('permissions'));
    }

    public function store(Request $request, AuthEventService $events): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:roles,name'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
        ]);

        $role = Role::create([
            'name' => $request->input('name'),
            'slug' => \Illuminate\Support\Str::slug($request->input('name')),
            'description' => $request->input('description'),
            'permissions' => $request->input('permissions', []),
        ]);

        $events->record($request, 'role_created', true, $request->user(), null, "Rol {$role->name} creado");

        return redirect()->route('roles.index')->with('success', 'Rol creado correctamente.');
    }

    public function edit(Role $role): View
    {
        $permissions = self::permissions();
        return view('roles.edit', compact('role', 'permissions'));
    }

    public function update(Request $request, Role $role, AuthEventService $events): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:roles,name,' . $role->id],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array'],
        ]);

        $role->update([
            'name' => $request->input('name'),
            'description' => $request->input('description'),
            'permissions' => $request->input('permissions', []),
        ]);

        $events->record($request, 'role_updated', true, $request->user(), null, "Rol {$role->name} actualizado");

        return redirect()->route('roles.index')->with('success', 'Rol actualizado correctamente.');
    }

    public function toggle(Role $role, Request $request, AuthEventService $events): RedirectResponse
    {
        if ($role->slug === 'superadmin') {
            return redirect()->route('roles.index')->with('error', 'No se puede desactivar el rol Super Administrador.');
        }

        $role->update(['is_active' => !$role->is_active]);

        $status = $role->is_active ? 'activado' : 'desactivado';
        $events->record($request, 'role_toggled', true, $request->user(), null, "Rol {$role->name} {$status}");

        return redirect()->route('roles.index')->with('success', "Rol {$status} correctamente.");
    }

    public function destroy(Role $role, Request $request, AuthEventService $events): RedirectResponse
    {
        if ($role->slug === 'superadmin') {
            return redirect()->route('roles.index')->with('error', 'No se puede eliminar el rol Super Administrador.');
        }

        $events->record($request, 'role_deleted', true, $request->user(), null, "Rol {$role->name} eliminado");
        $role->delete();

        return redirect()->route('roles.index')->with('success', 'Rol eliminado.');
    }

    public static function permissions(): array
    {
        return [
            'dashboard' => [
                'name' => 'Dashboard',
                'items' => [
                    'dashboard.view' => 'Ver dashboard',
                ],
            ],
            'users' => [
                'name' => 'Usuarios',
                'items' => [
                    'users.view' => 'Ver usuarios',
                    'users.create' => 'Crear usuarios',
                    'users.edit' => 'Editar usuarios',
                    'users.toggle' => 'Activar/Desactivar usuarios',
                ],
            ],
            'roles' => [
                'name' => 'Roles y permisos',
                'items' => [
                    'roles.view' => 'Ver roles',
                    'roles.create' => 'Crear roles',
                    'roles.edit' => 'Editar roles',
                    'roles.toggle' => 'Activar/Desactivar roles',
                ],
            ],
            'audit' => [
                'name' => 'Auditoria',
                'items' => [
                    'audit.view' => 'Ver auditoria',
                ],
            ],
            'budgets' => [
                'name' => 'Presupuesto',
                'items' => [
                    'budgets.view' => 'Ver presupuesto',
                    'budgets.create' => 'Crear presupuesto',
                    'budgets.edit' => 'Editar presupuesto',
                    'budgets.toggle' => 'Activar/Desactivar presupuesto',
                ],
            ],
            'financial' => [
                'name' => 'Financiera - Operaciones Recíprocas',
                'items' => [
                    'financial.view' => 'Ver módulo Financiera',
                    'reciprocals.view' => 'Ver operaciones recíprocas',
                    'reciprocals.create' => 'Crear operación recíproca',
                    'reciprocals.edit' => 'Editar operación recíproca',
                    'reciprocals.toggle' => 'Activar/Desactivar operación recíproca',
                    'reciprocals.export' => 'Exportar operaciones recíprocas',
                    'reciprocals.import' => 'Importar operaciones recíprocas',
                ],
            ],
            'financial_closing' => [
                'name' => 'Financiera - Cronograma Cierre',
                'items' => [
                    'closing.view_own' => 'Ver actividades propias (solo aquellas en las que es responsable)',
                    'closing.view_all' => 'Ver todas las actividades (sin importar el responsable)',
                    'closing.create' => 'Crear actividades del cronograma',
                    'closing.edit' => 'Editar actividades y fechas (incluye edición directa en la tabla)',
                    'closing.status' => 'Actualizar el estado de los vencimientos (pendiente, en proceso, completado)',
                    'closing.toggle' => 'Activar/Desactivar actividades del cronograma',
                    'closing.export' => 'Exportar cronograma a Excel',
                    'closing.alerts' => 'Consultar el historial de alertas',
                    'closing.settings' => 'Administrar ajustes del cronograma (años, áreas, responsables, campos y estados)',
                ],
            ],
            'indicators' => [
                'name' => 'Indicadores',
                'items' => [
                    'indicators.view' => 'Ver mis indicadores',
                    'indicators.view_all' => 'Ver todos los indicadores',
                    'indicators.category_i' => 'Ver Indicador SGC I',
                    'indicators.category_ii' => 'Ver Indicador BSC II',
                    'indicators.category_iii' => 'Ver Indicador CX III',
                    'indicators.category_iv' => 'Ver Indicador Bono IV',
                    'indicators.create' => 'Crear indicadores',
                    'indicators.edit' => 'Editar ficha tecnica',
                    'indicators.toggle' => 'Activar/Desactivar indicadores',
                    'indicators.results' => 'Registrar resultados',
                    'indicators.results_edit' => 'Editar resultados registrados',
                    'indicators.results_toggle' => 'Activar/Desactivar resultados',
                    'indicators.settings' => 'Ajustes: procesos, subprocesos, perspectivas BSC y objetivos de calidad',
                ],
            ],
            'savings' => [
                'name' => 'Ahorros',
                'items' => [
                    'savings.view' => 'Ver ahorros',
                    'savings.create' => 'Crear ahorros',
                    'savings.edit' => 'Editar ahorros',
                    'savings.toggle' => 'Activar/Desactivar ahorros',
                ],
            ],
            'applications' => [
                'name' => 'Aplicativos',
                'items' => [
                    'applications.view' => 'Ver aplicativos',
                    'applications.create' => 'Crear aplicativos',
                    'applications.edit' => 'Editar aplicativos',
                    'applications.toggle' => 'Activar/Desactivar aplicativos',
                ],
            ],
            'contracts' => [
                'name' => 'Contratos',
                'items' => [
                    'contracts.view' => 'Ver contratos',
                    'contracts.create' => 'Crear contratos',
                    'contracts.edit' => 'Editar contratos',
                    'contracts.toggle' => 'Activar/Desactivar contratos',
                ],
            ],
            'committees' => [
                'name' => 'Comites',
                'items' => [
                    'committees.view' => 'Ver comites propios',
                    'committees.view_all' => 'Ver todos los comites',
                    'committees.create' => 'Crear comites',
                    'committees.edit' => 'Editar comites',
                    'committees.toggle' => 'Activar/Desactivar comites',
                ],
            ],
            'settings' => [
                'name' => 'Configuracion',
                'items' => [
                    'settings.view' => 'Ver configuracion',
                    'settings.edit' => 'Editar configuracion',
                ],
            ],
            'ai_chat' => [
                'name' => 'Chat IA',
                'items' => [
                    'ai_chat.view' => 'Ver chat IA',
                    'ai_chat.clear_own' => 'Limpiar historial propio',
                    'ai_chat.configure' => 'Configurar chat IA',
                ],
            ],
            'groups' => [
                'name' => 'Grupos de trabajo',
                'items' => [
                    'groups.view' => 'Ver mis grupos',
                    'groups.view_all' => 'Ver todos los grupos',
                    'groups.create' => 'Crear grupos',
                    'groups.update' => 'Editar grupos',
                    'groups.disable' => 'Activar/Desactivar grupos',
                    'groups.manage_members' => 'Gestionar integrantes',
                    'groups.assign_manager' => 'Asignar gerentes',
                ],
            ],
            'incidents' => [
                'name' => 'Gestión de incidentes',
                'items' => [
                    'incidents.view' => 'Ver solo los incidentes que he generado',
                    'incidents.view_all' => 'Ver todos los incidentes',
                    'incidents.create' => 'Crear incidentes',
                    'incidents.edit' => 'Editar incidentes',
                    'incidents.toggle' => 'Inactivar / reactivar incidentes',
                    'incidents.archive' => 'Archivar / restaurar incidentes',
                    'incidents.settings' => 'Administrar listas desplegables',
                ],
            ],
            'group_tasks' => [
                'name' => 'Tareas',
                'items' => [
                    'group_tasks.view' => 'Ver tareas propias/asignadas',
                    'group_tasks.view_group' => 'Ver tareas de grupos que administro',
                    'group_tasks.view_all' => 'Ver todas las tareas',
                    'group_tasks.create' => 'Crear tareas',
                    'group_tasks.assign' => 'Asignar tareas',
                    'group_tasks.reassign' => 'Reasignar tareas',
                    'group_tasks.update' => 'Editar tareas',
                    'group_tasks.update_progress' => 'Actualizar progreso',
                    'group_tasks.manage_progress' => 'Actualizar progreso de cualquier asignado',
                    'group_tasks.comment' => 'Comentar en tareas',
                    'group_tasks.comment.edit' => 'Editar comentarios propios (superadministrador: todos)',
                    'group_tasks.comment.delete' => 'Eliminar comentarios propios (superadministrador: todos)',
                    'group_tasks.complete' => 'Finalizar tareas',
                    'group_tasks.cancel' => 'Cancelar tareas',
                    'group_tasks.archive' => 'Archivar tareas',
                    'group_tasks.export' => 'Exportar reportes de proyectos y actividades',
                    'group_tasks.projects.view' => 'Ver proyectos y cronograma',
                    'group_tasks.projects.create' => 'Crear proyectos',
                    'group_tasks.projects.update' => 'Editar proyectos',
                    'group_tasks.projects.archive' => 'Archivar proyectos',
                    'group_tasks.projects.toggle' => 'Inactivar / reactivar proyectos y sus actividades',
                    'group_tasks.schedule.manage' => 'Gestionar cronograma y fechas de actividades',
                ],
            ],
        ];
    }
}
