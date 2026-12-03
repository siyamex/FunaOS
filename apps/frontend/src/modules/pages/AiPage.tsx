import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, Plus, Send, Wifi, XCircle } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface AiOverview {
  providers: Array<{ id: string; provider: string; model_name: string; is_default: boolean }>;
  tools: Record<string, { risk_tier: string; required_permission: string; description: string }>;
  logs: Array<{ id: string; prompt: string; tool_name: string; risk_tier: string; status: string }>;
}

export function AiPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [provider, setProvider] = useState<'gemini' | 'openai' | 'anthropic' | 'openai_compatible'>('gemini');
  const [modelName, setModelName] = useState('gemini-2.5-pro');
  const [apiKey, setApiKey] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [testPrompt, setTestPrompt] = useState('');
  const [lastAiReply, setLastAiReply] = useState<string | null>(null);

  const { data: res } = useQuery({
    queryKey: ['ai-overview', statusFilter],
    queryFn: () => apiRequest<AiOverview>(statusFilter ? `/ai/overview?status=${encodeURIComponent(statusFilter)}` : '/ai/overview'),
  });

  const saveProviderMutation = useMutation({
    mutationFn: () =>
      apiRequest('/ai/providers', {
        method: 'POST',
        body: JSON.stringify({ provider, model_name: modelName, api_key: apiKey || null, is_default: true }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['ai-overview'] });
      setApiKey('');
      addToast({ title: 'AI Provider configured (secret encrypted)', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const approveMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/ai/actions/${id}/approve`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['ai-overview'] });
      addToast({ title: 'AI action approved & executed', variant: 'success' });
    },
  });

  const rejectMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/ai/actions/${id}/reject`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['ai-overview'] });
      addToast({ title: 'AI action rejected', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Reject failed', description: e.message, variant: 'error' }),
  });

  const promptMutation = useMutation({
    mutationFn: () =>
      apiRequest<{ tool_name: string; status: string; result_payload?: Record<string, unknown> }>('/ai/prompt', {
        method: 'POST',
        body: JSON.stringify({ prompt: testPrompt }),
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['ai-overview'] });
      setTestPrompt('');
      const payload = resp.data.result_payload ? JSON.stringify(resp.data.result_payload, null, 2) : resp.data.status;
      setLastAiReply(`[${resp.data.tool_name} · ${resp.data.status}]\n${payload}`);
      addToast({ title: `AI planned: ${resp.data.tool_name}`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'AI prompt failed', description: e.message, variant: 'error' }),
  });

  const testProviderMutation = useMutation({
    mutationFn: (id: string) =>
      apiRequest<{ reachable: boolean; sample_reply?: string | null }>(`/ai/providers/${id}/test`, { method: 'POST' }),
    onSuccess: (resp) => {
      addToast({
        title: resp.data.reachable ? 'Provider reachable' : 'Provider unreachable / missing key',
        description: resp.data.sample_reply || undefined,
        variant: resp.data.reachable ? 'success' : 'error',
      });
    },
    onError: (e: Error) => addToast({ title: 'Test failed', description: e.message, variant: 'error' }),
  });

  const exportLogsCsv = async () => {
    try {
      const qs = statusFilter ? `?status=${encodeURIComponent(statusFilter)}` : '';
      await apiDownload(`/ai/logs/export${qs}`, 'ai-action-logs.csv');
      addToast({ title: 'AI audit logs CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const d = res?.data;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold tracking-tight text-slate-900">AI Orchestrator & Risk-Tiered Tools</h1>
        <p className="text-sm text-slate-500">Configure LLM providers, inspect permissioned tools, and approve write/financial AI actions.</p>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Card className="p-5 space-y-3">
          <h2 className="text-sm font-semibold text-slate-900">Configure Provider</h2>
          <div className="space-y-1">
            <Label htmlFor="ai-prov">Provider</Label>
            <select
              id="ai-prov"
              value={provider}
              onChange={(e) => setProvider(e.target.value as typeof provider)}
              className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
            >
              <option value="gemini">Google Gemini</option>
              <option value="openai">OpenAI</option>
              <option value="anthropic">Anthropic</option>
              <option value="openai_compatible">Self-Hosted / OpenAI-Compatible</option>
            </select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="ai-model">Model</Label>
            <Input id="ai-model" value={modelName} onChange={(e) => setModelName(e.target.value)} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="ai-key">API Key (Encrypted at Rest)</Label>
            <Input id="ai-key" type="password" value={apiKey} onChange={(e) => setApiKey(e.target.value)} placeholder="Optional for local tool planner" />
          </div>
          <Button className="w-full" loading={saveProviderMutation.isPending} onClick={() => saveProviderMutation.mutate()}>
            <Plus className="h-3.5 w-3.5" /> Save Provider
          </Button>
          <div className="pt-2 space-y-1.5 text-xs">
            {(d?.providers || []).map((p) => (
              <div key={p.id} className="flex items-center justify-between gap-2">
                <span>{p.provider} · {p.model_name}</span>
                <div className="flex items-center gap-1.5">
                  {p.is_default && <Badge variant="success">Default</Badge>}
                  <Button size="sm" variant="outline" loading={testProviderMutation.isPending} onClick={() => testProviderMutation.mutate(p.id)}>
                    <Wifi className="h-3 w-3" /> Test
                  </Button>
                </div>
              </div>
            ))}
          </div>
        </Card>

        <Card className="p-5 lg:col-span-2 space-y-4">
          <div className="space-y-2 rounded-lg border border-indigo-100 bg-indigo-50/40 p-3">
            <Label htmlFor="ai-prompt-box">Run AI Tool / Draft Action Prompt</Label>
            <div className="flex gap-2">
              <Input
                id="ai-prompt-box"
                value={testPrompt}
                onChange={(e) => setTestPrompt(e.target.value)}
                placeholder='e.g. "Draft customer invoice for Acme for 450" or "Show overdue invoices"'
              />
              <Button disabled={!testPrompt.trim()} loading={promptMutation.isPending} onClick={() => promptMutation.mutate()}>
                <Send className="h-3.5 w-3.5" /> Run
              </Button>
            </div>
            {lastAiReply && (
              <pre className="max-h-32 overflow-auto rounded bg-white p-2 font-mono text-[11px] text-slate-700 border border-slate-200">
                {lastAiReply}
              </pre>
            )}
          </div>
          <div>
            <h2 className="mb-3 text-sm font-semibold text-slate-900">Approved Tool Registry</h2>
            <div className="divide-y divide-slate-100 text-xs">
              {Object.entries(d?.tools || {}).map(([name, info]) => (
                <div key={name} className="flex items-center justify-between py-2.5">
                  <div>
                    <p className="font-mono font-semibold text-slate-900">{name}</p>
                    <p className="text-slate-500">{info.description} (Requires: <code>{info.required_permission}</code>)</p>
                  </div>
                  <Badge variant={info.risk_tier === 'read_only' ? 'success' : 'warning'}>{info.risk_tier}</Badge>
                </div>
              ))}
            </div>
          </div>
        </Card>
      </div>

      <Card className="p-5">
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h2 className="text-sm font-semibold text-slate-900">AI Execution & Approval Audit Log</h2>
          <div className="flex flex-wrap items-center gap-2">
            <select
              aria-label="Filter AI log status"
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              className="h-8 rounded-lg border border-slate-200 bg-white px-2 text-xs"
            >
              <option value="">All Statuses</option>
              <option value="executed">Executed</option>
              <option value="preview_pending_approval">Pending Approval</option>
              <option value="rejected">Rejected</option>
            </select>
            <Button size="sm" variant="outline" onClick={exportLogsCsv}>
              <Download className="h-3.5 w-3.5" /> Export AI Logs CSV
            </Button>
          </div>
        </div>
        <div className="divide-y divide-slate-100 text-xs">
          {(d?.logs || []).map((log) => (
            <div key={log.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
              <div>
                <p className="font-medium text-slate-900">{log.prompt}</p>
                <p className="font-mono text-slate-500">{log.tool_name} · {log.risk_tier}</p>
              </div>
              <div className="flex items-center gap-2">
                <Badge variant={log.status === 'executed' ? 'success' : log.status === 'preview_pending_approval' ? 'warning' : 'danger'}>
                  {log.status}
                </Badge>
                {log.status === 'preview_pending_approval' && (
                  <>
                    <Button size="sm" variant="outline" onClick={() => rejectMutation.mutate(log.id)}>
                      <XCircle className="h-3.5 w-3.5" /> Reject
                    </Button>
                    <Button size="sm" onClick={() => approveMutation.mutate(log.id)}>
                      <CheckCircle2 className="h-3.5 w-3.5" /> Approve
                    </Button>
                  </>
                )}
              </div>
            </div>
          ))}
        </div>
      </Card>
    </div>
  );
}
