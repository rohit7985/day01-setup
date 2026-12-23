import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { signIn } from './support';

const pages = ['dashboard', 'students', 'attendance', 'attendance/corrections', 'enquiries', 'applications', 'applications/papers', 'reports', 'reports/register', 'classes', 'subjects', 'academic-years', 'holidays', 'people', 'people?tab=invitations', 'roles', 'roles/new', 'school', 'branches', 'settings', 'subscription', 'support', 'audit', 'account'];

async function check(page: Page, path: string, shot: string): Promise<void> {
  await page.goto(`/${path}`);
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  await expect(page.getByRole('status').filter({ hasText: /Loading|लोड/ })).toHaveCount(0);
  // A page this person may not open would pass every check below without being checked at all.
  await expect(page.getByRole('heading', { name: /You do not have access|आपको इसकी अनुमति नहीं है/ })).toHaveCount(0);
  // A sentence shown without its values.
  await expect(page.locator('body')).not.toContainText('{{');
  await page.screenshot({ path: shot, fullPage: true });
  const { violations } = await new AxeBuilder({ page }).analyze();
  expect(violations.map(({ id, nodes }) => `${path} ${id}: ${nodes[0]?.html}`)).toEqual([]);
  expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${path} scrolls sideways`).toBeLessThanOrEqual(0);
}

for (const [name, viewport, theme, hindi] of [
  ['desktop', { width: 1280, height: 850 }, 'light', false],
  ['phone, dark, Hindi', { width: 360, height: 740 }, 'dark', true],
] as const) {
  test(`every school page: ${name}`, async ({ page }, info) => {
    test.setTimeout(150_000);
    const shot = (path: string) => info.outputPath(`${path.replace(/\W+/g, '-')}.png`);
    await page.setViewportSize(viewport);
    await page.addInitScript(([value, language]) => { localStorage.setItem('erp.theme', value!); if (language) localStorage.setItem('erp.locale', language); }, [theme, hindi ? 'hi' : '']);
    for (const path of ['login', 'forgot-password', 'accept-invite']) await check(page, path, shot(path));
    // A separate person, because the language is remembered for the account.
    if (hindi) {
      await page.goto('/login');
      await page.getByLabel('ईमेल').fill('owner@greenvalley.test');
      await page.getByLabel('पासवर्ड', { exact: true }).fill('Chalk-Board-2026');
      await page.getByRole('button', { name: 'साइन इन करें', exact: true }).click();
      await page.getByRole('button', { name: /खाता मेनू|Account menu/ }).waitFor();
      if (await page.locator('html').getAttribute('lang') === 'en') await page.request.patch('/api/v1/auth/profile', { headers: { 'X-Client': 'web' }, data: { locale: 'hi' } });
    } else {
      await signIn(page, 'owner@sunrise.test');
    }
    for (const path of pages) await check(page, path, shot(path));
    await page.goto('/classes');
    await page.locator('main a[href^="/classes/"]').first().click();
    await expect(page).toHaveURL(/\/classes\/\d+/);
    await check(page, new URL(page.url()).pathname.slice(1), shot('class'));
    // One record of each kind, found through its list.
    await page.goto('/students');
    await page.locator('main a[href^="/students/"]:not([href*="new"], [href*="import"])').first().click();
    await expect(page).toHaveURL(/\/students\/\d+/);
    await check(page, new URL(page.url()).pathname.slice(1), shot('student'));
    await page.goto('/attendance');
    await page.locator('main a[href*="?date="]').first().click();
    await expect(page).toHaveURL(/\/attendance\/\d+/);
    const day = new URL(page.url()).pathname.slice(1);
    await check(page, day, shot('day'));
    await check(page, `${day}/month`, shot('month'));
    // The owner only looks; the forms belong to the office.
    await page.context().clearCookies();
    await page.request.post('/api/v1/auth/login', { headers: { 'X-Client': 'web' }, data: { email: hindi ? 'admin@greenvalley.test' : 'admin@sunrise.test', password: 'Chalk-Board-2026' } });
    if (hindi) await page.request.patch('/api/v1/auth/profile', { headers: { 'X-Client': 'web' }, data: { locale: 'hi' } });
    for (const path of ['students/new', 'students/import', 'applications/new', 'promotion', day]) await check(page, path, shot(`office-${path}`));
    if (hindi) await page.request.patch('/api/v1/auth/profile', { headers: { 'X-Client': 'web' }, data: { locale: 'en' } });
  });
}

test('the phone menu works from the keyboard', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 740 });
  await signIn(page, 'principal@sunrise.test');
  await page.getByRole('button', { name: 'Open menu' }).press('Enter');
  await expect(page.getByRole('dialog', { name: 'Menu' })).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await expect(page.getByRole('button', { name: 'Open menu' })).toBeFocused();
});
