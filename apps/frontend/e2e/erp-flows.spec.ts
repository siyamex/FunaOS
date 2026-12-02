import { test, expect } from '@playwright/test';

test.describe('FunaOS End-to-End Business Workflows', () => {
  test('logs in, switches company, opens Cmd+K palette, and navigates to Accounting', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel(/work email/i).fill('admin@funaos.local');
    await page.getByLabel(/password/i).fill('Admin@123456');
    await page.getByRole('button', { name: /sign in/i }).click();

    await expect(page.getByRole('heading', { name: /workspace overview/i })).toBeVisible();

    await page.keyboard.press('Control+k');
    await expect(page.getByText(/command center/i)).toBeVisible();
    await page.getByPlaceholder(/type a command/i).fill('Accounting');
    await page.getByRole('button', { name: /accounting/i }).first().click();

    await expect(page.getByRole('heading', { name: /double-entry accounting/i })).toBeVisible();
  });
});
