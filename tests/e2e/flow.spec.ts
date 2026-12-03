import { test, expect, Page } from '@playwright/test';
import { execFileSync } from 'node:child_process';
import { watch } from './watch';
import { testEnv } from '../../playwright.config';

/**
 * The demo flow in a real browser, with the database engeen_test. Every test fails
 * on a JS error, a console error/warning, or a failed page asset (see watch.ts).
 */
const needsDb = (): void => test.skip(process.env.E2E_DB !== '1', 'MySQL not reachable: NOT verified');

async function login(page: Page, email = 'alice@engeen.test', password = 'correct horse'): Promise<void> {
  await page.goto('/login');
  await page.locator('#userEmail').fill(email);
  await page.locator('#userPassword').fill(password);
  await page.getByRole('button', { name: 'Login' }).click();
}

test('base route renders the landing', async ({ page }) => {
  const problems = watch(page);
  const res = await page.goto('/');
  expect(res?.status()).toBe(200);
  await expect(page.getByRole('heading', { name: 'Your landing page' })).toBeVisible();
  expect(problems).toEqual([]);
});

test('landing Login link shows the login form', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/');
  await page.getByRole('link', { name: 'Login' }).click();
  await expect(page.locator('#login_form')).toBeVisible();
  expect(problems).toEqual([]);
});

test('wrong credentials keep the typed email after the dialog', async ({ page }) => {
  needsDb();
  const problems = watch(page);
  await login(page, 'alice@engeen.test', 'nope');
  await expect(page.getByText('Wrong credentials')).toBeVisible();
  await expect(page.locator('.swal2-confirm')).not.toHaveText('Log in');
  await page.waitForTimeout(6000);   // longer than the timer of a guard's 401 dialog
  await expect(page).toHaveURL(/\/login$/);
  await expect(page.locator('#userEmail')).toHaveValue('alice@engeen.test');
  expect(problems.filter((p) => !p.includes('401'))).toEqual([]);
});

test('wrong password shows an error and stays on the login form', async ({ page }) => {
  needsDb();
  const problems = watch(page);
  await login(page, 'alice@engeen.test', 'nope');
  await expect(page.getByText('Wrong credentials')).toBeVisible();
  await expect(page.locator('#login_form')).toBeVisible();
  // the 401 of the login is expected: only asset failures and JS errors count
  expect(problems.filter((p) => !p.includes('401'))).toEqual([]);
});

test('login reaches the start page, profile loads, logout ends the session', async ({ page }) => {
  needsDb();
  const problems = watch(page);
  await login(page);
  await page.waitForURL('**/start');
  await expect(page.getByRole('link', { name: 'Logout' })).toBeVisible();

  await page.getByText('Profile').first().click();
  await expect(page.getByRole('heading', { name: 'Profile' })).toBeVisible();

  await page.getByRole('link', { name: 'Logout' }).click();
  await expect(page.getByText('Session terminated')).toBeVisible();

  // the session is over: the protected view answers 401 (expected, the only allowed console line)
  // and the shell sends the browser back to /login
  await page.goto('/start');
  await page.waitForURL('**/login');
  expect(problems.filter((p) => !p.includes('status of 401'))).toEqual([]);
});

test('with a session, a reload or deep link on a fragment view shows it inside the start page', async ({ page }) => {
  needsDb();
  const problems = watch(page);
  await login(page);
  await page.waitForURL('**/start');

  for (const [path, heading] of [['/profile', 'Profile'], ['/users/1/edit', 'Edit user']]) {
    await page.goto(path);
    await expect(page.getByRole('heading', { name: heading })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Logout' })).toBeVisible();   // the layout is there
    await page.reload();
    await expect(page.getByRole('heading', { name: heading })).toBeVisible();
  }
  expect(problems).toEqual([]);
});

test('deep link to a protected view without session goes to login', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/start');
  await page.waitForURL('**/login');
  await expect(page.locator('#login_form')).toBeVisible();
  expect(problems.filter((p) => !p.includes('401'))).toEqual([]);
});

