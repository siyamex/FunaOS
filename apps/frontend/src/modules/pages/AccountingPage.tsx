import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Lock, Plus, RotateCcw } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useQuickCreateTrigger } from '@/lib/useQuickCreateTrigger';
import { useAppStore } from '@/store/useAppStore';

interface AccountingOverview {
  accounts: Array<{ id: string; code: string; name: string; type: string; is_system: boolean }>;
  journals: Array<{ id: string; code: string; name: string; type: string }>;
  fiscal_periods: Array<{ id: string; name: string; start_date: string; end_date: string; status: string }>;
  entries: Array<{
    id: string;
    entry_number: string;
    entry_date: string;
    reference: string | null;
    status: string;
    total_debit: string;
    total_credit: string;
    journal: { code: string; name: string };
    lines: Array<{ id: string; description: string; debit: string; credit: string; account: { code: string; name: string } }>;
  }>;
  fixed_assets: Array<{
    id: string;
    asset_code: string;
    name: string;
    acquisition_cost: string;
    accumulated_depreciation: string;
    status?: string;
    disposed_at?: string | null;
    disposal_amount?: string | null;
  }>;
  recurring_journals?: Array<{
    id: string;
    name: string;
    frequency: string;
    next_run_date: string;
    is_active: boolean;
    journal?: { code: string; name: string } | null;
  }>;
  currency_rates?: Array<{
    id: string;
    from_currency: string;
    to_currency: string;
    rate: string;
    effective_date: string;
  }>;
  payments: Array<{
    id: string;
    payment_number: string;
    direction: string;
    amount: string;
    payment_date: string;
  }>;
  bank_statement_lines: Array<{
    id: string;
    transaction_date: string;
    description: string;
    amount: string;
    is_reconciled: boolean;
    matched_payment?: { payment_number: string } | null;
  }>;
  budgets?: Array<{
    id: string;
    name: string;
    account?: { code: string; name: string } | null;
    start_date: string;
    end_date: string;
    budget_amount: string;
    actual_amount: string;
    variance_amount: string;
    utilization_percent: string;
  }>;
  aging?: {
    receivables: { buckets: Record<string, string>; total_due: string };
    payables: { buckets: Record<string, string>; total_due: string };
  };
  statements: {
    profit_and_loss: { revenue: string; expenses: string; net_profit: string };
    balance_sheet: { assets: string; liabilities: string; equity: string; current_earnings: string; is_balanced: boolean };
    cash_flow?: { cash_inflows: string; cash_outflows: string; net_cash_flow: string };
    trial_balance: {
      total_debit: string;
      total_credit: string;
      is_balanced: boolean;
      rows: Array<{ account_id: string; code: string; name: string; type: string; debit: string; credit: string }>;
    };
  };
}

