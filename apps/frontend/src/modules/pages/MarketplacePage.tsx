import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, ShieldCheck, Trash2 } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface ListingRow {
  slug: string;
  name: string;
  kind: string;
  publisher: string;
  is_verified: boolean;
  version: string;
  price_monthly: string;
  description: string;
  installed_version: string | null;
}

export function MarketplacePage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();

  const { data: res } = useQuery({
    queryKey: ['marketplace'],
    queryFn: () => apiRequest<ListingRow[]>('/marketplace'),
  });

  const installMutation = useMutation({
    mutationFn: (slug: string) => apiRequest(`/marketplace/${slug}/install`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['marketplace'] });
      await queryClient.invalidateQueries({ queryKey: ['modules'] });
      await queryClient.invalidateQueries({ queryKey: ['bootstrap'] });
      addToast({ title: 'Package installed & activated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Install failed', description: e.message, variant: 'error' }),
  });

  const uninstallMutation = useMutation({
    mutationFn: (slug: string) => apiRequest(`/marketplace/${slug}/uninstall`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['marketplace'] });
      addToast({ title: 'Package uninstalled', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Uninstall failed', description: e.message, variant: 'error' }),
  });

  const exportCatalogCsv = async () => {
    try {
      await apiDownload('/marketplace/export', 'marketplace-catalog.csv');
      addToast({ title: 'Marketplace catalog CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Application & Localization Marketplace</h1>
          <p className="text-sm text-slate-500">Install verified industry packs, country localizations, and ecosystem extensions.</p>
        </div>
        <Button variant="outline" onClick={exportCatalogCsv}>
          <Download className="h-4 w-4" /> Export Catalog CSV
        </Button>
      </div>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
        {(res?.data || []).map((item) => (
          <Card key={item.slug} className="p-5 flex flex-col justify-between space-y-4">
            <div className="space-y-2">
              <div className="flex items-center justify-between">
                <Badge variant="info">{item.kind.replace('_', ' ')}</Badge>
                {item.is_verified && (
                  <span className="inline-flex items-center gap-1 text-[11px] font-medium text-emerald-700">
                    <ShieldCheck className="h-3.5 w-3.5" /> Verified
                  </span>
                )}
              </div>
              <h2 className="text-sm font-semibold text-slate-900">{item.name}</h2>
              <p className="text-xs text-slate-600">{item.description}</p>
            </div>

            <div className="flex items-center justify-between border-t border-slate-100 pt-3 text-xs">
              <span className="font-semibold text-slate-900">
                {Number(item.price_monthly) === 0 ? 'Free' : `$${Number(item.price_monthly).toFixed(0)}/mo`}
              </span>
              {item.installed_version ? (
                <div className="flex items-center gap-1.5">
                  <Badge variant="success" className="gap-1">
                    <CheckCircle2 className="h-3 w-3" /> Installed v{item.installed_version}
                  </Badge>
                  <Button
                    size="sm"
                    variant="ghost"
                    className="text-rose-600"
                    loading={uninstallMutation.isPending}
                    onClick={() => uninstallMutation.mutate(item.slug)}
                  >
                    <Trash2 className="h-3.5 w-3.5" /> Uninstall
                  </Button>
                </div>
              ) : (
                <Button size="sm" loading={installMutation.isPending} onClick={() => installMutation.mutate(item.slug)}>
                  <Download className="h-3.5 w-3.5" /> Install
                </Button>
              )}
            </div>
          </Card>
        ))}
      </div>
    </div>
  );
}
