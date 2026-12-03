<?php

namespace App\Modules\Contacts;

use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\ModuleEngine\Contracts\SearchProviderInterface;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;

final class ContactsSearchProvider implements SearchProviderInterface
{
    public function __construct(private readonly PermissionEvaluator $permissions) {}

    public function moduleSlug(): string
    {
        return 'contacts';
    }

    public function search(string $query, User $user, ?Company $company, int $limit = 10): array
    {
        if (! $company || ! $this->permissions->can($user, 'contacts.records.view', $company)) {
            return [];
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $query).'%';

        return Contact::query()
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('email', 'like', $like))
            ->limit($limit)
            ->get()
            ->map(fn (Contact $c) => [
                'id' => $c->id,
                'type' => 'contact',
                'title' => $c->name,
                'subtitle' => trim(($c->is_customer ? 'Customer ' : '').($c->is_supplier ? 'Supplier' : '').($c->email ? " · {$c->email}" : '')),
                'url' => '/contacts',
                'module' => 'contacts',
                'badge' => 'Contact',
            ])
            ->all();
    }
}
