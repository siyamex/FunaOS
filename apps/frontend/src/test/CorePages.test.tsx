import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it, vi, beforeEach } from 'vitest';
import { LoginPage } from '@/core/pages/LoginPage';
import { AppShell } from '@/core/shell/AppShell';
import { CommandPalette } from '@/core/shell/CommandPalette';
import { AppIcon } from '@/core/shell/IconMap';
import { DataTable } from '@/components/ui/DataTable';
import { useAppStore } from '@/store/useAppStore';
import type { BootstrapData } from '@/types/core';

function renderWithQuery(ui: React.ReactNode) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter>{ui}</MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('LoginPage validation & MFA flow', () => {
  beforeEach(() => {
    useAppStore.setState({ token: null, activeCompanyId: null });
    vi.restoreAllMocks();
  });

  it('validates invalid email before calling API', async () => {
    const user = userEvent.setup();
    renderWithQuery(<LoginPage />);

    await user.type(screen.getByLabelText(/work email/i), 'not-an-email');
    await user.click(screen.getByRole('button', { name: /sign in/i }));

    expect(await screen.findByText(/enter a valid email address/i)).toBeInTheDocument();
  });

  it('reveals MFA challenge input when backend responds with MFA_REQUIRED', async () => {
    const user = userEvent.setup();
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          error: { code: 'MFA_REQUIRED', message: 'Multi-factor authentication code is required.' },
        }),
        { status: 428, headers: { 'Content-Type': 'application/json' } },
      ),
    );

    renderWithQuery(<LoginPage />);

    await user.type(screen.getByLabelText(/work email/i), 'admin@funaos.local');
    await user.type(screen.getByLabelText(/password/i), 'Admin@123456');
    await user.click(screen.getByRole('button', { name: /sign in/i }));

    await waitFor(() => {
      expect(screen.getByLabelText(/authenticator \/ recovery code/i)).toBeInTheDocument();
    });
  });
});

describe('DataTable reusable component', () => {
  it('filters records and toggles density cleanly', async () => {
    const user = userEvent.setup();
    const rows = [
      { id: '1', name: 'Acme Global HQ', code: 'ACME-HQ' },
      { id: '2', name: 'Acme Maldives', code: 'ACME-MV' },
    ];

    render(
      <DataTable
        data={rows}
        columns={[
          { accessorKey: 'name', header: 'Name' },
          { accessorKey: 'code', header: 'Code' },
        ]}
      />,
    );

    expect(screen.getByText('Acme Global HQ')).toBeInTheDocument();
    expect(screen.getByText('Acme Maldives')).toBeInTheDocument();

    await user.type(screen.getByPlaceholderText(/filter records/i), 'Maldives');
    expect(screen.queryByText('Acme Global HQ')).not.toBeInTheDocument();
    expect(screen.getByText('Acme Maldives')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: /density:/i }));
    expect(screen.getByRole('button', { name: /density: compact/i })).toBeInTheDocument();
  });
});

describe('CommandPalette universal navigation', () => {
  it('opens and filters navigation commands cleanly', async () => {
    const user = userEvent.setup();
    useAppStore.setState({ commandPaletteOpen: true });

    const bootstrap: BootstrapData = {
      tenant: { id: 't1', name: 'Acme', slug: 'acme', plan: 'enterprise', status: 'active' },
      user: { id: 'u1', name: 'Amina', email: 'admin@funaos.local', locale: 'en', timezone: 'UTC', mfa_enabled: false },
      active_company: null,
      companies: [],
      navigation: [
        { id: '1', module_slug: 'core-platform', label: 'Dashboard', path: '/', icon: 'layout-dashboard', group: 'Workspace', permission: null, order: 1 },
        { id: '2', module_slug: 'accounting', label: 'Accounting', path: '/accounting', icon: 'shield-check', group: 'Finance', permission: null, order: 2 },
      ],
      enabled_modules: ['core-platform', 'accounting'],
      permissions: [],
      unread_notifications: 0,
    };

    renderWithQuery(<CommandPalette bootstrap={bootstrap} />);

    expect(screen.getByText('Dashboard')).toBeInTheDocument();
    expect(screen.getByText('Accounting')).toBeInTheDocument();

    await user.type(screen.getByPlaceholderText(/type a command/i), 'Accounting');
    expect(screen.queryByText('Dashboard')).not.toBeInTheDocument();
    expect(screen.getByText('Accounting')).toBeInTheDocument();
  });
});

