import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Plus } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useQuickCreateTrigger } from '@/lib/useQuickCreateTrigger';
import { useAppStore } from '@/store/useAppStore';

interface PoLineRow {
  id: string;
  description: string;
  quantity: string;
  received_quantity: string;
}

interface PoRow {
  id: string;
  po_number: string;
  status: string;
  order_date: string;
  currency_code: string;
  grand_total: string;
  supplier: { name: string };
  lines?: PoLineRow[];
}

export function PurchasePage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [open, setOpen] = useState(false);
  useQuickCreateTrigger(() => setOpen(true));
  const [supplierId, setSupplierId] = useState('');
  const [productId, setProductId] = useState('');
  const [quantity, setQuantity] = useState('10');
  const [extraLines, setExtraLines] = useState<Array<{ product_id: string; quantity: string }>>([]);
  const [partialPo, setPartialPo] = useState<PoRow | null>(null);
  const [partialQty, setPartialQty] = useState('1');

  const { data: ordersRes } = useQuery({
    queryKey: ['purchase-orders'],
    queryFn: () => apiRequest<PoRow[]>('/purchase/orders'),
  });
  const { data: suppliersRes } = useQuery({
    queryKey: ['contacts-suppliers'],
    queryFn: () => apiRequest<Array<{ id: string; name: string }>>('/contacts?role=supplier'),
  });
  const { data: productsRes } = useQuery({
    queryKey: ['products'],
    queryFn: () => apiRequest<Array<{ id: string; sku: string; name: string; cost_price: string }>>('/products'),
  });

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/purchase/orders', {
        method: 'POST',
        body: JSON.stringify({
          supplier_id: supplierId || suppliersRes?.data[0]?.id,
          lines: [
            { product_id: productId || productsRes?.data[0]?.id, quantity: Number(quantity) },
            ...extraLines
              .filter((l) => l.product_id && Number(l.quantity) > 0)
              .map((l) => ({ product_id: l.product_id, quantity: Number(l.quantity) })),
          ],
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['purchase-orders'] });
      setOpen(false);
      setExtraLines([]);
      addToast({ title: 'Purchase request created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const actionMutation = useMutation({
    mutationFn: ({ id, action, body }: { id: string; action: 'approve' | 'receive' | 'bill' | 'return' | 'cancel'; body?: unknown }) =>
      apiRequest(`/purchase/orders/${id}/${action}`, {
        method: 'POST',
        ...(body ? { body: JSON.stringify(body) } : {}),
      }),
    onSuccess: async (_, vars) => {
      await queryClient.invalidateQueries({ queryKey: ['purchase-orders'] });
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      setPartialPo(null);
      addToast({ title: `PO ${vars.action} completed`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Blocked', description: e.message, variant: 'error' }),
  });

  const exportPurchaseOrders = async () => {
    try {
      await apiDownload('/purchase/orders/export', 'purchase-orders.csv');
      addToast({ title: 'Purchase orders CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Purchase & Procurement</h1>
          <p className="text-sm text-slate-500">Purchase requests, approvals, goods receipts, and 3-way matched supplier bills.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={exportPurchaseOrders}>
            <Download className="h-4 w-4" /> Export POs CSV
          </Button>
          <Button onClick={() => setOpen(true)}>
            <Plus className="h-4 w-4" /> New Purchase Request
          </Button>
        </div>
      </div>

      <div className="space-y-3">
        {(ordersRes?.data || []).length === 0 ? (
          <Card className="p-8 text-center text-sm text-slate-500">No purchase orders yet.</Card>
        ) : (
          (ordersRes?.data || []).map((po) => (
            <Card key={po.id} className="p-4 flex flex-wrap items-center justify-between gap-4">
              <div>
                <div className="flex items-center gap-2">
                  <span className="font-mono text-sm font-bold text-slate-900">{po.po_number}</span>
                  <Badge variant={po.status === 'billed' ? 'success' : po.status === 'received' ? 'info' : 'neutral'}>
                    {po.status}
                  </Badge>
                </div>
                <p className="mt-1 text-xs text-slate-500">
                  {po.supplier?.name} · {po.order_date} · Total: <strong>{po.currency_code} {Number(po.grand_total).toFixed(2)}</strong>
                </p>
              </div>
              <div className="flex flex-wrap gap-2">
                {po.status === 'request' && (
                  <Button size="sm" onClick={() => actionMutation.mutate({ id: po.id, action: 'approve' })}>
                    Approve PO
                  </Button>
                )}
                {(po.status === 'ordered' || po.status === 'partially_received') && (
                  <>
                    <Button size="sm" variant="secondary" onClick={() => actionMutation.mutate({ id: po.id, action: 'receive' })}>
                      Receive Goods
                    </Button>
                    {(po.lines || []).length > 0 && (
                      <Button
                        size="sm"
                        variant="outline"
                        onClick={() => {
                          const firstLine = po.lines![0];
                          const rem = Math.max(1, Number(firstLine.quantity) - Number(firstLine.received_quantity || 0));
                          setPartialQty(String(rem));
                          setPartialPo(po);
                        }}
                      >
                        Partial Receipt
                      </Button>
                    )}
                  </>
                )}
                {po.status === 'partially_received' && (
                  <Button
                    size="sm"
                    variant="outline"
                    onClick={() => actionMutation.mutate({ id: po.id, action: 'bill', body: { allow_partial_bill: true } })}
                  >
                    Bill Received Qty
                  </Button>
                )}
                {po.status === 'received' && (
                  <Button size="sm" variant="outline" onClick={() => actionMutation.mutate({ id: po.id, action: 'bill' })}>
                    3-Way Match & Bill
                  </Button>
                )}
                {(po.status === 'partially_received' || po.status === 'received' || po.status === 'billed') && (
                  <Button size="sm" variant="danger" onClick={() => actionMutation.mutate({ id: po.id, action: 'return' })}>
                    Return to Vendor
                  </Button>
                )}
                {(po.status === 'request' || po.status === 'rfq' || po.status === 'ordered') && (
                  <Button size="sm" variant="outline" onClick={() => actionMutation.mutate({ id: po.id, action: 'cancel' })}>
                    Cancel PO
                  </Button>
                )}
              </div>
            </Card>
          ))
        )}
      </div>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="New Purchase Request">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="po-sup">Supplier</Label>
              <select
                id="po-sup"
                value={supplierId || suppliersRes?.data[0]?.id || ''}
                onChange={(e) => setSupplierId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(suppliersRes?.data || []).map((s) => (
                  <option key={s.id} value={s.id}>{s.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="po-prod">Product</Label>
              <select
                id="po-prod"
                value={productId || productsRes?.data[0]?.id || ''}
                onChange={(e) => setProductId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(productsRes?.data || []).map((p) => (
                  <option key={p.id} value={p.id}>{p.sku} — {p.name} (Cost ${Number(p.cost_price).toFixed(2)})</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="po-qty">Quantity</Label>
              <Input id="po-qty" type="number" min="1" value={quantity} onChange={(e) => setQuantity(e.target.value)} />
            </div>
            {extraLines.map((line, idx) => (
              <div key={idx} className="grid grid-cols-4 items-end gap-2 rounded-lg border border-slate-200 p-2 text-xs">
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
                <Button size="sm" variant="ghost" onClick={() => setExtraLines((prev) => prev.filter((_, i) => i !== idx))}>Remove</Button>
              </div>
            ))}
            <Button
              type="button"
              size="sm"
              variant="outline"
              onClick={() => setExtraLines((prev) => [...prev, { product_id: productsRes?.data[0]?.id || '', quantity: '1' }])}
            >
              <Plus className="h-3.5 w-3.5" /> Add Line Item
            </Button>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button
                loading={createMutation.isPending}
                disabled={!(supplierId || suppliersRes?.data[0]?.id) || !(productId || productsRes?.data[0]?.id) || Number(quantity) < 1}
                onClick={() => createMutation.mutate()}
              >
                Create Request
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!partialPo} onOpenChange={(o) => !o && setPartialPo(null)}>
        <DialogContent title={`Partial Goods Receipt — ${partialPo?.po_number || ''}`}>
          {partialPo && partialPo.lines && partialPo.lines[0] && (
            <div className="space-y-3 text-xs">
              <p className="text-slate-600">
                Item: <strong>{partialPo.lines[0].description}</strong> · Ordered: {Number(partialPo.lines[0].quantity)} · Received: {Number(partialPo.lines[0].received_quantity || 0)}
              </p>
              <div className="space-y-1">
                <Label htmlFor="po-part-qty">Receive Quantity</Label>
                <Input id="po-part-qty" type="number" min="1" value={partialQty} onChange={(e) => setPartialQty(e.target.value)} />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button variant="outline" onClick={() => setPartialPo(null)}>Cancel</Button>
                <Button
                  loading={actionMutation.isPending}
                  onClick={() =>
                    actionMutation.mutate({
                      id: partialPo.id,
                      action: 'receive',
                      body: { lines: [{ line_id: partialPo.lines![0].id, receive_quantity: Number(partialQty) }] },
                    })
                  }
                >
                  Confirm Partial Receipt
                </Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
