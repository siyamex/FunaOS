import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, Download, FileText, Pencil, Plus, Upload } from 'lucide-react';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Card } from '@/components/ui/Card';
import { Dialog, DialogContent } from '@/components/ui/Dialog';
import { Input, Label } from '@/components/ui/Input';
import { apiDownload, apiRequest } from '@/lib/api';
import { useAppStore } from '@/store/useAppStore';

interface DocumentRow {
  id: string;
  folder: string;
  title: string;
  doc_type: string;
  version: number;
  status: string;
  content: string;
  file_name?: string | null;
  mime_type?: string | null;
  file_size_bytes?: number | null;
}

export function DocumentsPage() {
  const queryClient = useQueryClient();
  const { addToast } = useAppStore();
  const [open, setOpen] = useState(false);
  const [uploadOpen, setUploadOpen] = useState(false);
  const [searchQuery, setSearchQuery] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [title, setTitle] = useState('');
  const [folder, setFolder] = useState('Operations SOPs');
  const [docType, setDocType] = useState<'wiki' | 'policy' | 'contract' | 'template'>('wiki');
  const [content, setContent] = useState('');
  const [uploadTitle, setUploadTitle] = useState('');
  const [uploadFolder, setUploadFolder] = useState('Contracts');
  const [uploadFile, setUploadFile] = useState<File | null>(null);
  const [editingDoc, setEditingDoc] = useState<DocumentRow | null>(null);
  const [editTitle, setEditTitle] = useState('');
  const [editFolder, setEditFolder] = useState('');
  const [editDocType, setEditDocType] = useState<'wiki' | 'policy' | 'contract' | 'template'>('wiki');
  const [editContent, setEditContent] = useState('');

  const { data: res } = useQuery({
    queryKey: ['documents', searchQuery, statusFilter],
    queryFn: () => {
      const params = new URLSearchParams();
      if (searchQuery.trim()) params.set('q', searchQuery.trim());
      if (statusFilter) params.set('status', statusFilter);
      const qs = params.toString();
      return apiRequest<DocumentRow[]>(qs ? `/documents?${qs}` : '/documents');
    },
  });

  const createMutation = useMutation({
    mutationFn: () =>
      apiRequest('/documents', {
        method: 'POST',
        body: JSON.stringify({ title, folder, doc_type: docType, content }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['documents'] });
      setOpen(false);
      setTitle('');
      setContent('');
      addToast({ title: 'Document saved (v1)', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Error', description: e.message, variant: 'error' }),
  });

  const updateStatusMutation = useMutation({
    mutationFn: ({ id, status }: { id: string; status: 'approved' | 'archived' }) =>
      apiRequest(`/documents/${id}`, { method: 'PATCH', body: JSON.stringify({ status }) }),
    onSuccess: async (_, vars) => {
      await queryClient.invalidateQueries({ queryKey: ['documents'] });
      addToast({ title: `Document ${vars.status}`, variant: 'success' });
    },
  });

  const saveEditMutation = useMutation({
    mutationFn: () =>
      apiRequest(`/documents/${editingDoc?.id}`, {
        method: 'PATCH',
        body: JSON.stringify({
          title: editTitle,
          folder: editFolder,
          doc_type: editDocType,
          content: editContent,
        }),
      }),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['documents'] });
      setEditingDoc(null);
      addToast({ title: 'Document content updated', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Update failed', description: e.message, variant: 'error' }),
  });

  const uploadMutation = useMutation({
    mutationFn: () => {
      const form = new FormData();
      form.append('title', uploadTitle);
      form.append('folder', uploadFolder);
      if (uploadFile) {
        form.append('file', uploadFile);
      }
      return apiRequest('/documents/upload', { method: 'POST', body: form });
    },
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: ['documents'] });
      setUploadOpen(false);
      setUploadTitle('');
      setUploadFile(null);
      addToast({ title: 'Binary document uploaded', variant: 'success' });
    },
    onError: (e: Error) => addToast({ title: 'Upload failed', description: e.message, variant: 'error' }),
  });

  const downloadDoc = async (doc: DocumentRow) => {
    try {
      await apiDownload(`/documents/${doc.id}/download`, doc.file_name || `${doc.title}.bin`);
    } catch (e) {
      addToast({ title: 'Download failed', description: (e as Error).message, variant: 'error' });
    }
  };

  const exportIndexCsv = async () => {
    try {
      const params = new URLSearchParams();
      if (searchQuery.trim()) params.set('q', searchQuery.trim());
      if (statusFilter) params.set('status', statusFilter);
      const qs = params.toString();
      await apiDownload(qs ? `/documents/export?${qs}` : '/documents/export', 'documents-index.csv');
      addToast({ title: 'Documents index CSV downloaded', variant: 'success' });
    } catch (e) {
      addToast({ title: 'Export failed', description: (e as Error).message, variant: 'error' });
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold tracking-tight text-slate-900">Documents & Knowledge Wiki</h1>
          <p className="text-sm text-slate-500">Versioned internal documentation, binary file storage, SOPs, and approvals.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={exportIndexCsv}>
            <Download className="h-4 w-4" /> Export Index CSV
          </Button>
          <Button variant="secondary" onClick={() => setUploadOpen(true)}>
            <Upload className="h-4 w-4" /> Upload File
          </Button>
          <Button onClick={() => setOpen(true)}>
            <Plus className="h-4 w-4" /> New Document
          </Button>
        </div>
      </div>

      <div className="flex flex-wrap gap-2">
        <Input
          className="max-w-xs"
          placeholder="Search title or folder..."
          value={searchQuery}
          onChange={(e) => setSearchQuery(e.target.value)}
        />
        <select
          aria-label="Filter Document Status"
          value={statusFilter}
          onChange={(e) => setStatusFilter(e.target.value)}
          className="h-9 rounded-lg border border-slate-200 bg-white px-3 text-sm"
        >
          <option value="">All Statuses</option>
          <option value="draft">Draft</option>
          <option value="approved">Approved</option>
          <option value="archived">Archived</option>
        </select>
      </div>

      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        {(res?.data || []).map((doc) => (
          <Card key={doc.id} className="p-5 space-y-2 text-xs">
            <div className="flex items-start justify-between gap-2">
              <div className="flex items-center gap-2">
                <FileText className="h-4 w-4 text-indigo-600" />
                <div>
                  <p className="text-sm font-semibold text-slate-900">{doc.title}</p>
                  <p className="text-slate-500">{doc.folder} · {doc.doc_type} · v{doc.version}</p>
                </div>
              </div>
              <Badge variant={doc.status === 'approved' ? 'success' : 'neutral'}>{doc.status}</Badge>
            </div>
            <p className="line-clamp-3 text-slate-600">{doc.content}</p>
            <div className="flex flex-wrap gap-2 pt-2">
              <Button
                size="sm"
                variant="outline"
                onClick={() => {
                  setEditingDoc(doc);
                  setEditTitle(doc.title);
                  setEditFolder(doc.folder);
                  setEditDocType((doc.doc_type as typeof editDocType) || 'wiki');
                  setEditContent(doc.content || '');
                }}
              >
                <Pencil className="h-3.5 w-3.5" /> View / Edit Content
              </Button>
              {doc.file_name && (
                <Button size="sm" variant="secondary" onClick={() => downloadDoc(doc)}>
                  <Download className="h-3.5 w-3.5" /> {doc.file_name}
                </Button>
              )}
              {doc.status === 'draft' && (
                <Button size="sm" variant="outline" onClick={() => updateStatusMutation.mutate({ id: doc.id, status: 'approved' })}>
                  <CheckCircle2 className="h-3.5 w-3.5" /> Approve (Bump Version)
                </Button>
              )}
              {doc.status !== 'archived' && (
                <Button size="sm" variant="ghost" onClick={() => updateStatusMutation.mutate({ id: doc.id, status: 'archived' })}>
                  Archive
                </Button>
              )}
            </div>
          </Card>
        ))}
      </div>

      <Dialog open={uploadOpen} onOpenChange={setUploadOpen}>
        <DialogContent title="Upload Binary File">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="up-title">Document Title</Label>
              <Input id="up-title" value={uploadTitle} onChange={(e) => setUploadTitle(e.target.value)} placeholder="Signed Vendor MSA" />
            </div>
            <div className="space-y-1">
              <Label htmlFor="up-folder">Folder</Label>
              <Input id="up-folder" value={uploadFolder} onChange={(e) => setUploadFolder(e.target.value)} />
            </div>
            <div className="space-y-1">
              <Label htmlFor="up-file">File (PDF, CSV, TXT, PNG, JPG, JSON, MD)</Label>
              <Input id="up-file" type="file" onChange={(e) => setUploadFile(e.target.files?.[0] ?? null)} />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setUploadOpen(false)}>Cancel</Button>
              <Button loading={uploadMutation.isPending} disabled={!uploadTitle || !uploadFile} onClick={() => uploadMutation.mutate()}>
                Upload
              </Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Create Knowledge Document">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="doc-title">Title</Label>
              <Input id="doc-title" value={title} onChange={(e) => setTitle(e.target.value)} />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1">
                <Label htmlFor="doc-folder">Folder</Label>
                <Input id="doc-folder" value={folder} onChange={(e) => setFolder(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="doc-type">Document Type</Label>
                <select
                  id="doc-type"
                  value={docType}
                  onChange={(e) => setDocType(e.target.value as typeof docType)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="wiki">Wiki</option>
                  <option value="policy">Policy</option>
                  <option value="contract">Contract</option>
                  <option value="template">Template</option>
                </select>
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="doc-body">Content</Label>
              <textarea
                id="doc-body"
                rows={4}
                value={content}
                onChange={(e) => setContent(e.target.value)}
                className="w-full rounded-lg border border-slate-200 p-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
              />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setOpen(false)}>Cancel</Button>
              <Button loading={createMutation.isPending} onClick={() => createMutation.mutate()}>Save Draft</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={!!editingDoc} onOpenChange={(o) => !o && setEditingDoc(null)}>
        <DialogContent title={`Edit Document — ${editingDoc?.title || ''}`} className="max-w-lg">
          <div className="space-y-3">
            <div className="space-y-1">
              <Label htmlFor="ed-doc-title">Title</Label>
              <Input id="ed-doc-title" value={editTitle} onChange={(e) => setEditTitle(e.target.value)} />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div className="space-y-1">
                <Label htmlFor="ed-doc-folder">Folder</Label>
                <Input id="ed-doc-folder" value={editFolder} onChange={(e) => setEditFolder(e.target.value)} />
              </div>
              <div className="space-y-1">
                <Label htmlFor="ed-doc-type">Type</Label>
                <select
                  id="ed-doc-type"
                  value={editDocType}
                  onChange={(e) => setEditDocType(e.target.value as typeof editDocType)}
                  className="h-9 w-full rounded-lg border border-slate-200 bg-white px-2.5 text-sm"
                >
                  <option value="wiki">Wiki</option>
                  <option value="policy">Policy</option>
                  <option value="contract">Contract</option>
                  <option value="template">Template</option>
                </select>
              </div>
            </div>
            <div className="space-y-1">
              <Label htmlFor="ed-doc-body">Content</Label>
              <textarea
                id="ed-doc-body"
                rows={6}
                value={editContent}
                onChange={(e) => setEditContent(e.target.value)}
                className="w-full rounded-lg border border-slate-200 p-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
              />
            </div>
            <div className="flex justify-end gap-2 pt-2">
              <Button variant="outline" onClick={() => setEditingDoc(null)}>Cancel</Button>
              <Button loading={saveEditMutation.isPending} onClick={() => saveEditMutation.mutate()}>Save Changes</Button>
            </div>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
