import { expect, test, type Page } from '@playwright/test';
import { signIn } from './support';

const iso = (date: Date) => date.toISOString().slice(0, 10);
/** The nth latest Monday to Saturday in India, counting today as 0. */
function schoolDay(back: number): string {
  const day = new Date(`${new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kolkata' }).format(new Date())}T00:00:00Z`);
  for (let left = back; ; day.setUTCDate(day.getUTCDate() - 1)) {
    if (day.getUTCDay() !== 0 && iso(day).slice(5) !== '01-26' && left-- === 0) return iso(day);
  }
}
const cutoff = async (page: Page, days: number) => {
  await page.goto('/settings');
  await page.getByLabel('Attendance can be marked until').selectOption(String(days));
  await page.getByRole('button', { name: 'Save settings' }).click();
  await expect(page.getByText('Settings saved')).toBeVisible();
};
const again = async (page: Page, email: string) => { await page.context().clearCookies(); await signIn(page, email); };

test('a class teacher marks a day; a locked day changes only when someone else agrees', async ({ page }) => {
  await signIn(page, 'admin@greenvalley.test');
  await cutoff(page, 5);
  await again(page, 'teacher@greenvalley.test');
  await page.goto(`/attendance?date=${schoolDay(0)}`);
  await expect(page.getByRole('row')).toHaveCount(2); // the heading and their own section
  await page.getByRole('link', { name: 'Class 6 A' }).click();
  const list = page.locator('main fieldset');
  await expect(list).toHaveCount(5);
  await list.nth(1).getByText('A', { exact: true }).click();
  await page.getByRole('button', { name: 'Mark the rest present' }).click();
  await expect(page.getByText(/Present 4 · Absent 1/)).toBeVisible();

  // Leaving with unsaved marks asks first.
  page.once('dialog', (dialog) => void dialog.dismiss());
  await page.getByRole('link', { name: 'Month report' }).click();
  await expect(page.getByRole('button', { name: 'Save attendance' })).toBeEnabled();
  await page.getByRole('button', { name: 'Save attendance' }).click();
  await expect(page.getByText('Attendance saved')).toBeVisible();
  await page.reload();
  await expect(list.nth(1).getByRole('radio', { name: 'Absent' })).toBeChecked();
  await page.getByRole('link', { name: 'Month report' }).click();
  await expect(page.getByRole('region', { name: 'Month report' }).getByRole('row')).toHaveCount(6);

  const old = schoolDay(8);
  await page.goto('/attendance');
  await page.goto(`${new URL(await page.getByRole('link', { name: 'Class 6 A' }).getAttribute('href') ?? '', page.url()).pathname}?date=${old}`);
  await page.getByRole('button', { name: /^Ask for correction:/ }).first().click();
  await page.getByLabel('It should be').selectOption({ label: 'Present' });
  await page.getByLabel('Reason').fill('The register was not entered');
  await page.getByRole('dialog').getByRole('button', { name: 'Ask for correction' }).click();
  await expect(page.getByText('Correction asked for')).toBeVisible();
  await page.goto('/attendance/corrections');
  await expect(page.getByRole('row', { name: /Not marked to Present/ })).toContainText('Pending');
  await expect(page.getByRole('button', { name: /^Approve/ })).toHaveCount(0);

  await again(page, 'admin@greenvalley.test');
  await page.getByRole('link', { name: /Corrections to decide/ }).click();
  await page.getByRole('button', { name: /^Approve for/ }).click();
  await expect(page.getByText('Correction approved')).toBeVisible();
});

test('the principal gives a class its places in the next year', async ({ page }) => {
  await signIn(page, 'principal@greenvalley.test');
  await page.goto('/promotion');
  await expect(page.getByText('Add the next year first')).toBeVisible();
  await again(page, 'admin@greenvalley.test'); // only the administrator adds years
  await page.goto('/academic-years');
  await page.getByRole('button', { name: 'Add year' }).click();
  await page.getByLabel('Copy classes from').selectOption({ index: 1 });
  await page.getByRole('button', { name: 'Save year' }).click();
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await again(page, 'principal@greenvalley.test');
  await page.getByRole('link', { name: 'Next year', exact: true }).click();
  await page.getByLabel('Class this year').selectOption({ label: 'Class 6' });
  await expect(page.getByRole('row')).toHaveCount(11);
  const first = page.getByRole('row').nth(1);
  await expect(first.getByRole('combobox').nth(1)).toContainText('Class 7 A');
  await first.getByRole('combobox').first().selectOption({ label: 'Repeats the class' });
  await expect(first.getByRole('combobox').nth(1).locator('option:checked')).toHaveText('Class 6 A');
  await page.getByRole('button', { name: 'Save places' }).click();
  await expect(page.getByRole('alertdialog')).toContainText('Moves up: 9');
  await page.getByRole('alertdialog').getByRole('button', { name: 'Save places' }).click();
  await expect(page.getByText('Nobody is waiting in this class')).toBeVisible();
});
