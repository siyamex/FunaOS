import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, Play, Printer } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface PayrollRunRow {
  id: string;
  run_number: string;
  period_start: string;
  period_end: string;
  status: string;
  total_gross: string;
  total_deductions: string;
  total_net: string;
  payslips: Array<{
    id: string;
    base_salary: string;
    overtime_pay: string;
    allowances?: string;
    gross_pay: string;
    tax_deduction: string;
    pension_deduction: string;
    other_deductions?: string;
    net_pay: string;
    employee: { full_name: string; employee_code: string };
  }>;
}

export function PayrollPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [periodStart, setPeriodStart] = useState(new Date().toISOString().slice(0, 8) + '01');
  const [periodEnd, setPeriodEnd] = useState(new Date().toISOString().slice(0, 10));
  const [defaultAllowance, setDefaultAllowance] = useState('0');
  const [printHtml, setPrintHtml] = useState<string | null>(null);

  const openPrint = async (id: string) => {
    try {
      const resp = await apiRequest<{ run_number: string; html: string }>(`/payroll/runs/${id}/print`);
      setPrintHtml(resp.data.html);
    } catch (e) {
      addToast({ title: 'Print failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const { data: res } = useQuery({
    queryKey: ['payroll-runs'],
    queryFn: () => apiRequest<PayrollRunRow[]>('/payroll/runs'),
  });

  const generateMutation = useMutation({
    mutationFn: () => {
      const allowVal = Number(defaultAllowance);
      return apiRequest('/payroll/runs', {
        method: 'POST',
        body: JSON.stringify({
          period_start: periodStart,
          period_end: periodEnd,
          ...(allowVal > 0 ? { default_allowance: allowVal } : {}),
        }),
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-runs'] });
      addToast({ title: 'Deterministic payroll run generated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const postMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/payroll/runs/${id}/post`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['payroll-runs'] });
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Payroll approved and posted to General Ledger', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold tracking-tight text-slate-900">Deterministic Payroll Engine</h1>
        <p className="text-sm text-slate-500">Auditable BCmath salary runs, overtime & statutory deductions, and General Ledger posting.</p>
      </div>

      <Card className="p-4 flex flex-wrap items-end gap-3">
        <div className="space-y-1">
          <Label htmlFor="pr-start">Period Start</Label>
          <Input id="pr-start" type="date" value={periodStart} onChange={(e) => setPeriodStart(e.target.value)} />
        </div>
        <div className="space-y-1">
          <Label htmlFor="pr-end">Period End</Label>
          <Input id="pr-end" type="date" value={periodEnd} onChange={(e) => setPeriodEnd(e.target.value)} />
        </div>
        <div className="space-y-1">
          <Label htmlFor="pr-allow">Default Allowance / Bonus</Label>
          <Input id="pr-allow" type="number" className="w-36" value={defaultAllowance} onChange={(e) => setDefaultAllowance(e.target.value)} />
        </div>
        <Button loading={generateMutation.isPending} onClick={() => generateMutation.mutate()}>
          <Play className="h-3.5 w-3.5" /> Generate Payroll Batch
        </Button>
      </Card>

      <div className="space-y-4">
        {(res?.data || []).map((run) => (
          <Card key={run.id} className="p-5 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <span className="font-mono text-sm font-bold text-slate-900">{run.run_number}</span>
                <Badge variant={run.status === 'posted' ? 'success' : 'warning'}>{run.status}</Badge>
                <span className="text-xs text-slate-500">{run.period_start} to {run.period_end}</span>
              </div>
              <div className="flex items-center gap-3 text-xs">
                <span>Gross: <strong>{Number(run.total_gross).toFixed(2)}</strong></span>
                <span>Net: <strong>{Number(run.total_net).toFixed(2)}</strong></span>
                <Button size="sm" variant="ghost" onClick={() => openPrint(run.id)}>
                  <Printer className="h-3.5 w-3.5" /> Print Payslips
                </Button>
                <Button
                  size="sm"
                  variant="outline"
                  onClick={async () => {
                    try {
                      await apiDownload(`/payroll/runs/${run.id}/export`, `payroll-${run.run_number}.csv`);
                      addToast({ title: `Exported ${run.run_number} disbursement CSV`, variant: 'success' });
                    } catch (e) {
                      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
                    }
                  }}
                >
                  <Download className="h-3.5 w-3.5" /> Bank CSV
                </Button>
                {run.status === 'draft' && (
                  <Button size="sm" onClick={() => postMutation.mutate(run.id)}>
                    <CheckCircle2 className="h-3.5 w-3.5" /> Approve & Post GL
                  </Button>
                )}
              </div>
            </div>

            <div className="divide-y divide-slate-100 text-xs">
              {run.payslips.map((ps) => (
                <div key={ps.id} className="grid grid-cols-6 gap-2 py-2">
                  <span className="font-medium text-slate-900">{ps.employee.full_name}</span>
                  <span>Base: {Number(ps.base_salary).toFixed(2)}</span>
                  <span>OT: {Number(ps.overtime_pay).toFixed(2)}</span>
                  <span>Allow: {Number(ps.allowances ?? 0).toFixed(2)}</span>
                  <span>Ded: {(Number(ps.tax_deduction) + Number(ps.pension_deduction) + Number(ps.other_deductions ?? 0)).toFixed(2)}</span>
                  <span className="text-right font-semibold text-emerald-700">Net: {Number(ps.net_pay).toFixed(2)}</span>
                </div>
              ))}
            </div>
          </Card>
        ))}
      </div>

      <Dialog open={!!printHtml} onOpenChange={(o) => !o && setPrintHtml(null)}>
        <DialogContent title="Printable Payslips Batch">
          {printHtml && (
            <div className="space-y-3">
              <iframe title="Payslips Preview" srcDoc={printHtml} className="h-96 w-full rounded-lg border border-slate-200 bg-white" />
              <div className="flex justify-end gap-2">
                <Button variant="outline" onClick={() => setPrintHtml(null)}>Close</Button>
                <Button onClick={() => {
                  const win = window.open('', '_blank');
                  if (win) {
                    win.document.write(printHtml);
                    win.document.close();
                    win.print();
                  }
                }}>
                  <Printer className="h-4 w-4" /> Print / Save PDF
                </Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
