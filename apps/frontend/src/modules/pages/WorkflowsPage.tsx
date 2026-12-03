import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, Play, Plus, RotateCcw, Sparkles } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface WorkflowRow {
  id: string;
  name: string;
  trigger_event: string;
  version: number;
  is_published: boolean;
  nodes: Array<{ id: string; type: string; label: string }>;
  executions: Array<{ id: string; is_dry_run: boolean; status: string }>;
}

export function WorkflowsPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [nlPrompt, setNlPrompt] = useState('When a new employee joins, notify HR and create onboarding task');
  const [manualOpen, setManualOpen] = useState(false);
  const [wfName, setWfName] = useState('');
  const [triggerEvent, setTriggerEvent] = useState('invoice.posted');
  const [condField, setCondField] = useState('grand_total');
  const [condOp, setCondOp] = useState<'eq' | 'neq' | 'gt' | 'lt' | 'contains'>('gt');
  const [condValue, setCondValue] = useState('100');
  const [actionType, setActionType] = useState<'send_notification' | 'create_task' | 'http_webhook'>('send_notification');
  const [actionTarget, setActionTarget] = useState('High-value transaction alert');

  const { data: res } = useQuery({
    queryKey: ['workflows'],
    queryFn: () => apiRequest<WorkflowRow[]>('/workflows'),
  });

  const generateMutation = useMutation({
    mutationFn: async () => {
      const draft = await apiRequest<{ name: string; trigger_event: string; nodes: unknown[] }>('/ai/draft-workflow', {
        method: 'POST',
        body: JSON.stringify({ description: nlPrompt }),
      });
      return apiRequest('/workflows', { method: 'POST', body: JSON.stringify(draft.data) });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['workflows'] });
      addToast({ title: 'AI generated workflow draft', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const actionMutation = useMutation({
    mutationFn: ({ id, path, body }: { id: string; path: string; body?: unknown }) =>
      apiRequest(`/workflows/${id}/${path}`, { method: 'POST', body: body ? JSON.stringify(body) : undefined }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['workflows'] });
      addToast({ title: 'Workflow updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const createManualMutation = useMutation({
    mutationFn: () => {
      const nodes: Array<Record<string, unknown>> = [];
      if (condField.trim()) {
        nodes.push({
          id: 'c1',
          type: 'condition',
          label: `If ${condField} ${condOp} ${condValue}`,
          config: { field: condField.trim(), operator: condOp, value: condValue },
        });
      }
      nodes.push({
        id: 'a1',
        type: actionType,
        label: actionType === 'http_webhook' ? `POST ${actionTarget}` : actionTarget,
        config:
          actionType === 'http_webhook'
            ? { url: actionTarget }
            : actionType === 'create_task'
              ? { title: actionTarget }
              : { title: wfName || 'Workflow Alert', body: actionTarget },
      });

      return apiRequest('/workflows', {
        method: 'POST',
        body: JSON.stringify({
          name: wfName,
          trigger_event: triggerEvent,
          nodes,
        }),
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['workflows'] });
      setManualOpen(false);
      setWfName('');
      addToast({ title: 'Manual workflow created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Create failed', description: e.message, variant: 'error' }),
  });

  const exportExecutions = async (wf: WorkflowRow) => {
    try {
      await apiDownload(`/workflows/${wf.id}/executions/export`, 'workflow-executions.csv');
      addToast({ title: `${wf.name} execution logs CSV downloaded`, variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Workflow Automation Engine</h1>
          <p className="text-sm text-slate-500">Node-based triggers & actions with AI drafting, dry-run validation, and idempotency protection.</p>
        </div>
        <Button variant="outline" onClick={() => setManualOpen(true)}>
          <Plus className="h-4 w-4" /> Manual Workflow Builder
        </Button>
      </div>

      <Card className="p-4 flex flex-wrap items-end gap-3">
        <div className="flex-1 space-y-1">
          <Label htmlFor="wf-nl">Describe a Workflow in Natural Language</Label>
          <Input id="wf-nl" value={nlPrompt} onChange={(e) => setNlPrompt(e.target.value)} />
        </div>
        <Button loading={generateMutation.isPending} onClick={() => generateMutation.mutate()}>
          <Sparkles className="h-3.5 w-3.5" /> Generate Node Draft
        </Button>
      </Card>

      <div className="space-y-4">
        {(res?.data || []).map((wf) => (
          <Card key={wf.id} className="p-5 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div>
                <div className="flex items-center gap-2">
                  <span className="text-sm font-semibold text-slate-900">{wf.name}</span>
                  <Badge variant={wf.is_published ? 'success' : 'warning'}>{wf.is_published ? 'Published' : 'Draft'}</Badge>
                  <Badge>v{wf.version}</Badge>
                </div>
                <p className="text-xs text-slate-500">Trigger: <code>{wf.trigger_event}</code> · {wf.executions.length} runs</p>
              </div>
              <div className="flex flex-wrap gap-2">
                <Button size="sm" variant="outline" onClick={() => exportExecutions(wf)}>
                  <Download className="h-3.5 w-3.5" /> Export Runs CSV
                </Button>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={() => actionMutation.mutate({ id: wf.id, path: 'execute', body: { dry_run: true, payload: { status: 'active' } } })}
                >
                  Dry Run
                </Button>
                {!wf.is_published ? (
                  <Button size="sm" onClick={() => actionMutation.mutate({ id: wf.id, path: 'publish' })}>
                    <CheckCircle2 className="h-3.5 w-3.5" /> Publish
                  </Button>
                ) : (
                  <>
                    <Button size="sm" variant="outline" onClick={() => actionMutation.mutate({ id: wf.id, path: 'unpublish' })}>
                      <RotateCcw className="h-3.5 w-3.5" /> Unpublish
                    </Button>
                    <Button
                      size="sm"
                      onClick={() => actionMutation.mutate({ id: wf.id, path: 'execute', body: { payload: { status: 'active' } } })}
                    >
                      <Play className="h-3.5 w-3.5" /> Run Now
                    </Button>
                  </>
                )}
              </div>
            </div>

            <div className="flex flex-wrap items-center gap-2 text-xs">
              {wf.nodes.map((n, idx) => (
                <div key={n.id} className="flex items-center gap-2">
                  <span className="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 font-medium text-slate-800">
                    {idx + 1}. {n.label} <span className="text-slate-400">({n.type})</span>
                  </span>
                  {idx < wf.nodes.length - 1 && <span className="text-slate-400">→</span>}
                </div>
              ))}
            </div>
          </Card>
        ))}
      </div>

      <Dialog open={manualOpen} onOpenChange={setManualOpen}>
        <DialogContent title="Build Automated Workflow" className="max-w-lg">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="mw-name">Workflow Name</Label>
              <Input id="mw-name" value={wfName} onChange={(e) => setWfName(e.target.value)} placeholder="Notify CFO on High-Value Invoice" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="mw-trig">Domain Event Trigger</Label>
              <select
                id="mw-trig"
                value={triggerEvent}
                onChange={(e) => setTriggerEvent(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                <option value="manual">manual</option>
                <option value="invoice.posted">invoice.posted</option>
                <option value="sales.order.confirmed">sales.order.confirmed</option>
                <option value="crm.lead.created">crm.lead.created</option>
                <option value="expense.posted">expense.posted</option>
                <option value="employee.hired">employee.hired</option>
              </select>
            </div>
            <div className="grid grid-cols-3 gap-2">
              <div className="space-y-1">
                <Label htmlFor="mw-cf">Condition Field</Label>
                <Input id="mw-cf" value={condField} onChange={(e) => setCondField(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="mw-op">Operator</Label>
                <select
                  id="mw-op"
                  value={condOp}
                  onChange={(e) => setCondOp(e.target.value as typeof condOp)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2 text-sm"
                >
                  <option value="eq">Equals</option>
                  <option value="neq">Not Equals</option>
                  <option value="gt">Greater Than</option>
                  <option value="lt">Less Than</option>
                  <option value="contains">Contains</option>
                </select>
              </div>
              <div className="space-y-1">
                <Label htmlFor="mw-cv">Value</Label>
                <Input id="mw-cv" value={condValue} onChange={(e) => setCondValue(e.target.value)} />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="mw-act">Action Type</Label>
                <select
                  id="mw-act"
                  value={actionType}
                  onChange={(e) => setActionType(e.target.value as typeof actionType)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2 text-sm"
                >
                  <option value="send_notification">Send Notification</option>
                  <option value="create_task">Create Project Task</option>
                  <option value="http_webhook">HTTP Webhook POST</option>
                </select>
              </div>
              <div className="space-y-1">
                <Label htmlFor="mw-tgt">{actionType === 'http_webhook' ? 'Target URL' : 'Title / Message'}</Label>
                <Input id="mw-tgt" value={actionTarget} onChange={(e) => setActionTarget(e.target.value)} />
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setManualOpen(false)}>Cancel</Button>
              <Button disabled={!wfName.trim()} loading={createManualMutation.isPending} onClick={() => createManualMutation.mutate()}>
                Save Draft Workflow
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
