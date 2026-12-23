import { defineConfig, devices } from '@playwright/test';

// The suite runs against its own database, which it rebuilds each time. The name guard keeps it off any other.
const database = process.env.E2E_DB_DATABASE ?? 'school_erp_e2e';
if (!/(e2e|test)/.test(database)) throw new Error(`Refusing to run end-to-end tests on database "${database}".`);

const apiPort = 8010;
const webPort = 5181;
const channel = process.env.E2E_BROWSER_CHANNEL ?? 'chrome';
const env = {
  ...process.env as Record<string, string>, APP_ENV: 'local', APP_DEBUG: 'false', DB_CONNECTION: 'mysql', DB_DATABASE: database, QUEUE_CONNECTION: 'sync', CACHE_STORE: 'file',
  MAIL_MAILER: 'log', MAIL_LOG_CHANNEL: 'mail', MAIL_LOG_FILE: 'mail-e2e.log', LOG_CHANNEL: 'single', FRONTEND_URL: `http://localhost:${webPort}`, HASH_DRIVER: 'argon2id', LOGIN_MAX_FAILURES_PER_IP: '100', AUTH_REQUESTS_PER_MINUTE: '1000',
  PHP_CLI_SERVER_WORKERS: '4',
};

export default defineConfig({
  testDir: './e2e',
  timeout: 40_000,
  expect: { timeout: 10_000 },
  workers: 2,
  forbidOnly: !!process.env.CI,
  retries: 0,
  reporter: [['list']],
  use: { baseURL: `http://localhost:${webPort}`, trace: 'retain-on-failure', locale: 'en-IN', ...(channel ? { channel } : {}) },
  projects: [
    { name: 'desktop', use: { ...devices['Desktop Chrome'], ...(channel ? { channel } : {}) } },
  ],
  webServer: [
    {
      command: `php artisan migrate:fresh --seed --force && php artisan cache:clear && cd public && exec php -S 127.0.0.1:${apiPort} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
      cwd: '../backend', env, url: `http://127.0.0.1:${apiPort}/api/v1/health`, timeout: 90_000, reuseExistingServer: false,
    },
    { command: `npx vite build && npx vite preview --port ${webPort}`, env: { ...env, API_TARGET: `http://127.0.0.1:${apiPort}` }, url: `http://localhost:${webPort}`, timeout: 90_000, reuseExistingServer: false },
  ],
});
