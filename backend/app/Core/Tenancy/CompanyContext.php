<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;

/**
 * Request-scoped tenancy and active-company context.
 * All tenant-scoped and company-scoped queries read from this context.
 */
final class CompanyContext
{
    private ?Tenant $tenant = null;

    private ?Company $company = null;

    private ?User $user = null;

    public function set(?Tenant $tenant, ?Company $company = null, ?User $user = null): void
    {
        $this->tenant = $tenant;
        $this->company = $company;
        $this->user = $user;
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->company = null;
        $this->user = null;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function company(): ?Company
    {
        return $this->company;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function tenantId(): ?string
    {
        return $this->tenant?->id;
    }

    public function companyId(): ?string
    {
        return $this->company?->id;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    public function hasCompany(): bool
    {
        return $this->company !== null;
    }
}
