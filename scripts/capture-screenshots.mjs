// Marketing/documentation screenshots for the store listing.
// Not part of the Playwright test suite (no .spec suffix).
//
// Usage:
//   node scripts/capture-screenshots.mjs
// Requires a seeded server at http://127.0.0.1:8001 (see tests-e2e/README or
// `php artisan migrate --seed && php artisan db:seed --class=E2eSeeder`).
import { chromium } from '@playwright/test';
import { mkdir } from 'node:fs/promises';

const BASE = process.env.SHOT_BASE_URL || 'http://127.0.0.1:8001';
const OUT = 'docs/screenshots';
const EMAIL = process.env.SHOT_EMAIL || 'e2e@invocely.test';
const PASSWORD = process.env.SHOT_PASSWORD || 'password';

const DESKTOP_PAGES = [
  ['dashboard', '/dashboard'],
  ['invoices', '/invoices'],
  ['invoice-create', '/invoices/create'],
  ['quotes', '/quotes'],
  ['clients', '/clients'],
  ['reports-cashflow', '/reports/cashflow'],
  ['profile-notifications', '/profile', '[data-push-root]'],
  ['notifications', '/notifications'],
];

const PUBLIC_PAGES = [
  ['landing', '/'],
  ['pricing', '/pricing'],
];

await mkdir(OUT, { recursive: true });

const browser = await chromium.launch();
const errors = [];

async function shoot(context, name, path, selector) {
  const page = await context.newPage();
  page.on('console', (m) => { if (m.type() === 'error') errors.push(`${name}: ${m.text()}`); });
  await page.goto(BASE + path, { waitUntil: 'networkidle' });
  if (selector) {
    await page.locator(selector).first().scrollIntoViewIfNeeded();
  }
  await page.waitForTimeout(250);
  await page.screenshot({ path: `${OUT}/${name}.png` });
  await page.close();
}

// Desktop, authenticated
const desktop = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const login = await desktop.newPage();
await login.goto(BASE + '/login', { waitUntil: 'networkidle' });
await login.fill('#email', EMAIL);
await login.fill('#password', PASSWORD);
await login.click('form button[type="submit"]');
await login.waitForURL(/dashboard/, { timeout: 20000 });
await login.close();

for (const [name, path, selector] of DESKTOP_PAGES) await shoot(desktop, name, path, selector);
if (process.env.SHOT_KEEP_AUTH === '1') {
  // cookie state is only kept in memory; nothing to persist
}
await desktop.close();

// Public pages
const guest = await browser.newContext({ viewport: { width: 1440, height: 900 } });
for (const [name, path] of PUBLIC_PAGES) await shoot(guest, name, path);
await guest.close();

// Mobile dashboard
const mobile = await browser.newContext({
  viewport: { width: 390, height: 844 },
  deviceScaleFactor: 2,
  isMobile: true,
  hasTouch: true,
});
const mlogin = await mobile.newPage();
await mlogin.goto(BASE + '/login', { waitUntil: 'networkidle' });
await mlogin.fill('#email', EMAIL);
await mlogin.fill('#password', PASSWORD);
await mlogin.click('form button[type="submit"]');
await mlogin.waitForURL(/dashboard/, { timeout: 20000 });
await mlogin.close();
await shoot(mobile, 'dashboard-mobile', '/dashboard');
await mobile.close();

await browser.close();

if (errors.length) {
  console.error('Console errors captured:\n' + errors.join('\n'));
  process.exitCode = 1;
} else {
  console.log(`Screenshots written to ${OUT}`);
}
