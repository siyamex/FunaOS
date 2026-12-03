import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Pencil, Plus, Trash2 } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface SchemaField {
  name: string;
  label: string;
  type: 'text' | 'integer' | 'decimal' | 'boolean' | 'date' | 'selection';
  required?: boolean;
}

interface CustomAppRow {
  id: string;
  slug: string;
  name: string;
  description: string | null;
  default_view?: 'list' | 'kanban';
  version: number;
  fields_schema: SchemaField[];
  records: Array<{ id: string; data: Record<string, unknown> }>;
}

export function AppBuilderPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [createOpen, setCreateOpen] = useState(false);
  const [appName, setAppName] = useState('Equipment Registry');
  const [defaultView, setDefaultView] = useState<'list' | 'kanban'>('list');
  const [schemaFields, setSchemaFields] = useState<SchemaField[]>([
    { name: 'primary_field', label: 'Serial Number', type: 'text', required: true },
    { name: 'notes', label: 'Notes', type: 'text', required: false },
  ]);

  const [activeApp, setActiveApp] = useState<CustomAppRow | null>(null);
  const [editingRecordId, setEditingRecordId] = useState<string | null>(null);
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
          default_view: defaultView,
          fields_schema: schemaFields.map((f, idx) => ({
            name: (f.name || `field_${idx + 1}`).toLowerCase().replace(/[^a-z0-9_]/g, '_'),
            label: f.label || `Field ${idx + 1}`,
            type: f.type,
            required: Boolean(f.required),
          })),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['app-builder'] });
      setCreateOpen(false);
      addToast({ title: 'No-code application published', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const saveRecordMutation = useMutation({
    mutationFn: () =>
      editingRecordId
        ? apiRequest(`/app-builder/apps/${activeApp?.id}/records/${editingRecordId}`, {
            method: 'PATCH',
            body: JSON.stringify({ data: formData }),
          })
        : apiRequest(`/app-builder/apps/${activeApp?.id}/records`, {
            method: 'POST',
            body: JSON.stringify({ data: formData }),
          }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['app-builder'] });
      setActiveApp(null);
      setEditingRecordId(null);
      setFormData({});
      addToast({ title: 'Record saved', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Validation error', description: e.message, variant: 'error' }),
  });

  const deleteRecordMutation = useMutation({
    mutationFn: ({ appId, recordId }: { appId: string; recordId: string }) =>
      apiRequest(`/app-builder/apps/${appId}/records/${recordId}`, { method: 'DELETE' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['app-builder'] });
      addToast({ title: 'Record deleted', variant: 'success' });
    },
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
                <Button size="sm" variant="outline" onClick={() => { setActiveApp(app); setEditingRecordId(null); setFormData({}); }}>
                  + Add Record
                </Button>
              </div>
            </div>
            <div className="flex flex-wrap gap-1.5">
              <Badge variant="neutral">{app.default_view || 'list'} view</Badge>
              {app.fields_schema.map((f) => (
                <Badge key={f.name} variant="info">{f.label} ({f.type})</Badge>
              ))}
            </div>
            {app.records.length > 0 && (
              <div className="overflow-x-auto rounded-lg border border-slate-200">
                <table className="w-full text-left text-[11px]">
                  <thead className="bg-slate-50 text-slate-500 border-b border-slate-200">
                    <tr>
                      {app.fields_schema.map((f) => (
                        <th key={f.name} className="px-2.5 py-1.5 font-semibold">{f.label}</th>
                      ))}
                      <th className="px-2.5 py-1.5 text-right">Actions</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {app.records.map((r) => (
                      <tr key={r.id}>
                        {app.fields_schema.map((f) => (
                          <td key={f.name} className="px-2.5 py-1.5 text-slate-700">
                            {String(r.data?.[f.name] ?? '—')}
                          </td>
                        ))}
                        <td className="px-2.5 py-1.5 text-right space-x-1">
                          <button
                            type="button"
                            className="inline-flex items-center text-indigo-600 hover:underline"
                            onClick={() => {
                              setActiveApp(app);
                              setEditingRecordId(r.id);
                              const mapped: Record<string, string> = {};
                              app.fields_schema.forEach((f) => { mapped[f.name] = String(r.data?.[f.name] ?? ''); });
                              setFormData(mapped);
                            }}
                          >
                            <Pencil className="h-3 w-3" />
                          </button>
                          <button
                            type="button"
                            className="inline-flex items-center text-rose-600 hover:underline"
                            onClick={() => deleteRecordMutation.mutate({ appId: app.id, recordId: r.id })}
                          >
                            <Trash2 className="h-3 w-3" />
                          </button>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>
        ))}
      </div>

      <Dialog open={createOpen} onOpenChange={setCreateOpen}>
        <DialogContent title="Create Custom No-Code App" className="max-w-lg">
          <div className="space-y-3">
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1">
                <Label htmlFor="ab-name">Application Name</Label>
                <Input id="ab-name" value={appName} onChange={(e) => setAppName(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="ab-view">Default Layout</Label>
                <select
                  id="ab-view"
                  value={defaultView}
                  onChange={(e) => setDefaultView(e.target.value as 'list' | 'kanban')}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="list">Table List</option>
                  <option value="kanban">Kanban Board</option>
                </select>
              </div>
            </div>
            <div className="space-y-2">
              <div className="flex items-center justify-between">
                <Label>Fields Schema</Label>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() =>
                    setSchemaFields([
                      ...schemaFields,
                      { name: `field_${schemaFields.length + 1}`, label: `Field ${schemaFields.length + 1}`, type: 'text', required: false },
                    ])
                  }
                >
                  <Plus className="h-3 w-3" /> Add Field
                </Button>
              </div>
              <div className="space-y-2 max-h-48 overflow-y-auto">
                {schemaFields.map((fld, idx) => (
                  <div key={idx} className="grid grid-cols-12 items-center gap-2 text-xs">
                    <Input
                      className="col-span-5"
                      aria-label={idx === 0 ? 'Primary Field Label' : `Field ${idx + 1} Label`}
                      value={fld.label}
                      onChange={(e) => {
                        const copy = [...schemaFields];
                        copy[idx] = {
                          ...copy[idx],
                          label: e.target.value,
                          name: idx === 0 ? 'primary_field' : e.target.value.toLowerCase().replace(/[^a-z0-9]/g, '_') || `field_${idx + 1}`,
                        };
                        setSchemaFields(copy);
                      }}
                    />
                    <select
                      value={fld.type}
                      onChange={(e) => {
                        const copy = [...schemaFields];
                        copy[idx] = { ...copy[idx], type: e.target.value as SchemaField['type'] };
                        setSchemaFields(copy);
                      }}
                      className="col-span-4 h-9 rounded-lg border border-slate-200 bg-white px-2"
                    >
                      <option value="text">Text</option>
                      <option value="integer">Integer</option>
                      <option value="decimal">Decimal</option>
                      <option value="boolean">Boolean</option>
                      <option value="date">Date</option>
                      <option value="selection">Selection</option>
                    </select>
                    <label className="col-span-2 flex items-center gap-1">
                      <input
                        type="checkbox"
                        checked={Boolean(fld.required)}
                        onChange={(e) => {
                          const copy = [...schemaFields];
                          copy[idx] = { ...copy[idx], required: e.target.checked };
                          setSchemaFields(copy);
                        }}
                      />
                      Req
                    </label>
                    {schemaFields.length > 1 && (
                      <button
                        type="button"
                        onClick={() => setSchemaFields(schemaFields.filter((_, j) => j !== idx))}
                        className="col-span-1 text-rose-600"
                      >
                        ×
                      </button>
                    )}
                  </div>
                ))}
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setCreateOpen(false)}>Cancel</Button>
              <Button loading={createAppMutation.isPending} onClick={() => createAppMutation.mutate()}>Publish App</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!activeApp} onOpenChange={(o) => { if (!o) { setActiveApp(null); setEditingRecordId(null); } }}>
        <DialogContent title={`${editingRecordId ? 'Edit' : 'Add'} Record — ${activeApp?.name || ''}`}>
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
                <Button variant="outline" onClick={() => { setActiveApp(null); setEditingRecordId(null); }}>Cancel</Button>
                <Button loading={saveRecordMutation.isPending} onClick={() => saveRecordMutation.mutate()}>Save Record</Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
