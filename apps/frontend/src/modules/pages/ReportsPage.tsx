import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Play, Save } from 'lucide-react';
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
  const [source, setSource] = useState<'invoices' | 'sales_orders' | 'purchase_orders' | 'employees' | 'stock_quants'>('stock_quants');
  const [reportName, setReportName] = useState('');
  const [result, setResult] = useState<ReportResult | null>(null);

  const { data: savedRes } = useQuery({
    queryKey: ['saved-reports'],
    queryFn: () => apiRequest<SavedReportRow[]>('/reports'),
  });

  const runMutation = useMutation({
    mutationFn: (overrideSource?: string) =>
      apiRequest<ReportResult>('/reports/run', {
        method: 'POST',
        body: JSON.stringify({ data_source: overrideSource || source, config: {} }),
      }),
    onSuccess: (res) => setResult(res.data),
    onError: (e: Error) => addToast({ title: 'Report blocked', description: e.message, variant: 'error' }),
  });

  const saveMutation = useMutation({
    mutationFn: () =>
      apiRequest('/reports', {
        method: 'POST',
        body: JSON.stringify({ name: reportName, data_source: source, config: {} }),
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
      body: JSON.stringify({ data_source: result?.data_source || source, config: {} }),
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
            <option value="invoices">Customer Invoices & Vendor Bills</option>
            <option value="sales_orders">Sales Orders</option>
            <option value="purchase_orders">Purchase Orders</option>
            <option value="employees">HR Employees</option>
          </select>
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
        <Card className="p-5 space-y-3">
          <div className="flex items-center justify-between">
            <h2 className="text-sm font-semibold text-slate-900">Report Output: {result.data_source}</h2>
            <Badge variant="info">{String(result.summary.row_count)} rows</Badge>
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
      )}
    </div>
  );
}
