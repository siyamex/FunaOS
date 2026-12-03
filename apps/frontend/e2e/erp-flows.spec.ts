import { test, expect, type Page } from '@playwright/test';

async function loginAsAdmin(page: Page) {
  await page.goto('/login');
  await page.getByLabel(/work email/i).fill('admin@funaos.local');
  await page.getByLabel(/password/i).fill('Admin@123456');
  await page.getByRole('button', { name: /sign in/i }).click();
  await expect(page.getByRole('heading', { name: /workspace overview/i })).toBeVisible();
}

test.describe('FunaOS End-to-End Business Workflows', () => {
  test('logs in, opens Launchpad & Cmd+K palette, and navigates to Accounting', async ({ page }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    await loginAsAdmin(page);

    // Verify Dashboard Quick Launch grid & Liquid Glass App Launchpad
    await page.getByRole('button', { name: /open app launchpad/i }).click();
    await expect(page.getByRole('heading', { name: /funaos app launchpad/i })).toBeVisible();
    await page.getByRole('button', { name: /close dialog/i }).click();

    // Navigate via Command Center (Cmd/Ctrl+K)
    await page.keyboard.press('Control+k');
    await expect(page.getByText(/command center/i)).toBeVisible();
    await page.getByPlaceholder(/type a command/i).fill('Accounting');
    await page.getByRole('button', { name: /accounting/i }).first().click();
    await expect(page.getByRole('heading', { name: /double-entry accounting/i })).toBeVisible();

    expect(pageErrors).toEqual([]);
  });

  test('creates a live contact partner and opens 360 customer statement', async ({ page }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    const unique = Date.now();
    const partnerName = `E2E Partner ${unique}`;
    const partnerEmail = `e2e-${unique}@example.test`;

    await loginAsAdmin(page);
    await page.goto('/contacts');
    await expect(page.getByRole('heading', { name: /contacts/i })).toBeVisible();

    await page.getByRole('button', { name: /new contact/i }).click();
    await page.locator('#ct-name').fill(partnerName);
    await page.locator('#ct-email').fill(partnerEmail);
    await page.getByRole('button', { name: /save contact/i }).click();

    const row = page.locator('tr', { hasText: partnerName }).first();
    await expect(row).toBeVisible();

    await row.getByRole('button', { name: /statement/i }).click();
    await expect(page.getByText(/open receivable/i)).toBeVisible();

    expect(pageErrors).toEqual([]);
  });

  test('creates a draft invoice, posts it to the General Ledger, and verifies module routes', async ({ page }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    const unique = Date.now();
    const description = `E2E Advisory ${unique}`;

    await loginAsAdmin(page);
    await page.goto('/invoicing');
    await expect(page.getByRole('heading', { name: /invoicing & billing/i })).toBeVisible();

    await page.getByRole('button', { name: /new customer invoice/i }).click();
    await expect(page.getByText(/create billing document/i)).toBeVisible();
    await expect(page.locator('#inv-c option').first()).toBeAttached();
    await page.locator('#inv-d').fill(description);
    await page.getByRole('button', { name: /save draft/i }).click();
    await expect(page.getByText(/create billing document/i)).toBeHidden({ timeout: 10000 });

    const draftPostBtn = page.getByRole('button', { name: /post to ledger/i }).first();
    await expect(draftPostBtn).toBeVisible();
    await draftPostBtn.click();

    await expect(page.getByText(/JE:/i).first()).toBeVisible();

    await page.goto('/modules');
    await expect(page.getByRole('heading', { name: /application module center/i })).toBeVisible();

    await page.goto('/iam/roles');
    await expect(page.getByRole('heading', { name: /roles, inheritance/i })).toBeVisible();

    expect(pageErrors).toEqual([]);
  });
});
