import { expect, test } from '@playwright/test';
import { signIn } from './support';

test('an administrator prepares next year from this one, and gives a section its teachers', async ({ page }) => {
  await signIn(page, 'admin@sunrise.test');
  await page.getByRole('link', { name: 'Academic years', exact: true }).click();
  await page.getByRole('button', { name: 'Add year' }).click();
  const name = await page.getByLabel('Name', { exact: true }).inputValue();
  await page.getByRole('button', { name: 'Save year' }).click();
  await expect(page.getByText(`Year "${name}" saved`)).toBeVisible();
  await expect(page.getByRole('row', { name: new RegExp(name) })).toContainText('Not started');

  await page.getByRole('link', { name, exact: true }).click();
  await page.getByRole('button', { name: 'Add classes' }).click();
  await page.getByRole('dialog').getByLabel('Class 11', { exact: true }).check();
  await page.getByRole('dialog').getByLabel('Sections').fill('A, B, a');
  await page.getByRole('dialog').getByRole('button', { name: 'Add classes' }).click();
  await expect(page.getByText('The section name is there twice.')).toBeVisible();
  await page.getByRole('dialog').getByLabel('Sections').fill('Red, Blue');
  await page.getByRole('dialog').getByRole('button', { name: 'Add classes' }).click();
  await expect(page.getByRole('row', { name: /Class 11/ })).toContainText('0 of 2');

  await page.getByRole('link', { name: 'Class 11' }).click();
  await page.getByRole('button', { name: 'Add subjects' }).click();
  await page.getByRole('dialog').getByLabel('Mathematics').check();
  await page.getByRole('dialog').getByRole('button', { name: 'Add subjects' }).click();
  await expect(page.getByRole('button', { name: 'Remove Mathematics' })).toBeVisible();

  await page.getByRole('button', { name: 'Choose class teacher, Section Red' }).click();
  await page.getByRole('dialog').getByLabel('Class teacher').selectOption({ index: 1 });
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await page.getByRole('button', { name: 'Add subject teacher, Section Red' }).click();
  await page.getByRole('dialog').getByLabel('Subject', { exact: true }).selectOption({ label: 'Mathematics' });
  await page.getByRole('dialog').getByLabel('Teacher', { exact: true }).selectOption({ index: 1 });
  await page.getByRole('dialog').getByRole('button', { name: 'Add subject teacher' }).click();
  await expect(page.getByRole('list', { name: 'Subject teachers' })).toContainText('Mathematics');
  // A section with teachers cannot be deleted by mistake; one without can.
  await expect(page.getByRole('button', { name: 'Delete Section Red' })).toHaveCount(0);
  await page.getByRole('button', { name: 'Delete Section Blue' }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click();
  await expect(page.getByText('Section deleted')).toBeVisible();

  // The activity log is the owner's.
  await page.context().clearCookies();
  await signIn(page, 'owner@sunrise.test');
  await page.goto('/audit');
  await expect(page.getByRole('row', { name: /Teacher assigned/ }).first()).toBeVisible();
});

test('a holiday is added, changed and removed; a teacher only reads', async ({ page }) => {
  await signIn(page, 'admin@sunrise.test');
  await page.getByRole('link', { name: 'Holidays', exact: true }).click();
  await page.getByRole('button', { name: 'Add holiday' }).click();
  await page.getByLabel('Name', { exact: true }).fill('Founders Day');
  await page.getByLabel('First day').fill('2026-12-29');
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByRole('row', { name: /Founders Day/ })).toContainText('School holiday');
  await page.getByRole('button', { name: 'Edit Founders Day' }).click();
  await page.getByLabel('Type').selectOption({ label: 'Extra working day' });
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByRole('row', { name: /Founders Day/ })).toContainText('Extra working day');
  await page.getByRole('button', { name: 'Delete Founders Day' }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Delete' }).click();
  await expect(page.getByRole('row', { name: /Founders Day/ })).toHaveCount(0);

  await page.context().clearCookies();
  await signIn(page, 'teacher@sunrise.test');
  await page.goto('/classes');
  await expect(page.getByRole('heading', { level: 1, name: 'Classes' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Add classes' })).toHaveCount(0);
});
