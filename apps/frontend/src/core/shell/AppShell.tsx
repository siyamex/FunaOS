import { useEffect, useState } from 'react';
import { Link, Outlet, useLocation, useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  Bell,
  Building2,
  ChevronLeft,
  ChevronRight,
  Command,
  Globe,
  LogOut,
  Menu,
  Pin,
  Search,
  ShieldCheck,
  Sparkles,
  X,
} from 'lucide-react';
import { apiRequest } from '@/lib/api';
import { isRtlLocale, LOCALES, t, type LocaleCode } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { useAppStore } from '@/store/useAppStore';
import type { BootstrapData, NavItem, NotificationItem } from '@/types/core';
import { AiAssistantDrawer } from './AiAssistantDrawer';
import { CommandPalette } from './CommandPalette';
import { NavIcon } from './IconMap';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';

export function AppShell() {
  const location = useLocation();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const {
    sidebarCollapsed,
    toggleSidebar,
    setCommandPaletteOpen,
    activeCompanyId,
    setActiveCompanyId,
    locale,
    setLocale,
    pinnedPaths,
    togglePinnedPath,
    logout,
    addToast,
  } = useAppStore();

  useEffect(() => {
    document.documentElement.dir = isRtlLocale(locale) ? 'rtl' : 'ltr';
    document.documentElement.lang = locale;
  }, [locale]);

  const [mobileNavOpen, setMobileNavOpen] = useState(false);
  const [notifOpen, setNotifOpen] = useState(false);
  const [aiOpen, setAiOpen] = useState(false);

  const { data: bootstrapRes, isLoading, isError } = useQuery({
    queryKey: ['bootstrap', activeCompanyId],
    queryFn: () => apiRequest<BootstrapData>('/bootstrap'),
  });

  const { data: notifRes, refetch: refetchNotifs } = useQuery({
    queryKey: ['notifications', activeCompanyId],
    queryFn: () => apiRequest<NotificationItem[]>('/notifications'),
    enabled: notifOpen,
  });

  if (isLoading) {
    return (
      <div className="flex h-screen items-center justify-center bg-slate-50">
        <div className="flex flex-col items-center gap-3">
          <div className="h-8 w-8 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent" />
          <p className="text-sm font-medium text-slate-600">Loading FunaOS workspace...</p>
        </div>
      </div>
    );
  }

  if (isError || !bootstrapRes?.data) {
    return (
      <div className="flex h-screen items-center justify-center bg-slate-50 p-4">
        <div className="max-w-md rounded-xl border border-slate-200 bg-white p-6 text-center shadow-xs">
          <p className="text-base font-semibold text-slate-900">Session unavailable</p>
          <p className="mt-1 text-sm text-slate-500">Please sign in again to restore your workspace context.</p>
          <Button className="mt-4" onClick={() => { logout(); navigate('/login'); }}>
            Go to Sign In
          </Button>
        </div>
      </div>
    );
  }

  const bootstrap = bootstrapRes.data;
  const groups = bootstrap.navigation.reduce<Record<string, NavItem[]>>((acc, item) => {
    acc[item.group] = acc[item.group] || [];
    acc[item.group].push(item);
    return acc;
  }, {});

  const handleCompanyChange = async (companyId: string) => {
    try {
      await apiRequest(`/companies/${companyId}/switch`, { method: 'POST' });
      setActiveCompanyId(companyId);
      await queryClient.invalidateQueries();
      addToast({ title: 'Switched active company', variant: 'success' });
    } catch (e: any) {
      addToast({ title: 'Could not switch company', description: e.message, variant: 'error' });
    }
  };

  const handleLogout = async () => {
    try {
      await apiRequest('/auth/logout', { method: 'POST' });
    } catch {
      // Ignore network errors on logout
    }
    logout();
    queryClient.clear();
    navigate('/login');
  };

  const handleMarkAllRead = async () => {
    await apiRequest('/notifications/read-all', { method: 'POST' });
    await refetchNotifs();
    await queryClient.invalidateQueries({ queryKey: ['bootstrap'] });
  };

  const handleNotificationClick = async (n: NotificationItem) => {
    if (!n.read_at) {
      await apiRequest(`/notifications/${n.id}/read`, { method: 'POST' });
      await refetchNotifs();
      await queryClient.invalidateQueries({ queryKey: ['bootstrap'] });
    }
    if (n.action_url) {
      setNotifOpen(false);
      navigate(n.action_url);
    }
  };

  const SidebarContent = () => (
    <div className="flex h-full flex-col bg-slate-950 text-slate-200">
      <div className="flex h-14 items-center justify-between border-b border-slate-800 px-3.5">
        <Link to="/" className="flex items-center gap-2.5 overflow-hidden">
          <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-sm font-bold text-white">
            F
          </div>
          {!sidebarCollapsed && (
            <div className="truncate">
              <p className="text-sm font-semibold tracking-tight text-white">FunaOS</p>
              <p className="truncate text-[10px] text-slate-400">{bootstrap.tenant.name}</p>
            </div>
          )}
        </Link>
        <button
          type="button"
          onClick={toggleSidebar}
          aria-label="Toggle sidebar"
          className="hidden rounded-md p-1 text-slate-400 hover:bg-slate-800 hover:text-white lg:inline-flex"
        >
          {sidebarCollapsed ? <ChevronRight className="h-4 w-4" /> : <ChevronLeft className="h-4 w-4" />}
        </button>
      </div>

      {/* Company Switcher */}
      {!sidebarCollapsed && (
        <div className="border-b border-slate-800 p-3">
          <label htmlFor="company-switcher" className="mb-1 flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-400">
            <Building2 className="h-3 w-3" /> Active Company
          </label>
          <select
            id="company-switcher"
            value={bootstrap.active_company?.id || ''}
            onChange={(e) => handleCompanyChange(e.target.value)}
            className="w-full rounded-lg border border-slate-700 bg-slate-900 px-2.5 py-1.5 text-xs font-medium text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500"
          >
            {bootstrap.companies.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name} ({c.currency_code})
              </option>
            ))}
          </select>
        </div>
      )}

      {/* Navigation */}
      <nav className="flex-1 space-y-5 overflow-y-auto px-2.5 py-4" aria-label="Primary navigation">
        {!sidebarCollapsed && pinnedPaths.length > 0 && (
          <div>
            <p className="mb-1.5 px-2 text-[10px] font-semibold uppercase tracking-wider text-slate-500">
              Pinned
            </p>
            {bootstrap.navigation
              .filter((n) => pinnedPaths.includes(n.path))
              .map((item) => {
                const active = location.pathname === item.path;
                return (
                  <Link
                    key={`pin-${item.id}`}
                    to={item.path}
                    onClick={() => setMobileNavOpen(false)}
                    className={cn(
                      'flex items-center gap-2.5 rounded-lg px-2.5 py-1.5 text-xs font-medium transition-colors',
                      active ? 'bg-indigo-600/20 text-indigo-300' : 'text-slate-300 hover:bg-slate-900 hover:text-white',
                    )}
                  >
                    <NavIcon name={item.icon} className="h-3.5 w-3.5 shrink-0" />
                    <span className="truncate">{item.label}</span>
                  </Link>
                );
              })}
          </div>
        )}

        {Object.entries(groups).map(([groupName, items]) => (
          <div key={groupName}>
            {!sidebarCollapsed && (
              <p className="mb-1.5 px-2 text-[10px] font-semibold uppercase tracking-wider text-slate-500">
                {groupName}
              </p>
            )}
            <div className="space-y-0.5">
              {items.map((item) => {
                const active = location.pathname === item.path;
                const pinned = pinnedPaths.includes(item.path);
                return (
                  <div key={item.id} className="group flex items-center">
                    <Link
                      to={item.path}
                      onClick={() => setMobileNavOpen(false)}
                      title={sidebarCollapsed ? item.label : undefined}
                      className={cn(
                        'flex flex-1 items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm font-medium transition-colors',
                        active
                          ? 'bg-indigo-600 text-white shadow-xs'
                          : 'text-slate-300 hover:bg-slate-900 hover:text-white',
                      )}
                    >
                      <NavIcon name={item.icon} className="h-4 w-4 shrink-0" />
                      {!sidebarCollapsed && <span className="truncate">{item.label}</span>}
                    </Link>
                    {!sidebarCollapsed && (
                      <button
                        type="button"
                        onClick={() => togglePinnedPath(item.path)}
                        aria-label={pinned ? `Unpin ${item.label}` : `Pin ${item.label}`}
                        className={cn(
                          'ml-1 rounded p-1 opacity-0 transition-opacity group-hover:opacity-100',
                          pinned ? 'text-indigo-400 opacity-100' : 'text-slate-500 hover:text-slate-200',
                        )}
                      >
                        <Pin className="h-3 w-3" />
                      </button>
                    )}
                  </div>
                );
              })}
            </div>
          </div>
        ))}
      </nav>

      {/* User footer */}
      <div className="border-t border-slate-800 p-3">
        <div className="flex items-center justify-between gap-2">
          {!sidebarCollapsed && (
            <div className="min-w-0">
              <p className="truncate text-xs font-semibold text-white">{bootstrap.user.name}</p>
              <p className="truncate text-[11px] text-slate-400">{bootstrap.user.email}</p>
            </div>
          )}
          <button
            type="button"
            onClick={handleLogout}
            title="Sign out"
            aria-label="Sign out"
            className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-rose-400"
          >
            <LogOut className="h-4 w-4" />
          </button>
        </div>
      </div>
    </div>
  );

  return (
    <div className="flex h-screen overflow-hidden bg-slate-50">
      {/* Desktop Sidebar */}
      <aside
        className={cn(
          'hidden shrink-0 transition-all duration-200 lg:block',
          sidebarCollapsed ? 'w-16' : 'w-64',
        )}
      >
        <SidebarContent />
      </aside>

      {/* Mobile Drawer */}
      {mobileNavOpen && (
        <div className="fixed inset-0 z-50 flex lg:hidden">
          <div className="fixed inset-0 bg-slate-900/50" onClick={() => setMobileNavOpen(false)} />
          <div className="relative z-10 w-64">
            <button
              type="button"
              onClick={() => setMobileNavOpen(false)}
              className="absolute right-2 top-3 rounded-md p-1 text-slate-400 hover:text-white"
              aria-label="Close navigation"
            >
              <X className="h-5 w-5" />
            </button>
            <SidebarContent />
          </div>
        </div>
      )}

      {/* Main Column */}
      <div className="flex min-w-0 flex-1 flex-col">
        {/* Topbar */}
        <header className="flex h-14 shrink-0 items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 lg:px-6">
          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => setMobileNavOpen(true)}
              aria-label="Open navigation menu"
              className="rounded-lg p-1.5 text-slate-600 hover:bg-slate-100 lg:hidden"
            >
              <Menu className="h-5 w-5" />
            </button>

            <button
              type="button"
              onClick={() => setCommandPaletteOpen(true)}
              className="flex w-56 sm:w-80 items-center justify-between rounded-lg border border-slate-200 bg-slate-50/80 px-3 py-1.5 text-xs text-slate-500 hover:border-slate-300 hover:bg-white transition-colors"
            >
              <span className="inline-flex items-center gap-2">
                <Search className="h-3.5 w-3.5 text-slate-400" />
                Search records or commands...
              </span>
              <kbd className="hidden sm:inline-flex items-center gap-0.5 rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-medium text-slate-500">
                <Command className="h-2.5 w-2.5" />K
              </kbd>
            </button>
          </div>

          <div className="flex items-center gap-2.5">
            <div className="hidden md:flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-xs">
              <Globe className="h-3.5 w-3.5 text-slate-400" />
              <select
                aria-label="Interface language"
                value={locale}
                onChange={(e) => setLocale(e.target.value as LocaleCode)}
                className="bg-transparent text-xs font-medium text-slate-700 focus:outline-none"
              >
                {LOCALES.map((l) => (
                  <option key={l.code} value={l.code}>{l.label}</option>
                ))}
              </select>
            </div>

            <Button size="sm" variant="outline" onClick={() => setAiOpen(true)} className="gap-1.5 border-indigo-200 text-indigo-700 hover:bg-indigo-50">
              <Sparkles className="h-3.5 w-3.5" />
              <span className="hidden sm:inline">{t(locale, 'ai_assistant')}</span>
            </Button>

            {bootstrap.active_company && (
              <Badge variant="neutral" className="hidden sm:inline-flex gap-1.5">
                <Building2 className="h-3 w-3 text-indigo-600" />
                {bootstrap.active_company.code} · {bootstrap.active_company.currency_code}
              </Badge>
            )}

            {bootstrap.user.mfa_enabled && (
              <Badge variant="success" className="hidden md:inline-flex gap-1">
                <ShieldCheck className="h-3 w-3" /> MFA Active
              </Badge>
            )}

            <div className="relative">
              <button
                type="button"
                onClick={() => setNotifOpen((o) => !o)}
                aria-label="Notifications"
                className="relative rounded-lg border border-slate-200 bg-white p-2 text-slate-600 hover:bg-slate-50"
              >
                <Bell className="h-4 w-4" />
                {bootstrap.unread_notifications > 0 && (
                  <span className="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-indigo-600 px-1 text-[10px] font-bold text-white">
                    {bootstrap.unread_notifications}
                  </span>
                )}
              </button>

              {notifOpen && (
                <div className="absolute right-0 z-40 mt-2 w-80 rounded-xl border border-slate-200 bg-white p-3 shadow-xl">
                  <div className="flex items-center justify-between border-b border-slate-100 pb-2">
                    <p className="text-xs font-semibold text-slate-900">Notifications</p>
                    <button
                      type="button"
                      onClick={handleMarkAllRead}
                      className="text-[11px] font-medium text-indigo-600 hover:text-indigo-700"
                    >
                      Mark all read
                    </button>
                  </div>
                  <div className="mt-2 max-h-72 space-y-2 overflow-y-auto">
                    {(notifRes?.data || []).length === 0 ? (
                      <p className="py-4 text-center text-xs text-slate-500">All caught up.</p>
                    ) : (
                      (notifRes?.data || []).map((n) => (
                        <button
                          key={n.id}
                          type="button"
                          onClick={() => handleNotificationClick(n)}
                          className={cn(
                            'w-full rounded-lg border p-2.5 text-left text-xs transition hover:border-indigo-300',
                            n.read_at ? 'border-slate-100 bg-white' : 'border-indigo-100 bg-indigo-50/40',
                          )}
                        >
                          <p className="font-semibold text-slate-900">{n.title}</p>
                          {n.body && <p className="mt-0.5 text-slate-600">{n.body}</p>}
                        </button>
                      ))
                    )}
                  </div>
                </div>
              )}
            </div>
          </div>
        </header>

        {/* Page Content */}
        <main className="flex-1 overflow-y-auto p-4 lg:p-6">
          <div className="mx-auto max-w-7xl">
            <Outlet context={{ bootstrap }} />
          </div>
        </main>
      </div>

      <CommandPalette bootstrap={bootstrap} />
      <AiAssistantDrawer open={aiOpen} onClose={() => setAiOpen(false)} />
    </div>
  );
}
