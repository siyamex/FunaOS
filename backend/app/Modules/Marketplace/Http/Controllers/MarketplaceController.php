<?php

namespace App\Modules\Marketplace\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleManager;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Settings\Services\SettingsService;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Marketplace\Models\MarketplaceListing;
use App\Modules\Marketplace\Models\TenantMarketplaceInstall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketplaceController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly ModuleManager $moduleManager,
        private readonly SettingsService $settings,
        private readonly AuditLogService $audit,
    ) {}

    public function index(): JsonResponse
    {
        $this->ensureEnabled();
        $this->seedCatalog();

        $installed = TenantMarketplaceInstall::query()
            ->where('tenant_id', $this->context->tenantId())
            ->pluck('installed_version', 'listing_slug');

        $listings = MarketplaceListing::query()->orderBy('kind')->orderBy('name')->get()->map(fn ($l) => [
            ...$l->toArray(),
            'installed_version' => $installed[$l->slug] ?? null,
        ]);

        return response()->json(['data' => $listings]);
    }

    public function install(Request $request, string $slug): JsonResponse
    {
        $this->ensureEnabled();
        $this->seedCatalog();

        $listing = MarketplaceListing::query()->findOrFail($slug);
        $tenant = $this->context->tenant();
        $payload = $listing->package_payload ?? [];

        foreach ($payload['enable_modules'] ?? [] as $modSlug) {
            if ($this->modules->has($modSlug)) {
                $this->moduleManager->install($tenant, $modSlug, $request->user(), true);
            }
        }

        foreach ($payload['settings'] ?? [] as $s) {
            $this->settings->set($s['group'], $s['key'], $s['value'], $tenant->id, $this->context->companyId(), null, false, $request->user());
        }

        $install = TenantMarketplaceInstall::query()->updateOrCreate(
            ['tenant_id' => $tenant->id, 'listing_slug' => $listing->slug],
            ['installed_version' => $listing->version, 'license_status' => 'active'],
        );

        $this->audit->record('marketplace.package.installed', 'marketplace_listing', $listing->slug, null, ['version' => $listing->version]);

        return response()->json(['data' => $install], 201);
    }

    private function seedCatalog(): void
    {
        $items = [
            [
                'slug' => 'loc-mv-dhivehi',
                'name' => 'Maldives Localization (MVR, GST & Dhivehi)',
                'kind' => 'localization_pack',
                'publisher' => 'FunaOS Official',
                'version' => '1.0.0',
                'price_monthly' => '0.00',
                'description' => 'Configures Maldives GST 8% defaults, MVR currency formatting, and Dhivehi (dv) RTL language support.',
                'package_payload' => [
                    'settings' => [
                        ['group' => 'localization', 'key' => 'country_pack', 'value' => 'MV-GST-8'],
                        ['group' => 'localization', 'key' => 'rtl_supported', 'value' => true],
                    ],
                ],
            ],
            [
                'slug' => 'pack-retail-pos',
                'name' => 'Retail & Hospitality Accelerator Pack',
                'kind' => 'industry_pack',
                'publisher' => 'FunaOS Official',
                'version' => '1.1.0',
                'price_monthly' => '29.00',
                'description' => 'One-click activation for Products, Inventory, POS Register, Invoicing, and Double-Entry Accounting.',
                'package_payload' => [
                    'enable_modules' => ['contacts', 'products', 'inventory', 'accounting', 'invoicing', 'pos'],
                ],
            ],
            [
                'slug' => 'pack-webhooks-sync',
                'name' => 'Outbound Event Webhooks Connector',
                'kind' => 'app',
                'publisher' => 'FunaOS Official',
                'version' => '1.0.0',
                'price_monthly' => '0.00',
                'description' => 'Enables real-time HMAC-signed outbound webhook subscriptions across all ERP events.',
                'package_payload' => [
                    'enable_modules' => ['webhooks'],
                ],
            ],
            [
                'slug' => 'pack-healthcare-clinic',
                'name' => 'Healthcare Clinic & EMR Suite',
                'kind' => 'industry_pack',
                'publisher' => 'FunaOS Official',
                'version' => '1.0.0',
                'price_monthly' => '49.00',
                'description' => 'Activates Healthcare EMR (Patients & Encounters), Invoicing, Enterprise Assets, and Accounting.',
                'package_payload' => [
                    'enable_modules' => ['healthcare', 'assets', 'invoicing', 'accounting'],
                ],
            ],
            [
                'slug' => 'pack-education-campus',
                'name' => 'Education & Campus LMS Suite',
                'kind' => 'industry_pack',
                'publisher' => 'FunaOS Official',
                'version' => '1.0.0',
                'price_monthly' => '39.00',
                'description' => 'Activates Education Courses & Enrollments, Documents, and Partner Portal.',
                'package_payload' => [
                    'enable_modules' => ['education', 'documents', 'portal', 'invoicing'],
                ],
            ],
            [
                'slug' => 'pack-ngo-grants',
                'name' => 'NGO, Grants & Public Sector Fund Suite',
                'kind' => 'industry_pack',
                'publisher' => 'FunaOS Official',
                'version' => '1.0.0',
                'price_monthly' => '29.00',
                'description' => 'Activates Restricted Donor Grants & Fund Accounting alongside Core Double-Entry Accounting.',
                'package_payload' => [
                    'enable_modules' => ['grants', 'accounting', 'projects', 'documents'],
                ],
            ],
        ];

        foreach ($items as $item) {
            MarketplaceListing::query()->firstOrCreate(['slug' => $item['slug']], $item);
        }
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'marketplace')) {
            throw new DomainException('Marketplace module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
