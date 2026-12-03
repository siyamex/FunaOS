<?php

namespace App\Core;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Console\Commands\RunBillingAndDunningCommand;
use App\Core\Console\Commands\RunDepreciationCommand;
use App\Core\Console\Commands\RunOperationalAlertsCommand;
use App\Core\Console\Commands\RunRecurringJournalsCommand;
use App\Core\IAM\Services\PasswordPolicyService;
use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\IAM\Services\TotpService;
use App\Core\ModuleEngine\Services\ModuleManager;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Modules\CoreAuditModule;
use App\Core\Modules\CoreIamModule;
use App\Core\Modules\CorePlatformModule;
use App\Core\Modules\WebhooksModule;
use App\Core\Notifications\Services\NotificationService;
use App\Core\Search\SearchRegistry;
use App\Core\Settings\Services\SettingsService;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Accounting\AccountingModule;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\AiAssistant\AiAssistantModule;
use App\Modules\AiAssistant\Services\AiOrchestratorService;
use App\Modules\AppBuilder\AppBuilderModule;
use App\Modules\Assets\AssetsModule;
use App\Modules\Collaboration\CollaborationModule;
use App\Modules\Contacts\ContactsModule;
use App\Modules\Crm\CrmModule;
use App\Modules\DataImport\DataImportModule;
use App\Modules\Documents\DocumentsModule;
use App\Modules\Ecommerce\EcommerceModule;
use App\Modules\Education\EducationModule;
use App\Modules\Expenses\ExpensesModule;
use App\Modules\Fleet\FleetModule;
use App\Modules\Grants\GrantsModule;
use App\Modules\Healthcare\HealthcareModule;
use App\Modules\Helpdesk\HelpdeskModule;
use App\Modules\Hr\HrModule;
use App\Modules\Inventory\InventoryModule;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Invoicing\InvoicingModule;
use App\Modules\Manufacturing\ManufacturingModule;
use App\Modules\Marketing\MarketingModule;
use App\Modules\Marketplace\MarketplaceModule;
use App\Modules\Payroll\PayrollModule;
use App\Modules\Payroll\Services\PayrollCalculatorService;
use App\Modules\Portal\PortalModule;
use App\Modules\Pos\PosModule;
use App\Modules\Products\ProductsModule;
use App\Modules\Products\Services\PriceListService;
use App\Modules\Projects\ProjectsModule;
use App\Modules\Purchase\PurchaseModule;
use App\Modules\Reports\ReportsModule;
use App\Modules\Reports\Services\ReportBuilderService;
use App\Modules\Saas\SaasModule;
use App\Modules\Sales\SalesModule;
use App\Modules\Website\WebsiteModule;
use App\Modules\Workflow\Services\WorkflowEngineService;
use App\Modules\Workflow\WorkflowModule;
use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CompanyContext::class);
        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(TotpService::class);
        $this->app->singleton(PasswordPolicyService::class);
        $this->app->singleton(NotificationService::class);
        $this->app->singleton(AuditLogService::class);
        $this->app->singleton(PermissionEvaluator::class);
        $this->app->singleton(ModuleManager::class);
        $this->app->singleton(SettingsService::class);
        $this->app->singleton(SearchRegistry::class);
        $this->app->singleton(InventoryService::class);
        $this->app->singleton(AccountingService::class);
        $this->app->singleton(PayrollCalculatorService::class);
        $this->app->singleton(AiOrchestratorService::class);
        $this->app->singleton(WorkflowEngineService::class);
        $this->app->singleton(ReportBuilderService::class);
        $this->app->singleton(PriceListService::class);
    }

    public function boot(): void
    {
        /** @var ModuleRegistry $registry */
        $registry = $this->app->make(ModuleRegistry::class);

        // Phase 1 Core
        $registry->register(new CorePlatformModule);
        $registry->register(new CoreIamModule);
        $registry->register(new CoreAuditModule);
        $registry->register(new WebhooksModule);

        // Phase 2 Essential Business Apps
        $registry->register(new ContactsModule);
        $registry->register(new ProductsModule);
        $registry->register(new CrmModule);
        $registry->register(new InventoryModule);
        $registry->register(new SalesModule);
        $registry->register(new PurchaseModule);
        $registry->register(new InvoicingModule);

        // Phase 3 Financial Management
        $registry->register(new AccountingModule);

        // Phase 4 Workforce Management
        $registry->register(new HrModule);
        $registry->register(new PayrollModule);

        // Phase 5 Operations & Productivity
        $registry->register(new ProjectsModule);
        $registry->register(new HelpdeskModule);
        $registry->register(new PosModule);
        $registry->register(new ManufacturingModule);
        $registry->register(new DocumentsModule);

        // Phase 6 Advanced Platform
        $registry->register(new AiAssistantModule);
        $registry->register(new WorkflowModule);
        $registry->register(new AppBuilderModule);
        $registry->register(new ReportsModule);

        // Phase 7 Ecosystem
        $registry->register(new MarketplaceModule);
        $registry->register(new SaasModule);

        // Digital Presence & Data Migration
        $registry->register(new WebsiteModule);
        $registry->register(new EcommerceModule);
        $registry->register(new DataImportModule);
        $registry->register(new ExpensesModule);
        $registry->register(new FleetModule);

        // Phase 10 Complete Platform
        $registry->register(new MarketingModule);
        $registry->register(new AssetsModule);
        $registry->register(new CollaborationModule);
        $registry->register(new PortalModule);

        // Industry Verticals
        $registry->register(new HealthcareModule);
        $registry->register(new EducationModule);
        $registry->register(new GrantsModule);

        if ($this->app->runningInConsole()) {
            $this->commands([
                RunOperationalAlertsCommand::class,
                RunRecurringJournalsCommand::class,
                RunBillingAndDunningCommand::class,
                RunDepreciationCommand::class,
            ]);
        }
    }
}
