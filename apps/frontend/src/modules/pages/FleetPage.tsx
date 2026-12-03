import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Plus, Wrench } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface VehicleRow {
  id: string;
  plate_number: string;
  model_name: string;
  odometer_km: number;
  status: string;
  total_maintenance_cost?: string;
  maintenance_logs: Array<{ id: string; service_date: string; service_type: string; cost: string; fuel_liters?: string | null }>;
}

export function FleetPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [plate, setPlate] = useState('');
  const [model, setModel] = useState('');
  const [odometer, setOdometer] = useState('15000');
  const [postToLedger, setPostToLedger] = useState(true);
  const [serviceVehicle, setServiceVehicle] = useState<VehicleRow | null>(null);
  const [svcType, setSvcType] = useState('Routine Inspection & Oil');
  const [svcCost, setSvcCost] = useState('180');
  const [svcOdo, setSvcOdo] = useState('');
  const [svcFuel, setSvcFuel] = useState('');
  const [svcNotes, setSvcNotes] = useState('');

  const { data: res } = useQuery({
    queryKey: ['fleet-vehicles'],
    queryFn: () => apiRequest<VehicleRow[]>('/fleet/vehicles'),
  });

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/fleet/vehicles', {
        method: 'POST',
        body: JSON.stringify({ plate_number: plate, model_name: model, odometer_km: Number(odometer) }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['fleet-vehicles'] });
      setPlate('');
      setModel('');
      addToast({ title: 'Vehicle registered', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const logServiceMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/fleet/vehicles/${serviceVehicle!.id}/maintenance`, {
        method: 'POST',
        body: JSON.stringify({
          service_type: svcType,
          cost: Number(svcCost),
          odometer_km: Number(svcOdo || (serviceVehicle!.odometer_km + 500)),
          fuel_liters: svcFuel ? Number(svcFuel) : undefined,
          notes: svcNotes || undefined,
          post_to_ledger: postToLedger,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['fleet-vehicles'] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      setServiceVehicle(null);
      setSvcFuel('');
      setSvcNotes('');
      addToast({ title: postToLedger ? 'Service logged & posted to GL' : 'Service logged', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Service blocked', description: e.message, variant: 'error' }),
  });

  const updateStatusMutation = useMutation({
    mutationFn: ({ id, status }: { id: string; status: string }) =>
      apiRequest(`/fleet/vehicles/${id}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['fleet-vehicles'] });
      addToast({ title: 'Vehicle status updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Status error', description: e.message, variant: 'error' }),
  });

  const exportVehicles = async () => {
    try {
      await apiDownload('/fleet/vehicles/export', 'fleet-vehicles.csv');
      addToast({ title: 'Fleet inventory CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Fleet & Vehicle Maintenance</h1>
          <p className="text-sm text-slate-500">Manage company vehicles, odometer readings, and preventive maintenance logs.</p>
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <label className="flex items-center gap-2 text-xs text-slate-600">
            <input type="checkbox" checked={postToLedger} onChange={(e) => setPostToLedger(e.target.checked)} />
            Post maintenance expense to GL
          </label>
          <Button variant="outline" onClick={exportVehicles}>
            <Download className="h-4 w-4" /> Export Fleet CSV
          </Button>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div className="space-y-3 lg:col-span-2">
          {(res?.data || []).length === 0 ? (
            <Card className="p-6 text-center text-xs text-slate-500">No fleet vehicles registered yet.</Card>
          ) : (
            (res?.data || []).map((v) => (
              <Card key={v.id} className="p-4 flex items-center justify-between text-xs">
                <div>
                  <div className="flex items-center gap-2">
                    <span className="font-mono font-bold text-slate-900">{v.plate_number}</span>
                    <select
                      aria-label={`Status for ${v.plate_number}`}
                      value={v.status}
                      onChange={(e) => updateStatusMutation.mutate({ id: v.id, status: e.target.value })}
                      className="h-6 rounded border border-slate-200 bg-white px-1.5 text-[11px] font-medium text-slate-700"
                    >
                      <option value="active">active</option>
                      <option value="maintenance">maintenance</option>
                      <option value="retired">retired</option>
                    </select>
                    {v.total_maintenance_cost !== undefined && (
                      <Badge variant="info">Total Cost: ${Number(v.total_maintenance_cost).toFixed(2)}</Badge>
                    )}
                  </div>
                  <p className="mt-1 text-slate-600">{v.model_name} · {v.odometer_km.toLocaleString()} km · {v.maintenance_logs.length} services</p>
                </div>
                <Button
                  size="sm"
                  variant="outline"
                  disabled={v.status === 'retired'}
                  onClick={() => {
                    setServiceVehicle(v);
                    setSvcOdo(String(v.odometer_km + 500));
                  }}
                >
                  <Wrench className="h-3.5 w-3.5" /> Log Service
                </Button>
              </Card>
            ))
          )}
        </div>

        <Card className="p-5 space-y-3">
          <h2 className="text-sm font-semibold text-slate-900">Register Vehicle</h2>
          <div className="space-y-1">
            <Label htmlFor="fl-plate">Plate Number</Label>
            <Input id="fl-plate" value={plate} onChange={(e) => setPlate(e.target.value)} placeholder="AB12-901" />
          </div>
          <div className="space-y-1">
            <Label htmlFor="fl-mod">Model</Label>
            <Input id="fl-mod" value={model} onChange={(e) => setModel(e.target.value)} placeholder="Toyota Hiace Van" />
          </div>
          <div className="space-y-1">
            <Label htmlFor="fl-odo">Odometer (km)</Label>
            <Input id="fl-odo" type="number" value={odometer} onChange={(e) => setOdometer(e.target.value)} />
          </div>
          <Button className="w-full" disabled={!plate.trim() || !model.trim()} loading={createMutation.isPending} onClick={() => createMutation.mutate()}>
            <Plus className="h-3.5 w-3.5" /> Add Vehicle
          </Button>
        </Card>
      </div>

      <Dialog open={!!serviceVehicle} onOpenChange={(o) => !o && setServiceVehicle(null)}>
        <DialogContent title={`Log Service & Fuel — ${serviceVehicle?.plate_number ?? ''}`}>
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="fl-svc">Service / Expense Type</Label>
              <Input id="fl-svc" value={svcType} onChange={(e) => setSvcType(e.target.value)} />
            </div>
            <div className="grid grid-cols-3 gap-2">
              <div className="space-y-1">
                <Label htmlFor="fl-svc-cost">Cost</Label>
                <Input id="fl-svc-cost" type="number" min="0" value={svcCost} onChange={(e) => setSvcCost(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="fl-svc-odo">Odometer (km)</Label>
                <Input id="fl-svc-odo" type="number" min="0" value={svcOdo} onChange={(e) => setSvcOdo(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="fl-fuel">Fuel (Liters)</Label>
                <Input id="fl-fuel" type="number" min="0" value={svcFuel} onChange={(e) => setSvcFuel(e.target.value)} placeholder="Optional" />
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="fl-svc-notes">Notes</Label>
              <Input id="fl-svc-notes" value={svcNotes} onChange={(e) => setSvcNotes(e.target.value)} placeholder="Vendor / workshop details" />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setServiceVehicle(null)}>Cancel</Button>
              <Button loading={logServiceMutation.isPending} disabled={!svcType.trim()} onClick={() => logServiceMutation.mutate()}>
                Submit Service
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
