import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, PauseCircle, PlayCircle, Plus, Repeat } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useQuickCreateTrigger } from '@/lib/useQuickCreateTrigger';
import { useAppStore } from '@/store/useAppStore';

interface SalesOrderLineRow {
  id: string;
  description: string;
  quantity: string;
  delivered_quantity: string;
}

interface SalesOrderRow {
  id: string;
  order_number: string;
  version?: number;
  status: string;
  order_date: string;
  currency_code: string;
  grand_total: string;
  contact: { name: string };
  lines?: SalesOrderLineRow[];
}

interface SubscriptionRow {
  id: string;
  subscription_number: string;
  plan_name: string;
  billing_cycle: 'monthly' | 'quarterly' | 'annual';
  recurring_amount: string;
  currency_code: string;
  status: 'active' | 'paused' | 'cancelled';
  next_billing_date: string;
  cycles_billed: number;
  contact?: { name: string } | null;
}

export function SalesPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [tab, setTab] = useState<'orders' | 'subscriptions'>('orders');
  const [open, setOpen] = useState(false);
  useQuickCreateTrigger(() => {
    setTab('orders');
    setOpen(true);
  });
  const [contactId, setContactId] = useState('');
  const [productId, setProductId] = useState('');
  const [quantity, setQuantity] = useState('2');
  const [extraLines, setExtraLines] = useState<Array<{ product_id: string; quantity: string; discount_percent: string }>>([]);
  const [subPlan, setSubPlan] = useState('');
  const [subCycle, setSubCycle] = useState<'monthly' | 'quarterly' | 'annual'>('monthly');
  const [subAmount, setSubAmount] = useState('299');
  const [partialSo, setPartialSo] = useState<SalesOrderRow | null>(null);
  const [partialDelivQty, setPartialDelivQty] = useState('1');

  const { data: ordersRes } = useQuery({
    queryKey: ['sales-orders'],
    queryFn: () => apiRequest<SalesOrderRow[]>('/sales/orders'),
  });
  const { data: subsRes } = useQuery({
    queryKey: ['sales-subscriptions'],
    queryFn: () =>
      apiRequest<{ subscriptions: SubscriptionRow[]; mrr: string; active_count: number }>('/sales/subscriptions'),
  });
  const { data: contactsRes } = useQuery({
    queryKey: ['contacts-customers'],
    queryFn: () => apiRequest<Array<{ id: string; name: string }>>('/contacts?role=customer'),
  });
  const { data: productsRes } = useQuery({
    queryKey: ['products'],
    queryFn: () => apiRequest<Array<{ id: string; sku: string; name: string; sale_price: string }>>('/products'),
  });

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/sales/orders', {
        method: 'POST',
        body: JSON.stringify({
          contact_id: contactId || contactsRes?.data[0]?.id,
          lines: [
            { product_id: productId || productsRes?.data[0]?.id, quantity: Number(quantity) },
            ...extraLines
              .filter((l) => l.product_id && Number(l.quantity) > 0)
              .map((l) => ({ product_id: l.product_id, quantity: Number(l.quantity), discount_percent: Number(l.discount_percent || 0) })),
          ],
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['sales-orders'] });
      setOpen(false);
      setExtraLines([]);
      addToast({ title: 'Quotation created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const reviseMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/sales/orders/${id}/revise`, { method: 'POST', body: JSON.stringify({}) }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['sales-orders'] });
      addToast({ title: 'Quotation revision created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Revision failed', description: e.message, variant: 'error' }),
  });

  const actionMutation = useMutation({
    mutationFn: ({ id, action, body }: { id: string; action: 'confirm' | 'deliver' | 'invoice' | 'return' | 'cancel'; body?: unknown }) =>
      apiRequest(`/sales/orders/${id}/${action}`, {
        method: 'POST',
        ...(body ? { body: JSON.stringify(body) } : {}),
      }),
    onSuccess: async (_, vars) => {
      await queryClient.invalidateQueries({ queryKey: ['sales-orders'] });
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      setPartialSo(null);
      addToast({ title: `Order ${vars.action} completed`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Action failed', description: e.message, variant: 'error' }),
  });

  const acceptMutation = useMutation({
    mutationFn: (o: SalesOrderRow) =>
      apiRequest(`/sales/orders/${o.id}/accept`, {
        method: 'POST',
        body: JSON.stringify({ accepted_by: o.contact?.name || 'Customer Sign-Off' }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['sales-orders'] });
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      addToast({ title: 'Quote electronically accepted & confirmed', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Accept failed', description: e.message, variant: 'error' }),
  });

  const createSubMutation = useMutation({
    mutationFn: () =>
      apiRequest('/sales/subscriptions', {
        method: 'POST',
        body: JSON.stringify({
          contact_id: contactId || contactsRes?.data[0]?.id,
          plan_name: subPlan,
          billing_cycle: subCycle,
          recurring_amount: Number(subAmount),
        }),
      }),
    onSuccess: async () => {
      setSubPlan('');
      await queryClient.invalidateQueries({ queryKey: ['sales-subscriptions'] });
      addToast({ title: 'Recurring subscription activated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Subscription error', description: e.message, variant: 'error' }),
  });

  const billSubMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/sales/subscriptions/${id}/bill`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['sales-subscriptions'] });
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      addToast({ title: 'Subscription billed & draft invoice generated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Billing failed', description: e.message, variant: 'error' }),
  });

  const toggleSubStatusMutation = useMutation({
    mutationFn: ({ id, status }: { id: string; status: 'active' | 'paused' }) =>
      apiRequest(`/sales/subscriptions/${id}/status`, { method: 'PATCH', body: JSON.stringify({ status }) }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['sales-subscriptions'] });
      addToast({ title: 'Subscription status updated', variant: 'success' });
    },
  });

  const exportSalesOrders = async () => {
    try {
      await apiDownload('/sales/orders/export', 'sales-orders.csv');
      addToast({ title: 'Sales orders CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Sales, Quotations & Subscriptions</h1>
          <p className="text-sm text-slate-500">Create quotations, fulfill deliveries, and automate recurring subscription billing.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={exportSalesOrders}>
            <Download className="h-4 w-4" /> Export Orders CSV
          </Button>
          <Button onClick={() => setOpen(true)}>
            <Plus className="h-4 w-4" /> New Quotation
          </Button>
        </div>
      </div>

      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-2">
        <Button size="sm" variant={tab === 'orders' ? 'primary' : 'ghost'} onClick={() => setTab('orders')}>
          Quotations & Orders
        </Button>
        <Button size="sm" variant={tab === 'subscriptions' ? 'primary' : 'ghost'} onClick={() => setTab('subscriptions')}>
          <Repeat className="h-3.5 w-3.5" /> Recurring Subscriptions (MRR: {Number(subsRes?.data.mrr ?? 0).toFixed(2)})
        </Button>
      </div>

      {tab === 'orders' ? (
        <div className="space-y-3">
          {(ordersRes?.data || []).length === 0 ? (
            <Card className="p-8 text-center text-sm text-slate-500">No quotations or sales orders yet.</Card>
          ) : (
            (ordersRes?.data || []).map((o) => (
              <Card key={o.id} className="p-4 flex flex-wrap items-center justify-between gap-4">
                <div>
                  <div className="flex items-center gap-2">
                    <span className="font-mono text-sm font-bold text-slate-900">{o.order_number}</span>
                    {o.version && <Badge variant="neutral">v{o.version}</Badge>}
                    <Badge variant={o.status === 'invoiced' ? 'success' : o.status === 'confirmed' ? 'info' : 'neutral'}>
                      {o.status}
                    </Badge>
                  </div>
                  <p className="mt-1 text-xs text-slate-500">
                    {o.contact?.name} · {o.order_date} · Total: <strong>{o.currency_code} {Number(o.grand_total).toFixed(2)}</strong>
                  </p>
                </div>
                <div className="flex flex-wrap gap-2">
                  {o.status === 'draft' && (
                    <>
                      <Button size="sm" variant="ghost" onClick={() => reviseMutation.mutate(o.id)}>
                        Revise
                      </Button>
                      <Button size="sm" variant="secondary" onClick={() => acceptMutation.mutate(o)}>
                        Electronic Accept
                      </Button>
                      <Button size="sm" onClick={() => actionMutation.mutate({ id: o.id, action: 'confirm' })}>
                        Confirm & Reserve
                      </Button>
                    </>
                  )}
                  {(o.status === 'confirmed' || o.status === 'partially_delivered') && (
                    <>
                      <Button size="sm" variant="secondary" onClick={() => actionMutation.mutate({ id: o.id, action: 'deliver' })}>
                        Deliver Goods
                      </Button>
                      {(o.lines || []).length > 0 && (
                        <Button
                          size="sm"
                          variant="outline"
                          onClick={() => {
                            const firstLine = o.lines![0];
                            const rem = Math.max(1, Number(firstLine.quantity) - Number(firstLine.delivered_quantity || 0));
                            setPartialDelivQty(String(rem));
                            setPartialSo(o);
                          }}
                        >
                          Partial Delivery
                        </Button>
                      )}
                    </>
                  )}
                  {(o.status === 'confirmed' || o.status === 'partially_delivered' || o.status === 'delivered') && (
                    <Button size="sm" variant="outline" onClick={() => actionMutation.mutate({ id: o.id, action: 'invoice' })}>
                      Create Invoice
                    </Button>
                  )}
                  {(o.status === 'partially_delivered' || o.status === 'delivered' || o.status === 'invoiced') && (
                    <Button size="sm" variant="danger" onClick={() => actionMutation.mutate({ id: o.id, action: 'return' })}>
                      RMA Return
                    </Button>
                  )}
                  {(o.status === 'draft' || o.status === 'sent' || o.status === 'confirmed' || o.status === 'partially_delivered') && (
                    <Button size="sm" variant="outline" onClick={() => actionMutation.mutate({ id: o.id, action: 'cancel' })}>
                      Cancel Order
                    </Button>
                  )}
                </div>
              </Card>
            ))
          )}
        </div>
      ) : (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">New Recurring Plan</h2>
            <div className="space-y-1">
              <Label htmlFor="sub-c">Customer</Label>
              <select
                id="sub-c"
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
              <Label htmlFor="sub-p">Plan / Retainer Name</Label>
              <Input id="sub-p" value={subPlan} onChange={(e) => setSubPlan(e.target.value)} placeholder="Enterprise Cloud SLA" />
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="sub-cy">Billing Cycle</Label>
                <select
                  id="sub-cy"
                  value={subCycle}
                  onChange={(e) => setSubCycle(e.target.value as typeof subCycle)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="monthly">Monthly</option>
                  <option value="quarterly">Quarterly</option>
                  <option value="annual">Annual</option>
                </select>
              </div>
              <div className="space-y-1">
                <Label htmlFor="sub-amt">Amount</Label>
                <Input id="sub-amt" type="number" value={subAmount} onChange={(e) => setSubAmount(e.target.value)} />
              </div>
            </div>
            <Button
              className="w-full"
              loading={createSubMutation.isPending}
              disabled={!subPlan.trim() || !(contactId || contactsRes?.data[0]?.id)}
              onClick={() => createSubMutation.mutate()}
            >
              Activate Subscription
            </Button>
          </Card>

          <div className="space-y-3 lg:col-span-2">
            {(subsRes?.data.subscriptions || []).length === 0 ? (
              <Card className="p-8 text-center text-sm text-slate-500">No recurring subscriptions yet.</Card>
            ) : (
              (subsRes?.data.subscriptions || []).map((s) => (
                <Card key={s.id} className="p-4 flex flex-wrap items-center justify-between gap-4">
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="font-mono text-sm font-bold text-slate-900">{s.subscription_number}</span>
                      <Badge variant={s.status === 'active' ? 'success' : 'neutral'}>{s.status}</Badge>
                      <Badge>{s.billing_cycle}</Badge>
                    </div>
                    <p className="mt-1 text-xs text-slate-600">
                      {s.plan_name} · {s.contact?.name} · {s.currency_code} <strong>{Number(s.recurring_amount).toFixed(2)}</strong> · Next bill: {s.next_billing_date.slice(0, 10)} (Cycles: {s.cycles_billed})
                    </p>
                  </div>
                  <div className="flex gap-2">
                    <Button
                      size="sm"
                      variant="ghost"
                      onClick={() => toggleSubStatusMutation.mutate({ id: s.id, status: s.status === 'active' ? 'paused' : 'active' })}
                    >
                      {s.status === 'active' ? <><PauseCircle className="h-3.5 w-3.5" /> Pause</> : <><PlayCircle className="h-3.5 w-3.5" /> Resume</>}
                    </Button>
                    {s.status === 'active' && (
                      <Button size="sm" onClick={() => billSubMutation.mutate(s.id)}>
                        Bill Cycle Now
                      </Button>
                    )}
                  </div>
                </Card>
              ))
            )}
          </div>
        </div>
      )}

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Create Quotation">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="so-cust">Customer</Label>
              <select
                id="so-cust"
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
              <Label htmlFor="so-prod">Product</Label>
              <select
                id="so-prod"
                value={productId || productsRes?.data[0]?.id || ''}
                onChange={(e) => setProductId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(productsRes?.data || []).map((p) => (
                  <option key={p.id} value={p.id}>{p.sku} — {p.name} (${Number(p.sale_price).toFixed(2)})</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="so-qty">Quantity</Label>
              <Input id="so-qty" type="number" min="1" value={quantity} onChange={(e) => setQuantity(e.target.value)} />
            </div>
            {extraLines.map((line, idx) => (
              <div key={idx} className="grid grid-cols-5 items-end gap-2 rounded-lg border border-slate-200 p-2 text-xs">
                <div className="col-span-2">
                  <Label>Extra Product</Label>
                  <select
                    value={line.product_id}
                    onChange={(e) => setExtraLines((prev) => prev.map((r, i) => (i === idx ? { ...r, product_id: e.target.value } : r)))}
                    className="h-8 w-full rounded border border-slate-200 bg-white px-2 text-xs"
                  >
                    {(productsRes?.data || []).map((p) => (
                      <option key={p.id} value={p.id}>{p.sku} — {p.name}</option>
                    ))}
                  </select>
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
                  <Label>Disc %</Label>
                  <Input
                    type="number"
                    min="0"
                    max="100"
                    value={line.discount_percent}
                    onChange={(e) => setExtraLines((prev) => prev.map((r, i) => (i === idx ? { ...r, discount_percent: e.target.value } : r)))}
                  />
                </div>
                <Button size="sm" variant="ghost" onClick={() => setExtraLines((prev) => prev.filter((_, i) => i !== idx))}>Remove</Button>
              </div>
            ))}
            <Button
              type="button"
              size="sm"
              variant="outline"
              onClick={() =>
                setExtraLines((prev) => [...prev, { product_id: productsRes?.data[0]?.id || '', quantity: '1', discount_percent: '0' }])
              }
            >
              <Plus className="h-3.5 w-3.5" /> Add Product Line
            </Button>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button
                loading={createMutation.isPending}
                disabled={!(contactId || contactsRes?.data[0]?.id) || !(productId || productsRes?.data[0]?.id) || Number(quantity) < 1}
                onClick={() => createMutation.mutate()}
              >
                Create Quotation
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!partialSo} onOpenChange={(o) => !o && setPartialSo(null)}>
        <DialogContent title={`Partial Delivery — ${partialSo?.order_number || ''}`}>
          {partialSo && partialSo.lines && partialSo.lines[0] && (
            <div className="space-y-3 text-xs">
              <p className="text-slate-600">
                Item: <strong>{partialSo.lines[0].description}</strong> · Ordered: {Number(partialSo.lines[0].quantity)} · Delivered: {Number(partialSo.lines[0].delivered_quantity || 0)}
              </p>
              <div className="space-y-1">
                <Label htmlFor="so-part-qty">Deliver Quantity</Label>
                <Input id="so-part-qty" type="number" min="1" value={partialDelivQty} onChange={(e) => setPartialDelivQty(e.target.value)} />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button variant="outline" onClick={() => setPartialSo(null)}>Cancel</Button>
                <Button
                  loading={actionMutation.isPending}
                  onClick={() =>
                    actionMutation.mutate({
                      id: partialSo.id,
                      action: 'deliver',
                      body: { lines: [{ line_id: partialSo.lines![0].id, deliver_quantity: Number(partialDelivQty) }] },
                    })
                  }
                >
                  Confirm Partial Delivery
                </Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
