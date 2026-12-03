import { defineConfig, devices } from '@playwright/test';

/**
 * Browser checks of the real app, started the way a developer starts it:
 *   php -S 127.0.0.1:<port> -t public bin/router.php
 * against the MySQL database engeen_test (prepared by tests/e2e/global-setup.ts,
 * which refuses any other name). Run: npx playwright test
 *
 * Project no-db: the same app with no database at all (out of the box), on its own
 * server. It needs no MySQL, so it always runs.
 */
const port = Number(process.env.E2E_PORT ?? 8765);
const noDbPort = port + 1;

export const testEnv: Record<string, string> = {
  APP_ENV: 'testing',
  DB_HOST: process.env.TEST_DB_HOST ?? '127.0.0.1',
  DB_PORT: process.env.TEST_DB_PORT ?? '3306',
  DB_DATABASE: 'engeen_test',
  DB_USERNAME: process.env.TEST_DB_USERNAME ?? 'root',
  DB_PASSWORD: process.env.TEST_DB_PASSWORD ?? 'password',
  LOGIN_THROTTLE_ATTEMPTS: '5',
  LOGIN_THROTTLE_PER_IP: '50',
};

export default defineConfig({
  testDir: 'tests/e2e',
  globalSetup: './tests/e2e/global-setup.ts',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [['list']],
  use: {
    baseURL: `http://127.0.0.1:${port}`,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    { name: 'chromium', testIgnore: /no-db\.spec\.ts/, use: { ...devices['Desktop Chrome'] } },
    {
      name: 'no-db',
      testMatch: /no-db\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], baseURL: `http://127.0.0.1:${noDbPort}` },
    },
  ],
  webServer: [{
    command: `php -S 127.0.0.1:${port} -t public bin/router.php`,
    url: `http://127.0.0.1:${port}/health`,
    reuseExistingServer: false,
    env: testEnv,
    stdout: 'ignore',
    stderr: 'pipe',
    timeout: 20_000,
  }, {
    command: `php -S 127.0.0.1:${noDbPort} -t public bin/router.php`,
    url: `http://127.0.0.1:${noDbPort}/health`,
    reuseExistingServer: false,
    // empty DB_* win over a developer's .env (the env repository is immutable)
    env: { APP_ENV: 'local', DB_DATABASE: '', DB_USERNAME: '', DB_PASSWORD: '' },
    stdout: 'ignore',
    stderr: 'pipe',
    timeout: 20_000,
  }],
});
