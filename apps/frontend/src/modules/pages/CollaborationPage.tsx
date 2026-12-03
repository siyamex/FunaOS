import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Download, Hash, Plus, Reply, Send } from 'lucide-react';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface ChannelMsg {
  id: string;
  body: string;
  parent_message_id?: string | null;
  created_at: string;
  author?: { id: string; name: string; email: string } | null;
}

interface ChannelRow {
  id: string;
  name: string;
  description?: string | null;
  messages: ChannelMsg[];
}

export function CollaborationPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [selectedId, setSelectedId] = useState('');
  const [newChannelName, setNewChannelName] = useState('');
  const [messageBody, setMessageBody] = useState('');
  const [replyTo, setReplyTo] = useState<ChannelMsg | null>(null);

  const { data: res } = useQuery({
    queryKey: ['collaboration-channels'],
    queryFn: () => apiRequest<ChannelRow[]>('/collaboration/channels'),
  });

  const channels = res?.data ?? [];
  const activeChannel = channels.find((c) => c.id === selectedId) ?? channels[0];

  const createChannelMutation = useMutation({
    mutationFn: () =>
      apiRequest<ChannelRow>('/collaboration/channels', {
        method: 'POST',
        body: JSON.stringify({ name: newChannelName }),
      }),
    onSuccess: async (created) => {
      setNewChannelName('');
      setSelectedId(created.data.id);
      await queryClient.invalidateQueries({ queryKey: ['collaboration-channels'] });
      addToast({ title: `Created #${created.data.name}`, variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed', description: e.message, variant: 'error' }),
  });

  const postMessageMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/collaboration/channels/${activeChannel?.id}/messages`, {
        method: 'POST',
        body: JSON.stringify({
          body: messageBody,
          ...(replyTo ? { parent_message_id: replyTo.id } : {}),
        }),
      }),
    onSuccess: async () => {
      setMessageBody('');
      setReplyTo(null);
      await queryClient.invalidateQueries({ queryKey: ['collaboration-channels'] });
    },
    onError: (e: Error) => addToast({ title: 'Message failed', description: e.message, variant: 'error' }),
  });

  const exportTranscript = async () => {
    if (!activeChannel) return;
    try {
      await apiDownload(`/collaboration/channels/${activeChannel.id}/export`, `channel-${activeChannel.name}.csv`);
      addToast({ title: `#${activeChannel.name} transcript CSV downloaded`, variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold tracking-tight text-slate-900">Team Channels & Collaboration</h1>
        <p className="text-sm text-slate-500">Real-time company messaging channels linked alongside ERP records.</p>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-4">
        <Card className="p-4">
          <h2 className="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Channels</h2>
          <div className="space-y-1">
            {channels.map((c) => (
              <button
                key={c.id}
                type="button"
                onClick={() => setSelectedId(c.id)}
                className={`flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm font-medium transition ${
                  c.id === activeChannel?.id ? 'bg-indigo-50 text-indigo-700' : 'text-slate-700 hover:bg-slate-50'
                }`}
              >
                <Hash className="h-3.5 w-3.5" />
                <span>{c.name}</span>
              </button>
            ))}
          </div>

          <form
            className="mt-4 flex gap-1.5 border-t border-slate-100 pt-4"
            onSubmit={(e) => {
              e.preventDefault();
              if (newChannelName.trim()) {
                createChannelMutation.mutate();
              }
            }}
          >
            <Input
              value={newChannelName}
              onChange={(e) => setNewChannelName(e.target.value)}
              placeholder="new-channel"
              className="text-xs"
            />
            <Button type="submit" size="sm" variant="secondary" disabled={!newChannelName.trim()}>
              <Plus className="h-3.5 w-3.5" />
            </Button>
          </form>
        </Card>

        <Card className="flex flex-col p-5 lg:col-span-3">
          {activeChannel ? (
            <>
              <div className="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                <div>
                  <h2 className="flex items-center gap-1.5 text-base font-semibold text-slate-900">
                    <Hash className="h-4 w-4 text-indigo-600" /> {activeChannel.name}
                  </h2>
                  {activeChannel.description && <p className="text-xs text-slate-500">{activeChannel.description}</p>}
                </div>
                <Button size="sm" variant="outline" onClick={exportTranscript}>
                  <Download className="h-3.5 w-3.5" /> Export Channel CSV
                </Button>
              </div>

              <div className="mb-4 max-h-96 flex-1 space-y-3 overflow-y-auto pr-1">
                {activeChannel.messages.map((msg) => {
                  const parent = msg.parent_message_id
                    ? activeChannel.messages.find((m) => m.id === msg.parent_message_id)
                    : null;
                  return (
                    <div
                      key={msg.id}
                      className={`rounded-lg border p-3 ${msg.parent_message_id ? 'ml-6 border-indigo-100 bg-indigo-50/40' : 'border-slate-100 bg-slate-50'}`}
                    >
                      {parent && (
                        <p className="mb-1 border-l-2 border-indigo-300 pl-2 text-[11px] text-slate-500">
                          Replying to {parent.author?.name ?? 'User'}: {parent.body.slice(0, 60)}
                        </p>
                      )}
                      <div className="mb-1 flex items-center justify-between text-xs text-slate-500">
                        <span className="font-semibold text-slate-800">{msg.author?.name ?? 'User'}</span>
                        <div className="flex items-center gap-2">
                          <span>{new Date(msg.created_at).toLocaleString()}</span>
                          <button
                            type="button"
                            onClick={() => setReplyTo(msg)}
                            className="inline-flex items-center gap-1 text-[11px] font-medium text-indigo-600 hover:text-indigo-800"
                          >
                            <Reply className="h-3 w-3" /> Reply
                          </button>
                        </div>
                      </div>
                      <p className="text-sm text-slate-800">{msg.body}</p>
                    </div>
                  );
                })}
                {activeChannel.messages.length === 0 && (
                  <p className="py-8 text-center text-xs text-slate-500">No messages in #{activeChannel.name} yet. Say hello!</p>
                )}
              </div>

              {replyTo && (
                <div className="mb-2 flex items-center justify-between rounded-md border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs text-indigo-800">
                  <span>Replying to <strong>{replyTo.author?.name ?? 'User'}</strong>: &ldquo;{replyTo.body.slice(0, 60)}&rdquo;</span>
                  <button type="button" onClick={() => setReplyTo(null)} className="text-indigo-600 hover:underline">Cancel</button>
                </div>
              )}

              <form
                className="flex gap-2"
                onSubmit={(e) => {
                  e.preventDefault();
                  if (messageBody.trim()) {
                    postMessageMutation.mutate();
                  }
                }}
              >
                <Input
                  value={messageBody}
                  onChange={(e) => setMessageBody(e.target.value)}
                  placeholder={`Message #${activeChannel.name}...`}
                />
                <Button type="submit" disabled={!messageBody.trim() || postMessageMutation.isPending}>
                  <Send className="h-4 w-4" /> Send
                </Button>
              </form>
            </>
          ) : (
            <p className="text-sm text-slate-500">Loading channels...</p>
          )}
        </Card>
      </div>
    </div>
  );
}
