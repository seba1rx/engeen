import { test, expect } from '@playwright/test';
import { watch } from './watch';

/**
 * Out of the box: no .env, no database (project no-db in playwright.config.ts).
 * Public pages work through the SPA shell; the demo login explains what it needs.
 * Needs no MySQL: it always runs, and it must pass.
 */
const expectedStatus = (code: string) => (p: string) => !p.includes(code);

test('base route renders the landing', async ({ page }) => {
  const problems = watch(page);
  const res = await page.goto('/');
  expect(res?.status()).toBe(200);
  await expect(page.getByRole('heading', { name: 'Your landing page' })).toBeVisible();
  expect(problems).toEqual([]);
});

test('the Login link of the landing shows the form', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/');
  await page.getByRole('link', { name: 'Login' }).click();
  await expect(page).toHaveURL(/\/login$/);
  await expect(page.locator('#login_form input[type=password]')).toBeVisible();
  expect(problems).toEqual([]);
});

test('the landing has no Home link (it is the home)', async ({ page }) => {
  await page.goto('/');
  await expect(page.locator('header nav a')).toHaveText(['Documentation', 'Login']);
});

test('the Documentation link renders every section, and the brand goes back', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/');
  await page.getByRole('link', { name: 'Documentation' }).click();
  await expect(page.getByRole('heading', { name: 'Engeen documentation' })).toBeVisible();

  const sections = page.locator('section.docs-section');
  await expect(sections).toHaveCount(16);
  await expect(page.locator('#docs-nav a')).toHaveCount(16);
  for (const id of ['quick-start', 'routing', 'views', 'sessions', 'security', 'database', 'tools', 'deploy']) {
    await expect(page.locator(`#${id} h2`)).toBeVisible();
  }
  // code samples are text: Twig syntax inside them is shown, not executed
  await expect(page.locator('#quick-start')).toContainText('{% for report in reports %}');
  await expect(page.locator('#sessions')).toContainText('ExhaustSessionAdmin');
  await expect(page.locator('#tools')).toContainText('StringTool::getStringAfterFirst');

  // every code block says where it goes: a file (with its path), the terminal, or what it is
  const unlabeled = await page.locator('.docs-content pre').evaluateAll((pres) =>
    pres.filter((pre) => !pre.previousElementSibling?.classList.contains('code-label')).map((pre) => pre.textContent?.slice(0, 60)));
  expect(unlabeled).toEqual([]);
  await expect(page.locator('#quick-start .code-label', { hasText: '.env' }).first()).toContainText('project root');
  // namespaces in the labels keep their backslashes (a single \\ in a Twig string is eaten: ExhaustExceptions...)
  const mangled = (await page.locator('.docs-content .code-label').allTextContents()).filter((t) => /\b(Exhaust|App)(Exceptions|Http|Response|Support|Models|Controllers|Middlewares|Jobs|Tools|Cache|Logging|Security|DB|Seeders|Config|Health|Queue|Session(?!Admin))[A-Z]/.test(t));
  expect(mangled).toEqual([]);

  // the demo template sources are shown as text: no tag of them becomes an element, and PHP tags survive
  await expect(page.locator('#views details pre code')).toHaveCount(5);
  expect(await page.locator('#views details pre code *').count()).toBe(0);
  await expect(page.locator('#views details', { hasText: 'Piston' }).locator('code').last()).toContainText('<?php');
  await expect(page.locator('#views details', { hasText: 'Twig' }).locator('code').last()).toContainText('<h5 class="card-title">{{ title }}</h5>');

  await page.getByRole('link', { name: 'Engeen', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Your landing page' })).toBeVisible();
  expect(problems).toEqual([]);
});

test('the template engine demo renders and escapes with all five engines', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/documentation');
  for (const engine of ['twig', 'blade', 'smarty', 'plates', 'piston']) {
    await page.locator(`[data-engine=${engine}]`).click();
    const demo = page.locator('#engine_demo');
    await expect(demo.locator('h5')).toHaveText(`Rendered with ${engine[0].toUpperCase()}${engine.slice(1)}`);
    await expect(demo.locator('li')).toHaveCount(3);
    await expect(demo.locator('code')).toHaveText('<script>alert("xss")</script>');   // shown as text
    expect(await demo.innerHTML()).not.toContain('<script>');
  }
  expect(problems).toEqual([]);
});

test('a deep link to a documentation fragment loads the page around it', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/documentation/engines/smarty');
  await expect(page.getByRole('heading', { name: 'Engeen documentation' })).toBeVisible();
  await expect(page.locator('#engine_demo h5')).toHaveText('Rendered with Smarty');
  expect(problems).toEqual([]);
});

