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

  async request<T>(path: string, init: RequestInit = {}): Promise<ApiEnvelope<T>> {
    const headers = new Headers(init.headers);
    headers.set('Accept', 'application/json');
    if (init.body && !(init.body instanceof FormData) && !headers.has('Content-Type')) {
      headers.set('Content-Type', 'application/json');
    }
    if (this.token) {
      headers.set('Authorization', `Bearer ${this.token}`);
    }
    if (this.companyId) {
      headers.set('X-Company-Id', this.companyId);
    }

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

  runAiPrompt(prompt: string) {
    return this.request('/ai/prompt', { method: 'POST', body: JSON.stringify({ prompt }) });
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

  listInvoices() {
    return this.request('/invoicing/invoices');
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
}
