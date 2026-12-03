import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, ExternalLink, FileText, LifeBuoy, ShoppingBag, Truck } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface PortalPayload {
  partners: Array<{ id: string; name: string; email?: string | null; is_customer: boolean; is_supplier: boolean }>;
  selected_contact_id: string | null;
  balance_summary?: { open_receivable: string; open_payable: string };
  sales_orders: Array<{ id: string; order_number: string; status: string; grand_total: string; order_date: string }>;
  purchase_orders: Array<{ id: string; po_number: string; status: string; grand_total: string; order_date: string }>;
  invoices: Array<{ id: string; invoice_number: string; invoice_type: string; status: string; grand_total: string; amount_due: string }>;
  tickets: Array<{ id: string; ticket_number: string; subject: string; stage: string; priority: string }>;
}

export function PortalPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [contactId, setContactId] = useState('');
  const [ticketSubject, setTicketSubject] = useState('');
  const [ticketDesc, setTicketDesc] = useState('');

  const { data: res } = useQuery({
    queryKey: ['partner-portal', contactId],
    queryFn: () =>
      apiRequest<PortalPayload>(contactId ? `/portal/summary?contact_id=${encodeURIComponent(contactId)}` : '/portal/summary'),
  });

  const payload = res?.data;
  const partners = payload?.partners ?? [];
  const activePartnerId = contactId || payload?.selected_contact_id || '';

  const submitTicketMutation = useMutation({
    mutationFn: () =>
      apiRequest('/portal/tickets', {
        method: 'POST',
        body: JSON.stringify({
          contact_id: activePartnerId,
          subject: ticketSubject,
          description: ticketDesc || ticketSubject,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['partner-portal'] });
      setTicketSubject('');
      setTicketDesc('');
      addToast({ title: 'Support ticket submitted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Ticket failed', description: e.message, variant: 'error' }),
  });

  const acceptOrderMutation = useMutation({
    mutationFn: (orderId: string) =>
      apiRequest(`/portal/orders/${orderId}/accept`, {
        method: 'POST',
        body: JSON.stringify({ accepted_by: partners.find((p) => p.id === activePartnerId)?.name || 'Portal Customer' }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['partner-portal'] });
      addToast({ title: 'Quotation accepted & confirmed', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Acceptance failed', description: e.message, variant: 'error' }),
  });

  const exportStatementCsv = async () => {
    try {
      const qs = activePartnerId ? `?contact_id=${encodeURIComponent(activePartnerId)}` : '';
      await apiDownload(`/portal/export${qs}`, 'partner-portal-statement.csv');
      addToast({ title: 'Partner statement CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="flex items-center gap-2 text-xl font-bold tracking-tight text-slate-900">
            <ExternalLink className="h-5 w-5 text-indigo-600" /> Customer & Vendor Partner Portal
          </h1>
          <p className="text-sm text-slate-500">
            Self-service visibility into orders, supplier POs, invoices, and support tickets for external partners.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          {payload?.balance_summary && (
            <>
              <Badge variant="info">Open AR: {payload.balance_summary.open_receivable}</Badge>
              <Badge variant="warning">Open AP: {payload.balance_summary.open_payable}</Badge>
            </>
          )}
          <Button size="sm" variant="outline" onClick={exportStatementCsv}>
            <Download className="h-3.5 w-3.5" /> Export Statement CSV
          </Button>
          <select
            value={activePartnerId}
            onChange={(e) => setContactId(e.target.value)}
            className="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-800"
          >
            {partners.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name} ({[p.is_customer && 'Customer', p.is_supplier && 'Vendor'].filter(Boolean).join(' & ') || 'Contact'})
              </option>
            ))}
          </select>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
        <Card className="p-5">
          <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-900">
            <FileText className="h-4 w-4 text-indigo-600" /> Invoices & Balances
          </h2>
          <div className="space-y-2 text-sm">
            {(payload?.invoices ?? []).map((inv) => (
              <div key={inv.id} className="flex items-center justify-between rounded-lg border border-slate-100 p-2.5">
                <div>
                  <div className="font-mono font-semibold text-slate-900">{inv.invoice_number}</div>
                  <div className="text-xs text-slate-500">Due: {inv.amount_due} / Total: {inv.grand_total}</div>
                </div>
                <Badge variant={inv.status === 'paid' ? 'success' : 'neutral'}>{inv.status}</Badge>
              </div>
            ))}
            {(payload?.invoices ?? []).length === 0 && <p className="text-xs text-slate-500">No invoices for this partner.</p>}
          </div>
        </Card>

        <Card className="p-5">
          <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-900">
            <ShoppingBag className="h-4 w-4 text-indigo-600" /> Sales Orders
          </h2>
          <div className="space-y-2 text-sm">
            {(payload?.sales_orders ?? []).map((so) => (
              <div key={so.id} className="flex items-center justify-between rounded-lg border border-slate-100 p-2.5">
                <div>
                  <div className="font-mono font-semibold text-slate-900">{so.order_number}</div>
                  <div className="text-xs text-slate-500">Total: {so.grand_total}</div>
                </div>
                <div className="flex items-center gap-2">
                  <Badge variant="neutral">{so.status}</Badge>
                  {(so.status === 'draft' || so.status === 'sent' || so.status === 'approved') && (
                    <Button size="sm" variant="outline" loading={acceptOrderMutation.isPending} onClick={() => acceptOrderMutation.mutate(so.id)}>
                      Accept Quote
                    </Button>
                  )}
                </div>
              </div>
            ))}
            {(payload?.sales_orders ?? []).length === 0 && <p className="text-xs text-slate-500">No sales orders for this partner.</p>}
          </div>
        </Card>

        <Card className="p-5">
          <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-900">
            <Truck className="h-4 w-4 text-indigo-600" /> Supplier Purchase Orders
          </h2>
          <div className="space-y-2 text-sm">
            {(payload?.purchase_orders ?? []).map((po) => (
              <div key={po.id} className="flex items-center justify-between rounded-lg border border-slate-100 p-2.5">
                <div>
                  <div className="font-mono font-semibold text-slate-900">{po.po_number}</div>
                  <div className="text-xs text-slate-500">Total: {po.grand_total}</div>
                </div>
                <Badge variant="neutral">{po.status}</Badge>
              </div>
            ))}
            {(payload?.purchase_orders ?? []).length === 0 && <p className="text-xs text-slate-500">No purchase orders for this partner.</p>}
          </div>
        </Card>

        <Card className="p-5">
          <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-900">
            <LifeBuoy className="h-4 w-4 text-indigo-600" /> Support Tickets
          </h2>
          <div className="space-y-2 text-sm">
            {(payload?.tickets ?? []).map((t) => (
              <div key={t.id} className="flex items-center justify-between rounded-lg border border-slate-100 p-2.5">
                <div>
                  <div className="font-medium text-slate-900">{t.subject}</div>
                  <div className="font-mono text-xs text-slate-500">{t.ticket_number} • {t.priority}</div>
                </div>
                <Badge variant="neutral">{t.stage}</Badge>
              </div>
            ))}
            {(payload?.tickets ?? []).length === 0 && <p className="text-xs text-slate-500">No support tickets for this partner.</p>}
          </div>
          {activePartnerId && (
            <div className="mt-3 flex flex-wrap gap-2 border-t border-slate-100 pt-3">
              <Input
                className="flex-1"
                placeholder="New ticket subject..."
                value={ticketSubject}
                onChange={(e) => setTicketSubject(e.target.value)}
              />
              <Button
                size="sm"
                disabled={!ticketSubject.trim()}
                loading={submitTicketMutation.isPending}
                onClick={() => submitTicketMutation.mutate()}
              >
                Submit Support Ticket
              </Button>
            </div>
          )}
        </Card>
      </div>
    </div>
  );
}
