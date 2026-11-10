<?php

namespace Tests\Feature;

use App\Modules\Catalog\Models\Allergen;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\DietaryTag;
use App\Modules\Identity\Models\Customer;
use App\Modules\Identity\Notifications\CustomerResetPassword;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Payments\Services\PaymobHmac;
use App\Modules\Shipping\Models\Governorate;
use App\Modules\Shipping\Models\ShippingRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * قبول الـ PRD الشريحة 1:
 * - إنشاء منتج باللغتين مع قيمة غذائية ومكونات وشارة حساسية ومتغيرين ودُفعتين بتواريخ مختلفة.
 * - التصفح بالتصنيف، جمع وسوم غذائية، واستبعاد مسبب، وبحث بالعربي وبالإنجليزي على الاسم والبراند والمكوّن.
 * - صفحة المنتج تعرض أقرب صلاحية من الدفعة المتاحة الأقدم.
 * - سلة زائر تبقى بعد طلب جديد من غير تسجيل، ثم تندمج عند الدخول.
 * - ضيف ينهي طلب COD، فيُخصم من الدفعة الأقرب صلاحية، ويظهر الطلب بحالة confirmed.
 * - ضيف يختار Paymob، لا يُخصم تثبيتًا قبل الويبهوك، وويبهوك بمبلغ مختلف لا يؤكد الطلب.
 * - أدمن يغيّر الحالة إلى `out_for_delivery` ثم `delivered`، والعميل يقرأ التتبع.
 * - طلب إلغاء قبل الخروج للتسليم يُرجع الكمية والكوبون (الكوبون يُختبر فعليًا في الشريحة 2). في الشريحة 1 يُرجع الكمية.
 * - طلب استرجاع بعد التسليم لمنتج مفتوح يُرفض.
 *
 * قبول الـ TRD الشريحة 1:
 * منتج بلغتين ومتغيرين ودُفعتين. فلتر وسم واستبعاد حساسية. بحث عربي وإنجليزي بعد التطبيع.
 * أقرب صلاحية هي الأقدم المتاحة. سلة زائر تبقى ثم تندمج عند الدخول. COD يخصم من الدفعة الأقدم.
 * طلبان متزامنان على آخر كمية ينجح أحدهما. ويبهوك مكرر لا يخصم مرتين. ويبهوك بمبلغ مختلف يضع review.
 * إلغاء قبل الشحن يرجع الكمية. استرجاع منتج مفتوح يُرفض. انتقال حالة ممنوع يرجع 409.
 * الكاش: القراءة الثانية للتصنيفات من Redis. تعديل تصنيف يظهر في القراءة التالية.
 * صفحتا قائمة مفتاحان مختلفان. تعديل السعر لا يُرجع السعر القديم.
 * اختبار HMAC يستخدم المثال الرسمي من وثائق Paymob لقيمة معروفة، ثم حالة توقيع خاطئ.
 */
