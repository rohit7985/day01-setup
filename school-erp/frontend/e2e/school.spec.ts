import { expect, test } from '@playwright/test';
import { emailedLink, signIn } from './support';

test('an owner invites a librarian, who joins with only that access and can be suspended', async ({ page, browser }) => {
  await signIn(page, 'owner@sunrise.test');
  await page.getByRole('link', { name: 'People', exact: true }).click();
  await page.getByRole('button', { name: 'Invite person' }).click();
  await page.getByLabel('Full name').fill('Nandini Rao');
  await page.getByLabel('Email', { exact: true }).fill('nandini@sunrise.test');
  await page.getByRole('button', { name: 'Send invitation' }).click();
  await expect(page.getByText('Choose at least one.')).toBeVisible();
  await page.getByLabel('Librarian').check();
  await page.getByRole('button', { name: 'Send invitation' }).click();
  await expect(page.getByText('Invitation sent to nandini@sunrise.test')).toBeVisible();
  await expect(page.getByRole('row', { name: /Nandini Rao/ })).toContainText('Pending');

  const context = await browser.newContext();
  const guest = await context.newPage();
  await guest.goto(await emailedLink('nandini@sunrise.test', '/accept-invite'));
  await expect(guest.getByRole('heading', { name: /Join Sunrise/ })).toBeVisible();
  await guest.getByLabel('New password', { exact: true }).fill('Nandini12345');
  await guest.getByLabel('New password again').fill('Nandini12345');
  await guest.getByRole('button', { name: 'Accept invitation' }).click();
  await expect(guest.getByText('This password is too easy to guess.')).toBeVisible();
  await guest.getByLabel('New password', { exact: true }).fill('copper kettle monsoon 9');
  await guest.getByLabel('New password again').fill('copper kettle monsoon 9');
  await guest.getByRole('button', { name: 'Accept invitation' }).click();
  await expect(guest.getByRole('heading', { name: 'You are in' })).toBeVisible();
  await signIn(guest, 'nandini@sunrise.test', 'copper kettle monsoon 9');
  await expect(guest.getByRole('heading', { name: 'Hello, Nandini Rao' })).toBeVisible();
  await expect(guest.getByRole('link', { name: 'People', exact: true })).toHaveCount(0);
  await guest.goto('/people');
  await expect(guest.getByText('You do not have access to this')).toBeVisible();

  await page.getByRole('tab', { name: 'People' }).click();
  await page.getByLabel('Search by name or email').fill('nandini');
  await page.getByRole('button', { name: 'Suspend Nandini Rao' }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Suspend' }).click();
  await expect(page.getByRole('row', { name: /Nandini Rao/ })).toContainText('Suspended');
  // Suspension ends their session at once, and signing in again opens nothing.
  await guest.goto('/dashboard');
  await expect(guest).toHaveURL(/\/login/);
  await signIn(guest, 'nandini@sunrise.test', 'copper kettle monsoon 9');
  await expect(guest.getByText('No school yet')).toBeVisible();
  await context.close();
});

test('an owner builds a role and it appears for invitations', async ({ page }) => {
  await signIn(page, 'owner@sunrise.test');
  await page.getByRole('link', { name: 'Roles', exact: true }).click();
  await page.getByRole('link', { name: 'Create role' }).click();
  await page.getByLabel('Role name').fill('Front desk');
  await page.getByRole('button', { name: 'Create role' }).click();
  await expect(page.getByText('Choose at least one permission.')).toBeVisible();
  await page.getByLabel('View enquiries').check();
  await page.getByRole('button', { name: 'Create role' }).click();
  await expect(page.getByText('Role "Front desk" saved')).toBeVisible();
  await page.goto('/people');
  await page.getByRole('button', { name: 'Invite person' }).click();
  await expect(page.getByLabel('Front desk')).toBeVisible();
});

test('profile, logo and settings are saved and survive a reload', async ({ page }) => {
  await signIn(page, 'admin@greenvalley.test');
  await page.goto('/school');
  await page.getByLabel('PIN code').fill('12');
  await page.getByRole('button', { name: 'Save profile' }).click();
  await expect(page.getByText('Enter a 6-digit PIN code.')).toBeVisible();
  await page.getByLabel('PIN code').fill('226010');
  await page.getByRole('button', { name: 'Save profile' }).click();
  await expect(page.getByText('School profile saved')).toBeVisible();
  await page.locator('input[type=file]').setInputFiles({ name: 'crest.png', mimeType: 'image/png', buffer: await page.screenshot({ clip: { x: 0, y: 0, width: 64, height: 64 } }) });
  await expect(page.getByText('Logo updated')).toBeVisible();
  await expect.poll(() => page.locator('aside img').evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);

  await page.goto('/settings');
  await page.getByLabel('Saturday').uncheck();
  await page.getByRole('button', { name: 'Save settings' }).click();
  await expect(page.getByText('Settings saved')).toBeVisible();
  await page.reload();
  await expect(page.getByLabel('Friday')).toBeChecked();
  await expect(page.getByLabel('Saturday')).not.toBeChecked();
  await page.goto('/school');
  await expect(page.getByLabel('PIN code')).toHaveValue('226010');
});
