<?php

namespace App\Modules\Marketing\Services;

final class MarketingGateway
{
    /**
     * Phase 1 returns the base price and no discount. Phase 2 fills this class without changing the signature.
     *
     * @param  list<array{price_piasters: int, qty: int}>  $lines
     * @return list<array{unit_base: int, unit_sale: int, flash_discount: int, coupon_discount: int}>
     */
    public function priceLines(array $lines): array
    {
        return array_map(fn (array $line) => [
            'unit_base' => $line['price_piasters'],
            'unit_sale' => $line['price_piasters'],
            'flash_discount' => 0,
            'coupon_discount' => 0,
        ], $lines);
    }

    public function reservePromotions(): void
    {
    }

    public function commitPromotions(): void
    {
    }

    public function releasePromotions(): void
    {
    }
}
