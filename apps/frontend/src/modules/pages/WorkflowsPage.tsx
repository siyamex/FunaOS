import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, Play, RotateCcw, Sparkles } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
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
      <div>
        <h1 className="text-xl font-bold tracking-tight text-slate-900">Workflow Automation Engine</h1>
        <p className="text-sm text-slate-500">Node-based triggers & actions with AI drafting, dry-run validation, and idempotency protection.</p>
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
    </div>
  );
}
