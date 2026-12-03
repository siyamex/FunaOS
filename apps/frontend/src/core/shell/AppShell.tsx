import { useEffect, useState } from 'react';
import { Link, Outlet, useLocation, useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  Bell,
  Building2,
  ChevronLeft,
  ChevronRight,
  Command,
  Download,
  Globe,
  Keyboard,
  LayoutGrid,
  LogOut,
  Menu,
  Pin,
  Plus,
  Search,
  ShieldCheck,
  Sparkles,
  X,
} from 'lucide-react';
import { apiDownload, apiRequest } from '@/lib/api';
import { isRtlLocale, LOCALES, t, type LocaleCode } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { useAppStore } from '@/store/useAppStore';
import type { BootstrapData, NavItem, NotificationItem } from '@/types/core';
import { AiAssistantDrawer } from './AiAssistantDrawer';
import { CommandPalette } from './CommandPalette';
import { AppIcon, getAppVisualMeta } from './IconMap';
import { QUICK_CREATE_ACTIONS } from './quickActions';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Dialog, DialogContent } from '@/components/ui/Dialog';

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
    recordVisitedPath,
    logout,
    addToast,
  } = useAppStore();

  useEffect(() => {
    document.documentElement.dir = isRtlLocale(locale) ? 'rtl' : 'ltr';
    document.documentElement.lang = locale;
  }, [locale]);

  useEffect(() => {
    recordVisitedPath(location.pathname);
  }, [location.pathname, recordVisitedPath]);

  const [mobileNavOpen, setMobileNavOpen] = useState(false);
  const [notifOpen, setNotifOpen] = useState(false);
  const [aiOpen, setAiOpen] = useState(false);
  const [launchpadOpen, setLaunchpadOpen] = useState(false);
  const [quickCreateOpen, setQuickCreateOpen] = useState(false);
  const [shortcutsOpen, setShortcutsOpen] = useState(false);

  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        setQuickCreateOpen(false);
        setNotifOpen(false);
        return;
      }
      const tag = (e.target as HTMLElement | null)?.tagName;
      if (e.key === '?' && tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'SELECT') {
        e.preventDefault();
        setShortcutsOpen((prev) => !prev);
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, []);
  const [navFilter, setNavFilter] = useState('');
  const [launchpadGroup, setLaunchpadGroup] = useState('All');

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
      <div className="liquid-canvas flex h-screen items-center justify-center">
        <div className="liquid-glass-elevated flex flex-col items-center gap-3 rounded-3xl px-8 py-6">
          <div className="h-8 w-8 animate-spin rounded-full border-2 border-indigo-600 border-t-transparent" />
          <p className="text-sm font-medium text-slate-700">Loading FunaOS workspace...</p>
        </div>
      </div>
    );
  }

  if (isError || !bootstrapRes?.data) {
    return (
      <div className="liquid-canvas flex h-screen items-center justify-center p-4">
        <div className="liquid-glass-elevated max-w-md rounded-3xl p-7 text-center">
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
  const filteredNav = navFilter.trim()
    ? bootstrap.navigation.filter(
        (n) =>
          n.label.toLowerCase().includes(navFilter.toLowerCase()) ||
          n.group.toLowerCase().includes(navFilter.toLowerCase()),
      )
    : bootstrap.navigation;

  const groups = filteredNav.reduce<Record<string, NavItem[]>>((acc, item) => {
    acc[item.group] = acc[item.group] || [];
    acc[item.group].push(item);
    return acc;
  }, {});

  const allGroups = ['All', ...Array.from(new Set(bootstrap.navigation.map((n) => n.group)))];
  const launchpadItems = bootstrap.navigation.filter((n) => {
    const matchesGroup = launchpadGroup === 'All' || n.group === launchpadGroup;
    const matchesSearch =
      !navFilter.trim() ||
      n.label.toLowerCase().includes(navFilter.toLowerCase()) ||
      getAppVisualMeta(n.id, n.icon).tagline.toLowerCase().includes(navFilter.toLowerCase());
    return matchesGroup && matchesSearch;
  });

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
    <div className="liquid-sidebar flex h-full flex-col rounded-3xl text-slate-800">
      <div className="flex h-14 items-center justify-between border-b border-white/60 px-3.5">
        <Link to="/" className="flex items-center gap-2.5 overflow-hidden">
          <div className="liquid-squircle flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-600 via-violet-600 to-cyan-500 text-sm font-bold text-white shadow-indigo-500/30">
            <span className="relative z-10">F</span>
          </div>
          {!sidebarCollapsed && (
            <div className="truncate">
              <p className="text-sm font-bold tracking-tight text-slate-900">FunaOS</p>
              <p className="truncate text-[10px] font-medium text-slate-500">{bootstrap.tenant.name}</p>
            </div>
          )}
        </Link>
        <button
          type="button"
          onClick={toggleSidebar}
          aria-label="Toggle sidebar"
          className="hidden rounded-lg p-1 text-slate-500 transition hover:bg-white/70 hover:text-slate-900 lg:inline-flex"
        >
          {sidebarCollapsed ? <ChevronRight className="h-4 w-4" /> : <ChevronLeft className="h-4 w-4" />}
        </button>
      </div>

      {/* Company Switcher + Instant App Filter */}
      {!sidebarCollapsed && (
        <div className="space-y-2.5 border-b border-white/60 p-3">
          <div>
            <label htmlFor="company-switcher" className="mb-1 flex items-center gap-1.5 text-[10px] font-semibold uppercase tracking-wider text-slate-500">
              <Building2 className="h-3 w-3 text-indigo-500" /> Active Company
            </label>
            <select
              id="company-switcher"
              value={bootstrap.active_company?.id || ''}
              onChange={(e) => handleCompanyChange(e.target.value)}
              className="w-full rounded-xl border border-white/80 bg-white/75 px-2.5 py-1.5 text-xs font-medium text-slate-800 shadow-[inset_0_1px_0_rgba(255,255,255,0.9)] backdrop-blur-md focus:outline-none focus:ring-2 focus:ring-indigo-500/60"
            >
              {bootstrap.companies.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name} ({c.currency_code})
                </option>
              ))}
            </select>
          </div>
          <div className="relative">
            <Search className="pointer-events-none absolute left-2.5 top-2 h-3.5 w-3.5 text-slate-400" />
            <input
              type="search"
              value={navFilter}
              onChange={(e) => setNavFilter(e.target.value)}
              placeholder="Jump to app..."
              aria-label="Filter navigation apps"
              className="w-full rounded-xl border border-white/80 bg-white/65 py-1.5 pl-8 pr-2.5 text-xs text-slate-800 placeholder:text-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500/50"
            />
          </div>
        </div>
      )}

      {/* Navigation */}
      <nav className="flex-1 space-y-4 overflow-y-auto px-2.5 py-3.5" aria-label="Primary navigation">
        {!sidebarCollapsed && pinnedPaths.length > 0 && !navFilter.trim() && (
          <div>
            <p className="mb-1.5 px-2 text-[10px] font-semibold uppercase tracking-wider text-indigo-500">
              Favorites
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
                      'mb-0.5 flex items-center gap-2.5 rounded-xl px-2 py-1.5 text-xs font-medium transition-all',
                      active
                        ? 'bg-white/95 text-slate-950 shadow-[0_4px_14px_-4px_rgba(79,70,229,0.28),inset_0_1px_0_rgba(255,255,255,1)]'
                        : 'text-slate-700 hover:bg-white/60 hover:text-slate-950',
                    )}
                  >
                    <AppIcon appKey={item.id} iconName={item.icon} size="xs" />
                    <span className="truncate">{item.label}</span>
                  </Link>
                );
              })}
          </div>
        )}

        {Object.entries(groups).map(([groupName, items]) => (
          <div key={groupName}>
            {!sidebarCollapsed && (
              <p className="mb-1.5 px-2 text-[10px] font-semibold uppercase tracking-wider text-slate-400">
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
                        'flex flex-1 items-center gap-2.5 rounded-xl px-2 py-1.5 text-[13px] font-medium transition-all',
                        active
                          ? 'bg-white/95 text-slate-950 shadow-[0_6px_16px_-6px_rgba(79,70,229,0.3),inset_0_1px_0_rgba(255,255,255,1)]'
                          : 'text-slate-700 hover:bg-white/60 hover:text-slate-950',
                      )}
                    >
                      <AppIcon
                        appKey={item.id}
                        iconName={item.icon}
                        size="xs"
                        className={active ? 'scale-105' : 'group-hover:scale-105'}
                      />
                      {!sidebarCollapsed && <span className="truncate">{item.label}</span>}
                    </Link>
                    {!sidebarCollapsed && (
                      <button
                        type="button"
                        onClick={() => togglePinnedPath(item.path)}
                        aria-label={pinned ? `Unpin ${item.label}` : `Pin ${item.label}`}
                        className={cn(
                          'ml-1 rounded-lg p-1 opacity-0 transition-opacity group-hover:opacity-100',
                          pinned ? 'text-indigo-500 opacity-100' : 'text-slate-400 hover:bg-white/60 hover:text-slate-700',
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
      <div className="border-t border-white/60 p-3">
        <div className="flex items-center justify-between gap-2 rounded-2xl bg-white/55 px-2.5 py-2 shadow-[inset_0_1px_0_rgba(255,255,255,0.85)]">
          {!sidebarCollapsed && (
            <div className="min-w-0">
              <p className="truncate text-xs font-semibold text-slate-900">{bootstrap.user.name}</p>
              <p className="truncate text-[11px] text-slate-500">{bootstrap.user.email}</p>
            </div>
          )}
          <button
            type="button"
            onClick={handleLogout}
            title="Sign out"
            aria-label="Sign out"
            className="rounded-lg p-1.5 text-slate-500 transition hover:bg-rose-50 hover:text-rose-600"
          >
            <LogOut className="h-4 w-4" />
          </button>
        </div>
      </div>
    </div>
  );

  return (
    <div className="liquid-canvas flex h-screen overflow-hidden">
      {/* Desktop Floating Glass Sidebar */}
      <aside
        className={cn(
          'hidden shrink-0 p-3 pr-0 transition-all duration-200 lg:block',
          sidebarCollapsed ? 'w-[76px]' : 'w-[272px]',
        )}
      >
        <SidebarContent />
      </aside>

      {/* Mobile Drawer */}
      {mobileNavOpen && (
        <div className="fixed inset-0 z-50 flex p-2 lg:hidden">
          <div className="fixed inset-0 bg-slate-900/30 backdrop-blur-sm" onClick={() => setMobileNavOpen(false)} />
          <div className="relative z-10 h-full w-72">
            <button
              type="button"
              onClick={() => setMobileNavOpen(false)}
              className="absolute right-3 top-4 z-20 rounded-full bg-white/80 p-1 text-slate-600 hover:text-slate-900"
              aria-label="Close navigation"
            >
              <X className="h-4 w-4" />
            </button>
            <SidebarContent />
          </div>
        </div>
      )}

      {/* Main Column */}
      <div className="flex min-w-0 flex-1 flex-col">
        {/* Floating Glass Topbar */}
        <header className="liquid-glass relative z-30 mx-3 mt-3 flex h-14 shrink-0 items-center justify-between gap-3 rounded-2xl px-4 lg:mx-6">
          <div className="flex items-center gap-2.5">
            <button
              type="button"
              onClick={() => setMobileNavOpen(true)}
              aria-label="Open navigation menu"
              className="rounded-xl p-1.5 text-slate-600 hover:bg-white/80 lg:hidden"
            >
              <Menu className="h-5 w-5" />
            </button>

            <button
              type="button"
              onClick={() => setLaunchpadOpen(true)}
              aria-label="Open App Launchpad"
              className="inline-flex items-center gap-1.5 rounded-xl border border-white/80 bg-white/70 px-2.5 py-1.5 text-xs font-semibold text-slate-700 shadow-[inset_0_1px_0_rgba(255,255,255,0.9)] transition hover:bg-white hover:text-indigo-600"
            >
              <LayoutGrid className="h-3.5 w-3.5 text-indigo-500" />
              <span className="hidden sm:inline">Apps</span>
            </button>

            <div className="relative">
              <button
                type="button"
                onClick={() => {
                  setNotifOpen(false);
                  setQuickCreateOpen((o) => !o);
                }}
                aria-label="Quick Create"
                className="inline-flex items-center gap-1 rounded-xl border border-white/80 bg-white/70 px-2.5 py-1.5 text-xs font-semibold text-slate-700 shadow-[inset_0_1px_0_rgba(255,255,255,0.9)] transition hover:bg-white hover:text-indigo-600"
              >
                <Plus className="h-3.5 w-3.5 text-emerald-600" />
                <span className="hidden md:inline">Quick</span>
              </button>
              {quickCreateOpen && (
                <>
                  <div className="fixed inset-0 z-30" onClick={() => setQuickCreateOpen(false)} aria-hidden="true" />
                  <div className="liquid-glass-elevated absolute left-0 z-40 mt-2 w-60 rounded-2xl p-2">
                    <p className="px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                      Global Quick Create
                    </p>
                    {QUICK_CREATE_ACTIONS.map((qa) => (
                      <button
                        key={qa.id}
                        type="button"
                        onClick={() => {
                          setQuickCreateOpen(false);
                          navigate(qa.path);
                        }}
                        className="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-1.5 text-left text-xs font-medium text-slate-700 transition hover:bg-white/80 hover:text-slate-950"
                      >
                        <AppIcon appKey={qa.appId} iconName={qa.icon} size="xs" />
                        <span>{qa.label}</span>
                      </button>
                    ))}
                  </div>
                </>
              )}
            </div>

            <button
              type="button"
              onClick={() => setCommandPaletteOpen(true)}
              className="flex w-48 items-center justify-between rounded-xl border border-white/80 bg-white/65 px-3 py-1.5 text-xs text-slate-500 shadow-[inset_0_1px_2px_rgba(15,23,42,0.03)] backdrop-blur-md transition hover:bg-white sm:w-72"
            >
              <span className="inline-flex items-center gap-2 truncate">
                <Search className="h-3.5 w-3.5 shrink-0 text-slate-400" />
                <span className="truncate">Search records or commands...</span>
              </span>
              <kbd className="hidden items-center gap-0.5 rounded-md border border-slate-200/80 bg-white/90 px-1.5 py-0.5 text-[10px] font-medium text-slate-500 sm:inline-flex">
                <Command className="h-2.5 w-2.5" />K
              </kbd>
            </button>
          </div>

          <div className="flex items-center gap-2">
            <div className="hidden items-center gap-1 rounded-xl border border-white/80 bg-white/65 px-2.5 py-1 text-xs backdrop-blur-md md:flex">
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

            <Button
              size="sm"
              variant="secondary"
              onClick={() => setAiOpen(true)}
              className="gap-1.5 border-indigo-200/80 bg-gradient-to-r from-indigo-500/10 via-purple-500/10 to-cyan-500/10 text-indigo-700 hover:from-indigo-500/20 hover:to-cyan-500/20"
            >
              <Sparkles className="h-3.5 w-3.5 text-indigo-600" />
              <span className="hidden sm:inline">{t(locale, 'ai_assistant')}</span>
            </Button>

            {bootstrap.active_company && (
              <Badge variant="neutral" className="hidden gap-1.5 sm:inline-flex">
                <Building2 className="h-3 w-3 text-indigo-600" />
                {bootstrap.active_company.code} · {bootstrap.active_company.currency_code}
              </Badge>
            )}

            {bootstrap.user.mfa_enabled && (
              <Badge variant="success" className="hidden gap-1 md:inline-flex">
                <ShieldCheck className="h-3 w-3" /> MFA Active
              </Badge>
            )}

            <button
              type="button"
              onClick={() => setShortcutsOpen(true)}
              aria-label="Keyboard Shortcuts"
              title="Keyboard Shortcuts (?)"
              className="hidden rounded-xl border border-white/85 bg-white/70 p-2 text-slate-600 backdrop-blur-md transition hover:bg-white hover:text-indigo-600 sm:inline-flex"
            >
              <Keyboard className="h-4 w-4" />
            </button>

            <div className="relative">
              <button
                type="button"
                onClick={() => {
                  setQuickCreateOpen(false);
                  setNotifOpen((o) => !o);
                }}
                aria-label="Notifications"
                className="relative rounded-xl border border-white/85 bg-white/70 p-2 text-slate-600 backdrop-blur-md transition hover:bg-white"
              >
                <Bell className="h-4 w-4" />
                {bootstrap.unread_notifications > 0 && (
                  <span className="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-gradient-to-r from-indigo-500 to-rose-500 px-1 text-[10px] font-bold text-white shadow-xs">
                    {bootstrap.unread_notifications}
                  </span>
                )}
              </button>

              {notifOpen && (
                <div className="liquid-glass-elevated absolute right-0 z-40 mt-2 w-80 rounded-2xl p-3.5">
                  <div className="flex items-center justify-between border-b border-slate-200/60 pb-2">
                    <p className="text-xs font-semibold text-slate-900">Notifications</p>
                    <div className="flex items-center gap-2">
                      <button
                        type="button"
                        onClick={() => apiDownload('/notifications/export', 'notifications.csv')}
                        aria-label="Export Notifications CSV"
                        className="inline-flex items-center gap-1 text-[11px] font-medium text-slate-600 hover:text-indigo-600"
                      >
                        <Download className="h-3 w-3" /> CSV
                      </button>
                      <button
                        type="button"
                        onClick={handleMarkAllRead}
                        className="text-[11px] font-medium text-indigo-600 hover:text-indigo-700"
                      >
                        Mark all read
                      </button>
                    </div>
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
                            'w-full rounded-xl border p-2.5 text-left text-xs transition hover:border-indigo-300',
                            n.read_at ? 'border-white/70 bg-white/60' : 'border-indigo-200/80 bg-indigo-50/60',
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
        <main className="flex-1 overflow-y-auto p-3 sm:p-4 lg:p-6">
          <div className="mx-auto max-w-7xl">
            <Outlet context={{ bootstrap }} />
          </div>
        </main>
      </div>

      {/* Liquid Glass App Launchpad Modal (Faster & Friendlier than Odoo App Switcher) */}
      <Dialog open={launchpadOpen} onOpenChange={setLaunchpadOpen}>
        <DialogContent
          title="FunaOS App Launchpad"
          description="Pick an app to open, pin favorites with the star, or filter by category."
          className="max-w-4xl"
        >
          <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex flex-wrap gap-1.5">
                {allGroups.map((g) => (
                  <button
                    key={g}
                    type="button"
                    onClick={() => setLaunchpadGroup(g)}
                    className={cn(
                      'rounded-full px-3 py-1 text-xs font-medium transition',
                      launchpadGroup === g
                        ? 'bg-indigo-600 text-white shadow-sm'
                        : 'bg-white/70 text-slate-600 hover:bg-white hover:text-slate-900',
                    )}
                  >
                    {g}
                  </button>
                ))}
              </div>
            </div>

            <div className="grid max-h-[55vh] grid-cols-2 gap-3 overflow-y-auto pr-1 sm:grid-cols-3 md:grid-cols-4">
              {launchpadItems.map((item) => {
                const meta = getAppVisualMeta(item.id, item.icon);
                const pinned = pinnedPaths.includes(item.path);
                return (
                  <div
                    key={item.id}
                    className="group relative flex flex-col items-start rounded-2xl border border-white/80 bg-white/70 p-3.5 transition-all hover:-translate-y-0.5 hover:bg-white/95 hover:shadow-md"
                  >
                    <button
                      type="button"
                      onClick={() => togglePinnedPath(item.path)}
                      aria-label={pinned ? `Unpin ${item.label}` : `Pin ${item.label}`}
                      className={cn(
                        'absolute right-2.5 top-2.5 rounded-lg p-1 text-xs transition',
                        pinned ? 'text-indigo-600' : 'text-slate-300 opacity-0 group-hover:opacity-100 hover:text-slate-600',
                      )}
                    >
                      <Pin className="h-3.5 w-3.5" />
                    </button>
                    <Link
                      to={item.path}
                      onClick={() => setLaunchpadOpen(false)}
                      className="flex w-full flex-col gap-2.5"
                    >
                      <AppIcon appKey={item.id} iconName={item.icon} size="lg" className="group-hover:scale-105" />
                      <div>
                        <p className="text-xs font-semibold text-slate-900">{item.label}</p>
                        <p className="mt-0.5 line-clamp-2 text-[11px] leading-snug text-slate-500">{meta.tagline}</p>
                      </div>
                    </Link>
                  </div>
                );
              })}
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={shortcutsOpen} onOpenChange={setShortcutsOpen}>
        <DialogContent
          title="Keyboard Shortcuts"
          description="Navigate FunaOS faster without reaching for the mouse."
          className="max-w-md"
        >
          <div className="space-y-2 text-xs">
            {[
              { keys: 'Cmd / Ctrl + K', action: 'Open Spotlight Command Center & Universal Search' },
              { keys: 'Enter (in Spotlight)', action: 'Jump directly to top Quick Create or ERP app' },
              { keys: 'Shift + ?', action: 'Toggle this Keyboard Shortcuts reference' },
              { keys: 'Esc', action: 'Dismiss active top-bar menus & modal dialogs' },
            ].map((sc) => (
              <div
                key={sc.keys}
                className="flex items-center justify-between gap-3 rounded-xl border border-white/80 bg-white/70 px-3 py-2"
              >
                <span className="text-slate-700">{sc.action}</span>
                <kbd className="shrink-0 rounded-lg border border-slate-200 bg-white px-2 py-0.5 font-mono text-[11px] font-semibold text-indigo-700 shadow-2xs">
                  {sc.keys}
                </kbd>
              </div>
            ))}
          </div>
        </DialogContent>
      </Dialog>

      <CommandPalette bootstrap={bootstrap} />
      <AiAssistantDrawer open={aiOpen} onClose={() => setAiOpen(false)} />
    </div>
  );
}
