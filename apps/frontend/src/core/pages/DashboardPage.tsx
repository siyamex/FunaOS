import { useQuery } from '@tanstack/react-query';
import { Link, useOutletContext } from 'react-router-dom';
import { Activity, ArrowUpRight, Blocks, Building2, DollarSign, Plus, ShieldCheck, TrendingUp, Users } from 'lucide-react';
import { Bar, BarChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { Badge } from '@/components/ui/Badge';
import { Card } from '@/components/ui/Card';
import { AppIcon, getAppVisualMeta } from '@/core/shell/IconMap';
import { apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';
import type { BootstrapData } from '@/types/core';

interface DashboardPayload {
  metrics: {
    users: number;
    companies: number;
    roles: number;
    enabled_modules: number;
  };
  business_kpis?: {
    revenue?: string;
    net_profit?: string;
    receivables_due?: string;
    overdue_invoices?: number;
    open_leads?: number;
    crm_pipeline_value?: string;
    active_subscriptions?: number;
    mrr?: string;
    employees_count?: number;
    open_tickets?: number;
    low_stock_items?: number;
  };
  activity_series: Array<{ date: string; events: number }>;
  recent_audit: Array<{
    id: number;
    event: string;
    actor_email: string | null;
    auditable_type: string | null;
    auditable_id: string | null;
    created_at: string;
  }>;
  recent_logins: Array<{
    id: number;
    email: string;
    status: string;
    ip_address: string | null;
    created_at: string;
  }>;
  system_health: {
    overall: string;
    php_version: string;
    laravel_version: string;
    checks: Record<string, { status: string; driver?: string }>;
  } | null;
}

export function DashboardPage() {
  const { bootstrap } = useOutletContext<{ bootstrap: BootstrapData }>();
  const recentPaths = useAppStore((s) => s.recentPaths);

  const { data: res, isLoading } = useQuery({
    queryKey: ['dashboard', bootstrap.active_company?.id],
    queryFn: () => apiRequest<DashboardPayload>('/dashboard'),
  });

  const d = res?.data;
  const navItems = bootstrap?.navigation ?? [];
  const featuredApps = navItems.filter((n) => n.path !== '/').slice(0, 8);
  const recentApps = recentPaths
    .map((p) => navItems.find((n) => n.path === p))
    .filter((item): item is NonNullable<typeof item> => Boolean(item));
  const quickWorkflows = [
    { label: 'Create Invoice', path: '/invoicing?create=1', basePath: '/invoicing', appKey: 'invoicing' },
    { label: 'Add Customer', path: '/contacts?create=1', basePath: '/contacts', appKey: 'contacts' },
    { label: 'Sales Pipeline', path: '/crm', basePath: '/crm', appKey: 'crm' },
    { label: 'Check Stock', path: '/inventory', basePath: '/inventory', appKey: 'inventory' },
    { label: 'Manage Modules', path: '/modules', basePath: '/modules', appKey: 'modules' },
  ].filter((q) => navItems.some((n) => n.path === q.basePath));

  return (
    <div className="space-y-6">
      <Card className="p-5 sm:p-6">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h1 className="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
              Workspace Overview
            </h1>
            <p className="mt-0.5 text-sm text-slate-500">
              Active entity: <span className="font-semibold text-slate-800">{bootstrap.active_company?.name}</span> ({bootstrap.active_company?.currency_code})
            </p>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {quickWorkflows.map((wf) => (
              <Link
                key={wf.path}
                to={wf.path}
                className="inline-flex items-center gap-1.5 rounded-xl border border-white/85 bg-white/75 px-3 py-1.5 text-xs font-semibold text-slate-700 shadow-[inset_0_1px_0_rgba(255,255,255,0.9)] transition hover:-translate-y-0.5 hover:bg-white hover:text-indigo-600"
              >
                <Plus className="h-3.5 w-3.5 text-indigo-500" />
                {wf.label}
              </Link>
            ))}
            <Badge variant="info">FunaOS Enterprise Suite</Badge>
          </div>
        </div>
      </Card>

      {featuredApps.length > 0 && (
        <div className="space-y-2.5">
          <div className="flex items-center justify-between px-1">
            <h2 className="text-xs font-semibold uppercase tracking-wider text-slate-500">Quick Launch Applications</h2>
            <span className="text-[11px] text-slate-400">Clean one-click workspaces</span>
          </div>
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
            {featuredApps.map((app) => {
              const meta = getAppVisualMeta(app.id, app.icon);
              return (
                <Link key={app.id} to={app.path} className="group block">
                  <Card className="flex h-full flex-col items-center p-3 text-center transition-all hover:-translate-y-0.5 hover:bg-white/90">
                    <AppIcon appKey={app.id} iconName={app.icon} size="lg" className="group-hover:scale-105" />
                    <p className="mt-2.5 line-clamp-1 text-xs font-semibold text-slate-900">{app.label}</p>
                    <p className="mt-0.5 line-clamp-1 text-[10px] text-slate-500">{meta.tagline}</p>
                    <ArrowUpRight className="mt-1 h-3 w-3 text-slate-300 opacity-0 transition group-hover:text-indigo-500 group-hover:opacity-100" />
                  </Card>
                </Link>
              );
            })}
          </div>
        </div>
      )}

      {recentApps.length > 0 && (
        <div className="flex flex-wrap items-center gap-2 px-1">
          <span className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Recently Visited:</span>
          {recentApps.map((app) => (
            <Link
              key={`recent-${app.id}`}
              to={app.path}
              className="inline-flex items-center gap-2 rounded-full border border-white/85 bg-white/75 px-3 py-1 text-xs font-medium text-slate-700 shadow-2xs backdrop-blur-md transition hover:-translate-y-0.5 hover:bg-white hover:text-indigo-700"
            >
              <AppIcon appKey={app.id} iconName={app.icon} size="xs" />
              <span>{app.label}</span>
            </Link>
          ))}
        </div>
      )}

      {/* Live Business Operations & Finance KPIs (permission-gated) */}
      {d?.business_kpis && Object.keys(d.business_kpis).length > 0 && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {d.business_kpis.net_profit !== undefined && (
            <Link to="/accounting" className="block">
              <Card className="p-4 transition hover:border-indigo-300">
                <div className="flex items-center justify-between">
                  <div>
                    <p className="text-xs font-medium text-slate-500">Net Profit ({bootstrap.active_company?.currency_code})</p>
                    <p className="mt-1 text-xl font-bold text-slate-900">{Number(d.business_kpis.net_profit).toFixed(2)}</p>
                    <p className="text-[11px] text-slate-500">Revenue: {Number(d.business_kpis.revenue ?? 0).toFixed(2)}</p>
                  </div>
                  <div className="rounded-lg bg-emerald-50 p-2.5 text-emerald-600">
                    <DollarSign className="h-5 w-5" />
                  </div>
                </div>
              </Card>
            </Link>
          )}
          {d.business_kpis.receivables_due !== undefined && (
            <Link to="/invoicing" className="block">
              <Card className="p-4 transition hover:border-indigo-300">
                <div className="flex items-center justify-between">
                  <div>
                    <p className="text-xs font-medium text-slate-500">Receivables Due</p>
                    <p className="mt-1 text-xl font-bold text-slate-900">{Number(d.business_kpis.receivables_due).toFixed(2)}</p>
                    <p className="text-[11px] text-amber-700">{d.business_kpis.overdue_invoices ?? 0} overdue invoices</p>
                  </div>
                  <div className="rounded-lg bg-amber-50 p-2.5 text-amber-600">
                    <DollarSign className="h-5 w-5" />
                  </div>
                </div>
              </Card>
            </Link>
          )}
          {d.business_kpis.crm_pipeline_value !== undefined && (
            <Link to="/crm" className="block">
              <Card className="p-4 transition hover:border-indigo-300">
                <div className="flex items-center justify-between">
                  <div>
                    <p className="text-xs font-medium text-slate-500">Open CRM Pipeline</p>
                    <p className="mt-1 text-xl font-bold text-slate-900">{Number(d.business_kpis.crm_pipeline_value).toFixed(2)}</p>
                    <p className="text-[11px] text-slate-500">{d.business_kpis.open_leads ?? 0} active opportunities</p>
                  </div>
                  <div className="rounded-lg bg-indigo-50 p-2.5 text-indigo-600">
                    <TrendingUp className="h-5 w-5" />
                  </div>
                </div>
              </Card>
            </Link>
          )}
          {d.business_kpis.mrr !== undefined && (
            <Link to="/sales" className="block">
              <Card className="p-4 transition hover:border-indigo-300">
                <div className="flex items-center justify-between">
                  <div>
                    <p className="text-xs font-medium text-slate-500">Subscription MRR</p>
                    <p className="mt-1 text-xl font-bold text-slate-900">{Number(d.business_kpis.mrr).toFixed(2)}</p>
                    <p className="text-[11px] text-slate-500">{d.business_kpis.active_subscriptions ?? 0} active plans · {d.business_kpis.open_tickets ?? 0} open tickets</p>
                  </div>
                  <div className="rounded-lg bg-sky-50 p-2.5 text-sky-600">
                    <TrendingUp className="h-5 w-5" />
                  </div>
                </div>
              </Card>
            </Link>
          )}
        </div>
      )}

      {/* KPI Row */}
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {[
          { label: 'Tenant Users', value: d?.metrics.users ?? '—', icon: Users, color: 'text-indigo-600 bg-indigo-50' },
          { label: 'Active Companies', value: d?.metrics.companies ?? '—', icon: Building2, color: 'text-emerald-600 bg-emerald-50' },
          { label: 'Security Roles', value: d?.metrics.roles ?? '—', icon: ShieldCheck, color: 'text-amber-600 bg-amber-50' },
          { label: 'Enabled Modules', value: d?.metrics.enabled_modules ?? '—', icon: Blocks, color: 'text-sky-600 bg-sky-50' },
        ].map((kpi) => (
          <Card key={kpi.label} className="p-4">
            <div className="flex items-center justify-between">
              <div>
                <p className="text-xs font-medium text-slate-500">{kpi.label}</p>
                <p className="mt-1 text-2xl font-bold text-slate-900">{isLoading ? '...' : kpi.value}</p>
              </div>
              <div className={`rounded-lg p-2.5 ${kpi.color}`}>
                <kpi.icon className="h-5 w-5" />
              </div>
            </div>
          </Card>
        ))}
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {/* Audit Activity Chart */}
        <Card className="p-5 lg:col-span-2">
          <div className="mb-4 flex items-center justify-between">
            <div>
              <h2 className="text-sm font-semibold text-slate-900">7-Day Platform Activity</h2>
              <p className="text-xs text-slate-500">Recorded events in the immutable audit ledger</p>
            </div>
            <Activity className="h-4 w-4 text-slate-400" />
          </div>
          <div className="h-56 w-full">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={d?.activity_series || []}>
                <XAxis dataKey="date" tick={{ fontSize: 11, fill: '#64748b' }} axisLine={false} tickLine={false} />
                <YAxis allowDecimals={false} tick={{ fontSize: 11, fill: '#64748b' }} axisLine={false} tickLine={false} />
                <Tooltip />
                <Bar dataKey="events" fill="#4f46e5" radius={[6, 6, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </Card>

        {/* System Health */}
        <Card className="p-5">
          <h2 className="text-sm font-semibold text-slate-900">System Health</h2>
          <p className="text-xs text-slate-500">Runtime infrastructure diagnostics</p>

          {d?.system_health ? (
            <div className="mt-4 space-y-3">
              <div className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-xs">
                <span className="font-medium text-slate-700">Overall Status</span>
                <Badge variant={d.system_health.overall === 'healthy' ? 'success' : 'warning'}>
                  {d.system_health.overall}
                </Badge>
              </div>
              {Object.entries(d.system_health.checks).map(([key, check]) => (
                <div key={key} className="flex items-center justify-between border-b border-slate-100 pb-2 text-xs">
                  <span className="capitalize text-slate-600">{key} {check.driver ? `(${check.driver})` : ''}</span>
                  <Badge variant={['healthy', 'configured', 'active', 'meilisearch_configured', 'database_fallback'].includes(check.status) ? 'success' : 'danger'}>
                    {check.status}
                  </Badge>
                </div>
              ))}
              <p className="pt-1 text-[11px] text-slate-400">
                PHP {d.system_health.php_version} · Laravel {d.system_health.laravel_version}
              </p>
            </div>
          ) : (
            <p className="mt-6 text-xs text-slate-500">
              System health diagnostics require `core.system.health` permission.
            </p>
          )}
        </Card>
      </div>

      {/* Recent Audit & Logins */}
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <Card className="p-5">
          <h2 className="text-sm font-semibold text-slate-900">Recent Audit Events</h2>
          <div className="mt-3 divide-y divide-slate-100">
            {(d?.recent_audit || []).length === 0 ? (
              <p className="py-4 text-xs text-slate-500">No audit entries visible for your role.</p>
            ) : (
              (d?.recent_audit || []).map((log) => (
                <div key={log.id} className="flex items-center justify-between py-2.5 text-xs">
                  <div>
                    <p className="font-mono font-medium text-slate-800">{log.event}</p>
                    <p className="text-slate-500">{log.actor_email || 'system'}</p>
                  </div>
                  <span className="text-slate-400">#{log.id}</span>
                </div>
              ))
            )}
          </div>
        </Card>

        <Card className="p-5">
          <h2 className="text-sm font-semibold text-slate-900">Recent Sign-In Activity</h2>
          <div className="mt-3 divide-y divide-slate-100">
            {(d?.recent_logins || []).map((login) => (
              <div key={login.id} className="flex items-center justify-between py-2.5 text-xs">
                <div>
                  <p className="font-medium text-slate-800">{login.email}</p>
                  <p className="text-slate-500">{login.ip_address || '127.0.0.1'}</p>
                </div>
                <Badge variant={login.status === 'success' ? 'success' : login.status === 'locked' ? 'danger' : 'warning'}>
                  {login.status}
                </Badge>
              </div>
            ))}
          </div>
        </Card>
      </div>
    </div>
  );
}
