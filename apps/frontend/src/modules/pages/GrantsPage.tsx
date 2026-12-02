import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Landmark, Plus, Send } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface GrantRow {
  id: string;
  grant_code: string;
  title: string;
  donor_name: string;
  total_awarded: string;
  total_disbursed: string;
  remaining_balance: string;
  currency_code: string;
  restricted: boolean;
  status?: string;
}

export function GrantsPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [grantCode, setGrantCode] = useState('');
  const [title, setTitle] = useState('');
  const [donor, setDonor] = useState('');
  const [awarded, setAwarded] = useState('50000');
  const [selectedProgramId, setSelectedProgramId] = useState('');
  const [purpose, setPurpose] = useState('');
  const [beneficiary, setBeneficiary] = useState('');
  const [disbAmt, setDisbAmt] = useState('5000');

  const { data: res } = useQuery({
    queryKey: ['grants-overview'],
    queryFn: () => apiRequest<GrantRow[]>('/grants/overview'),
  });

  const programs = res?.data ?? [];
  const activeProgramId = selectedProgramId || programs[0]?.id || '';

  const createGrantMutation = useMutation({
    mutationFn: () =>
      apiRequest<GrantRow>('/grants/programs', {
        method: 'POST',
        body: JSON.stringify({
          grant_code: grantCode,
          title,
          donor_name: donor,
          total_awarded: Number(awarded),
          start_date: new Date().toISOString().slice(0, 10),
          restricted: true,
        }),
      }),
    onSuccess: async (created) => {
      setGrantCode('');
      setTitle('');
      setDonor('');
      setSelectedProgramId(created.data.id);
      await queryClient.invalidateQueries({ queryKey: ['grants-overview'] });
      addToast({ title: 'Grant program registered', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed', description: e.message, variant: 'error' }),
  });

  const disburseMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/grants/programs/${activeProgramId}/disbursements`, {
        method: 'POST',
        body: JSON.stringify({
          purpose,
          beneficiary_name: beneficiary,
          amount: Number(disbAmt),
        }),
      }),
    onSuccess: async () => {
      setPurpose('');
      setBeneficiary('');
      await queryClient.invalidateQueries({ queryKey: ['grants-overview'] });
      addToast({ title: 'Restricted grant disbursement posted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Blocked', description: e.message, variant: 'error' }),
  });

  const updateStatusMutation = useMutation({
    mutationFn: ({ programId, status }: { programId: string; status: string }) =>
      apiRequest(`/grants/programs/${programId}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['grants-overview'] });
      addToast({ title: 'Grant status updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Status update failed', description: e.message, variant: 'error' }),
  });

  const exportGrants = async () => {
    try {
      await apiDownload('/grants/export', 'grants-donor-report.csv');
      addToast({ title: 'Donor grants report CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="flex items-center gap-2 text-xl font-bold tracking-tight text-slate-900">
            <Landmark className="h-5 w-5 text-emerald-700" /> NGO Grants & Restricted Fund Accounting
          </h1>
          <p className="text-sm text-slate-500">Enforce donor restriction caps, budget utilization tracking, and disbursement audit trails.</p>
        </div>
        <Button variant="outline" onClick={exportGrants}>
          <Download className="h-4 w-4" /> Export Donor CSV
        </Button>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Card className="p-5 space-y-5">
          <form
            className="space-y-3"
            onSubmit={(e) => {
              e.preventDefault();
              createGrantMutation.mutate();
            }}
          >
            <h2 className="flex items-center gap-2 text-sm font-semibold text-slate-900">
              <Plus className="h-4 w-4 text-indigo-600" /> Register Donor Grant
            </h2>
            <div>
              <Label>Grant Code</Label>
              <Input value={grantCode} onChange={(e) => setGrantCode(e.target.value)} placeholder="GRT-2026-01" required />
            </div>
            <div>
              <Label>Program Title</Label>
              <Input value={title} onChange={(e) => setTitle(e.target.value)} placeholder="Clean Water Initiative" required />
            </div>
            <div>
              <Label>Donor Organization</Label>
              <Input value={donor} onChange={(e) => setDonor(e.target.value)} placeholder="Global Relief Fund" required />
            </div>
            <div>
              <Label>Total Awarded Amount</Label>
              <Input type="number" value={awarded} onChange={(e) => setAwarded(e.target.value)} required />
            </div>
            <Button type="submit" className="w-full" disabled={createGrantMutation.isPending}>
              Register Grant
            </Button>
          </form>

          {programs.length > 0 && (
            <form
              className="space-y-3 border-t border-slate-100 pt-4"
              onSubmit={(e) => {
                e.preventDefault();
                disburseMutation.mutate();
              }}
            >
              <h3 className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
                <Send className="h-3.5 w-3.5" /> Record Disbursement
              </h3>
              <select
                value={activeProgramId}
                onChange={(e) => setSelectedProgramId(e.target.value)}
                className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"
              >
                {programs.map((p) => (
                  <option key={p.id} value={p.id}>
                    {p.grant_code} — Remaining {Number(p.remaining_balance).toFixed(2)} {p.currency_code}
                  </option>
                ))}
              </select>
              <Input value={beneficiary} onChange={(e) => setBeneficiary(e.target.value)} placeholder="Beneficiary / Partner" required />
              <Input value={purpose} onChange={(e) => setPurpose(e.target.value)} placeholder="Solar Water Filtration Kit" required />
              <Input type="number" value={disbAmt} onChange={(e) => setDisbAmt(e.target.value)} required />
              <Button type="submit" variant="secondary" className="w-full" disabled={disburseMutation.isPending}>
                Disburse Funds
              </Button>
            </form>
          )}
        </Card>

        <div className="space-y-4 lg:col-span-2">
          {programs.map((g) => (
            <Card key={g.id} className="p-5 space-y-2">
              <div className="flex items-center justify-between">
                <div>
                  <span className="font-mono text-xs font-semibold text-emerald-700">{g.grant_code}</span>
                  <h2 className="text-base font-semibold text-slate-900">{g.title}</h2>
                  <p className="text-xs text-slate-500">Donor: {g.donor_name}</p>
                </div>
                <div className="flex items-center gap-2">
                  <Badge variant={g.restricted ? 'warning' : 'neutral'}>{g.restricted ? 'Restricted' : 'Unrestricted'}</Badge>
                  <select
                    aria-label={`Status for ${g.grant_code}`}
                    value={g.status || 'active'}
                    onChange={(e) => updateStatusMutation.mutate({ programId: g.id, status: e.target.value })}
                    className="h-7 rounded border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700"
                  >
                    <option value="active">active</option>
                    <option value="paused">paused</option>
                    <option value="closed">closed</option>
                  </select>
                </div>
              </div>
              <div className="grid grid-cols-3 gap-2 pt-2 text-xs">
                <div>Awarded: <strong>{Number(g.total_awarded).toFixed(2)} {g.currency_code}</strong></div>
                <div>Disbursed: <strong>{Number(g.total_disbursed).toFixed(2)} {g.currency_code}</strong></div>
                <div className="text-right text-emerald-700">Remaining: <strong>{Number(g.remaining_balance).toFixed(2)} {g.currency_code}</strong></div>
              </div>
            </Card>
          ))}
          {programs.length === 0 && <Card className="p-6 text-center text-xs text-slate-500">No donor grants configured yet.</Card>}
        </div>
      </div>
    </div>
  );
}
