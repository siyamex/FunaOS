import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, Plus } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface ClaimRow {
  id: string;
  claim_number: string;
  category: string;
  description: string;
  expense_date: string;
  amount: string;
  currency_code: string;
  status: string;
  receipt_ref?: string | null;
  project_id?: string | null;
}

export function ExpensesPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [category, setCategory] = useState<'travel' | 'meals' | 'supplies' | 'software' | 'utilities'>('travel');
  const [description, setDescription] = useState('');
  const [amount, setAmount] = useState('150');
  const [expenseDate, setExpenseDate] = useState(new Date().toISOString().slice(0, 10));
  const [receiptRef, setReceiptRef] = useState('');
  const [projectId, setProjectId] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [categoryFilter, setCategoryFilter] = useState('');

  const { data: res } = useQuery({
    queryKey: ['expense-claims', statusFilter, categoryFilter],
    queryFn: () => {
      const params = new URLSearchParams();
      if (statusFilter) params.set('status', statusFilter);
      if (categoryFilter) params.set('category', categoryFilter);
      const qs = params.toString();
      return apiRequest<ClaimRow[]>(qs ? `/expenses/claims?${qs}` : '/expenses/claims');
    },
  });

  const { data: projectsRes } = useQuery({
    queryKey: ['projects-for-expenses'],
    queryFn: () => apiRequest<Array<{ id: string; code: string; name: string }>>('/projects'),
  });
  const projects = Array.isArray(projectsRes?.data) ? projectsRes.data : [];

  const submitMutation = useMutation({
    mutationFn: () =>
      apiRequest('/expenses/claims', {
        method: 'POST',
        body: JSON.stringify({
          category,
          description,
          amount: Number(amount),
          expense_date: expenseDate || undefined,
          receipt_ref: receiptRef.trim() || undefined,
          project_id: projectId || undefined,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['expense-claims'] });
      setDescription('');
      setReceiptRef('');
      addToast({ title: 'Expense claim submitted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const approveMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/expenses/claims/${id}/approve`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['expense-claims'] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Expense approved & posted to GL', variant: 'success' });
    },
  });

  const rejectMutation = useMutation({
    mutationFn: (id: string) =>
      apiRequest(`/expenses/claims/${id}/reject`, {
        method: 'POST',
        body: JSON.stringify({ reason: 'Rejected during review' }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['expense-claims'] });
      addToast({ title: 'Expense claim rejected', variant: 'default' });
    },
    onError: (e: Error) => addToast({ title: 'Reject failed', description: e.message, variant: 'error' }),
  });

  const exportClaims = async () => {
    try {
      await apiDownload('/expenses/claims/export', 'expense-claims.csv');
      addToast({ title: 'Expense claims CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Expense Management</h1>
          <p className="text-sm text-slate-500">Submit employee expense claims and post approved reimbursements to Accounting.</p>
        </div>
        <Button variant="outline" onClick={exportClaims}>
          <Download className="h-4 w-4" /> Export Claims CSV
        </Button>
      </div>

      <div className="flex flex-wrap gap-2">
        <select
          aria-label="Filter Expense Status"
          value={statusFilter}
          onChange={(e) => setStatusFilter(e.target.value)}
          className="h-9 rounded-lg border border-slate-200 bg-white px-3 text-sm"
        >
          <option value="">All Statuses</option>
          <option value="submitted">Submitted</option>
          <option value="posted">Posted</option>
          <option value="rejected">Rejected</option>
        </select>
        <select
          aria-label="Filter Expense Category"
          value={categoryFilter}
          onChange={(e) => setCategoryFilter(e.target.value)}
          className="h-9 rounded-lg border border-slate-200 bg-white px-3 text-sm"
        >
          <option value="">All Categories</option>
          <option value="travel">Travel</option>
          <option value="meals">Meals</option>
          <option value="supplies">Supplies</option>
          <option value="software">Software</option>
          <option value="utilities">Utilities</option>
        </select>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div className="space-y-3 lg:col-span-2">
          {(res?.data || []).length === 0 ? (
            <Card className="p-6 text-center text-xs text-slate-500">No expense claims submitted yet.</Card>
          ) : (
            (res?.data || []).map((c) => (
              <Card key={c.id} className="p-4 flex items-center justify-between text-xs">
                <div>
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-mono font-bold text-slate-900">{c.claim_number}</span>
                    <Badge variant="info">{c.category}</Badge>
                    <Badge variant={c.status === 'posted' ? 'success' : c.status === 'rejected' ? 'danger' : 'warning'}>{c.status}</Badge>
                    {c.receipt_ref && <Badge variant="neutral">Ref: {c.receipt_ref}</Badge>}
                  </div>
                  <p className="mt-1 text-slate-600">{c.description} · {c.expense_date} · <strong>{c.currency_code} {Number(c.amount).toFixed(2)}</strong></p>
                </div>
                {c.status === 'submitted' && (
                  <div className="flex items-center gap-2">
                    <Button size="sm" onClick={() => approveMutation.mutate(c.id)}>
                      <CheckCircle2 className="h-3.5 w-3.5" /> Approve & Post
                    </Button>
                    <Button size="sm" variant="danger" onClick={() => rejectMutation.mutate(c.id)}>
                      Reject
                    </Button>
                  </div>
                )}
              </Card>
            ))
          )}
        </div>

        <Card className="p-5 space-y-3">
          <h2 className="text-sm font-semibold text-slate-900">Submit Expense Claim</h2>
          <div className="space-y-1">
            <Label htmlFor="ex-cat">Category</Label>
            <select
              id="ex-cat"
              value={category}
              onChange={(e) => setCategory(e.target.value as typeof category)}
              className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
            >
              <option value="travel">Travel</option>
              <option value="meals">Meals</option>
              <option value="supplies">Supplies</option>
              <option value="software">Software</option>
              <option value="utilities">Utilities</option>
            </select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="ex-desc">Description</Label>
            <Input id="ex-desc" value={description} onChange={(e) => setDescription(e.target.value)} />
          </div>
          <div className="grid grid-cols-2 gap-2">
            <div className="space-y-1">
              <Label htmlFor="ex-amt">Amount</Label>
              <Input id="ex-amt" type="number" value={amount} onChange={(e) => setAmount(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="ex-date">Expense Date</Label>
              <Input id="ex-date" type="date" value={expenseDate} onChange={(e) => setExpenseDate(e.target.value)} />
            </div>
          </div>
          <div className="space-y-1">
            <Label htmlFor="ex-rec">Receipt Reference</Label>
            <Input id="ex-rec" value={receiptRef} onChange={(e) => setReceiptRef(e.target.value)} placeholder="REC-4092" />
          </div>
          {projects.length > 0 && (
            <div className="space-y-1">
              <Label htmlFor="ex-prj">Charge to Project (Optional)</Label>
              <select
                id="ex-prj"
                value={projectId}
                onChange={(e) => setProjectId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                <option value="">Overhead (No Project)</option>
                {projects.map((p) => (
                  <option key={p.id} value={p.id}>{p.code} — {p.name}</option>
                ))}
              </select>
            </div>
          )}
          <Button className="w-full" disabled={!description.trim()} loading={submitMutation.isPending} onClick={() => submitMutation.mutate()}>
            <Plus className="h-3.5 w-3.5" /> Submit Claim
          </Button>
        </Card>
      </div>
    </div>
  );
}
