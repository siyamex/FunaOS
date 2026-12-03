<?php

namespace App\Modules\Products\Services;

use App\Core\Shared\Decimal;
use App\Modules\Products\Models\PriceList;
use App\Modules\Products\Models\PriceListItem;
use App\Modules\Products\Models\Product;

/**
 * Resolves customer-specific and tiered volume pricing with BCmath precision.
 */
final class PriceListService
{
    /**
     * @return array{unit_price: string, discount_percent: string, source: string, price_list_name: ?string}
     */
    public function resolve(Product $product, ?string $contactId, string $quantity): array
    {
        $qty = Decimal::normalize($quantity);

        if ($contactId) {
            $customerRule = $this->findBestRule($product->company_id, $product->id, $qty, $contactId);
            if ($customerRule) {
                return [
                    'unit_price' => Decimal::normalize((string) $customerRule->unit_price),
                    'discount_percent' => Decimal::normalize((string) $customerRule->discount_percent),
                    'source' => 'customer_price_list',
                    'price_list_name' => $customerRule->priceList?->name,
                ];
            }
        }

        $defaultRule = $this->findBestRule($product->company_id, $product->id, $qty, null);
        if ($defaultRule) {
            return [
                'unit_price' => Decimal::normalize((string) $defaultRule->unit_price),
                'discount_percent' => Decimal::normalize((string) $defaultRule->discount_percent),
                'source' => 'volume_price_list',
                'price_list_name' => $defaultRule->priceList?->name,
            ];
        }

        return [
            'unit_price' => Decimal::normalize((string) $product->sale_price),
            'discount_percent' => '0.000000',
            'source' => 'product_base',
            'price_list_name' => null,
        ];
    }

    private function findBestRule(string $companyId, string $productId, string $qty, ?string $contactId): ?PriceListItem
    {
        $today = now()->toDateString();
        $listQuery = PriceList::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $today));

        if ($contactId !== null) {
            $listQuery->where('contact_id', $contactId);
        } else {
            $listQuery->whereNull('contact_id')->where('is_default', true);
        }

        $listIds = $listQuery->pluck('id');
        if ($listIds->isEmpty()) {
            return null;
        }

        return PriceListItem::query()
            ->with('priceList:id,name')
            ->whereIn('price_list_id', $listIds)
            ->where('product_id', $productId)
            ->get()
            ->filter(fn (PriceListItem $item) => Decimal::comp((string) $item->min_quantity, $qty) <= 0)
            ->sort(fn (PriceListItem $a, PriceListItem $b) => Decimal::comp((string) $b->min_quantity, (string) $a->min_quantity))
            ->first();
    }
}
