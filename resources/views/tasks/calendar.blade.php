<x-layouts.app title="Calendario de actividades | {{ config('app.name') }}" heading="Calendario de actividades" subheading="Proyectos y programacion del equipo">
    @include('tasks.partials.navigation')
    <section id="task-calendar-root" data-events-url="{{ route('tasks.calendar.events') }}" data-can-create="{{ auth()->user()->hasPermission('group_tasks.create') ? '1' : '0' }}" data-create-url="{{ route('tasks.create') }}">
        <div class="calendar-filters">
            <div><label for="calendar-project">Proyecto</label><select class="input-field" id="calendar-project"><option value="">Todos los proyectos</option>@foreach($projects as $project)<option value="{{ $project->id }}" @selected(request('project_id') == $project->id)>{{ $project->name }} - {{ $project->group->name }}</option>@endforeach</select></div>
            <div><label for="calendar-person">Persona asignada</label><input type="search" class="input-field" id="calendar-person" list="calendar-people" autocomplete="off" placeholder="Buscar persona..."><datalist id="calendar-people">@foreach($users as $user)<option data-id="{{ $user->id }}" value="{{ trim($user->name.' '.$user->last_name) }} ({{ $user->id }})"></option>@endforeach</datalist></div>
            <div><label for="calendar-date">Ir a fecha</label><input class="input-field" type="date" id="calendar-date"></div>
            <div><label for="calendar-first-day">Inicio de semana</label><select class="input-field" id="calendar-first-day"><option value="1">Lunes</option><option value="0">Domingo</option></select></div>
            <label class="calendar-toggle"><input id="calendar-weekends" type="checkbox" checked> Fines de semana</label>
            @if(auth()->user()->hasPermission('group_tasks.create'))<a class="btn-primary" id="calendar-new" href="{{ route('tasks.create', request()->only('project_id')) }}"><i data-lucide="plus" style="width:16px;height:16px"></i> Nueva actividad</a>@endif
        </div>
        <div class="calendar-legend" aria-label="Colores por estado">
            <strong>Colores por estado</strong>
            <ul>@foreach($legend as $state)<li><span aria-hidden="true" class="calendar-legend-swatch" style="background:{{ $state['color'] }}"></span>{{ $state['label'] }}</li>@endforeach</ul>
        </div>
        <p id="calendar-feedback" role="status" aria-live="polite" style="min-height:24px;margin:12px 0;font-size:13px;color:#475569"></p>
        <div id="task-calendar" aria-label="Calendario de actividades"></div>
        <dialog id="calendar-activity-dialog" aria-labelledby="calendar-activity-title">
            <form id="calendar-dates-form" style="display:grid;gap:16px">
                <div style="display:flex;align-items:start;justify-content:space-between;gap:16px"><h2 id="calendar-activity-title" style="font-size:18px;overflow-wrap:anywhere"></h2><button type="button" class="btn-secondary" id="calendar-dialog-close" aria-label="Cerrar" title="Cerrar"><i data-lucide="x" style="width:16px;height:16px"></i></button></div>
                <p id="calendar-activity-project"></p><p id="calendar-activity-people" style="overflow-wrap:anywhere"></p><p id="calendar-activity-status"></p>
                <div class="calendar-dialog-dates"><div><label for="calendar-start">Inicio</label><input id="calendar-start" class="input-field" type="date" required></div><div><label for="calendar-end">Fin</label><input id="calendar-end" class="input-field" type="date" required></div></div>
                <p id="calendar-dialog-feedback" role="status" aria-live="polite"></p>
                <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap"><a id="calendar-view-activity" class="btn-secondary">Ver actividad</a><a id="calendar-edit-activity" class="btn-secondary">Editar actividad</a><button id="calendar-save-dates" class="btn-primary" type="submit"><i data-lucide="save" style="width:16px;height:16px"></i> Guardar fechas</button></div>
            </form>
        </dialog>
    </section>
    <style>
        .calendar-legend{margin-top:16px;display:flex;flex-wrap:wrap;align-items:center;gap:10px 18px;font-size:12px;color:#475569}.calendar-legend strong{font-weight:600}.calendar-legend ul{display:flex;flex-wrap:wrap;gap:10px 18px;list-style:none}.calendar-legend li{display:inline-flex;align-items:center;gap:6px}.calendar-legend-swatch{width:10px;height:10px;border-radius:2px;flex-shrink:0}
        #task-calendar-root [hidden]{display:none!important}
        .content{max-width:none}.calendar-filters{display:flex;flex-wrap:wrap;gap:12px;align-items:end}.calendar-filters>div{flex:1 1 180px;min-width:0}.calendar-filters label,.calendar-dialog-dates label{display:block;font-size:13px;color:#475569;margin-bottom:6px}.calendar-filters .calendar-toggle{display:flex;align-items:center;gap:8px;min-height:42px;white-space:nowrap;margin:0}#task-calendar{background:#fff;padding:20px;border:1px solid #dbe4ed;border-radius:8px;--fc-border-color:#dbe4ed;--fc-button-bg-color:#123f6e;--fc-button-border-color:#123f6e;--fc-button-hover-bg-color:#1d5c91;--fc-button-hover-border-color:#1d5c91;--fc-button-active-bg-color:#0c2f54;--fc-today-bg-color:#edf7f2;font-size:13px}#task-calendar .fc-toolbar-title{font-size:18px;letter-spacing:0}#task-calendar .fc-event-title{white-space:normal;overflow-wrap:anywhere}#task-calendar .fc-daygrid-event{padding:3px 5px;cursor:pointer}#task-calendar .fc-button{border-radius:6px}#calendar-activity-dialog{position:fixed;inset:0;margin:auto;width:min(550px,calc(100% - 32px));max-height:90dvh;overflow:auto;padding:24px;border:1px solid #dbe4ed;border-radius:8px;color:#1e293b}#calendar-activity-dialog::backdrop{background:rgba(15,23,42,.45)}.calendar-dialog-dates{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}@media(max-width:640px){#task-calendar{padding:10px}.fc .fc-toolbar{flex-wrap:wrap;gap:12px}.fc .fc-toolbar-chunk{max-width:100%}#task-calendar .fc-toolbar-title{font-size:16px}.calendar-dialog-dates{grid-template-columns:1fr}}
    </style>
</x-layouts.app>
