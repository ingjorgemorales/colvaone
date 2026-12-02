<div class="task-attachments-field" data-task-attachments>
    <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:6px">Archivos adjuntos</label>
    <label for="taskAttachments" class="task-upload-button">
        <i data-lucide="paperclip" style="width:16px;height:16px"></i>
        <span>Agregar archivos</span>
        <small>Cualquier formato, máximo 50 MB por archivo</small>
    </label>
    <input id="taskAttachments" name="attachments[]" type="file" multiple hidden>
    <div class="task-selected-files" data-selected-files></div>
</div>
<style>
    .task-upload-button { display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:12px 14px;border:1px dashed rgba(18,63,110,.3);border-radius:10px;background:rgba(18,63,110,.03);color:#123f6e;font-size:13px;font-weight:600;cursor:pointer; }
    .task-upload-button:hover { background:rgba(18,63,110,.07); }
    .task-upload-button small { width:100%;font-size:11px;font-weight:400;color:#94a3b8;margin-left:24px; }
    .task-selected-files { display:flex;flex-direction:column;gap:6px;margin-top:8px; }
    .task-selected-file { display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:8px;background:rgba(18,63,110,.04);font-size:12px;color:#475569; }
    .task-selected-file span { overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1; }
    .task-file-remove { border:0;background:transparent;color:#dc2626;cursor:pointer;padding:2px 5px;font-weight:700; }
</style>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const input = document.getElementById('taskAttachments');
        const list = document.querySelector('[data-selected-files]');
        if (!input || !list) return;
        let files = [];
        const render = () => {
            list.innerHTML = files.map((file, index) => `<div class="task-selected-file"><i data-lucide="file" style="width:14px;height:14px;color:#123f6e"></i><span title="${file.name.replace(/"/g, '&quot;')}">${file.name}</span><small>${(file.size / 1048576).toFixed(1)} MB</small><button type="button" class="task-file-remove" data-remove-file="${index}" aria-label="Quitar ${file.name}">×</button></div>`).join('');
            list.querySelectorAll('[data-remove-file]').forEach(button => button.addEventListener('click', () => { files.splice(Number(button.dataset.removeFile), 1); sync(); }));
            if (window.lucide) lucide.createIcons();
        };
        const sync = () => {
            const transfer = new DataTransfer();
            files.forEach(file => transfer.items.add(file));
            input.files = transfer.files;
            render();
        };
        input.addEventListener('change', () => {
            [...input.files].forEach(file => {
                if (!files.some(existing => existing.name === file.name && existing.size === file.size && existing.lastModified === file.lastModified)) files.push(file);
            });
            sync();
        });
    });
</script>
