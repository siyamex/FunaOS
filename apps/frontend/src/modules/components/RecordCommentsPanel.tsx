import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { MessageSquare, Send } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Input } from '@/components/ui/Input';
import { apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface CommentRow {
  id: string;
  body: string;
  is_internal: boolean;
  created_at: string;
  author?: { id: string; name: string; email: string } | null;
}

export function RecordCommentsPanel({
  entityType,
  entityId,
  title = 'Internal Discussion & Audit Notes',
}: {
  entityType: string;
  entityId: string;
  title?: string;
}) {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [body, setBody] = useState('');

  const { data: res, isLoading } = useQuery({
    queryKey: ['record-comments', entityType, entityId],
    queryFn: () =>
      apiRequest<CommentRow[]>(
        `/collaboration/comments?entity_type=${encodeURIComponent(entityType)}&entity_id=${encodeURIComponent(entityId)}`,
      ),
    enabled: Boolean(entityType && entityId),
  });

  const postMutation = useMutation({
    mutationFn: () =>
      apiRequest<CommentRow>('/collaboration/comments', {
        method: 'POST',
        body: JSON.stringify({
          entity_type: entityType,
          entity_id: entityId,
          body: body.trim(),
          is_internal: true,
        }),
      }),
    onSuccess: async () => {
      setBody('');
      await queryClient.invalidateQueries({ queryKey: ['record-comments', entityType, entityId] });
      addToast({ title: 'Comment posted', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Failed to post note', description: e.message, variant: 'error' }),
  });

  const comments = Array.isArray(res?.data) ? res.data : [];

  return (
    <Card className="p-4">
      <div className="mb-3 flex items-center justify-between">
        <div className="flex items-center gap-2 text-sm font-semibold text-slate-900">
          <MessageSquare className="h-4 w-4 text-indigo-600" />
          <span>{title}</span>
        </div>
        <Badge variant="neutral">{comments.length} notes</Badge>
      </div>

      <div className="mb-3 max-h-56 space-y-2 overflow-y-auto pr-1">
        {isLoading ? (
          <p className="text-xs text-slate-500">Loading thread...</p>
        ) : comments.length === 0 ? (
          <p className="text-xs text-slate-500">No notes yet on this record. Mention @teammates or log decisions below.</p>
        ) : (
          comments.map((c) => (
            <div key={c.id} className="rounded-lg border border-slate-100 bg-slate-50 p-2.5 text-xs">
              <div className="mb-1 flex items-center justify-between text-[11px] text-slate-500">
                <span className="font-semibold text-slate-800">{c.author?.name ?? 'User'}</span>
                <span>{new Date(c.created_at).toLocaleString()}</span>
              </div>
              <p className="whitespace-pre-wrap text-slate-700">{c.body}</p>
            </div>
          ))
        )}
      </div>

      <form
        className="flex gap-2"
        onSubmit={(e) => {
          e.preventDefault();
          if (body.trim()) {
            postMutation.mutate();
          }
        }}
      >
        <Input
          value={body}
          onChange={(e) => setBody(e.target.value)}
          placeholder="Add an internal note or decision log..."
          className="text-xs"
        />
        <Button type="submit" size="sm" disabled={postMutation.isPending || !body.trim()}>
          <Send className="h-3.5 w-3.5" />
          Post
        </Button>
      </form>
    </Card>
  );
}
