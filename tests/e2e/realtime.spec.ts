import { test, expect, Page, BrowserContext } from '@playwright/test';
import { execFileSync, spawn, ChildProcess } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { watch } from './watch';
import { realtimeEnv, realtimePort, wsPort } from '../../playwright.config';

/**
 * The optional real time switched on (project realtime): websocket + tabmanager, against
 * engeen_test and a real Centrifugo that this file starts and stops. Every test fails on a JS
 * error, a console error/warning or a failed page asset (watch.ts).
 */
const root = join(__dirname, '..', '..');
const dir = join(root, 'storage', 'temp', 'centrifugo');
const config = join(dir, 'centrifugo.json');
let centrifugo: ChildProcess | null = null;
let ready = '';

/** Starts Centrifugo and waits until its public port answers. */
async function startCentrifugo(): Promise<void> {
  centrifugo = spawn(join(dir, 'centrifugo'), ['-c', config], { stdio: 'ignore' });
  for (let i = 0; i < 50; i++) {
    try {
      // /health is on the internal port (loopback)
      const res = await fetch(`http://127.0.0.1:${wsPort + 1}/health`);
      if (res.ok) return;
    } catch { /* not yet */ }
    await new Promise((r) => setTimeout(r, 200));
  }
  throw new Error('Centrifugo did not start');
}

/** Stops it (as a crash would, for the outage test). */
async function stopCentrifugo(): Promise<void> {
  if (!centrifugo) return;
  const done = new Promise((r) => centrifugo!.once('exit', r));
  centrifugo.kill('SIGKILL');
  await done;
  centrifugo = null;
}

test.beforeAll(async () => {
  if (process.env.E2E_DB !== '1') {
    ready = 'MySQL not reachable: NOT verified';
    return;
  }
  try {
    execFileSync(join(root, 'tests/e2e/get-centrifugo.sh'), { stdio: 'pipe' });
  } catch (e) {
    const reason = (e as { stderr?: Buffer }).stderr?.toString().trim() || String(e);
    ready = `Centrifugo could not be downloaded: NOT verified (${reason.slice(0, 200)})`;
    return;
  }
  mkdirSync(dir, { recursive: true });
  const secrets = join(dir, 'secrets.json');
  writeFileSync(secrets, JSON.stringify({ api_key: realtimeEnv.WEBSOCKET_API_KEY, proxy_secret: realtimeEnv.WEBSOCKET_PROXY_SECRET }), { mode: 0o600 });
  // the same command an app runs (registered only with websocket on)
  execFileSync('php', [
    'bin/engeen', 'websocket:config', `--secrets=${secrets}`,
    `--app-url=http://127.0.0.1:${realtimePort}`, `--origins=http://127.0.0.1:${realtimePort}`,
    `--port=${wsPort}`, `--internal-port=${wsPort + 1}`, `--out=${config}`,
  ], { cwd: root, env: { ...process.env, ...realtimeEnv }, stdio: 'pipe' });
  await startCentrifugo();
});

test.afterAll(async () => {
  await stopCentrifugo();
});

test.beforeEach(async () => {
  test.skip(ready !== '', ready);
  if (!centrifugo) await startCentrifugo();
});

async function login(page: Page): Promise<void> {
  await page.goto('/login');
  await page.locator('#userEmail').fill('alice@engeen.test');
  await page.locator('#userPassword').fill('correct horse');
  await page.getByRole('button', { name: 'Login' }).click();
  await page.waitForURL('**/start');
}

/** A tab of the start page with its websocket connected. */
async function connectedTab(context: BrowserContext): Promise<Page> {
  const page = await context.newPage();
  await page.goto('/start');
  await expect(page.locator('#realtime_status')).toHaveText('connected', { timeout: 15_000 });
  return page;
}

const tabId = (page: Page): Promise<string> => page.evaluate(() => TabManagerClient.tab.id as string);

