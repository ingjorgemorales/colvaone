<x-layouts.app title="Proyecto | {{ config('app.name') }}" heading="{{ $project->exists ? 'Editar proyecto' : 'Nuevo proyecto' }}" subheading="Proyectos y actividades">
    @include('tasks.partials.navigation')
    <form class="card project-form" method="POST" action="{{ $project->exists ? route('tasks.projects.update', $project) : route('tasks.projects.store') }}">
        @csrf
        @if($project->exists) @method('PUT') @endif
        @if($errors->any())<div role="alert" style="color:#b91c1c">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <div><label for="project-name">Nombre del proyecto *</label><input id="project-name" class="input-field" name="name" required maxlength="255" value="{{ old('name', $project->name) }}"></div>
        <div class="project-form-grid">
            <div><label for="project-area">Area *</label><input id="project-area" class="input-field" name="area" required maxlength="255" value="{{ old('area', $project->area) }}"></div>
            <div><label for="project-group">Grupo *</label><select id="project-group" class="input-field" name="group_id" required><option value="">Seleccionar...</option>@foreach($groups as $group)<option value="{{ $group->id }}" @selected(old('group_id', $project->group_id) == $group->id)>{{ $group->name }}</option>@endforeach</select></div>
            <div><label for="project-start">Fecha de inicio *</label><input id="project-start" class="input-field" type="date" name="start_date" required value="{{ old('start_date', $project->start_date?->toDateString()) }}"></div>
            <div><label for="project-end">Fecha de fin *</label><input id="project-end" class="input-field" type="date" name="end_date" required value="{{ old('end_date', $project->end_date?->toDateString()) }}"></div>
        </div>
        <div><label for="project-status">Estado *</label><select id="project-status" class="input-field" name="status" required>@foreach(\App\Models\Project::STATUSES as $value => $label) @if(!in_array($value, ['archivado', 'inactivo']))<option value="{{ $value }}" @selected(old('status', $project->status) === $value)>{{ $label }}</option>@endif @endforeach</select></div>
        <div><label for="project-description">Descripcion</label><textarea id="project-description" class="input-field" name="description" rows="4" maxlength="10000">{{ old('description', $project->description) }}</textarea></div>
        <div style="display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap"><a class="btn-secondary" href="{{ route('tasks.projects.index') }}">Cancelar</a><button class="btn-primary"><i data-lucide="save" style="width:16px;height:16px"></i> Guardar proyecto</button></div>
    </form>
    <style>.project-form{max-width:800px;padding:24px;display:grid;gap:18px}.project-form label{display:block;font-size:13px;color:#475569;margin-bottom:6px}.project-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}@media(max-width:600px){.project-form-grid{grid-template-columns:1fr}}</style>
</x-layouts.app>
