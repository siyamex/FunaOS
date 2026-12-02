<?php

namespace App\Core\Search;

use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\ModuleEngine\Contracts\SearchProviderInterface;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Department;
use App\Models\User;
use App\Modules\Assets\Models\EnterpriseAsset;
use App\Modules\Documents\Models\Document;
use App\Modules\Education\Models\EducationCourse;
use App\Modules\Grants\Models\GrantProgram;
use App\Modules\Healthcare\Models\HealthcarePatient;
use App\Modules\Helpdesk\Models\HelpdeskTicket;
use App\Modules\Hr\Models\Employee;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Projects\Models\Project;

final class CoreSearchProvider implements SearchProviderInterface
{
    public function __construct(
        private readonly PermissionEvaluator $permissions,
        private readonly ModuleRegistry $modules,
    ) {
    }

    public function moduleSlug(): string
    {
        return 'core-platform';
    }

    public function search(string $query, User $user, ?Company $company, int $limit = 10): array
    {
        $results = [];
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $query) . '%';

        if ($this->permissions->can($user, 'core.users.view', $company)) {
            $users = User::query()
                ->where('tenant_id', $user->tenant_id)
                ->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)->orWhere('email', 'like', $like);
                })
                ->limit(5)
                ->get();

            foreach ($users as $u) {
                $results[] = [
                    'id' => $u->id,
                    'type' => 'user',
                    'title' => $u->name,
                    'subtitle' => $u->email,
                    'url' => '/iam/users',
                    'module' => 'core-iam',
                    'badge' => 'User',
                ];
            }
        }

        if ($this->permissions->can($user, 'core.companies.view', $company)) {
            $companies = $user->companies()
                ->where(function ($q) use ($like) {
                    $q->where('companies.name', 'like', $like)->orWhere('companies.code', 'like', $like);
                })
                ->limit(5)
                ->get();

            foreach ($companies as $c) {
                $results[] = [
                    'id' => $c->id,
                    'type' => 'company',
                    'title' => $c->name,
                    'subtitle' => "{$c->code} • {$c->currency_code}",
                    'url' => '/settings',
                    'module' => 'core-platform',
                    'badge' => 'Company',
                ];
            }
        }

        if ($company && $this->permissions->can($user, 'core.companies.view', $company)) {
            $departments = Department::query()
                ->where('company_id', $company->id)
                ->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)->orWhere('code', 'like', $like);
                })
                ->limit(5)
                ->get();

            foreach ($departments as $d) {
                $results[] = [
                    'id' => $d->id,
                    'type' => 'department',
                    'title' => $d->name,
                    'subtitle' => "Department ({$d->code})",
                    'url' => '/settings',
                    'module' => 'core-platform',
                    'badge' => 'Department',
                ];
            }
        }

        if ($this->permissions->can($user, 'core.modules.view', $company)) {
            $qLower = mb_strtolower($query);
            foreach ($this->modules->all() as $module) {
                $m = $module->manifest();
                if (str_contains(mb_strtolower($m->name), $qLower) || str_contains(mb_strtolower($m->slug), $qLower)) {
                    $results[] = [
                        'id' => $m->slug,
                        'type' => 'module',
                        'title' => $m->name,
                        'subtitle' => "{$m->category} • v{$m->version}",
                        'url' => '/modules',
                        'module' => 'core-platform',
                        'badge' => 'Module',
                    ];
                }
            }
        }

        if ($company && $this->permissions->can($user, 'invoicing.invoices.view', $company)) {
            $invoices = Invoice::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('company_id', $company->id)
                ->where('invoice_number', 'like', $like)
                ->limit(4)
                ->get();

            foreach ($invoices as $inv) {
                $results[] = [
                    'id' => $inv->id,
                    'type' => 'invoice',
                    'title' => $inv->invoice_number,
                    'subtitle' => strtoupper((string) $inv->invoice_type) . " • {$inv->status} • {$inv->grand_total} {$inv->currency_code}",
                    'url' => '/invoicing',
                    'module' => 'invoicing',
                    'badge' => 'Invoice',
                ];
            }
        }

        if ($company && $this->permissions->can($user, 'documents.files.view', $company)) {
            $docs = Document::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('company_id', $company->id)
                ->where(function ($q) use ($like) {
                    $q->where('title', 'like', $like)->orWhere('folder', 'like', $like);
                })
                ->limit(4)
                ->get();

            foreach ($docs as $doc) {
                $results[] = [
                    'id' => $doc->id,
                    'type' => 'document',
                    'title' => $doc->title,
                    'subtitle' => "{$doc->folder} • v{$doc->version}",
                    'url' => '/documents',
                    'module' => 'documents',
                    'badge' => 'Document',
                ];
            }
        }

        if ($company && $this->permissions->can($user, 'hr.employees.view', $company)) {
            $employees = Employee::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('company_id', $company->id)
                ->where(function ($q) use ($like) {
                    $q->where('full_name', 'like', $like)
                        ->orWhere('employee_code', 'like', $like)
                        ->orWhere('work_email', 'like', $like);
                })
                ->limit(4)
                ->get();

            foreach ($employees as $emp) {
                $results[] = [
                    'id' => $emp->id,
                    'type' => 'employee',
                    'title' => $emp->full_name,
                    'subtitle' => "{$emp->employee_code} • {$emp->job_title}",
                    'url' => '/hr',
                    'module' => 'hr',
                    'badge' => 'Employee',
                ];
            }
        }

        if ($company && $this->permissions->can($user, 'projects.boards.view', $company)) {
            $projects = Project::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('company_id', $company->id)
                ->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)->orWhere('code', 'like', $like);
                })
                ->limit(4)
                ->get();

            foreach ($projects as $proj) {
                $results[] = [
                    'id' => $proj->id,
                    'type' => 'project',
                    'title' => $proj->name,
                    'subtitle' => "{$proj->code} • {$proj->status}",
                    'url' => '/projects',
                    'module' => 'projects',
                    'badge' => 'Project',
                ];
            }
        }

        if ($company && $this->permissions->can($user, 'helpdesk.tickets.view', $company)) {
            $tickets = HelpdeskTicket::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('company_id', $company->id)
                ->where(function ($q) use ($like) {
                    $q->where('subject', 'like', $like)->orWhere('ticket_number', 'like', $like);
                })
                ->limit(4)
                ->get();

            foreach ($tickets as $ticket) {
                $results[] = [
                    'id' => $ticket->id,
                    'type' => 'ticket',
                    'title' => $ticket->subject,
                    'subtitle' => "{$ticket->ticket_number} • {$ticket->priority}",
                    'url' => '/helpdesk',
                    'module' => 'helpdesk',
                    'badge' => 'Ticket',
                ];
            }
        }

        if ($company && $this->permissions->can($user, 'assets.registry.view', $company)) {
            $assets = EnterpriseAsset::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('company_id', $company->id)
                ->where(function ($q) use ($like) {
                    $q->where('asset_tag', 'like', $like)->orWhere('name', 'like', $like);
                })
                ->limit(4)
                ->get();

            foreach ($assets as $asset) {
                $results[] = [
                    'id' => $asset->id,
                    'type' => 'asset',
                    'title' => $asset->name,
                    'subtitle' => "{$asset->asset_tag} • {$asset->condition_status}",
                    'url' => '/assets',
                    'module' => 'assets',
                    'badge' => 'Asset',
                ];
            }
        }

        if ($company && $this->permissions->can($user, 'grants.funds.view', $company)) {
            $grants = GrantProgram::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('company_id', $company->id)
                ->where(function ($q) use ($like) {
                    $q->where('grant_code', 'like', $like)->orWhere('title', 'like', $like)->orWhere('donor_name', 'like', $like);
                })
                ->limit(4)
                ->get();

            foreach ($grants as $grant) {
                $results[] = [
                    'id' => $grant->id,
                    'type' => 'grant',
                    'title' => $grant->title,
                    'subtitle' => "{$grant->grant_code} • {$grant->donor_name}",
                    'url' => '/grants',
                    'module' => 'grants',
                    'badge' => 'Grant',
                ];
            }
        }

        if ($company && $this->permissions->can($user, 'education.courses.view', $company)) {
            $courses = EducationCourse::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('company_id', $company->id)
                ->where(function ($q) use ($like) {
                    $q->where('course_code', 'like', $like)->orWhere('title', 'like', $like);
                })
                ->limit(4)
                ->get();

            foreach ($courses as $course) {
                $results[] = [
                    'id' => $course->id,
                    'type' => 'course',
                    'title' => $course->title,
                    'subtitle' => "{$course->course_code} • {$course->instructor_name}",
                    'url' => '/education',
                    'module' => 'education',
                    'badge' => 'Course',
                ];
            }
        }

        if ($company && $this->permissions->can($user, 'healthcare.patients.view', $company)) {
            $patients = HealthcarePatient::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('company_id', $company->id)
                ->where(function ($q) use ($like) {
                    $q->where('mrn', 'like', $like)->orWhere('full_name', 'like', $like);
                })
                ->limit(4)
                ->get();

            foreach ($patients as $patient) {
                $results[] = [
                    'id' => $patient->id,
                    'type' => 'patient',
                    'title' => $patient->full_name,
                    'subtitle' => "MRN: {$patient->mrn}",
                    'url' => '/healthcare',
                    'module' => 'healthcare',
                    'badge' => 'Patient',
                ];
            }
        }

        return array_slice($results, 0, $limit);
    }
}
