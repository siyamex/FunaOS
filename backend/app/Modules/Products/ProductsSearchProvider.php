<?php

namespace App\Modules\Products;

use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\ModuleEngine\Contracts\SearchProviderInterface;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Products\Models\Product;

final class ProductsSearchProvider implements SearchProviderInterface
{
    public function __construct(private readonly PermissionEvaluator $permissions) {}

    public function moduleSlug(): string
    {
        return 'products';
    }

    public function search(string $query, User $user, ?Company $company, int $limit = 10): array
    {
        if (! $company || ! $this->permissions->can($user, 'products.catalog.view', $company)) {
            return [];
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $query).'%';

        return Product::query()
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('sku', 'like', $like))
            ->limit($limit)
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'type' => 'product',
                'title' => $p->name,
                'subtitle' => "{$p->sku} · {$p->product_type} · Price {$p->sale_price}",
                'url' => '/products',
                'module' => 'products',
                'badge' => 'Product',
            ])
            ->all();
    }
}
