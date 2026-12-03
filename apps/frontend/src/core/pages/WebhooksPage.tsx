import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, KeyRound, Plus, Trash2, Webhook } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface EndpointRow {
  id: string;
  name: string;
  url: string;
  events: string[];
  is_active: boolean;
  last_status_code?: number | null;
}

interface DeliveryRow {
  id: string;
  event_name: string;
  status_code: number;
  delivered: boolean;
  error_message?: string | null;
  delivered_at?: string | null;
  endpoint?: { name: string; url: string } | null;
}

export function WebhooksPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [name, setName] = useState('');
  const [url, setUrl] = useState('');
  const [eventsText, setEventsText] = useState('invoice.posted,sales.order.confirmed,crm.lead.created');
  const [rotatedSecret, setRotatedSecret] = useState<{ name: string; secret: string } | null>(null);

  const { data: res, isError, error } = useQuery({
    queryKey: ['webhooks'],
    queryFn: () => apiRequest<EndpointRow[]>('/webhooks'),
  });

  const { data: delivRes } = useQuery({
    queryKey: ['webhook-deliveries'],
    queryFn: () => apiRequest<DeliveryRow[]>('/webhooks/deliveries'),
    enabled: !isError,
  });
  const deliveries = Array.isArray(delivRes?.data) ? delivRes.data : [];

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/webhooks', {
        method: 'POST',
        body: JSON.stringify({
          name,
          url,
          events: eventsText.split(',').map((s) => s.trim()).filter(Boolean),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['webhooks'] });
      setName('');
      setUrl('');
      addToast({ title: 'Webhook endpoint added', variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Error', description: err.message, variant: 'error' }),
  });

  const toggleMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/webhooks/${id}/toggle`, { method: 'POST' }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['webhooks'] }),
  });

  const deleteMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/webhooks/${id}`, { method: 'DELETE' }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['webhooks'] }),
  });

  const testPingMutation = useMutation({
    mutationFn: (id: string) =>
      apiRequest<{ status_code: number; delivered: boolean }>(`/webhooks/${id}/test`, { method: 'POST' }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['webhooks'] });
      await queryClient.invalidateQueries({ queryKey: ['webhook-deliveries'] });
      addToast({
        title: `Test ping HTTP ${resp.data.status_code}`,
        variant: resp.data.delivered ? 'success' : 'error',
      });
    },
    onError: (err: Error) => addToast({ title: 'Ping failed', description: err.message, variant: 'error' }),
  });

  const rotateSecretMutation = useMutation({
    mutationFn: (ep: EndpointRow) =>
      apiRequest<{ endpoint: EndpointRow; signing_secret: string }>(`/webhooks/${ep.id}/rotate-secret`, {
        method: 'POST',
      }),
    onSuccess: async (resp, ep) => {
      await queryClient.invalidateQueries({ queryKey: ['webhooks'] });
      setRotatedSecret({ name: ep.name, secret: resp.data.signing_secret });
      addToast({ title: `Signing secret rotated for ${ep.name}`, variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Rotation failed', description: err.message, variant: 'error' }),
  });

  const exportCsv = async () => {
    try {
      await apiDownload('/webhooks/export', 'webhooks.csv');
      addToast({ title: 'Webhooks CSV downloaded', variant: 'success' });
    } catch (err) {
      addToast({ title: 'Export failed', description: (err as Error).message, variant: 'error' });
    }
  };

  if (isError) {
    return (
      <Card className="p-6 text-sm text-slate-600">
        {(error as Error).message || 'Enable the Webhooks module in App Modules to configure outbound webhooks.'}
      </Card>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Outbound Webhooks</h1>
          <p className="text-sm text-slate-500">
            Subscribe external services to FunaOS events with encrypted signing secrets.
          </p>
        </div>
        <Button variant="outline" onClick={exportCsv}>
          <Download className="h-4 w-4" /> Export Webhooks CSV
        </Button>
      </div>

      {rotatedSecret && (
        <Card className="flex flex-wrap items-center justify-between gap-3 border-emerald-200 bg-emerald-50 p-4 text-xs">
          <div>
            <p className="font-semibold text-emerald-900">New signing secret for {rotatedSecret.name} (copy now — shown once)</p>
            <p className="mt-1 font-mono text-emerald-800">{rotatedSecret.secret}</p>
          </div>
          <Button size="sm" variant="outline" onClick={() => setRotatedSecret(null)}>Dismiss</Button>
        </Card>
      )}

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div className="space-y-3 lg:col-span-2">
          {(res?.data || []).length === 0 ? (
            <Card className="p-6 text-center text-xs text-slate-500">No webhook endpoints configured yet.</Card>
          ) : (
            (res?.data || []).map((ep) => (
              <Card key={ep.id} className="p-4 flex items-center justify-between gap-3">
                <div className="min-w-0">
                  <div className="flex items-center gap-2">
                    <Webhook className="h-4 w-4 text-indigo-600" />
                    <p className="text-sm font-semibold text-slate-900">{ep.name}</p>
                    <Badge variant={ep.is_active ? 'success' : 'neutral'}>
                      {ep.is_active ? 'Active' : 'Paused'}
                    </Badge>
                    {ep.last_status_code && (
                      <Badge variant={ep.last_status_code < 300 ? 'info' : 'danger'}>HTTP {ep.last_status_code}</Badge>
                    )}
                  </div>
                  <p className="mt-1 truncate font-mono text-xs text-slate-500">{ep.url}</p>
                  <div className="mt-2 flex flex-wrap gap-1">
                    {ep.events.map((ev) => (
                      <Badge key={ev} variant="info">{ev}</Badge>
                    ))}
                  </div>
                </div>
                <div className="flex flex-wrap gap-1.5">
                  <Button
                    size="sm"
                    variant="secondary"
                    loading={testPingMutation.isPending}
                    onClick={() => testPingMutation.mutate(ep.id)}
                  >
                    Send Test Ping
                  </Button>
                  <Button
                    size="sm"
                    variant="outline"
                    loading={rotateSecretMutation.isPending}
                    onClick={() => rotateSecretMutation.mutate(ep)}
                  >
                    <KeyRound className="h-3.5 w-3.5" /> Rotate Secret
                  </Button>
                  <Button size="sm" variant="outline" onClick={() => toggleMutation.mutate(ep.id)}>
                    {ep.is_active ? 'Pause' : 'Resume'}
                  </Button>
                  <Button size="sm" variant="ghost" className="text-rose-600" onClick={() => deleteMutation.mutate(ep.id)}>
                    <Trash2 className="h-3.5 w-3.5" />
                  </Button>
                </div>
              </Card>
            ))
          )}
        </div>

        <Card className="p-4 space-y-3">
          <h2 className="text-sm font-semibold text-slate-900">New Webhook Subscription</h2>
          <div className="space-y-1">
            <Label htmlFor="wh-name">Name</Label>
            <Input id="wh-name" value={name} onChange={(e) => setName(e.target.value)} placeholder="Data Warehouse Sync" />
          </div>
          <div className="space-y-1">
            <Label htmlFor="wh-url">Endpoint URL</Label>
            <Input id="wh-url" value={url} onChange={(e) => setUrl(e.target.value)} placeholder="https://example.com/webhooks/funa" />
          </div>
          <div className="space-y-1">
            <Label htmlFor="wh-events">Events (comma-separated)</Label>
            <Input id="wh-events" value={eventsText} onChange={(e) => setEventsText(e.target.value)} />
          </div>
          <Button className="w-full" loading={createMutation.isPending} onClick={() => createMutation.mutate()}>
            <Plus className="h-3.5 w-3.5" /> Register Endpoint
          </Button>
        </Card>
      </div>

      {deliveries.length > 0 && (
        <Card className="p-5">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Recent Webhook Delivery Attempts</h2>
          <div className="divide-y divide-slate-100 text-xs">
            {deliveries.map((dlv) => (
              <div key={dlv.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
                <div>
                  <span className="font-mono font-semibold text-slate-900">{dlv.event_name}</span>
                  <span className="ml-2 text-slate-500">→ {dlv.endpoint?.name || dlv.endpoint?.url || 'Endpoint'}</span>
                  {dlv.error_message && <p className="text-[11px] text-rose-600">{dlv.error_message}</p>}
                </div>
                <div className="flex items-center gap-2">
                  <Badge variant={dlv.delivered ? 'success' : 'danger'}>
                    {dlv.status_code ? `HTTP ${dlv.status_code}` : 'Failed'}
                  </Badge>
                  {dlv.delivered_at && <span className="text-slate-400">{new Date(dlv.delivered_at).toLocaleString()}</span>}
                </div>
              </div>
            ))}
          </div>
        </Card>
      )}
    </div>
  );
}
