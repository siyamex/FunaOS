import { test, expect } from '@playwright/test';

test.describe('FunaOS End-to-End Business Workflows', () => {
  test('logs in, opens Launchpad & Cmd+K palette, and navigates across Accounting, Invoicing, and Modules', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel(/work email/i).fill('admin@funaos.local');
    await page.getByLabel(/password/i).fill('Admin@123456');
    await page.getByRole('button', { name: /sign in/i }).click();

    await expect(page.getByRole('heading', { name: /workspace overview/i })).toBeVisible();

    // Open Apple Liquid Glass App Launchpad
    await page.getByRole('button', { name: /open app launchpad/i }).click();
    await expect(page.getByText('FunaOS App Launchpad')).toBeVisible();
    await page.getByRole('button', { name: /close dialog/i }).click();

    // Cmd+K Universal Command Center navigation
    await page.keyboard.press('Control+k');
    await expect(page.getByText(/command center/i)).toBeVisible();
    await page.getByPlaceholder(/type a command/i).fill('Accounting');
    await page.getByRole('button', { name: /accounting/i }).first().click();
    await expect(page.getByRole('heading', { name: /double-entry accounting/i })).toBeVisible();

    // Navigate to Invoicing & App Modules
    await page.goto('/invoicing');
    await expect(page.getByRole('heading', { name: /invoicing & billing/i })).toBeVisible();

    await page.goto('/modules');
    await expect(page.getByRole('heading', { name: /application module center/i })).toBeVisible();
  });
});
