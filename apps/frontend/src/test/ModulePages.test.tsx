import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter, Outlet, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { AuditLogsPage } from '@/core/pages/AuditLogsPage';
import { DashboardPage } from '@/core/pages/DashboardPage';
import { IamRolesPage } from '@/core/pages/IamRolesPage';
import { IamUsersPage } from '@/core/pages/IamUsersPage';
import { ModulesPage } from '@/core/pages/ModulesPage';
import { SettingsPage } from '@/core/pages/SettingsPage';
import { WebhooksPage } from '@/core/pages/WebhooksPage';
import { RecordCommentsPanel } from '@/modules/components/RecordCommentsPanel';
import { AccountingPage } from '@/modules/pages/AccountingPage';
import { AiPage } from '@/modules/pages/AiPage';
import { AppBuilderPage } from '@/modules/pages/AppBuilderPage';
import { AssetsPage } from '@/modules/pages/AssetsPage';
import { CollaborationPage } from '@/modules/pages/CollaborationPage';
import { ContactsPage } from '@/modules/pages/ContactsPage';
import { CrmPage } from '@/modules/pages/CrmPage';
import { DataImportPage } from '@/modules/pages/DataImportPage';
import { DocumentsPage } from '@/modules/pages/DocumentsPage';
import { EcommerceStorePage } from '@/modules/pages/EcommerceStorePage';
import { EducationPage } from '@/modules/pages/EducationPage';
import { ExpensesPage } from '@/modules/pages/ExpensesPage';
import { FleetPage } from '@/modules/pages/FleetPage';
import { GrantsPage } from '@/modules/pages/GrantsPage';
import { HealthcarePage } from '@/modules/pages/HealthcarePage';
import { HelpdeskPage } from '@/modules/pages/HelpdeskPage';
import { HrPage } from '@/modules/pages/HrPage';
import { InventoryPage } from '@/modules/pages/InventoryPage';
import { InvoicingPage } from '@/modules/pages/InvoicingPage';
import { ManufacturingPage } from '@/modules/pages/ManufacturingPage';
import { MarketingPage } from '@/modules/pages/MarketingPage';
import { MarketplacePage } from '@/modules/pages/MarketplacePage';
import { PayrollPage } from '@/modules/pages/PayrollPage';
import { PortalPage } from '@/modules/pages/PortalPage';
import { PosPage } from '@/modules/pages/PosPage';
import { ProductsPage } from '@/modules/pages/ProductsPage';
import { ProjectsPage } from '@/modules/pages/ProjectsPage';
import { PurchasePage } from '@/modules/pages/PurchasePage';
import { PublicSitePage } from '@/modules/pages/PublicSitePage';
import { ReportsPage } from '@/modules/pages/ReportsPage';
import { SaasAdminPage } from '@/modules/pages/SaasAdminPage';
import { SalesPage } from '@/modules/pages/SalesPage';
import { WebsiteBuilderPage } from '@/modules/pages/WebsiteBuilderPage';
import { WorkflowsPage } from '@/modules/pages/WorkflowsPage';
import { useAppStore } from '@/store/useAppStore';

function renderWithQuery(ui: React.ReactNode) {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter>{ui}</MemoryRouter>
    </QueryClientProvider>,
  );
}

function jsonResponse(data: unknown, status = 200): Response {
  return new Response(JSON.stringify({ data }), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });
}

