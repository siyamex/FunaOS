import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BellRing, CheckCircle2, CreditCard, Download, MessageSquare, Plus, Printer, XCircle } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useQuickCreateTrigger } from '@/lib/useQuickCreateTrigger';
import { RecordCommentsPanel } from '@/modules/components/RecordCommentsPanel';
import { useAppStore } from '@/store/useAppStore';

interface InvoiceRow {
  id: string;
  invoice_number: string;
  invoice_type: string;
  status: string;
  issue_date: string;
  due_date: string;
  currency_code: string;
  grand_total: string;
  amount_paid: string;
  amount_due: string;
  contact: { name: string };
  journal_entry?: { entry_number: string } | null;
}

export function InvoicingPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [createOpen, setCreateOpen] = useState(false);
  useQuickCreateTrigger(() => setCreateOpen(true));
  const [invoiceType, setInvoiceType] = useState<'customer_invoice' | 'customer_credit_note' | 'supplier_bill' | 'supplier_debit_note'>('customer_invoice');
  const [contactId, setContactId] = useState('');
  const [desc, setDesc] = useState('Consulting Services');
  const [price, setPrice] = useState('1200');
  const [taxPct, setTaxPct] = useState('10');
  const [extraLines, setExtraLines] = useState<Array<{ description: string; quantity: string; unit_price: string; tax_rate_percent: string }>>([]);

  const [payInvoice, setPayInvoice] = useState<InvoiceRow | null>(null);
  const [payAmount, setPayAmount] = useState('');
  const [discussInvoiceId, setDiscussInvoiceId] = useState<string | null>(null);
  const [printHtml, setPrintHtml] = useState<string | null>(null);
  const [statusFilter, setStatusFilter] = useState('');

  const openPrint = async (id: string) => {
    try {
      const resp = await apiRequest<{ invoice_number: string; html: string }>(`/invoicing/invoices/${id}/print`);
      setPrintHtml(resp.data.html);
    } catch (e) {
      addToast({ title: 'Print failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const { data: res } = useQuery({
    queryKey: ['invoices', statusFilter],
    queryFn: () => apiRequest<InvoiceRow[]>(statusFilter ? `/invoicing/invoices?status=${encodeURIComponent(statusFilter)}` : '/invoicing/invoices'),
  });

  const exportCsv = async () => {
    try {
      const qs = statusFilter ? `?status=${encodeURIComponent(statusFilter)}` : '';
      await apiDownload(`/invoicing/invoices/export${qs}`, 'invoices.csv');
      addToast({ title: 'Invoices CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };
  const { data: contactsRes } = useQuery({
    queryKey: ['contacts'],
    queryFn: () => apiRequest<Array<{ id: string; name: string }>>('/contacts'),
  });

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/invoicing/invoices', {
        method: 'POST',
        body: JSON.stringify({
          invoice_type: invoiceType,
          contact_id: contactId || contactsRes?.data[0]?.id,
          lines: [
            { description: desc, quantity: 1, unit_price: Number(price), tax_rate_percent: Number(taxPct) },
            ...extraLines
              .filter((l) => l.description.trim())
              .map((l) => ({
                description: l.description,
                quantity: Number(l.quantity || 1),
                unit_price: Number(l.unit_price || 0),
                tax_rate_percent: Number(l.tax_rate_percent || 0),
              })),
          ],
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      setCreateOpen(false);
      setExtraLines([]);
      addToast({ title: 'Draft invoice created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const postMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/invoicing/invoices/${id}/post`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Invoice posted to General Ledger', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Posting failed', description: e.message, variant: 'error' }),
  });

  const cancelMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/invoicing/invoices/${id}/cancel`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      addToast({ title: 'Draft invoice cancelled', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Cancel failed', description: e.message, variant: 'error' }),
  });

  const payMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/invoicing/invoices/${payInvoice?.id}/payments`, {
        method: 'POST',
        body: JSON.stringify({ amount: Number(payAmount), method: 'bank_transfer' }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      setPayInvoice(null);
      addToast({ title: 'Payment recorded & posted to ledger', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Payment failed', description: e.message, variant: 'error' }),
  });

  const creditNoteMutation = useMutation({
    mutationFn: (id: string) =>
      apiRequest<{ invoice_number: string }>(`/invoicing/invoices/${id}/credit-note`, {
        method: 'POST',
        body: JSON.stringify({ post_immediately: true }),
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: `Reversal note ${resp.data.invoice_number} posted`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Reversal note failed', description: e.message, variant: 'error' }),
  });

  const dunningMutation = useMutation({
    mutationFn: () =>
      apiRequest<{ reminded_count: number; total_overdue_amount: string }>('/invoicing/dunning', {
        method: 'POST',
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      addToast({
        title: `Sent ${resp.data.reminded_count} overdue reminder(s) (Total: ${resp.data.total_overdue_amount})`,
        variant: 'success',
      });
    },
    onError: (e: Error) => addToast({ title: 'Dunning failed', description: e.message, variant: 'error' }),
  });

  const remindMutation = useMutation({
    mutationFn: (id: string) =>
      apiRequest<{ invoice_number: string; days_overdue: number }>(`/invoicing/invoices/${id}/remind`, {
        method: 'POST',
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      addToast({
        title: `Reminder sent for ${resp.data.invoice_number} (${resp.data.days_overdue} days overdue)`,
        variant: 'success',
      });
    },
    onError: (e: Error) => addToast({ title: 'Reminder blocked', description: e.message, variant: 'error' }),
  });

  const todayStr = new Date().toISOString().slice(0, 10);

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Invoicing & Billing</h1>
          <p className="text-sm text-slate-500">Customer invoices, supplier bills, automated ledger posting, and payment tracking.</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <select
            aria-label="Filter invoice status"
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
          >
            <option value="">All Statuses</option>
            <option value="draft">Draft</option>
            <option value="posted">Posted</option>
            <option value="partial">Partial</option>
            <option value="paid">Paid</option>
            <option value="cancelled">Cancelled</option>
          </select>
          <Button variant="outline" onClick={exportCsv}>
            <Download className="h-4 w-4" /> Export Invoices CSV
          </Button>
          <Button variant="outline" loading={dunningMutation.isPending} onClick={() => dunningMutation.mutate()}>
            <BellRing className="h-4 w-4" /> Send AR Dunning
          </Button>
          <Button onClick={() => setCreateOpen(true)}>
            <Plus className="h-4 w-4" /> New Customer Invoice
          </Button>
        </div>
      </div>

      <div className="space-y-3">
        {(res?.data || []).length === 0 ? (
          <Card className="p-8 text-center text-sm text-slate-500">No invoices or bills yet.</Card>
        ) : (
          (res?.data || []).map((inv) => {
            const isOverdueOpen =
              inv.invoice_type === 'customer_invoice' &&
              (inv.status === 'posted' || inv.status === 'partial') &&
              Number(inv.amount_due) > 0 &&
              Boolean(inv.due_date) &&
              inv.due_date.slice(0, 10) < todayStr;

            return (
              <Card key={inv.id} className="p-4 flex flex-wrap items-center justify-between gap-4">
                <div>
                  <div className="flex items-center gap-2">
                    <span className="font-mono text-sm font-bold text-slate-900">{inv.invoice_number}</span>
                    <Badge variant={inv.status === 'paid' ? 'success' : inv.status === 'posted' ? 'info' : inv.status === 'partial' ? 'warning' : 'neutral'}>
                      {inv.status}
                    </Badge>
                    {isOverdueOpen && <Badge variant="danger">Overdue</Badge>}
                    <Badge>{inv.invoice_type.replace('_', ' ')}</Badge>
                    {inv.journal_entry && <Badge variant="info">JE: {inv.journal_entry.entry_number}</Badge>}
                  </div>
                  <p className="mt-1 text-xs text-slate-500">
                    {inv.contact?.name} · Due {inv.due_date} · Total: <strong>{inv.currency_code} {Number(inv.grand_total).toFixed(2)}</strong> · Due: <strong>{Number(inv.amount_due).toFixed(2)}</strong>
                  </p>
                </div>
                <div className="flex flex-wrap gap-2">
                  <Button size="sm" variant="ghost" onClick={() => openPrint(inv.id)}>
                    <Printer className="h-3.5 w-3.5" /> Print
                  </Button>
                  <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => setDiscussInvoiceId(discussInvoiceId === inv.id ? null : inv.id)}
                  >
                    <MessageSquare className="h-3.5 w-3.5" /> Discuss
                  </Button>
                  {inv.status === 'draft' && (
                    <>
                      <Button size="sm" variant="ghost" onClick={() => cancelMutation.mutate(inv.id)}>
                        <XCircle className="h-3.5 w-3.5" /> Cancel Draft
                      </Button>
                      <Button size="sm" onClick={() => postMutation.mutate(inv.id)}>
                        <CheckCircle2 className="h-3.5 w-3.5" /> Post to Ledger
                      </Button>
                    </>
                  )}
                  {(inv.status === 'posted' || inv.status === 'partial') && (
                    <Button
                      size="sm"
                      variant="outline"
                      onClick={() => {
                        setPayInvoice(inv);
                        setPayAmount(String(Number(inv.amount_due)));
                      }}
                    >
                      <CreditCard className="h-3.5 w-3.5" /> Register Payment
                    </Button>
                  )}
                  {isOverdueOpen && (
                    <Button
                      size="sm"
                      variant="outline"
                      loading={remindMutation.isPending}
                      onClick={() => remindMutation.mutate(inv.id)}
                    >
                      <BellRing className="h-3.5 w-3.5" /> Send Reminder
                    </Button>
                  )}
                  {(inv.status === 'posted' || inv.status === 'partial' || inv.status === 'paid') &&
                    (inv.invoice_type === 'customer_invoice' || inv.invoice_type === 'supplier_bill') && (
                      <Button
                        size="sm"
                        variant="outline"
                        loading={creditNoteMutation.isPending}
                        onClick={() => creditNoteMutation.mutate(inv.id)}
                      >
                        {inv.invoice_type === 'customer_invoice' ? 'Issue Credit Note' : 'Issue Debit Note'}
                      </Button>
                    )}
                </div>
              </Card>
            );
          })
        )}
      </div>

      {discussInvoiceId && (
        <RecordCommentsPanel
          entityType="invoice"
          entityId={discussInvoiceId}
          title="Invoice Internal Discussion"
        />
      )}

      <Dialog open={!!printHtml} onOpenChange={(o) => !o && setPrintHtml(null)}>
        <DialogContent title="Printable Invoice Preview">
          {printHtml && (
            <div className="space-y-3">
              <iframe title="Invoice Preview" srcDoc={printHtml} className="h-96 w-full rounded-lg border border-slate-200 bg-white" />
              <div className="flex justify-end gap-2">
                <Button variant="outline" onClick={() => setPrintHtml(null)}>Close</Button>
                <Button onClick={() => {
                  const win = window.open('', '_blank');
                  if (win) {
                    win.document.write(printHtml);
                    win.document.close();
                    win.print();
                  }
                }}>
                  <Printer className="h-4 w-4" /> Print / Save PDF
                </Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>

      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent title="Create Billing Document">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="inv-type">Document Type</Label>
              <select
                id="inv-type"
                value={invoiceType}
                onChange={(e) => setInvoiceType(e.target.value as typeof invoiceType)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                <option value="customer_invoice">Customer Invoice</option>
                <option value="customer_credit_note">Customer Credit Note (Refund)</option>
                <option value="supplier_bill">Supplier Bill (AP)</option>
                <option value="supplier_debit_note">Supplier Debit Note</option>
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="inv-c">Contact</Label>
              <select
                id="inv-c"
                value={contactId || contactsRes?.data[0]?.id || ''}
                onChange={(e) => setContactId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(contactsRes?.data || []).map((c) => (
                  <option key={c.id} value={c.id}>{c.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="inv-d">Line Description</Label>
              <Input id="inv-d" value={desc} onChange={(e) => setDesc(e.target.value)} />
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="inv-p">Unit Price</Label>
                <Input id="inv-p" type="number" value={price} onChange={(e) => setPrice(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="inv-tax">Tax %</Label>
                <Input id="inv-tax" type="number" value={taxPct} onChange={(e) => setTaxPct(e.target.value)} />
              </div>
            </div>
            {extraLines.map((line, idx) => (
              <div key={idx} className="grid grid-cols-6 items-end gap-1.5 rounded-lg border border-slate-200 p-2 text-xs">
                <div className="col-span-2">
                  <Label>Description</Label>
                  <Input
                    value={line.description}
                    onChange={(e) => setExtraLines((prev) => prev.map((r, i) => (i === idx ? { ...r, description: e.target.value } : r)))}
                    placeholder="Additional item"
                  />
                </div>
                <div>
                  <Label>Qty</Label>
                  <Input
                    type="number"
                    min="1"
                    value={line.quantity}
                    onChange={(e) => setExtraLines((prev) => prev.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r)))}
                  />
                </div>
                <div>
                  <Label>Price</Label>
                  <Input
                    type="number"
                    min="0"
                    value={line.unit_price}
                    onChange={(e) => setExtraLines((prev) => prev.map((r, i) => (i === idx ? { ...r, unit_price: e.target.value } : r)))}
                  />
                </div>
                <div>
                  <Label>Tax%</Label>
                  <Input
                    type="number"
                    min="0"
                    max="100"
                    value={line.tax_rate_percent}
                    onChange={(e) => setExtraLines((prev) => prev.map((r, i) => (i === idx ? { ...r, tax_rate_percent: e.target.value } : r)))}
                  />
                </div>
                <Button size="sm" variant="ghost" onClick={() => setExtraLines((prev) => prev.filter((_, i) => i !== idx))}>Del</Button>
              </div>
            ))}
            <Button
              type="button"
              size="sm"
              variant="outline"
              onClick={() => setExtraLines((prev) => [...prev, { description: '', quantity: '1', unit_price: '0', tax_rate_percent: taxPct }])}
            >
              <Plus className="h-3.5 w-3.5" /> Add Line
            </Button>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setCreateOpen(false)}>Cancel</Button>
              <Button
                loading={createMutation.isPending}
                disabled={!(contactId || contactsRes?.data[0]?.id) || !desc.trim()}
                onClick={() => createMutation.mutate()}
              >
                Save Draft
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!payInvoice} onOpenChange={(o) => !o && setPayInvoice(null)}>
        <DialogContent title={`Register Payment — ${payInvoice?.invoice_number || ''}`}>
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="pay-amt">Payment Amount</Label>
              <Input id="pay-amt" type="number" value={payAmount} onChange={(e) => setPayAmount(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setPayInvoice(null)}>Cancel</Button>
              <Button loading={payMutation.isPending} onClick={() => payMutation.mutate()}>Confirm Payment</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
