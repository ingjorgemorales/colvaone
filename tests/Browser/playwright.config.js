import { defineConfig } from '@playwright/test';
import { fileURLToPath } from 'node:url';

export default defineConfig({
    testDir: '.', testMatch: 'task-*.spec.js', workers: 1,
    timeout: 45000, reporter: 'list',
    use: { baseURL: 'http://127.0.0.1:8765', channel: 'msedge', headless: true, viewport: { width: 1440, height: 1000 }, trace: 'retain-on-failure' },
    webServer: { command: 'node tests/Browser/start-server.js', cwd: fileURLToPath(new URL('../../', import.meta.url)), url: 'http://127.0.0.1:8765/login', reuseExistingServer: false, timeout: 90000, stderr: 'ignore' },
});
