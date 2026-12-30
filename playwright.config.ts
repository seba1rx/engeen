import { defineConfig, devices } from '@playwright/test';

/**
 * Browser checks of the real app, started the way a developer starts it:
 *   php -S 127.0.0.1:<port> -t public bin/router.php
 * against the MySQL database engeen_test (prepared by tests/e2e/global-setup.ts,
 * which refuses any other name). Run: npx playwright test
 *
 * Project no-db: the same app with no database at all (out of the box), on its own
 * server. It needs no MySQL, so it always runs.
 *
 * Project realtime: the optional websocket and tabmanager switched on, on a third server, with a
 * real Centrifugo that tests/e2e/realtime.spec.ts downloads (tests/e2e/get-centrifugo.sh), starts
 * and stops itself on E2E_WS_PORT (internal API on the next port).
 */
const port = Number(process.env.E2E_PORT ?? 8765);
const noDbPort = port + 1;
export const realtimePort = port + 2;
export const wsPort = Number(process.env.E2E_WS_PORT ?? 8771);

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

// test-only secrets of the realtime project (never use them anywhere else)
export const realtimeEnv: Record<string, string> = {
  ...testEnv,
  WEBSOCKET_ENABLED: 'true',
  TABMANAGER_ENABLED: 'true',
  WEBSOCKET_URL: `ws://127.0.0.1:${wsPort}/connection/websocket`,
  WEBSOCKET_API_URL: `http://127.0.0.1:${wsPort + 1}`,
  WEBSOCKET_API_KEY: 'e2e-api-key-0123456789abcdef',
  WEBSOCKET_TICKET_KEY: 'e2e-ticket-key-0123456789abcdef0123456789',
  WEBSOCKET_PROXY_SECRET: 'e2e-proxy-secret-0123456789',
  // short times so the tab cleanup can be seen: renewal every 4 s, cleanup after 3 s
  WEBSOCKET_REFRESH_SECONDS: '4',
  TABMANAGER_CLEANUP_SECONDS: '3',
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
    { name: 'chromium', testIgnore: /(no-db|realtime)\.spec\.ts/, use: { ...devices['Desktop Chrome'] } },
    {
      name: 'realtime',
      testMatch: /realtime\.spec\.ts/,
      use: { ...devices['Desktop Chrome'], baseURL: `http://127.0.0.1:${realtimePort}` },
    },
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
  }, {
    // several workers: the browser, Centrifugo's proxy calls and the tests' requests overlap
    command: `php -S 127.0.0.1:${realtimePort} -t public bin/router.php`,
    url: `http://127.0.0.1:${realtimePort}/health`,
    reuseExistingServer: false,
    env: { ...realtimeEnv, PHP_CLI_SERVER_WORKERS: '4' },
    stdout: 'ignore',
    stderr: 'pipe',
    timeout: 20_000,
  }],
});
