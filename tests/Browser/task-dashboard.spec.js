import { test, expect } from '@playwright/test';
import { readFile } from 'node:fs/promises';

async function login(page, assignedOnly = false) {
    await page.route('https://challenges.cloudflare.com/**', (route) => route.abort());
    await page.route('https://fonts.googleapis.com/**', (route) => route.fulfill({ contentType: 'text/css', body: '' }));
    await page.route('https://unpkg.com/lucide@latest', (route) => route.fulfill({ path: 'node_modules/lucide/dist/umd/lucide.js', contentType: 'application/javascript' }));
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.locator('[name="email"]').fill(assignedOnly ? 'calendar-member@example.test' : 'calendar-browser@example.test');
    await page.locator('[name="password"]').fill(assignedOnly ? 'Task-Member-Test-2026!' : 'Calendar-Test-2026!');
    await page.locator('[name="accept_policy"]').check();
    await page.getByRole('button', { name: 'Ingresar', exact: true }).click();
    await page.waitForURL('**/dashboard');
}

test('task module opens dashboard with responsive project and activity cards', async ({ page }) => {
    await login(page);
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.getByRole('link', { name: 'Tareas', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Panorama del equipo' })).toBeVisible();
    await expect(page.locator('.dash-kpi')).toHaveCount(4);
    await expect(page.locator('.dash-project-states .dash-state')).toHaveCount(5);
    await expect(page.locator('.dash-activity-states .dash-state')).toHaveCount(10);
    await expect(page.locator('.dash-project-card')).toHaveCount(3);
    await expect(page.locator('#app-spinner')).toHaveCount(0);
    await page.screenshot({ path: 'storage/framework/testing/task-dashboard-desktop.png', fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.reload();
    await expect(page.locator('#app-spinner')).toHaveCount(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBeTruthy();
    await page.screenshot({ path: 'storage/framework/testing/task-dashboard-mobile.png', fullPage: true });
    await page.getByRole('link', { name: 'Actividades', exact: true }).click();
    await expect(page.locator('.tasks-table')).toBeVisible();
    expect(errors).toEqual([]);
});

test('dashboard filters are preserved in real Excel and PDF downloads without a stuck spinner', async ({ page }) => {
    await login(page);
    await page.goto('/tasks');
    await page.locator('#dash-project').selectOption({ label: 'Proyecto de calendario QA' });
    await page.locator('#dash-activity-state').selectOption('asignada');
    await page.getByRole('button', { name: 'Filtrar', exact: true }).click();
    await expect(page).toHaveURL(/activity_status=asignada/);
    await expect(page.locator('[data-stat="projects"]')).toHaveText('1');
    await expect(page.locator('#app-spinner')).toHaveCount(0);
    await page.locator('.dash-report summary').click();
    for (const [label, extension] of [['Descargar Excel', 'xlsx'], ['Descargar PDF', 'pdf']]) {
        const waiting = page.waitForEvent('download');
        await page.getByRole('link', { name: label, exact: true }).click();
        const download = await waiting;
        const path = `storage/framework/testing/task-dashboard-report.${extension}`;
        await download.saveAs(path);
        expect(download.suggestedFilename()).toMatch(new RegExp(`\\.${extension}$`));
        const bytes = await readFile(path);
        expect(bytes.length).toBeGreaterThan(1000);
        if (extension === 'pdf') expect(bytes.subarray(0, 5).toString()).toBe('%PDF-');
    }
    await expect(page.locator('#app-spinner')).toHaveCount(0);
    await expect(page).toHaveURL(/activity_status=asignada/);
});

test('assigned-only role never sees other project cards or activities from its own group', async ({ page }) => {
    await login(page, true);
    await page.goto('/tasks');
    await expect(page.locator('.dash-project-card').getByRole('link', { name: 'Proyecto asignado QA', exact: true })).toBeVisible();
    await expect(page.getByRole('option', { name: 'Proyecto privado QA', exact: true })).toHaveCount(0);
    await expect(page.getByText('Actividad solo del propietario QA', { exact: true })).toHaveCount(0);
    await expect(page.getByText('Proyecto privado QA', { exact: true })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Nueva actividad', exact: true })).toHaveCount(0);
    await page.getByRole('link', { name: 'Actividades', exact: true }).click();
    await expect(page.getByText('Actividad exclusiva de Daniel QA', { exact: true })).toBeVisible();
    await expect(page.getByText('Actividad solo del propietario QA', { exact: true })).toHaveCount(0);
});

test('dashboard KPI and state cards open filtered lists preserving the selected context', async ({ page }) => {
    test.setTimeout(90000);
    await login(page);
    await page.goto('/tasks');
    await page.locator('#dash-project').selectOption({ label: 'Proyecto de calendario QA' });
    await page.locator('#dash-group').selectOption({ label: 'Equipo QA' });
    await page.locator('#dash-assignee').fill('Clara Pruebas');
    await page.locator('#dash-project-state').selectOption('en_progreso');
    await page.locator('#dash-date-from').fill('2018-01-01');
    await page.locator('#dash-date-to').fill('2030-12-31');
    await page.getByRole('button', { name: 'Filtrar', exact: true }).click();
    await expect(page).toHaveURL(/date_from=2018-01-01/);
    const dashboardUrl = page.url();
    const selectedProject = await page.locator('#dash-project').inputValue();
    const selectedGroup = await page.locator('#dash-group').inputValue();
    for (const card of ['projects', 'activities', 'progress', 'overdue']) {
        await page.goto(dashboardUrl);
        await page.locator(`.dash-kpi[data-card="${card}"]`).click({ position: { x: 10, y: 10 } });
        await expect(page).toHaveURL(card === 'projects' ? /\/tasks-projects\?/ : /\/tasks\/list\?/);
        const params = new URL(page.url()).searchParams;
        expect(params.get('project_id')).toBe(selectedProject);
        expect(params.get('group_id')).toBe(selectedGroup);
        expect(params.get('assignee')).toBe('Clara Pruebas');
        expect(params.get('date_from')).toBe('2018-01-01');
        expect(params.get('date_to')).toBe('2030-12-31');
        if (card === 'projects') {
            await expect(page.locator('.project-table')).toBeVisible();
            await expect(page.getByLabel('Estado', { exact: true })).toHaveValue('en_progreso');
            await page.getByRole('button', { name: 'Buscar', exact: true }).click();
            await expect(page).toHaveURL(/assignee=Clara/);
        } else {
            await expect(page.locator('.tasks-table')).toBeVisible();
            await expect(page.locator('input[name="assignee"]')).toHaveValue('Clara Pruebas');
            if (card === 'progress') await expect(page.getByLabel('Tipo de actividades')).toHaveValue('measurable');
            if (card === 'overdue') await expect(page.getByLabel('Tipo de actividades')).toHaveValue('overdue');
        }
    }
    await page.goto(dashboardUrl);
    await page.getByTitle('Ver actividades: Archivada', { exact: true }).click();
    await expect(page.getByLabel('Estado de actividad', { exact: true })).toHaveValue('archivada');
    expect(new URL(page.url()).searchParams.get('project_id')).toBe(selectedProject);
    await page.goto(dashboardUrl);
    await page.getByTitle('Ver proyectos: En progreso', { exact: true }).click();
    await expect(page.getByLabel('Estado', { exact: true })).toHaveValue('en_progreso');
    await expect(page.locator('input[name="assignee"]')).toHaveValue('Clara Pruebas');
    await page.goto(dashboardUrl);
    await page.getByRole('link', { name: 'Ver actividades retrasadas', exact: true }).focus();
    await page.keyboard.press('Enter');
    await expect(page.getByLabel('Tipo de actividades')).toHaveValue('overdue');
});

test('the whole project card opens its activities while its calendar action stays independent', async ({ page }) => {
    await login(page);
    await page.goto('/tasks?date_from=2018-01-01&date_to=2030-12-31&assignee=Clara%20Pruebas');
    const dashboardUrl = page.url();
    const card = page.locator('.dash-project-card').filter({ hasText: 'Proyecto de calendario QA' });
    const href = await card.locator('h3 a').getAttribute('href');
    await card.click({ position: { x: 8, y: 8 } });
    await expect(page).toHaveURL(href);
    await expect(page.locator('input[name="assignee"]')).toHaveValue('Clara Pruebas');
    await expect(page.locator('input[name="date_from"]')).toHaveValue('2018-01-01');
    await page.goto(dashboardUrl);
    await page.getByRole('link', { name: 'Ver calendario de Proyecto de calendario QA', exact: true }).click();
    await expect(page).toHaveURL(/\/tasks-calendar\?project_id=/);
    await expect(page.locator('#task-calendar')).toBeVisible();
});
