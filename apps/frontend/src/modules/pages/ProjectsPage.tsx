import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Clock, Download, Plus } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { RecordCommentsPanel } from '@/modules/components/RecordCommentsPanel';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface ProjectRow {
  id: string;
  code: string;
  name: string;
  status: string;
  budget_amount: string;
  logged_hours: string;
  billable_value: string;
  budget_remaining: string;
  tasks: Array<{ id: string; title: string; stage: string; priority: string; due_date?: string | null }>;
  timesheets?: Array<{
    id: string;
    work_date?: string;
    hours: string;
    description: string;
    billable: boolean;
    invoice_id?: string | null;
  }>;
}

export function ProjectsPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [open, setOpen] = useState(false);
  const [code, setCode] = useState('PRJ-101');
  const [name, setName] = useState('');
  const [budget, setBudget] = useState('15000');

  const [selectedProject, setSelectedProject] = useState<ProjectRow | null>(null);
  const [taskTitle, setTaskTitle] = useState('');
  const [taskDueDate, setTaskDueDate] = useState('');
  const [hours, setHours] = useState('2');
  const [timeDesc, setTimeDesc] = useState('Implementation work');
  const [invoiceCustomerId, setInvoiceCustomerId] = useState('');

  const { data: res } = useQuery({
    queryKey: ['projects'],
    queryFn: () => apiRequest<ProjectRow[]>('/projects'),
  });

  const { data: customersRes } = useQuery({
    queryKey: ['contacts-customers'],
    queryFn: () => apiRequest<Array<{ id: string; name: string }>>('/contacts?role=customer'),
  });
  const customers = Array.isArray(customersRes?.data) ? customersRes.data : [];

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/projects', {
        method: 'POST',
        body: JSON.stringify({ code, name, budget_amount: Number(budget) }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['projects'] });
      setOpen(false);
      setName('');
      addToast({ title: 'Project created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const addTaskMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/projects/${selectedProject?.id}/tasks`, {
        method: 'POST',
        body: JSON.stringify({
          title: taskTitle,
          priority: 'medium',
          ...(taskDueDate ? { due_date: taskDueDate } : {}),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['projects'] });
      setTaskTitle('');
      setTaskDueDate('');
      addToast({ title: 'Task added', variant: 'success' });
    },
  });

  const moveTaskMutation = useMutation({
    mutationFn: ({ taskId, stage }: { taskId: string; stage: string }) =>
      apiRequest(`/projects/tasks/${taskId}/move`, { method: 'POST', body: JSON.stringify({ stage }) }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: ['projects'] }),
  });

  const logTimeMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/projects/${selectedProject?.id}/timesheets`, {
        method: 'POST',
        body: JSON.stringify({ hours: Number(hours), description: timeDesc }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['projects'] });
      addToast({ title: 'Billable hours logged', variant: 'success' });
    },
  });

  const invoiceHoursMutation = useMutation({
    mutationFn: () =>
      apiRequest<{ invoice_number: string }>(`/projects/${selectedProject?.id}/invoice`, {
        method: 'POST',
        body: JSON.stringify({ contact_id: invoiceCustomerId || customers[0]?.id }),
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['projects'] });
      await queryClient.invalidateQueries({ queryKey: ['invoices'] });
      addToast({ title: `Draft invoice ${resp.data.invoice_number} created`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Billing failed', description: e.message, variant: 'error' }),
  });

  const updateStatusMutation = useMutation({
    mutationFn: ({ projectId, status }: { projectId: string; status: string }) =>
      apiRequest(`/projects/${projectId}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['projects'] });
      addToast({ title: 'Project status updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Update failed', description: e.message, variant: 'error' }),
  });

  const exportTimesheets = async (project: ProjectRow) => {
    try {
      await apiDownload(
        `/projects/${project.id}/timesheets/export`,
        `${project.code.toLowerCase()}-timesheets.csv`,
      );
      addToast({ title: 'Project timesheets CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const liveSelected = selectedProject
    ? (res?.data || []).find((p) => p.id === selectedProject.id) || selectedProject
    : null;

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Projects, Tasks & Timesheets</h1>
          <p className="text-sm text-slate-500">Track tasks, billable hours, project budgets, and profitability.</p>
        </div>
        <Button onClick={() => setOpen(true)}>
          <Plus className="h-4 w-4" /> New Project
        </Button>
      </div>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        {(res?.data || []).length === 0 ? (
          <Card className="p-8 text-center text-sm text-slate-500 md:col-span-2">No projects created yet.</Card>
        ) : (
          (res?.data || []).map((p) => (
            <Card key={p.id} className="p-5 space-y-3 text-xs">
              <div className="flex items-center justify-between gap-2">
                <span className="font-mono font-bold text-slate-900">{p.code} — {p.name}</span>
                <select
                  aria-label={`Status for ${p.code}`}
                  value={p.status}
                  onChange={(e) => updateStatusMutation.mutate({ projectId: p.id, status: e.target.value })}
                  className="h-7 rounded border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700"
                >
                  <option value="active">active</option>
                  <option value="on_hold">on_hold</option>
                  <option value="completed">completed</option>
                  <option value="cancelled">cancelled</option>
                </select>
              </div>
              <div className="flex justify-between text-slate-600">
                <span>Logged: <strong>{Number(p.logged_hours).toFixed(1)} hrs</strong></span>
                <span>Billable: <strong>${Number(p.billable_value).toFixed(2)}</strong></span>
                <span>Budget Left: <strong>${Number(p.budget_remaining).toFixed(2)}</strong></span>
              </div>
              <div className="flex justify-between items-center border-t border-slate-100 pt-2">
                <span className="text-slate-500">{p.tasks.length} tasks</span>
                <Button size="sm" variant="outline" onClick={() => setSelectedProject(p)}>
                  Manage Tasks & Time
                </Button>
              </div>
            </Card>
          ))
        )}
      </div>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Create Project">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="prj-code">Code</Label>
              <Input id="prj-code" value={code} onChange={(e) => setCode(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="prj-name">Name</Label>
              <Input id="prj-name" value={name} onChange={(e) => setName(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="prj-b">Budget</Label>
              <Input id="prj-b" type="number" value={budget} onChange={(e) => setBudget(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button loading={createMutation.isPending} onClick={() => createMutation.mutate()}>Create</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!liveSelected} onOpenChange={(o) => !o && setSelectedProject(null)}>
        <DialogContent title={`${liveSelected?.name || ''} — Tasks & Timesheets`} className="max-w-xl">
          {liveSelected && (
            <div className="space-y-4 text-xs">
              <div className="flex gap-2">
                <Input value={taskTitle} onChange={(e) => setTaskTitle(e.target.value)} placeholder="New task title..." />
                <Input type="date" aria-label="Task due date" className="w-36" value={taskDueDate} onChange={(e) => setTaskDueDate(e.target.value)} />
                <Button size="sm" disabled={!taskTitle.trim()} onClick={() => addTaskMutation.mutate()}>Add Task</Button>
              </div>

              <div className="max-h-48 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200 p-2">
                {liveSelected.tasks.length === 0 ? (
                  <p className="py-3 text-center text-slate-400">No tasks yet.</p>
                ) : (
                  liveSelected.tasks.map((t) => (
                    <div key={t.id} className="flex items-center justify-between gap-2 py-2">
                      <div className="flex items-center gap-2">
                        <span className="font-medium text-slate-800">{t.title}</span>
                        {t.due_date && <Badge variant="neutral">Due {t.due_date}</Badge>}
                      </div>
                      <select
                        value={t.stage}
                        onChange={(e) => moveTaskMutation.mutate({ taskId: t.id, stage: e.target.value })}
                        className="h-7 rounded border border-slate-200 bg-white px-2 text-xs"
                      >
                        <option value="todo">To Do</option>
                        <option value="in_progress">In Progress</option>
                        <option value="review">Review</option>
                        <option value="done">Done</option>
                      </select>
                    </div>
                  ))
                )}
              </div>

              <div className="border-t border-slate-200 pt-3 space-y-2">
                <div className="flex items-center justify-between gap-2">
                  <p className="font-semibold text-slate-800 flex items-center gap-1.5"><Clock className="h-3.5 w-3.5" /> Log Billable Time</p>
                  <Button size="sm" variant="outline" onClick={() => exportTimesheets(liveSelected)}>
                    <Download className="h-3.5 w-3.5" /> Export Timesheets CSV
                  </Button>
                </div>
                <div className="flex gap-2">
                  <Input type="number" className="w-24" value={hours} onChange={(e) => setHours(e.target.value)} />
                  <Input value={timeDesc} onChange={(e) => setTimeDesc(e.target.value)} placeholder="Work description" />
                  <Button size="sm" onClick={() => logTimeMutation.mutate()}>Log</Button>
                </div>
              </div>

              <div className="border-t border-slate-200 pt-3 space-y-2">
                <p className="font-semibold text-slate-800">Convert Billable Hours to Invoice (${Number(liveSelected.billable_value).toFixed(2)})</p>
                <div className="flex gap-2">
                  <select
                    aria-label="Billing Customer"
                    value={invoiceCustomerId || customers[0]?.id || ''}
                    onChange={(e) => setInvoiceCustomerId(e.target.value)}
                    className="h-8 flex-1 rounded-lg border border-slate-200 bg-white px-2 text-xs"
                  >
                    {customers.map((c) => (
                      <option key={c.id} value={c.id}>{c.name}</option>
                    ))}
                  </select>
                  <Button
                    size="sm"
                    disabled={customers.length === 0 || Number(liveSelected.logged_hours) <= 0}
                    loading={invoiceHoursMutation.isPending}
                    onClick={() => invoiceHoursMutation.mutate()}
                  >
                    Invoice Hours
                  </Button>
                </div>
                {(liveSelected.timesheets || []).length > 0 && (
                  <div className="max-h-28 divide-y divide-slate-100 overflow-y-auto rounded border border-slate-100 px-2">
                    {(liveSelected.timesheets || []).slice(0, 8).map((ts) => (
                      <div key={ts.id} className="flex items-center justify-between py-1.5 text-[11px]">
                        <span className="text-slate-700">{ts.description} ({Number(ts.hours)}h)</span>
                        <Badge variant={ts.invoice_id ? 'success' : 'warning'}>
                          {ts.invoice_id ? 'Invoiced' : 'Unbilled'}
                        </Badge>
                      </div>
                    ))}
                  </div>
                )}
              </div>

              <RecordCommentsPanel entityType="project" entityId={liveSelected.id} title="Project Notes" />
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
