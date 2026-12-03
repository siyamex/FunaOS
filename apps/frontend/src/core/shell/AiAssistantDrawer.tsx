import { useEffect, useState } from 'react';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Send, X, XCircle } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { AppIcon } from './IconMap';
import { apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface AiLog {
  id: string;
  prompt: string;
  tool_name: string;
  risk_tier: string;
  status: string;
  result_payload: Record<string, unknown> | null;
}

export function AiAssistantDrawer({ open, onClose }: { open: boolean; onClose: () => void }) {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [prompt, setPrompt] = useState('');
  const [history, setHistory] = useState<AiLog[]>([]);

  const askMutation = useMutation({
    mutationFn: (text: string) =>
      apiRequest<AiLog>('/ai/prompt', { method: 'POST', body: JSON.stringify({ prompt: text }) }),
    onSuccess: (res) => {
      setHistory((prev) => [res.data, ...prev]);
      setPrompt('');
    },
    onError: (e: Error) => addToast({ title: 'AI Blocked', description: e.message, variant: 'error' }),
  });

  const approveMutation = useMutation({
    mutationFn: (id: string) => apiRequest<AiLog>(`/ai/actions/${id}/approve`, { method: 'POST' }),
    onSuccess: async (res) => {
      setHistory((prev) => prev.map((h) => (h.id === res.data.id ? res.data : h)));
      await queryClient.invalidateQueries();
      addToast({ title: 'AI action approved & executed', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Approval failed', description: e.message, variant: 'error' }),
  });

  const rejectMutation = useMutation({
    mutationFn: (id: string) => apiRequest<AiLog>(`/ai/actions/${id}/reject`, { method: 'POST' }),
    onSuccess: (res) => {
      setHistory((prev) => prev.map((h) => (h.id === res.data.id ? res.data : h)));
      addToast({ title: 'AI action dismissed', variant: 'default' });
    },
    onError: (e: Error) => addToast({ title: 'Dismissal failed', description: e.message, variant: 'error' }),
  });

  useEffect(() => {
    if (!open) return;
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose();
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [open, onClose]);

  if (!open) return null;

  return (
    <>
      <div
        className="fixed inset-0 z-40 bg-slate-900/15 backdrop-blur-[2px]"
        onClick={onClose}
        aria-hidden="true"
      />
      <div
        role="dialog"
        aria-label="FunaOS AI Assistant"
        className="liquid-glass-elevated fixed inset-y-3 right-3 z-50 flex w-[calc(100%-1.5rem)] max-w-md flex-col rounded-3xl"
      >
        <div className="flex items-center justify-between border-b border-white/60 px-4 py-3.5">
          <div className="flex items-center gap-2.5">
            <AppIcon appKey="ai-assistant" size="xs" />
            <h2 className="text-sm font-semibold text-slate-900">FunaOS AI Assistant</h2>
          </div>
          <button
            type="button"
            aria-label="Close AI Assistant"
            onClick={onClose}
            className="rounded-full bg-white/70 p-1.5 text-slate-500 transition hover:bg-white hover:text-slate-900"
          >
            <X className="h-4 w-4" />
          </button>
        </div>

        <div className="flex-1 space-y-3 overflow-y-auto p-4 text-xs">
          <div className="flex flex-wrap gap-1.5">
            {[
              'Show low stock items',
              'Summarize financial statements',
              'Show overdue invoices',
              'Summarize CRM pipeline',
              'Show restricted grant balances',
              'Create task Review Q4 Audit',
            ].map((preset) => (
            <button
              key={preset}
              type="button"
              onClick={() => askMutation.mutate(preset)}
              className="rounded-full border border-indigo-200 bg-indigo-50/50 px-2.5 py-1 text-[11px] font-medium text-indigo-700 hover:bg-indigo-100"
            >
              {preset}
            </button>
          ))}
        </div>

        {history.map((item) => (
          <div key={item.id} className="rounded-xl border border-slate-200 bg-slate-50/60 p-3 space-y-2">
            <p className="font-semibold text-slate-900">&ldquo;{item.prompt}&rdquo;</p>
            <div className="flex flex-wrap gap-1.5">
              <Badge variant="info">{item.tool_name}</Badge>
              <Badge variant={item.status === 'executed' ? 'success' : item.status === 'preview_pending_approval' ? 'warning' : 'danger'}>
                {item.status.replaceAll('_', ' ')}
              </Badge>
            </div>
            {item.result_payload && (
              <pre className="max-h-40 overflow-auto rounded-lg bg-white p-2 text-[11px] border border-slate-200">
                {JSON.stringify(item.result_payload, null, 2)}
              </pre>
            )}
            {item.status === 'preview_pending_approval' && (
              <div className="flex flex-wrap gap-2">
                <Button size="sm" loading={approveMutation.isPending} onClick={() => approveMutation.mutate(item.id)}>
                  <CheckCircle2 className="h-3.5 w-3.5" /> Confirm & Execute Action
                </Button>
                <Button size="sm" variant="outline" loading={rejectMutation.isPending} onClick={() => rejectMutation.mutate(item.id)}>
                  <XCircle className="h-3.5 w-3.5" /> Dismiss
                </Button>
              </div>
            )}
          </div>
        ))}
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          if (prompt.trim()) askMutation.mutate(prompt.trim());
        }}
        className="flex gap-2 border-t border-slate-200 p-3"
      >
        <Input
          value={prompt}
          onChange={(e) => setPrompt(e.target.value)}
          placeholder="Ask about invoices, stock, financials, or create tasks..."
        />
        <Button type="submit" loading={askMutation.isPending}>
          <Send className="h-3.5 w-3.5" />
        </Button>
      </form>
      </div>
    </>
  );
}
