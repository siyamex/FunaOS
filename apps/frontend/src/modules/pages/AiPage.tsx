import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Plus } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiRequest } from '@/lib/api';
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

  const { data: res } = useQuery({
    queryKey: ['ai-overview'],
    queryFn: () => apiRequest<AiOverview>('/ai/overview'),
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
          <div className="pt-2 space-y-1 text-xs">
            {(d?.providers || []).map((p) => (
              <div key={p.id} className="flex justify-between">
                <span>{p.provider} · {p.model_name}</span>
                {p.is_default && <Badge variant="success">Default</Badge>}
              </div>
            ))}
          </div>
        </Card>

        <Card className="p-5 lg:col-span-2">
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
        </Card>
      </div>

      <Card className="p-5">
        <h2 className="mb-3 text-sm font-semibold text-slate-900">AI Execution & Approval Audit Log</h2>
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
                  <Button size="sm" onClick={() => approveMutation.mutate(log.id)}>
                    <CheckCircle2 className="h-3.5 w-3.5" /> Approve
                  </Button>
                )}
              </div>
            </div>
          ))}
        </div>
      </Card>
    </div>
  );
}