test('unknown path shows the not-found dialog', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/does-not-exist');
  await expect(page.getByText('Not Found', { exact: true })).toBeVisible();
  // NotFound answers 404 + a dialog + a log line ("Route not found"): both expected here
  expect(problems.filter((p) => !p.includes('404') && !p.includes('Route not found'))).toEqual([]);
});

test('documentation route renders', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/documentation');
  await expect(page.locator('body')).not.toBeEmpty();
  expect(problems).toEqual([]);
});

test('a double submit of the login sends one request and the login still succeeds', async ({ page }) => {
  needsDb();
  const problems = watch(page);
  const posts: string[] = [];
  page.on('request', (r) => { if (r.method() === 'POST' && r.url().endsWith('/login')) posts.push(r.url()); });

  await page.goto('/login');
  await page.locator('#userEmail').fill('alice@engeen.test');
  await page.locator('#userPassword').fill('correct horse');
  // two submits before the first answer arrives
  await page.locator('#login_form').evaluate((f: HTMLFormElement) => { f.requestSubmit(); f.requestSubmit(); });
  await expect(page.getByText('Logged in!')).toBeVisible();
  // during the success dialog the form can not be sent again (the CSRF token was rotated)
  await expect(page.locator('#userPassword')).toBeDisabled();
  await expect(page.locator('#login_form button[type=submit]')).toBeDisabled();   // (the modal makes the page aria-hidden)
  await page.waitForURL('**/start');

  expect(posts).toHaveLength(1);
  await expect(page.getByText('expired', { exact: false })).toHaveCount(0);
  expect(problems).toEqual([]);
});

test('the token of the guest is refused after the login (419)', async ({ page }) => {
  needsDb();
  const problems = watch(page);
  await page.goto('/login');
  const guestToken = await page.evaluate(() => Engeen.csrfToken());
  await page.locator('#userEmail').fill('alice@engeen.test');
  await page.locator('#userPassword').fill('correct horse');
  await page.getByRole('button', { name: 'Login' }).click();
  await page.waitForURL('**/start');

  const statuses = await page.evaluate(async (old) => {
    const send = (token: string) => fetch('/logout', { method: 'POST', headers: { 'X-Requested-With': 'fetch', 'X-CSRF-Token': token, 'Content-Type': 'application/json' }, body: '{}' });
    return { old: (await send(old)).status, current: Engeen.csrfToken() !== old };
  }, guestToken);

  expect(statuses).toEqual({ old: 419, current: true });
  // still logged in: the refused request did not log out
  await page.goto('/profile');
  await expect(page.getByRole('heading', { name: 'Profile' })).toBeVisible();
  expect(problems.filter((p) => !p.includes('status of 419'))).toEqual([]);   // the refused request
});

test('too many failed logins answer 429 with a dialog', async ({ page }) => {
  needsDb();
  const problems = watch(page);
  // its own email: the counters of the other tests are not touched (LOGIN_THROTTLE_ATTEMPTS=5)
  for (let i = 1; i <= 5; i++) {
    await login(page, 'throttle-e2e@engeen.test', `wrong ${i}`);
    await expect(page.getByText('Wrong credentials')).toBeVisible();
  }
  const answer = page.waitForResponse((r) => r.url().endsWith('/login') && r.request().method() === 'POST');
  await login(page, 'throttle-e2e@engeen.test', 'wrong 6');
  expect((await answer).status()).toBe(429);
  await expect(page.getByText('Too many attempts')).toBeVisible();
  expect(problems.filter((p) => !p.includes('status of 401') && !p.includes('status of 429'))).toEqual([]);
});

test('/ready checks the database and answers 200', async ({ request }) => {
  needsDb();
  const res = await request.get('/ready');
  expect(res.status()).toBe(200);
  const body = await res.json();
  expect(body.status).toBe('ok');
  expect(body.checks.database.ok).toBe(true);
  expect(body.checks.database.skipped).toBeUndefined();   // it really ran SELECT 1
});

