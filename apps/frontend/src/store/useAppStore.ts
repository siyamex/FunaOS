import { create } from 'zustand';
import { persist } from 'zustand/middleware';
import type { LocaleCode } from '@/lib/i18n';

export interface ToastMessage {
  id: string;
  title: string;
  description?: string;
  variant?: 'default' | 'success' | 'error';
}

interface AppState {
  token: string | null;
  activeCompanyId: string | null;
  locale: LocaleCode;
  sidebarCollapsed: boolean;
  commandPaletteOpen: boolean;
  pinnedPaths: string[];
  recentPaths: string[];
  toasts: ToastMessage[];
  setToken: (token: string | null) => void;
  setActiveCompanyId: (companyId: string | null) => void;
  setLocale: (locale: LocaleCode) => void;
  toggleSidebar: () => void;
  setCommandPaletteOpen: (open: boolean) => void;
  togglePinnedPath: (path: string) => void;
  recordVisitedPath: (path: string) => void;
  addToast: (toast: Omit<ToastMessage, 'id'>) => void;
  removeToast: (id: string) => void;
  logout: () => void;
}

export const useAppStore = create<AppState>()(
  persist(
    (set) => ({
      token: null,
      activeCompanyId: null,
      locale: 'en',
      sidebarCollapsed: false,
      commandPaletteOpen: false,
      pinnedPaths: ['/'],
      recentPaths: [],
      toasts: [],
      setToken: (token) => set({ token }),
      setActiveCompanyId: (activeCompanyId) => set({ activeCompanyId }),
      setLocale: (locale) => set({ locale }),
      toggleSidebar: () => set((s) => ({ sidebarCollapsed: !s.sidebarCollapsed })),
      setCommandPaletteOpen: (commandPaletteOpen) => set({ commandPaletteOpen }),
      togglePinnedPath: (path) =>
        set((s) => ({
          pinnedPaths: s.pinnedPaths.includes(path)
            ? s.pinnedPaths.filter((p) => p !== path)
            : [...s.pinnedPaths, path],
        })),
      recordVisitedPath: (path) =>
        set((s) => {
          if (!path || path === '/' || path === '/login') return s;
          if (s.recentPaths[0] === path) return s;
          return { recentPaths: [path, ...s.recentPaths.filter((p) => p !== path)].slice(0, 6) };
        }),
      addToast: (toast) =>
        set((s) => ({
          toasts: [...s.toasts, { ...toast, id: Math.random().toString(36).slice(2) }],
        })),
      removeToast: (id) =>
        set((s) => ({
          toasts: s.toasts.filter((t) => t.id !== id),
        })),
      logout: () => set({ token: null, activeCompanyId: null }),
    }),
    {
      name: 'funaos-app-store',
      partialize: (state) => ({
        token: state.token,
        activeCompanyId: state.activeCompanyId,
        locale: state.locale,
        sidebarCollapsed: state.sidebarCollapsed,
        pinnedPaths: state.pinnedPaths,
        recentPaths: state.recentPaths,
      }),
    },
  ),
);
