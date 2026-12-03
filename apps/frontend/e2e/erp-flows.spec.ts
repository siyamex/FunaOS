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

    // Spotlight Cmd/Ctrl+K Quick Create + Enter jump
    await page.keyboard.press('Control+k');
    await expect(page.getByText(/command center/i)).toBeVisible();
    await page.getByPlaceholder(/type a command/i).fill('New Contact Partner');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: /create contact/i })).toBeVisible();
    await expect(page.locator('#ct-name')).toBeVisible();
    await page.getByRole('button', { name: /close dialog/i }).click();
    await expect(page.getByRole('heading', { name: /contacts/i })).toBeVisible();

    // Navigate via Command Center (Cmd/Ctrl+K)
    await page.keyboard.press('Control+k');
    await expect(page.getByText(/command center/i)).toBeVisible();
    await page.getByPlaceholder(/type a command/i).fill('Accounting');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: /double-entry accounting/i })).toBeVisible();

    // Verify Keyboard Shortcuts modal via button & Recently Visited dock back on Dashboard
    await page.getByRole('button', { name: /keyboard shortcuts/i }).click();
    await expect(page.getByRole('heading', { name: /keyboard shortcuts/i })).toBeVisible();
    await page.getByRole('button', { name: /close dialog/i }).click();

    await page.goto('/');
    await expect(page.getByText(/recently visited:/i)).toBeVisible();

    // Open AI Assistant Drawer & dismiss with Escape
    await page.getByRole('button', { name: /ai assistant/i }).click();
    await expect(page.getByRole('dialog', { name: /funaos ai assistant/i })).toBeVisible();
    await expect(page.getByRole('button', { name: /summarize crm pipeline/i })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog', { name: /funaos ai assistant/i })).toBeHidden();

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

  test('toggles Launchpad pin and completes Order-to-Cash (Inventory -> Sales -> Delivery -> Invoice)', async ({ page }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    await loginAsAdmin(page);

    // Toggle pin state in FunaOS App Launchpad cleanly and restore
    await page.getByRole('button', { name: /open app launchpad/i }).click();
    await expect(page.getByRole('heading', { name: /funaos app launchpad/i })).toBeVisible();
    const pinBtn = page.getByRole('button', { name: /^Pin Products$/i });
    if (await pinBtn.isVisible()) {
      await pinBtn.click();
      await expect(page.getByRole('button', { name: /^Unpin Products$/i })).toBeVisible();
      await page.getByRole('button', { name: /^Unpin Products$/i }).click();
      await expect(page.getByRole('button', { name: /^Pin Products$/i })).toBeVisible();
    }
    await page.getByRole('button', { name: /close dialog/i }).click();

    // Create a unique storable product on /products so inventory + sales have stock
    const unique = Date.now();
    const sku = `E2E-${unique}`;
    const prodName = `E2E Appliance ${unique}`;
    await page.goto('/products');
    await expect(page.getByRole('heading', { name: /products & price lists/i })).toBeVisible();
    await page.getByRole('button', { name: /new product/i }).click();
    await expect(page.getByRole('heading', { name: /create product/i })).toBeVisible();
    await page.locator('#p-sku').fill(sku);
    await page.locator('#p-name').fill(prodName);
    await page.getByRole('button', { name: /create product/i }).click();
    await expect(page.getByRole('heading', { name: /create product/i })).toBeHidden({ timeout: 10000 });

    // Replenish stock for the product on /inventory
    await page.goto('/inventory');
    await expect(page.getByRole('heading', { name: /inventory & warehouses/i })).toBeVisible();
    await page.getByRole('button', { name: /stock adjustment/i }).click();
    await expect(page.getByText(/record inventory adjustment/i)).toBeVisible();
    await expect(page.locator('#adj-prod option').first()).toBeAttached();
    const adjOpt = await page.locator('#adj-prod option', { hasText: sku }).getAttribute('value');
    if (adjOpt) await page.locator('#adj-prod').selectOption(adjOpt);
    await page.locator('#adj-delta').fill('5');
    await page.getByRole('button', { name: /post move/i }).click();
    await expect(page.getByText(/record inventory adjustment/i)).toBeHidden({ timeout: 10000 });

    // Create Sales Quotation -> Confirm & Reserve -> Deliver Goods -> Create Invoice
    await page.goto('/sales');
    await expect(page.getByRole('heading', { name: /sales/i })).toBeVisible();
    await page.getByRole('button', { name: /new quotation/i }).click();
    await expect(page.getByRole('heading', { name: /create quotation/i })).toBeVisible();
    await expect(page.locator('#so-cust option').first()).toBeAttached();
    await expect(page.locator('#so-prod option').first()).toBeAttached();
    const soProdOpt = await page.locator('#so-prod option', { hasText: sku }).getAttribute('value');
    if (soProdOpt) await page.locator('#so-prod').selectOption(soProdOpt);
    await page.locator('#so-qty').fill('1');
    await page.getByRole('button', { name: /create quotation/i }).click();
    await expect(page.getByRole('heading', { name: /create quotation/i })).toBeHidden({ timeout: 10000 });

    const confirmBtn = page.getByRole('button', { name: /confirm & reserve/i }).first();
    await expect(confirmBtn).toBeVisible();
    await confirmBtn.click();

    const deliverBtn = page.getByRole('button', { name: /deliver goods/i }).first();
    await expect(deliverBtn).toBeVisible({ timeout: 10000 });
    await deliverBtn.click();

    const invoiceBtn = page.getByRole('button', { name: /create invoice/i }).first();
    await expect(invoiceBtn).toBeVisible({ timeout: 10000 });
    await invoiceBtn.click();
    await expect(page.getByText(/invoiced/i).first()).toBeVisible({ timeout: 10000 });

    await page.goto('/audit-logs');
    await expect(page.getByRole('heading', { name: /audit/i })).toBeVisible();
    await page.goto('/settings');
    await expect(page.getByRole('heading', { name: /settings/i })).toBeVisible();

    expect(pageErrors).toEqual([]);
  });

  test('verifies Global Quick Create, RTL locale switching, and renders all 40 authenticated ERP routes with zero errors', async ({ page }) => {
    test.setTimeout(90_000);
    const pageErrors: string[] = [];
    const serverErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));
    page.on('response', (res) => {
      if (res.status() >= 500) {
        serverErrors.push(`${res.status()} ${res.url()}`);
      }
    });

    await loginAsAdmin(page);

    // Quick Create top-bar menu opens target creation modal in 1 click
    await page.getByRole('button', { name: /quick create/i }).click();
    await expect(page.getByText(/global quick create/i)).toBeVisible();
    await page.getByRole('button', { name: /new customer invoice/i }).click();
    await expect(page.getByRole('heading', { name: /create billing document/i })).toBeVisible({ timeout: 10000 });
    await page.getByRole('button', { name: /close dialog/i }).click();
    await expect(page.getByRole('heading', { name: /invoicing & billing/i })).toBeVisible();

    // RTL locale switching check (Arabic -> rtl -> English -> ltr)
    const localeSelect = page.getByLabel(/interface language/i);
    if (await localeSelect.isVisible()) {
      await localeSelect.selectOption('ar');
      await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
      await localeSelect.selectOption('en');
      await expect(page.locator('html')).toHaveAttribute('dir', 'ltr');
    }

    const routes = [
      '/',
      '/modules',
      '/iam/users',
      '/iam/roles',
      '/audit-logs',
      '/settings',
      '/webhooks',
      '/contacts',
      '/products',
      '/crm',
      '/sales',
      '/purchase',
      '/inventory',
      '/invoicing',
      '/accounting',
      '/hr',
      '/payroll',
      '/projects',
      '/helpdesk',
      '/pos',
      '/manufacturing',
      '/documents',
      '/ai',
      '/workflows',
      '/app-builder',
      '/reports',
      '/marketplace',
      '/saas',
      '/website',
      '/ecommerce',
      '/data-import',
      '/expenses',
      '/fleet',
      '/marketing',
      '/assets',
      '/collaboration',
      '/portal',
      '/healthcare',
      '/education',
      '/grants',
    ];

    for (const route of routes) {
      await page.goto(route);
      await expect(page.locator('h1').first()).toBeVisible({ timeout: 10000 });
    }

    expect(pageErrors).toEqual([]);
    expect(serverErrors).toEqual([]);
  });

  test('Wave C & D BI grouped analytics and published Website CMS public route work end-to-end', async ({ page }) => {
    await loginAsAdmin(page);

    await page.goto('/reports');
    await expect(page.locator('h1').first()).toBeVisible();
    await page.getByLabel('Data Source').selectOption('invoices');
    await page.getByLabel('Group By').fill('status');
    await page.getByLabel('Sum Field').fill('grand_total');
    await page.getByRole('button', { name: /Run Report/i }).click();
    await expect(page.getByText(/Report Output: invoices/i)).toBeVisible({ timeout: 10000 });

    const pageTitle = `E2E Public Launch ${Date.now()}`;
    await page.goto('/website');
    await expect(page.locator('h1').first()).toBeVisible();
    await page.getByRole('button', { name: /New Page/i }).click();
    await page.getByLabel('Page Title').fill(pageTitle);
    await page.getByLabel('Hero Heading').fill('Unified ERP Platform');
    await page.getByRole('button', { name: /Create Page/i }).click();

    await expect(page.getByText(pageTitle)).toBeVisible({ timeout: 10000 });
    const card = page.locator('.grid > div').filter({ hasText: pageTitle }).first();
    await card.getByRole('button', { name: /Publish Page/i }).click();
    await expect(card.getByRole('button', { name: /Unpublish/i })).toBeVisible({ timeout: 10000 });

    const slugMatch = pageTitle.toLowerCase().replace(/[^a-z0-9]+/g, '-');
    await page.goto(`/site/${slugMatch}`);
    await expect(page.getByRole('heading', { name: 'Unified ERP Platform' })).toBeVisible({ timeout: 10000 });

    await page.goto('/site');
    await expect(page.getByRole('heading', { name: 'Published Pages' })).toBeVisible({ timeout: 10000 });
    await expect(page.getByText(pageTitle)).toBeVisible({ timeout: 10000 });

    await page.goto('/settings');
    await page.getByRole('button', { name: /System Diagnostics/i }).click();
    await expect(page.getByText('Runtime Infrastructure Telemetry')).toBeVisible({ timeout: 10000 });
    await expect(page.getByText(/Driver:/i).first()).toBeVisible({ timeout: 10000 });

    await page.goto('/accounting?create=1');
    await expect(page.getByRole('heading', { name: /Post Balanced Journal Entry/i })).toBeVisible({ timeout: 10000 });
    await page.getByRole('button', { name: /Close dialog/i }).click();
    await page.getByRole('button', { name: /Fixed Assets/i }).click();
    await expect(page.getByRole('button', { name: /Depreciate All Due/i })).toBeVisible({ timeout: 10000 });
  });
});
