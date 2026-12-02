<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Documents\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentsController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureEnabled();

        $folder = $request->query('folder');
        $status = $request->query('status');
        $search = trim((string) $request->query('q', ''));

        $docs = Document::query()
            ->when($folder, fn ($q) => $q->where('folder', $folder))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub->where('title', 'like', "%{$search}%")->orWhere('folder', 'like', "%{$search}%")))
            ->orderByDesc('updated_at')
            ->get();

        return response()->json([
            'data' => $docs,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();

        $folder = $request->query('folder');
        $status = $request->query('status');
        $search = trim((string) $request->query('q', ''));

        $docs = Document::query()
            ->when($folder, fn ($q) => $q->where('folder', $folder))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub->where('title', 'like', "%{$search}%")->orWhere('folder', 'like', "%{$search}%")))
            ->orderByDesc('updated_at')
            ->get();

        $rows = $docs->map(fn (Document $doc) => [
            $doc->title,
            $doc->folder,
            $doc->doc_type,
            'v' . $doc->version,
            $doc->status,
            $doc->file_name ?? '',
            (string) ($doc->file_size_bytes ?? 0),
            $doc->updated_at?->toIso8601String() ?? '',
        ])->all();

        $this->audit->record('documents.exported', 'document', $this->context->company()->id, null, [
            'row_count' => count($rows),
            'status_filter' => $status,
        ]);

        return CsvExport::streamDownload(
            'documents-index-' . now()->format('Y-m-d') . '.csv',
            ['Title', 'Folder', 'Doc Type', 'Version', 'Status', 'File Name', 'Size Bytes', 'Updated At'],
            $rows,
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'folder' => ['nullable', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:255'],
            'doc_type' => ['sometimes', 'in:wiki,policy,contract,template'],
            'content' => ['required', 'string'],
        ]);

        $doc = Document::query()->create([
            'folder' => $data['folder'] ?? 'General',
            'title' => $data['title'],
            'doc_type' => $data['doc_type'] ?? 'wiki',
            'version' => 1,
            'status' => 'draft',
            'content' => $data['content'],
            'created_by' => $request->user()->id,
        ]);

        $this->audit->record('documents.created', 'document', $doc->id, null, ['title' => $doc->title, 'folder' => $doc->folder]);

        return response()->json(['data' => $doc], 201);
    }

    public function upload(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'folder' => ['nullable', 'string', 'max:120'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,txt,csv,png,jpg,jpeg,json,md'],
        ]);

        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $storedName = Str::uuid()->toString() . ".{$ext}";
        $path = $file->storeAs("documents/{$this->context->tenantId()}", $storedName, 'local');

        $doc = Document::query()->create([
            'folder' => $request->input('folder', 'Uploads'),
            'title' => $request->input('title'),
            'doc_type' => 'contract',
            'version' => 1,
            'status' => 'draft',
            'content' => "Attached binary file: {$file->getClientOriginalName()}",
            'file_path' => $path,
            'file_name' => basename($file->getClientOriginalName()),
            'mime_type' => $file->getMimeType(),
            'file_size_bytes' => $file->getSize(),
            'created_by' => $request->user()->id,
        ]);

        $this->audit->record('documents.uploaded', 'document', $doc->id, null, [
            'title' => $doc->title,
            'file_name' => $doc->file_name,
        ]);

        return response()->json(['data' => $doc], 201);
    }

    public function download(string $id): StreamedResponse
    {
        $this->ensureEnabled();
        $doc = Document::query()->findOrFail($id);
        if (! $doc->file_path || ! Storage::disk('local')->exists($doc->file_path)) {
            throw new DomainException('No downloadable file attached to this document.', 'FILE_NOT_FOUND', 404);
        }

        $this->audit->record('documents.downloaded', 'document', $doc->id, null, [
            'file_name' => $doc->file_name,
        ]);

        return Storage::disk('local')->download($doc->file_path, $doc->file_name ?: 'document');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $doc = Document::query()->findOrFail($id);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'content' => ['sometimes', 'string'],
            'status' => ['sometimes', 'in:draft,approved,archived'],
        ]);

        $old = $doc->only(['status', 'version']);
        $doc->update([
            ...$data,
            'version' => $doc->version + 1,
            'approved_by' => ($data['status'] ?? null) === 'approved' ? $request->user()->id : $doc->approved_by,
        ]);

        $this->audit->record('documents.updated', 'document', $doc->id, $old, [
            'status' => $doc->status,
            'version' => $doc->version,
        ]);

        return response()->json(['data' => $doc->fresh()]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'documents')) {
            throw new DomainException('Documents module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
