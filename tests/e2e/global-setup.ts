import { execFileSync } from 'node:child_process';
import { rmSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { testEnv } from '../../playwright.config';

/**
 * Fresh engeen_test (drops its tables, migrates, inserts the test users) and empty caches.
 * When MySQL is not reachable, E2E_DB=0: the tests that need it are SKIPPED with that
 * reason (a skipped test is NOT a verified one), the others still run.
 */
export default function globalSetup(): void {
  const root = join(__dirname, '..', '..');
  for (const dir of ['storage/cache', 'storage/templates_compile']) {
    for (const f of readdirSync(join(root, dir))) {
      if (f !== '.gitkeep') rmSync(join(root, dir, f), { recursive: true, force: true });
    }
  }
  try {
    const out = execFileSync('php', [join(root, 'tests/Support/prepare_db.php')], {
      cwd: root,
      env: { ...process.env, ...testEnv },
      encoding: 'utf8',
      stdio: ['ignore', 'pipe', 'pipe'],
    });
    process.env.E2E_DB = out.includes('ok') ? '1' : '0';
  } catch (e) {
    const msg = String((e as { stderr?: string }).stderr ?? e);
    if (!/Connection refused|getaddrinfo|No such host|timed out/i.test(msg)) throw e;
    process.env.E2E_DB = '0';
    console.warn('\n!!! MySQL is not reachable: tests that need the database will be SKIPPED, not verified.\n');
  }
}
