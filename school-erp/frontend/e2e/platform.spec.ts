import AxeBuilder from '@axe-core/playwright';
import { expect, test, type BrowserContext, type Page } from '@playwright/test';
import { emailedLink, signIn, totp } from './support';

test.describe.configure({ mode: 'serial' });

let context: BrowserContext;
let page: Page;
let recoveryCode = '';
test.beforeAll(async ({ browser }) => { context = await browser.newContext({ viewport: { width: 1280, height: 900 } }); page = await context.newPage(); });
test.afterAll(() => context.close());

test('a platform administrator must turn on two-step verification first', async ({ browser }) => {
  await signIn(page, 'admin@platform.test');
  await expect(page.getByRole('heading', { name: 'Protect your administrator account' })).toBeVisible();
  await page.goto('/platform');
  await expect(page).toHaveURL(/setup-mfa/);
  const secret = (await page.locator('code').innerText()).replaceAll(' ', '');
  await page.getByLabel('6-digit code').fill(totp(secret));
  await page.getByRole('button', { name: 'Turn on two-step verification' }).click();
  const codes = page.getByRole('list', { name: 'Recovery codes' }).getByRole('listitem');
  recoveryCode = await codes.first().innerText();
  await page.getByLabel('I have saved these codes').check();
  await page.getByRole('button', { name: 'Finish' }).click();
  await expect(page.getByRole('heading', { name: 'Platform overview' })).toBeVisible();

  const fresh = await browser.newContext();
  const visitor = await fresh.newPage();
  await visitor.goto('/login');
  await visitor.getByLabel('Email').fill('admin@platform.test');
  await visitor.getByLabel('Password', { exact: true }).fill('Chalk-Board-2026');
  await visitor.getByRole('button', { name: 'Sign in', exact: true }).click();
  await visitor.getByRole('button', { name: 'Use a recovery code' }).click();
  await visitor.getByLabel('Recovery code').fill(recoveryCode);
  await visitor.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(visitor.getByRole('heading', { name: 'Platform overview' })).toBeVisible();
  await fresh.close();
});

test('every platform page opens and passes the accessibility scan', async ({ browserName }, info) => {
  test.setTimeout(90_000);
  test.skip(browserName !== 'chromium');
  for (const [path, heading] of [['', 'Platform overview'], ['/schools', 'Schools'], ['/schools/new', 'Onboard school'], ['/schools/1', /./], ['/subscriptions', 'Subscriptions'], ['/plans', 'Plans'], ['/tickets', 'Tickets'], ['/support-access', 'Support access'], ['/audit', 'Platform activity'], ['/health', 'System health']] as const) {
    await page.goto(`/platform${path}`);
    await expect(page.getByRole('heading', { level: 1, name: heading })).toBeVisible();
    await expect(page.getByRole('status').filter({ hasText: 'Loading' })).toHaveCount(0);
    await page.screenshot({ path: info.outputPath(`platform${path.replaceAll('/', '-')}.png`), fullPage: true });
    const { violations } = await new AxeBuilder({ page }).analyze();
    expect(violations.map(({ id, nodes }) => `${path} ${id}: ${nodes[0]?.html}`)).toEqual([]);
  }
});

test('a new school goes from onboarding to ready', async ({ browser }) => {
  await page.goto('/platform/schools/new');
  await page.getByLabel('Full name').fill('Farhan Qureshi');
  await page.getByLabel('Email', { exact: true }).fill('farhan@riverside.test');
  await page.getByLabel('Plan').selectOption({ label: 'Professional: 30-day trial' });
  await page.getByLabel('School name', { exact: true }).fill('Riverside Public School');
  await page.getByRole('button', { name: 'Create school and invite owner' }).click();
  await expect(page.getByRole('heading', { name: 'Riverside Public School' })).toBeVisible();
  await expect(page.getByText('has not accepted the owner invitation')).toBeVisible();

  const ownerContext = await browser.newContext();
  const owner = await ownerContext.newPage();
  await owner.goto(await emailedLink('farhan@riverside.test', '/accept-invite'));
  await owner.getByLabel('New password', { exact: true }).fill('violet harbour sparrow 5');
  await owner.getByLabel('New password again').fill('violet harbour sparrow 5');
  await owner.getByRole('button', { name: 'Accept invitation' }).click();
  await expect(owner.getByRole('heading', { name: 'You are in' })).toBeVisible();
  await signIn(owner, 'farhan@riverside.test', 'violet harbour sparrow 5');
  await expect(owner.getByRole('heading', { name: 'Set up your school' })).toBeVisible();
  await expect(owner.getByRole('button', { name: 'Finish setup' })).toBeDisabled();

  await owner.getByRole('link', { name: 'Complete profile' }).click();
  await owner.getByLabel('Board').selectOption('cbse');
  for (const [label, value] of [['Address line 1', '14 River Road'], ['City', 'Lucknow'], ['State', 'Uttar Pradesh'], ['PIN code', '226001'], ['School phone', '9876543210']] as const) {
    await owner.getByLabel(label, { exact: true }).fill(value);
  }
  await owner.getByRole('button', { name: 'Save profile' }).click();
  await expect(owner.getByText('School profile saved')).toBeVisible();
  await owner.getByRole('link', { name: 'Settings', exact: true }).click();
  await owner.getByRole('button', { name: 'Save settings' }).click();
  await expect(owner.getByText('Settings saved')).toBeVisible();
  await owner.getByRole('link', { name: 'Dashboard' }).click();
  await owner.getByRole('button', { name: 'Finish setup' }).click();
  await expect(owner.getByText('Your school is ready')).toBeVisible();
  await expect(owner.getByRole('heading', { name: 'Set up your school' })).toHaveCount(0);

  // Suspending the school closes it for its people at once; resuming brings it back.
  await page.reload();
  await page.getByRole('button', { name: 'Suspend school' }).click();
  await page.getByLabel('Reason').fill('Demo of suspension');
  await page.getByRole('dialog').getByRole('button', { name: 'Suspend school' }).click();
  await expect(page.getByText('Suspended. Reason: Demo of suspension')).toBeVisible();
  await owner.reload();
  await expect(owner.getByText("Your school's access is paused")).toBeVisible();
  await page.getByRole('button', { name: 'Resume school' }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Resume school' }).click();
  await expect(page.getByText('Riverside Public School resumed')).toBeVisible();
  await owner.goto('/');
  await expect(owner.getByRole('heading', { name: /Hello, Farhan/ })).toBeVisible();
  await ownerContext.close();
});

test('support looks into a school read-only, and the school can see it', async ({ browser }) => {
  await page.goto('/platform/schools/1');
  await page.getByRole('button', { name: 'Open support view' }).click();
  await page.getByLabel('Reason').fill('Checking a reported branch problem');
  await page.getByLabel('View branches').check();
  await page.getByRole('dialog').getByRole('button', { name: 'Open support view' }).click();
  await expect(page.getByText(/read-only until/)).toBeVisible();
  await page.getByRole('link', { name: 'Branches', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Branches' })).toBeVisible();
  await expect(page.getByRole('table')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Add branch' })).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'People', exact: true })).toHaveCount(0);
  await page.getByRole('link', { name: 'End access' }).click();
  await page.getByRole('button', { name: /End access to/ }).click();
  await expect(page.getByText('Support access ended')).toBeVisible();
  await expect(page.getByText(/read-only until/)).toHaveCount(0);

  const owner = await browser.newPage();
  await signIn(owner, 'owner@sunrise.test');
  await owner.goto('/audit');
  await expect(owner.getByRole('row', { name: /Support access opened/ }).first()).toBeVisible();
  await owner.close();
});
