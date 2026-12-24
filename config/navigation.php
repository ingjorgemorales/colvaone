<?php

return [
    'items' => [
        ['name' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard', 'permission' => 'dashboard.view', 'order' => 10, 'enabled' => true],
        ['name' => 'Tareas', 'icon' => 'list-checks', 'route' => 'tasks.index', 'active_route' => 'tasks.*', 'permission' => ['group_tasks.view', 'group_tasks.view_group', 'group_tasks.view_all'], 'order' => 20, 'enabled' => true],
        ['name' => 'Gestión de incidentes', 'icon' => 'ticket', 'route' => 'incidents.index', 'active_route' => 'incidents.*', 'permission' => ['incidents.view', 'incidents.view_all'], 'order' => 22, 'enabled' => true],
        ['name' => 'Grupos', 'icon' => 'users-round', 'route' => 'groups.index', 'permission' => 'groups.view', 'order' => 25, 'enabled' => true],
        ['name' => 'Presupuesto', 'icon' => 'wallet-cards', 'route' => null, 'permission' => 'budgets.view', 'order' => 30, 'enabled' => true],
        ['name' => 'Financiera', 'icon' => 'landmark', 'route' => null, 'permission' => ['financial.view', 'reciprocals.view', 'closing.view_own', 'closing.view_all'], 'gate' => 'closing.cc-access', 'order' => 35, 'enabled' => true, 'children' => [
            ['name' => 'Reciprocas', 'route' => 'financial.reciprocals.index', 'active_route' => 'financial.reciprocals.*', 'permission' => 'reciprocals.view'],
            ['name' => 'Cronograma Cierre', 'route' => 'financial.closing.index', 'active_route' => 'financial.closing.*', 'permission' => ['closing.view_own', 'closing.view_all'], 'gate' => 'closing.cc-access'],
        ]],
        ['name' => 'Indicadores', 'icon' => 'chart-no-axes-combined', 'route' => null, 'permission' => ['indicators.view', 'indicators.view_all', 'indicators.category_i', 'indicators.category_ii', 'indicators.category_iii', 'indicators.category_iv'], 'order' => 40, 'enabled' => true, 'children' => [
            ['name' => 'Indicador SGC I', 'route' => 'indicators.index', 'params' => ['categoria' => 'I'], 'permission' => 'indicators.category_i'],
            ['name' => 'Indicador BSC II', 'route' => 'indicators.index', 'params' => ['categoria' => 'II'], 'permission' => 'indicators.category_ii'],
            ['name' => 'Indicador CX III', 'route' => 'indicators.index', 'params' => ['categoria' => 'III'], 'permission' => 'indicators.category_iii'],
            ['name' => 'Indicador Bono IV', 'route' => 'indicators.index', 'params' => ['categoria' => 'IV'], 'permission' => 'indicators.category_iv'],
        ]],
        ['name' => 'Ahorros', 'icon' => 'piggy-bank', 'route' => null, 'permission' => 'savings.view', 'order' => 50, 'enabled' => true],
        ['name' => 'Aplicativos', 'icon' => 'blocks', 'route' => 'applications.index', 'permission' => 'applications.view', 'order' => 60, 'enabled' => true],
        ['name' => 'Contratos', 'icon' => 'file-signature', 'route' => null, 'permission' => 'contracts.view', 'order' => 70, 'enabled' => true],
        ['name' => 'Comites', 'icon' => 'users-round', 'route' => 'committees.index', 'permission' => ['committees.view', 'committees.view_all'], 'order' => 80, 'enabled' => true],
        ['name' => 'Usuarios', 'icon' => 'user-cog', 'route' => 'users.index', 'permission' => 'users.view', 'order' => 90, 'enabled' => true],
        ['name' => 'Roles y permisos', 'icon' => 'shield-check', 'route' => 'roles.index', 'permission' => 'roles.view', 'order' => 100, 'enabled' => true],
        ['name' => 'Auditoria', 'icon' => 'scan-search', 'route' => 'audit.index', 'permission' => 'audit.view', 'order' => 110, 'enabled' => true],
        ['name' => 'Configuracion', 'icon' => 'settings', 'route' => null, 'permission' => ['settings.view', 'ai_chat.configure'], 'order' => 120, 'enabled' => true, 'children' => [
            ['name' => 'Chat IA', 'route' => 'ai-chat.settings.edit', 'permission' => 'ai_chat.configure'],
        ]],
        ['name' => 'Perfil', 'icon' => 'circle-user-round', 'route' => 'profile.edit', 'permission' => null, 'order' => 130, 'enabled' => true],
    ],
];
