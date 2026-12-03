import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, MessageSquare, Plus } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useQuickCreateTrigger } from '@/lib/useQuickCreateTrigger';
import { useAppStore } from '@/store/useAppStore';

interface TicketRow {
  id: string;
  ticket_number: string;
  subject: string;
  description: string;
  priority: string;
  stage: string;
  sla_due_at: string;
  sla_breached?: boolean;
  csat_rating: number | null;
  assigned_to_user_id?: string | null;
  assignee?: { id: string; name: string } | null;
  comments: Array<{ id: string; body: string; is_internal: boolean; created_at: string }>;
}

const CANNED_REPLIES = [
  'We have received your request and assigned an engineer to investigate.',
  'Could you share recent reproduction steps or relevant screenshots?',
  'A fix has been deployed to production — please verify on your end.',
];

interface SlaSummary {
  total_tickets: number;
  open_tickets: number;
  resolved_tickets: number;
  sla_breached_count: number;
  sla_compliance_percent: string;
  avg_csat: string | null;
}

export function HelpdeskPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [open, setOpen] = useState(false);
  useQuickCreateTrigger(() => setOpen(true));
  const [subject, setSubject] = useState('');
  const [description, setDescription] = useState('');
  const [priority, setPriority] = useState<'low' | 'medium' | 'high' | 'urgent'>('medium');

  const [activeTicket, setActiveTicket] = useState<TicketRow | null>(null);
  const [commentBody, setCommentBody] = useState('');
  const [isInternal, setIsInternal] = useState(false);
  const [assigneeId, setAssigneeId] = useState('');

  const { data: res } = useQuery({
    queryKey: ['helpdesk-tickets'],
    queryFn: () => apiRequest<TicketRow[]>('/helpdesk/tickets'),
  });

  const { data: slaRes } = useQuery({
    queryKey: ['helpdesk-sla'],
    queryFn: () => apiRequest<SlaSummary>('/helpdesk/sla-summary'),
  });

  const exportTickets = async () => {
    try {
      await apiDownload('/helpdesk/tickets/export', 'helpdesk-tickets.csv');
      addToast({ title: 'Helpdesk tickets CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/helpdesk/tickets', {
        method: 'POST',
        body: JSON.stringify({ subject, description, priority }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['helpdesk-tickets'] });
      setOpen(false);
      setSubject('');
      setDescription('');
      addToast({ title: 'Ticket created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const stageMutation = useMutation({
    mutationFn: ({ id, stage, csat }: { id: string; stage: string; csat?: number }) =>
      apiRequest(`/helpdesk/tickets/${id}/stage`, { method: 'POST', body: JSON.stringify({ stage, csat_rating: csat }) }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['helpdesk-tickets'] });
      await queryClient.invalidateQueries({ queryKey: ['helpdesk-sla'] });
    },
  });

  const assignMutation = useMutation({
    mutationFn: ({ id, userId }: { id: string; userId: string | null }) =>
      apiRequest(`/helpdesk/tickets/${id}/assign`, {
        method: 'PATCH',
        body: JSON.stringify({ assigned_to_user_id: userId }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['helpdesk-tickets'] });
      addToast({ title: 'Ticket assignee updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Assignment failed', description: e.message, variant: 'error' }),
  });

  const commentMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/helpdesk/tickets/${activeTicket?.id}/comments`, {
        method: 'POST',
        body: JSON.stringify({ body: commentBody, is_internal: isInternal }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['helpdesk-tickets'] });
      setCommentBody('');
      addToast({ title: 'Reply added', variant: 'success' });
    },
  });

  const escalateMutation = useMutation({
    mutationFn: (id: string) =>
      apiRequest<{ project: { code: string }; task: { title: string } }>(`/helpdesk/tickets/${id}/escalate`, {
        method: 'POST',
        body: JSON.stringify({}),
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['helpdesk-tickets'] });
      await queryClient.invalidateQueries({ queryKey: ['projects'] });
      addToast({
        title: `Escalated to Project ${resp.data.project.code}`,
        description: resp.data.task.title,
        variant: 'success',
      });
    },
    onError: (e: Error) => addToast({ title: 'Escalation failed', description: e.message, variant: 'error' }),
  });

  const liveActive = activeTicket
    ? (res?.data || []).find((t) => t.id === activeTicket.id) || activeTicket
    : null;
  const sla = slaRes?.data;

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Helpdesk & Support</h1>
          <p className="text-sm text-slate-500">Ticket pipelines, automated SLA deadlines, comments, and CSAT tracking.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={exportTickets}>
            <Download className="h-4 w-4" /> Export Tickets CSV
          </Button>
          <Button onClick={() => setOpen(true)}>
            <Plus className="h-4 w-4" /> New Ticket
          </Button>
        </div>
      </div>

      {sla && typeof sla.sla_compliance_percent === 'string' && (
        <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 text-xs">
          <Card className="p-3.5">
            <p className="text-slate-500">Open Tickets</p>
            <p className="mt-1 font-mono text-base font-bold text-slate-900">{sla.open_tickets}</p>
          </Card>
          <Card className="p-3.5">
            <p className="text-slate-500">SLA Compliance</p>
            <p className="mt-1 font-mono text-base font-bold text-emerald-700">{sla.sla_compliance_percent}%</p>
          </Card>
          <Card className="p-3.5">
            <p className="text-slate-500">SLA Breached</p>
            <p className="mt-1 font-mono text-base font-bold text-rose-700">{sla.sla_breached_count}</p>
          </Card>
          <Card className="p-3.5">
            <p className="text-slate-500">Avg CSAT</p>
            <p className="mt-1 font-mono text-base font-bold text-slate-900">{sla.avg_csat ? `${sla.avg_csat}/5` : 'N/A'}</p>
          </Card>
        </div>
      )}

      <div className="space-y-3">
        {(res?.data || []).map((t) => (
          <Card key={t.id} className="p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
            <div>
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-mono font-bold text-slate-900">{t.ticket_number}</span>
                <Badge variant={t.priority === 'urgent' || t.priority === 'high' ? 'danger' : 'info'}>{t.priority}</Badge>
                <Badge variant={t.stage === 'resolved' ? 'success' : 'neutral'}>{t.stage}</Badge>
                {t.sla_breached && <Badge variant="danger">SLA Breached</Badge>}
                {t.assignee && <Badge variant="info">Agent: {t.assignee.name}</Badge>}
                {t.csat_rating && <Badge variant="success">CSAT {t.csat_rating}/5</Badge>}
              </div>
              <p className="mt-1 font-medium text-slate-800">{t.subject}</p>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              {(t.stage === 'resolved' || t.stage === 'closed') && !t.csat_rating && (
                <div className="flex items-center gap-1 rounded border border-slate-200 px-2 py-0.5">
                  <span className="text-[11px] text-slate-500">CSAT:</span>
                  {[1, 2, 3, 4, 5].map((rating) => (
                    <button
                      key={rating}
                      type="button"
                      onClick={() => stageMutation.mutate({ id: t.id, stage: t.stage, csat: rating })}
                      className="rounded px-1 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-50"
                    >
                      {rating}
                    </button>
                  ))}
                </div>
              )}
              <Button size="sm" variant="outline" onClick={() => { setActiveTicket(t); setAssigneeId(t.assigned_to_user_id || ''); }}>
                <MessageSquare className="h-3.5 w-3.5" /> {t.comments?.length || 0}
              </Button>
              <Button
                size="sm"
                variant="secondary"
                loading={escalateMutation.isPending}
                onClick={() => escalateMutation.mutate(t.id)}
              >
                Escalate to Project
              </Button>
              <select
                value={t.stage}
                onChange={(e) => stageMutation.mutate({ id: t.id, stage: e.target.value })}
                className="h-8 rounded-lg border border-slate-200 bg-white px-2 text-xs"
              >
                <option value="new">New</option>
                <option value="in_progress">In Progress</option>
                <option value="waiting_customer">Waiting Customer</option>
                <option value="resolved">Resolved</option>
                <option value="closed">Closed</option>
              </select>
            </div>
          </Card>
        ))}
      </div>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Open Support Ticket">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="tkt-sub">Subject</Label>
              <Input id="tkt-sub" value={subject} onChange={(e) => setSubject(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="tkt-pri">Priority</Label>
              <select
                id="tkt-pri"
                value={priority}
                onChange={(e) => setPriority(e.target.value as typeof priority)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                <option value="low">Low (48h SLA)</option>
                <option value="medium">Medium (24h SLA)</option>
                <option value="high">High (12h SLA)</option>
                <option value="urgent">Urgent (4h SLA)</option>
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="tkt-desc">Description</Label>
              <Input id="tkt-desc" value={description} onChange={(e) => setDescription(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button loading={createMutation.isPending} onClick={() => createMutation.mutate()}>Create Ticket</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!liveActive} onOpenChange={(o) => !o && setActiveTicket(null)}>
        <DialogContent title={`${liveActive?.ticket_number || ''} — ${liveActive?.subject || ''}`} className="max-w-lg">
          {liveActive && (
            <div className="space-y-3 text-xs">
              <p className="rounded-lg bg-slate-50 p-3 text-slate-700">{liveActive.description}</p>
              <div className="flex items-center gap-2 rounded-lg border border-slate-200 p-2">
                <Label htmlFor="tkt-assign" className="shrink-0">Assign Agent User ID</Label>
                <Input
                  id="tkt-assign"
                  value={assigneeId}
                  onChange={(e) => setAssigneeId(e.target.value)}
                  placeholder="User UUID (blank to unassign)"
                  className="h-7 text-xs"
                />
                <Button
                  size="sm"
                  variant="outline"
                  loading={assignMutation.isPending}
                  onClick={() => assignMutation.mutate({ id: liveActive.id, userId: assigneeId.trim() || null })}
                >
                  Assign
                </Button>
              </div>
              <div className="max-h-44 space-y-2 overflow-y-auto">
                {(liveActive.comments || []).map((c) => (
                  <div key={c.id} className={`rounded-lg border p-2.5 ${c.is_internal ? 'border-amber-200 bg-amber-50/50' : 'border-slate-200 bg-white'}`}>
                    {c.is_internal && <Badge variant="warning" className="mb-1">Internal Note</Badge>}
                    <p className="text-slate-800">{c.body}</p>
                  </div>
                ))}
              </div>
              <div className="space-y-2 border-t border-slate-100 pt-2">
                <div className="flex items-center gap-2">
                  <select
                    aria-label="Canned Reply Snippet"
                    value=""
                    onChange={(e) => { if (e.target.value) setCommentBody(e.target.value); }}
                    className="h-8 w-full rounded-lg border border-slate-200 bg-white px-2 text-xs text-slate-600"
                  >
                    <option value="">Insert canned reply snippet...</option>
                    {CANNED_REPLIES.map((snippet, idx) => (
                      <option key={idx} value={snippet}>{snippet.slice(0, 64)}...</option>
                    ))}
                  </select>
                </div>
                <Input value={commentBody} onChange={(e) => setCommentBody(e.target.value)} placeholder="Write a reply or internal note..." />
                <div className="flex items-center justify-between">
                  <label className="flex items-center gap-1.5">
                    <input type="checkbox" checked={isInternal} onChange={(e) => setIsInternal(e.target.checked)} />
                    Internal Note
                  </label>
                  <Button size="sm" disabled={!commentBody.trim()} onClick={() => commentMutation.mutate()}>Post Reply</Button>
                </div>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
