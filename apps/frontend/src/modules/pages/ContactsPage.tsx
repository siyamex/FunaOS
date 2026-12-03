import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { ColumnDef } from '@tanstack/react-table';
import { Download, FileText, Pencil, Plus } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { DataTable } from '@/components/ui/DataTable';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useQuickCreateTrigger } from '@/lib/useQuickCreateTrigger';
import { useAppStore } from '@/store/useAppStore';

interface ContactRow {
  id: string;
  type: string;
  name: string;
  email: string | null;
  phone: string | null;
  is_customer: boolean;
  is_supplier: boolean;
  currency_code: string;
  payment_terms_days: number;
  credit_limit?: string;
}

interface ContactStatement {
  contact: ContactRow;
  summary: {
    open_receivable: string;
    open_payable: string;
    total_billed: string;
    total_paid: string;
    credit_limit: string;
    available_credit: string | null;
  };
  invoices: Array<{ id: string; invoice_number: string; invoice_type: string; status: string; grand_total: string; amount_due: string }>;
}

export function ContactsPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [open, setOpen] = useState(false);
  useQuickCreateTrigger(() => setOpen(true));
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [creditLimit, setCreditLimit] = useState('0');
  const [isCustomer, setIsCustomer] = useState(true);
  const [isSupplier, setIsSupplier] = useState(false);
  const [roleFilter, setRoleFilter] = useState('');
  const [statementContactId, setStatementContactId] = useState<string | null>(null);
  const [editContact, setEditContact] = useState<ContactRow | null>(null);
  const [editType, setEditType] = useState<'company' | 'individual'>('company');
  const [editName, setEditName] = useState('');
  const [editEmail, setEditEmail] = useState('');
  const [editPhone, setEditPhone] = useState('');
  const [editTerms, setEditTerms] = useState('30');
  const [editCredit, setEditCredit] = useState('0');
  const [editAddress, setEditAddress] = useState('');
  const [editCity, setEditCity] = useState('');
  const [editTaxId, setEditTaxId] = useState('');

  const { data: res } = useQuery({
    queryKey: ['contacts', roleFilter],
    queryFn: () => apiRequest<ContactRow[]>(roleFilter ? `/contacts?role=${encodeURIComponent(roleFilter)}` : '/contacts'),
  });

  const exportCsv = async () => {
    try {
      const qs = roleFilter ? `?role=${encodeURIComponent(roleFilter)}` : '';
      await apiDownload(`/contacts/export${qs}`, 'contacts.csv');
      addToast({ title: 'Contacts CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const { data: statementRes } = useQuery({
    queryKey: ['contact-statement', statementContactId],
    enabled: !!statementContactId,
    queryFn: () => apiRequest<ContactStatement>(`/contacts/${statementContactId}/statement`),
  });

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/contacts', {
        method: 'POST',
        body: JSON.stringify({
          type: 'company',
          name,
          email: email || null,
          phone: phone || null,
          is_customer: isCustomer,
          is_supplier: isSupplier,
          credit_limit: Number(creditLimit || 0),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['contacts'] });
      setOpen(false);
      setName('');
      setEmail('');
      setPhone('');
      addToast({ title: 'Contact created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const updateMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/contacts/${editContact!.id}`, {
        method: 'PATCH',
        body: JSON.stringify({
          type: editType,
          name: editName,
          email: editEmail || null,
          phone: editPhone || null,
          tax_id: editTaxId || null,
          address_line1: editAddress || null,
          city: editCity || null,
          payment_terms_days: Number(editTerms || 30),
          credit_limit: Number(editCredit || 0),
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['contacts'] });
      setEditContact(null);
      addToast({ title: 'Contact updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Update failed', description: e.message, variant: 'error' }),
  });

  const columns: ColumnDef<ContactRow>[] = [
    {
      accessorKey: 'name',
      header: 'Partner Name',
      cell: ({ row }) => (
        <div>
          <p className="font-medium text-slate-900">{row.original.name}</p>
          <p className="text-xs text-slate-500">{row.original.email || '—'}</p>
        </div>
      ),
    },
    {
      id: 'roles',
      header: 'Classification',
      cell: ({ row }) => (
        <div className="flex gap-1">
          {row.original.is_customer && <Badge variant="info">Customer</Badge>}
          {row.original.is_supplier && <Badge variant="warning">Supplier</Badge>}
        </div>
      ),
    },
    { accessorKey: 'phone', header: 'Phone', cell: ({ row }) => row.original.phone || '—' },
    {
      accessorKey: 'payment_terms_days',
      header: 'Terms',
      cell: ({ row }) => `Net ${row.original.payment_terms_days}d · ${row.original.currency_code}`,
    },
    {
      id: 'actions',
      header: '360 Ledger',
      cell: ({ row }) => (
        <div className="flex items-center gap-1.5">
          <Button
            size="sm"
            variant="ghost"
            onClick={() => {
              const c = row.original;
              setEditContact(c);
              setEditType((c.type as 'company' | 'individual') || 'company');
              setEditName(c.name);
              setEditEmail(c.email || '');
              setEditPhone(c.phone || '');
              setEditTerms(String(c.payment_terms_days ?? 30));
              setEditCredit(String(Number(c.credit_limit || 0)));
              setEditAddress('');
              setEditCity('');
              setEditTaxId('');
            }}
          >
            <Pencil className="h-3.5 w-3.5" /> Edit
          </Button>
          <Button size="sm" variant="outline" onClick={() => setStatementContactId(row.original.id)}>
            <FileText className="h-3.5 w-3.5" /> Statement
          </Button>
        </div>
      ),
    },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Contacts & Partners</h1>
          <p className="text-sm text-slate-500">Shared customer and supplier master directory.</p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <select
            aria-label="Filter contact role"
            value={roleFilter}
            onChange={(e) => setRoleFilter(e.target.value)}
            className="h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
          >
            <option value="">All Roles</option>
            <option value="customer">Customers</option>
            <option value="supplier">Suppliers</option>
          </select>
          <Button variant="outline" onClick={exportCsv}>
            <Download className="h-4 w-4" /> Export Contacts CSV
          </Button>
          <Button onClick={() => setOpen(true)}>
            <Plus className="h-4 w-4" /> New Contact
          </Button>
        </div>
      </div>

      <DataTable data={res?.data || []} columns={columns} searchPlaceholder="Search contacts..." />

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Create Contact">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="ct-name">Name</Label>
              <Input id="ct-name" value={name} onChange={(e) => setName(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="ct-email">Email</Label>
              <Input id="ct-email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="ct-phone">Phone</Label>
              <Input id="ct-phone" value={phone} onChange={(e) => setPhone(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="ct-credit">Customer Credit Limit (0 = Unlimited)</Label>
              <Input id="ct-credit" type="number" min="0" value={creditLimit} onChange={(e) => setCreditLimit(e.target.value)} />
            </div>
            <div className="flex gap-4 text-xs">
              <label className="flex items-center gap-1.5">
                <input type="checkbox" checked={isCustomer} onChange={(e) => setIsCustomer(e.target.checked)} />
                Customer
              </label>
              <label className="flex items-center gap-1.5">
                <input type="checkbox" checked={isSupplier} onChange={(e) => setIsSupplier(e.target.checked)} />
                Supplier
              </label>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button loading={createMutation.isPending} onClick={() => createMutation.mutate()}>Save Contact</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!editContact} onOpenChange={(o) => !o && setEditContact(null)}>
        <DialogContent title={`Edit Partner — ${editContact?.name ?? ''}`}>
          <div className="space-y-3 text-xs">
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="ect-type">Entity Type</Label>
                <select
                  id="ect-type"
                  value={editType}
                  onChange={(e) => setEditType(e.target.value as 'company' | 'individual')}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="company">Company</option>
                  <option value="individual">Individual</option>
                </select>
              </div>
              <div className="space-y-1">
                <Label htmlFor="ect-terms">Payment Terms (Days)</Label>
                <Input id="ect-terms" type="number" min="0" value={editTerms} onChange={(e) => setEditTerms(e.target.value)} />
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="ect-name">Name</Label>
              <Input id="ect-name" value={editName} onChange={(e) => setEditName(e.target.value)} />
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="ect-email">Email</Label>
                <Input id="ect-email" type="email" value={editEmail} onChange={(e) => setEditEmail(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="ect-phone">Phone</Label>
                <Input id="ect-phone" value={editPhone} onChange={(e) => setEditPhone(e.target.value)} />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="ect-tax">Tax / VAT ID</Label>
                <Input id="ect-tax" value={editTaxId} onChange={(e) => setEditTaxId(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="ect-credit">Credit Limit</Label>
                <Input id="ect-credit" type="number" min="0" value={editCredit} onChange={(e) => setEditCredit(e.target.value)} />
              </div>
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div className="space-y-1">
                <Label htmlFor="ect-addr">Street Address</Label>
                <Input id="ect-addr" value={editAddress} onChange={(e) => setEditAddress(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="ect-city">City</Label>
                <Input id="ect-city" value={editCity} onChange={(e) => setEditCity(e.target.value)} />
              </div>
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setEditContact(null)}>Cancel</Button>
              <Button loading={updateMutation.isPending} disabled={!editName.trim()} onClick={() => updateMutation.mutate()}>Update Partner</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!statementContactId} onOpenChange={(o) => !o && setStatementContactId(null)}>
        <DialogContent title={`${statementRes?.data.contact.name || 'Partner'} — 360 Statement`} className="max-w-lg">
          {statementRes?.data && (
            <div className="space-y-3 text-xs">
              <div className="grid grid-cols-2 gap-2">
                <Card className="p-3">
                  <p className="text-slate-500">Open Receivable</p>
                  <p className="text-sm font-bold text-slate-900">{statementRes.data.summary.open_receivable}</p>
                </Card>
                <Card className="p-3">
                  <p className="text-slate-500">Open Payable</p>
                  <p className="text-sm font-bold text-slate-900">{statementRes.data.summary.open_payable}</p>
                </Card>
                <Card className="p-3">
                  <p className="text-slate-500">Credit Limit</p>
                  <p className="text-sm font-bold text-slate-900">{statementRes.data.summary.credit_limit}</p>
                </Card>
                <Card className="p-3">
                  <p className="text-slate-500">Available Credit</p>
                  <p className="text-sm font-bold text-emerald-700">{statementRes.data.summary.available_credit ?? 'Unlimited'}</p>
                </Card>
              </div>
              <div className="max-h-48 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200 px-3">
                {statementRes.data.invoices.length === 0 ? (
                  <p className="py-3 text-slate-500">No invoices or bills recorded yet.</p>
                ) : (
                  statementRes.data.invoices.map((inv) => (
                    <div key={inv.id} className="flex items-center justify-between py-2">
                      <span className="font-mono font-semibold text-slate-800">{inv.invoice_number}</span>
                      <Badge>{inv.status}</Badge>
                      <span>Due: <strong>{Number(inv.amount_due).toFixed(2)}</strong></span>
                    </div>
                  ))
                )}
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
