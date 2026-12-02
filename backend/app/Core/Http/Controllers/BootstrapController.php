<?php

namespace App\Core\Http\Controllers;

use App\Core\Audit\Models\AuditLog;
use App\Core\Health\SystemHealthService;
use App\Core\IAM\Models\LoginHistory;
use App\Core\IAM\Models\Role;
use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Notifications\Models\Notification;
use App\Core\Search\SearchRegistry;
use App\Core\Shared\Decimal;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Helpdesk\Models\HelpdeskTicket;
use App\Modules\Hr\Models\Employee;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Sales\Models\SalesSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly PermissionEvaluator $permissions,
        private readonly ModuleRegistry $modules,
        private readonly SearchRegistry $search,
        private readonly SystemHealthService $health,
        private readonly AccountingService $accounting,
        private readonly InventoryService $inventory,
    ) {
    }

    public function bootstrap(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenant = $this->context->tenant();
        $company = $this->context->company();

        $resolved = $this->permissions->resolveFor($user, $company);
        $allowedKeys = array_flip($resolved['permission_keys']);

        $nav = array_values(array_filter(
            $this->modules->enabledNavigationForTenant($tenant->id),
            fn (array $item) => $item['permission'] === null || isset($allowedKeys[$item['permission']]),
        ));

        $unreadNotifications = Notification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => [
                'tenant' => [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'plan' => $tenant->plan,
                    'status' => $tenant->status,
                ],
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'locale' => $user->locale,
                    'timezone' => $user->timezone,
                    'mfa_enabled' => $user->mfa_enabled,
                ],
                'active_company' => $company,
                'companies' => $user->companies()->where('is_active', true)->orderBy('name')->get(),
                'navigation' => $nav,
                'enabled_modules' => $this->modules->enabledSlugsForTenant($tenant->id)->values(),
                'permissions' => $resolved['permission_keys'],
                'unread_notifications' => $unreadNotifications,
            ],
        ]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $tenant = $this->context->tenant();
        $company = $this->context->company();

        $totalUsers = User::query()->where('tenant_id', $tenant->id)->count();
        $totalCompanies = Company::query()->where('tenant_id', $tenant->id)->where('is_active', true)->count();
        $totalRoles = Role::query()->where('tenant_id', $tenant->id)->count();
        $enabledModules = $this->modules->enabledSlugsForTenant($tenant->id)->count();

        $recentAudit = $this->permissions->can($user, 'core.audit.view', $company)
            ? AuditLog::query()
                ->where('tenant_id', $tenant->id)
                ->orderByDesc('id')
                ->limit(8)
                ->get(['id', 'event', 'actor_email', 'auditable_type', 'auditable_id', 'created_at'])
            : [];

        $recentLogins = LoginHistory::query()
            ->where('tenant_id', $tenant->id)
            ->when(! $this->permissions->can($user, 'core.users.view', $company), fn ($q) => $q->where('user_id', $user->id))
            ->orderByDesc('id')
            ->limit(6)
            ->get(['id', 'email', 'status', 'ip_address', 'created_at']);

        // 7-day audit activity series computed directly from audit_logs
        $activityByDay = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->subDays($i)->format('Y-m-d');
            $count = AuditLog::query()
                ->where('tenant_id', $tenant->id)
                ->whereDate('created_at', $day)
                ->count();
            $activityByDay[] = [
                'date' => now()->subDays($i)->format('M d'),
                'events' => $count,
            ];
        }

        $businessKpis = [];
        if ($company) {
            if ($this->permissions->can($user, 'accounting.ledger.view', $company)) {
                $pl = $this->accounting->financialStatements($company->id)['profit_and_loss'];
                $businessKpis['revenue'] = Decimal::round((string) $pl['revenue'], 2);
                $businessKpis['net_profit'] = Decimal::round((string) $pl['net_profit'], 2);
            }
            if ($this->permissions->can($user, 'invoicing.invoices.view', $company)) {
                $openInvoices = Invoice::query()
                    ->withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('invoice_type', 'customer_invoice')
                    ->whereIn('status', ['posted', 'partial'])
                    ->get(['amount_due', 'due_date']);
                $dueSum = '0.000000';
                $overdueCount = 0;
                $today = now()->toDateString();
                foreach ($openInvoices as $inv) {
                    $dueSum = Decimal::add($dueSum, (string) $inv->amount_due);
                    if ($inv->due_date && $inv->due_date->toDateString() < $today) {
                        $overdueCount++;
                    }
                }
                $businessKpis['receivables_due'] = Decimal::round($dueSum, 2);
                $businessKpis['overdue_invoices'] = $overdueCount;
            }
            if ($this->permissions->can($user, 'crm.leads.view', $company)) {
                $openLeads = CrmLead::query()
                    ->withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('status', 'open')
                    ->get(['expected_revenue']);
                $pipeVal = '0.000000';
                foreach ($openLeads as $l) {
                    $pipeVal = Decimal::add($pipeVal, (string) ($l->expected_revenue ?? '0'));
                }
                $businessKpis['open_leads'] = $openLeads->count();
                $businessKpis['crm_pipeline_value'] = Decimal::round($pipeVal, 2);
            }
            if ($this->permissions->can($user, 'sales.orders.view', $company)) {
                $subs = SalesSubscription::query()
                    ->withoutGlobalScopes()
                    ->where('company_id', $company->id)
                    ->where('status', 'active')
                    ->get(['billing_cycle', 'recurring_amount']);
                $mrr = '0.000000';
                foreach ($subs as $s) {
                    $monthly = match ($s->billing_cycle) {
                        'quarterly' => Decimal::div((string) $s->recurring_amount, '3'),
                        'annual' => Decimal::div((string) $s->recurring_amount, '12'),
                        default => (string) $s->recurring_amount,
                    };
                    $mrr = Decimal::add($mrr, $monthly);
                }
                $businessKpis['active_subscriptions'] = $subs->count();
                $businessKpis['mrr'] = Decimal::round($mrr, 2);
            }
            if ($this->permissions->can($user, 'hr.employees.view', $company)) {
                $businessKpis['employees_count'] = Employee::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('status', 'active')->count();
            }
            if ($this->permissions->can($user, 'helpdesk.tickets.view', $company)) {
                $businessKpis['open_tickets'] = HelpdeskTicket::query()->withoutGlobalScopes()->where('company_id', $company->id)->whereNotIn('stage', ['resolved', 'closed'])->count();
            }
            if ($this->permissions->can($user, 'inventory.stock.view', $company)) {
                $businessKpis['low_stock_items'] = count($this->inventory->reorderProposals($company->id));
            }
        }

        return response()->json([
            'data' => [
                'metrics' => [
                    'users' => $totalUsers,
                    'companies' => $totalCompanies,
                    'roles' => $totalRoles,
                    'enabled_modules' => $enabledModules,
                ],
                'business_kpis' => $businessKpis,
                'activity_series' => $activityByDay,
                'recent_audit' => $recentAudit,
                'recent_logins' => $recentLogins,
                'system_health' => $this->permissions->can($user, 'core.system.health', $company)
                    ? $this->health->check()
                    : null,
            ],
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $q = (string) $request->query('q', '');
        $limit = min(max((int) $request->query('limit', 20), 1), 50);

        return response()->json([
            'data' => $this->search->search($q, $user, $this->context->company(), $limit),
        ]);
    }

    public function publicHealth(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }

    public function systemHealth(): JsonResponse
    {
        return response()->json(['data' => $this->health->check()]);
    }
}
