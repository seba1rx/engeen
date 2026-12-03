import { Page, ConsoleMessage } from '@playwright/test';

/**
 * Problems of a page: JS errors, console errors and failed (>= 400) page assets.
 * A route that "answers 200" but renders a broken page is still broken.
 */
export function watch(page: Page): string[] {
  const problems: string[] = [];
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`));
  page.on('console', (m: ConsoleMessage) => {
    if (m.type() === 'error') problems.push(`console.error: ${m.text()}`);
    if (m.type() === 'warning') problems.push(`console.warning: ${m.text()}`);
    // Engeen.console.warning/error print through console.log ("%c WARNING %c text")
    if (m.type() === 'log' && /^%c (WARNING|ERROR) %c/.test(m.text())) problems.push(`engeen: ${m.text().replace(/%c/g, '').trim()}`);
  });
  page.on('response', (r) => {
    const type = r.request().resourceType();
    if (r.status() >= 400 && ['script', 'stylesheet', 'image', 'font'].includes(type)) {
      problems.push(`${r.status()} ${type} ${r.url()}`);
    }
  });
  return problems;
}
