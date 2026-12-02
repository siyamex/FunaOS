import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Plus } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface CustomAppRow {
  id: string;
  slug: string;
  name: string;
  description: string | null;
  version: number;
  fields_schema: Array<{ name: string; label: string; type: string; required?: boolean }>;
  records: Array<{ id: string; data: Record<string, unknown> }>;
}

export function AppBuilderPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [createOpen, setCreateOpen] = useState(false);
  const [appName, setAppName] = useState('Equipment Registry');
  const [fieldLabel, setFieldLabel] = useState('Serial Number');

  const [activeApp, setActiveApp] = useState<CustomAppRow | null>(null);
  const [formData, setFormData] = useState<Record<string, string>>({});

  const { data: res } = useQuery({
    queryKey: ['app-builder'],
    queryFn: () => apiRequest<CustomAppRow[]>('/app-builder'),
  });

  const createAppMutation = useMutation({
    mutationFn: () =>
      apiRequest('/app-builder/apps', {
        method: 'POST',
        body: JSON.stringify({
          name: appName,
          fields_schema: [
            { name: 'primary_field', label: fieldLabel, type: 'text', required: true },
            { name: 'notes', label: 'Notes', type: 'text', required: false },
          ],
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['app-builder'] });
      setCreateOpen(false);
      addToast({ title: 'No-code application published', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const addRecordMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/app-builder/apps/${activeApp?.id}/records`, {
        method: 'POST',
        body: JSON.stringify({ data: formData }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['app-builder'] });
      setActiveApp(null);
      setFormData({});
      addToast({ title: 'Record saved', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Validation error', description: e.message, variant: 'error' }),
  });

  const exportAppRecords = async (app: CustomAppRow) => {
    try {
      await apiDownload(`/app-builder/apps/${app.id}/export`, `${app.slug}-records.csv`);
      addToast({ title: `${app.name} CSV downloaded`, variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Visual No-Code App Studio</h1>
          <p className="text-sm text-slate-500">Design schema-driven applications, custom fields, and validated records without writing code.</p>
        </div>
        <Button onClick={() => setCreateOpen(true)}>
          <Plus className="h-4 w-4" /> New Custom App
        </Button>
      </div>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        {(res?.data || []).map((app) => (
          <Card key={app.id} className="p-5 space-y-3 text-xs">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div>
                <p className="text-sm font-semibold text-slate-900">{app.name}</p>
                <p className="text-slate-500">/{app.slug} · v{app.version} · {app.records.length} records</p>
              </div>
              <div className="flex items-center gap-2">
                <Button size="sm" variant="outline" onClick={() => exportAppRecords(app)}>
                  <Download className="h-3.5 w-3.5" /> Export CSV
                </Button>
                <Button size="sm" variant="outline" onClick={() => { setActiveApp(app); setFormData({}); }}>
                  + Add Record
                </Button>
              </div>
            </div>
            <div className="flex flex-wrap gap-1.5">
              {app.fields_schema.map((f) => (
                <Badge key={f.name} variant="info">{f.label} ({f.type})</Badge>
              ))}
            </div>
            {app.records.length > 0 && (
              <div className="divide-y divide-slate-100 rounded-lg border border-slate-200 bg-slate-50 p-2">
                {app.records.map((r) => (
                  <div key={r.id} className="py-1.5 font-mono text-[11px] text-slate-700">
                    {JSON.stringify(r.data)}
                  </div>
                ))}
              </div>
            )}
          </Card>
        ))}
      </div>

      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent title="Create Custom No-Code App">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="ab-name">Application Name</Label>
              <Input id="ab-name" value={appName} onChange={(e) => setAppName(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="ab-field">Primary Field Label</Label>
              <Input id="ab-field" value={fieldLabel} onChange={(e) => setFieldLabel(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setCreateOpen(false)}>Cancel</Button>
              <Button loading={createAppMutation.isPending} onClick={() => createAppMutation.mutate()}>Publish App</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!activeApp} onOpenChange={(o) => !o && setActiveApp(null)}>
        <DialogContent title={`Add Record — ${activeApp?.name || ''}`}>
          {activeApp && (
            <div className="space-y-3">
              {activeApp.fields_schema.map((f) => (
                <div key={f.name} className="space-y-1">
                  <Label htmlFor={`rec-${f.name}`}>{f.label}{f.required ? ' *' : ''}</Label>
                  <Input
                    id={`rec-${f.name}`}
                    type={f.type === 'integer' || f.type === 'decimal' ? 'number' : f.type === 'date' ? 'date' : 'text'}
                    value={formData[f.name] || ''}
                    onChange={(e) => setFormData({ ...formData, [f.name]: e.target.value })}
                  />
                </div>
              ))}
              <div className="flex justify-end gap-2 pt-2">
                <Button variant="outline" onClick={() => setActiveApp(null)}>Cancel</Button>
                <Button loading={addRecordMutation.isPending} onClick={() => addRecordMutation.mutate()}>Save Record</Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
