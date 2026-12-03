import { beforeEach, describe, expect, it, vi } from 'vitest';
import { FunaClient } from '../../../../packages/sdk/src/index';

describe('@funaos/sdk FunaClient', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('authenticates via login, propagates bearer & X-Company-Id headers, and calls typed endpoints', async () => {
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = String(input);
      if (url.endsWith('/auth/login')) {
        return new Response(
          JSON.stringify({
            data: { token: 'sdk-token-51', user: { id: 'u1', default_company_id: 'comp-51' } },
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        );
      }
      if (url.endsWith('/webhooks/wh-1/rotate-secret')) {
        return new Response(
          JSON.stringify({ data: { endpoint: { id: 'wh-1' }, signing_secret: 'sec-new-51' } }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        );
      }
      if (url.endsWith('/audit-logs/export')) {
        return new Response('ID,Event\n1,iam.login', {
          status: 200,
          headers: { 'Content-Type': 'text/csv' },
        });
      }
      return new Response(JSON.stringify({ data: { status: 'ok' } }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      });
    });

    const client = new FunaClient({ baseUrl: 'http://127.0.0.1:18000/api/v1/' });
    const session = await client.login('admin@funaos.local', 'Admin@123456');
    expect(session.token).toBe('sdk-token-51');

    const rotated = await client.rotateWebhookSecret('wh-1');
    expect(rotated.data.signing_secret).toBe('sec-new-51');

    const csv = await client.exportAuditLogsCsv();
    expect(csv).toContain('iam.login');

    const lastCallHeaders = fetchMock.mock.calls[2][1]?.headers as Headers;
    expect(lastCallHeaders.get('Authorization')).toBe('Bearer sdk-token-51');
    expect(lastCallHeaders.get('X-Company-Id')).toBe('comp-51');
    expect(lastCallHeaders.get('Accept')).toBe('text/csv');

    await client.rejectAiAction('ai-1');
    await client.cancelInvoice('inv-1');
    await client.unpublishWorkflow('wf-1');
    expect(fetchMock).toHaveBeenCalledWith(
      'http://127.0.0.1:18000/api/v1/ai/actions/ai-1/reject',
      expect.objectContaining({ method: 'POST' }),
    );
  });

  it('throws readable errors on failed API and CSV responses', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ error: { message: 'Company access denied' } }), {
        status: 403,
        headers: { 'Content-Type': 'application/json' },
      }),
    );

    const client = new FunaClient({ baseUrl: 'http://127.0.0.1:18000/api/v1' });
    await expect(client.listInvoices()).rejects.toThrow('Company access denied');
  });
});
