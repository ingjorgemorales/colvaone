<x-layouts.app title="Nueva tarea | {{ config('app.name') }}" heading="Nueva tarea" subheading="Crear y asignar una tarea">
    <div style="max-width:700px">
        <div class="card" style="padding:28px">
            <form method="POST" action="{{ route('tasks.store') }}" enctype="multipart/form-data" data-upload-form style="display:flex;flex-direction:column;gap:18px" id="taskForm">
                @csrf

                <div>
                    <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:6px">Nombre de la tarea *</label>
                    <input name="title" type="text" value="{{ old('title') }}" required class="input-field @error('title') {{ 'error-field' }} @enderror" placeholder="Ej: Revisar informe trimestral">
                    @error('title')
                        <div style="display:flex;align-items:center;gap:6px;margin-top:6px;padding:8px 12px;border-radius:8px;font-size:12px;color:#dc2626;background:rgba(220,38,38,0.06);border:1px solid rgba(220,38,38,0.1)">
                            <i data-lucide="alert-circle" style="width:14px;height:14px;flex-shrink:0"></i> {{ $message }}
                        </div>
                    @enderror
                </div>

                <div>
                    <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:6px">Descripcion</label>
                    <textarea name="description" rows="3" class="input-field" style="resize:vertical" placeholder="Detalle de la tarea...">{{ old('description') }}</textarea>
                </div>

                <div>
                    <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:6px">Proyecto *</label>
                    <select id="task-project" name="project_id" required class="input-field" style="cursor:pointer"><option value="">Seleccionar proyecto...</option>@foreach($projects as $project)<option data-group="{{ $project->group_id }}" value="{{ $project->id }}" @selected(old('project_id', request('project_id')) == $project->id)>{{ $project->name }} - {{ $project->group->name }}</option>@endforeach</select>
                    @error('project_id')<p role="alert" style="color:#b91c1c;font-size:13px">{{ $message }}</p>@enderror
                    @if($projects->isEmpty())<small style="color:#b45309">Primero crea un proyecto para poder registrar la actividad.</small>@endif
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:16px">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:6px">Grupo de trabajo *</label>
                        <select name="group_id" id="groupSelect" required class="input-field @error('group_id') {{ 'error-field' }} @enderror" style="cursor:pointer" onchange="loadGroupMembers(this.value)">
                            <option value="">Seleccionar grupo...</option>
                            @foreach($groups as $g)
                                <option value="{{ $g->id }}" {{ ($groupId ?? old('group_id')) == $g->id ? 'selected' : '' }}>{{ $g->name }}</option>
                            @endforeach
                        </select>
                        @error('group_id')
                            <div style="display:flex;align-items:center;gap:6px;margin-top:6px;padding:8px 12px;border-radius:8px;font-size:12px;color:#dc2626;background:rgba(220,38,38,0.06);border:1px solid rgba(220,38,38,0.1)">
                                <i data-lucide="alert-circle" style="width:14px;height:14px;flex-shrink:0"></i> {{ $message }}
                            </div>
                        @enderror
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:6px">Prioridad *</label>
                        <select name="priority" required class="input-field" style="cursor:pointer">
                            <option value="baja" {{ old('priority')=='baja'?'selected':'' }}>Baja</option>
                            <option value="media" {{ old('priority','media')=='media'?'selected':'' }}>Media</option>
                            <option value="alta" {{ old('priority')=='alta'?'selected':'' }}>Alta</option>
                            <option value="urgente" {{ old('priority')=='urgente'?'selected':'' }}>Urgente</option>
                        </select>
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:16px">
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:6px">Fecha de inicio *</label>
                        <input name="start_date" id="startDate" type="date" value="{{ old('start_date', request('start_date')) }}" required class="input-field @error('start_date') {{ 'error-field' }} @enderror">
                        @error('start_date')
                            <div style="display:flex;align-items:center;gap:6px;margin-top:6px;padding:8px 12px;border-radius:8px;font-size:12px;color:#dc2626;background:rgba(220,38,38,0.06);border:1px solid rgba(220,38,38,0.1)">
                                <i data-lucide="alert-circle" style="width:14px;height:14px;flex-shrink:0"></i> {{ $message }}
                            </div>
                        @enderror
                    </div>
                    <div>
                        <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:6px">Fecha de fin *</label>
                        <input name="end_date" id="endDate" type="date" value="{{ old('end_date') }}" required class="input-field @error('end_date') {{ 'error-field' }} @enderror">
                        @error('end_date')
                            <div style="display:flex;align-items:center;gap:6px;margin-top:6px;padding:8px 12px;border-radius:8px;font-size:12px;color:#dc2626;background:rgba(220,38,38,0.06);border:1px solid rgba(220,38,38,0.1)">
                                <i data-lucide="alert-circle" style="width:14px;height:14px;flex-shrink:0"></i> {{ $message }}
                            </div>
                        @enderror
                    </div>
                </div>

                <div>
                    <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:6px">Asignar a *</label>
                    <input id="assigneeSearch" type="text" data-member-search="#membersContainer" placeholder="Buscar por nombre o cedula..." class="input-field" style="margin-bottom:8px">
                    <div id="membersContainer" style="border:1px solid rgba(18,63,110,0.12);border-radius:10px;padding:10px;max-height:180px;overflow-y:auto;background:white">
                        @if($users->count() > 0)
                            @foreach($users as $u)
                                <label data-member-item data-search="{{ $u->name }} {{ $u->last_name }} {{ $u->email }} {{ $u->document_number }}" style="display:flex;align-items:center;gap:8px;padding:8px;border-radius:8px;cursor:pointer;transition:background 0.15s;font-size:13px;color:#1e293b" onmouseover="this.style.background='rgba(18,63,110,0.04)'" onmouseout="this.style.background='transparent'">
                                    <input type="checkbox" name="assignees[]" value="{{ $u->id }}" {{ in_array($u->id, old('assignees', [])) ? 'checked' : '' }} style="accent-color:#123f6e">
                                    <div style="width:28px;height:28px;border-radius:50%;display:grid;place-items:center;background:rgba(18,63,110,0.06);font-size:11px;font-weight:600;color:#123f6e;flex-shrink:0">{{ strtoupper(substr($u->name,0,1).substr($u->last_name??'',0,1)) }}</div>
                                    <div>
                                        <span style="font-weight:500">{{ $u->name }} {{ $u->last_name }}</span>
                                        <span style="font-size:11px;color:#94a3b8;margin-left:6px">{{ $u->role_label }}</span>
                                        <span style="font-size:11px;color:#94a3b8;margin-left:6px">{{ $u->document_type }} {{ $u->document_number }}</span>
                                    </div>
                                </label>
                            @endforeach
                        @else
                            <p style="font-size:13px;color:#94a3b8;text-align:center;padding:16px" id="noGroupMsg">Selecciona un grupo para ver sus integrantes</p>
                        @endif
                    </div>
                    @error('assignees')
                        <div style="display:flex;align-items:center;gap:6px;margin-top:6px;padding:8px 12px;border-radius:8px;font-size:12px;color:#dc2626;background:rgba(220,38,38,0.06);border:1px solid rgba(220,38,38,0.1)">
                            <i data-lucide="alert-circle" style="width:14px;height:14px;flex-shrink:0"></i> {{ $message }}
                        </div>
                    @enderror
                </div>

                <div>
                    <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:6px">Observaciones</label>
                    <textarea name="observations" rows="3" class="input-field" style="resize:vertical" placeholder="Notas adicionales...">{{ old('observations') }}</textarea>
                </div>

                @include('tasks.partials.attachments')

                <div style="padding:12px 16px;border-radius:10px;font-size:13px;color:#123f6e;background:rgba(18,63,110,0.04);border:1px solid rgba(18,63,110,0.08)">
                    <div style="display:flex;align-items:flex-start;gap:8px">
                        <i data-lucide="mail" style="width:16px;height:16px;flex-shrink:0;margin-top:2px"></i>
                        <span>Los usuarios asignados recibiran un correo electronico notificandoles la asignacion.</span>
                    </div>
                </div>

                <div class="form-actions form-actions-reverse" style="display:flex;flex-wrap:wrap;gap:12px;justify-content:flex-end">
                    <a href="{{ route('tasks.index') }}" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary">
                        <i data-lucide="plus" style="width:16px;height:16px"></i> Crear tarea
                    </button>
                </div>
            </form>
        </div>
    </div>

    <style>.error-field { border-color: rgba(220,38,38,0.4) !important; box-shadow: 0 0 0 3px rgba(220,38,38,0.06) !important; }</style>
    <script>
    function loadGroupMembers(groupId) {
        const container = document.getElementById('membersContainer');
        if (!groupId) {
            container.innerHTML = '<p style="font-size:13px;color:#94a3b8;text-align:center;padding:16px">Selecciona un grupo para ver sus integrantes</p>';
            return;
        }
        container.innerHTML = '<p style="font-size:13px;color:#94a3b8;text-align:center;padding:16px">Cargando integrantes...</p>';

        fetch('/tasks-group-members/' + groupId)
            .then(r => r.json())
            .then(members => {
                if (members.error) {
                    container.innerHTML = '<p style="font-size:13px;color:#dc2626;text-align:center;padding:16px">' + members.error + '</p>';
                    return;
                }
                if (members.length === 0) {
                    container.innerHTML = '<p style="font-size:13px;color:#94a3b8;text-align:center;padding:16px">Este grupo no tiene integrantes</p>';
                    return;
                }
                let html = '';
                const selected = @json(array_map('intval', old('assignees', [])));
                members.forEach(m => {
                    const checked = selected.includes(m.id) ? 'checked' : '';
                    const docLabel = ((m.document_type || '') + ' ' + (m.document_number || '')).trim();
                    const search = [m.name, m.email, m.document_number].filter(Boolean).join(' ');
                    html += '<label data-member-item data-search="' + search.replace(/"/g, '&quot;') + '" style="display:flex;align-items:center;gap:8px;padding:8px;border-radius:8px;cursor:pointer;transition:background 0.15s;font-size:13px;color:#1e293b" onmouseover="this.style.background=\'rgba(18,63,110,0.04)\'" onmouseout="this.style.background=\'transparent\'">';
                    html += '<input type="checkbox" name="assignees[]" value="' + m.id + '" ' + checked + ' style="accent-color:#123f6e">';
                    html += '<div style="width:28px;height:28px;border-radius:50%;display:grid;place-items:center;background:rgba(18,63,110,0.06);font-size:11px;font-weight:600;color:#123f6e;flex-shrink:0">' + m.initials + '</div>';
                    html += '<div><span style="font-weight:500">' + m.name + '</span> <span style="font-size:11px;color:#94a3b8;margin-left:6px">' + m.role + '</span> <span style="font-size:11px;color:#94a3b8;margin-left:6px">' + docLabel + '</span></div>';
                    html += '</label>';
                });
                container.innerHTML = html;
                const searchInput = document.getElementById('assigneeSearch');
                if (searchInput) {
                    window.filterMemberList(searchInput);
                }
            });
    }

    document.addEventListener('DOMContentLoaded', function() {
        initializeTaskProject();

        const startDate = document.getElementById('startDate');
        const endDate = document.getElementById('endDate');
        if (startDate && endDate) {
            startDate.addEventListener('change', function() {
                endDate.min = this.value;
                if (endDate.value && endDate.value < this.value) {
                    endDate.value = this.value;
                }
            });
        }
    });
    </script>
    @include('tasks.partials.project-selection')
    <script>setTimeout(() => lucide.createIcons(), 300);</script>
</x-layouts.app>