#[Group('phase1')]
class Phase1AcceptanceTest extends TestCase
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

    public function test_catalog_filters_search_expiry_and_cache(): void
    {
        $admin = $this->adminToken();
        $category = $this->withToken($admin)->postJson('/api/v1/admin/categories', [
            'name' => ['ar' => 'حبوب', 'en' => 'Grains'],
            'slug' => 'grains',
        ])->assertCreated()->json('data.id');
        $brand = $this->withToken($admin)->postJson('/api/v1/admin/brands', [
            'name' => ['ar' => 'مزرعة', 'en' => 'Farm'],
            'slug' => 'farm',
        ])->assertCreated()->json('data.id');

        $keto = DietaryTag::query()->where('code', 'keto')->value('id');
        $vegan = DietaryTag::query()->where('code', 'vegan')->value('id');
        $nuts = Allergen::query()->where('code', 'nuts')->value('id');
        $soon = now('Africa/Cairo')->addDays(10)->toDateString();
        $later = now('Africa/Cairo')->addDays(40)->toDateString();
        $expired = now('Africa/Cairo')->subDay()->toDateString();

        $product = $this->createProduct($admin, $category, $brand, 'شوفان', 'Oats', [$keto, $vegan], [], [
            ['sku' => 'OAT-250', 'name' => ['ar' => '٢٥٠ جرام', 'en' => '250 g'], 'price_piasters' => 15000, 'net_weight_grams' => 250],
            ['sku' => 'OAT-500', 'name' => ['ar' => '٥٠٠ جرام', 'en' => '500 g'], 'price_piasters' => 25000, 'net_weight_grams' => 500],
        ]);
        $small = collect($product['variants'])->firstWhere('sku', 'OAT-250');
        $this->withToken($admin)->postJson('/api/v1/admin/variants/'.$small['id'].'/batches', [
            'lot_code' => 'OLD', 'expires_on' => $soon, 'qty_on_hand' => 5, 'unit_cost_piasters' => 4000,
        ])->assertCreated();
        $this->withToken($admin)->postJson('/api/v1/admin/variants/'.$small['id'].'/batches', [
            'lot_code' => 'NEW', 'expires_on' => $later, 'qty_on_hand' => 8, 'unit_cost_piasters' => 4000,
        ])->assertCreated();
        $this->withToken($admin)->postJson('/api/v1/admin/variants/'.$small['id'].'/batches', [
            'lot_code' => 'GONE', 'expires_on' => $expired, 'qty_on_hand' => 9, 'unit_cost_piasters' => 4000,
        ])->assertCreated();

        $blocked = $this->createProduct($admin, $category, $brand, 'لوز', 'Almonds', [$keto], [$nuts], [
            ['sku' => 'ALM-1', 'name' => ['ar' => 'كيس', 'en' => 'Bag'], 'price_piasters' => 9000, 'net_weight_grams' => 100],
        ]);

        $card = $this->getJson('/api/v1/products/'.$product['id'])->assertOk()->json('data');
        $this->assertSame('شوفان', $card['name']['ar']);
        $this->assertSame('Oats', $card['name']['en']);
        $this->assertCount(2, $card['variants']);
        $this->assertSame($soon, $card['nearest_expiry_date']);
        $this->assertSame(13, $card['available_qty']);
        $this->assertNull($card['flash']);
        $this->assertSame(0, (int) $card['rating_avg']);

        $both = $this->getJson('/api/v1/products?dietary_tag_ids[]='.$keto.'&dietary_tag_ids[]='.$vegan)->assertOk()->json('data');
        $this->assertSame([$product['id']], array_column($both, 'id'));
        $withoutNuts = $this->getJson('/api/v1/products?exclude_allergen_ids[]='.$nuts)->assertOk()->json('data');
        $this->assertNotContains($blocked['id'], array_column($withoutNuts, 'id'));
        $this->assertContains($product['id'], array_column($this->getJson('/api/v1/products?q=شوفان')->json('data'), 'id'));
        $this->assertContains($product['id'], array_column($this->getJson('/api/v1/products?q=Oats')->json('data'), 'id'));
        $this->assertContains($product['id'], array_column($this->getJson('/api/v1/products?q=مزرعة')->json('data'), 'id'));

        $this->getJson('/api/v1/categories')->assertOk()->assertJsonPath('data.0.name.en', 'Grains');
        Category::query()->where('slug', 'grains')->update(['name_en' => 'Changed in database']);
        $this->getJson('/api/v1/categories')->assertOk()->assertJsonPath('data.0.name.en', 'Grains');
        $this->withToken($admin)->patchJson('/api/v1/admin/categories/'.$category, [
            'name' => ['ar' => 'حبوب', 'en' => 'Cereals'],
            'slug' => 'grains',
        ])->assertOk();
        $this->getJson('/api/v1/categories')->assertOk()->assertJsonPath('data.0.name.en', 'Cereals');

        $pageOne = $this->getJson('/api/v1/products?per_page=1&page=1')->assertOk()->json('data.0.id');
        $pageTwo = $this->getJson('/api/v1/products?per_page=1&page=2')->assertOk()->json('data.0.id');
        $this->assertNotSame($pageOne, $pageTwo);
        $keys = Cache::store()->getStore()->connection()->keys('*catalog:products*');
        $this->assertGreaterThanOrEqual(2, count($keys));

        $this->withToken($admin)->patchJson('/api/v1/admin/variants/'.$small['id'], [
            'price_piasters' => 18000,
        ])->assertOk();
        $priced = $this->getJson('/api/v1/products/'.$product['id'])->assertOk()->json('data');
        $this->assertNotContains(15000, array_column($priced['variants'], 'price_piasters'));
        $this->assertContains(18000, array_column($priced['variants'], 'price_piasters'));

        $this->withToken($admin)->post('/api/v1/admin/products/'.$product['id'].'/images', [
            'file' => UploadedFile::fake()->image('oats.jpg'),
            'alt_ar' => 'شوفان',
            'alt_en' => 'Oats',
        ])->assertCreated();
    }

    public function test_visitor_cart_survives_and_merges_on_login(): void
    {
        [$variant] = $this->sellableVariant();
        $created = $this->postJson('/api/v1/cart')->assertCreated()->json('data');
        $this->assertSame(64, strlen($created['token']));
        $this->withHeaders(['X-Cart-Token' => $created['token']])
            ->postJson('/api/v1/cart/items', ['product_variant_id' => $variant, 'qty' => 2])
            ->assertCreated();
        $this->withHeaders(['X-Cart-Token' => $created['token']])->getJson('/api/v1/cart')
            ->assertOk()->assertJsonPath('data.items.0.qty', 2);

        $this->flushHeaders();
        $registered = $this->postJson('/api/v1/auth/register', [
            'name' => 'Nada',
            'email' => 'nada@example.com',
            'password' => 'password1',
        ])->assertCreated();
        $customerToken = $registered->json('data.token');
        $this->withToken($customerToken)->postJson('/api/v1/cart')->assertCreated();
        $this->flushHeaders();
        $guest = $this->postJson('/api/v1/cart')->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $guest])
            ->postJson('/api/v1/cart/items', ['product_variant_id' => $variant, 'qty' => 2])
            ->assertCreated();
        $this->withToken($customerToken)->withHeaders(['X-Cart-Token' => $guest])
            ->postJson('/api/v1/auth/login', ['email' => 'nada@example.com', 'password' => 'password1'])
            ->assertOk();
        $this->withHeaders(['X-Cart-Token' => $guest])->getJson('/api/v1/cart')
            ->assertOk()->assertJsonPath('data.items.0.qty', 2);
        $this->assertSame(1, \App\Modules\Cart\Models\Cart::query()->whereNotNull('customer_id')->count());

        $this->postJson('/api/v1/auth/register', [
            'name' => 'No Contact',
            'password' => 'password1',
        ])->assertStatus(422);
    }

    public function test_same_variant_quantities_are_summed_on_merge(): void
    {
        [$variant] = $this->sellableVariant(sku: 'MERGE');
        $registered = $this->postJson('/api/v1/auth/register', [
            'name' => 'Hana',
            'email' => 'hana@example.com',
            'password' => 'password1',
        ])->assertCreated();
        $customerToken = $registered->json('data.token');
        $account = $this->withToken($customerToken)->postJson('/api/v1/cart')->assertCreated()->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $account])
            ->postJson('/api/v1/cart/items', ['product_variant_id' => $variant, 'qty' => 1])
            ->assertCreated();
        $guest = $this->postJson('/api/v1/cart')->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $guest])
            ->postJson('/api/v1/cart/items', ['product_variant_id' => $variant, 'qty' => 2])
            ->assertCreated();
        $this->withToken($customerToken)->withHeaders(['X-Cart-Token' => $guest])
            ->postJson('/api/v1/auth/login', ['email' => 'hana@example.com', 'password' => 'password1'])
            ->assertOk();

        $this->assertSame(3, (int) \App\Modules\Cart\Models\CartItem::query()->where('product_variant_id', $variant)->sum('qty'));
        $this->assertSame(1, \App\Modules\Cart\Models\Cart::query()->count());
    }

    public function test_cod_commits_oldest_batch_and_second_order_loses_last_unit(): void
    {
        [$variant, $soon] = $this->sellableVariant(qtySoon: 5, qtyLater: 8);
        $this->rateForCairo(3500);
        $cart = $this->postJson('/api/v1/cart')->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/items', [
            'product_variant_id' => $variant, 'qty' => 1,
        ])->assertCreated();
        $order = $this->place($cart, 'cod')->assertCreated()->json('data');
        $this->assertSame('confirmed', $order['status']);
        $this->assertSame('cod_pending', $order['payment_status']);
        $this->assertSame('cod', $order['payment_method']);
        $this->assertNull($order['payment']);
        $this->assertMatchesRegularExpression('/^HT-\d{8}-\d{6}$/', $order['number']);
        $this->assertSame(4, (int) Batch::query()->where('lot_code', 'BASE-SOON')->value('qty_on_hand'));
        $this->assertSame(8, (int) Batch::query()->where('lot_code', 'BASE-LATER')->value('qty_on_hand'));
        $this->assertSame($soon, substr((string) Batch::query()->where('lot_code', 'BASE-SOON')->value('expires_on'), 0, 10));

        $last = $this->sellableVariant(qtySoon: 1, qtyLater: 0, sku: 'LAST');
        $firstCart = $this->postJson('/api/v1/cart')->json('data.token');
        $secondCart = $this->postJson('/api/v1/cart')->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $firstCart])->postJson('/api/v1/cart/items', ['product_variant_id' => $last[0], 'qty' => 1]);
        $this->withHeaders(['X-Cart-Token' => $secondCart])->postJson('/api/v1/cart/items', ['product_variant_id' => $last[0], 'qty' => 1]);
        $this->place($firstCart, 'cod')->assertCreated();
        $this->place($secondCart, 'cod')->assertStatus(409)->assertJsonPath('errors.0.code', 'stock_unavailable');
        $this->assertSame(0, (int) Batch::query()->where('lot_code', 'LAST-SOON')->value('qty_on_hand'));
    }

    public function test_paymob_webhook_duplicate_mismatch_and_hmac(): void
    {
        $joined = '1002020-03-25T13:28:39.379000EGPfalsefalse25567066741truefalsefalsefalsetruefalse47782395214false2346MasterCardcardtrue';
        $sample = [
            'amount_cents' => 100,
            'created_at' => '2020-03-25T13:28:39.379000',
            'currency' => 'EGP',
            'error_occured' => false,
            'has_parent_transaction' => false,
            'id' => 2556706,
            'integration_id' => 6741,
            'is_3d_secure' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_refunded' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'order' => ['id' => 4778239],
            'owner' => 5214,
            'pending' => false,
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
            'success' => true,
        ];
        $hmac = new PaymobHmac;
        $this->assertSame($joined, $hmac->concatenate($sample));
        config(['services.paymob.hmac_secret' => 'test-hmac-secret']);
        $good = hash_hmac('sha512', $joined, 'test-hmac-secret');
        $this->assertTrue($hmac->valid($sample, $good));
        $this->assertFalse($hmac->valid($sample, 'bad-signature'));
        $this->postJson('/api/v1/payments/paymob/webhook?hmac=bad-signature', ['obj' => $sample])->assertUnauthorized();

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, 'auth/tokens')) {
                return Http::response(['token' => 'auth-token']);
            }
            if (str_contains($url, 'ecommerce/orders')) {
                return Http::response(['id' => random_int(100000, 999999)]);
            }
            if (str_contains($url, 'payment_keys')) {
                return Http::response(['token' => 'pay-token']);
            }

            return Http::response(['error' => 'unexpected'], 500);
        });

        [$variant] = $this->sellableVariant(qtySoon: 4, qtyLater: 0, sku: 'CARD');
        $this->rateForCairo(3500);
        $cart = $this->postJson('/api/v1/cart')->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/items', ['product_variant_id' => $variant, 'qty' => 1]);
        $placed = $this->place($cart, 'paymob', '01011111111')->assertCreated()->json('data');
        $this->assertSame('pending_payment', $placed['status']);
        $this->assertNotEmpty($placed['payment']['iframe_url']);
        $this->assertSame(4, (int) Batch::query()->where('lot_code', 'CARD-SOON')->value('qty_on_hand'));
        $this->assertSame(1, (int) Batch::query()->where('lot_code', 'CARD-SOON')->value('qty_reserved'));

        $payment = \App\Modules\Orders\Models\Payment::query()->first();
        $this->webhook((int) $payment->paymob_order_id, (int) $placed['total_piasters'], true, '7001');
        $this->assertSame(3, (int) Batch::query()->where('lot_code', 'CARD-SOON')->value('qty_on_hand'));
        $this->webhook((int) $payment->paymob_order_id, (int) $placed['total_piasters'], true, '7001');
        $this->assertSame(3, (int) Batch::query()->where('lot_code', 'CARD-SOON')->value('qty_on_hand'));
        $this->assertDatabaseHas('orders', ['number' => $placed['number'], 'status' => 'confirmed', 'payment_status' => 'paid']);

        $cartTwo = $this->postJson('/api/v1/cart')->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $cartTwo])->postJson('/api/v1/cart/items', ['product_variant_id' => $variant, 'qty' => 1]);
        $second = $this->place($cartTwo, 'paymob', '01022222222')->assertCreated()->json('data');
        $secondPayment = \App\Modules\Orders\Models\Payment::query()->whereHas('order', fn ($q) => $q->where('number', $second['number']))->first();
        $this->webhook((int) $secondPayment->paymob_order_id, 1, true, '7002');
        $this->assertDatabaseHas('orders', ['number' => $second['number'], 'payment_status' => 'review']);
        $this->assertDatabaseMissing('orders', ['number' => $second['number'], 'status' => 'confirmed']);
    }

    public function test_cancel_return_tracking_and_illegal_transition(): void
    {
        [$variant] = $this->sellableVariant(qtySoon: 6, qtyLater: 0, sku: 'SHIP');
        $this->rateForCairo(3500);
        $cairo = Governorate::query()->where('code', 'cairo')->first();
        $register = $this->postJson('/api/v1/auth/register', [
            'name' => 'Omar',
            'mobile' => '01033333333',
            'password' => 'password1',
        ])->assertCreated();
        $token = $register->json('data.token');
        $cart = $this->withToken($token)->postJson('/api/v1/cart')->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/items', ['product_variant_id' => $variant, 'qty' => 1]);
        $order = $this->withToken($token)->withHeaders([
            'X-Cart-Token' => $cart,
            'Idempotency-Key' => (string) Str::uuid(),
        ])->postJson('/api/v1/orders', [
            'payment_method' => 'cod',
            'address' => ['governorate_id' => $cairo->id, 'line' => 'المعادي'],
        ])->assertCreated()->json('data');
        $this->assertSame(5, (int) Batch::query()->where('lot_code', 'SHIP-SOON')->value('qty_on_hand'));

        $admin = $this->adminToken();
        $this->withToken($admin)->patchJson('/api/v1/admin/orders/'.$order['number'].'/status', [
            'status' => 'delivered',
        ])->assertStatus(409)->assertJsonPath('errors.0.code', 'invalid_status_transition');

        $this->withToken($token)->postJson('/api/v1/customer/orders/'.$order['number'].'/cancellations', [
            'reason' => 'changed mind',
        ])->assertOk();
        $this->assertSame(6, (int) Batch::query()->where('lot_code', 'SHIP-SOON')->value('qty_on_hand'));

        $cartTwo = $this->withToken($token)->postJson('/api/v1/cart')->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $cartTwo])->postJson('/api/v1/cart/items', ['product_variant_id' => $variant, 'qty' => 1]);
        $delivered = $this->withToken($token)->withHeaders([
            'X-Cart-Token' => $cartTwo,
            'Idempotency-Key' => (string) Str::uuid(),
        ])->postJson('/api/v1/orders', [
            'payment_method' => 'cod',
            'address' => ['governorate_id' => $cairo->id, 'line' => 'المعادي'],
        ])->assertCreated()->json('data.number');
        foreach (['being_prepared', 'out_for_delivery', 'delivered'] as $status) {
            $this->withToken($admin)->patchJson('/api/v1/admin/orders/'.$delivered.'/status', ['status' => $status])->assertOk();
        }
        $this->withToken($admin)->patchJson('/api/v1/admin/orders/'.$delivered.'/tracking', [
            'tracking_number' => 'TRK-1',
        ])->assertOk();
        $this->getJson('/api/v1/orders/track?number='.$delivered.'&mobile=01033333333')
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonPath('data.tracking_number', 'TRK-1');
        $this->withToken($token)->postJson('/api/v1/customer/orders/'.$delivered.'/returns', [
            'reason' => 'opened',
            'unopened_ack' => false,
        ])->assertStatus(422)->assertJsonPath('errors.0.code', 'opened_not_returnable');

        $waybill = $this->withToken($admin)->get('/api/v1/admin/orders/'.$delivered.'/waybill');
        $waybill->assertOk();
        $this->assertStringContainsString('TRK-1', $waybill->getContent());
        $this->assertStringContainsString('القاهرة', $waybill->getContent());
        Governorate::query()->where('code', 'cairo')->update(['name_ar' => 'اسم حي']);
        $again = $this->withToken($admin)->get('/api/v1/admin/orders/'.$delivered.'/waybill')->getContent();
        $this->assertStringContainsString('القاهرة', $again);
        $this->assertStringNotContainsString('اسم حي', $again);
        $invoice = $this->withToken($admin)->get('/api/v1/admin/orders/'.$order['number'].'/invoice')->getContent();
        $this->assertStringContainsString('150.00', $invoice);
    }

    public function test_shipping_quote_uses_area_then_governorate_and_free_threshold(): void
    {
        [$variant] = $this->sellableVariant();
        $cairo = Governorate::query()->where('code', 'cairo')->first();
        $admin = $this->adminToken();
        $area = $this->withToken($admin)->postJson('/api/v1/admin/areas', [
            'governorate_id' => $cairo->id,
            'name' => ['ar' => 'مدينة نصر', 'en' => 'Nasr City'],
        ])->assertCreated()->json('data.id');
        $this->withToken($admin)->postJson('/api/v1/admin/shipping-rates', [
            'governorate_id' => $cairo->id, 'area_id' => null, 'fee_piasters' => 5000, 'eta_min_days' => 1, 'eta_max_days' => 3,
        ])->assertCreated();
        $this->withToken($admin)->postJson('/api/v1/admin/shipping-rates', [
            'governorate_id' => $cairo->id, 'area_id' => $area, 'fee_piasters' => 2000, 'eta_min_days' => 1, 'eta_max_days' => 2,
        ])->assertCreated();
        $this->withToken($admin)->patchJson('/api/v1/admin/settings', [
            'free_shipping_threshold_piasters' => 50000,
        ])->assertOk();

        $this->flushHeaders();
        $cart = $this->postJson('/api/v1/cart')->json('data.token');
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/items', ['product_variant_id' => $variant, 'qty' => 1]);
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/shipping-quote', [
            'governorate_id' => $cairo->id,
        ])->assertOk()->assertJsonPath('data.shipping_fee_piasters', 5000);
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/shipping-quote', [
            'governorate_id' => $cairo->id,
            'area_id' => $area,
        ])->assertOk()->assertJsonPath('data.shipping_fee_piasters', 2000)
            ->assertJsonPath('data.amount_remaining_for_free_shipping_piasters', 35000);

        $this->withToken($admin)->patchJson('/api/v1/admin/settings', [
            'free_shipping_threshold_piasters' => 10000,
        ])->assertOk();
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/shipping-quote', [
            'governorate_id' => $cairo->id,
        ])->assertOk()->assertJsonPath('data.shipping_fee_piasters', 0)
            ->assertJsonPath('data.amount_remaining_for_free_shipping_piasters', 0);

        $rate = ShippingRate::query()->whereNull('area_id')->first();
        $this->withToken($admin)->patchJson('/api/v1/admin/shipping-rates/'.$rate->id, [
            'fee_piasters' => 7000,
        ])->assertOk();
        $this->withToken($admin)->patchJson('/api/v1/admin/settings', [
            'free_shipping_threshold_piasters' => null,
        ]);
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/shipping-quote', [
            'governorate_id' => $cairo->id,
        ])->assertOk()->assertJsonPath('data.shipping_fee_piasters', 7000);

        $alex = Governorate::query()->where('code', 'alexandria')->first();
        $this->withHeaders(['X-Cart-Token' => $cart])->postJson('/api/v1/cart/shipping-quote', [
            'governorate_id' => $alex->id,
        ])->assertStatus(422);

        $this->getJson('/api/v1/governorates')->assertOk();
        $this->assertNotNull(Cache::get('shipping:governorates'));
    }

    public function test_password_reset_stores_a_token(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Mai',
            'email' => 'mai@example.com',
            'password' => 'password1',
        ])->assertCreated();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'mai@example.com'])->assertOk();
        $token = null;
        Notification::assertSentTo(Customer::query()->where('email', 'mai@example.com')->first(), CustomerResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return $token !== '';
        });
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'mai@example.com',
            'token' => $token,
            'password' => 'password2',
        ])->assertOk();
        $this->postJson('/api/v1/auth/login', ['email' => 'mai@example.com', 'password' => 'password2'])->assertOk();
    }

    private function adminToken(): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@healthy-testy.local',
            'password' => 'password',
        ])->assertOk()->json('data.token');
    }

    private function createProduct(string $admin, int $category, int $brand, string $ar, string $en, array $tags, array $allergens, array $variants): array
    {
        return $this->withToken($admin)->postJson('/api/v1/admin/products', [
            'category_id' => $category,
            'brand_id' => $brand,
            'status' => 'active',
            'name' => ['ar' => $ar, 'en' => $en],
            'ingredients' => ['ar' => $ar.' مكوّن', 'en' => $en.' ingredient'],
            'dietary_tag_ids' => $tags,
            'allergen_ids' => $allergens,
            'nutrition' => [
                'serving_size' => 40,
                'serving_unit' => 'g',
                'per_100' => ['calories' => 380, 'protein' => 13],
                'per_serving' => ['calories' => 150, 'protein' => 5],
            ],
            'variants' => $variants,
        ])->assertCreated()->json('data');
    }

    private function sellableVariant(int $qtySoon = 5, int $qtyLater = 0, string $sku = 'BASE'): array
    {
        $admin = $this->adminToken();
        $category = $this->withToken($admin)->postJson('/api/v1/admin/categories', [
            'name' => ['ar' => 'قسم '.$sku, 'en' => 'Cat '.$sku],
            'slug' => 'cat-'.strtolower($sku),
        ])->json('data.id');
        $brand = $this->withToken($admin)->postJson('/api/v1/admin/brands', [
            'name' => ['ar' => 'براند '.$sku, 'en' => 'Brand '.$sku],
            'slug' => 'brand-'.strtolower($sku),
        ])->json('data.id');
        $product = $this->createProduct($admin, $category, $brand, 'منتج '.$sku, 'Product '.$sku, [], [], [
            ['sku' => $sku.'-1', 'name' => ['ar' => 'عبوة', 'en' => 'Pack'], 'price_piasters' => 15000, 'net_weight_grams' => 200],
        ]);
        $variant = $product['variants'][0]['id'];
        $soon = now('Africa/Cairo')->addDays(12)->toDateString();
        $this->withToken($admin)->postJson('/api/v1/admin/variants/'.$variant.'/batches', [
            'lot_code' => $sku.'-SOON', 'expires_on' => $soon, 'qty_on_hand' => $qtySoon, 'unit_cost_piasters' => 1000,
        ])->assertCreated();
        if ($qtyLater > 0) {
            $this->withToken($admin)->postJson('/api/v1/admin/variants/'.$variant.'/batches', [
                'lot_code' => $sku.'-LATER', 'expires_on' => now('Africa/Cairo')->addDays(60)->toDateString(), 'qty_on_hand' => $qtyLater, 'unit_cost_piasters' => 1000,
            ])->assertCreated();
        }
        $this->flushHeaders();

        return [$variant, $soon];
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

    private function place(string $cart, string $method, string $mobile = '01000000000'): \Illuminate\Testing\TestResponse
    {
        $cairo = Governorate::query()->where('code', 'cairo')->first();

        return $this->withHeaders([
            'X-Cart-Token' => $cart,
            'Idempotency-Key' => (string) Str::uuid(),
        ])->postJson('/api/v1/orders', [
            'payment_method' => $method,
            'customer' => ['name' => 'Soha', 'mobile' => $mobile, 'email' => 'soha@example.com'],
            'address' => ['governorate_id' => $cairo->id, 'line' => 'شارع التسعين', 'building' => '5'],
        ]);
    }

    private function webhook(int $paymobOrderId, int $amount, bool $success, string $transactionId): void
    {
        $obj = [
            'amount_cents' => $amount,
            'created_at' => '2026-11-05T18:00:00.000000',
            'currency' => 'EGP',
            'error_occured' => false,
            'has_parent_transaction' => false,
            'id' => (int) $transactionId,
            'integration_id' => 1,
            'is_3d_secure' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_refunded' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'order' => ['id' => $paymobOrderId],
            'owner' => 1,
            'pending' => false,
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
            'success' => $success,
        ];
        $given = hash_hmac('sha512', (new PaymobHmac)->concatenate($obj), (string) config('services.paymob.hmac_secret'));
        $this->postJson('/api/v1/payments/paymob/webhook?hmac='.$given, ['obj' => $obj])->assertOk();
    }
}
