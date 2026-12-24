<script>
function initializeTaskProject() {
    const project = document.getElementById('task-project');
    const group = document.getElementById('groupSelect');
    const hidden = document.createElement('input');
    hidden.type = 'hidden';
    hidden.name = 'group_id';
    group.after(hidden);
    group.disabled = true;
    group.removeAttribute('name');
    const sync = () => {
        const groupId = project.selectedOptions[0]?.dataset.group || '';
        group.value = groupId;
        hidden.value = groupId;
        loadGroupMembers(groupId);
    };
    project.addEventListener('change', sync);
    sync();
}
</script>