test('an unknown template engine answers 404', async ({ request }) => {
  const r = await request.get('/documentation/engines/jinja', { headers: { 'X-Requested-With': 'fetch' } });
  expect(r.status()).toBe(404);
});

test('the demo login says the database is not configured (no 500)', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/login');
  await page.locator('#userEmail').fill('alice@engeen.test');
  await page.locator('#userPassword').fill('correct horse');
  const [res] = await Promise.all([
    page.waitForResponse((r) => r.url().endsWith('/login') && r.request().method() === 'POST'),
    page.getByRole('button', { name: 'Login' }).click(),
  ]);
  expect(res.status()).toBe(503);
  await expect(page.locator('.swal2-popup')).toContainText('Database not configured');
  await expect(page.locator('#login_form')).toBeVisible();
  expect(problems.filter(expectedStatus('503'))).toEqual([]);
});

test('a protected deep link goes to the login form', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/start');
  await expect(page).toHaveURL(/\/login$/);
  await expect(page.locator('#login_form')).toBeVisible();
  expect(problems.filter(expectedStatus('401'))).toEqual([]);
});

test('an unknown path shows the 404 dialog', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/this-does-not-exist');
  await expect(page.locator('.swal2-popup')).toContainText('Not Found');
  // NotFound answers 404 + a dialog + a log line ("Route not found"): both expected here
  expect(problems.filter(expectedStatus('404')).filter((p) => !p.includes('Route not found'))).toEqual([]);
});

test('health and readiness answer 200', async ({ request }) => {
  expect((await request.get('/health')).status()).toBe(200);
  expect((await request.get('/ready')).status()).toBe(200);
});

test('a toast of a response stays on screen (Commands::toast and popToast in a script)', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/documentation');
  // the documentation shows Commands::toast(), which travels as the "toast" command
  await expect(page.locator('#controllers td code', { hasText: "Commands::toast('success'" })).toHaveCount(1);

  for (const [response, text] of [
    [{ toast: { success: { title: 'Saved by command', duration: 3000, position: 'top-end' } } }, 'Saved by command'],
    [{ script: "Engeen.popToast.success({ title: 'Saved by script', duration: 3000 })" }, 'Saved by script'],
  ] as const) {
    // as a request with showLoading: the loading dialog is open when the answer is handled
    await page.evaluate(() => Engeen._dialogDriver.loading());
    await page.evaluate((r) => Engeen.executeCommands(r), response);
    await page.waitForTimeout(500);   // engeen.js closes the loading dialog after the commands: the toast must survive
    await expect(page.locator('.swal2-toast')).toContainText(text);
    await page.evaluate(() => Swal.close());
  }

  // a response without toast or dialog still closes the loading dialog of its own request (exhaust 1.9.1+:
  // executeCommands() called directly closes it only with its third argument, as Engeen.request does)
  await page.evaluate(() => Engeen._dialogDriver.loading());
  await page.evaluate(() => Engeen.executeCommands({ console_log: 'done' }, null, true));
  await expect(page.locator('.swal2-popup')).toBeHidden();
  expect(problems).toEqual([]);
});

test('a POST without a valid CSRF token answers 419 and the expired dialog', async ({ page }) => {
  const problems = watch(page);
  await page.goto('/login');
  const meta = page.locator('meta[name=csrf-token]');
  const token = await meta.getAttribute('content');

  // a request that does not come from engeen.js (no token) is refused before the controller
  const status = await page.evaluate(async () => (await fetch('/login', {
    method: 'POST', headers: { 'X-Requested-With': 'fetch', 'Content-Type': 'application/json' }, body: '{}',
  })).status);
  expect(status).toBe(419);

  // the guest keeps its token across navigations (sessionadmin >= 3.0.4)
  await page.reload();
  await expect(meta).toHaveAttribute('content', token!);

  // a forged token in the page: the form answers 419 with the dialog and stays on /login
  await page.evaluate(() => document.querySelector('meta[name=csrf-token]')!.setAttribute('content', 'f'.repeat(64)));
  await page.locator('#userEmail').fill('alice@engeen.test');
  await page.locator('#userPassword').fill('correct horse');
  await page.getByRole('button', { name: 'Login' }).click();
  await expect(page.locator('.swal2-popup')).toContainText('Page Expired');
  await expect(page).toHaveURL(/\/login$/);

  // "Reload" loads the page again, with the session's real token
  await page.evaluate(() => { (window as any).__before = 1; });
  await page.getByRole('button', { name: 'Reload' }).click();
  await page.waitForFunction(() => (window as any).__before === undefined);
  await expect(meta).toHaveAttribute('content', token!);
  expect(problems.filter(expectedStatus('419'))).toEqual([]);
});
