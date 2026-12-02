import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import type { ColumnDef } from '@tanstack/react-table';
import { Download, ShieldAlert, ShieldCheck } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface AuditRow {
  id: number;
  event: string;
  actor_email: string | null;
  auditable_type: string | null;
  auditable_id: string | null;
  old_values: Record<string, unknown> | null;
  new_values: Record<string, unknown> | null;
  ip_address: string | null;
  record_hash: string;
  created_at: string;
}

interface LoginRow {
  id: number;
  email: string;
  status: string;
  ip_address: string | null;
  failure_reason: string | null;
  created_at: string;
}

export function AuditLogsPage() {
  const { addToast, token, activeCompanyId } = useAppStore();
  const [tab, setTab] = useState<'audit' | 'logins'>('audit');
  const [selected, setSelected] = useState<AuditRow | null>(null);
  const [verifying, setVerifying] = useState(false);
  const [verifyResult, setVerifyResult] = useState<{ valid: boolean; checked_count: number; broken_at_id: number | null } | null>(null);

  const { data: logsRes } = useQuery({
    queryKey: ['audit-logs'],
    queryFn: () => apiRequest<AuditRow[]>('/audit-logs?per_page=50'),
  });

  const { data: loginRes } = useQuery({
    queryKey: ['iam-login-history'],
    queryFn: () => apiRequest<{ entries: LoginRow[]; suspicious_attempts_recent: number }>('/iam/login-history'),
  });

  const exportCsv = async () => {
    const apiBase = import.meta.env.VITE_API_BASE_URL || '/api/v1';
    const resp = await fetch(`${apiBase}/audit-logs/export`, {
      headers: {
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...(activeCompanyId ? { 'X-Company-Id': activeCompanyId } : {}),
      },
    });
    if (!resp.ok) {
      addToast({ title: 'CSV export failed', variant: 'error' });
      return;
    }
    const blob = await resp.blob();
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'funaos-audit-logs.csv';
    a.click();
    URL.revokeObjectURL(url);
    addToast({ title: 'Audit logs exported to CSV', variant: 'success' });
  };

  const handleVerify = async () => {
    setVerifying(true);
    try {
      const res = await apiRequest<{ valid: boolean; checked_count: number; broken_at_id: number | null }>('/audit-logs/verify');
      setVerifyResult(res.data);
      addToast({
        title: res.data.valid ? 'Audit hash chain verified' : 'Tampering detected in audit chain!',
        description: `Checked ${res.data.checked_count} entries.`,
        variant: res.data.valid ? 'success' : 'error',
      });
    } finally {
      setVerifying(false);
    }
  };

  const columns: ColumnDef<AuditRow>[] = [
    {
      accessorKey: 'id',
      header: '#',
      cell: ({ row }) => <span className="font-mono text-xs text-slate-500">{row.original.id}</span>,
    },
    {
      accessorKey: 'event',
      header: 'Event',
      cell: ({ row }) => <span className="font-mono text-xs font-semibold text-slate-900">{row.original.event}</span>,
    },
    {
      accessorKey: 'actor_email',
      header: 'Actor',
      cell: ({ row }) => <span className="text-xs">{row.original.actor_email || 'system'}</span>,
    },
    {
      accessorKey: 'auditable_type',
      header: 'Target',
      cell: ({ row }) => (
        <span className="text-xs text-slate-600">
          {row.original.auditable_type ? `${row.original.auditable_type}:${row.original.auditable_id?.slice(0, 8)}` : '—'}
        </span>
      ),
    },
    {
      accessorKey: 'record_hash',
      header: 'SHA-256 Digest',
      cell: ({ row }) => (
        <span className="font-mono text-[11px] text-slate-500">{row.original.record_hash.slice(0, 14)}…</span>
      ),
    },
    {
      id: 'actions',
      header: '',
      cell: ({ row }) => (
        <Button size="sm" variant="ghost" onClick={() => setSelected(row.original)}>
          Inspect
        </Button>
      ),
    },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Tamper-Evident Audit Ledger</h1>
          <p className="text-sm text-slate-500">
            Immutable cryptographic hash-chained log of authentication, IAM, module, and configuration events.
          </p>
        </div>

        <div className="flex gap-2">
          <Button onClick={exportCsv} variant="secondary">
            <Download className="h-4 w-4" /> Export CSV
          </Button>
          <Button onClick={handleVerify} loading={verifying} variant="outline">
            <ShieldCheck className="h-4 w-4 text-emerald-600" />
            Verify Hash Chain
          </Button>
        </div>
      </div>

      <div className="flex gap-2 border-b border-slate-200 pb-2">
        <Button size="sm" variant={tab === 'audit' ? 'primary' : 'ghost'} onClick={() => setTab('audit')}>
          Audit Ledger
        </Button>
        <Button size="sm" variant={tab === 'logins' ? 'primary' : 'ghost'} onClick={() => setTab('logins')}>
          Login History ({loginRes?.data.suspicious_attempts_recent ?? 0} failed)
        </Button>
      </div>

      {verifyResult && (
        <Card className={`p-4 ${verifyResult.valid ? 'border-emerald-200 bg-emerald-50/50' : 'border-rose-200 bg-rose-50/50'}`}>
          <div className="flex items-center gap-3 text-sm">
            {verifyResult.valid ? (
              <ShieldCheck className="h-5 w-5 text-emerald-600" />
            ) : (
              <ShieldAlert className="h-5 w-5 text-rose-600" />
            )}
            <div>
              <p className="font-semibold text-slate-900">
                {verifyResult.valid ? 'Cryptographic Chain Intact' : `Chain Broken at Entry #${verifyResult.broken_at_id}`}
              </p>
              <p className="text-xs text-slate-600">Verified {verifyResult.checked_count} sequential SHA-256 audit records.</p>
            </div>
          </div>
        </Card>
      )}

      {tab === 'audit' ? (
        <DataTable
          data={logsRes?.data || []}
          columns={columns}
          searchPlaceholder="Filter by event, actor, or hash..."
        />
      ) : (
        <Card className="p-5">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Authentication & Suspicious Login Telemetry</h2>
          <div className="divide-y divide-slate-100 text-xs">
            {(loginRes?.data.entries || []).map((entry) => (
              <div key={entry.id} className="grid grid-cols-4 items-center py-2.5">
                <span className="font-medium text-slate-900">{entry.email}</span>
                <span>
                  <Badge variant={entry.status === 'success' ? 'success' : 'danger'}>{entry.status}</Badge>
                </span>
                <span className="font-mono text-slate-500">{entry.ip_address || '—'}</span>
                <span className="text-right text-slate-500">{entry.failure_reason || new Date(entry.created_at).toLocaleString()}</span>
              </div>
            ))}
            {(loginRes?.data.entries || []).length === 0 && (
              <p className="py-4 text-slate-500">No login events recorded yet.</p>
            )}
          </div>
        </Card>
      )}

      <Dialog open={!!selected} onOpenChange={(o) => !o && setSelected(null)}>
        <DialogContent title={`Audit Entry #${selected?.id || ''}`} className="max-w-2xl">
          {selected && (
            <div className="space-y-3 text-xs">
              <div className="flex flex-wrap gap-2">
                <Badge variant="info">{selected.event}</Badge>
                <Badge>{selected.actor_email || 'system'}</Badge>
                {selected.ip_address && <Badge>{selected.ip_address}</Badge>}
              </div>
              <div className="rounded-lg bg-slate-900 p-3 font-mono text-[11px] text-slate-200 overflow-x-auto">
                <p>Hash: {selected.record_hash}</p>
              </div>
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <p className="mb-1 font-semibold text-slate-700">Old Values</p>
                  <pre className="max-h-48 overflow-auto rounded-lg border border-slate-200 bg-slate-50 p-2.5 text-[11px]">
                    {JSON.stringify(selected.old_values, null, 2) || 'null'}
                  </pre>
                </div>
                <div>
                  <p className="mb-1 font-semibold text-slate-700">New Values</p>
                  <pre className="max-h-48 overflow-auto rounded-lg border border-slate-200 bg-slate-50 p-2.5 text-[11px]">
                    {JSON.stringify(selected.new_values, null, 2) || 'null'}
                  </pre>
                </div>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
