import { expect, test } from '@playwright/test';
import { signIn } from './support';

test('a family goes from the front desk to a place in a class', async ({ page }) => {
  await signIn(page, 'admin@sunrise.test');
  await page.goto('/applications/papers');
  await page.getByRole('button', { name: 'Add paper' }).click();
  await page.getByLabel('Name', { exact: true }).fill('Transfer certificate');
  await page.getByLabel('From class').selectOption({ label: 'Class 7' });
  await page.getByLabel('To class').selectOption({ label: 'Class 6' });
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByText('Choose the same class or a higher one.')).toBeVisible();
  await page.getByLabel('To class').selectOption({ label: 'Class 8' });
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByRole('row', { name: /Transfer certificate/ })).toContainText('Class 7 to 8');

  await page.getByRole('link', { name: 'Enquiries', exact: true }).click();
  await page.getByRole('button', { name: 'Add enquiry' }).first().click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Child\'s name').fill('Kabir Ansari');
  await dialog.getByLabel('Academic year').selectOption({ index: 1 });
  await dialog.getByLabel('Class', { exact: true }).selectOption({ label: 'Class 7' });
  await dialog.getByLabel('Guardian').fill('Nadeem Ansari');
  await dialog.getByLabel('Phone', { exact: true }).fill('9000077777');
  await dialog.getByLabel('How they reached us').selectOption({ label: 'Came to school' });
  await dialog.getByRole('button', { name: 'Save' }).click();
  await page.getByRole('link', { name: 'Start application for Kabir Ansari' }).click();

  // What the family already told us is filled in.
  await expect(page.getByLabel('First name')).toHaveValue('Kabir');
  await expect(page.getByLabel('Phone', { exact: true })).toHaveValue('9000077777');
  await page.getByLabel('Date of birth').fill('2014-01-09');
  await page.getByLabel('Gender').selectOption({ label: 'Boy' });
  await page.getByLabel('Relation').selectOption({ label: 'Father' });
  await page.getByRole('button', { name: 'Add application' }).click();
  await expect(page).toHaveURL(/\/applications\/\d+/);

  await page.getByRole('button', { name: 'Submit', exact: true }).click();
  await expect(page.getByText('Still to check: Transfer certificate')).toBeVisible();
  await page.getByRole('button', { name: 'Papers are checked' }).click();
  await expect(page.getByText('Check these papers first: Transfer certificate.')).toBeVisible();
  await page.getByLabel('File', { exact: true }).setInputFiles({ name: 'tc.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF') });
  await page.getByRole('button', { name: 'Upload' }).click();
  await page.getByRole('button', { name: 'Mark Transfer certificate as checked' }).click();
  await expect(page.getByText('Still to check: Transfer certificate')).toHaveCount(0);
  await page.getByRole('button', { name: 'Papers are checked' }).click();
  await page.getByRole('button', { name: 'Approve' }).click();
  await page.getByRole('button', { name: 'Enrol' }).click();
  await page.getByRole('dialog').getByLabel('Section').selectOption({ label: 'Class 7 A' });
  await page.getByRole('dialog').getByRole('button', { name: 'Enrol' }).click();
  await page.getByRole('link', { name: 'Open student' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Kabir Ansari' })).toBeVisible();
  await expect(page.getByText('Transfer certificate')).toBeVisible();
});