export function AccountingPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [tab, setTab] = useState<'statements' | 'entries' | 'coa' | 'bank' | 'assets' | 'fx' | 'budgets'>('statements');
  const [jeOpen, setJeOpen] = useState(false);
  useQuickCreateTrigger(() => setJeOpen(true));
  const [debitAcc, setDebitAcc] = useState('');
  const [creditAcc, setCreditAcc] = useState('');
  const [amount, setAmount] = useState('1000');
  const [reference, setReference] = useState('Manual Adjustment');
  const [bankDesc, setBankDesc] = useState('Customer Wire Deposit');
  const [bankAmt, setBankAmt] = useState('1000');
  const [bankCsv, setBankCsv] = useState('2026-12-01,Customer Wire Deposit,PAY-0001,1000.00');
  const [matchPaymentId, setMatchPaymentId] = useState('');
  const [fxFrom, setFxFrom] = useState('USD');
  const [fxTo, setFxTo] = useState('MVR');
  const [fxRate, setFxRate] = useState('15.42');
  const [budgetName, setBudgetName] = useState('');
  const [budgetAccountId, setBudgetAccountId] = useState('');
  const [budgetAmount, setBudgetAmount] = useState('10000');
  const [extraJeLines, setExtraJeLines] = useState<Array<{ account_id: string; description: string; debit: string; credit: string }>>([]);
  const [accCode, setAccCode] = useState('');
  const [accName, setAccName] = useState('');
  const [accType, setAccType] = useState<'asset' | 'liability' | 'equity' | 'revenue' | 'expense'>('expense');
  const [faCode, setFaCode] = useState('');
  const [faName, setFaName] = useState('');
  const [faCost, setFaCost] = useState('5000');
  const [faMonths, setFaMonths] = useState('36');
  const [rjName, setRjName] = useState('');
  const [rjAmount, setRjAmount] = useState('1000');

  const { data: res } = useQuery({
    queryKey: ['accounting-overview'],
    queryFn: () => apiRequest<AccountingOverview>('/accounting/overview'),
  });

  const d = res?.data;

  const exportTrialBalance = async () => {
    try {
      await apiDownload('/accounting/trial-balance/export', 'trial-balance.csv');
      addToast({ title: 'Trial balance CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const exportGeneralLedger = async () => {
    try {
      await apiDownload('/accounting/entries/export', 'general-ledger.csv');
      addToast({ title: 'General ledger CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const createEntryMutation = useMutation({
    mutationFn: () => {
      const genJournal = d?.journals.find((j) => j.code === 'GEN') || d?.journals[0];
      return apiRequest('/accounting/entries', {
        method: 'POST',
        body: JSON.stringify({
          journal_id: genJournal?.id,
          entry_date: new Date().toISOString().slice(0, 10),
          reference,
          post_immediately: true,
          lines: [
            { account_id: debitAcc || d?.accounts[0]?.id, description: reference, debit: Number(amount), credit: 0 },
            { account_id: creditAcc || d?.accounts[8]?.id || d?.accounts[1]?.id, description: reference, debit: 0, credit: Number(amount) },
            ...extraJeLines
              .filter((l) => l.account_id && (Number(l.debit) > 0 || Number(l.credit) > 0))
              .map((l) => ({
                account_id: l.account_id,
                description: l.description || reference,
                debit: Number(l.debit || 0),
                credit: Number(l.credit || 0),
              })),
          ],
        }),
      });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      setJeOpen(false);
      setExtraJeLines([]);
      addToast({ title: 'Balanced journal entry posted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Posting rejected', description: e.message, variant: 'error' }),
  });

  const reverseMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/accounting/entries/${id}/reverse`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Reversal entry posted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Reversal failed', description: e.message, variant: 'error' }),
  });

  const closePeriodMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/accounting/periods/${id}/close`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Fiscal period locked', variant: 'success' });
    },
  });

  const depreciateMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/accounting/assets/${id}/depreciate`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Monthly depreciation posted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const addBankLineMutation = useMutation({
    mutationFn: () =>
      apiRequest('/accounting/bank-lines', {
        method: 'POST',
        body: JSON.stringify({
          transaction_date: new Date().toISOString().slice(0, 10),
          description: bankDesc,
          amount: Number(bankAmt),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Bank statement line imported', variant: 'success' });
    },
  });

  const reconcileMutation = useMutation({
    mutationFn: ({ lineId, paymentId }: { lineId: string; paymentId: string }) =>
      apiRequest(`/accounting/bank-lines/${lineId}/reconcile`, {
        method: 'POST',
        body: JSON.stringify({ payment_id: paymentId }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Bank line reconciled', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Reconciliation mismatch', description: e.message, variant: 'error' }),
  });

  const importCsvMutation = useMutation({
    mutationFn: () =>
      apiRequest<{ imported_count: number; matched_count: number }>('/accounting/bank-statements/import', {
        method: 'POST',
        body: JSON.stringify({ csv: bankCsv, auto_match: true }),
      }),
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({
        title: `Imported ${res.data.imported_count} line(s) (${res.data.matched_count} auto-matched)`,
        variant: 'success',
      });
    },
    onError: (e: Error) => addToast({ title: 'Bank CSV import failed', description: e.message, variant: 'error' }),
  });

  const autoMatchMutation = useMutation({
    mutationFn: () =>
      apiRequest<{ matched_count: number; remaining_unreconciled_count: number }>('/accounting/bank-statements/auto-match', {
        method: 'POST',
      }),
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({
        title: `Auto-matched ${res.data.matched_count} line(s)`,
        description: `${res.data.remaining_unreconciled_count} unreconciled remaining.`,
        variant: 'success',
      });
    },
    onError: (e: Error) => addToast({ title: 'Auto-match error', description: e.message, variant: 'error' }),
  });

  const saveFxMutation = useMutation({
    mutationFn: () =>
      apiRequest('/accounting/currency-rates', {
        method: 'POST',
        body: JSON.stringify({
          from_currency: fxFrom,
          to_currency: fxTo,
          rate: Number(fxRate),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'FX exchange rate saved', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'FX update failed', description: e.message, variant: 'error' }),
  });

  const saveBudgetMutation = useMutation({
    mutationFn: () => {
      const targetAcc = budgetAccountId || d?.accounts.find((a) => a.type === 'expense')?.id || d?.accounts[0]?.id;
      const year = new Date().getFullYear();
      return apiRequest('/accounting/budgets', {
        method: 'POST',
        body: JSON.stringify({
          account_id: targetAcc,
          name: budgetName,
          budget_amount: Number(budgetAmount),
          start_date: `${year}-01-01`,
          end_date: `${year}-12-31`,
        }),
      });
    },
    onSuccess: async () => {
      setBudgetName('');
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Account budget saved', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Budget error', description: e.message, variant: 'error' }),
  });

  const createAccountMutation = useMutation({
    mutationFn: () =>
      apiRequest('/accounting/accounts', {
        method: 'POST',
        body: JSON.stringify({ code: accCode, name: accName, type: accType }),
      }),
    onSuccess: async () => {
      setAccCode('');
      setAccName('');
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'GL Account created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Account error', description: e.message, variant: 'error' }),
  });

  const createAssetMutation = useMutation({
    mutationFn: () =>
      apiRequest('/accounting/assets', {
        method: 'POST',
        body: JSON.stringify({
          asset_code: faCode,
          name: faName,
          acquisition_date: new Date().toISOString().slice(0, 10),
          acquisition_cost: Number(faCost),
          salvage_value: 0,
          useful_life_months: Number(faMonths || 36),
        }),
      }),
    onSuccess: async () => {
      setFaCode('');
      setFaName('');
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Fixed asset registered', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Asset error', description: e.message, variant: 'error' }),
  });

  const disposeAssetMutation = useMutation({
    mutationFn: ({ id, disposal_amount }: { id: string; disposal_amount: number }) =>
      apiRequest(`/accounting/assets/${id}/dispose`, {
        method: 'POST',
        body: JSON.stringify({ disposal_amount }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Asset disposed & GL settled', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Disposal failed', description: e.message, variant: 'error' }),
  });

  const depreciateAllMutation = useMutation({
    mutationFn: () =>
      apiRequest<{ depreciated_count: number; skipped_count: number }>('/accounting/assets/depreciate-all', {
        method: 'POST',
        body: JSON.stringify({}),
      }),
    onSuccess: async (res) => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({
        title: `Depreciated ${res.data.depreciated_count} asset(s)`,
        description: res.data.skipped_count > 0 ? `${res.data.skipped_count} already processed or fully depreciated.` : undefined,
        variant: 'success',
      });
    },
    onError: (e: Error) => addToast({ title: 'Batch depreciation failed', description: e.message, variant: 'error' }),
  });

  const createRecurringMutation = useMutation({
    mutationFn: () => {
      const genJournal = d?.journals.find((j) => j.code === 'GEN') || d?.journals[0];
      const expAcc = d?.accounts.find((a) => a.type === 'expense') || d?.accounts[0];
      const bankAcc = d?.accounts.find((a) => a.code === '1010') || d?.accounts[1] || d?.accounts[0];
      return apiRequest('/accounting/recurring', {
        method: 'POST',
        body: JSON.stringify({
          journal_id: genJournal?.id,
          name: rjName,
          frequency: 'monthly',
          next_run_date: new Date().toISOString().slice(0, 10),
          lines: [
            { account_id: expAcc?.id, description: rjName, debit: Number(rjAmount), credit: 0 },
            { account_id: bankAcc?.id, description: rjName, debit: 0, credit: Number(rjAmount) },
          ],
        }),
      });
    },
    onSuccess: async () => {
      setRjName('');
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Recurring schedule saved', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Recurring error', description: e.message, variant: 'error' }),
  });

  const runRecurringMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/accounting/recurring/${id}/run`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['accounting-overview'] });
      addToast({ title: 'Recurring journal executed', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Execution failed', description: e.message, variant: 'error' }),
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Double-Entry Accounting & Statements</h1>
          <p className="text-sm text-slate-500">Immutable General Ledger, Chart of Accounts, Period Locks, Assets & Financial Statements.</p>
        </div>
        <Button onClick={() => setJeOpen(true)}>
          <Plus className="h-4 w-4" /> Post Journal Entry
        </Button>
      </div>

      <div className="flex flex-wrap gap-2 border-b border-slate-200 pb-2">
        {[
          { id: 'statements', label: 'Financial Statements' },
          { id: 'entries', label: 'General Ledger Entries' },
          { id: 'coa', label: 'Chart of Accounts & Periods' },
          { id: 'bank', label: 'Bank Reconciliation' },
          { id: 'assets', label: 'Fixed Assets' },
          { id: 'fx', label: 'FX Rates' },
          { id: 'budgets', label: 'Budgets & Variance' },
        ].map((t) => (
          <Button key={t.id} size="sm" variant={tab === t.id ? 'primary' : 'ghost'} onClick={() => setTab(t.id as typeof tab)}>
            {t.label}
          </Button>
        ))}
      </div>

      {tab === 'statements' && d && (
        <div className="space-y-6">
          <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
            <Card className="p-5 space-y-2 text-xs">
              <h2 className="text-sm font-semibold text-slate-900">Profit & Loss Statement</h2>
              <div className="flex justify-between pt-2"><span>Total Revenue</span><strong>{Number(d.statements.profit_and_loss.revenue).toFixed(2)}</strong></div>
              <div className="flex justify-between"><span>Total Expenses</span><strong>{Number(d.statements.profit_and_loss.expenses).toFixed(2)}</strong></div>
              <div className="flex justify-between border-t border-slate-200 pt-2 text-sm font-bold text-slate-900">
                <span>Net Profit</span><span>{Number(d.statements.profit_and_loss.net_profit).toFixed(2)}</span>
              </div>
            </Card>

            <Card className="p-5 space-y-2 text-xs">
              <div className="flex items-center justify-between">
                <h2 className="text-sm font-semibold text-slate-900">Balance Sheet Summary</h2>
                <Badge variant={d.statements.balance_sheet.is_balanced ? 'success' : 'danger'}>
                  {d.statements.balance_sheet.is_balanced ? 'Balanced' : 'Out of Balance'}
                </Badge>
              </div>
              <div className="flex justify-between pt-2"><span>Total Assets</span><strong>{Number(d.statements.balance_sheet.assets).toFixed(2)}</strong></div>
              <div className="flex justify-between"><span>Total Liabilities</span><strong>{Number(d.statements.balance_sheet.liabilities).toFixed(2)}</strong></div>
              <div className="flex justify-between"><span>Equity + Current Earnings</span><strong>{(Number(d.statements.balance_sheet.equity) + Number(d.statements.balance_sheet.current_earnings)).toFixed(2)}</strong></div>
            </Card>

            <Card className="p-5 space-y-2 text-xs">
              <h2 className="text-sm font-semibold text-slate-900">Cash Flow Statement</h2>
              <div className="flex justify-between pt-2"><span>Cash Inflows</span><strong className="text-emerald-700">+{Number(d.statements.cash_flow?.cash_inflows ?? 0).toFixed(2)}</strong></div>
              <div className="flex justify-between"><span>Cash Outflows</span><strong className="text-rose-700">-{Number(d.statements.cash_flow?.cash_outflows ?? 0).toFixed(2)}</strong></div>
              <div className="flex justify-between border-t border-slate-200 pt-2 text-sm font-bold text-slate-900">
                <span>Net Cash Flow</span><span>{Number(d.statements.cash_flow?.net_cash_flow ?? 0).toFixed(2)}</span>
              </div>
            </Card>
          </div>

          {d.aging && (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
              {[
                { label: 'Accounts Receivable (AR) Aging', data: d.aging.receivables },
                { label: 'Accounts Payable (AP) Aging', data: d.aging.payables },
              ].map((panel) => (
                <Card key={panel.label} className="p-5 space-y-2 text-xs">
                  <div className="flex items-center justify-between">
                    <h2 className="text-sm font-semibold text-slate-900">{panel.label}</h2>
                    <Badge variant="neutral">Total Due: {Number(panel.data.total_due).toFixed(2)}</Badge>
                  </div>
                  <div className="grid grid-cols-5 gap-2 pt-2 text-center">
                    {[
                      ['Current', panel.data.buckets.current],
                      ['1-30d', panel.data.buckets.days_1_30],
                      ['31-60d', panel.data.buckets.days_31_60],
                      ['61-90d', panel.data.buckets.days_61_90],
                      ['90+d', panel.data.buckets.days_90_plus],
                    ].map(([lbl, val]) => (
                      <div key={String(lbl)} className="rounded-lg border border-slate-100 bg-slate-50 p-2">
                        <div className="text-[10px] uppercase text-slate-500">{lbl}</div>
                        <div className="mt-0.5 font-mono font-semibold text-slate-900">{Number(val ?? 0).toFixed(2)}</div>
                      </div>
                    ))}
                  </div>
                </Card>
              ))}
            </div>
          )}

          <Card className="p-5">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-sm font-semibold text-slate-900">Trial Balance</h2>
              <div className="flex flex-wrap items-center gap-2">
                <Button size="sm" variant="outline" onClick={exportTrialBalance}>
                  <Download className="h-3.5 w-3.5" /> Export Trial Balance CSV
                </Button>
                <Badge variant={d.statements.trial_balance.is_balanced ? 'success' : 'danger'}>
                  Dr {Number(d.statements.trial_balance.total_debit).toFixed(2)} / Cr {Number(d.statements.trial_balance.total_credit).toFixed(2)}
                </Badge>
              </div>
            </div>
            <div className="divide-y divide-slate-100 text-xs">
              {d.statements.trial_balance.rows.length === 0 ? (
                <p className="py-4 text-slate-500">No posted ledger entries yet.</p>
              ) : (
                d.statements.trial_balance.rows.map((r) => (
                  <div key={r.account_id} className="grid grid-cols-4 py-2">
                    <span className="font-mono font-semibold text-slate-800">{r.code}</span>
                    <span className="col-span-1 text-slate-700">{r.name}</span>
                    <span className="text-right font-mono">{Number(r.debit).toFixed(2)}</span>
                    <span className="text-right font-mono">{Number(r.credit).toFixed(2)}</span>
                  </div>
                ))
              )}
            </div>
          </Card>
        </div>
      )}

      {tab === 'entries' && d && (
        <div className="space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-sm font-semibold text-slate-900">Posted &amp; Draft Journal Entries</h2>
            <Button size="sm" variant="outline" onClick={exportGeneralLedger}>
              <Download className="h-3.5 w-3.5" /> Export General Ledger CSV
            </Button>
          </div>
          <Card className="p-4 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-sm font-semibold text-slate-900">Recurring Journal Schedules</h2>
              <div className="flex flex-wrap items-center gap-2">
                <Input value={rjName} onChange={(e) => setRjName(e.target.value)} placeholder="Monthly Accrual Name" className="h-8 w-44 text-xs" />
                <Input type="number" value={rjAmount} onChange={(e) => setRjAmount(e.target.value)} className="h-8 w-24 text-xs" />
                <Button size="sm" disabled={!rjName.trim()} loading={createRecurringMutation.isPending} onClick={() => createRecurringMutation.mutate()}>
                  <Plus className="h-3.5 w-3.5" /> Add Schedule
                </Button>
              </div>
            </div>
            {(d.recurring_journals || []).length > 0 && (
              <div className="divide-y divide-slate-100 text-xs">
                {(d.recurring_journals || []).map((rj) => (
                  <div key={rj.id} className="flex items-center justify-between py-2">
                    <span>
                      <strong>{rj.name}</strong> ({rj.frequency}) · Next Run: {rj.next_run_date}
                    </span>
                    <Button size="sm" variant="outline" loading={runRecurringMutation.isPending} onClick={() => runRecurringMutation.mutate(rj.id)}>
                      Run Now
                    </Button>
                  </div>
                ))}
              </div>
            )}
          </Card>

          {d.entries.map((je) => (
            <Card key={je.id} className="p-4 space-y-2">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                  <span className="font-mono text-sm font-bold text-slate-900">{je.entry_number}</span>
                  <Badge variant={je.status === 'posted' ? 'success' : je.status === 'reversed' ? 'warning' : 'neutral'}>{je.status}</Badge>
                  <span className="text-xs text-slate-500">{je.entry_date} · {je.reference}</span>
                </div>
                {je.status === 'posted' && (
                  <Button size="sm" variant="outline" onClick={() => reverseMutation.mutate(je.id)}>
                    <RotateCcw className="h-3.5 w-3.5" /> Reverse Entry
                  </Button>
                )}
              </div>
              <div className="divide-y divide-slate-100 text-xs">
                {je.lines.map((l) => (
                  <div key={l.id} className="grid grid-cols-4 py-1.5">
                    <span className="font-mono text-slate-700">{l.account.code} {l.account.name}</span>
                    <span className="text-slate-500">{l.description}</span>
                    <span className="text-right font-mono">{Number(l.debit) > 0 ? Number(l.debit).toFixed(2) : '—'}</span>
                    <span className="text-right font-mono">{Number(l.credit) > 0 ? Number(l.credit).toFixed(2) : '—'}</span>
                  </div>
                ))}
              </div>
            </Card>
          ))}
        </div>
      )}

      {tab === 'coa' && d && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-5 lg:col-span-2">
            <h2 className="mb-3 text-sm font-semibold text-slate-900">Chart of Accounts</h2>
            <div className="divide-y divide-slate-100 text-xs">
              {d.accounts.map((a) => (
                <div key={a.id} className="flex items-center justify-between py-2">
                  <div>
                    <span className="font-mono font-bold text-slate-900">{a.code}</span> — {a.name}
                  </div>
                  <Badge variant="info">{a.type}</Badge>
                </div>
              ))}
            </div>
          </Card>

          <div className="space-y-4">
            <Card className="p-5 space-y-3">
              <h2 className="text-sm font-semibold text-slate-900">New GL Account</h2>
              <div className="grid grid-cols-2 gap-2">
                <Input value={accCode} onChange={(e) => setAccCode(e.target.value)} placeholder="Code (6200)" />
                <select
                  value={accType}
                  onChange={(e) => setAccType(e.target.value as typeof accType)}
                  className="h-9 rounded-lg border border-slate-200 bg-white px-2 text-xs"
                >
                  <option value="asset">asset</option>
                  <option value="liability">liability</option>
                  <option value="equity">equity</option>
                  <option value="revenue">revenue</option>
                  <option value="expense">expense</option>
                </select>
              </div>
              <Input value={accName} onChange={(e) => setAccName(e.target.value)} placeholder="Account Name" />
              <Button className="w-full" size="sm" disabled={!accCode.trim() || !accName.trim()} loading={createAccountMutation.isPending} onClick={() => createAccountMutation.mutate()}>
                Add GL Account
              </Button>
            </Card>

            <Card className="p-5 space-y-3">
              <h2 className="text-sm font-semibold text-slate-900">Fiscal Periods</h2>
            {d.fiscal_periods.map((p) => (
              <div key={p.id} className="flex items-center justify-between rounded-lg border border-slate-200 p-3 text-xs">
                <div>
                  <p className="font-semibold text-slate-900">{p.name}</p>
                  <p className="text-slate-500">{p.start_date} to {p.end_date}</p>
                </div>
                {p.status === 'open' ? (
                  <Button size="sm" variant="outline" onClick={() => closePeriodMutation.mutate(p.id)}>
                    <Lock className="h-3 w-3" /> Lock
                  </Button>
                ) : (
                  <Badge variant="danger">Locked</Badge>
                )}
              </div>
            ))}
          </Card>
          </div>
        </div>
      )}

      {tab === 'bank' && d && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-5 lg:col-span-2 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-sm font-semibold text-slate-900">Bank Statement Lines</h2>
              <Button
                size="sm"
                variant="outline"
                loading={autoMatchMutation.isPending}
                onClick={() => autoMatchMutation.mutate()}
              >
                Auto-Match Statements
              </Button>
            </div>
            <div className="divide-y divide-slate-100 text-xs">
              {d.bank_statement_lines.length === 0 ? (
                <p className="py-4 text-slate-500">Import a bank statement line to begin reconciliation.</p>
              ) : (
                d.bank_statement_lines.map((line) => (
                  <div key={line.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                    <div>
                      <p className="font-medium text-slate-900">{line.description}</p>
                      <p className="text-slate-500">{line.transaction_date} · Amount: <strong>{Number(line.amount).toFixed(2)}</strong></p>
                    </div>
                    {line.is_reconciled ? (
                      <Badge variant="success">Reconciled ({line.matched_payment?.payment_number})</Badge>
                    ) : (
                      <div className="flex items-center gap-2">
                        <select
                          value={matchPaymentId || d.payments[0]?.id || ''}
                          onChange={(e) => setMatchPaymentId(e.target.value)}
                          className="h-8 rounded border border-slate-200 bg-white px-2 text-xs"
                        >
                          {d.payments.map((p) => (
                            <option key={p.id} value={p.id}>{p.payment_number} ({p.direction === 'inbound' ? '+' : '-'}{Number(p.amount).toFixed(2)})</option>
                          ))}
                        </select>
                        <Button
                          size="sm"
                          disabled={d.payments.length === 0}
                          onClick={() => reconcileMutation.mutate({ lineId: line.id, paymentId: matchPaymentId || d.payments[0]?.id })}
                        >
                          Match
                        </Button>
                      </div>
                    )}
                  </div>
                ))
              )}
            </div>
          </Card>

          <div className="space-y-4">
            <Card className="p-5 space-y-3">
              <h2 className="text-sm font-semibold text-slate-900">Import Bank Line</h2>
              <div className="space-y-1">
                <Label htmlFor="bk-desc">Description</Label>
                <Input id="bk-desc" value={bankDesc} onChange={(e) => setBankDesc(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="bk-amt">Signed Amount (+ deposit / - withdrawal)</Label>
                <Input id="bk-amt" type="number" value={bankAmt} onChange={(e) => setBankAmt(e.target.value)} />
              </div>
              <Button className="w-full" loading={addBankLineMutation.isPending} onClick={() => addBankLineMutation.mutate()}>
                Import Line
              </Button>
            </Card>

            <Card className="p-5 space-y-3">
              <h2 className="text-sm font-semibold text-slate-900">Bulk Bank CSV Import</h2>
              <div className="space-y-1">
                <Label htmlFor="bk-csv">CSV Rows (date,description,reference,amount)</Label>
                <textarea
                  id="bk-csv"
                  rows={3}
                  value={bankCsv}
                  onChange={(e) => setBankCsv(e.target.value)}
                  className="w-full rounded-lg border border-slate-200 p-2 font-mono text-xs"
                />
              </div>
              <Button
                className="w-full"
                variant="outline"
                loading={importCsvMutation.isPending}
                onClick={() => importCsvMutation.mutate()}
              >
                Import CSV & Auto-Match
              </Button>
            </Card>
          </div>
        </div>
      )}

      {tab === 'assets' && d && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Register Fixed Asset</h2>
            <Input value={faCode} onChange={(e) => setFaCode(e.target.value)} placeholder="Asset Code (FA-001)" />
            <Input value={faName} onChange={(e) => setFaName(e.target.value)} placeholder="Asset Name" />
            <div className="grid grid-cols-2 gap-2">
              <Input type="number" value={faCost} onChange={(e) => setFaCost(e.target.value)} placeholder="Cost" />
              <Input type="number" value={faMonths} onChange={(e) => setFaMonths(e.target.value)} placeholder="Life (mo)" />
            </div>
            <Button className="w-full" disabled={!faCode.trim() || !faName.trim()} loading={createAssetMutation.isPending} onClick={() => createAssetMutation.mutate()}>
              Register Fixed Asset
            </Button>
          </Card>
          <div className="space-y-3 lg:col-span-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-sm font-semibold text-slate-900">Fixed Asset Register ({d.fixed_assets.length})</h2>
              <Button
                size="sm"
                variant="outline"
                disabled={d.fixed_assets.filter((a) => a.status !== 'disposed').length === 0}
                loading={depreciateAllMutation.isPending}
                onClick={() => depreciateAllMutation.mutate()}
              >
                Depreciate All Due
              </Button>
            </div>
            {d.fixed_assets.length === 0 ? (
              <Card className="p-6 text-center text-xs text-slate-500">No fixed assets registered yet.</Card>
            ) : (
              d.fixed_assets.map((asset) => (
                <Card key={asset.id} className="p-4 flex flex-wrap items-center justify-between gap-2 text-xs">
                  <div>
                    <div className="flex items-center gap-2">
                      <p className="font-semibold text-slate-900">{asset.asset_code} — {asset.name}</p>
                      {asset.status && <Badge variant={asset.status === 'disposed' ? 'neutral' : 'info'}>{asset.status}</Badge>}
                    </div>
                    <p className="text-slate-500">Cost: {Number(asset.acquisition_cost).toFixed(2)} · Accum Dep: {Number(asset.accumulated_depreciation).toFixed(2)}</p>
                  </div>
                  {asset.status !== 'disposed' && (
                    <div className="flex flex-wrap gap-2">
                      <Button size="sm" variant="outline" onClick={() => depreciateMutation.mutate(asset.id)}>
                        Run Monthly Depreciation
                      </Button>
                      <Button size="sm" variant="danger" onClick={() => disposeAssetMutation.mutate({ id: asset.id, disposal_amount: 0 })}>
                        Dispose
                      </Button>
                    </div>
                  )}
                </Card>
              ))
            )}
          </div>
        </div>
      )}

      {tab === 'fx' && d && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Set Exchange Rate</h2>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="fx-from">From (ISO 3)</Label>
                <Input id="fx-from" maxLength={3} value={fxFrom} onChange={(e) => setFxFrom(e.target.value.toUpperCase())} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="fx-to">To (ISO 3)</Label>
                <Input id="fx-to" maxLength={3} value={fxTo} onChange={(e) => setFxTo(e.target.value.toUpperCase())} />
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="fx-rate">Rate (1 {fxFrom} = ? {fxTo})</Label>
              <Input id="fx-rate" type="number" step="0.0001" value={fxRate} onChange={(e) => setFxRate(e.target.value)} />
            </div>
            <Button className="w-full" loading={saveFxMutation.isPending} onClick={() => saveFxMutation.mutate()}>
              Save Currency Rate
            </Button>
          </Card>

          <Card className="p-5 lg:col-span-2">
            <h2 className="mb-3 text-sm font-semibold text-slate-900">Configured Multi-Currency FX Rates</h2>
            <div className="divide-y divide-slate-100 text-xs">
              {(d.currency_rates || []).length === 0 ? (
                <p className="py-4 text-slate-500">No exchange rates configured for this company yet.</p>
              ) : (
                (d.currency_rates || []).map((r) => (
                  <div key={r.id} className="flex items-center justify-between py-2.5">
                    <span className="font-mono font-semibold text-slate-900">{r.from_currency} → {r.to_currency}</span>
                    <span className="font-mono text-slate-700">1 {r.from_currency} = {Number(r.rate).toFixed(4)} {r.to_currency}</span>
                    <span className="text-slate-500">Effective {r.effective_date}</span>
                  </div>
                ))
              )}
            </div>
          </Card>
        </div>
      )}

      {tab === 'budgets' && d && (
        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          <Card className="p-5 space-y-3">
            <h2 className="text-sm font-semibold text-slate-900">Create Annual Account Budget</h2>
            <div className="space-y-1">
              <Label htmlFor="bg-name">Budget Name</Label>
              <Input id="bg-name" value={budgetName} onChange={(e) => setBudgetName(e.target.value)} placeholder="FY2026 Travel Cap" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="bg-acc">GL Account</Label>
              <select
                id="bg-acc"
                value={budgetAccountId || d.accounts.find((a) => a.type === 'expense')?.id || d.accounts[0]?.id || ''}
                onChange={(e) => setBudgetAccountId(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {d.accounts.map((a) => (
                  <option key={a.id} value={a.id}>{a.code} — {a.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="bg-amt">Budget Amount</Label>
              <Input id="bg-amt" type="number" value={budgetAmount} onChange={(e) => setBudgetAmount(e.target.value)} />
            </div>
            <Button className="w-full" loading={saveBudgetMutation.isPending} disabled={!budgetName.trim()} onClick={() => saveBudgetMutation.mutate()}>
              Save Budget
            </Button>
          </Card>

          <Card className="p-5 lg:col-span-2">
            <h2 className="mb-3 text-sm font-semibold text-slate-900">Budget vs Actuals Variance</h2>
            <div className="divide-y divide-slate-100 text-xs">
              {(d.budgets || []).length === 0 ? (
                <p className="py-4 text-slate-500">No budgets configured yet.</p>
              ) : (
                (d.budgets || []).map((b) => (
                  <div key={b.id} className="grid grid-cols-5 items-center py-2.5">
                    <div>
                      <p className="font-semibold text-slate-900">{b.name}</p>
                      <p className="text-slate-500">{b.account?.code} {b.account?.name}</p>
                    </div>
                    <span className="font-mono">Budget: {Number(b.budget_amount).toFixed(2)}</span>
                    <span className="font-mono">Actual: {Number(b.actual_amount).toFixed(2)}</span>
                    <span className={`font-mono font-semibold ${Number(b.variance_amount) >= 0 ? 'text-emerald-700' : 'text-rose-700'}`}>
                      Var: {Number(b.variance_amount).toFixed(2)}
                    </span>
                    <span className="text-right font-mono">{b.utilization_percent}% used</span>
                  </div>
                ))
              )}
            </div>
          </Card>
        </div>
      )}

      <Dialog open={jeOpen} onOpenChange={setJeOpen}>
        <DialogContent title="Post Balanced Journal Entry">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="je-dr">Debit Account</Label>
              <select
                id="je-dr"
                value={debitAcc || d?.accounts[0]?.id || ''}
                onChange={(e) => setDebitAcc(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(d?.accounts || []).map((a) => (
                  <option key={a.id} value={a.id}>{a.code} — {a.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="je-cr">Credit Account</Label>
              <select
                id="je-cr"
                value={creditAcc || d?.accounts[8]?.id || d?.accounts[1]?.id || ''}
                onChange={(e) => setCreditAcc(e.target.value)}
                className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
              >
                {(d?.accounts || []).map((a) => (
                  <option key={a.id} value={a.id}>{a.code} — {a.name}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="je-amt">Amount</Label>
              <Input id="je-amt" type="number" value={amount} onChange={(e) => setAmount(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="je-ref">Reference</Label>
              <Input id="je-ref" value={reference} onChange={(e) => setReference(e.target.value)} />
            </div>
            {extraJeLines.map((leg, idx) => (
              <div key={idx} className="grid grid-cols-5 items-end gap-1.5 rounded-lg border border-slate-200 p-2 text-xs">
                <select
                  value={leg.account_id}
                  onChange={(e) => setExtraJeLines((prev) => prev.map((r, i) => (i === idx ? { ...r, account_id: e.target.value } : r)))}
                  className="col-span-2 h-8 rounded border border-slate-200 bg-white px-2 text-xs"
                >
                  {(d?.accounts || []).map((a) => (
                    <option key={a.id} value={a.id}>{a.code} — {a.name}</option>
                  ))}
                </select>
                <Input type="number" placeholder="Dr" value={leg.debit} onChange={(e) => setExtraJeLines((prev) => prev.map((r, i) => (i === idx ? { ...r, debit: e.target.value } : r)))} />
                <Input type="number" placeholder="Cr" value={leg.credit} onChange={(e) => setExtraJeLines((prev) => prev.map((r, i) => (i === idx ? { ...r, credit: e.target.value } : r)))} />
                <Button size="sm" variant="ghost" onClick={() => setExtraJeLines((prev) => prev.filter((_, i) => i !== idx))}>Del</Button>
              </div>
            ))}
            <Button
              type="button"
              size="sm"
              variant="outline"
              onClick={() => setExtraJeLines((prev) => [...prev, { account_id: d?.accounts[0]?.id || '', description: reference, debit: '0', credit: '0' }])}
            >
              <Plus className="h-3.5 w-3.5" /> Add Leg
            </Button>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setJeOpen(false)}>Cancel</Button>
              <Button loading={createEntryMutation.isPending} onClick={() => createEntryMutation.mutate()}>Post Entry</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
