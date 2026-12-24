import { Calendar } from '@fullcalendar/core';
import esLocale from '@fullcalendar/core/locales/es';
import dayGridPlugin from '@fullcalendar/daygrid';
import interactionPlugin from '@fullcalendar/interaction';
import listPlugin from '@fullcalendar/list';

const root = document.getElementById('task-calendar-root');
const field = (id) => document.getElementById(id);
const feedback = field('calendar-feedback');
const project = field('calendar-project');
const person = field('calendar-person');
const dialog = field('calendar-activity-dialog');
let settings = {};
try { settings = JSON.parse(localStorage.getItem('taskCalendarSettings') || '{}'); } catch { /* Defaults remain available. */ }
if (!settings || typeof settings !== 'object') settings = {};
const views = ['dayGridMonth', 'dayGridWeek', 'dayGridDay', 'listWeek'];
let pending = false;
let deliveryWarning = '';
let selectedEvent;
const message = (text, error = false) => {
    feedback.textContent = text;
    feedback.style.color = error ? '#b91c1c' : '#047857';
};
const saveSettings = () => {
    try { localStorage.setItem('taskCalendarSettings', JSON.stringify(settings)); } catch { /* Storage may be unavailable. */ }
};
const dateString = (date) => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
const taskEnd = (event) => {
    const end = new Date(event.end || event.start);
    if (event.end) end.setDate(end.getDate() - 1);
    return dateString(end);
};
async function persistDates(event, start, end) {
    const response = await fetch(event.extendedProps.schedule_url, {
        method: 'PATCH', credentials: 'same-origin', signal: AbortSignal.timeout(20000),
        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify({ start_date: start, end_date: end }),
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'No se pudieron guardar las fechas.');
    return data;
}
async function moveEvent(info) {
    if (pending) { info.revert(); return; }
    pending = true;
    message('Guardando fechas...');
    try {
        const data = await persistDates(info.event, dateString(info.event.start), taskEnd(info.event));
        deliveryWarning = data.notification_warning || '';
        message(deliveryWarning || data.message, Boolean(deliveryWarning));
    } catch (error) {
        info.revert();
        message(error.message, true);
    } finally {
        pending = false;
        calendar.refetchEvents();
    }
}
const calendar = new Calendar(field('task-calendar'), {
    plugins: [dayGridPlugin, interactionPlugin, listPlugin], locale: esLocale,
    initialView: views.includes(settings.view) ? settings.view : 'dayGridMonth',
    firstDay: settings.firstDay === 0 ? 0 : 1, weekends: settings.weekends !== false,
    headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,dayGridWeek,dayGridDay,listWeek' },
    buttonText: { today: 'Hoy', month: 'Mes', week: 'Semana', day: 'Dia', list: 'Agenda' },
    height: 'auto', dayMaxEvents: 4, fixedWeekCount: false, eventResizableFromStart: true, eventInteractive: true,
    eventAllow: () => !pending,
    events: async (info, success, failure) => {
        feedback.textContent = 'Cargando actividades...';
        const url = new URL(root.dataset.eventsUrl, window.location.origin);
        url.searchParams.set('start', info.startStr);
        url.searchParams.set('end', info.endStr);
        if (project.value) url.searchParams.set('project_id', project.value);
        const people = [...field('calendar-people').options];
        const match = people.find((option) => option.value === person.value);
        if (match) url.searchParams.set('user_id', match.dataset.id);
        else if (person.value.trim()) url.searchParams.set('user_search', person.value.trim());
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(20000) });
            if (!response.ok) throw new Error('No se pudieron cargar las actividades.');
            const events = await response.json();
            success(events);
            const countMessage = events.length ? `${events.length} actividades en este rango.` : 'No hay actividades en este rango.';
            message(deliveryWarning ? `${countMessage} ${deliveryWarning}` : countMessage, Boolean(deliveryWarning));
        } catch (error) { failure(error); message(error.message, true); }
    },
    datesSet: (info) => { settings.view = info.view.type; saveSettings(); },
    dateClick: (info) => {
        if (root.dataset.canCreate !== '1') return;
        const url = new URL(root.dataset.createUrl, window.location.origin);
        url.searchParams.set('start_date', info.dateStr);
        if (project.value) url.searchParams.set('project_id', project.value);
        window.location.assign(url);
    },
    eventClick: ({ event }) => {
        selectedEvent = event;
        const props = event.extendedProps;
        field('calendar-activity-title').textContent = event.title;
        field('calendar-activity-project').textContent = props.project || 'Sin proyecto';
        field('calendar-activity-people').textContent = props.assignees.join(', ');
        field('calendar-activity-status').textContent = props.status;
        field('calendar-start').value = dateString(event.start);
        field('calendar-end').value = taskEnd(event);
        for (const id of ['calendar-start', 'calendar-end']) field(id).disabled = !event.startEditable;
        field('calendar-save-dates').hidden = !event.startEditable;
        field('calendar-view-activity').href = props.show_url;
        field('calendar-edit-activity').hidden = !props.edit_url;
        if (props.edit_url) field('calendar-edit-activity').href = props.edit_url;
        field('calendar-dialog-feedback').textContent = '';
        dialog.showModal();
    },
    eventDidMount: ({ el, event }) => { el.title = `${event.title} | ${event.extendedProps.project || ''} | ${event.extendedProps.assignees.join(', ')}`; },
    eventDrop: moveEvent, eventResize: moveEvent,
});
field('calendar-weekends').checked = settings.weekends !== false;
field('calendar-first-day').value = settings.firstDay === 0 ? '0' : '1';
field('calendar-weekends').addEventListener('change', (e) => { settings.weekends = e.target.checked; calendar.setOption('weekends', settings.weekends); saveSettings(); });
field('calendar-first-day').addEventListener('change', (e) => { settings.firstDay = Number(e.target.value); calendar.setOption('firstDay', settings.firstDay); saveSettings(); });
project.addEventListener('change', () => {
    calendar.refetchEvents();
    const url = new URL(window.location.href);
    project.value ? url.searchParams.set('project_id', project.value) : url.searchParams.delete('project_id');
    history.replaceState({}, '', url);
    if (field('calendar-new')) field('calendar-new').href = `${root.dataset.createUrl}?project_id=${encodeURIComponent(project.value)}`;
});
let searchTimer;
person.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => calendar.refetchEvents(), 300); });
field('calendar-date').addEventListener('change', (e) => { if (e.target.value) calendar.gotoDate(e.target.value); });
field('calendar-dialog-close').addEventListener('click', () => dialog.close());
field('calendar-dates-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (pending || !selectedEvent) return;
    pending = true;
    const button = field('calendar-save-dates');
    button.disabled = true;
    field('calendar-dialog-feedback').textContent = 'Guardando fechas...';
    try {
        const data = await persistDates(selectedEvent, field('calendar-start').value, field('calendar-end').value);
        deliveryWarning = data.notification_warning || '';
        dialog.close();
        message(deliveryWarning || data.message, Boolean(deliveryWarning));
        calendar.refetchEvents();
    } catch (error) { field('calendar-dialog-feedback').textContent = error.message; }
    finally { pending = false; button.disabled = false; }
});
calendar.render();
