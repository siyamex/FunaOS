import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, Lock, Settings2, Trash2 } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { AppIcon } from '@/core/shell/IconMap';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';
import type { ModuleInfo } from '@/types/core';

export function ModulesPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [configuring, setConfiguring] = useState<ModuleInfo | null>(null);
  const [configDraft, setConfigDraft] = useState<Record<string, unknown>>({});
  const [uninstalling, setUninstalling] = useState<ModuleInfo | null>(null);
  const [uninstallPolicy, setUninstallPolicy] = useState<'retain_data' | 'export_and_purge'>('retain_data');
  const [confirmation, setConfirmation] = useState('');

  const { data: modulesRes, isLoading } = useQuery({
    queryKey: ['modules'],
    queryFn: () => apiRequest<ModuleInfo[]>('/modules'),
  });

  const refresh = async () => {
    await queryClient.invalidateQueries({ queryKey: ['modules'] });
    await queryClient.invalidateQueries({ queryKey: ['bootstrap'] });
  };

  const lifecycleMutation = useMutation({
    mutationFn: ({ slug, action }: { slug: string; action: 'install' | 'enable' | 'disable' }) =>
      apiRequest(`/modules/${slug}/${action}`, { method: 'POST' }),
    onSuccess: async (_, vars) => {
      await refresh();
      addToast({ title: `Module ${vars.slug} ${vars.action}d`, variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Module action failed', description: err.message, variant: 'error' }),
  });

  const configureMutation = useMutation({
    mutationFn: ({ slug, config }: { slug: string; config: Record<string, unknown> }) =>
      apiRequest(`/modules/${slug}/configure`, {
        method: 'PATCH',
        body: JSON.stringify({ config }),
      }),
    onSuccess: async () => {
      await refresh();
      setConfiguring(null);
      addToast({ title: 'Module configuration saved', variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Save failed', description: err.message, variant: 'error' }),
  });

  const uninstallMutation = useMutation({
    mutationFn: ({ slug, policy, confirmationText }: { slug: string; policy: string; confirmationText?: string }) =>
      apiRequest(`/modules/${slug}/uninstall`, {
        method: 'POST',
        body: JSON.stringify({ policy, confirmation: confirmationText }),
      }),
    onSuccess: async () => {
      await refresh();
      setUninstalling(null);
      setConfirmation('');
      addToast({ title: 'Module uninstalled safely', variant: 'success' });
    },
    onError: (err: Error) => addToast({ title: 'Uninstall blocked', description: err.message, variant: 'error' }),
  });

  const modules = modulesRes?.data || [];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Application Module Center</h1>
          <p className="text-sm text-slate-500">
            Install, enable, configure, inspect dependencies, and safely uninstall platform modules.
          </p>
        </div>
        <Button
          variant="outline"
          onClick={async () => {
            try {
              await apiDownload('/modules/export', 'funaos-modules.csv');
              addToast({ title: 'Module registry CSV downloaded', variant: 'success' });
            } catch (e) {
              addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
            }
          }}
        >
          <Download className="h-4 w-4" /> Export Modules CSV
        </Button>
      </div>

      {isLoading ? (
        <p className="text-sm text-slate-500">Loading module registry...</p>
      ) : (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
          {modules.map((mod) => (
            <Card key={mod.slug} className="flex flex-col justify-between p-5">
              <div>
                <div className="flex items-start justify-between gap-3">
                  <div className="flex items-center gap-3">
                    <AppIcon appKey={mod.slug} iconName={mod.icon} size="md" />
                    <div>
                      <div className="flex items-center gap-2">
                        <h2 className="text-sm font-semibold text-slate-900">{mod.name}</h2>
                        {mod.is_core && (
                          <Badge variant="info" className="gap-1">
                            <Lock className="h-2.5 w-2.5" /> Core
                          </Badge>
                        )}
                      </div>
                      <p className="text-xs text-slate-500">
                        {mod.slug} · v{mod.version} · {mod.category}
                      </p>
                    </div>
                  </div>
                  <Badge
                    variant={
                      mod.status === 'enabled'
                        ? 'success'
                        : mod.status === 'installed_disabled'
                          ? 'warning'
                          : 'neutral'
                    }
                  >
                    {mod.status.replace('_', ' ')}
                  </Badge>
                </div>

                <p className="mt-3 text-xs leading-relaxed text-slate-600">{mod.description}</p>

                <div className="mt-3 flex flex-wrap gap-3 text-[11px] text-slate-500">
                  <span>
                    Depends on:{' '}
                    <strong className="text-slate-700">
                      {mod.dependencies.length ? mod.dependencies.join(', ') : 'None'}
                    </strong>
                  </span>
                  {mod.dependents.length > 0 && (
                    <span>
                      Required by: <strong className="text-slate-700">{mod.dependents.join(', ')}</strong>
                    </span>
                  )}
                </div>
              </div>

              <div className="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                <span className="inline-flex items-center gap-1 text-xs text-emerald-700">
                  <CheckCircle2 className="h-3.5 w-3.5" />
                  Health: {mod.health.status}
                </span>

                <div className="flex flex-wrap items-center gap-2">
                  {(mod.status === 'not_installed' || mod.status === 'uninstalled_retained') && (
                    <Button
                      size="sm"
                      loading={lifecycleMutation.isPending}
                      onClick={() => lifecycleMutation.mutate({ slug: mod.slug, action: 'install' })}
                    >
                      Install & Enable
                    </Button>
                  )}

                  {mod.status === 'installed_disabled' && (
                    <Button
                      size="sm"
                      loading={lifecycleMutation.isPending}
                      onClick={() => lifecycleMutation.mutate({ slug: mod.slug, action: 'enable' })}
                    >
                      Enable
                    </Button>
                  )}

                  {mod.status === 'enabled' && !mod.is_core && (
                    <Button
                      size="sm"
                      variant="outline"
                      loading={lifecycleMutation.isPending}
                      onClick={() => lifecycleMutation.mutate({ slug: mod.slug, action: 'disable' })}
                    >
                      Disable
                    </Button>
                  )}

                  {(mod.status === 'enabled' || mod.status === 'installed_disabled') && (
                    <Button
                      size="sm"
                      variant="secondary"
                      onClick={() => {
                        setConfiguring(mod);
                        setConfigDraft(mod.config || {});
                      }}
                    >
                      <Settings2 className="h-3.5 w-3.5" /> Configure
                    </Button>
                  )}

                  {!mod.is_core && (mod.status === 'enabled' || mod.status === 'installed_disabled') && (
                    <Button
                      size="sm"
                      variant="ghost"
                      className="text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                      onClick={() => {
                        setUninstalling(mod);
                        setUninstallPolicy('retain_data');
                        setConfirmation('');
                      }}
                    >
                      <Trash2 className="h-3.5 w-3.5" />
                    </Button>
                  )}
                </div>
              </div>
            </Card>
          ))}
        </div>
      )}

      {/* Configure Module Dialog */}
      <Dialog open={!!configuring} onOpenChange={(o) => !o && setConfiguring(null)}>
        <DialogContent
          title={`Configure ${configuring?.name || ''}`}
          description="Changes are validated against the module settings schema and audit logged."
        >
          {configuring && (
            <div className="space-y-4">
              {Object.entries(configuring.settings_schema).map(([key, schema]) => (
                <div key={key} className="space-y-1.5">
                  <Label htmlFor={`cfg-${key}`}>{schema.label}</Label>
                  {schema.type === 'boolean' ? (
                    <div className="flex items-center gap-2">
                      <input
                        id={`cfg-${key}`}
                        type="checkbox"
                        checked={Boolean(configDraft[key])}
                        onChange={(e) => setConfigDraft({ ...configDraft, [key]: e.target.checked })}
                        className="h-4 w-4 rounded border-slate-300 text-indigo-600"
                      />
                      <span className="text-xs text-slate-600">Enabled</span>
                    </div>
                  ) : (
                    <Input
                      id={`cfg-${key}`}
                      type={schema.type === 'integer' ? 'number' : 'text'}
                      value={String(configDraft[key] ?? '')}
                      onChange={(e) => setConfigDraft({ ...configDraft, [key]: e.target.value })}
                    />
                  )}
                </div>
              ))}
              <div className="flex justify-end gap-2 pt-2">
                <Button variant="outline" onClick={() => setConfiguring(null)}>
                  Cancel
                </Button>
                <Button
                  loading={configureMutation.isPending}
                  onClick={() => configureMutation.mutate({ slug: configuring.slug, config: configDraft })}
                >
                  Save Configuration
                </Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Safe Uninstall Dialog */}
      <Dialog open={!!uninstalling} onOpenChange={(o) => !o && setUninstalling(null)}>
        <DialogContent
          title={`Uninstall ${uninstalling?.name || ''}`}
          description="FunaOS never silently deletes business records. Choose your data retention policy."
        >
          {uninstalling && (
            <div className="space-y-4">
              <div className="space-y-2">
                <label className="flex cursor-pointer items-start gap-2.5 rounded-lg border border-slate-200 p-3 hover:bg-slate-50">
                  <input
                    type="radio"
                    name="policy"
                    checked={uninstallPolicy === 'retain_data'}
                    onChange={() => setUninstallPolicy('retain_data')}
                    className="mt-1"
                  />
                  <div className="text-xs">
                    <p className="font-semibold text-slate-900">Retain Data (Recommended)</p>
                    <p className="text-slate-500">Disables the module and preserves all database records if re-installed later.</p>
                  </div>
                </label>

                <label className="flex cursor-pointer items-start gap-2.5 rounded-lg border border-rose-200 bg-rose-50/40 p-3">
                  <input
                    type="radio"
                    name="policy"
                    checked={uninstallPolicy === 'export_and_purge'}
                    onChange={() => setUninstallPolicy('export_and_purge')}
                    className="mt-1"
                  />
                  <div className="text-xs">
                    <p className="font-semibold text-rose-900">Export Snapshot & Purge Data</p>
                    <p className="text-rose-700">Generates a JSON snapshot and permanently removes this module&apos;s tenant records.</p>
                  </div>
                </label>
              </div>

              {uninstallPolicy === 'export_and_purge' && (
                <div className="space-y-1.5">
                  <Label htmlFor="confirm-purge">
                    Type <code className="font-mono font-bold">UNINSTALL {uninstalling.slug}</code> to confirm
                  </Label>
                  <Input
                    id="confirm-purge"
                    value={confirmation}
                    onChange={(e) => setConfirmation(e.target.value)}
                    placeholder={`UNINSTALL ${uninstalling.slug}`}
                  />
                </div>
              )}

              <div className="flex justify-end gap-2 pt-2">
                <Button variant="outline" onClick={() => setUninstalling(null)}>
                  Cancel
                </Button>
                <Button
                  variant={uninstallPolicy === 'export_and_purge' ? 'danger' : 'primary'}
                  loading={uninstallMutation.isPending}
                  onClick={() =>
                    uninstallMutation.mutate({
                      slug: uninstalling.slug,
                      policy: uninstallPolicy,
                      confirmationText: confirmation,
                    })
                  }
                >
                  Confirm Uninstall
                </Button>
              </div>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
