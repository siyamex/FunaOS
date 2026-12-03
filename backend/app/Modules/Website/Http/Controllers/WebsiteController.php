<?php

namespace App\Modules\Website\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Website\Models\WebsitePage;
use App\Modules\Website\Models\WebsitePost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WebsiteController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => [
                'pages' => WebsitePage::query()->orderBy('slug')->get(),
                'posts' => WebsitePost::query()->orderByDesc('created_at')->get(),
            ],
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        $this->ensureEnabled();

        $rows = [];
        foreach (WebsitePage::query()->orderBy('slug')->get() as $page) {
            $rows[] = [
                'page',
                $page->slug,
                $page->title,
                $page->locale,
                $page->status,
                'v'.$page->version,
                $page->updated_at?->toIso8601String() ?? '',
            ];
        }
        foreach (WebsitePost::query()->orderByDesc('created_at')->get() as $post) {
            $rows[] = [
                'post',
                $post->slug,
                $post->title,
                'en',
                $post->status,
                'v1',
                $post->published_at?->toIso8601String() ?? '',
            ];
        }

        $this->audit->record('website.content.exported', 'website_page', $this->context->companyId(), null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'website-cms-content-'.now()->format('Y-m-d').'.csv',
            ['Kind', 'Slug', 'Title', 'Locale', 'Status', 'Version', 'Published / Updated At'],
            $rows,
        );
    }

    public function storePage(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120'],
            'locale' => ['nullable', 'string', 'max:16'],
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'sections' => ['required', 'array', 'min:1'],
        ]);

        $slug = Str::slug($data['slug'] ?? $data['title']);
        $locale = $data['locale'] ?? 'en';

        $page = WebsitePage::query()->create([
            'slug' => $slug,
            'title' => $data['title'],
            'locale' => $locale,
            'seo_title' => $data['seo_title'] ?? $data['title'],
            'seo_description' => $data['seo_description'] ?? null,
            'sections' => $data['sections'],
            'status' => 'draft',
            'version' => 1,
        ]);

        return response()->json(['data' => $page], 201);
    }

    public function publishPage(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $page = WebsitePage::query()->findOrFail($id);
        $page->update(['status' => 'published', 'version' => $page->version + 1]);

        $this->audit->record('website.page.published', 'website_page', $page->id, null, [
            'slug' => $page->slug,
            'version' => $page->version,
        ]);

        return response()->json(['data' => $page->fresh()]);
    }

    public function unpublishPage(string $id): JsonResponse
    {
        $this->ensureEnabled();
        $page = WebsitePage::query()->findOrFail($id);
        $page->update(['status' => 'draft']);

        $this->audit->record('website.page.unpublished', 'website_page', $page->id, null, [
            'slug' => $page->slug,
            'version' => $page->version,
        ]);

        return response()->json(['data' => $page->fresh()]);
    }

    public function updatePage(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $page = WebsitePage::query()->findOrFail($id);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'seo_title' => ['nullable', 'string', 'max:255'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'locale' => ['sometimes', 'string', 'max:16'],
            'sections' => ['sometimes', 'array', 'min:1'],
        ]);

        $page->update([
            ...$data,
            'version' => $page->version + 1,
        ]);

        $this->audit->record('website.page.updated', 'website_page', $page->id, null, [
            'slug' => $page->slug,
            'version' => $page->version,
        ]);

        return response()->json(['data' => $page->fresh()]);
    }

    public function publicIndex(Request $request): JsonResponse
    {
        $pagesQuery = WebsitePage::query()->withoutGlobalScopes()
            ->where('status', 'published')
            ->orderBy('slug');
        $postsQuery = WebsitePost::query()->withoutGlobalScopes()
            ->where('status', 'published')
            ->orderByDesc('published_at');

        if ($companyId = $request->query('company_id')) {
            $pagesQuery->where('company_id', $companyId);
            $postsQuery->where('company_id', $companyId);
        }

        return response()->json([
            'data' => [
                'pages' => $pagesQuery->get(),
                'posts' => $postsQuery->get(),
            ],
        ]);
    }

    public function publicShow(Request $request, string $slug): JsonResponse
    {
        $query = WebsitePage::query()->withoutGlobalScopes()
            ->where('slug', $slug)
            ->where('status', 'published');

        if ($companyId = $request->query('company_id')) {
            $query->where('company_id', $companyId);
        }

        $page = $query->orderByDesc('version')->first();
        if (! $page) {
            return response()->json([
                'error' => ['code' => 'PAGE_NOT_FOUND', 'message' => 'Published page not found.'],
            ], 404);
        }

        $posts = WebsitePost::query()->withoutGlobalScopes()
            ->where('company_id', $page->company_id)
            ->where('status', 'published')
            ->orderByDesc('published_at')
            ->limit(6)
            ->get();

        return response()->json([
            'data' => [
                ...$page->toArray(),
                'posts' => $posts,
            ],
        ]);
    }

    public function publicShowPost(Request $request, string $slug): JsonResponse
    {
        $query = WebsitePost::query()->withoutGlobalScopes()
            ->where('slug', $slug)
            ->where('status', 'published');

        if ($companyId = $request->query('company_id')) {
            $query->where('company_id', $companyId);
        }

        $post = $query->first();
        if (! $post) {
            return response()->json([
                'error' => ['code' => 'POST_NOT_FOUND', 'message' => 'Published blog post not found.'],
            ], 404);
        }

        return response()->json(['data' => $post]);
    }

    public function storePost(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string'],
            'publish' => ['boolean'],
        ]);

        $post = WebsitePost::query()->create([
            'slug' => Str::slug($data['title']).'-'.Str::lower(Str::random(4)),
            'title' => $data['title'],
            'excerpt' => $data['excerpt'] ?? null,
            'body' => $data['body'],
            'status' => ($data['publish'] ?? true) ? 'published' : 'draft',
            'published_at' => ($data['publish'] ?? true) ? now() : null,
            'author_id' => $request->user()->id,
        ]);

        $this->audit->record('website.post.created', 'website_post', $post->id, null, [
            'slug' => $post->slug,
            'status' => $post->status,
        ]);

        return response()->json(['data' => $post], 201);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'website')) {
            throw new DomainException('Website CMS module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
