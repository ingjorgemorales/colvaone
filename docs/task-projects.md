# Proyectos y calendario de tareas

## Uso

La entrada de Tareas es el Resumen, con tarjetas de proyectos, actividades, estados, avance, retrasos y vencimientos. Los accesos Actividades, Calendario y Proyectos conservan las vistas de gestion. Cada actividad nueva o editada requiere un proyecto. El proyecto determina su grupo y area; se puede asignar a varios integrantes activos de ese grupo.

Las tarjetas son enlaces: Proyectos abre el listado de proyectos; Actividades abre las tareas coincidentes; Avance promedio abre las actividades no canceladas ni archivadas; Retrasadas abre las pendientes fuera de plazo. La tarjeta Finalizadas, disponible sin acceso a proyectos, incluye finalizadas y completadas. Los enlaces conservan proyecto, grupo, persona, periodo y estados seleccionados. Las tarjetas de estado abren el listado correspondiente con ese estado, y toda la superficie de una tarjeta de proyecto abre sus actividades. Su boton de calendario conserva una accion independiente.

Las fechas pueden ser historicas. La fecha final no puede ser anterior a la inicial. Las fechas del proyecto son de referencia: editarlas no desplaza automaticamente sus actividades.

El calendario ofrece mes, semana, dia y agenda. Guarda en el navegador la vista, el primer dia de semana y los fines de semana. Permite filtrar por proyecto y buscar una persona asignada. La visibilidad respeta los permisos de tareas propias, de grupos administrados o de todas las tareas.

## Permisos

En la tarjeta Tareas de Roles y permisos:

- `group_tasks.projects.view`: lista de proyectos y calendario.
- `group_tasks.projects.create`: crear proyectos.
- `group_tasks.projects.update`: editar proyectos.
- `group_tasks.projects.archive`: archivar y restaurar proyectos.
- `group_tasks.schedule.manage`: cambiar fechas desde el calendario, arrastrando o usando el modal.
- `group_tasks.export`: descargar el reporte del tablero en Excel o PDF.

Crear y editar actividades requiere `group_tasks.create` y `group_tasks.update`. Los permisos de accion no amplifican la visibilidad de tareas. Las tareas cerradas no se reprograman, ni las de un proyecto archivado. Archivar conserva las actividades; restaurar deja el proyecto en estado Planificado.

Pertenecer a un grupo no basta para consultar todos sus proyectos: con acceso propio se muestran proyectos creados, a cargo o relacionados con actividades visibles para ese usuario. `group_tasks.view_group` amplifica el alcance a grupos administrados, y `group_tasks.view_all` a todas las tareas. La tarjeta de proyectos y su detalle en los reportes requieren tambien `group_tasks.projects.view`.

Los filtros del tablero y del reporte comparten las mismas consultas. El rango de fechas incluye actividades que se cruzan con el periodo, no solo las creadas en ese periodo. Los proyectos se incluyen si su rango se cruza o si tienen actividades visibles coincidentes. Al filtrar por persona o estado de actividad, los proyectos deben tener actividades coincidentes. Los promedios excluyen actividades canceladas y archivadas. El reporte incluye todos los registros filtrados, no solo la pagina actual de tarjetas.

## Despliegue

1. Ejecutar `php artisan migrate --force`.
2. Ejecutar `npm ci` y `npm run build`.
3. Revisar los permisos de los roles distintos de Administrador y Super Administrador.

La migracion agrega permisos al Administrador sin reemplazar los existentes. No se necesita ejecutar el seeder general. Las tareas existentes se vinculan a proyectos generales sin borrar comentarios ni adjuntos. Si una tarea antigua no tenia grupo, se crea un grupo de actividades existentes para su creador y asignados.

## Pruebas

- `php artisan test --filter=TaskProjectCalendarTest`: integracion, validaciones, migraciones y permisos en SQLite en memoria.
- `npm run build`: compilacion de recursos.
- `npm run test:calendar`: Playwright con Microsoft Edge instalado. Usa una base SQLite aislada en `storage/framework/testing/calendar-browser.sqlite`. Si PHP no esta en PATH, definir `PHP_BINARY`. Las capturas quedan en `storage/framework/testing/`.

El servidor de pruebas usa temporalmente el puerto 8765 y se cierra al terminar. No modifica la base habitual ni publica rutas de autenticacion alternativas.
