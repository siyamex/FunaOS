import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Mail, Megaphone, Plus, Send, UserMinus, UserPlus } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface SubscriberRow {
  id: string;
  email: string;
  full_name?: string | null;
  consented: boolean;
  unsubscribed_at?: string | null;
}

interface ListRow {
  id: string;
  name: string;
  description?: string | null;
  subscribers: SubscriberRow[];
}

interface CampaignRow {
  id: string;
  name: string;
  channel: string;
  subject: string;
  status: string;
  recipients_count: number;
  sent_at?: string | null;
  list?: { id: string; name: string } | null;
}

export function MarketingPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [listName, setListName] = useState('');
  const [listDesc, setListDesc] = useState('');
  const [subEmail, setSubEmail] = useState('');
  const [subName, setSubName] = useState('');
  const [selectedListId, setSelectedListId] = useState('');
  const [campName, setCampName] = useState('');
  const [campChannel, setCampChannel] = useState<'email' | 'sms' | 'social'>('email');
  const [campSubject, setCampSubject] = useState('');
  const [campBody, setCampBody] = useState('');
  const [campScheduledAt, setCampScheduledAt] = useState('');
  const [campUtmSource, setCampUtmSource] = useState('');

  const { data: res } = useQuery({
    queryKey: ['marketing-overview'],
    queryFn: () => apiRequest<{ lists: ListRow[]; campaigns: CampaignRow[] }>('/marketing/overview'),
  });

  const lists = res?.data.lists ?? [];
  const campaigns = res?.data.campaigns ?? [];
  const activeListId = selectedListId || lists[0]?.id || '';

  const createListMutation = useMutation({
    mutationFn: () =>
      apiRequest<ListRow>('/marketing/lists', {
        method: 'POST',
        body: JSON.stringify({ name: listName, description: listDesc || undefined }),
      }),
    onSuccess: async (created) => {
      setListName('');
      setListDesc('');
      setSelectedListId(created.data.id);
      await queryClient.invalidateQueries({ queryKey: ['marketing-overview'] });
      addToast({ title: 'Mailing list created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed', description: e.message, variant: 'error' }),
  });

  const addSubscriberMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/marketing/lists/${activeListId}/subscribers`, {
        method: 'POST',
        body: JSON.stringify({ email: subEmail, full_name: subName || undefined, consented: true }),
      }),
    onSuccess: async () => {
      setSubEmail('');
      setSubName('');
      await queryClient.invalidateQueries({ queryKey: ['marketing-overview'] });
      addToast({ title: 'Subscriber opted in', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed', description: e.message, variant: 'error' }),
  });

  const unsubscribeMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/marketing/subscribers/${id}/unsubscribe`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['marketing-overview'] });
      addToast({ title: 'Consent revoked (unsubscribed)', variant: 'default' });
    },
  });

  const importContactsMutation = useMutation({
    mutationFn: () =>
      apiRequest<{ imported_count: number }>(`/marketing/lists/${activeListId}/import-contacts`, {
        method: 'POST',
        body: JSON.stringify({ segment: 'customers' }),
      }),
    onSuccess: async (resp) => {
      await queryClient.invalidateQueries({ queryKey: ['marketing-overview'] });
      addToast({ title: `Imported ${resp.data.imported_count} customer contacts`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Import failed', description: e.message, variant: 'error' }),
  });

  const sendCampaignMutation = useMutation({
    mutationFn: () =>
      apiRequest('/marketing/campaigns', {
        method: 'POST',
        body: JSON.stringify({
          list_id: activeListId,
          name: campName,
          channel: campChannel,
          subject: campSubject,
          body: campBody,
          ...(campScheduledAt ? { scheduled_at: campScheduledAt } : {}),
          ...(campUtmSource.trim() ? { utm_source: campUtmSource.trim() } : {}),
        }),
      }),
    onSuccess: async () => {
      setCampName('');
      setCampSubject('');
      setCampBody('');
      setCampScheduledAt('');
      setCampUtmSource('');
      await queryClient.invalidateQueries({ queryKey: ['marketing-overview'] });
      addToast({ title: 'Campaign dispatched to consented contacts', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed', description: e.message, variant: 'error' }),
  });

  const activeList = lists.find((l) => l.id === activeListId);

  const exportAudience = async () => {
    if (!activeList) return;
    try {
      await apiDownload(`/marketing/lists/${activeList.id}/export`, 'marketing-subscribers.csv');
      addToast({ title: 'Audience CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold tracking-tight text-slate-900">Marketing & Communications</h1>
        <p className="text-sm text-slate-500">
          Consent-aware mailing lists, opt-out compliance, and multi-channel campaigns.
        </p>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Card className="p-5">
          <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-900">
            <Plus className="h-4 w-4 text-indigo-600" /> Create Mailing List
          </h2>
          <form
            className="space-y-3"
            onSubmit={(e) => {
              e.preventDefault();
              createListMutation.mutate();
            }}
          >
            <div>
              <Label>List Name</Label>
              <Input value={listName} onChange={(e) => setListName(e.target.value)} placeholder="Enterprise Newsletter" required />
            </div>
            <div>
              <Label>Description</Label>
              <Input value={listDesc} onChange={(e) => setListDesc(e.target.value)} placeholder="Monthly product updates" />
            </div>
            <Button type="submit" className="w-full" disabled={createListMutation.isPending}>
              Create List
            </Button>
          </form>

          {activeList && (
            <form
              className="mt-6 space-y-3 border-t border-slate-100 pt-4"
              onSubmit={(e) => {
                e.preventDefault();
                addSubscriberMutation.mutate();
              }}
            >
              <h3 className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
                <UserPlus className="h-3.5 w-3.5" /> Add Opt-In Subscriber ({activeList.name})
              </h3>
              <Input type="email" value={subEmail} onChange={(e) => setSubEmail(e.target.value)} placeholder="lead@company.com" required />
              <Input value={subName} onChange={(e) => setSubName(e.target.value)} placeholder="Contact full name" />
              <Button type="submit" variant="secondary" className="w-full" disabled={addSubscriberMutation.isPending}>
                Subscribe With Consent
              </Button>
            </form>
          )}
        </Card>

        <Card className="p-5">
          <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 className="flex items-center gap-2 text-sm font-semibold text-slate-900">
              <Mail className="h-4 w-4 text-indigo-600" /> Mailing Lists & Subscribers
            </h2>
            {activeList && (
              <div className="flex flex-wrap gap-1.5">
                <Button size="sm" variant="secondary" loading={importContactsMutation.isPending} onClick={() => importContactsMutation.mutate()}>
                  <UserPlus className="h-3.5 w-3.5" /> Import CRM Customers
                </Button>
                <Button size="sm" variant="outline" onClick={exportAudience}>
                  <Download className="h-3.5 w-3.5" /> Export Audience CSV
                </Button>
              </div>
            )}
          </div>
          <div className="mb-4 flex flex-wrap gap-2">
            {lists.map((list) => (
              <button
                key={list.id}
                type="button"
                onClick={() => setSelectedListId(list.id)}
                className={`rounded-lg border px-3 py-1.5 text-xs font-medium transition ${
                  list.id === activeListId
                    ? 'border-indigo-600 bg-indigo-50 text-indigo-700'
                    : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                }`}
              >
                {list.name} ({list.subscribers.filter((s) => s.consented).length})
              </button>
            ))}
            {lists.length === 0 && <p className="text-xs text-slate-500">No lists yet.</p>}
          </div>

          <div className="space-y-2">
            {(activeList?.subscribers ?? []).map((sub) => (
              <div key={sub.id} className="flex items-center justify-between rounded-lg border border-slate-100 px-3 py-2 text-xs">
                <div>
                  <div className="font-medium text-slate-900">{sub.email}</div>
                  {sub.full_name && <div className="text-slate-500">{sub.full_name}</div>}
                </div>
                <div className="flex items-center gap-2">
                  <Badge variant={sub.consented ? 'success' : 'neutral'}>
                    {sub.consented ? 'Opted In' : 'Unsubscribed'}
                  </Badge>
                  {sub.consented && (
                    <Button
                      size="sm"
                      variant="ghost"
                      onClick={() => unsubscribeMutation.mutate(sub.id)}
                      title="Unsubscribe"
                    >
                      <UserMinus className="h-3.5 w-3.5 text-rose-600" />
                    </Button>
                  )}
                </div>
              </div>
            ))}
          </div>
        </Card>

        <Card className="p-5">
          <h2 className="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-900">
            <Megaphone className="h-4 w-4 text-indigo-600" /> Send Campaign
          </h2>
          <form
            className="space-y-3"
            onSubmit={(e) => {
              e.preventDefault();
              sendCampaignMutation.mutate();
            }}
          >
            <div>
              <Label>Campaign Name</Label>
              <Input value={campName} onChange={(e) => setCampName(e.target.value)} placeholder="Q4 Product Launch" required />
            </div>
            <div>
              <Label>Channel</Label>
              <select
                value={campChannel}
                onChange={(e) => setCampChannel(e.target.value as 'email' | 'sms' | 'social')}
                className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm"
              >
                <option value="email">Email</option>
                <option value="sms">SMS</option>
                <option value="social">Social</option>
              </select>
            </div>
            <div>
              <Label>Subject</Label>
              <Input value={campSubject} onChange={(e) => setCampSubject(e.target.value)} placeholder="Announcing FunaOS 2.0" required />
            </div>
            <div className="grid grid-cols-2 gap-2">
              <div>
                <Label>Schedule (Optional)</Label>
                <Input type="datetime-local" value={campScheduledAt} onChange={(e) => setCampScheduledAt(e.target.value)} />
              </div>
              <div>
                <Label>UTM Source (Optional)</Label>
                <Input value={campUtmSource} onChange={(e) => setCampUtmSource(e.target.value)} placeholder="newsletter" />
              </div>
            </div>
            <div>
              <Label>Message Body</Label>
              <textarea
                value={campBody}
                onChange={(e) => setCampBody(e.target.value)}
                rows={3}
                required
                className="w-full rounded-lg border border-slate-200 p-2 text-sm"
                placeholder="Write campaign announcement..."
              />
            </div>
            <Button type="submit" className="w-full" disabled={!activeListId || sendCampaignMutation.isPending}>
              <Send className="h-4 w-4" /> Dispatch Campaign
            </Button>
          </form>
        </Card>
      </div>

      <Card className="p-5">
        <h2 className="mb-3 text-sm font-semibold text-slate-900">Campaign Dispatch History</h2>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-slate-200 text-xs uppercase text-slate-500">
                <th className="py-2 pr-4">Campaign</th>
                <th className="py-2 pr-4">Audience List</th>
                <th className="py-2 pr-4">Channel</th>
                <th className="py-2 pr-4">Consented Recipients</th>
                <th className="py-2">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {campaigns.map((c) => (
                <tr key={c.id}>
                  <td className="py-2.5 pr-4 font-medium text-slate-900">{c.name}</td>
                  <td className="py-2.5 pr-4 text-slate-600">{c.list?.name ?? '—'}</td>
                  <td className="py-2.5 pr-4 uppercase text-xs text-slate-600">{c.channel}</td>
                  <td className="py-2.5 pr-4 font-mono">{c.recipients_count}</td>
                  <td className="py-2.5">
                    <Badge variant="success">{c.status}</Badge>
                  </td>
                </tr>
              ))}
              {campaigns.length === 0 && (
                <tr>
                  <td colSpan={5} className="py-6 text-center text-xs text-slate-500">
                    No campaigns sent yet.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </Card>
    </div>
  );
}
