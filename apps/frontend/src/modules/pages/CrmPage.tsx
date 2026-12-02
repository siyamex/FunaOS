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

interface CrmStage {
  id: string;
  name: string;
  probability: number;
  is_won: boolean;
  is_lost: boolean;
}

interface CrmLead {
  id: string;
  stage_id: string;
  title: string;
  expected_revenue: string;
  probability: number;
  score: number;
  status: string;
  contact?: { name: string } | null;
}

export function CrmPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [open, setOpen] = useState(false);
  const [title, setTitle] = useState('');
  const [revenue, setRevenue] = useState('5000');

  const { data: res } = useQuery({
    queryKey: ['crm-board'],
    queryFn: () =>
      apiRequest<{
        pipeline: { name: string; stages: CrmStage[] };
        leads: CrmLead[];
        forecast?: {
          open_value: string;
          weighted_forecast: string;
          won_value: string;
          open_count: number;
          won_count: number;
          lost_count: number;
        };
      }>('/crm/board'),
  });

  const exportPipeline = async () => {
    try {
      await apiDownload('/crm/export', 'crm-pipeline.csv');
      addToast({ title: 'CRM pipeline CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/crm/leads', {
        method: 'POST',
        body: JSON.stringify({ title, expected_revenue: Number(revenue) }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['crm-board'] });
      setOpen(false);
      setTitle('');
      addToast({ title: 'Opportunity created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const moveMutation = useMutation({
    mutationFn: ({ id, stageId }: { id: string; stageId: string }) =>
      apiRequest(`/crm/leads/${id}/stage`, { method: 'POST', body: JSON.stringify({ stage_id: stageId }) }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['crm-board'] }),
  });

  const convertQuoteMutation = useMutation({
    mutationFn: (id: string) =>
      apiRequest<{ order_number: string }>(`/crm/leads/${id}/convert-quote`, {
        method: 'POST',
        body: JSON.stringify({}),
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['crm-board'] });
      await queryClient.invalidateQueries({ queryKey: ['sales-orders'] });
      addToast({ title: `Draft quotation ${resp.data.order_number} created`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Conversion failed', description: e.message, variant: 'error' }),
  });

  const stages = res?.data.pipeline.stages || [];
  const leads = res?.data.leads || [];
  const forecast = res?.data.forecast;

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">CRM Sales Pipeline</h1>
          <p className="text-sm text-slate-500">{res?.data.pipeline.name || 'Kanban Opportunity Board'}</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={exportPipeline}>
            <Download className="h-4 w-4" /> Export Pipeline CSV
          </Button>
          <Button onClick={() => setOpen(true)}>
            <Plus className="h-4 w-4" /> New Opportunity
          </Button>
        </div>
      </div>

      {forecast && (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3 text-xs">
          <Card className="p-3.5">
            <p className="text-slate-500">Open Pipeline ({forecast.open_count})</p>
            <p className="mt-1 font-mono text-base font-bold text-slate-900">${forecast.open_value}</p>
          </Card>
          <Card className="p-3.5">
            <p className="text-slate-500">Weighted Forecast</p>
            <p className="mt-1 font-mono text-base font-bold text-indigo-700">${forecast.weighted_forecast}</p>
          </Card>
          <Card className="p-3.5">
            <p className="text-slate-500">Closed Won ({forecast.won_count})</p>
            <p className="mt-1 font-mono text-base font-bold text-emerald-700">${forecast.won_value}</p>
          </Card>
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 md:grid-cols-3 lg:grid-cols-5">
        {stages.map((stage) => {
          const stageLeads = leads.filter((l) => l.stage_id === stage.id);
          return (
            <div key={stage.id} className="rounded-xl border border-slate-200 bg-slate-100/70 p-3 space-y-2.5">
              <div className="flex items-center justify-between">
                <span className="text-xs font-semibold text-slate-800">{stage.name}</span>
                <Badge variant={stage.is_won ? 'success' : stage.is_lost ? 'danger' : 'neutral'}>
                  {stageLeads.length}
                </Badge>
              </div>
              <div className="space-y-2">
                {stageLeads.map((lead) => (
                  <Card key={lead.id} className="p-3 space-y-2">
                    <p className="text-xs font-semibold text-slate-900">{lead.title}</p>
                    <div className="flex items-center justify-between text-[11px] text-slate-500">
                      <span>${Number(lead.expected_revenue).toLocaleString()}</span>
                      <span>Score {lead.score}</span>
                    </div>
                    <select
                      value={lead.stage_id}
                      onChange={(e) => moveMutation.mutate({ id: lead.id, stageId: e.target.value })}
                      className="h-7 w-full rounded border border-slate-200 bg-slate-50 px-1.5 text-[11px]"
                    >
                      {stages.map((s) => (
                        <option key={s.id} value={s.id}>Move to: {s.name}</option>
                      ))}
                    </select>
                    <Button
                      size="sm"
                      variant="outline"
                      className="w-full"
                      loading={convertQuoteMutation.isPending}
                      onClick={() => convertQuoteMutation.mutate(lead.id)}
                    >
                      Convert to Quote
                    </Button>
                  </Card>
                ))}
              </div>
            </div>
          );
        })}
      </div>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="New CRM Opportunity">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="crm-title">Opportunity Title</Label>
              <Input id="crm-title" value={title} onChange={(e) => setTitle(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="crm-rev">Expected Revenue</Label>
              <Input id="crm-rev" type="number" value={revenue} onChange={(e) => setRevenue(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button loading={createMutation.isPending} onClick={() => createMutation.mutate()}>Create</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
