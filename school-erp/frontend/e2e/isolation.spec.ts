import { expect, test } from '@playwright/test';
import { signIn } from './support';

test('one person in two schools sees each school alone', async ({ page, context }) => {
  await signIn(page, 'shared@demo.test');
  const choose = async (name: RegExp) => {
    await page.getByRole('button', { name: /Switch school/ }).click();
    await page.getByRole('menuitemradio', { name }).click();
    await expect(page.locator('#content')).toContainText(name);
  };
  await choose(/Sunrise/);
  // Principal here: may see people. All of them belong to this school.
  await page.goto('/people');
  await expect(page.getByRole('row', { name: /owner@sunrise\.test/ })).toBeVisible();
  await expect(page.getByText(/@greenvalley\.test/)).toHaveCount(0);

  // A second tab moves to the other school, where the same person is only a teacher.
  const second = await context.newPage();
  await second.goto('/dashboard');
  await second.getByRole('button', { name: /Switch school/ }).click();
  await second.getByRole('menuitemradio', { name: /Green Valley/ }).click();
  await expect(second.locator('#content')).toContainText('Green Valley');
  await expect(second.getByRole('link', { name: 'People', exact: true })).toHaveCount(0);

  // The first tab must notice, not show one school's screen filled from the other.
  await page.getByLabel('Search by name or email').fill('owner');
  await expect(page.getByRole('button', { name: /Now: Green Valley/ })).toBeVisible();
  await expect(page.getByText('owner@sunrise.test')).toHaveCount(0);
});

test('the server refuses a school the person did not switch to', async ({ page }) => {
  await signIn(page, 'owner@sunrise.test');
  const result = await page.evaluate(async () => {
    const headers = { 'X-Client': 'web', Accept: 'application/json', 'Content-Type': 'application/json' };
    const me = await (await fetch('/api/v1/auth/me', { headers })).json();
    const other = me.data.active_school.school.id === 1 ? 2 : 1;
    const read = await fetch(`/api/v1/members?school_id=${other}`, { headers });
    const move = await fetch('/api/v1/auth/switch-tenant', { method: 'POST', headers, body: JSON.stringify({ school_id: other }) });
    const forged = await fetch('/api/v1/auth/logout', { method: 'POST' });
    return { read: read.status, readBody: await read.text(), move: move.status, forged: forged.status };
  });
  expect(result).toMatchObject({ read: 403, move: 403, forged: 401 });
  expect(result.readBody).not.toContain('greenvalley');
});
