import { test, expect } from '@playwright/test';

test.beforeEach(async ({ page }) => {
    // The isolated local app does not use Turnstile; avoid waiting on its unused CDN script.
    await page.route('https://challenges.cloudflare.com/**', (route) => route.abort());
    await page.route('https://fonts.googleapis.com/**', (route) => route.fulfill({ contentType: 'text/css', body: '' }));
    await page.route('https://unpkg.com/lucide@latest', (route) => route.fulfill({ path: 'node_modules/lucide/dist/umd/lucide.js', contentType: 'application/javascript' }));
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.locator('[name="email"]').fill('calendar-browser@example.test');
    await page.locator('[name="password"]').fill('Calendar-Test-2026!');
    await page.locator('[name="accept_policy"]').check();
    await page.getByRole('button', { name: 'Ingresar', exact: true }).click();
    await page.waitForURL('**/dashboard');
});

test('monthly weekly daily agenda, filters, settings, and desktop/mobile layout', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto('/tasks-calendar');
    await expect(page.locator('.fc-dayGridMonth-view')).toBeVisible();
    await expect(page.getByLabel('Colores por estado').locator('li')).toHaveCount(7);
    await expect(page.getByLabel('Colores por estado')).toContainText('Finalizada / Completada');
    await expect(page.locator('.fc-event-title').filter({ hasText: 'Actividad QA de varios dias' }).first()).toBeVisible();
    await expect(page.locator('#app-spinner')).toHaveCount(0);
    await page.screenshot({ path: 'storage/framework/testing/calendar-desktop.png', fullPage: true });
    await page.getByRole('button', { name: 'Semana', exact: true }).click();
    await expect(page.locator('.fc-dayGridWeek-view')).toBeVisible();
    await page.getByRole('button', { name: 'Dia', exact: true }).click();
    await expect(page.locator('.fc-dayGridDay-view')).toBeVisible();
    await page.getByRole('button', { name: 'Agenda', exact: true }).click();
    await expect(page.locator('.fc-listWeek-view')).toBeVisible();
    await page.getByRole('button', { name: 'Mes', exact: true }).click();
    await page.locator('#calendar-person').fill('nadie-coincide');
    await expect(page.locator('#calendar-feedback')).toHaveText('No hay actividades en este rango.');
    await page.locator('#calendar-person').fill('Clara');
    await expect(page.locator('#calendar-feedback')).toContainText('1 actividades');
    await page.locator('#calendar-weekends').uncheck();
    await page.reload();
    await expect(page.locator('#calendar-weekends')).not.toBeChecked();
    await page.locator('#calendar-weekends').check();
    await page.setViewportSize({ width: 390, height: 844 });
    await page.reload();
    await expect(page.locator('#sidebar')).toHaveClass(/mobile-closed/);
    await expect(page.locator('.fc-dayGridMonth-view')).toBeVisible();
    await expect(page.locator('#app-spinner')).toHaveCount(0);
    await expect(page.locator('#calendar-feedback')).toContainText('1 actividades');
    await page.screenshot({ path: 'storage/framework/testing/calendar-mobile.png', fullPage: true });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBeTruthy();
    expect(errors).toEqual([]);
});

test('dragging an activity saves its inclusive range', async ({ page }) => {
    await page.goto('/tasks-calendar');
    const now = new Date();
    const targetDate = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-16`;
    const event = page.locator('.fc-event-title').filter({ hasText: 'Actividad QA de varios dias' }).first();
    await expect(event).toBeVisible();
    const box = await event.boundingBox();
    const destination = await page.locator(`.fc-daygrid-day[data-date="${targetDate}"]`).boundingBox();
    const request = page.waitForRequest((req) => req.url().endsWith('/schedule') && req.method() === 'PATCH');
    await page.mouse.move(box.x + 15, box.y + box.height / 2);
    await page.mouse.down();
    await page.mouse.move(destination.x + 20, destination.y + 40, { steps: 20 });
    await page.mouse.up();
    const saved = await request;
    expect(saved.postDataJSON().start_date).toBe(targetDate);
    expect(saved.postDataJSON().end_date).toBe(targetDate.slice(0, 8) + '18');
    await expect(page.locator('#calendar-feedback')).toContainText('actividades');
});

test('reschedule through dialog and recover after a rejected save', async ({ page }) => {
    await page.goto('/tasks-calendar');
    await page.locator('.fc-event-title').filter({ hasText: 'Actividad QA de varios dias' }).first().click();
    await expect(page.locator('#calendar-activity-dialog')).toBeVisible();
    await page.locator('#calendar-start').fill('2020-01-01');
    await page.locator('#calendar-end').fill('2020-01-03');
    await page.route('**/tasks/*/schedule', (route) => route.fulfill({ status: 422, contentType: 'application/json', body: JSON.stringify({ message: 'Validacion de prueba' }) }), { times: 1 });
    await page.locator('#calendar-save-dates').click();
    await expect(page.locator('#calendar-dialog-feedback')).toHaveText('Validacion de prueba');
    await expect(page.locator('#calendar-save-dates')).toBeEnabled();
    await page.locator('#calendar-save-dates').click();
    await expect(page.locator('#calendar-activity-dialog')).not.toBeVisible();
    await page.locator('#calendar-date').fill('2020-01-01');
    await expect(page.locator('.fc-event-title').filter({ hasText: 'Actividad QA de varios dias' }).first()).toBeVisible();
    await expect(page.locator('#app-spinner')).toHaveCount(0);
});

test('new activity selects project group and historical dates and allows multiple people', async ({ page }) => {
    await page.goto('/tasks/create?project_id=1&start_date=2020-01-02');
    await expect(page.locator('#task-project')).toHaveValue('1');
    await expect(page.locator('#groupSelect')).toBeDisabled();
    await expect(page.locator('#groupSelect')).toHaveValue('1');
    await expect(page.locator('#membersContainer input[type="checkbox"]')).toHaveCount(2);
    await expect(page.locator('#startDate')).toHaveValue('2020-01-02');
    await expect(page.locator('#startDate')).not.toHaveAttribute('min');
    await page.locator('#startDate').fill('2019-01-01');
    await page.locator('#endDate').fill('2019-01-03');
    await expect(page.locator('#endDate')).toHaveValue('2019-01-03');
    await page.locator('[name="title"]').fill('Actividad creada desde navegador');
    for (const box of await page.locator('#membersContainer input[type="checkbox"]').all()) await box.check();
    await page.getByRole('button', { name: 'Crear tarea', exact: true }).click();
    await page.waitForURL('**/tasks');
    await page.getByRole('link', { name: 'Actividades', exact: true }).click();
    await expect(page.locator('.task-title-link').filter({ hasText: 'Actividad creada desde navegador' }).first()).toBeVisible();
});
