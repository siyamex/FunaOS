import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, RefreshCw, ShoppingBag, Wifi, WifiOff } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface PosShiftRow {
  id: string;
  terminal_code: string;
  status: string;
  opening_cash: string;
  closing_cash?: string | null;
  z_report?: {
    order_count: number;
    cash_sales: string;
    card_sales: string;
    split_sales: string;
    total_sales: string;
    expected_cash: string;
    closing_cash: string | null;
    cash_variance: string | null;
  };
}

interface PosOverview {
  shifts: PosShiftRow[];
  orders: Array<{ id: string; receipt_number: string; payment_method: string; grand_total: string; client_tx_id: string; status?: string }>;
}

interface ProductItem {
  id: string;
  sku: string;
  name: string;
  sale_price: string;
  tax_rate_percent: string;
}

interface QueuedPosTx {
  client_tx_id: string;
  pos_shift_id: string;
  payment_method: 'cash' | 'card' | 'split';
  cash_amount?: number;
  card_amount?: number;
  contact_id?: string;
  lines: Array<{ product_id: string; quantity: number }>;
  estimated_total: number;
}

const OFFLINE_QUEUE_KEY = 'funaos-pos-offline-queue';

export function PosPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [offlineMode, setOfflineMode] = useState(false);
  const [closeShiftOpen, setCloseShiftOpen] = useState(false);
  const [closingCash, setClosingCash] = useState('250');
  const [barcodeQuery, setBarcodeQuery] = useState('');
  const [selectedCustomerId, setSelectedCustomerId] = useState('');
  const [splitOpen, setSplitOpen] = useState(false);
  const [splitCash, setSplitCash] = useState('0');
  const [heldCart, setHeldCart] = useState<Array<{ product: ProductItem; quantity: number }>>([]);
  const [cart, setCart] = useState<Array<{ product: ProductItem; quantity: number }>>([]);
  const [queued, setQueued] = useState<QueuedPosTx[]>(() => {
    try {
      return JSON.parse(localStorage.getItem(OFFLINE_QUEUE_KEY) || '[]');
    } catch {
      return [];
    }
  });

  const { data: overviewRes } = useQuery({
    queryKey: ['pos-overview'],
    queryFn: () => apiRequest<PosOverview>('/pos/overview'),
  });
  const { data: productsRes } = useQuery({
    queryKey: ['products'],
    queryFn: () => apiRequest<ProductItem[]>('/products'),
  });
  const { data: contactsRes } = useQuery({
    queryKey: ['pos-customers'],
    queryFn: () => apiRequest<Array<{ id: string; name: string; loyalty_points?: number }>>('/contacts?role=customer'),
  });
  const customers = Array.isArray(contactsRes?.data) ? contactsRes.data : [];

  const activeShift = (overviewRes?.data.shifts || []).find((s) => s.status === 'open');
  const latestShift = activeShift || overviewRes?.data.shifts?.[0];

  const exportShiftReport = async () => {
    if (!latestShift) return;
    try {
      await apiDownload(
        `/pos/shifts/${latestShift.id}/export`,
        `${latestShift.terminal_code.toLowerCase()}-z-report.csv`,
      );
      addToast({ title: 'POS Z-Report CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const openShiftMutation = useMutation({
    mutationFn: () => apiRequest('/pos/shifts/open', { method: 'POST', body: JSON.stringify({ terminal_code: 'POS-01', opening_cash: 250 }) }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['pos-overview'] });
      addToast({ title: 'POS shift opened', variant: 'success' });
    },
  });

  const closeShiftMutation = useMutation({
    mutationFn: () =>
      apiRequest<PosShiftRow>(`/pos/shifts/${activeShift?.id}/close`, {
        method: 'POST',
        body: JSON.stringify({ closing_cash: Number(closingCash) }),
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['pos-overview'] });
      setCloseShiftOpen(false);
      addToast({
        title: `Shift ${resp.data.terminal_code} closed (Z-Report variance: ${resp.data.z_report?.cash_variance ?? '0.00'})`,
        variant: 'success',
      });
    },
    onError: (e: Error) => addToast({ title: 'Close shift failed', description: e.message, variant: 'error' }),
  });

  const addToCart = (product: ProductItem) => {
    setCart((prev) => {
      const idx = prev.findIndex((i) => i.product.id === product.id);
      if (idx >= 0) {
        const next = [...prev];
        next[idx] = { ...next[idx], quantity: next[idx].quantity + 1 };
        return next;
      }
      return [...prev, { product, quantity: 1 }];
    });
  };

  const cartTotal = cart.reduce((sum, item) => {
    const sub = Number(item.product.sale_price) * item.quantity;
    const tax = sub * (Number(item.product.tax_rate_percent) / 100);
    return sum + sub + tax;
  }, 0);

  const refundMutation = useMutation({
    mutationFn: (orderId: string) => apiRequest(`/pos/orders/${orderId}/refund`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['pos-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      addToast({ title: 'POS order refunded & stock returned', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Refund failed', description: e.message, variant: 'error' }),
  });

  const handleCheckout = async (method: 'cash' | 'card' | 'split') => {
    if (!activeShift || cart.length === 0) return;

    const cashNum = method === 'split' ? Number(splitCash) : undefined;
    const cardNum = method === 'split' ? Math.max(0, Number((cartTotal - Number(splitCash)).toFixed(2))) : undefined;

    const tx: QueuedPosTx = {
      client_tx_id: `pos-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
      pos_shift_id: activeShift.id,
      payment_method: method,
      ...(method === 'split' ? { cash_amount: cashNum, card_amount: cardNum } : {}),
      ...(selectedCustomerId ? { contact_id: selectedCustomerId } : {}),
      lines: cart.map((c) => ({ product_id: c.product.id, quantity: c.quantity })),
      estimated_total: cartTotal,
    };

    if (offlineMode) {
      const next = [...queued, tx];
      setQueued(next);
      localStorage.setItem(OFFLINE_QUEUE_KEY, JSON.stringify(next));
      setCart([]);
      setSplitOpen(false);
      addToast({ title: 'Saved to offline queue', description: 'Will sync idempotently when online.', variant: 'default' });
      return;
    }

    try {
      await apiRequest('/pos/checkout', { method: 'POST', body: JSON.stringify(tx) });
      setCart([]);
      setSplitOpen(false);
      await queryClient.invalidateQueries({ queryKey: ['pos-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['pos-customers'] });
      addToast({ title: 'Sale completed & posted to GL', variant: 'success' });
    } catch (e: any) {
      addToast({ title: 'Checkout failed', description: e.message, variant: 'error' });
    }
  };

  const syncOfflineQueue = async () => {
    if (queued.length === 0) return;
    const remaining: QueuedPosTx[] = [];
    for (const tx of queued) {
      try {
        await apiRequest('/pos/checkout', { method: 'POST', body: JSON.stringify(tx) });
      } catch {
        remaining.push(tx);
      }
    }
    setQueued(remaining);
    localStorage.setItem(OFFLINE_QUEUE_KEY, JSON.stringify(remaining));
    await queryClient.invalidateQueries({ queryKey: ['pos-overview'] });
    await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
    addToast({ title: 'Offline queue synced idempotently', variant: 'success' });
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Point of Sale (POS)</h1>
          <p className="text-sm text-slate-500">Offline-capable fast register with conflict-safe idempotent sync, stock deduction & GL posting.</p>
        </div>
        <div className="flex items-center gap-2">
          <Button size="sm" variant={offlineMode ? 'danger' : 'outline'} onClick={() => setOfflineMode((o) => !o)}>
            {offlineMode ? <WifiOff className="h-3.5 w-3.5" /> : <Wifi className="h-3.5 w-3.5 text-emerald-600" />}
            {offlineMode ? 'Offline Mode' : 'Online'}
          </Button>
          {queued.length > 0 && (
            <Button size="sm" variant="secondary" onClick={syncOfflineQueue}>
              <RefreshCw className="h-3.5 w-3.5" /> Sync ({queued.length})
            </Button>
          )}
          {latestShift && (
            <Button size="sm" variant="outline" onClick={exportShiftReport}>
              <Download className="h-3.5 w-3.5" /> Export Z-Report CSV
            </Button>
          )}
          {!activeShift ? (
            <Button size="sm" onClick={() => openShiftMutation.mutate()}>Open Shift</Button>
          ) : (
            <Button
              size="sm"
              variant="outline"
              onClick={() => {
                setClosingCash(activeShift.z_report?.expected_cash || String(Number(activeShift.opening_cash)));
                setCloseShiftOpen(true);
              }}
            >
              Close Shift (Z-Report)
            </Button>
          )}
        </div>
      </div>

      {!activeShift ? (
        <Card className="p-8 text-center text-sm text-slate-500">
          Open a POS terminal shift to start ringing up sales.
        </Card>
      ) : (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <div className="space-y-3 lg:col-span-2">
            <Input
              aria-label="Barcode or Product Search"
              placeholder="Scan SKU / barcode or search catalog..."
              value={barcodeQuery}
              onChange={(e) => setBarcodeQuery(e.target.value)}
            />
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              {(productsRes?.data || [])
                .filter((p) => !barcodeQuery.trim() || `${p.sku} ${p.name}`.toLowerCase().includes(barcodeQuery.trim().toLowerCase()))
                .map((p) => (
                  <button
                    key={p.id}
                    type="button"
                    onClick={() => addToCart(p)}
                    className="rounded-xl border border-slate-200 bg-white p-4 text-left hover:border-indigo-400 hover:shadow-xs transition-all cursor-pointer"
                  >
                    <p className="font-mono text-xs text-slate-400">{p.sku}</p>
                    <p className="mt-1 text-sm font-semibold text-slate-900">{p.name}</p>
                    <p className="mt-2 text-sm font-bold text-indigo-600">${Number(p.sale_price).toFixed(2)}</p>
                  </button>
                ))}
            </div>
          </div>

          <Card className="p-4 flex flex-col justify-between space-y-4">
            <div>
              <div className="flex items-center justify-between border-b border-slate-100 pb-2">
                <span className="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                  <ShoppingBag className="h-4 w-4 text-indigo-600" /> Current Ticket
                </span>
                <Badge variant="success">{activeShift.terminal_code}</Badge>
              </div>
              {customers.length > 0 && (
                <div className="mt-2">
                  <select
                    aria-label="Loyalty Customer"
                    value={selectedCustomerId}
                    onChange={(e) => setSelectedCustomerId(e.target.value)}
                    className="h-8 w-full rounded border border-slate-200 bg-white px-2 text-xs"
                  >
                    <option value="">Walk-in Customer</option>
                    {customers.map((c) => (
                      <option key={c.id} value={c.id}>{c.name} ({c.loyalty_points ?? 0} pts)</option>
                    ))}
                  </select>
                </div>
              )}
              <div className="mt-3 space-y-2 text-xs">
                {cart.length === 0 ? (
                  <p className="py-6 text-center text-slate-400">Tap products to add items</p>
                ) : (
                  cart.map((c) => (
                    <div key={c.product.id} className="flex justify-between">
                      <span>{c.quantity}× {c.product.name}</span>
                      <span className="font-mono">${(Number(c.product.sale_price) * c.quantity).toFixed(2)}</span>
                    </div>
                  ))
                )}
              </div>
            </div>

            <div className="border-t border-slate-100 pt-3 space-y-2.5">
              <div className="flex justify-between text-sm font-bold text-slate-900">
                <span>Total (incl. tax)</span>
                <span>${cartTotal.toFixed(2)}</span>
              </div>
              <div className="grid grid-cols-3 gap-1.5">
                <Button variant="outline" disabled={cart.length === 0} onClick={() => handleCheckout('cash')}>Pay Cash</Button>
                <Button disabled={cart.length === 0} onClick={() => handleCheckout('card')}>Pay Card</Button>
                <Button variant="secondary" disabled={cart.length === 0} onClick={() => { setSplitCash((cartTotal / 2).toFixed(2)); setSplitOpen(true); }}>
                  Split Pay
                </Button>
              </div>
              <div className="flex gap-2">
                {cart.length > 0 && (
                  <Button size="sm" variant="ghost" className="w-full" onClick={() => { setHeldCart(cart); setCart([]); addToast({ title: 'Ticket held cleanly', variant: 'default' }); }}>
                    Hold Ticket
                  </Button>
                )}
                {heldCart.length > 0 && cart.length === 0 && (
                  <Button size="sm" variant="outline" className="w-full" onClick={() => { setCart(heldCart); setHeldCart([]); }}>
                    Resume Held ({heldCart.length})
                  </Button>
                )}
              </div>
            </div>
          </Card>
        </div>
      )}

      {(overviewRes?.data.orders || []).length > 0 && (
        <Card className="p-5">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Recent POS Receipts</h2>
          <div className="divide-y divide-slate-100 text-xs">
            {(overviewRes?.data.orders || []).map((o) => (
              <div key={o.id} className="flex items-center justify-between gap-2 py-2">
                <span className="font-mono font-semibold text-slate-800">{o.receipt_number}</span>
                <div className="flex items-center gap-2">
                  <Badge>{o.payment_method}</Badge>
                  <Badge variant={o.status === 'refunded' ? 'danger' : 'success'}>{o.status || 'completed'}</Badge>
                </div>
                <div className="flex items-center gap-2">
                  <span className="font-mono font-bold text-slate-900">${Number(o.grand_total).toFixed(2)}</span>
                  {o.status !== 'refunded' && (
                    <Button size="sm" variant="ghost" loading={refundMutation.isPending} onClick={() => refundMutation.mutate(o.id)}>
                      Refund
                    </Button>
                  )}
                </div>
              </div>
            ))}
          </div>
        </Card>
      )}

      {(overviewRes?.data.shifts || []).length > 0 && (
        <Card className="p-5">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Shift X / Z-Report Ledger</h2>
          <div className="divide-y divide-slate-100 text-xs">
            {(overviewRes?.data.shifts || []).map((s) => (
              <div key={s.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                <div>
                  <span className="font-mono font-semibold text-slate-900">{s.terminal_code}</span>
                  <span className="ml-2 text-slate-500">
                    Orders: {s.z_report?.order_count ?? 0} · Total Sales: ${s.z_report?.total_sales ?? '0.00'} · Expected Drawer: ${s.z_report?.expected_cash ?? Number(s.opening_cash).toFixed(2)}
                  </span>
                </div>
                <div className="flex items-center gap-2">
                  {s.z_report?.cash_variance !== null && s.z_report?.cash_variance !== undefined && (
                    <Badge variant={Number(s.z_report.cash_variance) === 0 ? 'success' : 'warning'}>
                      Variance: {s.z_report.cash_variance}
                    </Badge>
                  )}
                  <Badge variant={s.status === 'open' ? 'info' : 'neutral'}>{s.status}</Badge>
                </div>
              </div>
            ))}
          </div>
        </Card>
      )}

      <Dialog open={closeShiftOpen} onOpenChange={setCloseShiftOpen}>
        <DialogContent title="Close POS Shift (Z-Report)">
          {activeShift && (
            <div className="space-y-3 text-xs">
              <div className="rounded-lg bg-slate-50 p-3 space-y-1 text-slate-700">
                <p>Opening Drawer: <strong>${Number(activeShift.opening_cash).toFixed(2)}</strong></p>
                <p>Cash Sales: <strong>${activeShift.z_report?.cash_sales ?? '0.00'}</strong> · Card Sales: <strong>${activeShift.z_report?.card_sales ?? '0.00'}</strong></p>
                <p>Expected Cash in Drawer: <strong>${activeShift.z_report?.expected_cash ?? Number(activeShift.opening_cash).toFixed(2)}</strong></p>
              </div>
              <div className="space-y-1">
                <Label htmlFor="pos-closing-cash">Counted Closing Cash</Label>
                <Input id="pos-closing-cash" type="number" step="0.01" value={closingCash} onChange={(e) => setClosingCash(e.target.value)} />
              </div>
              <div className="flex justify-end gap-2 pt-2">
                <Button variant="outline" onClick={() => setCloseShiftOpen(false)}>Cancel</Button>
                <Button loading={closeShiftMutation.isPending} onClick={() => closeShiftMutation.mutate()}>Confirm & Close Shift</Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>

      <Dialog open={splitOpen} onOpenChange={setSplitOpen}>
        <DialogContent title="Split Cash & Card Checkout">
          <div className="space-y-3 text-xs">
            <p>Order Total: <strong>${cartTotal.toFixed(2)}</strong></p>
            <div className="space-y-1">
              <Label htmlFor="pos-split-cash">Cash Tendered</Label>
              <Input id="pos-split-cash" type="number" step="0.01" value={splitCash} onChange={(e) => setSplitCash(e.target.value)} />
            </div>
            <p className="text-slate-600">
              Remaining Card Amount: <strong>${Math.max(0, cartTotal - Number(splitCash || 0)).toFixed(2)}</strong>
            </p>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setSplitOpen(false)}>Cancel</Button>
              <Button onClick={() => handleCheckout('split')}>Confirm Split Pay</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