/** As a hidden tab: the browser says `hidden` and tabmanager stops its heartbeat. */
const hide = (page: Page): Promise<void> => page.evaluate(() => {
  Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => 'hidden' });
  Object.defineProperty(document, 'hidden', { configurable: true, get: () => true });
  document.dispatchEvent(new Event('visibilitychange'));
});

/** Whether the session still keeps the data of a tab (any request runs the cleanup first). */
async function indexed(context: BrowserContext, id: string): Promise<boolean> {
  const res = await context.request.get('/tabs/tab-status', { headers: { 'X-TabManager-TabId': id } });
  return (await res.json()).indexed === true;
}

/** Test database only (engeen_test): the registry stops seeing renewals of that tab. */
function backdateTab(id: string): void {
  execFileSync('php', ['-r', `
    $pdo = new PDO('mysql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT') . ';dbname=engeen_test', getenv('DB_USERNAME'), getenv('DB_PASSWORD'));
    $pdo->prepare('UPDATE ws_tabs SET last_seen = last_seen - 3600 WHERE tab = ?')->execute([$argv[1]]);
  `, id], { env: { ...process.env, ...realtimeEnv } });
}

test('login connects, a server push shows as a toast, logout ends it', async ({ page }) => {
  const problems = watch(page);
  await login(page);
  await expect(page.locator('#realtime_status')).toHaveText('connected', { timeout: 15_000 });

  await page.locator('#realtime_notify').click();
  await expect(page.locator('.swal2-toast').getByText(/Hello from the server/)).toBeVisible({ timeout: 10_000 });

  await page.getByRole('link', { name: 'Logout' }).click();
  await expect(page.getByText('Session terminated')).toBeVisible();
  // the client left before the logout, and the tab was not reported as lost
  expect(await page.evaluate(() => (window as unknown as { EngeenRealtime: { ws: { client: { state: string } } } }).EngeenRealtime.ws.client.state)).toBe('disconnected');
  await expect(page.getByText('This tab lost its data')).toHaveCount(0);
  await page.waitForURL('**/login', { timeout: 10_000 });
  // a guest gets no ticket (the server half: tests/Realtime/RealtimeOnTest.php)
  const ticket = await page.evaluate(async () => (await fetch('/websocket/ticket', {
    method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': Engeen.csrfToken() ?? '' }, body: JSON.stringify({ tab: 'abcdefgh-1234' }),
  })).status);
  expect(ticket).toBe(401);
  expect(problems.filter((p) => !p.includes('status of 401'))).toEqual([]);
});

test('a logout in one tab does not tell the other tabs that they lost their data', async ({ context, page }) => {
  const problems = watch(page);
  await login(page);
  const other = await connectedTab(context);
  const otherProblems = watch(other);

  await page.getByRole('link', { name: 'Logout' }).click();
  await expect(page.getByText('Session terminated')).toBeVisible();
  await page.waitForURL('**/login', { timeout: 10_000 });
  // the server cut every connection of the session (reason `logout`): the bridge lets go of tabmanager
  await expect(other.locator('#realtime_status')).toHaveText('signed out', { timeout: 15_000 });
  await other.waitForTimeout(6000);
  await expect(other.getByText('This tab lost its data')).toHaveCount(0);
  expect([...problems, ...otherProblems].filter((p) => !p.includes('status of 401'))).toEqual([]);
});

test('a tab hidden during a logout in another tab says the session ended, not that it lost its data', async ({ context, page }) => {
  await login(page);
  const other = await connectedTab(context);
  await hide(other);

  await page.getByRole('link', { name: 'Logout' }).click();
  await page.waitForURL('**/login', { timeout: 10_000 });
  await expect(other.locator('#realtime_status')).not.toHaveText('connected', { timeout: 15_000 });
  // back to visible: tabmanager checks its tab against what is now a guest session
  await other.evaluate(() => {
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => 'visible' });
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => false });
    document.dispatchEvent(new Event('visibilitychange'));
  });

  await expect(other.getByText('Your session ended')).toBeVisible({ timeout: 10_000 });
  await expect(other.getByText('This tab lost its data')).toHaveCount(0);
  await other.getByRole('button', { name: 'Sign in' }).click();
  await other.waitForURL('**/login', { timeout: 10_000 });
});

