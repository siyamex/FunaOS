import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, PackageCheck, Play, Plus, XCircle } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface ManufacturingOverview {
  work_centers?: Array<{ id: string; code: string; name: string; cost_per_hour: string }>;
  boms: Array<{
    id: string;
    code: string;
    quantity: string;
    total_component_cost?: string;
    unit_bom_cost?: string;
    product: { id: string; sku: string; name: string };
    lines: Array<{ id: string; quantity: string; component: { sku: string; name: string } }>;
  }>;
  orders: Array<{
    id: string;
    mo_number: string;
    status: string;
    quantity_to_produce: string;
    quantity_produced: string;
    mrp_ready?: boolean;
    shortages_count?: number;
    product: { sku: string; name: string };
    bom: { code: string };
    work_center?: { code: string; name: string; cost_per_hour: string } | null;
  }>;
}

interface MrpAvailability {
  mo_id: string;
  mo_number: string;
  quantity_to_produce: string;
  ready: boolean;
  shortages_count: number;
  total_shortage_cost: string;
  components: Array<{
    product_id: string;
    sku: string;
    name: string;
    uom: string;
    required_qty: string;
    available_qty: string;
    shortage_qty: string;
    sufficient: boolean;
  }>;
}

export function ManufacturingPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [open, setOpen] = useState(false);
  const [bomId, setBomId] = useState('');
  const [wcId, setWcId] = useState('');
  const [qty, setQty] = useState('2');
  const [mrpData, setMrpData] = useState<MrpAvailability | null>(null);
  const [wcOpen, setWcOpen] = useState(false);
  const [wcCode, setWcCode] = useState('');
  const [wcName, setWcName] = useState('');
  const [wcRate, setWcRate] = useState('45');
  const [bomOpen, setBomOpen] = useState(false);
  const [bomCode, setBomCode] = useState('');
  const [bomProdId, setBomProdId] = useState('');
  const [bomCompId, setBomCompId] = useState('');
  const [bomCompQty, setBomCompQty] = useState('2');

  const checkMrp = async (id: string) => {
    try {
      const resp = await apiRequest<MrpAvailability>(`/manufacturing/orders/${id}/availability`);
      setMrpData(resp.data);
    } catch (e) {
      addToast({ title: 'MRP check failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const { data: res } = useQuery({
    queryKey: ['manufacturing-overview'],
    queryFn: () => apiRequest<ManufacturingOverview>('/manufacturing/overview'),
  });

  const { data: productsRes } = useQuery({
    queryKey: ['products'],
    queryFn: () => apiRequest<Array<{ id: string; sku: string; name: string }>>('/products'),
    enabled: bomOpen,
  });

  const createWcMutation = useMutation({
    mutationFn: () =>
      apiRequest('/manufacturing/work-centers', {
        method: 'POST',
        body: JSON.stringify({ code: wcCode, name: wcName, cost_per_hour: Number(wcRate || 0) }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['manufacturing-overview'] });
      setWcOpen(false);
      setWcCode('');
      setWcName('');
      addToast({ title: 'Work center added', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const createBomMutation = useMutation({
    mutationFn: () =>
      apiRequest('/manufacturing/boms', {
        method: 'POST',
        body: JSON.stringify({
          code: bomCode,
          product_id: bomProdId || productsRes?.data[0]?.id,
          quantity: 1,
          lines: [{ component_product_id: bomCompId || productsRes?.data[1]?.id || productsRes?.data[0]?.id, quantity: Number(bomCompQty || 1) }],
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['manufacturing-overview'] });
      setBomOpen(false);
      setBomCode('');
      addToast({ title: 'BOM created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'BOM error', description: e.message, variant: 'error' }),
  });

  const createMoMutation = useMutation({
    mutationFn: () =>
      apiRequest('/manufacturing/orders', {
        method: 'POST',
        body: JSON.stringify({
          bom_id: bomId || res?.data.boms[0]?.id,
          work_center_id: wcId || undefined,
          quantity_to_produce: Number(qty),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['manufacturing-overview'] });
      setOpen(false);
      addToast({ title: 'Manufacturing order scheduled', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const produceMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/manufacturing/orders/${id}/produce`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['manufacturing-overview'] });
      await queryClient.invalidateQueries({ queryKey: ['inventory-overview'] });
      addToast({ title: 'Production completed & stock updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Production blocked', description: e.message, variant: 'error' }),
  });

  const cancelMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/manufacturing/orders/${id}/cancel`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['manufacturing-overview'] });
      addToast({ title: 'Manufacturing order cancelled', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Cancel blocked', description: e.message, variant: 'error' }),
  });

  const exportOrdersCsv = async () => {
    try {
      await apiDownload('/manufacturing/orders/export', 'manufacturing-orders.csv');
      addToast({ title: 'Manufacturing orders CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const d = res?.data;

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Manufacturing & MRP</h1>
          <p className="text-sm text-slate-500">Bills of materials, raw material consumption, and finished goods production.</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="outline" onClick={exportOrdersCsv}>
            <Download className="h-4 w-4" /> Export Orders CSV
          </Button>
          <Button variant="secondary" onClick={() => setWcOpen(true)}>
            <Plus className="h-4 w-4" /> New Work Center
          </Button>
          <Button variant="secondary" onClick={() => setBomOpen(true)}>
            <Plus className="h-4 w-4" /> New BOM
          </Button>
          {(d?.boms || []).length > 0 && (
            <Button onClick={() => setOpen(true)}>
              <Plus className="h-4 w-4" /> Schedule Production
            </Button>
          )}
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <Card className="p-5">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Bills of Materials (BOM)</h2>
          {(d?.boms || []).length === 0 ? (
            <p className="text-xs text-slate-500">No BOMs configured yet.</p>
          ) : (
            <div className="space-y-3 text-xs">
              {(d?.boms || []).map((b) => (
                <div key={b.id} className="rounded-lg border border-slate-200 p-3">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="font-mono font-bold text-slate-900">{b.code} → {b.product.name}</p>
                    {b.unit_bom_cost !== undefined && (
                      <Badge variant="info">Unit Cost: {Number(b.unit_bom_cost).toFixed(2)}</Badge>
                    )}
                  </div>
                  <p className="mt-1 text-slate-500">
                    Components: {b.lines.map((l) => `${Number(l.quantity)}× ${l.component.sku}`).join(', ')}
                  </p>
                </div>
              ))}
            </div>
          )}
        </Card>

        <Card className="p-5">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Manufacturing Orders</h2>
          {(d?.orders || []).length === 0 ? (
            <p className="text-xs text-slate-500">No manufacturing orders scheduled.</p>
          ) : (
            <div className="space-y-2 text-xs">
              {(d?.orders || []).map((mo) => (
                <div key={mo.id} className="flex items-center justify-between rounded-lg border border-slate-200 p-3">
                  <div>
                    <div className="flex items-center gap-2">
                      <p className="font-mono font-bold text-slate-900">{mo.mo_number} · {mo.product.name}</p>
                      {mo.status === 'planned' && mo.mrp_ready !== undefined && (
                        <Badge variant={mo.mrp_ready ? 'success' : 'warning'}>
                          {mo.mrp_ready ? 'MRP Ready' : `${mo.shortages_count ?? 0} Shortage${mo.shortages_count === 1 ? '' : 's'}`}
                        </Badge>
                      )}
                    </div>
                    <p className="text-slate-500">Qty: {Number(mo.quantity_to_produce)} ({mo.bom.code})</p>
                  </div>
                  {mo.status === 'planned' ? (
                    <div className="flex items-center gap-2">
                      <Button size="sm" variant="outline" onClick={() => checkMrp(mo.id)}>
                        <PackageCheck className="h-3.5 w-3.5" /> Check MRP
                      </Button>
                      <Button size="sm" variant="ghost" onClick={() => cancelMutation.mutate(mo.id)}>
                        <XCircle className="h-3.5 w-3.5" /> Cancel MO
                      </Button>
                      <Button size="sm" onClick={() => produceMutation.mutate(mo.id)}>
                        <Play className="h-3.5 w-3.5" /> Produce
                      </Button>
                    </div>
                  ) : (
                    <Badge variant={mo.status === 'done' ? 'success' : 'neutral'}>{mo.status}</Badge>
                  )}
                </div>
              ))}
            </div>
          )}
        </Card>
      </div>

      <Dialog open={!!mrpData} onOpenChange={(o) => !o && setMrpData(null)}>
        <DialogContent title={`MRP Material Availability · ${mrpData?.mo_number ?? ''}`}>
          {mrpData && (
            <div className="space-y-3 text-xs">
              <div className="flex items-center justify-between">
                <Badge variant={mrpData.ready ? 'success' : 'warning'}>
                  {mrpData.ready ? 'All Components Available' : `${mrpData.shortages_count} Component Shortage(s)`}
                </Badge>
                {!mrpData.ready && (
                  <span className="font-mono text-slate-600">
                    Est. Shortage Cost: <strong>{mrpData.total_shortage_cost}</strong>
                  </span>
                )}
              </div>
              <div className="space-y-2">
                {mrpData.components.map((c) => (
                  <div key={c.product_id} className="flex items-center justify-between rounded-lg border border-slate-200 p-2.5">
                    <div>
                      <p className="font-mono font-semibold text-slate-900">{c.sku} · {c.name}</p>
                      <p className="text-slate-500">
                        Required: {c.required_qty} {c.uom} · Available: {c.available_qty} {c.uom}
                      </p>
                    </div>
                    <Badge variant={c.sufficient ? 'success' : 'danger'}>
                      {c.sufficient ? 'Sufficient' : `Short ${c.shortage_qty}`}
                    </Badge>
                  </div>
                ))}
              </div>
              <div className="flex justify-end pt-1">
                <Button variant="outline" onClick={() => setMrpData(null)}>Close</Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Schedule Manufacturing Order">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="mo-bom">Bill of Materials</Label>
              <select
                id="mo-bom"
                value={bomId || d?.boms[0]?.id || ''}
                onChange={(e) => setBomId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(d?.boms || []).map((b) => (
                  <option key={b.id} value={b.id}>{b.code} — {b.product.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="mo-qty">Quantity to Produce</Label>
              <Input id="mo-qty" type="number" min="1" value={qty} onChange={(e) => setQty(e.target.value)} />
            </div>
            {(d?.work_centers || []).length > 0 && (
              <div className="space-y-1">
                <Label htmlFor="mo-wc">Work Center (Optional)</Label>
                <select
                  id="mo-wc"
                  value={wcId}
                  onChange={(e) => setWcId(e.target.value)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="">None assigned</option>
                  {(d?.work_centers || []).map((wc) => (
                    <option key={wc.id} value={wc.id}>{wc.code} — {wc.name} (${Number(wc.cost_per_hour).toFixed(2)}/hr)</option>
                  ))}
                </select>
              </div>
            )}
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button loading={createMoMutation.isPending} onClick={() => createMoMutation.mutate()}>Create MO</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={wcOpen} onOpenChange={setWcOpen}>
        <DialogContent title="New Manufacturing Work Center">
          <div className="space-y-3">
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="wc-code">Code</Label>
                <Input id="wc-code" value={wcCode} onChange={(e) => setWcCode(e.target.value)} placeholder="ASM-LINE-1" />
              </div>
              <div className="space-y-1">
                <Label htmlFor="wc-rate">Cost / Hour</Label>
                <Input id="wc-rate" type="number" min="0" value={wcRate} onChange={(e) => setWcRate(e.target.value)} />
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="wc-name">Name</Label>
              <Input id="wc-name" value={wcName} onChange={(e) => setWcName(e.target.value)} placeholder="Primary Assembly Cell" />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setWcOpen(false)}>Cancel</Button>
              <Button loading={createWcMutation.isPending} disabled={!wcCode.trim() || !wcName.trim()} onClick={() => createWcMutation.mutate()}>
                Save Work Center
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={bomOpen} onOpenChange={setBomOpen}>
        <DialogContent title="Create Bill of Materials">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="bom-code">BOM Code</Label>
              <Input id="bom-code" value={bomCode} onChange={(e) => setBomCode(e.target.value)} placeholder="BOM-STD-1" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="bom-prod">Finished Product</Label>
              <select
                id="bom-prod"
                value={bomProdId || productsRes?.data[0]?.id || ''}
                onChange={(e) => setBomProdId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(productsRes?.data || []).map((p) => (
                  <option key={p.id} value={p.id}>{p.sku} — {p.name}</option>
                ))}
              </select>
            </div>
            <div className="grid grid-cols-3 gap-2">
              <div className="col-span-2 space-y-1">
                <Label htmlFor="bom-comp">Component SKU</Label>
                <select
                  id="bom-comp"
                  value={bomCompId || productsRes?.data[1]?.id || productsRes?.data[0]?.id || ''}
                  onChange={(e) => setBomCompId(e.target.value)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  {(productsRes?.data || []).map((p) => (
                    <option key={p.id} value={p.id}>{p.sku} — {p.name}</option>
                  ))}
                </select>
              </div>
              <div className="space-y-1">
                <Label htmlFor="bom-cqty">Qty Needed</Label>
                <Input id="bom-cqty" type="number" min="0.01" step="0.01" value={bomCompQty} onChange={(e) => setBomCompQty(e.target.value)} />
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setBomOpen(false)}>Cancel</Button>
              <Button
                loading={createBomMutation.isPending}
                disabled={!bomCode.trim() || !(bomProdId || productsRes?.data[0]?.id)}
                onClick={() => createBomMutation.mutate()}
              >
                Save BOM
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
