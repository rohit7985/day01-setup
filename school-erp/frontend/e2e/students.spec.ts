import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { signIn } from './support';

test('the office admits a child, corrects the record, and records a leaving', async ({ page }) => {
  await signIn(page, 'admin@sunrise.test');
  const admit = async () => {
    await page.goto('/students/new');
    await page.getByLabel('First name').fill('Tara');
    await page.getByLabel('Last name').fill('Mishra');
    await page.getByLabel('Date of birth').fill('2015-02-03');
    await page.getByLabel('Gender').selectOption({ label: 'Girl' });
    await page.getByLabel('Section', { exact: true }).selectOption({ label: 'Class 8 B' });
    await page.getByLabel('Full name').fill('Rekha Mishra');
    await page.getByLabel('Relation').selectOption({ label: 'Mother' });
    await page.getByLabel('Phone', { exact: true }).fill('9000011111');
  };
  await admit();
  // Nothing is agreed on the family's behalf.
  for (const box of await page.getByRole('group', { name: 'The guardian agrees to' }).getByRole('checkbox').all()) await expect(box).not.toBeChecked();
  await page.getByLabel('Phone', { exact: true }).fill('12');
  await page.getByRole('button', { name: 'Add student' }).click();
  await expect(page.getByText('Enter a 10-digit phone number.')).toBeVisible();
  await page.getByLabel('Phone', { exact: true }).fill('9000011111');
  await page.getByLabel('Keeping the child\'s school record').check();
  await page.getByRole('button', { name: 'Add student' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Tara Mishra' })).toBeVisible();
  await expect(page.getByText(/Given on .* by Rekha Mishra/)).toHaveCount(1);
  const first = page.url();

  await admit();
  await page.getByRole('button', { name: 'Add student' }).click();
  await page.getByRole('alert').getByRole('button', { name: 'It is another child, add anyway' }).click();
  await expect(page).not.toHaveURL(first);
  await expect(page.getByRole('link', { name: 'Tara Mishra' })).toBeVisible(); // linked as a sister through the same mother

  await page.getByRole('button', { name: 'Edit details' }).click();
  await page.getByLabel('First name').fill('Tina');
  await page.getByLabel('Town or city').fill('Jaunpur');
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Tina Mishra' })).toBeVisible();
  await page.getByRole('button', { name: 'Change section' }).click();
  await page.getByRole('dialog').getByLabel('Section').selectOption({ label: 'Class 8 A' });
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByText('Class 8 A', { exact: true })).toBeVisible();

  await page.getByLabel('Name of the paper').fill('Birth certificate');
  await page.getByLabel('File', { exact: true }).setInputFiles({ name: 'birth.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF') });
  await page.getByRole('button', { name: 'Upload' }).click();
  const download = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Download Birth certificate' }).click();
  expect((await download).suggestedFilename()).toBe('birth-certificate.pdf');

  await page.getByRole('button', { name: 'Mark as left' }).click();
  await page.getByLabel('What happened').selectOption({ label: 'Transferred' });
  await page.getByLabel('Last day').fill(new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date()));
  await page.getByLabel('Reason').fill('Moved to Lucknow');
  await page.getByRole('dialog').getByRole('button', { name: 'Mark as left' }).click();
  await expect(page.getByText(/Moved to Lucknow/)).toBeVisible();
  await page.goto('/reports/register?kind=left');
  await expect(page.getByRole('row', { name: /Tina Mishra/ })).toContainText('Moved to Lucknow');
});

test('a list from Excel is checked first, then added', async ({ page }) => {
  await signIn(page, 'admin@sunrise.test');
  await page.getByRole('link', { name: 'Students', exact: true }).first().click();
  await page.getByRole('link', { name: 'Import from Excel' }).click();
  const template = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Download blank sheet' }).click();
  expect(readFileSync(await (await template).path()).subarray(0, 2).toString()).toBe('PK'); // a real .xlsx

  const rows = ['First name,Last name,Date of birth,Gender,Class,Section,Guardian name,Relation,Guardian mobile', 'Zoya,Ansari,05/06/2014,Girl,Class 7,B,Salma Ansari,mother,9000055555', 'Wrong,Row,31/02/2014,Girl,Class 7,Z,Nobody,mother,12'];
  await page.getByLabel('Excel or CSV file').setInputFiles({ name: 'list.csv', mimeType: 'text/csv', buffer: Buffer.from(rows.join('\n')) });
  await page.getByRole('button', { name: 'Check file' }).click();
  await expect(page.getByText('1 of 2 rows are ready to add.')).toBeVisible();
  await expect(page.getByRole('row', { name: /Wrong Row/ })).toContainText('There is no section Z');
  await page.getByRole('button', { name: 'Add students: 1' }).click();
  await expect(page.getByText('Students added: 1')).toBeVisible();
  await page.getByRole('link', { name: 'See students' }).click();
  await page.getByLabel('Name, number or parent\'s phone').fill('zoya ansari');
  await expect(page.getByRole('row', { name: /Zoya Ansari/ })).toContainText('Class 7 B');
});
