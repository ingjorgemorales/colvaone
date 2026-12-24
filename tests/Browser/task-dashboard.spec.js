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
