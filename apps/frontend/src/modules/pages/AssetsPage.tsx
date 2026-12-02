import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Cpu, Download, Plus } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface AssetRow {
  id: string;
  asset_tag: string;
  name: string;
  category: 'it_hardware' | 'machinery' | 'facility' | 'medical';
  location?: string | null;
  condition_status: 'operational' | 'maintenance' | 'retired';
  next_maintenance_date?: string | null;
}

export function AssetsPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [tag, setTag] = useState('');
  const [name, setName] = useState('');
  const [category, setCategory] = useState<AssetRow['category']>('it_hardware');
  const [location, setLocation] = useState('');
  const [nextDate, setNextDate] = useState('');
  const [editAsset, setEditAsset] = useState<AssetRow | null>(null);
  const [editLocation, setEditLocation] = useState('');
  const [editNextDate, setEditNextDate] = useState('');
  const [conditionFilter, setConditionFilter] = useState('');

  const { data: res } = useQuery({
    queryKey: ['enterprise-assets', conditionFilter],
    queryFn: () =>
      apiRequest<AssetRow[]>(conditionFilter ? `/assets?condition_status=${encodeURIComponent(conditionFilter)}` : '/assets'),
  });

  const exportCsv = async () => {
    try {
      const qs = conditionFilter ? `?condition_status=${encodeURIComponent(conditionFilter)}` : '';
      await apiDownload(`/assets/export${qs}`, 'enterprise-assets.csv');
      addToast({ title: 'Enterprise assets CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/assets', {
        method: 'POST',
        body: JSON.stringify({
          asset_tag: tag,
          name,
          category,
          location: location || undefined,
          next_maintenance_date: nextDate || undefined,
        }),
      }),
    onSuccess: async () => {
      setTag('');
      setName('');
      setLocation('');
      setNextDate('');
      await queryClient.invalidateQueries({ queryKey: ['enterprise-assets'] });
      addToast({ title: 'Enterprise asset registered', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed', description: e.message, variant: 'error' }),
  });

  const statusMutation = useMutation({
    mutationFn: ({
      id,
      condition_status,
      location: newLoc,
      next_maintenance_date: newDate,
    }: {
      id: string;
      condition_status?: AssetRow['condition_status'];
      location?: string | null;
      next_maintenance_date?: string | null;
    }) =>
      apiRequest(`/assets/${id}/status`, {
        method: 'PATCH',
        body: JSON.stringify({
          ...(condition_status ? { condition_status } : {}),
          ...(newLoc !== undefined ? { location: newLoc } : {}),
          ...(newDate !== undefined ? { next_maintenance_date: newDate } : {}),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['enterprise-assets'] });
      setEditAsset(null);
      addToast({ title: 'Asset record updated', variant: 'success' });
    },
  });

  const assets = res?.data ?? [];

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold tracking-tight text-slate-900">Enterprise Asset & Facility Management</h1>
        <p className="text-sm text-slate-500">Track IT hardware, industrial machinery, facility units, and medical equipment.</p>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Card className="p-5">
          <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-900">
            <Plus className="h-4 w-4 text-indigo-600" /> Register Asset
          </h2>
          <form
            className="space-y-3"
            onSubmit={(e) => {
              e.preventDefault();
              createMutation.mutate();
            }}
          >
            <div>
              <Label>Asset Tag</Label>
              <Input value={tag} onChange={(e) => setTag(e.target.value)} placeholder="AST-1042" required />
            </div>
            <div>
              <Label>Asset Name</Label>
              <Input value={name} onChange={(e) => setName(e.target.value)} placeholder="Rack Server Dell R760" required />
            </div>
            <div>
              <Label>Category</Label>
              <select
                value={category}
                onChange={(e) => setCategory(e.target.value as AssetRow['category'])}
                className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"
              >
                <option value="it_hardware">IT Hardware</option>
                <option value="machinery">Machinery</option>
                <option value="facility">Facility</option>
                <option value="medical">Medical Equipment</option>
              </select>
            </div>
            <div>
              <Label>Location / Room</Label>
              <Input value={location} onChange={(e) => setLocation(e.target.value)} placeholder="HQ Server Room B" />
            </div>
            <div>
              <Label>Next Maintenance Date</Label>
              <Input type="date" value={nextDate} onChange={(e) => setNextDate(e.target.value)} />
            </div>
            <Button type="submit" className="w-full" disabled={createMutation.isPending}>
              Register Asset
            </Button>
          </form>
        </Card>

        <Card className="p-5 lg:col-span-2">
          <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 className="flex items-center gap-2 text-sm font-semibold text-slate-900">
              <Cpu className="h-4 w-4 text-indigo-600" /> Asset Registry ({assets.length})
            </h2>
            <div className="flex flex-wrap items-center gap-2">
              <select
                aria-label="Filter asset condition"
                value={conditionFilter}
                onChange={(e) => setConditionFilter(e.target.value)}
                className="h-8 rounded-lg border border-slate-200 bg-white px-2 text-xs"
              >
                <option value="">All Conditions</option>
                <option value="operational">Operational</option>
                <option value="maintenance">Maintenance</option>
                <option value="retired">Retired</option>
              </select>
              <Button size="sm" variant="outline" onClick={exportCsv}>
                <Download className="h-3.5 w-3.5" /> Export Assets CSV
              </Button>
            </div>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-slate-200 text-xs uppercase text-slate-500">
                  <th className="py-2 pr-3">Tag</th>
                  <th className="py-2 pr-3">Asset</th>
                  <th className="py-2 pr-3">Category</th>
                  <th className="py-2 pr-3">Location</th>
                  <th className="py-2 pr-3">Condition</th>
                  <th className="py-2">Update</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {assets.map((asset) => (
                  <tr key={asset.id}>
                    <td className="py-2.5 pr-3 font-mono text-xs font-semibold text-slate-800">{asset.asset_tag}</td>
                    <td className="py-2.5 pr-3">
                      <div className="font-medium text-slate-900">{asset.name}</div>
                      {asset.next_maintenance_date && (
                        <div className="text-xs text-slate-500">Service due: {asset.next_maintenance_date.slice(0, 10)}</div>
                      )}
                    </td>
                    <td className="py-2.5 pr-3 text-xs capitalize text-slate-600">{asset.category.replace('_', ' ')}</td>
                    <td className="py-2.5 pr-3 text-xs text-slate-600">{asset.location ?? '—'}</td>
                    <td className="py-2.5 pr-3">
                      <Badge
                        variant={
                          asset.condition_status === 'operational'
                            ? 'success'
                            : asset.condition_status === 'maintenance'
                              ? 'warning'
                              : 'neutral'
                        }
                      >
                        {asset.condition_status}
                      </Badge>
                    </td>
                    <td className="py-2.5">
                      <div className="flex items-center gap-1.5">
                        <select
                          value={asset.condition_status}
                          onChange={(e) =>
                            statusMutation.mutate({
                              id: asset.id,
                              condition_status: e.target.value as AssetRow['condition_status'],
                            })
                          }
                          className="rounded border border-slate-200 px-2 py-1 text-xs"
                        >
                          <option value="operational">Operational</option>
                          <option value="maintenance">Maintenance</option>
                          <option value="retired">Retired</option>
                        </select>
                        <Button
                          size="sm"
                          variant="outline"
                          onClick={() => {
                            setEditAsset(asset);
                            setEditLocation(asset.location || '');
                            setEditNextDate(asset.next_maintenance_date ? asset.next_maintenance_date.slice(0, 10) : '');
                          }}
                        >
                          Relocate
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
                {assets.length === 0 && (
                  <tr>
                    <td colSpan={6} className="py-6 text-center text-xs text-slate-500">
                      No enterprise assets registered yet.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </Card>
      </div>

      <Dialog open={!!editAsset} onOpenChange={(o) => !o && setEditAsset(null)}>
        <DialogContent title={`Relocate & Schedule — ${editAsset?.asset_tag || ''}`}>
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="edit-loc">Location / Facility</Label>
              <Input id="edit-loc" value={editLocation} onChange={(e) => setEditLocation(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="edit-svc">Next Maintenance Date</Label>
              <Input id="edit-svc" type="date" value={editNextDate} onChange={(e) => setEditNextDate(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setEditAsset(null)}>Cancel</Button>
              <Button
                loading={statusMutation.isPending}
                onClick={() =>
                  editAsset &&
                  statusMutation.mutate({
                    id: editAsset.id,
                    location: editLocation || null,
                    next_maintenance_date: editNextDate || null,
                  })
                }
              >
                Save Asset Changes
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
