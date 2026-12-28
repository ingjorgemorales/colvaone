<x-layouts.app title="{{ $task->title }} | {{ config('app.name') }}" heading="{{ $task->title }}" subheading="Detalle de tarea">
    @php($isLocked = $task->isLocked())
    @include('tasks.partials.navigation')
    <p style="margin-bottom:16px;color:#475569"><strong>Proyecto:</strong> {{ $task->project?->name ?? 'Sin proyecto' }}</p>
    @if($task->isInactive())<p role="status" style="padding:12px 16px;border-left:3px solid #a16207;background:#fef9c3;color:#713f12">Actividad pausada: el proyecto esta pausado. Se conservan el progreso, las fechas y los archivos; no se generan avisos.</p>@endif
    @php($canManageAllProgress = (int) $task->created_by === (int) auth()->id() || auth()->user()->hasPermission('group_tasks.manage_progress'))

    <div style="display:grid;gap:20px;grid-template-columns:2fr 1fr">
        <div style="display:flex;flex-direction:column;gap:20px">
            <div class="card" style="padding:24px">
                <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:16px">
                    <div style="display:flex;align-items:center;gap:10px">
                        <span style="width:10px;height:10px;border-radius:50%;background:{{ $task->priority_color }}"></span>
                        <span style="display:inline-flex;padding:4px 10px;border-radius:6px;font-size:11px;font-weight:600;color:white;background:{{ $task->status_color }}">{{ $task->status_label }}</span>
                        @if($task->isDelayed())
                            <span style="display:inline-flex;align-items:center;gap:4px;padding:4px 10px;border-radius:6px;font-size:11px;font-weight:600;color:#ef4444;background:rgba(239,68,68,0.08)">
                                <i data-lucide="alert-triangle" style="width:12px;height:12px"></i> Retrasada
                            </span>
                        @endif
                    </div>
                    <div style="display:flex;gap:6px">
                        @if(auth()->user()->hasPermission('group_tasks.update') && !$isLocked)
                        <a href="{{ route('tasks.edit', $task) }}" class="btn-secondary" style="padding:7px 14px;font-size:12px">
                            <i data-lucide="pencil" style="width:14px;height:14px"></i> Editar
                        </a>
                        @endif
                    </div>
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin-bottom:16px;font-size:13px">
                    <div>
                        <span style="color:#94a3b8">Grupo</span>
                        <p style="font-weight:500;color:#123f6e;margin:2px 0 0">{{ $task->group->name ?? '—' }}</p>
                    </div>
                    <div>
                        <span style="color:#94a3b8">Area</span>
                        <p style="font-weight:500;color:#1e293b;margin:2px 0 0">{{ $task->area ?? 'Sin area' }}</p>
                    </div>
                    <div>
                        <span style="color:#94a3b8">Prioridad</span>
                        <p style="font-weight:500;color:{{ $task->priority_color }};margin:2px 0 0;text-transform:capitalize">{{ $task->priority }}</p>
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px;font-size:13px">
                    <div>
                        <span style="color:#94a3b8">Fecha inicio</span>
                        <p style="font-weight:500;color:#1e293b;margin:2px 0 0">{{ $task->start_date->format('d/m/Y') }}</p>
                    </div>
                    <div>
                        <span style="color:#94a3b8">Fecha fin</span>
                        <p style="font-weight:500;color:{{ $task->isDelayed() ? '#ef4444' : '#1e293b' }};margin:2px 0 0">{{ $task->end_date->format('d/m/Y') }}</p>
                    </div>
                </div>

                @if($task->description)
                    <div style="margin-bottom:16px">
                        <span style="font-size:13px;color:#94a3b8">Descripcion</span>
                        <p style="font-size:13px;color:#475569;margin:4px 0 0;line-height:1.6">{!! nl2br(e($task->description)) !!}</p>
                    </div>
                @endif

                @if($task->observations)
                    <div style="padding:12px 16px;border-radius:10px;font-size:13px;color:#475569;background:rgba(245,158,11,0.04);border:1px solid rgba(245,158,11,0.1)">
                        <div style="display:flex;align-items:flex-start;gap:8px">
                            <i data-lucide="file-text" style="width:14px;height:14px;flex-shrink:0;margin-top:2px;color:#f59e0b"></i>
                            <div>
                                <span style="font-weight:600;color:#92400e">Observaciones: </span>
                                {!! nl2br(e($task->observations)) !!}
                            </div>
                        </div>
                    </div>
                @endif

                @if($task->attachments->isNotEmpty())
                    <div style="margin-top:16px;padding-top:16px;border-top:1px solid rgba(18,63,110,.08)">
                        <span style="font-size:13px;color:#94a3b8">Archivos adjuntos</span>
                        <div class="task-attachment-list">
                            @foreach($task->attachments as $attachment)
                                <div class="task-attachment-item">
                                    <i data-lucide="file" style="width:16px;height:16px;color:#123f6e;flex-shrink:0"></i>
                                    <span title="{{ $attachment->original_name }}">{{ $attachment->original_name }}</span>
                                    <small>{{ $attachment->size_label }}</small>
                                    @if($attachment->is_previewable)
                                        <button type="button" class="btn-secondary task-attachment-action" data-preview-url="{{ route('tasks.attachments.preview', [$task, $attachment]) }}" data-preview-name="{{ $attachment->original_name }}" title="Visualizar"><i data-lucide="eye" style="width:14px;height:14px"></i></button>
                                    @endif
                                    <a class="btn-secondary task-attachment-action" href="{{ route('tasks.attachments.download', [$task, $attachment]) }}" download data-no-spinner title="Descargar"><i data-lucide="download" style="width:14px;height:14px"></i></a>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div class="card" style="padding:24px">
                <h3 style="font-size:14px;font-weight:600;color:#1e293b;margin:0 0 16px;display:flex;align-items:center;gap:8px">
                    <i data-lucide="message-square" style="width:16px;height:16px;color:#6366f1"></i>
                    Comentarios ({{ $task->comments->count() }})
                </h3>

                @if(!$task->isInactive() && auth()->user()->hasPermission('group_tasks.comment'))
                <div style="margin-bottom:20px">
                    <form method="POST" action="{{ route('tasks.comments.add', $task) }}" enctype="multipart/form-data" data-upload-form style="display:flex;gap:8px;flex-wrap:wrap">
                        @csrf
                        <input name="comment" type="text" required placeholder="Escribe un comentario..." class="input-field" style="flex:1">
                        <label class="btn-secondary" style="padding:9px 12px;cursor:pointer" title="Adjuntar archivos">
                            <i data-lucide="paperclip" style="width:14px;height:14px"></i>
                            <input name="attachments[]" type="file" multiple hidden data-comment-files-input>
                        </label>
                        <button type="submit" class="btn-primary" style="padding:9px 16px">
                            <i data-lucide="send" style="width:14px;height:14px"></i>
                        </button>
                        <div data-comment-files class="task-comment-files" style="width:100%"></div>
                    </form>
                </div>

                @endif
                <div style="display:flex;flex-direction:column;gap:12px">
                    @forelse($task->comments->sortByDesc('created_at') as $comment)
                        <div style="display:flex;gap:10px;padding:12px;border-radius:10px;background:rgba(18,63,110,0.02)">
                            <div style="width:32px;height:32px;border-radius:50%;display:grid;place-items:center;background:rgba(18,63,110,0.06);font-size:11px;font-weight:600;color:#123f6e;flex-shrink:0">{{ strtoupper(substr($comment->user->name,0,1)) }}</div>
                            <div style="flex:1;min-width:0">
                                <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px">
                                    <span style="font-size:13px;font-weight:600;color:#1e293b">{{ $comment->user->name }}</span>
                                    <span style="font-size:11px;color:#94a3b8">{{ $comment->created_at->diffForHumans() }}</span>
                                </div>
                                <div style="display:flex;align-items:start;justify-content:space-between;gap:8px">
                                    <p data-comment-text style="font-size:13px;color:#475569;margin:0;white-space:pre-wrap">{{ $comment->comment }}</p>
                                    @if(auth()->user()->hasPermission('group_tasks.comment.edit') && !$task->isInactive() && ((int) $comment->user_id === (int) auth()->id() || auth()->user()->role === 'superadmin'))
                                        <button type="button" class="btn-secondary" data-comment-edit-toggle aria-label="Editar comentario" title="Editar comentario" style="padding:6px;flex-shrink:0"><i data-lucide="pencil" style="width:13px;height:13px"></i></button>
                                    @endif
                                    @if(auth()->user()->hasPermission('group_tasks.comment.delete') && !$task->isInactive() && ((int) $comment->user_id === (int) auth()->id() || auth()->user()->role === 'superadmin'))
                                        <form method="POST" action="{{ route('tasks.comments.delete', [$task, $comment]) }}" onsubmit="return confirm('¿Eliminar este comentario y sus archivos adjuntos? Esta acción no se puede deshacer.')" style="flex-shrink:0">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn-secondary" aria-label="Eliminar comentario" title="Eliminar comentario" style="padding:6px;color:#b91c1c"><i data-lucide="trash-2" style="width:13px;height:13px"></i></button>
                                        </form>
                                    @endif
                                </div>
                                @if(auth()->user()->hasPermission('group_tasks.comment.edit') && !$task->isInactive() && ((int) $comment->user_id === (int) auth()->id() || auth()->user()->role === 'superadmin'))
                                    <form method="POST" action="{{ route('tasks.comments.update', [$task, $comment]) }}" data-comment-edit-form hidden style="margin-top:8px;display:grid;gap:6px">
                                        @csrf @method('PUT')
                                        <textarea class="input-field" name="comment" rows="3" required maxlength="10000" aria-label="Editar comentario">{{ $comment->comment }}</textarea>
                                        <div style="display:flex;gap:6px;justify-content:flex-end"><button class="btn-secondary" type="button" data-comment-edit-cancel>Cancelar</button><button class="btn-primary" type="submit"><i data-lucide="save" style="width:13px;height:13px"></i> Guardar</button></div>
                                    </form>
                                @endif
                                @if($comment->attachments->isNotEmpty())
                                    <div class="task-attachment-list" style="margin-top:8px">
                                        @foreach($comment->attachments as $attachment)
                                            <div class="task-attachment-item" style="background:white">
                                                <i data-lucide="paperclip" style="width:14px;height:14px;color:#123f6e;flex-shrink:0"></i>
                                                <span title="{{ $attachment->original_name }}">{{ $attachment->original_name }}</span>
                                                <small>{{ $attachment->size_label }}</small>
                                                @if($attachment->is_previewable)
                                                    <button type="button" class="btn-secondary task-attachment-action" data-preview-url="{{ route('tasks.attachments.preview', [$task, $attachment]) }}" data-preview-name="{{ $attachment->original_name }}" title="Visualizar"><i data-lucide="eye" style="width:13px;height:13px"></i></button>
                                                @endif
                                                <a class="btn-secondary task-attachment-action" href="{{ route('tasks.attachments.download', [$task, $attachment]) }}" download data-no-spinner title="Descargar"><i data-lucide="download" style="width:13px;height:13px"></i></a>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p style="font-size:13px;color:#94a3b8;text-align:center;padding:20px">No hay comentarios aun</p>
                    @endforelse
                </div>
            </div>
        </div>

        <div style="display:flex;flex-direction:column;gap:20px">
            <div class="card" style="padding:20px">
                <h3 style="font-size:14px;font-weight:600;color:#1e293b;margin:0 0 14px;display:flex;align-items:center;gap:8px">
                    <i data-lucide="trending-up" style="width:16px;height:16px;color:#059669"></i>
                    Progreso general
                </h3>
                <div style="text-align:center;margin-bottom:16px">
                    <div style="font-size:36px;font-weight:700;color:#1e293b">{{ $task->progress }}%</div>
                    <div style="width:100%;height:8px;border-radius:4px;background:rgba(18,63,110,0.06);margin-top:8px;overflow:hidden">
                        <div style="height:100%;width:{{ $task->progress }}%;border-radius:4px;background:{{ $task->progress >= 100 ? '#059669' : ($task->progress >= 50 ? '#6366f1' : '#f59e0b') }};transition:width 0.3s"></div>
                    </div>
                </div>

                <div style="display:flex;flex-direction:column;gap:10px">
                    @foreach($task->assignees as $assignee)
                        <div style="padding:10px;border-radius:8px;background:rgba(18,63,110,0.02)">
                            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:6px">
                                <span style="font-size:12px;font-weight:500;color:#1e293b">{{ $assignee->name }}</span>
                                <span style="font-size:11px;font-weight:600;color:{{ $assignee->pivot->progress >= 100 ? '#059669' : '#475569' }}">{{ $assignee->pivot->progress }}%</span>
                            </div>
                            @if(!$isLocked && auth()->user()->hasPermission('group_tasks.update_progress') && ($canManageAllProgress || auth()->id() === $assignee->id))
                            <form method="POST" action="{{ route('tasks.progress.update', $task) }}" style="display:flex;gap:6px;margin-top:8px;align-items:center" x-data="{ val: {{ $assignee->pivot->progress }}, orig: {{ $assignee->pivot->progress }} }">
                                @csrf
                                @if($canManageAllProgress)
                                    <input type="hidden" name="user_id" value="{{ $assignee->id }}">
                                @endif
                                <input type="range" name="progress" min="0" max="100" step="1" x-model.number="val" @input="if(val < orig){ val = orig }" style="flex:1;accent-color:#123f6e;cursor:pointer">
                                <span x-text="val + '%'" style="font-size:11px;font-weight:600;color:#475569;min-width:32px;text-align:right"></span>
                                <button type="submit" x-show="val != orig" x-transition style="padding:4px 10px;border-radius:6px;font-size:11px;font-weight:600;color:white;background:#123f6e;border:none;cursor:pointer;white-space:nowrap">Guardar</button>
                            </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="card" style="padding:20px">
                <h3 style="font-size:14px;font-weight:600;color:#1e293b;margin:0 0 14px;display:flex;align-items:center;gap:8px">
                    <i data-lucide="info" style="width:16px;height:16px;color:#123f6e"></i>
                    Informacion
                </h3>
                <div style="display:flex;flex-direction:column;gap:10px;font-size:13px">
                    <div style="display:flex;justify-content:space-between">
                        <span style="color:#94a3b8">Grupo</span>
                        <span style="font-weight:500;color:#1e293b">{{ $task->group->name ?? '—' }}</span>
                    </div>
                    <div style="display:flex;justify-content:space-between">
                        <span style="color:#94a3b8">Creada por</span>
                        <span style="font-weight:500;color:#1e293b">{{ $task->creator->name }}</span>
                    </div>
                    <div style="display:flex;justify-content:space-between">
                        <span style="color:#94a3b8">Creada</span>
                        <span style="font-weight:500;color:#1e293b">{{ $task->created_at->format('d/m/Y H:i') }}</span>
                    </div>
                    <div style="display:flex;justify-content:space-between">
                        <span style="color:#94a3b8">Actualizada</span>
                        <span style="font-weight:500;color:#1e293b">{{ $task->updated_at->format('d/m/Y H:i') }}</span>
                    </div>
                    <div style="display:flex;justify-content:space-between">
                        <span style="color:#94a3b8">Asignados</span>
                        <span style="font-weight:500;color:#1e293b">{{ $task->assignees->count() }}</span>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <div id="taskAttachmentModal" class="task-attachment-modal" hidden>
        <div class="task-attachment-modal-backdrop" data-close-preview></div>
        <div class="task-attachment-modal-card" role="dialog" aria-modal="true" aria-labelledby="taskAttachmentTitle">
            <div class="task-attachment-modal-header"><strong id="taskAttachmentTitle"></strong><button type="button" class="btn-secondary task-attachment-action" data-close-preview title="Cerrar"><i data-lucide="x" style="width:16px;height:16px"></i></button></div>
            <div id="taskAttachmentPreview" class="task-attachment-preview"></div>
        </div>
    </div>

    <style>
        .task-attachment-list { display:flex;flex-direction:column;gap:6px;margin-top:8px; }
        .task-attachment-item { display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:8px;background:rgba(18,63,110,.04);font-size:12px;color:#475569; }
        .task-attachment-item > span { min-width:0;flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
        .task-attachment-item small { color:#94a3b8;white-space:nowrap; }
        .task-attachment-action { padding:5px !important;min-width:28px; }
        .task-comment-files { display:flex;flex-direction:column;gap:5px;margin-top:4px; }
        .task-comment-file { display:flex;align-items:center;gap:7px;padding:6px 8px;border-radius:7px;background:rgba(18,63,110,.04);font-size:11px;color:#475569; }
        .task-comment-file span { flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
        .task-comment-file small { color:#94a3b8;white-space:nowrap; }
        .task-comment-file button { border:0;background:transparent;color:#dc2626;cursor:pointer;font-size:16px;line-height:1;padding:0 3px; }
        .task-attachment-modal { position:fixed;inset:0;z-index:10000;display:grid;place-items:center;padding:20px; }
        .task-attachment-modal[hidden] { display:none; }
        .task-attachment-modal-backdrop { position:absolute;inset:0;background:rgba(15,23,42,.68); }
        .task-attachment-modal-card { position:relative;width:min(900px,100%);height:min(85vh,760px);display:flex;flex-direction:column;background:white;border-radius:14px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.25); }
        .task-attachment-modal-header { display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;border-bottom:1px solid #e2e8f0;color:#1e293b; }
        .task-attachment-preview { flex:1;display:grid;place-items:center;overflow:auto;padding:16px;background:#f8fafc; }
        .task-attachment-preview img { max-width:100%;max-height:100%;object-fit:contain; }
        .task-attachment-preview iframe { width:100%;height:100%;border:0;background:white; }
        .task-attachment-preview pre { width:100%;height:100%;margin:0;white-space:pre-wrap;overflow:auto;background:white;padding:16px;border-radius:8px;color:#1e293b; }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById('taskAttachmentModal');
            const preview = document.getElementById('taskAttachmentPreview');
            const title = document.getElementById('taskAttachmentTitle');
            if (!modal) return;
            const close = () => { modal.hidden = true; preview.innerHTML = ''; };
            modal.querySelectorAll('[data-close-preview]').forEach(button => button.addEventListener('click', close));
            document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
            document.querySelectorAll('[data-preview-url]').forEach(button => button.addEventListener('click', () => {
                const url = button.dataset.previewUrl;
                title.textContent = button.dataset.previewName || 'Vista previa';
                const extension = (button.dataset.previewName || '').split('.').pop().toLowerCase();
                const tag = ['jpg','jpeg','png','gif','webp','svg'].includes(extension) ? 'img' : (extension === 'pdf' ? 'iframe' : 'iframe');
                preview.innerHTML = `<${tag} src="${url}" title="Vista previa"></${tag}>`;
                modal.hidden = false;
            }));
            const commentFiles = document.querySelector('[data-comment-files-input]');
            const commentFileLabel = document.querySelector('[data-comment-files]');
            if (commentFiles && commentFileLabel) {
                let selectedCommentFiles = [];
                const syncCommentFiles = () => {
                    const transfer = new DataTransfer();
                    selectedCommentFiles.forEach(file => transfer.items.add(file));
                    commentFiles.files = transfer.files;
                    commentFileLabel.innerHTML = selectedCommentFiles.map((file, index) => `<div class="task-comment-file"><i data-lucide="paperclip" style="width:13px;height:13px;color:#123f6e"></i><span title="${file.name.replace(/"/g, '&quot;')}">${file.name}</span><small>${(file.size / 1048576).toFixed(1)} MB</small><button type="button" data-remove-comment-file="${index}" aria-label="Quitar ${file.name}">×</button></div>`).join('');
                    commentFileLabel.querySelectorAll('[data-remove-comment-file]').forEach(button => button.addEventListener('click', () => { selectedCommentFiles.splice(Number(button.dataset.removeCommentFile), 1); syncCommentFiles(); }));
                    if (window.lucide) lucide.createIcons();
                };
                commentFiles.addEventListener('change', () => {
                    [...commentFiles.files].forEach(file => {
                        if (!selectedCommentFiles.some(existing => existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified)) selectedCommentFiles.push(file);
                    });
                    syncCommentFiles();
                });
            }
        });
    </script>

    <div style="margin-top:20px">
        <a href="{{ route('tasks.index') }}" class="btn-secondary" style="font-size:13px">
            <i data-lucide="arrow-left" style="width:14px;height:14px"></i> Volver a tareas
        </a>
    </div>

    <script>setTimeout(() => lucide.createIcons(), 300);</script>
    <script>
        document.querySelectorAll('[data-comment-edit-toggle]').forEach(button => button.addEventListener('click', () => {
            const wrapper = button.closest('[style*="border-radius:10px"]');
            const form = wrapper?.querySelector('[data-comment-edit-form]');
            const text = wrapper?.querySelector('[data-comment-text]');
            if (!form || !text) return;
            form.hidden = false;
            form.style.display = 'grid';
            text.hidden = true;
            button.hidden = true;
            form.querySelector('textarea')?.focus();
        }));
        document.querySelectorAll('[data-comment-edit-cancel]').forEach(button => button.addEventListener('click', () => {
            const form = button.closest('[data-comment-edit-form]');
            const wrapper = form?.parentElement;
            if (!form || !wrapper) return;
            form.hidden = true;
            form.style.display = 'none';
            wrapper.querySelector('[data-comment-text]').hidden = false;
            wrapper.querySelector('[data-comment-edit-toggle]').hidden = false;
        }));
        if (window.lucide) lucide.createIcons();
    </script>
</x-layouts.app>
