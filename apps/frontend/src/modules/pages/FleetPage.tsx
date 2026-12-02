import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Plus, Wrench } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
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
  maintenance_logs: Array<{ id: string; service_date: string; service_type: string; cost: string }>;
}

export function FleetPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [plate, setPlate] = useState('');
  const [model, setModel] = useState('');
  const [odometer, setOdometer] = useState('15000');
  const [postToLedger, setPostToLedger] = useState(true);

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
    mutationFn: (v: VehicleRow) =>
      apiRequest(`/fleet/vehicles/${v.id}/maintenance`, {
        method: 'POST',
        body: JSON.stringify({
          service_type: 'Routine Inspection & Oil',
          cost: 180,
          odometer_km: v.odometer_km + 500,
          post_to_ledger: postToLedger,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['fleet-vehicles'] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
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
                <Button size="sm" variant="outline" disabled={v.status === 'retired'} onClick={() => logServiceMutation.mutate(v)}>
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
    </div>
  );
}
