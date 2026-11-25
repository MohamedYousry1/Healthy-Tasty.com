<?php

namespace Tests\Feature;

use App\Modules\Marketing\Models\CouponRedemption;
use App\Modules\Marketing\Models\FlashSale;
use App\Modules\Marketing\Models\FlashSaleItem;
use App\Modules\Orders\Models\Order;
use App\Modules\Shipping\Models\Governorate;
use App\Modules\Shipping\Models\ShippingRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * قبول الشريحة 2:
 * كوبون تحت الحد الأدنى يُرفض وفوقه يُقبل.
 * الاستخدام يُحسب عند التأكيد ويُرجع عند الإلغاء.
 * كوبون ثانٍ يُرفض.
 * آخر كمية فلاش سيل لا تُباع لطلبين.
 * الإيقاف اليدوي يغيّر سعر قراءة السلة التالية.
 * التقرير يطابق لقطات الطلب.
 * طلب بلا كوبون وبلا بند عرض يطابق أرقام الشريحة 1.
 */
#[Group('phase2')]
class Phase2AcceptanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $admin = \App\Modules\Identity\Models\Admin::query()->first();
        $admin->password = 'password';
        $admin->save();
        Cache::flush();
    }

    public function test_coupon_minimum_usage_second_code_and_plain_order(): void
    {
        [$variant] = $this->sellableVariant(qty: 8, sku: 'COUP');
        $this->rateForCairo(3500);
        $admin = $this->adminToken();
        $coupon = $this->withToken($admin)->postJson('/api/v1/admin/coupons', $this->couponBody('SEHA20', 20000))->assertCreated()->json('data');
        $this->assertSame(2000, $coupon['percent_bp']);

        $cart = $this->cartWith($variant, 1);
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/coupon', ['code' => 'SEHA20'])
            ->assertStatus(422)->assertJsonPath('errors.0.code', 'coupon_minimum');

        $this->withToken($admin)->patchJson('/api/v1/admin/coupons/'.$coupon['id'], $this->couponBody('SEHA20', 10000, [
            'usage_limit' => 1,
        ]))->assertOk();
        $this->flushHeaders();
        $applied = $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/coupon', ['code' => 'seha20'])
            ->assertOk()->json('data');
        $this->assertSame('SEHA20', $applied['coupon_code']);
        $this->assertSame(3000, $applied['coupon_discount_piasters']);
        $this->assertSame(15000, $applied['merchandise_subtotal_piasters']);
        $this->assertSame(0, $applied['flash_discount_piasters']);

        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/coupon', ['code' => 'OTHER'])
            ->assertStatus(422)->assertJsonPath('errors.0.code', 'coupon_limit');

        $plain = $this->cartWith($variant, 1);
        $plainOrder = $this->place($plain, [])->assertCreated()->json('data');
        $this->assertSame(18500, $plainOrder['total_piasters']);
        $storedPlain = Order::query()->where('number', $plainOrder['number'])->first();
        $this->assertSame(0, (int) $storedPlain->flash_discount_piasters);
        $this->assertSame(0, (int) $storedPlain->coupon_discount_piasters);
        $this->assertNull($storedPlain->coupon_code);

        $discounted = $this->place($cart, ['coupon_code' => 'SEHA20'])->assertCreated()->json('data');
        $this->assertSame(15500, $discounted['total_piasters']);
        $this->assertSame('confirmed', $discounted['status']);
        $redemption = CouponRedemption::query()->where('status', 'consumed')->first();
        $this->assertNotNull($redemption);
        $this->assertSame(3000, (int) $redemption->discount_piasters);
        $report = $this->withToken($admin)->getJson('/api/v1/admin/coupons/'.$coupon['id'].'/report')->assertOk()->json('data');
        $this->assertSame(1, $report['uses']);
        $this->assertSame(3000, $report['discount_total_piasters']);
        $this->assertSame(15500, $report['sales_total_piasters']);

        $this->withToken($admin)->patchJson('/api/v1/admin/coupons/'.$coupon['id'], $this->couponBody('SEHA20', 0, [
            'percent_bp' => 5000,
            'usage_limit' => 1,
        ]))->assertOk();
        $this->flushHeaders();
        $again = $this->withToken($admin)->getJson('/api/v1/admin/coupons/'.$coupon['id'].'/report')->json('data');
        $this->assertSame(3000, $again['discount_total_piasters']);
        $this->assertSame(15500, $again['sales_total_piasters']);

        $blocked = $this->cartWith($variant, 1);
        $this->place($blocked, ['coupon_code' => 'SEHA20'])->assertStatus(422)->assertJsonPath('errors.0.code', 'coupon_invalid');

        $this->postJson('/api/v1/orders/'.$discounted['number'].'/cancellations', [
            'mobile' => '01000000000',
            'reason' => 'changed mind',
        ])->assertOk();
        $this->assertSame('released', CouponRedemption::query()->find($redemption->id)->status);

        $this->place($blocked, ['coupon_code' => 'SEHA20'])->assertCreated()->assertJsonPath('data.total_piasters', 11000);
    }

    public function test_last_flash_unit_is_not_sold_twice_and_stop_reprices_the_cart(): void
    {
        [$limited] = $this->sellableVariant(qty: 5, sku: 'FLASH');
        [$open] = $this->sellableVariant(qty: 6, sku: 'OPEN');
        $this->rateForCairo(3500);
        $admin = $this->adminToken();

        $scarce = $this->withToken($admin)->postJson('/api/v1/admin/flash-sales', $this->flashBody($limited, 1, 'show_sold_out'))
            ->assertCreated()->json('data');
        $running = $this->withToken($admin)->postJson('/api/v1/admin/flash-sales', $this->flashBody($open, 4, 'revert_price', 'عرض مفتوح', 'Open deal'))
            ->assertCreated()->json('data');

        $this->flushHeaders();
        $productId = \App\Modules\Catalog\Models\ProductVariant::query()->find($open)->product_id;
        $this->getJson('/api/v1/products/'.$productId)->assertOk()
            ->assertJsonPath('data.flash.sale_price_piasters', 7000)
            ->assertJsonPath('data.flash.sold_out', false);
        $today = $this->getJson('/api/v1/flash-sales/today')->assertOk()->json('data');
        $this->assertNotEmpty($today);
        $this->assertNotNull($today[0]['server_now']);

        $first = $this->cartWith($limited, 1);
        $second = $this->cartWith($limited, 1);
        $this->place($first, [])->assertCreated()->assertJsonPath('data.total_piasters', 10500);
        $this->place($second, [])->assertStatus(409)->assertJsonPath('errors.0.code', 'flash_limit');
        $item = FlashSaleItem::query()->where('flash_sale_id', $scarce['id'])->first();
        $this->assertSame(1, (int) $item->qty_sold);
        $this->assertSame(0, (int) $item->qty_reserved);
        $this->assertSame(4, (int) \App\Modules\Inventory\Models\Batch::query()->where('lot_code', 'FLASH-SOON')->value('qty_on_hand'));

        $openCart = $this->cartWith($open, 1);
        $this->withHeaders(['X-Cart-Token' => $openCart])->getJson('/api/v1/cart')
            ->assertOk()->assertJsonPath('data.items.0.unit_price_piasters', 7000);
        $this->withToken($admin)->postJson('/api/v1/admin/flash-sales/'.$running['id'].'/stop')->assertOk()
            ->assertJsonPath('data.status', 'ended');
        $this->flushHeaders();
        $this->withHeaders(['X-Cart-Token' => $openCart])->getJson('/api/v1/cart')
            ->assertOk()->assertJsonPath('data.items.0.unit_price_piasters', 15000);
        $this->getJson('/api/v1/products/'.$productId)->assertOk()->assertJsonPath('data.flash', null);

        $sold = $this->place($openCart, [])->assertCreated()->json('data');
        $this->assertSame(18500, $sold['total_piasters']);

        FlashSaleItem::query()->where('flash_sale_id', $scarce['id'])->update(['sale_price_piasters' => 1000]);
        $report = $this->withToken($admin)->getJson('/api/v1/admin/flash-sales/'.$scarce['id'].'/report')->assertOk()->json('data');
        $this->assertSame(1, $report['qty_sold']);
        $this->assertSame(0, $report['qty_remaining']);
        $this->assertSame(7000, $report['revenue_piasters']);
        $this->assertSame(7000, $report['items'][0]['revenue_piasters']);

        $scheduled = $this->withToken($admin)->postJson('/api/v1/admin/flash-sales', [
            'name' => ['ar' => 'مجدول', 'en' => 'Scheduled'],
            'starts_at' => now()->subMinutes(5)->toIso8601String(),
            'ends_at' => now()->addHour()->toIso8601String(),
            'status' => 'scheduled',
            'items' => [[
                'variant_id' => $open,
                'discount_type' => 'price',
                'sale_price_piasters' => 8000,
                'qty_allocated' => 2,
                'sold_out_behavior' => 'revert_price',
            ]],
        ])->assertCreated()->json('data.id');
        $this->artisan('flash-sales:sync-status')->assertSuccessful();
        $this->assertSame('active', FlashSale::query()->find($scheduled)->status);
        $this->assertNull(Cache::get('marketing:flash-today'));
    }

    public function test_banners_are_listed_from_cache(): void
    {
        $admin = $this->adminToken();
        $this->withToken($admin)->post('/api/v1/admin/banners', [
            'image' => UploadedFile::fake()->image('banner.jpg'),
            'alt_ar' => 'عرض',
            'alt_en' => 'Deal',
            'link_url' => 'https://healthy-testy.test/offers',
            'sort_order' => 1,
            'is_active' => '1',
        ])->assertCreated();
        $this->flushHeaders();
        $this->getJson('/api/v1/banners')->assertOk()
            ->assertJsonPath('data.0.alt.en', 'Deal')
            ->assertJsonPath('data.0.sort_order', 1);
        $this->assertNotNull(Cache::get('marketing:banners'));
    }

    private function couponBody(string $code, int $minimum, array $extra = []): array
    {
        return array_merge([
            'code' => $code,
            'type' => 'percent',
            'percent_bp' => 2000,
            'min_subtotal_piasters' => $minimum,
            'starts_at' => now()->subHour()->toIso8601String(),
            'ends_at' => now()->addDay()->toIso8601String(),
            'combinable_with_flash' => false,
            'is_active' => true,
        ], $extra);
    }

    private function flashBody(int $variant, int $qty, string $behavior, string $ar = 'عرض اليوم', string $en = 'Today deal'): array
    {
        return [
            'name' => ['ar' => $ar, 'en' => $en],
            'starts_at' => now()->subHour()->toIso8601String(),
            'ends_at' => now()->addHours(6)->toIso8601String(),
            'allow_coupons' => true,
            'status' => 'active',
            'items' => [[
                'variant_id' => $variant,
                'discount_type' => 'price',
                'sale_price_piasters' => 7000,
                'qty_allocated' => $qty,
                'sold_out_behavior' => $behavior,
            ]],
        ];
    }

    private function adminToken(): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@healthy-testy.local',
            'password' => 'password',
        ])->assertOk()->json('data.token');
    }

    private function sellableVariant(int $qty, string $sku): array
    {
        $admin = $this->adminToken();
        $category = $this->withToken($admin)->postJson('/api/v1/admin/categories', [
            'name' => ['ar' => 'قسم '.$sku, 'en' => 'Cat '.$sku],
            'slug' => 'cat-'.strtolower($sku).'-'.Str::lower(Str::random(4)),
        ])->assertCreated()->json('data.id');
        $brand = $this->withToken($admin)->postJson('/api/v1/admin/brands', [
            'name' => ['ar' => 'براند '.$sku, 'en' => 'Brand '.$sku],
            'slug' => 'brand-'.strtolower($sku).'-'.Str::lower(Str::random(4)),
        ])->assertCreated()->json('data.id');
        $product = $this->withToken($admin)->postJson('/api/v1/admin/products', [
            'category_id' => $category,
            'brand_id' => $brand,
            'status' => 'active',
            'name' => ['ar' => 'منتج '.$sku, 'en' => 'Product '.$sku],
            'ingredients' => ['ar' => 'مكوّن', 'en' => 'Ingredient'],
            'variants' => [[
                'sku' => $sku.'-1',
                'name' => ['ar' => 'عبوة', 'en' => 'Pack'],
                'price_piasters' => 15000,
                'net_weight_grams' => 200,
            ]],
        ])->assertCreated()->json('data');
        $variant = $product['variants'][0]['id'];
        $this->withToken($admin)->postJson('/api/v1/admin/variants/'.$variant.'/batches', [
            'lot_code' => $sku.'-SOON',
            'expires_on' => now('Africa/Cairo')->addDays(12)->toDateString(),
            'qty_on_hand' => $qty,
            'unit_cost_piasters' => 1000,
        ])->assertCreated();
        $this->flushHeaders();

        return [$variant];
    }

    private function cartWith(int $variant, int $qty): string
    {
        $this->flushHeaders();
        $cart = $this->postJson('/api/v1/cart')->assertCreated()->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/items', [
            'product_variant_id' => $variant,
            'qty' => $qty,
        ])->assertCreated();

        return $cart;
    }

    private function rateForCairo(int $fee): void
    {
        $cairo = Governorate::query()->where('code', 'cairo')->first();
        ShippingRate::query()->updateOrCreate(['governorate_id' => $cairo->id, 'area_id' => null], [
            'fee_piasters' => $fee,
            'eta_min_days' => 1,
            'eta_max_days' => 3,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function place(string $cart, array $extra): \Illuminate\Testing\TestResponse
    {
        $cairo = Governorate::query()->where('code', 'cairo')->first();
        $this->flushHeaders();

        return $this->withHeaders([
            'X-Cart-Token' => $cart,
            'Idempotency-Key' => (string) Str::uuid(),
        ])->postJson('/api/v1/orders', array_merge([
            'payment_method' => 'cod',
            'customer' => ['name' => 'Soha', 'mobile' => '01000000000', 'email' => 'soha@example.com'],
            'address' => ['governorate_id' => $cairo->id, 'line' => 'شارع التسعين', 'building' => '5'],
        ], $extra));
    }
}