describe('Phase 10 Frontend Modules & Financial Extensions', () => {
  beforeEach(() => {
    useAppStore.setState({ token: 'test-token', activeCompanyId: 'comp-1' });
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
  });

  it('MarketingPage renders lists, creates a list, and dispatches campaign to consented contacts', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/marketing/overview') && (!init?.method || init.method === 'GET')) {
        return jsonResponse({
          lists: [
            {
              id: 'list-1',
              name: 'VIP Buyers',
              subscribers: [{ id: 'sub-1', email: 'vip@acme.test', full_name: 'VIP One', consented: true }],
            },
          ],
          campaigns: [],
        });
      }
      if (url.endsWith('/marketing/lists') && init?.method === 'POST') {
        return jsonResponse({ id: 'list-2', name: 'Spring Promo', subscribers: [] }, 201);
      }
      if (url.endsWith('/marketing/campaigns') && init?.method === 'POST') {
        return jsonResponse({ id: 'camp-1', name: 'Launch', status: 'sent', recipients_count: 1 }, 201);
      }
      return jsonResponse({});
    });

    renderWithQuery(<MarketingPage />);

    expect(await screen.findByText(/VIP Buyers \(1\)/i)).toBeInTheDocument();
    expect(screen.getByText('vip@acme.test')).toBeInTheDocument();

    await user.type(screen.getByPlaceholderText('Enterprise Newsletter'), 'Spring Promo');
    await user.click(screen.getByRole('button', { name: /create list/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/marketing/lists',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('AssetsPage renders asset registry and registers a new enterprise asset', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/assets') && (!init?.method || init.method === 'GET')) {
        return jsonResponse([
          {
            id: 'asset-1',
            asset_tag: 'AST-100',
            name: 'Core Switch',
            category: 'it_hardware',
            location: 'HQ DC',
            condition_status: 'operational',
          },
        ]);
      }
      if (url.endsWith('/assets') && init?.method === 'POST') {
        return jsonResponse(
          { id: 'asset-2', asset_tag: 'AST-900', name: 'MRI Unit', category: 'medical', condition_status: 'operational' },
          201,
        );
      }
      return jsonResponse({});
    });

    renderWithQuery(<AssetsPage />);

    expect(await screen.findByText('AST-100')).toBeInTheDocument();
    expect(screen.getByText('Core Switch')).toBeInTheDocument();

    await user.type(screen.getByPlaceholderText('AST-1042'), 'AST-900');
    await user.type(screen.getByPlaceholderText('Rack Server Dell R760'), 'MRI Unit');
    await user.click(screen.getByRole('button', { name: /register asset/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/assets',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('CollaborationPage renders #general and sends a message', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/collaboration/channels') && (!init?.method || init.method === 'GET')) {
        return jsonResponse([
          {
            id: 'chan-1',
            name: 'general',
            description: 'Company updates',
            messages: [{ id: 'm-1', body: 'Welcome to FunaOS', created_at: '2026-12-01T10:00:00Z', author: { name: 'Amina' } }],
          },
        ]);
      }
      if (url.includes('/collaboration/channels/chan-1/messages') && init?.method === 'POST') {
        return jsonResponse({ id: 'm-2', body: 'Closing books today', created_at: '2026-12-01T10:05:00Z' }, 201);
      }
      return jsonResponse({});
    });

    renderWithQuery(<CollaborationPage />);

    expect(await screen.findByText('Welcome to FunaOS')).toBeInTheDocument();
    await user.type(screen.getByPlaceholderText(/message #general/i), 'Closing books today');
    await user.click(screen.getByRole('button', { name: /send/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/collaboration/channels/chan-1/messages',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('PortalPage displays partner invoices, sales orders, purchase orders, and support tickets', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      jsonResponse({
        partners: [{ id: 'c-1', name: 'Oceanic Traders', is_customer: true, is_supplier: true }],
        selected_contact_id: 'c-1',
        invoices: [{ id: 'i-1', invoice_number: 'INV-2026-001', invoice_type: 'customer_invoice', status: 'posted', grand_total: '500.00', amount_due: '500.00' }],
        sales_orders: [{ id: 's-1', order_number: 'SO-2026-001', status: 'confirmed', grand_total: '500.00', order_date: '2026-12-01' }],
        purchase_orders: [{ id: 'p-1', po_number: 'PO-2026-001', status: 'billed', grand_total: '200.00', order_date: '2026-12-01' }],
        tickets: [{ id: 't-1', ticket_number: 'TKT-001', subject: 'Delivery ETA', stage: 'open', priority: 'high' }],
      }),
    );

    renderWithQuery(<PortalPage />);

    expect(await screen.findByText('INV-2026-001')).toBeInTheDocument();
    expect(screen.getByText('SO-2026-001')).toBeInTheDocument();
    expect(screen.getByText('PO-2026-001')).toBeInTheDocument();
    expect(screen.getByText('Delivery ETA')).toBeInTheDocument();
  });

  it('RecordCommentsPanel loads thread and submits new internal note', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (_input, init) => {
      if (init?.method === 'POST') {
        return jsonResponse({ id: 'cm-2', body: 'Approved by CFO', is_internal: true, created_at: '2026-12-01T11:00:00Z' }, 201);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<RecordCommentsPanel entityType="invoice" entityId="inv-9" />);

    expect(await screen.findByText(/no notes yet/i)).toBeInTheDocument();
    await user.type(screen.getByPlaceholderText(/add an internal note/i), 'Approved by CFO');
    await user.click(screen.getByRole('button', { name: /post/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/collaboration/comments',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('AccountingPage renders Cash Flow Statement and saves FX exchange rate', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/accounting/currency-rates') && init?.method === 'POST') {
        return jsonResponse({ id: 'fx-1', from_currency: 'USD', to_currency: 'MVR', rate: '15.420000' }, 201);
      }
      return jsonResponse({
        accounts: [],
        journals: [],
        fiscal_periods: [],
        entries: [],
        payments: [],
        bank_statement_lines: [],
        fixed_assets: [],
        currency_rates: [{ id: 'fx-0', from_currency: 'EUR', to_currency: 'USD', rate: '1.0800', effective_date: '2026-12-01' }],
        statements: {
          profit_and_loss: { revenue: '1200', expenses: '300', net_profit: '900' },
          balance_sheet: { assets: '900', liabilities: '0', equity: '0', current_earnings: '900', is_balanced: true },
          cash_flow: { cash_inflows: '1200', cash_outflows: '300', net_cash_flow: '900' },
          trial_balance: { total_debit: '1500', total_credit: '1500', is_balanced: true, rows: [] },
        },
      });
    });

    renderWithQuery(<AccountingPage />);

    expect(await screen.findByText('Cash Flow Statement')).toBeInTheDocument();
    expect(screen.getByText('+1200.00')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'FX Rates' }));
    expect(await screen.findByText(/1 EUR = 1.0800 USD/i)).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: /save currency rate/i }));
    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/accounting/currency-rates',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('HealthcarePage, EducationPage, and GrantsPage render industry workflows cleanly', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/healthcare/overview')) {
        return jsonResponse({
          patients: [{ id: 'p-1', mrn: 'MRN-101', full_name: 'Hana Clinical' }],
          encounters: [{ id: 'e-1', clinician_name: 'Dr. Ali', encounter_type: 'outpatient', status: 'scheduled', chief_complaint: 'Checkup', patient: { mrn: 'MRN-101', full_name: 'Hana Clinical' } }],
        });
      }
      if (url.endsWith('/education/overview')) {
        return jsonResponse({
          courses: [{ id: 'c-1', course_code: 'CS-101', title: 'Systems Design', credits: 3, tuition_fee: '400', instructor_name: 'Prof. Lee', enrollments: [] }],
        });
      }
      if (url.endsWith('/grants/overview')) {
        return jsonResponse([
          { id: 'g-1', grant_code: 'GRT-01', title: 'Solar Grid', donor_name: 'Green Fund', total_awarded: '10000', total_disbursed: '2500', remaining_balance: '7500', currency_code: 'USD', restricted: true },
        ]);
      }
      return jsonResponse({});
    });

    renderWithQuery(
      <>
        <HealthcarePage />
        <EducationPage />
        <GrantsPage />
      </>,
    );

    const matches = await screen.findAllByText(/Hana Clinical/);
    expect(matches.length).toBeGreaterThan(0);
    expect(await screen.findByText('Systems Design')).toBeInTheDocument();
    expect(await screen.findByText('Solar Grid')).toBeInTheDocument();
    expect(screen.getAllByText(/7500\.00 USD/).length).toBeGreaterThan(0);
  });

  it('SaasAdminPage renders provisioned tenants with Export and Suspend controls', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.includes('/status') && init?.method === 'PATCH') {
        return jsonResponse({ id: 't-2', status: 'suspended' });
      }
      return jsonResponse({
        current_subscription: { plan_code: 'enterprise', status: 'active', max_users: 500, max_companies: 50, monthly_price: '599.00' },
        usage: { users: 5, companies: 2, enabled_modules: 33 },
        tenants: [{ id: 't-2', name: 'Oceanic Corp', slug: 'oceanic', plan: 'growth', status: 'active' }],
      });
    });

    renderWithQuery(<SaasAdminPage />);

    expect(await screen.findByText('Oceanic Corp')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /suspend/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/saas/tenants/t-2/status',
        expect.objectContaining({ method: 'PATCH' }),
      );
    });
  });

  it('AuditLogsPage displays Login History telemetry tab cleanly', async () => {
    const user = userEvent.setup();
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.includes('/iam/login-history')) {
        return jsonResponse({
          suspicious_attempts_recent: 1,
          entries: [{ id: 1, email: 'intruder@test.local', status: 'failed', ip_address: '10.0.0.5', failure_reason: 'invalid_password', created_at: '2026-12-01T12:00:00Z' }],
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<AuditLogsPage />);

    await user.click(await screen.findByRole('button', { name: /Login History/i }));
    expect(await screen.findByText('intruder@test.local')).toBeInTheDocument();
  });

  it('SalesPage renders Recurring Subscriptions MRR and bills a cycle cleanly', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/sales/subscriptions')) {
        return jsonResponse({
          mrr: '300.00',
          active_count: 1,
          subscriptions: [
            {
              id: 'sub-1',
              subscription_number: 'SUB-2026-00001',
              plan_name: 'Cloud Pro SLA',
              billing_cycle: 'monthly',
              recurring_amount: '300.00',
              currency_code: 'USD',
              status: 'active',
              next_billing_date: '2026-12-01',
              cycles_billed: 0,
              contact: { name: 'Acme Customer' },
            },
          ],
        });
      }
      if (url.includes('/sales/subscriptions/sub-1/bill') && init?.method === 'POST') {
        return jsonResponse({ subscription: { id: 'sub-1' }, invoice: { id: 'inv-99' } }, 201);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<SalesPage />);

    await user.click(await screen.findByRole('button', { name: /Recurring Subscriptions/i }));
    expect(await screen.findByText('SUB-2026-00001')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Bill Cycle Now/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/sales/subscriptions/sub-1/bill',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('InventoryPage opens Inter-Warehouse Stock Transfer modal and posts transfer', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/inventory/overview')) {
        return jsonResponse({
          warehouses: [
            { id: 'w-1', code: 'WH-MAIN', name: 'Main Warehouse' },
            { id: 'w-2', code: 'WH-NORTH', name: 'North Hub' },
          ],
          quants: [],
          recent_moves: [],
          reorder_proposals: [],
        });
      }
      if (url.endsWith('/products')) {
        return jsonResponse([{ id: 'p-1', sku: 'SKU-1', name: 'Server Rack' }]);
      }
      if (url.endsWith('/inventory/transfer') && init?.method === 'POST') {
        return jsonResponse({ outbound: { id: 'm1' }, inbound: { id: 'm2' } }, 201);
      }
      return jsonResponse({});
    });

    renderWithQuery(<InventoryPage />);

    await user.click(await screen.findByRole('button', { name: /Transfer Stock/i }));
    await user.click(await screen.findByRole('button', { name: /^Transfer Stock$/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/inventory/transfer',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('DashboardPage renders live business KPIs alongside core telemetry', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      jsonResponse({
        metrics: { users: 4, companies: 2, roles: 3, enabled_modules: 33 },
        business_kpis: {
          revenue: '12500.00',
          net_profit: '4800.00',
          receivables_due: '1500.00',
          overdue_invoices: 1,
          open_leads: 3,
          crm_pipeline_value: '9000.00',
          active_subscriptions: 2,
          mrr: '600.00',
          open_tickets: 1,
        },
        activity_series: [{ date: 'Dec 01', events: 14 }],
        recent_audit: [],
        recent_logins: [],
        system_health: null,
      }),
    );

    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    const bootstrapCtx = { active_company: { id: 'c1', name: 'FunaOS HQ', currency_code: 'USD' } };

    render(
      <QueryClientProvider client={client}>
        <MemoryRouter initialEntries={['/']}>
          <Routes>
            <Route element={<Outlet context={{ bootstrap: bootstrapCtx }} />}>
              <Route path="/" element={<DashboardPage />} />
            </Route>
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>,
    );

    expect(await screen.findByText('4800.00')).toBeInTheDocument();
    expect(screen.getByText('600.00')).toBeInTheDocument();
    expect(screen.getByText('9000.00')).toBeInTheDocument();
  });

  it('ProductsPage renders Price Lists tab and saves volume pricing rules', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/products/price-lists') && init?.method === 'POST') {
        return jsonResponse({ id: 'pl-1', name: 'Wholesale Tier', currency_code: 'USD', is_default: true, items: [] }, 201);
      }
      if (url.endsWith('/products/price-lists')) {
        return jsonResponse([]);
      }
      return jsonResponse([{ id: 'p-1', sku: 'GW-1', name: 'Gateway', product_type: 'storable', uom: 'unit', sale_price: '200', cost_price: '90', tax_rate_percent: '0', reorder_min_qty: '5' }]);
    });

    renderWithQuery(<ProductsPage />);

    await user.click(await screen.findByRole('button', { name: /Price Lists/i }));
    await user.type(await screen.findByPlaceholderText('Wholesale Tier 10+'), 'Wholesale Tier');
    await user.click(screen.getByRole('button', { name: /Save Price List/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/products/price-lists',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('SalesPage renders version badge and triggers Electronic Accept', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/sales/orders')) {
        return jsonResponse([
          { id: 'so-1', order_number: 'SO-2026-00099', version: 2, status: 'draft', order_date: '2026-12-01', currency_code: 'USD', grand_total: '1500.00', contact: { name: 'Buyer Co' } },
        ]);
      }
      if (url.includes('/contacts') || url.includes('/products')) {
        return jsonResponse([]);
      }
      if (url.includes('/sales/orders/so-1/accept') && init?.method === 'POST') {
        return jsonResponse({ id: 'so-1', status: 'confirmed' });
      }
      return jsonResponse({ subscriptions: [], mrr: '0.00', active_count: 0 });
    });

    renderWithQuery(<SalesPage />);

    expect(await screen.findByText('v2')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Electronic Accept/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/sales/orders/so-1/accept',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('AccountingPage triggers bulk bank CSV import & auto-match', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/accounting/bank-statements/import') && init?.method === 'POST') {
        return jsonResponse({ imported_count: 1, matched_count: 1, unmatched_count: 0, lines: [] }, 201);
      }
      if (url.endsWith('/accounting/bank-statements/auto-match') && init?.method === 'POST') {
        return jsonResponse({ matched_count: 1, remaining_unreconciled_count: 0, matched_line_ids: [] });
      }
      return jsonResponse({
        accounts: [],
        journals: [],
        fiscal_periods: [],
        entries: [],
        bank_statement_lines: [],
        payments: [],
        fixed_assets: [],
        currency_rates: [],
        budgets: [],
        statements: {
          profit_and_loss: { revenue: '0', expenses: '0', net_income: '0' },
          balance_sheet: { assets: '0', liabilities: '0', equity: '0' },
          cash_flow: { cash_inflows: '0', cash_outflows: '0', net_cash_flow: '0' },
          trial_balance: { total_debit: '0', total_credit: '0', is_balanced: true, rows: [] },
        },
      });
    });

    renderWithQuery(<AccountingPage />);

    await user.click(await screen.findByRole('button', { name: 'Bank Reconciliation' }));
    await user.click(await screen.findByRole('button', { name: /Import CSV & Auto-Match/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/accounting/bank-statements/import',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('InventoryPage generates automated reorder PO and opens cycle count', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/inventory/overview')) {
        return jsonResponse({
          warehouses: [{ id: 'wh-1', code: 'WH-MAIN', name: 'Main Warehouse' }],
          quants: [],
          recent_moves: [],
          reorder_proposals: [
            {
              product_id: 'prod-1',
              sku: 'NET-24P',
              name: 'Switch',
              on_hand: '2',
              reorder_min_qty: '10',
              suggested_order_qty: '18',
            },
          ],
        });
      }
      if (url.includes('/contacts') || url.includes('/products')) {
        return jsonResponse([{ id: 'sup-1', sku: 'NET-24P', name: 'Global Supplier' }]);
      }
      if (url.endsWith('/purchase/orders/from-reorder') && init?.method === 'POST') {
        return jsonResponse({ id: 'po-1', po_number: 'PO-2026-00010' }, 201);
      }
      return jsonResponse({});
    });

    renderWithQuery(<InventoryPage />);

    await user.click(await screen.findByRole('button', { name: /Create Reorder PO/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/purchase/orders/from-reorder',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('InvoicingPage issues one-click credit note on posted invoice', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/invoicing/invoices')) {
        return jsonResponse([
          {
            id: 'inv-1',
            invoice_number: 'INV-2026-00001',
            invoice_type: 'customer_invoice',
            status: 'posted',
            issue_date: '2026-12-01',
            due_date: '2026-12-31',
            currency_code: 'USD',
            grand_total: '500.00',
            amount_paid: '0.00',
            amount_due: '500.00',
            contact: { name: 'Acme Corp' },
          },
        ]);
      }
      if (url.endsWith('/invoicing/invoices/inv-1/credit-note') && init?.method === 'POST') {
        return jsonResponse({ id: 'inv-2', invoice_number: 'INV-2026-00002' }, 201);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<InvoicingPage />);

    await user.click(await screen.findByRole('button', { name: /Issue Credit Note/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/invoicing/invoices/inv-1/credit-note',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('ProjectsPage converts billable timesheet hours to invoice and ManufacturingPage displays unit BOM cost', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/projects')) {
        return jsonResponse([
          {
            id: 'prj-1',
            code: 'ERP-IMP',
            name: 'ERP Rollout',
            status: 'active',
            budget_amount: '10000',
            logged_hours: '4.0',
            billable_value: '400.00',
            budget_remaining: '9600.00',
            tasks: [],
          },
        ]);
      }
      if (url.includes('/contacts')) {
        return jsonResponse([{ id: 'cust-1', name: 'Enterprise Buyer' }]);
      }
      if (url.endsWith('/projects/prj-1/invoice') && init?.method === 'POST') {
        return jsonResponse({ id: 'inv-9', invoice_number: 'INV-2026-00009' }, 201);
      }
      if (url.endsWith('/manufacturing/overview')) {
        return jsonResponse({
          boms: [
            {
              id: 'bom-1',
              code: 'BOM-UNIT',
              quantity: '1',
              unit_bom_cost: '55.00',
              product: { id: 'p-1', sku: 'FIN-1', name: 'Sensor Unit' },
              lines: [{ id: 'l-1', quantity: '2', component: { sku: 'CMP-1', name: 'Chip' } }],
            },
          ],
          orders: [],
        });
      }
      return jsonResponse({});
    });

    renderWithQuery(<ProjectsPage />);
    await user.click(await screen.findByRole('button', { name: /Manage Tasks & Time/i }));
    await user.click(await screen.findByRole('button', { name: /Invoice Hours/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/projects/prj-1/invoice',
        expect.objectContaining({ method: 'POST' }),
      );
    });

    renderWithQuery(<ManufacturingPage />);
    expect(await screen.findByText(/Unit Cost: 55.00/i)).toBeInTheDocument();
  });

  it('CrmPage converts opportunity to sales quotation and PosPage closes shift Z-report', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/crm/board')) {
        return jsonResponse({
          pipeline: {
            name: 'Standard B2B',
            stages: [{ id: 'stg-1', name: 'Proposal', probability: 70, is_won: false, is_lost: false }],
          },
          leads: [
            {
              id: 'lead-1',
              stage_id: 'stg-1',
              title: 'Enterprise Suite Deal',
              expected_revenue: '4500',
              probability: 70,
              score: 85,
              status: 'open',
            },
          ],
        });
      }
      if (url.endsWith('/crm/leads/lead-1/convert-quote') && init?.method === 'POST') {
        return jsonResponse({ id: 'so-7', order_number: 'SO-2026-00007' }, 201);
      }
      if (url.endsWith('/pos/overview')) {
        return jsonResponse({
          shifts: [
            {
              id: 'sh-1',
              terminal_code: 'POS-01',
              status: 'open',
              opening_cash: '200.00',
              z_report: {
                order_count: 1,
                cash_sales: '100.00',
                card_sales: '0.00',
                split_sales: '0.00',
                total_sales: '100.00',
                expected_cash: '300.00',
                closing_cash: null,
                cash_variance: null,
              },
            },
          ],
          orders: [],
        });
      }
      if (url.endsWith('/pos/shifts/sh-1/close') && init?.method === 'POST') {
        return jsonResponse({
          id: 'sh-1',
          terminal_code: 'POS-01',
          status: 'closed',
          opening_cash: '200.00',
          z_report: { cash_variance: '0.00' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<CrmPage />);
    await user.click(await screen.findByRole('button', { name: /Convert to Quote/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/crm/leads/lead-1/convert-quote',
        expect.objectContaining({ method: 'POST' }),
      );
    });

    renderWithQuery(<PosPage />);
    await user.click(await screen.findByRole('button', { name: /Close Shift \(Z-Report\)/i }));
    await user.click(await screen.findByRole('button', { name: /Confirm & Close Shift/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/pos/shifts/sh-1/close',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('SalesPage triggers RMA return and HrPage hires & onboards applicant', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/sales/orders')) {
        return jsonResponse([
          {
            id: 'so-rma-1',
            order_number: 'SO-2026-00088',
            version: 1,
            status: 'delivered',
            order_date: '2026-12-01',
            currency_code: 'USD',
            grand_total: '600.00',
            contact: { name: 'Buyer Co' },
          },
        ]);
      }
      if (url.includes('/contacts') || url.includes('/products')) {
        return jsonResponse([]);
      }
      if (url.endsWith('/sales/orders/so-rma-1/return') && init?.method === 'POST') {
        return jsonResponse({ order: { id: 'so-rma-1', status: 'cancelled' }, credit_note: null });
      }
      if (url.endsWith('/hr/overview')) {
        return jsonResponse({
          employees: [],
          attendances: [],
          leave_requests: [],
          job_postings: [
            {
              id: 'job-1',
              title: 'Staff Engineer',
              employment_type: 'full_time',
              status: 'open',
              applicants: [{ id: 'app-1', full_name: 'Amina Nizam', email: 'amina@test.local', stage: 'applied' }],
            },
          ],
        });
      }
      if (url.endsWith('/hr/applicants/app-1/hire') && init?.method === 'POST') {
        return jsonResponse(
          { applicant: { id: 'app-1', stage: 'hired' }, employee: { employee_code: 'EMP-2026-0001', full_name: 'Amina Nizam' } },
          201,
        );
      }
      return jsonResponse({ subscriptions: [], mrr: '0.00', active_count: 0 });
    });

    renderWithQuery(<SalesPage />);
    await user.click(await screen.findByRole('button', { name: /RMA Return/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/sales/orders/so-rma-1/return',
        expect.objectContaining({ method: 'POST' }),
      );
    });

    renderWithQuery(<HrPage />);
    await user.click(await screen.findByRole('button', { name: /Recruitment ATS/i }));
    await user.click(await screen.findByRole('button', { name: /Hire & Onboard/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/hr/applicants/app-1/hire',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('ContactsPage renders 360 statement modal', async () => {
    const user = userEvent.setup();
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/contacts')) {
        return jsonResponse([
          {
            id: 'c-1',
            type: 'company',
            name: 'Capped Partner LLC',
            email: 'ap@capped.test',
            phone: '+1-555-0100',
            is_customer: true,
            is_supplier: false,
            currency_code: 'USD',
            payment_terms_days: 30,
          },
        ]);
      }
      if (url.endsWith('/contacts/c-1/statement')) {
        return jsonResponse({
          contact: { id: 'c-1', name: 'Capped Partner LLC' },
          summary: {
            open_receivable: '300.00',
            open_payable: '0.00',
            total_billed: '300.00',
            total_paid: '0.00',
            credit_limit: '500.00',
            available_credit: '200.00',
          },
          invoices: [],
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<ContactsPage />);
    await user.click(await screen.findByRole('button', { name: /Statement/i }));
    expect(await screen.findByText('300.00')).toBeInTheDocument();
    expect(await screen.findByText('200.00')).toBeInTheDocument();
  });

  it('HelpdeskPage escalates ticket to project', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/helpdesk/tickets')) {
        return jsonResponse([
          {
            id: 'tkt-1',
            ticket_number: 'TKT-00001',
            subject: 'Webhook burst timeout',
            description: 'Needs fix',
            priority: 'urgent',
            stage: 'new',
            sla_due_at: '2026-12-02',
            csat_rating: null,
            comments: [],
          },
        ]);
      }
      if (url.endsWith('/helpdesk/tickets/tkt-1/escalate') && init?.method === 'POST') {
        return jsonResponse({ project: { code: 'SUP-OPS' }, task: { title: '[TKT-00001] Webhook burst timeout' } }, 201);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<HelpdeskPage />);
    await user.click(await screen.findByRole('button', { name: /Escalate to Project/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/helpdesk/tickets/tkt-1/escalate',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('PurchasePage triggers Return to Vendor', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/purchase/orders')) {
        return jsonResponse([
          {
            id: 'po-1',
            po_number: 'PO-2026-00012',
            status: 'received',
            order_date: '2026-12-01',
            currency_code: 'USD',
            grand_total: '450.00',
            supplier: { name: 'Parts Vendor' },
          },
        ]);
      }
      if (url.endsWith('/purchase/orders/po-1/return') && init?.method === 'POST') {
        return jsonResponse({ order: { id: 'po-1', status: 'cancelled' }, debit_note: null });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<PurchasePage />);
    await user.click(await screen.findByRole('button', { name: /Return to Vendor/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/purchase/orders/po-1/return',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('FleetPage renders total maintenance cost and posts maintenance to GL', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/fleet/vehicles')) {
        return jsonResponse([
          {
            id: 'veh-1',
            plate_number: 'TRK-101',
            model_name: 'Cargo Truck',
            odometer_km: 15000,
            status: 'active',
            total_maintenance_cost: '350.00',
            maintenance_logs: [{ id: 'm-1', service_date: '2026-12-01', service_type: 'Brake', cost: '350.00' }],
          },
        ]);
      }
      if (url.endsWith('/fleet/vehicles/veh-1/maintenance') && init?.method === 'POST') {
        return jsonResponse({ id: 'm-2' }, 201);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<FleetPage />);
    expect(await screen.findByText(/Total Cost: \$350\.00/i)).toBeInTheDocument();
    await user.click(await screen.findByRole('button', { name: /Log Service/i }));
    await user.click(await screen.findByRole('button', { name: /Submit Service/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/fleet/vehicles/veh-1/maintenance',
        expect.objectContaining({
          method: 'POST',
          body: expect.stringContaining('"post_to_ledger":true'),
        }),
      );
    });
  });

  it('PayrollPage triggers bank disbursement CSV export', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:payroll-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/payroll/runs')) {
        return jsonResponse([
          {
            id: 'pr-1',
            run_number: 'PR-2026-0001',
            period_start: '2026-12-01',
            period_end: '2026-12-31',
            status: 'posted',
            total_gross: '4000.00',
            total_deductions: '680.00',
            total_net: '3320.00',
            payslips: [
              {
                id: 'ps-1',
                base_salary: '4000.00',
                overtime_pay: '0.00',
                gross_pay: '4000.00',
                tax_deduction: '400.00',
                pension_deduction: '280.00',
                net_pay: '3320.00',
                employee: { full_name: 'Alice Finance', employee_code: 'EMP-001' },
              },
            ],
          },
        ]);
      }
      if (url.endsWith('/payroll/runs/pr-1/export')) {
        return new Response('run_number,net_pay\nPR-2026-0001,3320.00', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<PayrollPage />);
    await user.click(await screen.findByRole('button', { name: /Bank CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/payroll/runs/pr-1/export',
        expect.anything(),
      );
    });
  });

  it('PortalPage displays partner balance summary and submits self-service ticket', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.includes('/portal/summary')) {
        return jsonResponse({
          partners: [{ id: 'p-1', name: 'Northwind Corp', is_customer: true, is_supplier: false }],
          selected_contact_id: 'p-1',
          balance_summary: { open_receivable: '275.00', open_payable: '0.00' },
          sales_orders: [],
          purchase_orders: [],
          invoices: [],
          tickets: [],
        });
      }
      if (url.endsWith('/portal/tickets') && init?.method === 'POST') {
        return jsonResponse({ id: 't-1', ticket_number: 'TKT-00001' }, 201);
      }
      return jsonResponse({});
    });

    renderWithQuery(<PortalPage />);
    expect(await screen.findByText(/Open AR: 275\.00/i)).toBeInTheDocument();

    await user.type(screen.getByPlaceholderText(/New ticket subject/i), 'Need SLA copy');
    await user.click(screen.getByRole('button', { name: /Submit Support Ticket/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/portal/tickets',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('ProductsPage renders margin percentage and triggers catalog CSV export', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:products-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/products')) {
        return jsonResponse([
          {
            id: 'p-1',
            sku: 'HW-100',
            name: 'Enterprise Router',
            product_type: 'storable',
            uom: 'unit',
            sale_price: '200.00',
            cost_price: '120.00',
            tax_rate_percent: '10.0',
            reorder_min_qty: '5',
          },
        ]);
      }
      if (url.endsWith('/products/price-lists')) {
        return jsonResponse([]);
      }
      if (url.endsWith('/products/export')) {
        return new Response('sku,margin_percent\nHW-100,40.00', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<ProductsPage />);
    expect(await screen.findByText('40.0%')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Export CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/products/export', expect.anything());
    });
  });

  it('AssetsPage opens relocate dialog and saves location update', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/assets')) {
        return jsonResponse([
          {
            id: 'ast-1',
            asset_tag: 'AST-UPS-01',
            name: 'Data Center UPS',
            category: 'facility',
            location: 'Vault A',
            condition_status: 'operational',
            next_maintenance_date: null,
          },
        ]);
      }
      if (url.endsWith('/assets/ast-1/status') && init?.method === 'PATCH') {
        return jsonResponse({ id: 'ast-1', location: 'Branch Annex' });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<AssetsPage />);
    await user.click(await screen.findByRole('button', { name: /Relocate/i }));
    const locInput = await screen.findByLabelText(/Location \/ Facility/i);
    await user.clear(locInput);
    await user.type(locInput, 'Branch Annex');
    await user.click(screen.getByRole('button', { name: /Save Asset Changes/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/assets/ast-1/status',
        expect.objectContaining({ method: 'PATCH' }),
      );
    });
  });

  it('ExpensesPage triggers claim rejection and DocumentsPage filters & archives documents', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/expenses/claims')) {
        return jsonResponse([
          {
            id: 'exp-1',
            claim_number: 'EXP-2026-00001',
            category: 'travel',
            description: 'Duplicate Taxi',
            expense_date: '2026-12-01',
            amount: '95.00',
            currency_code: 'USD',
            status: 'submitted',
          },
        ]);
      }
      if (url.endsWith('/expenses/claims/exp-1/reject') && init?.method === 'POST') {
        return jsonResponse({ id: 'exp-1', status: 'rejected' });
      }
      if (url.includes('/documents')) {
        if (init?.method === 'PATCH') {
          return jsonResponse({ id: 'doc-1', status: 'archived' });
        }
        return jsonResponse([
          {
            id: 'doc-1',
            folder: 'Policies',
            title: 'Zero-Trust Access Policy',
            doc_type: 'policy',
            version: 1,
            status: 'approved',
            content: 'Security rules.',
          },
        ]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<ExpensesPage />);
    await user.click(await screen.findByRole('button', { name: /Reject/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/expenses/claims/exp-1/reject',
        expect.objectContaining({ method: 'POST' }),
      );
    });

    renderWithQuery(<DocumentsPage />);
    await user.click(await screen.findByRole('button', { name: /Archive/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/documents/doc-1',
        expect.objectContaining({ method: 'PATCH' }),
      );
    });
  });

  it('WebhooksPage sends signed test ping', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/webhooks')) {
        return jsonResponse([
          {
            id: 'wh-1',
            name: 'Billing Hook',
            url: 'https://hooks.partner.test/events',
            events: ['invoicing.posted'],
            is_active: true,
            last_status_code: 202,
          },
        ]);
      }
      if (url.endsWith('/webhooks/wh-1/test') && init?.method === 'POST') {
        return jsonResponse({ status_code: 202, delivered: true });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<WebhooksPage />);
    expect(await screen.findByText('HTTP 202')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Send Test Ping/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/webhooks/wh-1/test',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('EcommerceStorePage toggles promotional coupon', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/ecommerce/overview')) {
        return jsonResponse({
          catalog: [],
          coupons: [{ id: 'cp-1', code: 'FLASH20', discount_percent: '20', usage_count: 1, is_active: true }],
          orders: [],
        });
      }
      if (url.endsWith('/ecommerce/coupons/cp-1/toggle') && init?.method === 'POST') {
        return jsonResponse({ id: 'cp-1', is_active: false });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<EcommerceStorePage />);
    await user.click(await screen.findByRole('button', { name: /Pause/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/ecommerce/coupons/cp-1/toggle',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('PurchasePage submits partial goods receipt', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/purchase/orders')) {
        return jsonResponse([
          {
            id: 'po-p1',
            po_number: 'PO-2026-00050',
            status: 'ordered',
            order_date: '2026-12-02',
            currency_code: 'USD',
            grand_total: '1500.00',
            supplier: { name: 'Parts Vendor' },
            lines: [{ id: 'pol-1', description: 'Rack Chassis', quantity: '10', received_quantity: '0' }],
          },
        ]);
      }
      if (url.endsWith('/purchase/orders/po-p1/receive') && init?.method === 'POST') {
        return jsonResponse({ id: 'po-p1', status: 'partially_received' });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<PurchasePage />);
    await user.click(await screen.findByRole('button', { name: /Partial Receipt/i }));
    const qtyInput = await screen.findByLabelText(/Receive Quantity/i);
    await user.clear(qtyInput);
    await user.type(qtyInput, '4');
    await user.click(screen.getByRole('button', { name: /Confirm Partial Receipt/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/purchase/orders/po-p1/receive',
        expect.objectContaining({
          method: 'POST',
          body: expect.stringContaining('"receive_quantity":4'),
        }),
      );
    });
  });

  it('SalesPage submits partial sales delivery', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/sales/orders')) {
        return jsonResponse([
          {
            id: 'so-p1',
            order_number: 'SO-2026-00060',
            version: 1,
            status: 'confirmed',
            order_date: '2026-12-02',
            currency_code: 'USD',
            grand_total: '2500.00',
            contact: { name: 'Enterprise Buyer' },
            lines: [{ id: 'sol-1', description: 'Edge Terminal', quantity: '10', delivered_quantity: '0' }],
          },
        ]);
      }
      if (url.includes('/contacts') || url.includes('/products')) {
        return jsonResponse([]);
      }
      if (url.endsWith('/sales/orders/so-p1/deliver') && init?.method === 'POST') {
        return jsonResponse({ id: 'so-p1', status: 'partially_delivered' });
      }
      return jsonResponse({ subscriptions: [], mrr: '0.00', active_count: 0 });
    });

    renderWithQuery(<SalesPage />);
    await user.click(await screen.findByRole('button', { name: /Partial Delivery/i }));
    const qtyInput = await screen.findByLabelText(/Deliver Quantity/i);
    await user.clear(qtyInput);
    await user.type(qtyInput, '3');
    await user.click(screen.getByRole('button', { name: /Confirm Partial Delivery/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/sales/orders/so-p1/deliver',
        expect.objectContaining({
          method: 'POST',
          body: expect.stringContaining('"deliver_quantity":3'),
        }),
      );
    });
  });

  it('ManufacturingPage checks MRP material availability and renders shortages', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/manufacturing/overview')) {
        return jsonResponse({
          boms: [
            {
              id: 'bom-1',
              code: 'BOM-RACK',
              quantity: '1',
              unit_bom_cost: '125.00',
              product: { id: 'p-fin', sku: 'FIN-1', name: 'Server Rack' },
              lines: [{ id: 'bl-1', quantity: '5', component: { sku: 'COMP-1', name: 'Alu Bar' } }],
            },
          ],
          orders: [
            {
              id: 'mo-1',
              mo_number: 'MO-2026-00001',
              status: 'planned',
              quantity_to_produce: '2',
              quantity_produced: '0',
              mrp_ready: false,
              shortages_count: 1,
              product: { sku: 'FIN-1', name: 'Server Rack' },
              bom: { code: 'BOM-RACK' },
            },
          ],
        });
      }
      if (url.endsWith('/manufacturing/orders/mo-1/availability')) {
        return jsonResponse({
          mo_id: 'mo-1',
          mo_number: 'MO-2026-00001',
          quantity_to_produce: '2.00',
          ready: false,
          shortages_count: 1,
          total_shortage_cost: '175.00',
          components: [
            {
              product_id: 'p-comp',
              sku: 'COMP-1',
              name: 'Alu Bar',
              uom: 'unit',
              required_qty: '10.00',
              available_qty: '3.00',
              shortage_qty: '7.00',
              sufficient: false,
            },
          ],
        });
      }
      return jsonResponse({});
    });

    renderWithQuery(<ManufacturingPage />);
    expect(await screen.findByText(/1 Shortage/i)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Check MRP/i }));

    expect(await screen.findByText(/Short 7\.00/i)).toBeInTheDocument();
    expect(fetchMock).toHaveBeenCalledWith('/api/v1/manufacturing/orders/mo-1/availability', expect.anything());
  });

  it('InvoicingPage runs batch AR dunning and single overdue reminder', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/invoicing/invoices')) {
        return jsonResponse([
          {
            id: 'inv-od-1',
            invoice_number: 'INV-2026-00077',
            invoice_type: 'customer_invoice',
            status: 'posted',
            issue_date: '2025-01-01',
            due_date: '2025-01-15',
            currency_code: 'USD',
            grand_total: '500.00',
            amount_paid: '0.00',
            amount_due: '500.00',
            contact: { name: 'Late Buyer' },
          },
        ]);
      }
      if (url.endsWith('/contacts')) {
        return jsonResponse([]);
      }
      if (url.endsWith('/invoicing/dunning') && init?.method === 'POST') {
        return jsonResponse({ reminded_count: 1, total_overdue_amount: '500.00', invoices: [] });
      }
      if (url.endsWith('/invoicing/invoices/inv-od-1/remind') && init?.method === 'POST') {
        return jsonResponse({ invoice_number: 'INV-2026-00077', days_overdue: 12 });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<InvoicingPage />);
    expect(await screen.findByText('Overdue')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: /Send Reminder/i }));
    await user.click(screen.getByRole('button', { name: /Send AR Dunning/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/invoicing/invoices/inv-od-1/remind', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/invoicing/dunning', expect.objectContaining({ method: 'POST' }));
    });
  });

  it('InventoryPage exports stock ledger CSV and traces lot serial history', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:stock-ledger'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/inventory/overview')) {
        return jsonResponse({
          warehouses: [{ id: 'wh-1', code: 'WH-MAIN', name: 'Main Warehouse' }],
          quants: [],
          recent_moves: [],
          reorder_proposals: [],
        });
      }
      if (url.includes('/inventory/moves/export')) {
        return new Response('Reference,Product SKU\nADJ-1,LOT-1', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.includes('/inventory/trace?lot_serial=LOT-BATCH-99')) {
        return jsonResponse({
          lot_serial: 'LOT-BATCH-99',
          total_on_hand: '12.00',
          quants: [
            {
              id: 'sq-1',
              quantity_on_hand: '12.00',
              product: { sku: 'MED-1', name: 'Sensor Kit', uom: 'unit' },
              warehouse: { code: 'WH-MAIN', name: 'Main Warehouse' },
            },
          ],
          moves: [
            {
              id: 'sm-1',
              reference: 'ADJ-2026',
              move_type: 'adjustment',
              quantity_delta: '12',
              created_at: '2026-12-02T10:00:00Z',
              warehouse: { code: 'WH-MAIN' },
              product: { sku: 'MED-1' },
            },
          ],
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<InventoryPage />);
    await user.click(await screen.findByRole('button', { name: /Export Ledger CSV/i }));
    await user.type(screen.getByLabelText(/Lot or Serial Number/i), 'LOT-BATCH-99');
    await user.click(screen.getByRole('button', { name: /Trace Lot/i }));

    expect(await screen.findByText(/Total On Hand: 12\.00/i)).toBeInTheDocument();
    expect(fetchMock).toHaveBeenCalledWith('/api/v1/inventory/moves/export', expect.anything());
    expect(fetchMock).toHaveBeenCalledWith('/api/v1/inventory/trace?lot_serial=LOT-BATCH-99', expect.anything());
  });

  it('AccountingPage triggers trial balance CSV export', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:tb-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/accounting/overview')) {
        return jsonResponse({
          accounts: [],
          journals: [],
          fiscal_periods: [],
          entries: [],
          fixed_assets: [],
          payments: [],
          bank_statement_lines: [],
          statements: {
            profit_and_loss: { revenue: '1000.00', expenses: '200.00', net_profit: '800.00' },
            balance_sheet: { assets: '1000.00', liabilities: '0.00', equity: '200.00', current_earnings: '800.00', is_balanced: true },
            cash_flow: { cash_inflows: '1000.00', cash_outflows: '200.00', net_cash_flow: '800.00' },
            trial_balance: { total_debit: '1000.00', total_credit: '1000.00', is_balanced: true, rows: [] },
          },
        });
      }
      if (url.endsWith('/accounting/trial-balance/export')) {
        return new Response('Account Code,Debit,Credit\nTOTAL,1000.00,1000.00', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<AccountingPage />);
    await user.click(await screen.findByRole('button', { name: /Export Trial Balance CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/accounting/trial-balance/export', expect.anything());
    });
  });

  it('HrPage rejects pending leave and exports employee directory CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:emp-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/hr/overview')) {
        return jsonResponse({
          employees: [
            {
              id: 'emp-1',
              employee_code: 'EMP-01',
              full_name: 'Maya Dev',
              work_email: 'maya@funaos.local',
              job_title: 'Engineer',
              status: 'active',
              base_salary: '5000.00',
              currency_code: 'USD',
              annual_leave_balance_days: '20',
            },
          ],
          attendances: [],
          leave_requests: [
            {
              id: 'lv-1',
              leave_type: 'annual',
              start_date: '2026-12-10',
              days_requested: '2',
              status: 'pending',
              employee: { full_name: 'Maya Dev' },
            },
          ],
          job_postings: [],
        });
      }
      if (url.endsWith('/hr/leave/lv-1/reject') && init?.method === 'POST') {
        return jsonResponse({ id: 'lv-1', status: 'rejected' });
      }
      if (url.endsWith('/hr/employees/export')) {
        return new Response('Employee Code,Full Name\nEMP-01,Maya Dev', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<HrPage />);
    await user.click(await screen.findByRole('button', { name: /Export Directory CSV/i }));
    await user.click(screen.getByRole('button', { name: /Leave & Self-Service/i }));
    await user.click(await screen.findByRole('button', { name: /Reject/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/hr/employees/export', expect.anything());
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/hr/leave/lv-1/reject', expect.objectContaining({ method: 'POST' }));
    });
  });

  it('ProjectsPage updates project status and exports timesheets CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:ts-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/projects')) {
        return jsonResponse([
          {
            id: 'prj-1',
            code: 'PRJ-101',
            name: 'ERP Rollout',
            status: 'active',
            budget_amount: '15000',
            logged_hours: '4',
            billable_value: '300',
            budget_remaining: '14700',
            tasks: [],
          },
        ]);
      }
      if (url.includes('/contacts')) {
        return jsonResponse([]);
      }
      if (url.endsWith('/projects/prj-1/status') && init?.method === 'PATCH') {
        return jsonResponse({ id: 'prj-1', status: 'completed' });
      }
      if (url.endsWith('/projects/prj-1/timesheets/export')) {
        return new Response('Project Code,Hours\nPRJ-101,4.00', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<ProjectsPage />);
    const statusSelect = await screen.findByLabelText(/Status for PRJ-101/i);
    await user.selectOptions(statusSelect, 'completed');
    await user.click(screen.getByRole('button', { name: /Manage Tasks & Time/i }));
    await user.click(await screen.findByRole('button', { name: /Export Timesheets CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/projects/prj-1/status',
        expect.objectContaining({ method: 'PATCH', body: JSON.stringify({ status: 'completed' }) }),
      );
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/projects/prj-1/timesheets/export', expect.anything());
    });
  });

  it('CrmPage renders weighted forecast and exports pipeline CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:crm-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/crm/board')) {
        return jsonResponse({
          pipeline: {
            name: 'Standard B2B Pipeline',
            stages: [{ id: 'st-1', name: 'Qualified', probability: 40, is_won: false, is_lost: false }],
          },
          leads: [],
          forecast: {
            open_value: '25000.00',
            weighted_forecast: '10000.00',
            won_value: '8000.00',
            open_count: 2,
            won_count: 1,
            lost_count: 0,
          },
        });
      }
      if (url.endsWith('/crm/export')) {
        return new Response('Title,Weighted Forecast\nDeal,10000.00', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<CrmPage />);
    expect(await screen.findByText(/\$10000\.00/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Export Pipeline CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/crm/export', expect.anything());
    });
  });

  it('HelpdeskPage renders SLA summary metrics and exports tickets CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:hd-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/helpdesk/tickets')) {
        return jsonResponse([
          {
            id: 'tkt-1',
            ticket_number: 'TKT-00099',
            subject: 'Gateway timeout',
            description: 'SLA breached test',
            priority: 'urgent',
            stage: 'new',
            sla_due_at: '2026-01-01T00:00:00Z',
            sla_breached: true,
            csat_rating: null,
            comments: [],
          },
        ]);
      }
      if (url.endsWith('/helpdesk/sla-summary')) {
        return jsonResponse({
          total_tickets: 2,
          open_tickets: 1,
          resolved_tickets: 1,
          sla_breached_count: 1,
          sla_compliance_percent: '50.00',
          avg_csat: '4.50',
        });
      }
      if (url.endsWith('/helpdesk/tickets/export')) {
        return new Response('Ticket #,SLA Breached\nTKT-00099,yes', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<HelpdeskPage />);
    expect(await screen.findByText('50.00%')).toBeInTheDocument();
    expect(await screen.findByText('SLA Breached', { selector: 'span' })).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Export Tickets CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/helpdesk/tickets/export', expect.anything());
    });
  });

  it('GrantsPage updates grant status and exports donor CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:grants-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/grants/overview')) {
        return jsonResponse([
          {
            id: 'grt-1',
            grant_code: 'GRT-2026-01',
            title: 'Clean Water Initiative',
            donor_name: 'Global Fund',
            total_awarded: '50000.00',
            total_disbursed: '10000.00',
            remaining_balance: '40000.00',
            currency_code: 'USD',
            restricted: true,
            status: 'active',
          },
        ]);
      }
      if (url.endsWith('/grants/programs/grt-1/status') && init?.method === 'PATCH') {
        return jsonResponse({ id: 'grt-1', status: 'closed' });
      }
      if (url.endsWith('/grants/export')) {
        return new Response('Grant Code,Utilization %\nGRT-2026-01,20.00', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<GrantsPage />);
    const select = await screen.findByLabelText(/Status for GRT-2026-01/i);
    await user.selectOptions(select, 'closed');
    await user.click(screen.getByRole('button', { name: /Export Donor CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/grants/programs/grt-1/status',
        expect.objectContaining({ method: 'PATCH', body: JSON.stringify({ status: 'closed' }) }),
      );
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/grants/export', expect.anything());
    });
  });

  it('ExpensesPage exports claims CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:expenses-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/expenses/claims')) {
        return jsonResponse([
          {
            id: 'exp-1',
            claim_number: 'EXP-2026-00001',
            category: 'travel',
            description: 'Site trip',
            expense_date: '2026-12-01',
            amount: '150.00',
            currency_code: 'USD',
            status: 'posted',
          },
        ]);
      }
      if (url.endsWith('/expenses/claims/export')) {
        return new Response('Claim #,Amount\nEXP-2026-00001,150.00', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<ExpensesPage />);
    await user.click(await screen.findByRole('button', { name: /Export Claims CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/expenses/claims/export', expect.anything());
    });
  });

  it('HealthcarePage filters patients and exports encounters CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:hc-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.includes('/healthcare/overview')) {
        return jsonResponse({
          patients: [{ id: 'pat-1', mrn: 'MRN-1001', full_name: 'Amina Clinic', blood_group: 'A+' }],
          encounters: [],
        });
      }
      if (url.endsWith('/healthcare/encounters/export')) {
        return new Response('MRN,Status\nMRN-1001,completed', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<HealthcarePage />);
    await user.type(await screen.findByLabelText(/Search Patient MRN or Name/i), 'MRN-1001');
    await user.click(screen.getByRole('button', { name: /Export Encounters CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/healthcare/overview?q=MRN-1001', expect.anything());
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/healthcare/encounters/export', expect.anything());
    });
  });

  it('EducationPage triggers course roster CSV export', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:edu-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/education/overview')) {
        return jsonResponse({
          courses: [
            {
              id: 'crs-1',
              course_code: 'CS-360',
              title: 'Enterprise Databases',
              credits: 4,
              tuition_fee: '600.00',
              instructor_name: 'Prof. Tariq',
              enrollments: [],
            },
          ],
        });
      }
      if (url.endsWith('/education/courses/crs-1/roster/export')) {
        return new Response('Course Code,Student ID\nCS-360,STU-01', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<EducationPage />);
    await user.click(await screen.findByRole('button', { name: /Export Roster CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/education/courses/crs-1/roster/export', expect.anything());
    });
  });

  it('PosPage triggers POS shift Z-Report CSV export', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:pos-zrep'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/pos/overview')) {
        return jsonResponse({
          shifts: [
            {
              id: 'sh-1',
              terminal_code: 'POS-01',
              status: 'open',
              opening_cash: '250.00',
              z_report: {
                order_count: 1,
                cash_sales: '50.00',
                card_sales: '0.00',
                split_sales: '0.00',
                total_sales: '50.00',
                expected_cash: '300.00',
                closing_cash: null,
                cash_variance: null,
              },
            },
          ],
          orders: [],
        });
      }
      if (url.endsWith('/products')) {
        return jsonResponse([]);
      }
      if (url.endsWith('/pos/shifts/sh-1/export')) {
        return new Response('Receipt #,Grand Total\nZ-REPORT,50.00', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<PosPage />);
    await user.click(await screen.findByRole('button', { name: /Export Z-Report CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/pos/shifts/sh-1/export', expect.anything());
    });
  });

  it('MarketingPage triggers mailing list audience CSV export', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:mkt-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/marketing/overview')) {
        return jsonResponse({
          lists: [
            {
              id: 'lst-1',
              name: 'VIP Buyers',
              subscribers: [{ id: 'sub-1', email: 'vip@example.com', consented: true }],
            },
          ],
          campaigns: [],
        });
      }
      if (url.endsWith('/marketing/lists/lst-1/export')) {
        return new Response('Email,Consent Status\nvip@example.com,opted_in', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<MarketingPage />);
    await user.click(await screen.findByRole('button', { name: /Export Audience CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/marketing/lists/lst-1/export', expect.anything());
    });
  });

  it('EcommerceStorePage updates order fulfillment status and exports orders CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:ecom-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/ecommerce/overview')) {
        return jsonResponse({
          catalog: [],
          coupons: [],
          orders: [
            {
              id: 'eo-1',
              order_number: 'WEB-2026-00010',
              grand_total: '200.00',
              coupon_code: null,
              status: 'paid',
              contact: { name: 'Online Buyer' },
            },
          ],
        });
      }
      if (url.endsWith('/ecommerce/orders/eo-1/status') && init?.method === 'PATCH') {
        return jsonResponse({ id: 'eo-1', status: 'shipped' });
      }
      if (url.endsWith('/ecommerce/orders/export')) {
        return new Response('Order #,Status\nWEB-2026-00010,shipped', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<EcommerceStorePage />);
    const select = await screen.findByLabelText(/Status for WEB-2026-00010/i);
    await user.selectOptions(select, 'shipped');
    await user.click(screen.getByRole('button', { name: /Export Orders CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/ecommerce/orders/eo-1/status',
        expect.objectContaining({ method: 'PATCH', body: JSON.stringify({ status: 'shipped' }) }),
      );
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/ecommerce/orders/export', expect.anything());
    });
  });

  it('WebsiteBuilderPage unpublishes page and publishes CMS blog post', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/website/overview')) {
        return jsonResponse({
          pages: [
            {
              id: 'pg-1',
              slug: 'home',
              title: 'Home Page',
              status: 'published',
              version: 2,
              locale: 'en',
              sections: [{ id: 's1', type: 'hero', heading: 'Welcome' }],
            },
          ],
          posts: [],
        });
      }
      if (url.endsWith('/website/pages/pg-1/unpublish') && init?.method === 'POST') {
        return jsonResponse({ id: 'pg-1', status: 'draft' });
      }
      if (url.endsWith('/website/posts') && init?.method === 'POST') {
        return jsonResponse({ id: 'post-1', title: 'Launch Update', status: 'published' }, 201);
      }
      return jsonResponse({});
    });

    renderWithQuery(<WebsiteBuilderPage />);
    await user.click(await screen.findByRole('button', { name: /Unpublish/i }));
    await user.type(screen.getByPlaceholderText(/Post headline/i), 'Launch Update');
    await user.type(screen.getByPlaceholderText(/Post body summary/i), 'Phase 38 release');
    await user.click(screen.getByRole('button', { name: /Publish Post/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/website/pages/pg-1/unpublish', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/website/posts', expect.objectContaining({ method: 'POST' }));
    });
  });

  it('FleetPage updates vehicle status and exports fleet CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:fleet-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/fleet/vehicles')) {
        return jsonResponse([
          {
            id: 'veh-1',
            plate_number: 'FLT-101',
            model_name: 'Cargo Van',
            odometer_km: 12000,
            status: 'active',
            total_maintenance_cost: '250.00',
            maintenance_logs: [],
          },
        ]);
      }
      if (url.endsWith('/fleet/vehicles/veh-1/status') && init?.method === 'PATCH') {
        return jsonResponse({ id: 'veh-1', status: 'retired' });
      }
      if (url.endsWith('/fleet/vehicles/export')) {
        return new Response('Plate Number,Status\nFLT-101,retired', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<FleetPage />);
    const select = await screen.findByLabelText(/Status for FLT-101/i);
    await user.selectOptions(select, 'retired');
    await user.click(screen.getByRole('button', { name: /Export Fleet CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/fleet/vehicles/veh-1/status',
        expect.objectContaining({ method: 'PATCH', body: JSON.stringify({ status: 'retired' }) }),
      );
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/fleet/vehicles/export', expect.anything());
    });
  });

  it('AppBuilderPage exports dynamic custom app records CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:app-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/app-builder')) {
        return jsonResponse([
          {
            id: 'app-1',
            slug: 'safety-permits',
            name: 'Safety Permits',
            description: null,
            version: 1,
            fields_schema: [{ name: 'permit_code', label: 'Permit Code', type: 'text', required: true }],
            records: [],
          },
        ]);
      }
      if (url.endsWith('/app-builder/apps/app-1/export')) {
        return new Response('Permit Code,Created At\nPRM-1,2026-12-02', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<AppBuilderPage />);
    await user.click(await screen.findByRole('button', { name: /Export CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/app-builder/apps/app-1/export', expect.anything());
    });
  });

  it('SalesPage cancels confirmed order and exports sales orders CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:so-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/sales/orders')) {
        return jsonResponse([
          {
            id: 'so-c1',
            order_number: 'SO-2026-00090',
            version: 1,
            status: 'confirmed',
            order_date: '2026-12-02',
            currency_code: 'USD',
            grand_total: '900.00',
            contact: { name: 'Acme Buyer' },
            lines: [],
          },
        ]);
      }
      if (url.includes('/contacts') || url.includes('/products')) {
        return jsonResponse([]);
      }
      if (url.endsWith('/sales/orders/so-c1/cancel') && init?.method === 'POST') {
        return jsonResponse({ id: 'so-c1', status: 'cancelled' });
      }
      if (url.endsWith('/sales/orders/export')) {
        return new Response('Order #,Status\nSO-2026-00090,cancelled', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse({ subscriptions: [], mrr: '0.00', active_count: 0 });
    });

    renderWithQuery(<SalesPage />);
    await user.click(await screen.findByRole('button', { name: /Cancel Order/i }));
    await user.click(screen.getByRole('button', { name: /Export Orders CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/sales/orders/so-c1/cancel', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/sales/orders/export', expect.anything());
    });
  });

  it('PurchasePage cancels open PO and exports purchase orders CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:po-csv'),
      revokeObjectURL: vi.fn(),
    });

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/purchase/orders')) {
        return jsonResponse([
          {
            id: 'po-c1',
            po_number: 'PO-2026-00090',
            status: 'ordered',
            order_date: '2026-12-02',
            currency_code: 'USD',
            grand_total: '450.00',
            supplier: { name: 'Global Supply' },
            lines: [],
          },
        ]);
      }
      if (url.includes('/contacts') || url.includes('/products')) {
        return jsonResponse([]);
      }
      if (url.endsWith('/purchase/orders/po-c1/cancel') && init?.method === 'POST') {
        return jsonResponse({ id: 'po-c1', status: 'cancelled' });
      }
      if (url.endsWith('/purchase/orders/export')) {
        return new Response('PO #,Status\nPO-2026-00090,cancelled', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<PurchasePage />);
    await user.click(await screen.findByRole('button', { name: /Cancel PO/i }));
    await user.click(screen.getByRole('button', { name: /Export POs CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/purchase/orders/po-c1/cancel', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/purchase/orders/export', expect.anything());
    });
  });

  it('DataImportPage validates preview CSV and exports report CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:import-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/data-import/batches')) {
        return jsonResponse([]);
      }
      if (url.endsWith('/data-import/preview') && init?.method === 'POST') {
        return jsonResponse({
          id: 'batch-41',
          entity_type: 'contacts',
          status: 'previewed',
          total_rows: 2,
          valid_rows: 1,
          duplicate_rows: 1,
          error_rows: 0,
          committed_count: 0,
          preview_payload: [
            { row_number: 1, status: 'valid', data: { name: 'Island Logistics' } },
            { row_number: 2, status: 'duplicate', error: 'Duplicate email', data: { name: 'Northstar' } },
          ],
        }, 201);
      }
      if (url.endsWith('/data-import/batches/batch-41/export')) {
        return new Response('Row #,Entity Type,Validation Status\n1,contacts,valid', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<DataImportPage />);
    await user.click(await screen.findByRole('button', { name: /Validate & Preview Import/i }));
    await user.click(await screen.findByRole('button', { name: /Export Report CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/data-import/preview', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/data-import/batches/batch-41/export', expect.anything());
    });
  });

  it('WorkflowsPage unpublishes workflow and exports execution runs CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:wf-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/workflows') && (!init?.method || init.method === 'GET')) {
        return jsonResponse([
          {
            id: 'wf-41',
            name: 'Overdue Invoice Alert',
            trigger_event: 'invoice.overdue',
            is_published: true,
            version: 2,
            nodes: [{ id: 'n1', type: 'trigger', label: 'Invoice Overdue' }],
            executions: [{ id: 'ex1', status: 'completed', is_dry_run: false }],
          },
        ]);
      }
      if (url.endsWith('/workflows/wf-41/unpublish') && init?.method === 'POST') {
        return jsonResponse({ id: 'wf-41', is_published: false });
      }
      if (url.endsWith('/workflows/wf-41/executions/export')) {
        return new Response('Execution ID,Workflow,Status\nex1,Overdue Invoice Alert,completed', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<WorkflowsPage />);
    await user.click(await screen.findByRole('button', { name: /Unpublish/i }));
    await user.click(screen.getByRole('button', { name: /Export Runs CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/workflows/wf-41/unpublish', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/workflows/wf-41/executions/export', expect.anything());
    });
  });

  it('ManufacturingPage cancels planned MO and exports manufacturing orders CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:mo-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/manufacturing/overview')) {
        return jsonResponse({
          boms: [],
          orders: [
            {
              id: 'mo-42',
              mo_number: 'MO-2026-00042',
              status: 'planned',
              quantity_to_produce: '5.00',
              quantity_produced: '0.00',
              mrp_ready: true,
              shortages_count: 0,
              product: { sku: 'FG-42', name: 'Solar Inverter' },
              bom: { code: 'BOM-42' },
            },
          ],
        });
      }
      if (url.endsWith('/manufacturing/orders/mo-42/cancel') && init?.method === 'POST') {
        return jsonResponse({ id: 'mo-42', status: 'cancelled' });
      }
      if (url.endsWith('/manufacturing/orders/export')) {
        return new Response('MO #,Status\nMO-2026-00042,planned', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse({});
    });

    renderWithQuery(<ManufacturingPage />);
    await user.click(await screen.findByRole('button', { name: /Cancel MO/i }));
    await user.click(screen.getByRole('button', { name: /Export Orders CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/manufacturing/orders/mo-42/cancel', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/manufacturing/orders/export', expect.anything());
    });
  });

  it('AssetsPage filters condition status and exports assets CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:assets-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.includes('/assets/export')) {
        return new Response('Asset Tag,Name,Condition\nAST-42,Backup Gen,retired', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.includes('/assets')) {
        return jsonResponse([
          {
            id: 'asset-42',
            asset_tag: 'AST-42',
            name: 'Backup Gen',
            category: 'facility',
            location: 'Power Room',
            condition_status: 'retired',
          },
        ]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<AssetsPage />);
    await user.selectOptions(await screen.findByLabelText(/Filter asset condition/i), 'retired');
    await user.click(screen.getByRole('button', { name: /Export Assets CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/assets?condition_status=retired', expect.anything());
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/assets/export?condition_status=retired', expect.anything());
    });
  });

  it('ContactsPage filters role and exports contacts CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:contacts-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.includes('/contacts/export')) {
        return new Response('Name,Type,Customer,Supplier\nIsland Freight,company,No,Yes', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.includes('/contacts')) {
        return jsonResponse([
          {
            id: 'ct-43',
            type: 'company',
            name: 'Island Freight',
            email: 'ap@island.test',
            phone: null,
            is_customer: false,
            is_supplier: true,
            currency_code: 'USD',
            payment_terms_days: 30,
          },
        ]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<ContactsPage />);
    await user.selectOptions(await screen.findByLabelText(/Filter contact role/i), 'supplier');
    await user.click(screen.getByRole('button', { name: /Export Contacts CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/contacts?role=supplier', expect.anything());
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/contacts/export?role=supplier', expect.anything());
    });
  });

  it('InvoicingPage filters status, cancels draft invoice, and exports invoices CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:inv-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.includes('/invoicing/invoices/export')) {
        return new Response('Invoice #,Status\nINV-43,cancelled', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.endsWith('/invoicing/invoices/inv-43/cancel') && init?.method === 'POST') {
        return jsonResponse({ id: 'inv-43', status: 'cancelled' });
      }
      if (url.includes('/invoicing/invoices')) {
        return jsonResponse([
          {
            id: 'inv-43',
            invoice_number: 'INV-43',
            invoice_type: 'customer_invoice',
            status: 'draft',
            issue_date: '2026-12-02',
            due_date: '2026-12-16',
            currency_code: 'USD',
            grand_total: '200.00',
            amount_paid: '0.00',
            amount_due: '200.00',
            contact: { name: 'Alpha Corp' },
          },
        ]);
      }
      if (url.includes('/contacts')) {
        return jsonResponse([]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<InvoicingPage />);
    await user.click(await screen.findByRole('button', { name: /Cancel Draft/i }));
    await user.selectOptions(screen.getByLabelText(/Filter invoice status/i), 'cancelled');
    await user.click(screen.getByRole('button', { name: /Export Invoices CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/invoicing/invoices/inv-43/cancel', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/invoicing/invoices?status=cancelled', expect.anything());
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/invoicing/invoices/export?status=cancelled', expect.anything());
    });
  });

  it('DocumentsPage exports filtered documents index CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:docs-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.includes('/documents/export')) {
        return new Response('Title,Folder,Status\nSOP-1,Security,approved', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.includes('/documents')) {
        return jsonResponse([
          {
            id: 'doc-44',
            folder: 'Security',
            title: 'SOP-1',
            doc_type: 'policy',
            version: 2,
            status: 'approved',
            content: 'Security handbook',
          },
        ]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<DocumentsPage />);
    await user.selectOptions(await screen.findByLabelText(/Filter Document Status/i), 'approved');
    await user.click(screen.getByRole('button', { name: /Export Index CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/documents?status=approved', expect.anything());
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/documents/export?status=approved', expect.anything());
    });
  });

  it('WebhooksPage rotates endpoint signing secret and exports webhooks CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:wh-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/webhooks/wh-44/rotate-secret') && init?.method === 'POST') {
        return jsonResponse({
          endpoint: { id: 'wh-44', name: 'ERP Sink', url: 'https://hooks.example.test/erp', events: ['invoice.posted'], is_active: true },
          signing_secret: 'new-secret-xyz-1234',
        });
      }
      if (url.endsWith('/webhooks/export')) {
        return new Response('Name,URL,Status\nERP Sink,https://hooks.example.test/erp,active', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.endsWith('/webhooks')) {
        return jsonResponse([
          {
            id: 'wh-44',
            name: 'ERP Sink',
            url: 'https://hooks.example.test/erp',
            events: ['invoice.posted'],
            is_active: true,
          },
        ]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<WebhooksPage />);
    await user.click(await screen.findByRole('button', { name: /Rotate Secret/i }));
    expect(await screen.findByText('new-secret-xyz-1234')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: /Export Webhooks CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/webhooks/wh-44/rotate-secret', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/webhooks/export', expect.anything());
    });
  });

  it('CollaborationPage exports channel transcript CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:collab-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/collaboration/channels/ch-45/export')) {
        return new Response('Message ID,Channel,Message\nm1,#general,Hello team', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.endsWith('/collaboration/channels')) {
        return jsonResponse([
          {
            id: 'ch-45',
            name: 'general',
            description: 'Main channel',
            messages: [{ id: 'm1', body: 'Hello team', created_at: '2026-12-03T08:00:00Z', author: { id: 'u1', name: 'Admin', email: 'admin@funaos.local' } }],
          },
        ]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<CollaborationPage />);
    await user.click(await screen.findByRole('button', { name: /Export Channel CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/collaboration/channels/ch-45/export', expect.anything());
    });
  });

  it('PortalPage exports partner statement CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:portal-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.includes('/portal/export')) {
        return new Response('Partner,Category,Reference #\nAcme,SALES ORDER,SO-1', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.includes('/portal/summary')) {
        return jsonResponse({
          partners: [{ id: 'ct-45', name: 'Acme Partner', is_customer: true, is_supplier: false }],
          selected_contact_id: 'ct-45',
          balance_summary: { open_receivable: '250.00', open_payable: '0.00' },
          sales_orders: [],
          purchase_orders: [],
          invoices: [],
          tickets: [],
        });
      }
      return jsonResponse({});
    });

    renderWithQuery(<PortalPage />);
    await user.click(await screen.findByRole('button', { name: /Export Statement CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/portal/export?contact_id=ct-45', expect.anything());
    });
  });

  it('AiPage filters logs, rejects pending AI action, and exports AI logs CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:ai-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.includes('/ai/logs/export')) {
        return new Response('Log ID,Tool Name,Status\nai1,create_project_task,rejected', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.endsWith('/ai/actions/ai-46/reject') && init?.method === 'POST') {
        return jsonResponse({ id: 'ai-46', status: 'rejected' });
      }
      if (url.includes('/ai/overview')) {
        return jsonResponse({
          providers: [],
          tools: {},
          logs: [
            {
              id: 'ai-46',
              prompt: 'Create task Security Check',
              tool_name: 'create_project_task',
              risk_tier: 'low_risk',
              status: 'preview_pending_approval',
            },
          ],
        });
      }
      return jsonResponse({});
    });

    renderWithQuery(<AiPage />);
    await user.click(await screen.findByRole('button', { name: /Reject/i }));
    await user.selectOptions(screen.getByLabelText(/Filter AI log status/i), 'rejected');
    await user.click(screen.getByRole('button', { name: /Export AI Logs CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/ai/actions/ai-46/reject', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/ai/overview?status=rejected', expect.anything());
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/ai/logs/export?status=rejected', expect.anything());
    });
  });

  it('IamUsersPage exports IAM user access matrix CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:iam-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/iam/users/export')) {
        return new Response('Name,Email,Status\nAdmin,admin@funaos.local,active', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.endsWith('/iam/users')) {
        return jsonResponse([]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(
      <Routes>
        <Route
          element={
            <Outlet
              context={{
                bootstrap: {
                  active_company: { id: 'comp-1', name: 'Acme HQ', code: 'ACME' },
                  companies: [{ id: 'comp-1', name: 'Acme HQ', code: 'ACME' }],
                },
              }}
            />
          }
        >
          <Route path="*" element={<IamUsersPage />} />
        </Route>
      </Routes>,
    );
    await user.click(await screen.findByRole('button', { name: /Export Users CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/iam/users/export', expect.anything());
    });
  });

  it('MarketplacePage uninstalls installed package and exports catalog CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:mp-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/marketplace/export')) {
        return new Response('Slug,Name,License Status\nloc-mv-dhivehi,Maldives Pack,active', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.endsWith('/marketplace/loc-mv-dhivehi/uninstall') && init?.method === 'POST') {
        return jsonResponse({ uninstalled: true, slug: 'loc-mv-dhivehi' });
      }
      if (url.endsWith('/marketplace')) {
        return jsonResponse([
          {
            slug: 'loc-mv-dhivehi',
            name: 'Maldives Localization',
            kind: 'localization_pack',
            publisher: 'FunaOS Official',
            is_verified: true,
            version: '1.0.0',
            price_monthly: '0.00',
            description: 'MVR & GST defaults',
            installed_version: '1.0.0',
          },
        ]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<MarketplacePage />);
    await user.click(await screen.findByRole('button', { name: /Uninstall/i }));
    await user.click(screen.getByRole('button', { name: /Export Catalog CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/marketplace/loc-mv-dhivehi/uninstall', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/marketplace/export', expect.anything());
    });
  });

  it('SettingsPage exports masked effective settings CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:settings-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/settings/export')) {
        return new Response('Group,Key,Scope,Encrypted,Effective Value\nbilling,prefix,company,No,INV-', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.endsWith('/settings')) {
        return jsonResponse([
          { group: 'billing', key: 'prefix', value: 'INV-', scope: 'company', is_encrypted: false },
        ]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(
      <Routes>
        <Route
          element={
            <Outlet
              context={{
                bootstrap: {
                  user: { id: 'u1', name: 'Admin', email: 'admin@funaos.local', mfa_enabled: false },
                  active_company: { id: 'comp-1', name: 'Acme HQ', code: 'ACME' },
                },
              }}
            />
          }
        >
          <Route path="*" element={<SettingsPage />} />
        </Route>
      </Routes>,
    );

    await user.click(screen.getByRole('button', { name: /Hierarchical Settings/i }));
    await user.click(await screen.findByRole('button', { name: /Export Settings CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/settings/export', expect.anything());
    });
  });

  it('IamRolesPage renders roles, runs permission simulator, and exports roles CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:roles-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/iam/roles/export')) {
        return new Response('Role Name,Slug\nAdmin,super-admin', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.endsWith('/iam/roles')) {
        return jsonResponse([
          {
            id: 'role-1',
            name: 'Super Admin',
            slug: 'super-admin',
            description: 'Full control',
            is_system: true,
            parent_role: null,
            permissions: [{ key: 'core.dashboard.view', module_slug: 'core-platform' }],
          },
        ]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(
      <Routes>
        <Route
          element={
            <Outlet
              context={{
                bootstrap: {
                  user: { id: 'u1', name: 'Admin', email: 'admin@funaos.local', mfa_enabled: false },
                  active_company: { id: 'comp-1', name: 'Acme HQ', code: 'ACME' },
                  companies: [{ id: 'comp-1', name: 'Acme HQ', code: 'ACME' }],
                },
              }}
            />
          }
        >
          <Route path="*" element={<IamRolesPage />} />
        </Route>
      </Routes>,
    );

    expect(await screen.findByText('Super Admin')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Export Roles CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/iam/roles/export', expect.anything());
    });
  });

  it('ModulesPage renders module cards and exports module registry CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:mods-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/modules/export')) {
        return new Response('Slug,Name,Status\ncore-platform,Core Platform,enabled', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.endsWith('/modules')) {
        return jsonResponse([
          {
            slug: 'core-platform',
            name: 'Core Platform Engine',
            version: '1.0.0',
            category: 'System',
            description: 'Multi-company foundation',
            icon: 'layers',
            is_core: true,
            status: 'enabled',
            dependencies: [],
            dependents: [],
            health: { status: 'healthy' },
            settings_schema: {},
            config: {},
          },
        ]);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<ModulesPage />);
    expect(await screen.findByText('Core Platform Engine')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Export Modules CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/modules/export', expect.anything());
    });
  });

  it('ReportsPage runs BI report and exports CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:rep-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/reports/run') && init?.method === 'POST') {
        return jsonResponse({
          data_source: 'stock_quants',
          summary: { row_count: 1 },
          rows: [{ sku: 'SKU-49', quantity_on_hand: '12.00' }],
        });
      }
      if (url.endsWith('/reports/export') && init?.method === 'POST') {
        return new Response('sku,quantity_on_hand\nSKU-49,12.00', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return jsonResponse([]);
    });

    renderWithQuery(<ReportsPage />);
    await user.click(await screen.findByRole('button', { name: /Run Report/i }));
    expect(await screen.findByText('SKU-49')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Export CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/reports/export', expect.objectContaining({ method: 'POST' }));
    });
  });

  it('SettingsPage exports companies directory CSV and WebsiteBuilderPage exports CMS CSV', async () => {
    const user = userEvent.setup();
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:cms-comp-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/companies/export')) {
        return new Response('Code,Name\nACME,Acme HQ', { status: 200, headers: { 'Content-Type': 'text/csv' } });
      }
      if (url.endsWith('/website/export')) {
        return new Response('Kind,Slug,Title\npage,home,Home', { status: 200, headers: { 'Content-Type': 'text/csv' } });
      }
      if (url.endsWith('/website/overview')) {
        return jsonResponse({ pages: [], posts: [] });
      }
      return jsonResponse([]);
    });

    renderWithQuery(
      <Routes>
        <Route
          element={
            <Outlet
              context={{
                bootstrap: {
                  user: { id: 'u1', name: 'Admin', email: 'admin@funaos.local', mfa_enabled: false },
                  active_company: { id: 'comp-1', name: 'Acme HQ', code: 'ACME' },
                },
              }}
            />
          }
        >
          <Route path="*" element={<SettingsPage />} />
        </Route>
      </Routes>,
    );

    await user.click(await screen.findByRole('button', { name: /Export Companies CSV/i }));

    renderWithQuery(<WebsiteBuilderPage />);
    await user.click(await screen.findByRole('button', { name: /Export CMS CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/companies/export', expect.anything());
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/website/export', expect.anything());
    });
  });

  it('PublicSitePage renders published CMS content cleanly and shows unavailable state on 404', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/website/public/spring-launch')) {
        return jsonResponse({
          id: 'wb-1',
          slug: 'spring-launch',
          title: 'Spring Launch',
          seo_title: 'Spring Launch 2026',
          seo_description: 'Enterprise modules live now.',
          status: 'published',
          version: 2,
          sections: [
            { id: 'hero', type: 'hero', heading: 'Built for Growth', body: 'Complete ERP workflow suite.' },
            { id: 'feat', type: 'features', heading: 'Multi-Company GL', body: 'Automated recurring postings.' },
          ],
        });
      }
      return new Response(JSON.stringify({ error: { message: 'Not found' } }), { status: 404 });
    });

    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={queryClient}>
        <MemoryRouter initialEntries={['/site/spring-launch']}>
          <Routes>
            <Route path="/site/:slug" element={<PublicSitePage />} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>,
    );

    expect(await screen.findByText('Built for Growth')).toBeInTheDocument();
    expect(screen.getByText('Multi-Company GL')).toBeInTheDocument();

    render(
      <QueryClientProvider client={queryClient}>
        <MemoryRouter initialEntries={['/site/missing-slug']}>
          <Routes>
            <Route path="/site/:slug" element={<PublicSitePage />} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>,
    );

    expect(await screen.findByText('Page Unavailable')).toBeInTheDocument();
  });

  it('ReportsPage renders grouped BI breakdown, DataImportPage triggers rollback, and PosPage triggers refund', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/reports/saved')) return jsonResponse([]);
      if (url.endsWith('/reports/run') && init?.method === 'POST') {
        return jsonResponse({
          data_source: 'invoices',
          summary: {
            row_count: 2,
            grouped_counts: { posted: 2 },
            grouped_totals: { posted: '1250.00' },
          },
          rows: [{ number: 'INV-1', status: 'posted', grand_total: '1250.00' }],
        });
      }
      if (url.endsWith('/data-import/batches')) {
        return jsonResponse([
          {
            id: 'imp-88',
            entity_type: 'employees',
            status: 'committed',
            total_rows: 3,
            valid_rows: 3,
            duplicate_rows: 0,
            error_rows: 0,
            committed_count: 3,
          },
        ]);
      }
      if (url.endsWith('/data-import/batches/imp-88/rollback') && init?.method === 'POST') {
        return jsonResponse({ id: 'imp-88', status: 'rolled_back' });
      }
      if (url.endsWith('/pos/overview')) {
        return jsonResponse({
          shifts: [],
          orders: [
            {
              id: 'pos-ord-9',
              receipt_number: 'POS-9009',
              payment_method: 'split',
              status: 'completed',
              grand_total: '84.50',
            },
          ],
        });
      }
      if (url.endsWith('/pos/orders/pos-ord-9/refund') && init?.method === 'POST') {
        return jsonResponse({ id: 'pos-ord-9', status: 'refunded' });
      }
      if (url.endsWith('/products')) return jsonResponse([]);
      return jsonResponse([]);
    });

    renderWithQuery(<ReportsPage />);
    await user.type(await screen.findByLabelText(/Group By/i), 'status');
    await user.type(screen.getByLabelText(/Sum Field/i), 'grand_total');
    await user.click(screen.getByRole('button', { name: /Run Report/i }));
    expect(await screen.findByText(/Grouped Breakdown \(Sum of grand_total\)/i)).toBeInTheDocument();

    renderWithQuery(<DataImportPage />);
    await user.click(await screen.findByRole('button', { name: /Rollback/i }));

    renderWithQuery(<PosPage />);
    await user.click(await screen.findByRole('button', { name: /Refund/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/data-import/batches/imp-88/rollback', expect.objectContaining({ method: 'POST' }));
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/pos/orders/pos-ord-9/refund', expect.objectContaining({ method: 'POST' }));
    });
  });

  it('GrantsPage creates a budget line allocation', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/grants/overview')) {
        return jsonResponse([
          {
            id: 'grt-9',
            grant_code: 'GRT-2026-09',
            title: 'Solar Borehole Program',
            donor_name: 'Clean Earth',
            total_awarded: '40000.00',
            total_disbursed: '0.00',
            remaining_balance: '40000.00',
            currency_code: 'USD',
            restricted: true,
            status: 'active',
            budget_lines: [],
            disbursements: [],
          },
        ]);
      }
      if (url.endsWith('/grants/programs/grt-9/budget-lines') && init?.method === 'POST') {
        return jsonResponse({ id: 'bl-1', category: 'Equipment', allocated_amount: '5000.00', spent_amount: '0.00' }, 201);
      }
      return jsonResponse([]);
    });

    renderWithQuery(<GrantsPage />);
    await user.type(await screen.findByPlaceholderText(/Budget category/i), 'Equipment');
    await user.click(screen.getByRole('button', { name: /Add Budget Line/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/grants/programs/grt-9/budget-lines',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });

  it('PublicSitePage /site renders published pages directory and blog feed, and SettingsPage loads System Diagnostics', async () => {
    const user = userEvent.setup();
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/website/public')) {
        return jsonResponse({
          pages: [{ id: 'p-1', slug: 'customer-hub', title: 'Customer Hub', seo_description: 'Self-service landing page.', status: 'published' }],
          posts: [{ id: 'post-1', slug: 'q4-release', title: 'Q4 Platform Release', excerpt: 'Billing & CMS updates.', body: 'Details', status: 'published' }],
        });
      }
      if (url.endsWith('/system/health')) {
        return jsonResponse({
          overall: 'healthy',
          php_version: '8.4.1',
          laravel_version: '12.0.0',
          environment: 'production',
          checks: {
            database: { status: 'healthy', driver: 'pgsql', error: null },
            cache: { status: 'healthy', driver: 'redis' },
            observability: { status: 'active', trace_context: 'w3c_traceparent', otlp_exporter: 'enabled' },
          },
          checked_at: '2026-12-03T10:00:00Z',
        });
      }
      return jsonResponse([]);
    });

    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={queryClient}>
        <MemoryRouter initialEntries={['/site']}>
          <Routes>
            <Route path="/site" element={<PublicSitePage />} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>,
    );

    expect(await screen.findByText('Customer Hub')).toBeInTheDocument();
    expect(screen.getByText('Q4 Platform Release')).toBeInTheDocument();

    renderWithQuery(
      <Routes>
        <Route
          element={
            <Outlet
              context={{
                bootstrap: {
                  user: { id: 'u1', name: 'Admin', email: 'admin@funaos.local', mfa_enabled: false },
                  active_company: { id: 'comp-1', name: 'Acme HQ', code: 'ACME' },
                },
              }}
            />
          }
        >
          <Route path="*" element={<SettingsPage />} />
        </Route>
      </Routes>,
    );

    await user.click(await screen.findByRole('button', { name: /System Diagnostics/i }));
    expect(await screen.findByText('Runtime Infrastructure Telemetry')).toBeInTheDocument();
    expect(screen.getByText(/Driver: pgsql/i)).toBeInTheDocument();

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/system/health', expect.anything());
    });
  });

  it('AccountingPage runs batch asset depreciation, exports General Ledger CSV, and supports ?create=1', async () => {
    const user = userEvent.setup();
    URL.createObjectURL = vi.fn(() => 'blob:gl-csv');
    URL.revokeObjectURL = vi.fn();

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init) => {
      const url = String(input);
      if (url.endsWith('/accounting/overview')) {
        return jsonResponse({
          accounts: [
            { id: 'acc-1', code: '1010', name: 'Bank', type: 'asset', is_system: true },
            { id: 'acc-2', code: '4000', name: 'Revenue', type: 'revenue', is_system: true },
          ],
          journals: [{ id: 'jrn-1', code: 'GEN', name: 'General Journal', type: 'general' }],
          fiscal_periods: [],
          entries: [],
          fixed_assets: [
            {
              id: 'fa-1',
              asset_code: 'FA-900',
              name: 'MRI Scanner',
              acquisition_cost: '12000.00',
              accumulated_depreciation: '0.00',
              status: 'active',
            },
          ],
          payments: [],
          bank_statement_lines: [],
          statements: {
            profit_and_loss: { revenue: '0.00', expenses: '0.00', net_profit: '0.00' },
            balance_sheet: { assets: '0.00', liabilities: '0.00', equity: '0.00', current_earnings: '0.00', is_balanced: true },
            cash_flow: { cash_inflows: '0.00', cash_outflows: '0.00', net_cash_flow: '0.00' },
            trial_balance: { total_debit: '0.00', total_credit: '0.00', is_balanced: true, rows: [] },
          },
        });
      }
      if (url.endsWith('/accounting/entries/export')) {
        return new Response('Entry #,Debit,Credit\nJE-1,100.00,100.00', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      if (url.endsWith('/accounting/assets/depreciate-all') && init?.method === 'POST') {
        return jsonResponse({ depreciated_count: 1, skipped_count: 0 });
      }
      return jsonResponse([]);
    });

    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    render(
      <QueryClientProvider client={queryClient}>
        <MemoryRouter initialEntries={['/accounting?create=1']}>
          <Routes>
            <Route path="/accounting" element={<AccountingPage />} />
          </Routes>
        </MemoryRouter>
      </QueryClientProvider>,
    );

    expect(await screen.findByText(/Post Balanced Journal Entry/i)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: /Close dialog/i }));

    await user.click(screen.getByRole('button', { name: /General Ledger Entries/i }));
    await user.click(await screen.findByRole('button', { name: /Export General Ledger CSV/i }));

    await user.click(screen.getByRole('button', { name: /Fixed Assets/i }));
    await user.click(await screen.findByRole('button', { name: /Depreciate All Due/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/accounting/entries/export', expect.anything());
      expect(fetchMock).toHaveBeenCalledWith(
        '/api/v1/accounting/assets/depreciate-all',
        expect.objectContaining({ method: 'POST' }),
      );
    });
  });
});
