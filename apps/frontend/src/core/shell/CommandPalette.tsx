import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowRight, Building2, Command, Search } from 'lucide-react';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Badge } from '@/components/ui/Badge';
import { AppIcon, getAppVisualMeta } from './IconMap';
import { QUICK_CREATE_ACTIONS } from './quickActions';
import { apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';
import type { BootstrapData, SearchResult } from '@/types/core';

export function CommandPalette({ bootstrap }: { bootstrap: BootstrapData }) {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const { commandPaletteOpen, setCommandPaletteOpen, setActiveCompanyId, addToast } = useAppStore();
  const [query, setQuery] = useState('');

  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        setCommandPaletteOpen(!commandPaletteOpen);
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [commandPaletteOpen, setCommandPaletteOpen]);

  const { data: searchRes, isFetching } = useQuery({
    queryKey: ['universal-search', query],
    queryFn: () => apiRequest<SearchResult[]>(`/search?q=${encodeURIComponent(query)}&limit=12`),
    enabled: commandPaletteOpen && query.trim().length >= 2,
  });

  const normalized = query.trim().toLowerCase();
  const matchingQuickActions = QUICK_CREATE_ACTIONS.filter(
    (qa) =>
      !normalized ||
      qa.label.toLowerCase().includes(normalized) ||
      qa.keywords.toLowerCase().includes(normalized),
  );

  const matchingNav = bootstrap.navigation.filter((n) =>
    n.label.toLowerCase().includes(normalized),
  );

  const handleGo = (path: string) => {
    setCommandPaletteOpen(false);
    setQuery('');
    navigate(path);
  };

  const handleInputKeyDown = (e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key !== 'Enter') return;
    if (matchingNav.length > 0 && !normalized.startsWith('new ')) {
      e.preventDefault();
      handleGo(matchingNav[0].path);
    } else if (matchingQuickActions.length > 0) {
      e.preventDefault();
      handleGo(matchingQuickActions[0].path);
    }
  };

  const handleSwitchCompany = async (companyId: string, name: string) => {
    await apiRequest(`/companies/${companyId}/switch`, { method: 'POST' });
    setActiveCompanyId(companyId);
    await queryClient.invalidateQueries();
    setCommandPaletteOpen(false);
    setQuery('');
    addToast({ title: 'Active company switched', description: name, variant: 'success' });
  };

  return (
    <Dialog open={commandPaletteOpen} onOpenChange={setCommandPaletteOpen}>
      <DialogContent
        title="Command Center"
        description="Jump to applications, switch active company, or search authorized records."
        className="max-w-xl p-0 overflow-hidden"
      >
        <div className="-mt-4">
          <div className="flex items-center gap-2 border-b border-slate-200 px-4 py-3">
            <Search className="h-4 w-4 text-slate-400" />
            <input
              autoFocus
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              onKeyDown={handleInputKeyDown}
              placeholder="Type a command, page, user, or company..."
              className="w-full bg-transparent text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none"
            />
            <kbd className="hidden sm:inline-flex items-center gap-0.5 rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-medium text-slate-500">
              <Command className="h-2.5 w-2.5" />K
            </kbd>
          </div>

          <div className="max-h-80 overflow-y-auto p-2 space-y-3">
            {query.trim().length >= 2 && (
              <div>
                <p className="px-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                  {isFetching ? 'Searching records...' : 'Search Results'}
                </p>
                {(searchRes?.data || []).length === 0 && !isFetching ? (
                  <p className="px-2 py-2 text-xs text-slate-500">No authorized records matched "{query}".</p>
                ) : (
                  (searchRes?.data || []).map((item) => (
                    <button
                      key={`${item.type}-${item.id}`}
                      type="button"
                      onClick={() => handleGo(item.url)}
                      className="flex w-full items-center justify-between rounded-lg px-2.5 py-2 text-left text-sm hover:bg-indigo-50/70"
                    >
                      <div>
                        <p className="font-medium text-slate-900">{item.title}</p>
                        <p className="text-xs text-slate-500">{item.subtitle}</p>
                      </div>
                      <Badge variant="info">{item.badge}</Badge>
                    </button>
                  ))
                )}
              </div>
            )}

            {matchingQuickActions.length > 0 && (
              <div>
                <p className="px-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                  Quick Create
                </p>
                {matchingQuickActions.map((qa) => (
                  <button
                    key={qa.id}
                    type="button"
                    onClick={() => handleGo(qa.path)}
                    className="flex w-full items-center justify-between rounded-xl px-2.5 py-2 text-left text-sm text-slate-700 transition hover:bg-white/90"
                  >
                    <span className="flex items-center gap-2.5">
                      <AppIcon appKey={qa.appId} iconName={qa.icon} size="xs" />
                      <span className="font-medium text-slate-900">{qa.label}</span>
                    </span>
                    <Badge variant="success">Create</Badge>
                  </button>
                ))}
              </div>
            )}

            <div>
              <p className="px-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                Navigation & Actions
              </p>
              {matchingNav.map((nav) => (
                <button
                  key={nav.id}
                  type="button"
                  onClick={() => handleGo(nav.path)}
                  className="flex w-full items-center justify-between rounded-xl px-2.5 py-2 text-left text-sm text-slate-700 transition hover:bg-white/90"
                >
                  <span className="flex items-center gap-2.5">
                    <AppIcon appKey={nav.id} iconName={nav.icon} size="xs" />
                    <span className="font-medium text-slate-900">{nav.label}</span>
                    <span className="hidden text-xs text-slate-400 sm:inline">· {getAppVisualMeta(nav.id, nav.icon).tagline}</span>
                  </span>
                  <span className="inline-flex items-center gap-1 text-xs text-slate-400">
                    {nav.group} <ArrowRight className="h-3 w-3" />
                  </span>
                </button>
              ))}
            </div>

            {bootstrap.companies.length > 1 && (
              <div>
                <p className="px-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                  Switch Company
                </p>
                {bootstrap.companies.map((c) => (
                  <button
                    key={c.id}
                    type="button"
                    onClick={() => handleSwitchCompany(c.id, c.name)}
                    className="flex w-full items-center justify-between rounded-lg px-2.5 py-2 text-left text-sm text-slate-700 hover:bg-slate-100"
                  >
                    <span className="inline-flex items-center gap-2">
                      <Building2 className="h-3.5 w-3.5 text-slate-400" />
                      {c.name}
                    </span>
                    <Badge>{c.currency_code}</Badge>
                  </button>
                ))}
              </div>
            )}
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}
