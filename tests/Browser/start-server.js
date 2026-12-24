import { spawn, spawnSync } from 'node:child_process';
import { resolve } from 'node:path';

const env = {
    ...process.env, APP_ENV: 'local', APP_URL: 'http://127.0.0.1:8765',
    DB_CONNECTION: 'sqlite', DB_DATABASE: resolve('storage/framework/testing/calendar-browser.sqlite'), DB_URL: '',
    SESSION_DRIVER: 'file', SESSION_COOKIE: 'calendar_browser_test', CACHE_STORE: 'array',
    QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array', BROADCAST_CONNECTION: 'null',
};
const php = process.env.PHP_BINARY || 'php';
const setup = spawnSync(php, ['tests/Browser/setup.php'], { env, stdio: 'inherit' });
if (setup.status !== 0) process.exit(setup.status || 1);
const server = spawn(php, ['-S', '127.0.0.1:8765', '-t', resolve('public'), resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], { cwd: resolve('public'), env, stdio: 'inherit' });
server.on('exit', (code) => process.exit(code || 0));
process.on('SIGTERM', () => server.kill());
process.on('SIGINT', () => server.kill());