describe('Liquid Glass AppShell Launchpad & Colorful AppIcons', () => {
  it('renders colorful squircle AppIcon and opens interactive App Launchpad', async () => {
    const user = userEvent.setup();
    useAppStore.setState({ commandPaletteOpen: false, token: 'test-token' });
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            tenant: { id: 't1', name: 'Acme', slug: 'acme', plan: 'enterprise', status: 'active' },
            user: { id: 'u1', name: 'Amina', email: 'admin@funaos.local', locale: 'en', timezone: 'UTC', mfa_enabled: false },
            active_company: { id: 'c1', tenant_id: 't1', name: 'Acme HQ', code: 'ACME', currency_code: 'USD', locale: 'en', timezone: 'UTC', fiscal_year_start_month: 1, country_code: 'US', is_active: true },
            companies: [],
            navigation: [
              { id: 'dashboard', module_slug: 'core-platform', label: 'Dashboard', path: '/', icon: 'layout-dashboard', group: 'Workspace', permission: null, order: 1 },
              { id: 'invoicing', module_slug: 'invoicing', label: 'Invoicing', path: '/invoicing', icon: 'scroll-text', group: 'Finance', permission: null, order: 2 },
            ],
            enabled_modules: ['core-platform', 'invoicing'],
            permissions: [],
            unread_notifications: 0,
          },
        }),
        { status: 200, headers: { 'Content-Type': 'application/json' } },
      ),
    );

    const { container } = render(
      <AppIcon appKey="invoicing" size="md" />,
    );
    expect(container.querySelector('.liquid-squircle')).toBeInTheDocument();

    renderWithQuery(<AppShell />);
    await user.click(await screen.findByRole('button', { name: /Open App Launchpad/i }));
    expect(await screen.findByText('FunaOS App Launchpad')).toBeInTheDocument();
    expect(screen.getByText('Bills, payments & AR dunning')).toBeInTheDocument();
  });

  it('exports notifications CSV from notification popover cleanly', async () => {
    const user = userEvent.setup();
    useAppStore.setState({ commandPaletteOpen: false, token: 'test-token' });
    vi.stubGlobal('URL', {
      ...URL,
      createObjectURL: vi.fn(() => 'blob:notif-csv'),
      revokeObjectURL: vi.fn(),
    });
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = typeof input === 'string' ? input : input.toString();
      if (url.endsWith('/bootstrap')) {
        return new Response(
          JSON.stringify({
            data: {
              tenant: { id: 't1', name: 'Acme', slug: 'acme', plan: 'enterprise', status: 'active' },
              user: { id: 'u1', name: 'Amina', email: 'admin@funaos.local', locale: 'en', timezone: 'UTC', mfa_enabled: false },
              active_company: { id: 'c1', tenant_id: 't1', name: 'Acme HQ', code: 'ACME', currency_code: 'USD', locale: 'en', timezone: 'UTC', fiscal_year_start_month: 1, country_code: 'US', is_active: true },
              companies: [],
              navigation: [],
              enabled_modules: ['core-platform'],
              permissions: [],
              unread_notifications: 1,
            },
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        );
      }
      if (url.endsWith('/notifications/export')) {
        return new Response('ID,Title,Status\nn1,Alert,Unread', { status: 200, headers: { 'Content-Type': 'text/csv' } });
      }
      if (url.endsWith('/notifications')) {
        return new Response(JSON.stringify({ data: [] }), { status: 200, headers: { 'Content-Type': 'application/json' } });
      }
      return new Response(JSON.stringify({ data: {} }), { status: 200, headers: { 'Content-Type': 'application/json' } });
    });

    renderWithQuery(<AppShell />);
    await user.click(await screen.findByRole('button', { name: /Notifications/i }));
    await user.click(await screen.findByRole('button', { name: /Export Notifications CSV/i }));

    await waitFor(() => {
      expect(fetchMock).toHaveBeenCalledWith('/api/v1/notifications/export', expect.anything());
    });
  });
});
