import './bootstrap';

import Alpine from 'alpinejs';
import focus from '@alpinejs/focus';

Alpine.plugin(focus);

window.Alpine = Alpine;

Alpine.start();

if (document.getElementById('task-calendar-root')) {
    import('./task-calendar');
}
