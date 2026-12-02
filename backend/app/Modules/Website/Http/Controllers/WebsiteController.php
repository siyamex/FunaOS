<?php

namespace App\Modules\Website\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Website\Models\WebsitePage;
use App\Modules\Website\Models\WebsitePost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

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
            'slug' => Str::slug($data['title']) . '-' . Str::lower(Str::random(4)),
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
