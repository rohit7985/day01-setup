import { expect, test } from '@playwright/test';
import { demoPassword, emailedLink, signIn } from './support';

test('a wrong password is explained and nothing opens', async ({ page }) => {
  await page.goto('/people?q=meera');
  await expect(page).toHaveURL(/\/login\?next=/);
  await page.getByLabel('Email').fill('hr@sunrise.test');
  await page.getByLabel('Password', { exact: true }).fill('not the password');
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page.getByRole('alert')).toContainText('The email or password is incorrect.');
  await page.getByLabel('Password', { exact: true }).fill(demoPassword);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(page).toHaveURL(/\/people\?q=meera/);
});

test('the session is out of reach of scripts, and ends on sign-out', async ({ page, context }) => {
  await signIn(page, 'accounts@sunrise.test');
  const cookie = (await context.cookies()).find(({ name }) => name === 'erp_token');
  expect(cookie).toMatchObject({ httpOnly: true, secure: true, sameSite: 'Strict' });
  expect(await page.evaluate(() => document.cookie + JSON.stringify({ ...localStorage }))).not.toContain('erp_token');
  await page.getByRole('button', { name: /Account menu/ }).click();
  await page.getByRole('menuitem', { name: 'Sign out' }).click();
  await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible();
  // The old cookie value is dead on the server too, not only removed from the browser.
  expect((await context.request.get('/api/v1/auth/me', { headers: { Cookie: `erp_token=${cookie!.value}` } })).status()).toBe(401);
});

test('the language follows the person to their next visit', async ({ page, browser }) => {
  await signIn(page, 'teacher@greenvalley.test');
  const saved = page.waitForResponse((response) => response.url().endsWith('/auth/profile') && response.ok());
  await page.getByRole('button', { name: /switch to Hindi/ }).click();
  await expect(page.getByRole('link', { name: 'डैशबोर्ड' })).toBeVisible();
  await saved;
  const other = await browser.newPage();
  await signIn(other, 'teacher@greenvalley.test');
  await expect(other.getByRole('link', { name: 'डैशबोर्ड' })).toBeVisible();
  await expect(other.locator('html')).toHaveAttribute('lang', 'hi');
  await other.close();
});

test('a forgotten password is reset from the emailed link, once', async ({ page }) => {
  await page.goto('/forgot-password');
  await page.getByLabel('Email').fill('parent@greenvalley.test');
  await page.getByRole('button', { name: 'Send reset link' }).click();
  await expect(page.getByRole('heading', { name: 'Check your email' })).toBeVisible();
  const link = await emailedLink('parent@greenvalley.test', '/reset-password');
  await page.goto(link);
  await page.getByLabel('New password', { exact: true }).fill('mango river lantern 42');
  await page.getByLabel('New password again').fill('mango river lantern 42');
  await page.getByRole('button', { name: 'Save new password' }).click();
  await expect(page.getByRole('heading', { name: 'Password changed' })).toBeVisible();
  await signIn(page, 'parent@greenvalley.test', 'mango river lantern 42');
  await page.goto('/');
  await page.goto(link);
  await page.getByLabel('New password', { exact: true }).fill('another good phrase 77');
  await page.getByLabel('New password again').fill('another good phrase 77');
  await page.getByRole('button', { name: 'Save new password' }).click();
  await expect(page.getByText(/expired or was already used/)).toBeVisible();
});