test('a login on another browser signs out the first one', async ({ browser, page }) => {
  await login(page);
  await expect(page.locator('#realtime_status')).toHaveText('connected', { timeout: 15_000 });

  const otherBrowser = await browser.newContext();
  try {
    const second = await otherBrowser.newPage();
    await login(second);
    await expect(second.locator('#realtime_status')).toHaveText('connected', { timeout: 15_000 });

    // one device per user: the server closes the first browser's connection (session_replaced)
    await expect(page.locator('#realtime_status')).toHaveText('signed out', { timeout: 30_000 });
    await expect(page.getByText('This tab lost its data')).toHaveCount(0);
  } finally {
    await otherBrowser.close();
  }
});

test('with Centrifugo stopped the app keeps working', async ({ page }) => {
  const problems = watch(page);
  await login(page);
  await expect(page.locator('#realtime_status')).toHaveText('connected', { timeout: 15_000 });

  await stopCentrifugo();
  await expect(page.locator('#realtime_status')).toHaveText('offline', { timeout: 15_000 });

  // navigation, a fragment view and a publication still answer (it waits in the outbox)
  await page.getByText('Profile').first().click();
  await expect(page.getByRole('heading', { name: 'Profile' })).toBeVisible();
  await page.goto('/start');
  await expect(page.getByRole('link', { name: 'Logout' })).toBeVisible();
  const notify = await page.evaluate(async () => {
    const res = await fetch('/realtime/notify', { method: 'POST', headers: { 'X-Requested-With': 'fetch', 'X-CSRF-Token': Engeen.csrfToken() } });
    return res.status;
  });
  expect(notify).toBe(200);
  expect((await page.request.get('/ready')).status()).toBe(200);
  await page.getByRole('link', { name: 'Logout' }).click();
  await expect(page.getByText('Session terminated')).toBeVisible();

  // the failed websocket attempts are logged by centrifuge-js as console errors: only those
  expect(problems.filter((p) => !/WebSocket connection to 'ws:\/\/127\.0\.0\.1:\d+\/connection\/websocket' failed/.test(p))).toEqual([]);
});

test('a hidden tab that stays connected keeps its session data', async ({ context, page }) => {
  const problems = watch(page);
  await login(page);
  const tab = await connectedTab(context);
  const id = await tabId(tab);

  await hide(tab);
  // marked inactive, as a reload leaves it: without presence the cleanup would remove it
  await context.request.post('/tabs/tab-close', { data: { tab_id: id } });
  // longer than the cleanup (3 s) and a renewal (4 s)
  await page.waitForTimeout(6000);

  expect(await indexed(context, id)).toBe(true);
  await expect(tab.getByText('This tab lost its data')).toHaveCount(0);
  expect(problems).toEqual([]);
});

test('a tab whose data the cleanup removed is told at once (session-lost)', async ({ context, page }) => {
  const problems = watch(page);
  await login(page);
  const tab = await connectedTab(context);
  const tabProblems = watch(tab);
  const id = await tabId(tab);

  await context.request.post('/tabs/tab-close', { data: { tab_id: id } });
  await page.waitForTimeout(4000);   // its last heartbeat is older than the cleanup time

  // the registry stops seeing renewals of it; the next request cleans up. A renewal right in
  // between makes it alive again: retry.
  let removed = false;
  for (let attempt = 0; attempt < 3 && !removed; attempt++) {
    backdateTab(id);
    removed = !(await indexed(context, id));
  }
  expect(removed).toBe(true);

  // through the websocket, without the tab becoming visible again
  await expect(tab.getByText('This tab lost its data')).toBeVisible({ timeout: 5000 });
  expect(await tab.evaluate(() => document.documentElement.dataset.tabSessionLost)).toBe('1');
  expect([...problems, ...tabProblems]).toEqual([]);
});
