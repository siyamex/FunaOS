import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, Globe, Plus, RotateCcw } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface WebsiteOverview {
  pages: Array<{
    id: string;
    slug: string;
    title: string;
    status: string;
    version: number;
    locale: string;
    sections: Array<{ id: string; type: string; heading: string; body?: string }>;
  }>;
  posts: Array<{ id: string; title: string; status: string; excerpt: string | null }>;
}

export function WebsiteBuilderPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [open, setOpen] = useState(false);
  const [title, setTitle] = useState('');
  const [heroHeading, setHeroHeading] = useState('Welcome to Our Modern Storefront');
  const [heroBody, setHeroBody] = useState('Powered by FunaOS Business Operating System.');
  const [postTitle, setPostTitle] = useState('');
  const [postBody, setPostBody] = useState('');

  const { data: res } = useQuery({
    queryKey: ['website-overview'],
    queryFn: () => apiRequest<WebsiteOverview>('/website/overview'),
  });

  const createPageMutation = useMutation({
    mutationFn: () =>
      apiRequest('/website/pages', {
        method: 'POST',
        body: JSON.stringify({
          title,
          sections: [
            { id: 'hero-1', type: 'hero', heading: heroHeading, body: heroBody },
            { id: 'features-1', type: 'features', heading: 'Why Choose Us', body: 'Real-time inventory and instant invoicing.' },
          ],
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['website-overview'] });
      setOpen(false);
      setTitle('');
      addToast({ title: 'Page draft created', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const publishMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/website/pages/${id}/publish`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['website-overview'] });
      addToast({ title: 'Page published', variant: 'success' });
    },
  });

  const unpublishMutation = useMutation({
    mutationFn: (id: string) => apiRequest(`/website/pages/${id}/unpublish`, { method: 'POST' }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['website-overview'] });
      addToast({ title: 'Page unpublished to draft', variant: 'default' });
    },
  });

  const createPostMutation = useMutation({
    mutationFn: () =>
      apiRequest('/website/posts', {
        method: 'POST',
        body: JSON.stringify({ title: postTitle, body: postBody, publish: true }),
      }),
    onSuccess: async () => {
      setPostTitle('');
      setPostBody('');
      await queryClient.invalidateQueries({ queryKey: ['website-overview'] });
      addToast({ title: 'Blog post published', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Post failed', description: e.message, variant: 'error' }),
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Website Builder & CMS</h1>
          <p className="text-sm text-slate-500">Section-based visual pages, multilingual content, SEO metadata, and versioned publishing.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button
            variant="outline"
            onClick={async () => {
              try {
                await apiDownload('/website/export', 'website-cms-content.csv');
                addToast({ title: 'Website CMS CSV downloaded', variant: 'success' });
              } catch (e) {
                addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
              }
            }}
          >
            <Download className="h-4 w-4" /> Export CMS CSV
          </Button>
          <Button onClick={() => setOpen(true)}>
            <Plus className="h-4 w-4" /> New Page
          </Button>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        {(res?.data.pages || []).map((p) => (
          <Card key={p.id} className="p-5 space-y-3 text-xs">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <Globe className="h-4 w-4 text-indigo-600" />
                <div>
                  <p className="text-sm font-semibold text-slate-900">{p.title}</p>
                  <p className="font-mono text-slate-500">/{p.slug} · {p.locale} · v{p.version}</p>
                </div>
              </div>
              <Badge variant={p.status === 'published' ? 'success' : 'warning'}>{p.status}</Badge>
            </div>
            <div className="space-y-1.5 rounded-lg border border-slate-200 bg-slate-50 p-3">
              {p.sections.map((s) => (
                <div key={s.id}>
                  <span className="font-semibold text-slate-800">[{s.type}] {s.heading}</span>
                  {s.body && <p className="text-slate-500">{s.body}</p>}
                </div>
              ))}
            </div>
            {p.status === 'draft' ? (
              <Button size="sm" onClick={() => publishMutation.mutate(p.id)}>
                <CheckCircle2 className="h-3.5 w-3.5" /> Publish Page
              </Button>
            ) : (
              <Button size="sm" variant="outline" onClick={() => unpublishMutation.mutate(p.id)}>
                <RotateCcw className="h-3.5 w-3.5" /> Unpublish
              </Button>
            )}
          </Card>
        ))}
      </div>

      <Card className="p-5 space-y-3">
        <h2 className="text-sm font-semibold text-slate-900">CMS Blog Posts ({(res?.data.posts || []).length})</h2>
        <div className="flex flex-wrap gap-2">
          <Input className="flex-1 min-w-44" placeholder="Post headline" value={postTitle} onChange={(e) => setPostTitle(e.target.value)} />
          <Input className="flex-1 min-w-56" placeholder="Post body summary..." value={postBody} onChange={(e) => setPostBody(e.target.value)} />
          <Button size="sm" disabled={!postTitle.trim() || !postBody.trim()} loading={createPostMutation.isPending} onClick={() => createPostMutation.mutate()}>
            Publish Post
          </Button>
        </div>
        {(res?.data.posts || []).length > 0 && (
          <div className="divide-y divide-slate-100 text-xs">
            {(res?.data.posts || []).map((post) => (
              <div key={post.id} className="flex items-center justify-between py-2">
                <span className="font-medium text-slate-900">{post.title}</span>
                <Badge variant={post.status === 'published' ? 'success' : 'neutral'}>{post.status}</Badge>
              </div>
            ))}
          </div>
        )}
      </Card>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Create Website Page">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="wb-title">Page Title</Label>
              <Input id="wb-title" value={title} onChange={(e) => setTitle(e.target.value)} placeholder="Home Landing" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="wb-h">Hero Heading</Label>
              <Input id="wb-h" value={heroHeading} onChange={(e) => setHeroHeading(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="wb-b">Hero Body</Label>
              <Input id="wb-b" value={heroBody} onChange={(e) => setHeroBody(e.target.value)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button loading={createPageMutation.isPending} onClick={() => createPageMutation.mutate()}>Create Page</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
