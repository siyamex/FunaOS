import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, RotateCcw, Upload } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface ImportBatch {
  id: string;
  entity_type: string;
  status: string;
  total_rows: number;
  valid_rows: number;
  duplicate_rows: number;
  error_rows: number;
  committed_count: number;
  preview_payload: Array<{ row_number: number; status: string; error: string | null; data: Record<string, unknown> }>;
}

const SAMPLES: Record<'contacts' | 'products' | 'employees' | 'invoices', string> = {
  contacts: 'name,email,phone\nAtoll Logistics Pvt Ltd,hello@atolllogistics.example,+960-331-8899\n',
  products: 'sku,name,sale_price,cost_price\nHW-SCAN-01,Barcode Scanner USB,120,70\n',
  employees: 'employee_code,full_name,work_email,job_title,base_salary\nEMP-201,Sara Hassan,sara@funa.test,Operations Lead,4500\n',
  invoices: 'contact_email,invoice_number,description,total\nhello@atolllogistics.example,INV-IMP-01,Annual Support Contract,900\n',
};

export function DataImportPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [entityType, setEntityType] = useState<'contacts' | 'products' | 'employees' | 'invoices'>('contacts');
  const [csvText, setCsvText] = useState(SAMPLES.contacts);
  const [fieldMap, setFieldMap] = useState<Record<string, string>>({});
  const [previewBatch, setPreviewBatch] = useState<ImportBatch | null>(null);

  const detectedHeaders = (csvText.split(/\r?\n/)[0] || '')
    .split(',')
    .map((h) => h.trim())
    .filter(Boolean);

  const { data: batchesRes } = useQuery({
    queryKey: ['import-batches'],
    queryFn: () => apiRequest<ImportBatch[]>('/data-import/batches'),
  });

  const previewMutation = useMutation({
    mutationFn: () => {
      const cleanMap = Object.fromEntries(Object.entries(fieldMap).filter(([, v]) => v.trim() !== ''));
      return apiRequest<ImportBatch>('/data-import/preview', {
        method: 'POST',
        body: JSON.stringify({
          entity_type: entityType,
          csv_text: csvText,
          ...(Object.keys(cleanMap).length > 0 ? { field_map: cleanMap } : {}),
        }),
      });
    },
    onSuccess: async (res) => {
      setPreviewBatch(res.data);
      await queryClient.invalidateQueries({ queryKey: ['import-batches'] });
      addToast({ title: 'Import validated & previewed', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Preview failed', description: e.message, variant: 'error' }),
  });

  const commitMutation = useMutation({
    mutationFn: (id: string) => apiRequest<ImportBatch>(`/data-import/batches/${id}/commit`, { method: 'POST' }),
    onSuccess: async (res) => {
      setPreviewBatch(res.data);
      await queryClient.invalidateQueries({ queryKey: ['import-batches'] });
      await queryClient.invalidateQueries({ queryKey: ['contacts'] });
      await queryClient.invalidateQueries({ queryKey: ['products'] });
      addToast({ title: `Committed ${res.data.committed_count} records`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Commit failed', description: e.message, variant: 'error' }),
  });

  const rollbackMutation = useMutation({
    mutationFn: (id: string) => apiRequest<ImportBatch>(`/data-import/batches/${id}/rollback`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['import-batches'] });
      addToast({ title: 'Import batch rolled back cleanly', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Rollback failed', description: e.message, variant: 'error' }),
  });

  const exportReport = async (batch: ImportBatch) => {
    try {
      await apiDownload(`/data-import/batches/${batch.id}/export`, `import-batch-${batch.entity_type}.csv`);
      addToast({ title: 'Validation report CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold tracking-tight text-slate-900">Universal Data Migration Center</h1>
        <p className="text-sm text-slate-500">Validate CSV data, detect duplicates, inspect preview results, and safely commit imports.</p>
      </div>

      <Card className="p-5 space-y-3">
        <div className="flex flex-wrap items-end gap-4">
          <div className="space-y-1 max-w-xs flex-1">
            <Label htmlFor="imp-type">Target Module Entity</Label>
            <select
              id="imp-type"
              value={entityType}
              onChange={(e) => {
                const val = e.target.value as 'contacts' | 'products' | 'employees' | 'invoices';
                setEntityType(val);
                setCsvText(SAMPLES[val]);
                setFieldMap({});
              }}
              className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
            >
              <option value="contacts">Contacts (Customers &amp; Suppliers)</option>
              <option value="products">Products Catalog</option>
              <option value="employees">HR Employees</option>
              <option value="invoices">Draft Customer Invoices</option>
            </select>
          </div>
          <div className="space-y-1">
            <Label htmlFor="imp-file">Upload CSV File (Optional)</Label>
            <Input
              id="imp-file"
              type="file"
              accept=".csv,.txt"
              onChange={async (e) => {
                const file = e.target.files?.[0];
                if (file) {
                  setCsvText(await file.text());
                }
              }}
            />
          </div>
        </div>

        {detectedHeaders.length > 0 && (
          <div className="rounded-lg border border-slate-100 bg-slate-50 p-3 space-y-2 text-xs">
            <p className="font-semibold text-slate-700">Optional Column Field Mapping</p>
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
              {detectedHeaders.slice(0, 8).map((hdr) => (
                <div key={hdr} className="space-y-1">
                  <span className="font-mono text-[11px] text-slate-500">{hdr} →</span>
                  <Input
                    className="h-7 text-xs"
                    placeholder={hdr}
                    value={fieldMap[hdr] || ''}
                    onChange={(e) => setFieldMap({ ...fieldMap, [hdr]: e.target.value })}
                  />
                </div>
              ))}
            </div>
          </div>
        )}

        <div className="space-y-1">
          <Label htmlFor="imp-csv">CSV Input</Label>
          <textarea
            id="imp-csv"
            rows={5}
            value={csvText}
            onChange={(e) => setCsvText(e.target.value)}
            className="w-full rounded-lg border border-slate-200 p-2.5 font-mono text-xs focus:outline-none focus:ring-2 focus:ring-indigo-500"
          />
        </div>

        <Button loading={previewMutation.isPending} onClick={() => previewMutation.mutate()}>
          <Upload className="h-3.5 w-3.5" /> Validate & Preview Import
        </Button>
      </Card>

      {previewBatch && (
        <Card className="p-5 space-y-3 text-xs">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div className="flex items-center gap-2">
              <span className="text-sm font-semibold text-slate-900">Preview Summary</span>
              <Badge variant="success">{previewBatch.valid_rows} valid</Badge>
              <Badge variant="warning">{previewBatch.duplicate_rows} duplicates</Badge>
              <Badge variant="danger">{previewBatch.error_rows} errors</Badge>
            </div>
            <div className="flex flex-wrap items-center gap-2">
              <Button size="sm" variant="outline" onClick={() => exportReport(previewBatch)}>
                <Download className="h-3.5 w-3.5" /> Export Report CSV
              </Button>
              {previewBatch.status === 'previewed' && previewBatch.valid_rows > 0 && (
                <Button size="sm" loading={commitMutation.isPending} onClick={() => commitMutation.mutate(previewBatch.id)}>
                  <CheckCircle2 className="h-3.5 w-3.5" /> Commit Valid Rows
                </Button>
              )}
            </div>
          </div>
          <div className="divide-y divide-slate-100">
            {previewBatch.preview_payload.map((r) => (
              <div key={r.row_number} className="flex items-center justify-between py-2">
                <span className="font-mono text-slate-700">Row #{r.row_number}: {JSON.stringify(r.data)}</span>
                <Badge variant={r.status === 'valid' ? 'success' : r.status === 'duplicate' ? 'warning' : 'danger'}>
                  {r.error || r.status}
                </Badge>
              </div>
            ))}
          </div>
        </Card>
      )}

      {(batchesRes?.data || []).length > 0 && (
        <Card className="p-5">
          <h2 className="mb-2 text-sm font-semibold text-slate-900">Import Batch History</h2>
          <div className="divide-y divide-slate-100 text-xs">
            {batchesRes?.data.map((b) => (
              <div key={b.id} className="flex items-center justify-between py-2">
                <span className="font-semibold text-slate-800">{b.entity_type} · {b.total_rows} rows</span>
                <div className="flex items-center gap-2">
                  <Badge variant={b.status === 'committed' ? 'success' : b.status === 'rolled_back' ? 'warning' : 'info'}>{b.status} ({b.committed_count} imported)</Badge>
                  {b.status === 'committed' && (
                    <Button size="sm" variant="outline" loading={rollbackMutation.isPending} onClick={() => rollbackMutation.mutate(b.id)}>
                      <RotateCcw className="h-3.5 w-3.5" /> Rollback
                    </Button>
                  )}
                  <Button size="sm" variant="ghost" onClick={() => exportReport(b)}>
                    <Download className="h-3.5 w-3.5" /> CSV
                  </Button>
                </div>
              </div>
            ))}
          </div>
        </Card>
      )}
    </div>
  );
}
