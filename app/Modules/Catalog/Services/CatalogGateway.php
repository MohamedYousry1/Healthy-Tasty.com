<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Models\ProductVariant;

final class CatalogGateway
{
    public function variantSnapshot(int $variantId): object
    {
        $variant = ProductVariant::query()->with('product')->findOrFail($variantId);

        return (object) [
            'variant' => $variant,
            'product' => $variant->product,
            'price_piasters' => (int) $variant->price_piasters,
        ];
    }
}