for (const [how, close] of [
  ['Enter', async (page: Page) => page.keyboard.press('Enter')],
  ['Escape', async (page: Page) => page.keyboard.press('Escape')],
  ['its button', async (page: Page) => page.locator('.swal2-confirm').click()],
] as const) {
  test(`closing the "Logged in!" dialog early with ${how} still reaches /start`, async ({ page }) => {
    needsDb();
    const problems = watch(page);
    await page.goto('/login');
    await page.locator('#userEmail').fill('alice@engeen.test');
    await page.locator('#userPassword').fill('correct horse');
    await page.locator('#userPassword').press('Enter');
    await expect(page.getByText('Logged in!')).toBeVisible();
    await close(page);
    await page.waitForURL('**/start', { timeout: 3000 });
    await expect(page.getByRole('link', { name: 'Logout' })).toBeVisible();
    expect(problems).toEqual([]);
  });
}

/** Runs SQL on engeen_test (the only database the tests may touch) and returns the first column. */
function sql(query: string): string {
  const dsn = `mysql:host=${testEnv.DB_HOST};port=${testEnv.DB_PORT};dbname=engeen_test`;
  return execFileSync('php', ['-r', '$p = new PDO($argv[1], $argv[2], $argv[3]); echo (string) $p->query($argv[4])?->fetchColumn();',
    dsn, testEnv.DB_USERNAME, testEnv.DB_PASSWORD, query]).toString();
}

test('a session older than the last password change goes to /login', async ({ page }) => {
  needsDb();
  const problems = watch(page);
  const before = sql("SELECT credential_version FROM users WHERE email = 'alice@engeen.test'");
  await login(page);
  await page.waitForURL('**/start');

  // the password changed elsewhere: the version grows, this session is now outdated
  sql("UPDATE users SET credential_version = credential_version + 1 WHERE email = 'alice@engeen.test'");
  try {
    await page.goto('/profile');
    await page.waitForURL('**/login');
    await expect(page.locator('#login_form')).toBeVisible();
  } finally {
    sql(`UPDATE users SET credential_version = ${Number(before)} WHERE email = 'alice@engeen.test'`);
  }
  expect(problems.filter((p) => !p.includes('status of 401'))).toEqual([]);
});
test('inside the app, the 401 of an outdated session leads to /login however its dialog closes', async ({ page }) => {
  needsDb();
  for (const close of [
    async () => page.keyboard.press('Escape'),
    async () => page.locator('.swal2-confirm').click(),
  ]) {
    const problems = watch(page);
    const before = sql("SELECT credential_version FROM users WHERE email = 'alice@engeen.test'");
    await login(page);
    await page.waitForURL('**/start');
    sql("UPDATE users SET credential_version = credential_version + 1 WHERE email = 'alice@engeen.test'");
    try {
      await page.getByText('Profile').first().click();   // a fetch inside the app, not a navigation
      await expect(page.getByText('The session ended because the credentials changed')).toBeVisible();
      await close();
      await page.waitForURL('**/login', { timeout: 3000 });
      await expect(page.locator('#login_form')).toBeVisible();
    } finally {
      sql(`UPDATE users SET credential_version = ${Number(before)} WHERE email = 'alice@engeen.test'`);
    }
    // the refused fetch and the error log line exhaust sends with the dialog
    expect(problems.filter((p) => !p.includes('status of 401') && !p.includes('ERROR  401 The session ended because the credentials changed'))).toEqual([]);
  }
});

test('Escape on the logout dialog still goes to /login', async ({ page }) => {
  needsDb();
  const problems = watch(page);
  await login(page);
  await page.waitForURL('**/start');
  await page.getByRole('link', { name: 'Logout' }).click();
  await expect(page.getByText('Session terminated')).toBeVisible();
  await page.keyboard.press('Escape');
  await page.waitForURL('**/login', { timeout: 3000 });
  await expect(page.locator('#login_form')).toBeVisible();
  expect(problems).toEqual([]);
});

test('a logged-in user who opens /login lands on /start', async ({ page }) => {
  needsDb();
  const problems = watch(page);
  await login(page);
  await page.waitForURL('**/start');
  await page.goto('/login');
  await page.waitForURL('**/start', { timeout: 3000 });
  await expect(page.getByRole('link', { name: 'Logout' })).toBeVisible();
  expect(problems).toEqual([]);
});
