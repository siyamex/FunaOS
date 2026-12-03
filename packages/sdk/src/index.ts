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

  // Wave A-D Typed Client Methods
  disposeAsset(assetId: string, payload: { disposal_amount: number; disposal_date?: string }) {
    return this.request<Record<string, unknown>>(`/accounting/assets/${assetId}/dispose`, {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  }

  createRecurringJournal(payload: {
    name: string;
    journal_id: string;
    frequency: 'monthly' | 'quarterly' | 'annual';
    next_run_date: string;
    lines: Array<{ account_id: string; debit?: number; credit?: number; label?: string }>;
  }) {
    return this.request<Record<string, unknown>>('/accounting/recurring', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  }

  runRecurringJournal(templateId: string) {
    return this.request<Record<string, unknown>>(`/accounting/recurring/${templateId}/run`, {
      method: 'POST',
      body: JSON.stringify({}),
    });
  }

  updateEmployee(employeeId: string, payload: Record<string, unknown>) {
    return this.request<Record<string, unknown>>(`/hr/employees/${employeeId}`, {
      method: 'PATCH',
      body: JSON.stringify(payload),
    });
  }

  updateApplicantStage(applicantId: string, stage: string) {
    return this.request<Record<string, unknown>>(`/hr/applicants/${applicantId}/stage`, {
      method: 'PATCH',
      body: JSON.stringify({ stage }),
    });
  }

  assignHelpdeskTicket(ticketId: string, assignedToUserId: string) {
    return this.request<Record<string, unknown>>(`/helpdesk/tickets/${ticketId}/assign`, {
      method: 'PATCH',
      body: JSON.stringify({ assigned_to_user_id: assignedToUserId }),
    });
  }

  listWebhookDeliveries() {
    return this.request<{ data: Record<string, unknown>[] }>('/webhooks/deliveries');
  }

  rollbackImportBatch(batchId: string) {
    return this.request<Record<string, unknown>>(`/data-import/batches/${batchId}/rollback`, {
      method: 'POST',
      body: JSON.stringify({}),
    });
  }

  testAiProvider(providerId: string) {
    return this.request<Record<string, unknown>>(`/ai/providers/${providerId}/test`, {
      method: 'POST',
      body: JSON.stringify({}),
    });
  }

  refundPosOrder(orderId: string) {
    return this.request<Record<string, unknown>>(`/pos/orders/${orderId}/refund`, {
      method: 'POST',
      body: JSON.stringify({}),
    });
  }

  saveEcommerceCart(payload: {
    session_key: string;
    customer_email?: string;
    items: Array<{ product_id?: string; name?: string; quantity: number; unit_price: number }>;
  }) {
    return this.request<Record<string, unknown>>('/ecommerce/cart', {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  }

  acceptPortalQuote(orderId: string, payload: { accepted_by: string; acceptance_note?: string }) {
    return this.request<Record<string, unknown>>(`/portal/orders/${orderId}/accept`, {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  }

  getPublicWebsitePage(slug: string) {
    return this.request<{
      data: {
        id: string;
        slug: string;
        title: string;
        seo_title?: string | null;
        seo_description?: string | null;
        sections?: Array<{ type?: string; heading?: string; body?: string; cta_label?: string; cta_href?: string }>;
        status: string;
        version?: number;
        locale?: string;
      };
    }>(`/website/public/${encodeURIComponent(slug)}`);
  }

  billHealthcareEncounter(encounterId: string, payload: { fee: number; description?: string }) {
    return this.request<Record<string, unknown>>(`/healthcare/encounters/${encounterId}/bill`, {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  }

  billEducationEnrollment(enrollmentId: string) {
    return this.request<Record<string, unknown>>(`/education/enrollments/${enrollmentId}/invoice`, {
      method: 'POST',
      body: JSON.stringify({}),
    });
  }

  createGrantBudgetLine(programId: string, payload: { category: string; allocated_amount: number }) {
    return this.request<Record<string, unknown>>(`/grants/programs/${programId}/budget-lines`, {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  }

  getPublicWebsiteIndex() {
    return this.request<{
      data: {
        pages: Array<{ id: string; slug: string; title: string; seo_title?: string | null; seo_description?: string | null }>;
        posts: Array<{ id: string; slug: string; title: string; excerpt?: string | null; body: string; published_at?: string | null }>;
      };
    }>('/website/public');
  }

  verifyAuditChain() {
    return this.request<{ data: { valid: boolean; checked_count: number; broken_at_id: number | null } }>('/audit-logs/verify');
  }

  depreciateAllAssets(entryDate?: string) {
    return this.request<{ data: { depreciated_count: number; skipped_count: number } }>('/accounting/assets/depreciate-all', {
      method: 'POST',
      body: JSON.stringify(entryDate ? { entry_date: entryDate } : {}),
    });
  }

  exportGeneralLedgerCsv() {
    return this.fetchCsv('/accounting/entries/export');
  }
}
