import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Play, Save } from 'lucide-react';
import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface ReportResult {
  data_source: string;
  summary: Record<string, unknown>;
  rows: Array<Record<string, unknown>>;
}

interface SavedReportRow {
  id: string;
  name: string;
  data_source: string;
}

export function ReportsPage() {
  const queryClient = useQueryClient();
  const { addToast, token, activeCompanyId } = useAppStore();
  const [source, setSource] = useState<'invoices' | 'sales_orders' | 'purchase_orders' | 'employees' | 'stock_quants' | 'inventory_valuation' | 'ar_aging' | 'ap_aging' | 'expenses' | 'crm_leads'>('stock_quants');
  const [groupBy, setGroupBy] = useState('');
  const [sumField, setSumField] = useState('');
  const [fromDate, setFromDate] = useState('');
  const [toDate, setToDate] = useState('');
  const [reportName, setReportName] = useState('');
  const [result, setResult] = useState<ReportResult | null>(null);

  const buildConfig = () => {
    const cfg: Record<string, string> = {};
    if (groupBy.trim()) cfg.group_by = groupBy.trim();
    if (sumField.trim()) cfg.sum_field = sumField.trim();
    if (fromDate) cfg.from_date = fromDate;
    if (toDate) cfg.to_date = toDate;
    return cfg;
  };

  const { data: savedRes } = useQuery({
    queryKey: ['saved-reports'],
    queryFn: () => apiRequest<SavedReportRow[]>('/reports'),
  });

  const runMutation = useMutation({
    mutationFn: (overrideSource?: string) =>
      apiRequest<ReportResult>('/reports/run', {
        method: 'POST',
        body: JSON.stringify({ data_source: overrideSource || source, config: buildConfig() }),
      }),
    onSuccess: (res) => setResult(res.data),
    onError: (e: Error) => addToast({ title: 'Report blocked', description: e.message, variant: 'error' }),
  });

  const saveMutation = useMutation({
    mutationFn: () =>
      apiRequest('/reports', {
        method: 'POST',
        body: JSON.stringify({ name: reportName, data_source: source, config: buildConfig() }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['saved-reports'] });
      setReportName('');
      addToast({ title: 'Report definition saved', variant: 'success' });
    },
  });

  const exportCsv = async () => {
    const apiBase = import.meta.env.VITE_API_BASE_URL || '/api/v1';
    const resp = await fetch(`${apiBase}/reports/export`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        ...(activeCompanyId ? { 'X-Company-Id': activeCompanyId } : {}),
      },
      body: JSON.stringify({ data_source: result?.data_source || source, config: buildConfig() }),
    });
    if (!resp.ok) {
      addToast({ title: 'Report export failed', variant: 'error' });
      return;
    }
    const blob = await resp.blob();
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `funaos-${result?.data_source || source}.csv`;
    a.click();
    URL.revokeObjectURL(url);
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold tracking-tight text-slate-900">BI & Cross-Module Report Builder</h1>
        <p className="text-sm text-slate-500">Build, save, and export permission-aware analytical queries across operational modules.</p>
      </div>

      <Card className="p-4 flex flex-wrap items-end gap-3">
        <div className="space-y-1 min-w-56">
          <Label htmlFor="rep-src">Data Source</Label>
          <select
            id="rep-src"
            value={source}
            onChange={(e) => setSource(e.target.value as typeof source)}
            className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
          >
            <option value="stock_quants">Inventory Stock Quants</option>
            <option value="inventory_valuation">Inventory Valuation (Cost & Retail)</option>
            <option value="ar_aging">Accounts Receivable Aging</option>
            <option value="ap_aging">Accounts Payable Aging</option>
            <option value="invoices">Customer Invoices &amp; Vendor Bills</option>
            <option value="sales_orders">Sales Orders</option>
            <option value="purchase_orders">Purchase Orders</option>
            <option value="employees">HR Employees</option>
            <option value="expenses">Expense Claims</option>
            <option value="crm_leads">CRM Pipeline Leads</option>
          </select>
        </div>
        <div className="space-y-1 w-32">
          <Label htmlFor="rep-grp">Group By</Label>
          <Input id="rep-grp" value={groupBy} onChange={(e) => setGroupBy(e.target.value)} placeholder="status" />
        </div>
        <div className="space-y-1 w-36">
          <Label htmlFor="rep-sum">Sum Field</Label>
          <Input id="rep-sum" value={sumField} onChange={(e) => setSumField(e.target.value)} placeholder="grand_total" />
        </div>
        <div className="space-y-1 w-36">
          <Label htmlFor="rep-from">From Date</Label>
          <Input id="rep-from" type="date" value={fromDate} onChange={(e) => setFromDate(e.target.value)} />
        </div>
        <div className="space-y-1 w-36">
          <Label htmlFor="rep-to">To Date</Label>
          <Input id="rep-to" type="date" value={toDate} onChange={(e) => setToDate(e.target.value)} />
        </div>
        <Button loading={runMutation.isPending} onClick={() => runMutation.mutate(undefined)}>
          <Play className="h-3.5 w-3.5" /> Run Report
        </Button>
        <div className="flex items-end gap-2">
          <Input value={reportName} onChange={(e) => setReportName(e.target.value)} placeholder="Save report as..." className="w-44" />
          <Button variant="secondary" disabled={!reportName.trim()} onClick={() => saveMutation.mutate()}>
            <Save className="h-3.5 w-3.5" /> Save
          </Button>
        </div>
        {result && result.rows.length > 0 && (
          <Button variant="outline" onClick={exportCsv}>
            <Download className="h-3.5 w-3.5" /> Export CSV
          </Button>
        )}
      </Card>

      {(savedRes?.data || []).length > 0 && (
        <div className="flex flex-wrap gap-2">
          {savedRes?.data.map((sr) => (
            <Button key={sr.id} size="sm" variant="outline" onClick={() => { setSource(sr.data_source as typeof source); runMutation.mutate(sr.data_source); }}>
              {sr.name} ({sr.data_source})
            </Button>
          ))}
        </div>
      )}

      {result && (
        <div className="space-y-4">
          {(() => {
            const grouped = (result.summary.grouped_totals as Record<string, string> | undefined)
              || (result.summary.grouped_counts as Record<string, number> | undefined);
            if (!grouped || Object.keys(grouped).length === 0) return null;
            const chartData = Object.entries(grouped).map(([name, val]) => ({ name, value: Number(val) }));
            return (
              <Card className="p-5 space-y-2">
                <h2 className="text-sm font-semibold text-slate-900">
                  Grouped Breakdown ({result.summary.grouped_totals ? `Sum of ${sumField}` : `Count by ${groupBy}`})
                </h2>
                <div className="h-56 w-full">
                  <ResponsiveContainer width="100%" height="100%">
                    <BarChart data={chartData}>
                      <CartesianGrid strokeDasharray="3 3" />
                      <XAxis dataKey="name" />
                      <YAxis />
                      <Tooltip />
                      <Bar dataKey="value" fill="#4f46e5" radius={[4, 4, 0, 0]} />
                    </BarChart>
                  </ResponsiveContainer>
                </div>
              </Card>
            );
          })()}
          <Card className="p-5 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-sm font-semibold text-slate-900">Report Output: {result.data_source}</h2>
              <div className="flex flex-wrap gap-2">
                {Object.entries(result.summary)
                  .filter(([, v]) => typeof v !== 'object')
                  .map(([k, v]) => (
                    <Badge key={k} variant="info">{k}: {String(v)}</Badge>
                  ))}
              </div>
            </div>
          {result.rows.length === 0 ? (
            <p className="text-xs text-slate-500">No records found in this data source for the active company.</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="border-b border-slate-200 text-slate-500">
                  <tr>
                    {Object.keys(result.rows[0]).map((col) => (
                      <th key={col} className="px-3 py-2 font-semibold uppercase">{col}</th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {result.rows.map((r, i) => (
                    <tr key={i}>
                      {Object.values(r).map((val, j) => (
                        <td key={j} className="px-3 py-2 text-slate-700">{String(val ?? '—')}</td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Card>
        </div>
      )}
    </div>
  );
}
