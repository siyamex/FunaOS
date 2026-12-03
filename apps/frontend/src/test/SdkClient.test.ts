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

    await client.disposeAsset('ast-1', { disposal_amount: 1200 });
    await client.createRecurringJournal({
      name: 'Monthly Rent',
      journal_id: 'jrn-1',
      frequency: 'monthly',
      next_run_date: '2026-12-01',
      lines: [
        { account_id: 'acc-1', debit: 500 },
        { account_id: 'acc-2', credit: 500 },
      ],
    });
    await client.runRecurringJournal('rec-1');
    await client.updateEmployee('emp-1', { job_title: 'Lead Engineer' });
    await client.updateApplicantStage('app-1', 'offer');
    await client.assignHelpdeskTicket('tkt-1', 'usr-2');
    await client.listWebhookDeliveries();
    await client.rollbackImportBatch('imp-1');
    await client.testAiProvider('prv-1');
    await client.refundPosOrder('pos-1');
    await client.saveEcommerceCart({ session_key: 'sess-1', items: [{ name: 'Desk', quantity: 1, unit_price: 99 }] });
    await client.acceptPortalQuote('ord-1', { accepted_by: 'Ada', acceptance_note: 'Approved' });
    await client.getPublicWebsitePage('spring promo');
    await client.billHealthcareEncounter('enc-1', { fee: 180 });
    await client.billEducationEnrollment('enr-1');
    await client.createGrantBudgetLine('prg-1', { category: 'Equipment', allocated_amount: 5000 });
    await client.getPublicWebsiteIndex();
    await client.getSystemHealth();
    await client.verifyAuditChain();
    await client.depreciateAllAssets('2026-12-01');
    await client.exportGeneralLedgerCsv();

    expect(fetchMock).toHaveBeenCalledWith(
      'http://127.0.0.1:18000/api/v1/website/public',
      expect.objectContaining({}),
    );
    expect(fetchMock).toHaveBeenCalledWith(
      'http://127.0.0.1:18000/api/v1/accounting/assets/depreciate-all',
      expect.objectContaining({ method: 'POST' }),
    );
    expect(fetchMock).toHaveBeenCalledWith(
      'http://127.0.0.1:18000/api/v1/accounting/entries/export',
      expect.objectContaining({}),
    );
    expect(fetchMock).toHaveBeenCalledWith(
      'http://127.0.0.1:18000/api/v1/system/health',
      expect.objectContaining({}),
    );
    expect(fetchMock).toHaveBeenCalledWith(
      'http://127.0.0.1:18000/api/v1/audit-logs/verify',
      expect.objectContaining({}),
    );

    expect(fetchMock).toHaveBeenCalledWith(
      'http://127.0.0.1:18000/api/v1/accounting/assets/ast-1/dispose',
      expect.objectContaining({ method: 'POST' }),
    );
    expect(fetchMock).toHaveBeenCalledWith(
      'http://127.0.0.1:18000/api/v1/hr/applicants/app-1/stage',
      expect.objectContaining({ method: 'PATCH' }),
    );
    expect(fetchMock).toHaveBeenCalledWith(
      'http://127.0.0.1:18000/api/v1/website/public/spring%20promo',
      expect.objectContaining({}),
    );
    expect(fetchMock).toHaveBeenCalledWith(
      'http://127.0.0.1:18000/api/v1/grants/programs/prg-1/budget-lines',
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
