import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, PauseCircle, PlayCircle, Plus } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface SaasOverview {
  current_subscription: { plan_code: string; status: string; max_users: number; max_companies: number; monthly_price: string };
  usage: { users: number; companies: number; enabled_modules: number };
  tenants: Array<{ id: string; name: string; slug: string; plan: string; status: string }>;
}

export function SaasAdminPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [tenantName, setTenantName] = useState('');
  const [companyName, setCompanyName] = useState('');
  const [companyCode, setCompanyCode] = useState('HQ');
  const [adminName, setAdminName] = useState('');
  const [adminEmail, setAdminEmail] = useState('');
  const [adminPassword, setAdminPassword] = useState('Tenant@12345');
  const [planCode, setPlanCode] = useState<'starter' | 'growth' | 'enterprise'>('growth');

  const { data: res } = useQuery({
    queryKey: ['saas-overview'],
    queryFn: () => apiRequest<SaasOverview>('/saas/overview'),
  });

  const provisionMutation = useMutation({
    mutationFn: () =>
      apiRequest('/saas/tenants', {
        method: 'POST',
        body: JSON.stringify({
          tenant_name: tenantName,
          company_name: companyName,
          company_code: companyCode,
          currency_code: 'USD',
          admin_name: adminName,
          admin_email: adminEmail,
          admin_password: adminPassword,
          plan_code: planCode,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['saas-overview'] });
      setTenantName('');
      setCompanyName('');
      setAdminName('');
      setAdminEmail('');
      addToast({ title: 'Tenant provisioned atomically', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Provisioning error', description: e.message, variant: 'error' }),
  });

  const statusMutation = useMutation({
    mutationFn: ({ id, status }: { id: string; status: 'active' | 'suspended' }) =>
      apiRequest(`/saas/tenants/${id}/status`, {
        method: 'PATCH',
        body: JSON.stringify({ status }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['saas-overview'] });
      addToast({ title: 'Tenant status updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed', description: e.message, variant: 'error' }),
  });

  const planMutation = useMutation({
    mutationFn: ({ id, plan }: { id: string; plan: string }) =>
      apiRequest(`/saas/tenants/${id}/plan`, {
        method: 'POST',
        body: JSON.stringify({ plan_code: plan }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['saas-overview'] });
      addToast({ title: 'Subscription plan updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Plan switch failed', description: e.message, variant: 'error' }),
  });

  const exportTenant = async (id: string, slug: string) => {
    try {
      const resp = await apiRequest<Record<string, unknown>>(`/saas/tenants/${id}/export`);
      const blob = new Blob([JSON.stringify(resp.data, null, 2)], { type: 'application/json' });
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `${slug}-export.json`;
      a.click();
      URL.revokeObjectURL(url);
      addToast({ title: `Exported ${slug} portability bundle`, variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const d = res?.data;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold tracking-tight text-slate-900">SaaS Provisioning & Subscriptions</h1>
        <p className="text-sm text-slate-500">Manage tenant subscriptions, quota limits, and automated multi-tenant provisioning.</p>
      </div>

      {d && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <Card className="p-4 text-xs">
            <p className="text-slate-500">Active Plan</p>
            <p className="mt-1 text-lg font-bold capitalize text-slate-900">{d.current_subscription.plan_code}</p>
            <Badge variant="success" className="mt-1">${Number(d.current_subscription.monthly_price)}/mo</Badge>
          </Card>
          <Card className="p-4 text-xs">
            <p className="text-slate-500">User Quota</p>
            <p className="mt-1 text-lg font-bold text-slate-900">{d.usage.users} / {d.current_subscription.max_users}</p>
          </Card>
          <Card className="p-4 text-xs">
            <p className="text-slate-500">Company Quota</p>
            <p className="mt-1 text-lg font-bold text-slate-900">{d.usage.companies} / {d.current_subscription.max_companies}</p>
          </Card>
        </div>
      )}

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Card className="p-5 lg:col-span-2">
          <h2 className="mb-3 text-sm font-semibold text-slate-900">Provisioned Tenants</h2>
          <div className="divide-y divide-slate-100 text-xs">
            {(d?.tenants || []).map((t) => (
              <div key={t.id} className="flex items-center justify-between py-2.5">
                <div>
                  <p className="font-semibold text-slate-900">{t.name}</p>
                  <p className="font-mono text-slate-500">{t.slug}</p>
                </div>
                <div className="flex flex-wrap items-center gap-1.5">
                  <select
                    aria-label={`Plan for ${t.slug}`}
                    value={t.plan}
                    onChange={(e) => planMutation.mutate({ id: t.id, plan: e.target.value })}
                    className="h-7 rounded border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700"
                  >
                    <option value="starter">starter</option>
                    <option value="growth">growth</option>
                    <option value="enterprise">enterprise</option>
                  </select>
                  <Badge variant={t.status === 'active' ? 'success' : 'danger'}>{t.status}</Badge>
                  <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => exportTenant(t.id, t.slug)}
                    title="Export Tenant JSON Bundle"
                  >
                    <Download className="h-3.5 w-3.5" /> Export
                  </Button>
                  <Button
                    size="sm"
                    variant="ghost"
                    onClick={() => statusMutation.mutate({ id: t.id, status: t.status === 'active' ? 'suspended' : 'active' })}
                    title={t.status === 'active' ? 'Suspend Tenant' : 'Reactivate Tenant'}
                  >
                    {t.status === 'active' ? (
                      <>
                        <PauseCircle className="h-3.5 w-3.5 text-amber-600" /> Suspend
                      </>
                    ) : (
                      <>
                        <PlayCircle className="h-3.5 w-3.5 text-emerald-600" /> Activate
                      </>
                    )}
                  </Button>
                </div>
              </div>
            ))}
          </div>
        </Card>

        <Card className="p-5 space-y-3">
          <h2 className="text-sm font-semibold text-slate-900">Provision New Tenant</h2>
          <div className="space-y-1">
            <Label htmlFor="st-name">Tenant Name</Label>
            <Input id="st-name" value={tenantName} onChange={(e) => setTenantName(e.target.value)} />
          </div>
          <div className="grid grid-cols-2 gap-2">
            <div className="space-y-1">
              <Label htmlFor="st-cname">HQ Company</Label>
              <Input id="st-cname" value={companyName} onChange={(e) => setCompanyName(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="st-ccode">Code</Label>
              <Input id="st-ccode" value={companyCode} onChange={(e) => setCompanyCode(e.target.value)} />
            </div>
          </div>
          <div className="space-y-1">
            <Label htmlFor="st-aname">Admin Name</Label>
            <Input id="st-aname" value={adminName} onChange={(e) => setAdminName(e.target.value)} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="st-aemail">Admin Email</Label>
            <Input id="st-aemail" type="email" value={adminEmail} onChange={(e) => setAdminEmail(e.target.value)} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="st-apass">Initial Admin Password</Label>
            <Input id="st-apass" type="password" value={adminPassword} onChange={(e) => setAdminPassword(e.target.value)} />
          </div>
          <div className="space-y-1">
            <Label htmlFor="st-plan">Plan</Label>
            <select
              id="st-plan"
              value={planCode}
              onChange={(e) => setPlanCode(e.target.value as typeof planCode)}
              className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
            >
              <option value="starter">Starter ($49/mo)</option>
              <option value="growth">Growth ($199/mo)</option>
              <option value="enterprise">Enterprise ($599/mo)</option>
            </select>
          </div>
          <Button className="w-full" loading={provisionMutation.isPending} onClick={() => provisionMutation.mutate()}>
            <Plus className="h-3.5 w-3.5" /> Provision Tenant
          </Button>
        </Card>
      </div>
    </div>
  );
}
