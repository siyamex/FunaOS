import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, ArrowLeftRight, ClipboardCheck, Download, Plus, Search, ShoppingCart } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface InventoryOverview {
  warehouses: Array<{ id: string; code: string; name: string }>;
  quants: Array<{
    id: string;
    quantity_on_hand: string;
    quantity_reserved: string;
    lot_serial: string;
    expiry_date?: string | null;
    product: { id: string; sku: string; name: string; uom: string };
    warehouse: { code: string; name: string };
  }>;
  valuation?: { total_value: string; total_units: string; expiring_soon_count: number };
  recent_moves: Array<{
    id: string;
    reference: string;
    move_type: string;
    quantity_delta: string;
    product: { sku: string; name: string };
    warehouse: { code: string };
    created_at: string;
  }>;
  reorder_proposals: Array<{
    product_id: string;
    sku: string;
    name: string;
    on_hand: string;
    reorder_min_qty: string;
    suggested_order_qty: string;
  }>;
}

export function InventoryPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [open, setOpen] = useState(false);
  const [transferOpen, setTransferOpen] = useState(false);
  const [cycleCountOpen, setCycleCountOpen] = useState(false);
  const [productId, setProductId] = useState('');
  const [delta, setDelta] = useState('5');
  const [countedQty, setCountedQty] = useState('10');
  const [cycleNotes, setCycleNotes] = useState('Scheduled physical count');
  const [supplierId, setSupplierId] = useState('');
  const [notes, setNotes] = useState('Cycle count adjustment');
  const [fromWhId, setFromWhId] = useState('');
  const [toWhId, setToWhId] = useState('');
  const [transferQty, setTransferQty] = useState('1');
  const [lotSerial, setLotSerial] = useState('');
  const [expiryDate, setExpiryDate] = useState('');
  const [whOpen, setWhOpen] = useState(false);
  const [whCode, setWhCode] = useState('');
  const [whName, setWhName] = useState('');
  const [traceQuery, setTraceQuery] = useState('');
  const [traceResult, setTraceResult] = useState<{
    lot_serial: string;
    total_on_hand: string;
    quants: Array<{ id: string; quantity_on_hand: string; product: { sku: string; name: string; uom: string }; warehouse: { code: string; name: string } }>;
    moves: Array<{ id: string; reference: string; move_type: string; quantity_delta: string; created_at: string; warehouse: { code: string }; product: { sku: string } }>;
  } | null>(null);

  const exportLedger = async () => {
    try {
      await apiDownload('/inventory/moves/export', 'stock-ledger.csv');
      addToast({ title: 'Stock ledger CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const runTrace = async () => {
    const lot = traceQuery.trim();
    if (!lot) return;
    try {
      const resp = await apiRequest<NonNullable<typeof traceResult>>(
        `/inventory/trace?lot_serial=${encodeURIComponent(lot)}`,
      );
      setTraceResult(resp.data);
    } catch (e) {
      addToast({ title: 'Lot trace failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const { data: res } = useQuery({
    queryKey: ['inventory-overview'],
    queryFn: () => apiRequest<InventoryOverview>('/inventory/overview'),
  });

  const { data: productsRes } = useQuery({
    queryKey: ['products'],
    queryFn: () => apiRequest<Array<{ id: string; sku: string; name: string }>>('/products'),
  });

  const { data: suppliersRes } = useQuery({
    queryKey: ['contacts-suppliers'],
    queryFn: () => apiRequest<Array<{ id: string; name: string }>>('/contacts?role=supplier'),
  });

  const suppliers = Array.isArray(suppliersRes?.data) ? suppliersRes.data : [];
  const productsList = Array.isArray(productsRes?.data) ? productsRes.data : [];

  const adjustMutation = useMutation({
    mutationFn: () =>
      apiRequest('/inventory/adjust', {
        method: 'POST',
        body: JSON.stringify({
          product_id: productId || productsRes?.data[0]?.id,
          quantity_delta: Number(delta),
          lot_serial: lotSerial || undefined,
          expiry_date: expiryDate || undefined,
          notes,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      setOpen(false);
      setExpiryDate('');
      addToast({ title: 'Stock adjusted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Adjustment failed', description: e.message, variant: 'error' }),
  });

  const warehouseMutation = useMutation({
    mutationFn: () =>
      apiRequest('/inventory/warehouses', {
        method: 'POST',
        body: JSON.stringify({ code: whCode, name: whName }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      setWhOpen(false);
      setWhCode('');
      setWhName('');
      addToast({ title: 'Warehouse created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Warehouse error', description: e.message, variant: 'error' }),
  });

  const transferMutation = useMutation({
    mutationFn: () =>
      apiRequest('/inventory/transfer', {
        method: 'POST',
        body: JSON.stringify({
          product_id: productId || productsRes?.data[0]?.id,
          from_warehouse_id: fromWhId || d?.warehouses[0]?.id,
          to_warehouse_id: toWhId || d?.warehouses[1]?.id || d?.warehouses[0]?.id,
          quantity: Number(transferQty),
          lot_serial: lotSerial || undefined,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      setTransferOpen(false);
      addToast({ title: 'Inter-warehouse transfer posted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Transfer blocked', description: e.message, variant: 'error' }),
  });

  const cycleCountMutation = useMutation({
    mutationFn: () =>
      apiRequest<{ reference: string; adjusted_items: number }>('/inventory/cycle-count', {
        method: 'POST',
        body: JSON.stringify({
          warehouse_id: fromWhId || d?.warehouses[0]?.id,
          notes: cycleNotes,
          counts: [
            {
              product_id: productId || productsList[0]?.id,
              counted_qty: Number(countedQty),
            },
          ],
        }),
      }),
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      setCycleCountOpen(false);
      addToast({
        title: `Cycle count ${res.data.reference} applied (${res.data.adjusted_items} variance adjustment)`,
        variant: 'success',
      });
    },
    onError: (e: Error) => addToast({ title: 'Cycle count failed', description: e.message, variant: 'error' }),
  });

  const reorderPoMutation = useMutation({
    mutationFn: () =>
      apiRequest<{ po_number: string }>('/purchase/orders/from-reorder', {
        method: 'POST',
        body: JSON.stringify({
          supplier_id: supplierId || suppliers[0]?.id,
          warehouse_id: d?.warehouses[0]?.id,
        }),
      }),
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['purchase-orders'] });
      addToast({ title: `Draft Purchase Order ${res.data.po_number} created`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Reorder PO failed', description: e.message, variant: 'error' }),
  });

  const d = res?.data;

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Inventory & Warehouses</h1>
          <p className="text-sm text-slate-500">Real-time stock balances, reservations, inter-warehouse transfers, and reorder proposals.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={exportLedger}>
            <Download className="h-4 w-4" /> Export Ledger CSV
          </Button>
          <Button variant="secondary" onClick={() => setCycleCountOpen(true)}>
            <ClipboardCheck className="h-4 w-4" /> Cycle Count
          </Button>
          <Button variant="secondary" onClick={() => setTransferOpen(true)}>
            <ArrowLeftRight className="h-4 w-4" /> Transfer Stock
          </Button>
          <Button variant="secondary" onClick={() => setWhOpen(true)}>
            <Plus className="h-4 w-4" /> New Warehouse
          </Button>
          <Button onClick={() => setOpen(true)}>
            <Plus className="h-4 w-4" /> Stock Adjustment
          </Button>
        </div>
      </div>

      {d?.valuation && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <Card className="p-4 text-xs">
            <p className="text-slate-500">Inventory Asset Valuation</p>
            <p className="mt-1 text-lg font-bold text-slate-900">${Number(d.valuation.total_value).toFixed(2)}</p>
          </Card>
          <Card className="p-4 text-xs">
            <p className="text-slate-500">Total On-Hand Units</p>
            <p className="mt-1 text-lg font-bold text-slate-900">{Number(d.valuation.total_units)}</p>
          </Card>
          <Card className="p-4 text-xs">
            <p className="text-slate-500">Lots Expiring (&le;30d)</p>
            <p className="mt-1 text-lg font-bold text-amber-700">{d.valuation.expiring_soon_count}</p>
          </Card>
        </div>
      )}

      <Card className="p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="text-xs font-semibold text-slate-900">Lot &amp; Serial Traceability</p>
          <p className="text-xs text-slate-500">Inspect multi-warehouse stock balances and chronological moves for any batch or serial number.</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Input
            aria-label="Lot or Serial Number"
            placeholder="e.g. LOT-2026-01"
            value={traceQuery}
            onChange={(e) => setTraceQuery(e.target.value)}
            className="w-52"
          />
          <Button variant="outline" onClick={runTrace}>
            <Search className="h-4 w-4" /> Trace Lot
          </Button>
        </div>
      </Card>

      {(d?.reorder_proposals || []).length > 0 && (
        <Card className="border-amber-200 bg-amber-50/50 p-4">
          <div className="flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center gap-2 text-sm font-semibold text-amber-900">
              <AlertTriangle className="h-4 w-4 text-amber-600" />
              Low-Stock Reorder Alerts ({d?.reorder_proposals.length})
            </div>
            <div className="flex items-center gap-2">
              <select
                aria-label="Replenishment Supplier"
                value={supplierId || suppliers[0]?.id || ''}
                onChange={(e) => setSupplierId(e.target.value)}
                className="h-8 rounded-lg border border-amber-300 bg-white px-2 text-xs"
              >
                {suppliers.map((s) => (
                  <option key={s.id} value={s.id}>{s.name}</option>
                ))}
              </select>
              <Button
                size="sm"
                disabled={suppliers.length === 0}
                loading={reorderPoMutation.isPending}
                onClick={() => reorderPoMutation.mutate()}
              >
                <ShoppingCart className="h-3.5 w-3.5" /> Create Reorder PO
              </Button>
            </div>
          </div>
          <div className="mt-2 space-y-1 text-xs text-amber-800">
            {d?.reorder_proposals.map((p) => (
              <p key={p.product_id}>
                <strong>{p.sku}</strong> ({p.name}): On hand {Number(p.on_hand)} &lt; Min {Number(p.reorder_min_qty)} · Suggested PO: <strong>{Number(p.suggested_order_qty)}</strong>
              </p>
            ))}
          </div>
        </Card>
      )}

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <Card className="p-5">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Current Stock Balances</h2>
          <div className="divide-y divide-slate-100 text-xs">
            {(d?.quants || []).map((q) => (
              <div key={q.id} className="flex items-center justify-between py-2.5">
                <div className="flex items-center gap-2">
                  <div>
                    <p className="font-semibold text-slate-900">{q.product.name}</p>
                    <p className="text-slate-500">
                      {q.product.sku} · {q.warehouse.name}
                      {q.lot_serial ? ` · Lot: ${q.lot_serial}` : ''}
                      {q.expiry_date ? ` · Exp: ${String(q.expiry_date).slice(0, 10)}` : ''}
                    </p>
                  </div>
                </div>
                <div className="text-right">
                  <p className="font-semibold text-slate-900">{Number(q.quantity_on_hand)} {q.product.uom}</p>
                  <p className="text-slate-400">Reserved: {Number(q.quantity_reserved)}</p>
                </div>
              </div>
            ))}
          </div>
        </Card>

        <Card className="p-5">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Recent Stock Moves</h2>
          <div className="divide-y divide-slate-100 text-xs">
            {(d?.recent_moves || []).map((m) => (
              <div key={m.id} className="flex items-center justify-between py-2.5">
                <div>
                  <p className="font-mono font-semibold text-slate-800">{m.reference}</p>
                  <p className="text-slate-500">{m.product.sku} · {m.warehouse.code}</p>
                </div>
                <div className="flex items-center gap-2">
                  <Badge variant={Number(m.quantity_delta) > 0 ? 'success' : 'warning'}>
                    {Number(m.quantity_delta) > 0 ? `+${Number(m.quantity_delta)}` : Number(m.quantity_delta)}
                  </Badge>
                  <Badge>{m.move_type}</Badge>
                </div>
              </div>
            ))}
          </div>
        </Card>
      </div>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Record Inventory Adjustment">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="adj-prod">Product</Label>
              <select
                id="adj-prod"
                value={productId || productsRes?.data[0]?.id || ''}
                onChange={(e) => setProductId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(productsRes?.data || []).map((p) => (
                  <option key={p.id} value={p.id}>{p.sku} — {p.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="adj-delta">Quantity Delta (+ receipt / - write-off)</Label>
              <Input id="adj-delta" type="number" value={delta} onChange={(e) => setDelta(e.target.value)} />
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="adj-lot">Lot / Serial (optional)</Label>
                <Input id="adj-lot" placeholder="e.g. LOT-2026-01" value={lotSerial} onChange={(e) => setLotSerial(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="adj-exp">Expiry Date (optional)</Label>
                <Input id="adj-exp" type="date" value={expiryDate} onChange={(e) => setExpiryDate(e.target.value)} />
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="adj-notes">Notes</Label>
              <Input id="adj-notes" value={notes} onChange={(e) => setNotes(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button
                loading={adjustMutation.isPending}
                disabled={!(productId || productsRes?.data[0]?.id)}
                onClick={() => adjustMutation.mutate()}
              >
                Post Move
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={transferOpen} onOpenChange={setTransferOpen}>
        <DialogContent title="Inter-Warehouse Stock Transfer">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="tr-prod">Product</Label>
              <select
                id="tr-prod"
                value={productId || productsRes?.data[0]?.id || ''}
                onChange={(e) => setProductId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(productsRes?.data || []).map((p) => (
                  <option key={p.id} value={p.id}>{p.sku} — {p.name}</option>
                ))}
              </select>
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="tr-from">From Warehouse</Label>
                <select
                  id="tr-from"
                  value={fromWhId || d?.warehouses[0]?.id || ''}
                  onChange={(e) => setFromWhId(e.target.value)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  {(d?.warehouses || []).map((w) => (
                    <option key={w.id} value={w.id}>{w.code} — {w.name}</option>
                  ))}
                </select>
              </div>
              <div className="space-y-1">
                <Label htmlFor="tr-to">To Warehouse</Label>
                <select
                  id="tr-to"
                  value={toWhId || d?.warehouses[1]?.id || d?.warehouses[0]?.id || ''}
                  onChange={(e) => setToWhId(e.target.value)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  {(d?.warehouses || []).map((w) => (
                    <option key={w.id} value={w.id}>{w.code} — {w.name}</option>
                  ))}
                </select>
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="tr-qty">Quantity</Label>
              <Input id="tr-qty" type="number" min="1" value={transferQty} onChange={(e) => setTransferQty(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setTransferOpen(false)}>Cancel</Button>
              <Button
                loading={transferMutation.isPending}
                disabled={!(productId || productsRes?.data[0]?.id) || !(fromWhId || d?.warehouses[0]?.id) || Number(transferQty) < 1}
                onClick={() => transferMutation.mutate()}
              >
                Transfer Stock
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={cycleCountOpen} onOpenChange={setCycleCountOpen}>
        <DialogContent title="Physical Inventory Cycle Count">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="cc-wh">Warehouse</Label>
              <select
                id="cc-wh"
                value={fromWhId || d?.warehouses[0]?.id || ''}
                onChange={(e) => setFromWhId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(d?.warehouses || []).map((w) => (
                  <option key={w.id} value={w.id}>{w.code} — {w.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="cc-prod">Product</Label>
              <select
                id="cc-prod"
                value={productId || productsList[0]?.id || ''}
                onChange={(e) => setProductId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {productsList.map((p) => (
                  <option key={p.id} value={p.id}>{p.sku} — {p.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="cc-qty">Counted Physical Quantity</Label>
              <Input id="cc-qty" type="number" min="0" value={countedQty} onChange={(e) => setCountedQty(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="cc-notes">Count Reference / Notes</Label>
              <Input id="cc-notes" value={cycleNotes} onChange={(e) => setCycleNotes(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setCycleCountOpen(false)}>Cancel</Button>
              <Button
                loading={cycleCountMutation.isPending}
                disabled={!(productId || productsRes?.data[0]?.id) || !(fromWhId || d?.warehouses[0]?.id)}
                onClick={() => cycleCountMutation.mutate()}
              >
                Apply Cycle Count
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!traceResult} onOpenChange={(o) => !o && setTraceResult(null)}>
        <DialogContent title={`Lot Trace · ${traceResult?.lot_serial ?? ''}`}>
          {traceResult && (
            <div className="space-y-3 text-xs">
              <div className="flex items-center justify-between">
                <span className="font-semibold text-slate-700">Active Warehouse Balances</span>
                <Badge variant="info">Total On Hand: {traceResult.total_on_hand}</Badge>
              </div>
              {traceResult.quants.length === 0 ? (
                <p className="text-slate-500">No active warehouse balances for this lot.</p>
              ) : (
                <div className="space-y-1">
                  {traceResult.quants.map((q) => (
                    <div key={q.id} className="flex items-center justify-between rounded border border-slate-200 p-2">
                      <span>{q.product.sku} · {q.warehouse.code}</span>
                      <strong>{Number(q.quantity_on_hand)} {q.product.uom}</strong>
                    </div>
                  ))}
                </div>
              )}
              <p className="pt-1 font-semibold text-slate-700">Chronological Stock Moves ({traceResult.moves.length})</p>
              <div className="max-h-48 space-y-1 overflow-y-auto">
                {traceResult.moves.map((m) => (
                  <div key={m.id} className="flex items-center justify-between rounded border border-slate-100 bg-slate-50 p-2">
                    <span className="font-mono">{m.reference} ({m.move_type}) · {m.warehouse.code}</span>
                    <Badge variant={Number(m.quantity_delta) > 0 ? 'success' : 'warning'}>
                      {Number(m.quantity_delta) > 0 ? `+${Number(m.quantity_delta)}` : Number(m.quantity_delta)}
                    </Badge>
                  </div>
                ))}
              </div>
              <div className="flex justify-end pt-1">
                <Button variant="outline" onClick={() => setTraceResult(null)}>Close</Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>

      <Dialog open={whOpen} onOpenChange={setWhOpen}>
        <DialogContent title="Create Warehouse">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="wh-code">Warehouse Code</Label>
              <Input id="wh-code" value={whCode} onChange={(e) => setWhCode(e.target.value)} placeholder="WH-NORTH" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="wh-name">Warehouse Name</Label>
              <Input id="wh-name" value={whName} onChange={(e) => setWhName(e.target.value)} placeholder="North Fulfillment Hub" />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setWhOpen(false)}>Cancel</Button>
              <Button loading={warehouseMutation.isPending} disabled={!whCode.trim() || !whName.trim()} onClick={() => warehouseMutation.mutate()}>
                Save Warehouse
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
