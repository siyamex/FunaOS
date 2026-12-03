export interface FunaSdkConfig {
  baseUrl: string;
  token?: string;
  companyId?: string;
}

export interface ApiEnvelope<T> {
  data: T;
  meta?: Record<string, unknown>;
}

/**
 * Official FunaOS API & Extension SDK client for external integrations and custom apps.
 */
export class FunaClient {
  private token?: string;
  private companyId?: string;

  constructor(private readonly config: FunaSdkConfig) {
    this.token = config.token;
    this.companyId = config.companyId;
  }

  setToken(token: string): void {
    this.token = token;
  }

  setCompanyId(companyId: string): void {
    this.companyId = companyId;
  }

  private buildHeaders(initHeaders?: HeadersInit, body?: BodyInit | null): Headers {
    const headers = new Headers(initHeaders);
    headers.set('Accept', 'application/json');
    if (body && !(body instanceof FormData) && !headers.has('Content-Type')) {
      headers.set('Content-Type', 'application/json');
    }
    if (this.token) {
      headers.set('Authorization', `Bearer ${this.token}`);
    }
    if (this.companyId) {
      headers.set('X-Company-Id', this.companyId);
    }
    return headers;
  }

  async request<T>(path: string, init: RequestInit = {}): Promise<ApiEnvelope<T>> {
    const headers = this.buildHeaders(init.headers, init.body);
    const res = await fetch(`${this.config.baseUrl.replace(/\/$/, '')}${path}`, {
      ...init,
      headers,
    });

    const json = await res.json();
    if (!res.ok) {
      throw new Error(json?.error?.message || `FunaOS API Error (${res.status})`);
    }
    return json as ApiEnvelope<T>;
  }

  async fetchCsv(path: string, init: RequestInit = {}): Promise<string> {
    const headers = this.buildHeaders(init.headers, init.body);
    headers.set('Accept', 'text/csv');
    const res = await fetch(`${this.config.baseUrl.replace(/\/$/, '')}${path}`, {
      ...init,
      headers,
    });
    if (!res.ok) {
      throw new Error(`FunaOS CSV Export Error (${res.status})`);
    }
    return res.text();
  }

  async login(email: string, password: string, mfaCode?: string) {
    const res = await this.request<{ token: string; user: { id: string; default_company_id: string | null } }>(
      '/auth/login',
      {
        method: 'POST',
        body: JSON.stringify({ email, password, mfa_code: mfaCode }),
      },
    );
    this.token = res.data.token;
    if (res.data.user.default_company_id) {
      this.companyId = res.data.user.default_company_id;
    }
    return res.data;
  }

  getBootstrap() {
    return this.request('/bootstrap');
  }

  listCompanies() {
    return this.request('/companies');
  }

  listUsers(query?: string) {
    return this.request(query ? `/iam/users?q=${encodeURIComponent(query)}` : '/iam/users');
  }

  listRoles() {
    return this.request('/iam/roles');
  }

  listModules() {
    return this.request('/modules');
  }

  search(query: string, limit = 20) {
    return this.request(`/search?q=${encodeURIComponent(query)}&limit=${limit}`);
  }

  getSystemHealth() {
    return this.request('/system/health');
  }

  // AI & Automation
  runAiPrompt(prompt: string) {
    return this.request('/ai/prompt', { method: 'POST', body: JSON.stringify({ prompt }) });
  }

  approveAiAction(id: string) {
    return this.request(`/ai/actions/${encodeURIComponent(id)}/approve`, { method: 'POST' });
  }

  rejectAiAction(id: string) {
    return this.request(`/ai/actions/${encodeURIComponent(id)}/reject`, { method: 'POST' });
  }

  listWorkflows() {
    return this.request('/workflows');
  }

  publishWorkflow(id: string) {
    return this.request(`/workflows/${encodeURIComponent(id)}/publish`, { method: 'POST' });
  }

  unpublishWorkflow(id: string) {
    return this.request(`/workflows/${encodeURIComponent(id)}/unpublish`, { method: 'POST' });
  }

  // Finance, Orders & Supply Chain
  listInvoices(status?: string) {
    return this.request(status ? `/invoicing/invoices?status=${encodeURIComponent(status)}` : '/invoicing/invoices');
  }

  cancelInvoice(id: string) {
    return this.request(`/invoicing/invoices/${encodeURIComponent(id)}/cancel`, { method: 'POST' });
  }

  getInvoicePrintable(id: string) {
    return this.request<{ invoice_number: string; html: string }>(`/invoicing/invoices/${encodeURIComponent(id)}/print`);
  }

  createCurrencyRate(payload: { from_currency: string; to_currency: string; rate: number; effective_date?: string }) {
    return this.request('/accounting/currency-rates', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  }

  cancelSalesOrder(id: string) {
    return this.request(`/sales/orders/${encodeURIComponent(id)}/cancel`, { method: 'POST' });
  }

  cancelPurchaseOrder(id: string) {
    return this.request(`/purchase/orders/${encodeURIComponent(id)}/cancel`, { method: 'POST' });
  }

  // Webhooks, Portal & Collaboration
  rotateWebhookSecret(id: string, secret?: string) {
    return this.request<{ endpoint: unknown; signing_secret: string }>(
      `/webhooks/${encodeURIComponent(id)}/rotate-secret`,
      {
        method: 'POST',
        body: secret ? JSON.stringify({ secret }) : undefined,
      },
    );
  }

  getPortalSummary(contactId?: string) {
    const q = contactId ? `?contact_id=${encodeURIComponent(contactId)}` : '';
    return this.request(`/portal/summary${q}`);
  }

  postRecordComment(entityType: string, entityId: string, body: string, isInternal = true) {
    return this.request('/collaboration/comments', {
      method: 'POST',
      body: JSON.stringify({ entity_type: entityType, entity_id: entityId, body, is_internal: isInternal }),
    });
  }

  // Platform CSV Exports
  exportAuditLogsCsv() {
    return this.fetchCsv('/audit-logs/export');
  }

  exportSettingsCsv() {
    return this.fetchCsv('/settings/export');
  }

  exportModulesCsv() {
    return this.fetchCsv('/modules/export');
  }

  exportIamRolesCsv() {
    return this.fetchCsv('/iam/roles/export');
  }
}
