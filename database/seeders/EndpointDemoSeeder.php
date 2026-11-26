<?php

namespace Database\Seeders;

use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Catalog\Models\Allergen;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\DietaryTag;
use App\Modules\Catalog\Models\NutritionFact;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductCertification;
use App\Modules\Catalog\Models\ProductImage;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Services\CatalogReader;
use App\Modules\Content\Models\Faq;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\StoreSetting;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\Customer;
use App\Modules\Identity\Models\CustomerAddress;
use App\Modules\Inventory\Models\AdminNotification;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StocktakeLine;
use App\Modules\Inventory\Models\StocktakeSession;
use App\Modules\Marketing\Models\Banner;
use App\Modules\Marketing\Models\Coupon;
use App\Modules\Marketing\Models\CouponRedemption;
use App\Modules\Marketing\Models\CouponScope;
use App\Modules\Marketing\Models\FlashSale;
use App\Modules\Marketing\Models\FlashSaleItem;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderAllocation;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Orders\Models\Payment;
use App\Modules\Orders\Models\ReturnRequest;
use App\Modules\Shipping\Models\Area;
use App\Modules\Shipping\Models\Governorate;
use App\Modules\Shipping\Models\ShippingRate;
use App\Shared\Locale\ArabicNormalizer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Demo rows for every store and admin endpoint. Not called from DatabaseSeeder:
 * feature tests seed only the baseline. Run on the app database:
 * php artisan db:seed --class=EndpointDemoSeeder --force
 */
class EndpointDemoSeeder extends Seeder
{
    public const CUSTOMER_EMAIL = 'customer@healthy-testy.local';

    public const CUSTOMER_PASSWORD = 'password';

    public const CUSTOMER_MOBILE = '01012345678';

    public const GUEST_MOBILE = '01098765432';

    public const GUEST_CART_TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public const CUSTOMER_CART_TOKEN = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    public function run(): void
    {
        $admin = Admin::query()->where('email', config('store.admin_email'))->firstOrFail();
        $cairo = Governorate::query()->where('code', 'cairo')->firstOrFail();
        $giza = Governorate::query()->where('code', 'giza')->firstOrFail();

        $this->contact();
        $nasr = $this->area($cairo, 'مدينة نصر', 'Nasr City');
        $dokki = $this->area($giza, 'الدقي', 'Dokki');
        $this->rate($cairo, null, 3500);
        $this->rate($cairo, $nasr, 2500);
        $this->rate($giza, $dokki, 4000);

        $snacks = $this->category('snacks', 'سناكس', 'Snacks');
        $brand = $this->brand('healthy-testy', 'هيلثي تيستي', 'Healthy Testy');
        $nuts = Allergen::query()->where('code', 'nuts')->firstOrFail();
        $keto = DietaryTag::query()->where('code', 'keto')->firstOrFail();
        $vegan = DietaryTag::query()->where('code', 'vegan')->firstOrFail();

        $bar = $this->product($snacks, $brand, 'DEMO-BAR-250', 'بار بروتين', 'Protein bar', 15000, 250, 5, [$keto->id], [$nuts->id], 12);
        $oats = $this->product($snacks, $brand, 'DEMO-OATS-400', 'شوفان', 'Oats', 12000, 400, 20, [$vegan->id], [], 20);
        $this->batch($oats, 'OATS-70', 70, 4, 4000);
        $this->batch($oats, 'OATS-120', 120, 30, 4000);

        $customer = Customer::query()->updateOrCreate(['email' => self::CUSTOMER_EMAIL], [
            'name' => 'منى حسن',
            'mobile' => self::CUSTOMER_MOBILE,
            'password' => self::CUSTOMER_PASSWORD,
            'email_verified_at' => now(),
        ]);
        CustomerAddress::query()->updateOrCreate(['customer_id' => $customer->id, 'label' => 'المنزل'], [
            'governorate_id' => $cairo->id,
            'area_id' => $nasr->id,
            'line' => 'شارع عباس العقاد',
            'building' => '12',
            'floor' => '3',
            'apartment' => '8',
            'is_default' => true,
        ]);

        $coupon = Coupon::query()->updateOrCreate(['code_norm' => 'demo10'], [
            'code' => 'DEMO10',
            'internal_description' => 'Demo 10 percent',
            'type' => 'percent',
            'percent_bp' => 1000,
            'min_subtotal_piasters' => 0,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'usage_limit' => 100,
            'usage_limit_per_customer' => 5,
            'combinable_with_flash' => true,
            'is_active' => true,
        ]);
        CouponScope::query()->updateOrCreate(
            ['coupon_id' => $coupon->id, 'mode' => 'include', 'scope_type' => 'category', 'scope_id' => $snacks->id],
            []
        );

        $flash = FlashSale::query()->firstOrCreate(['name_en' => 'Demo today'], [
            'name_ar' => 'عرض اليوم',
            'description_ar' => 'عرض تجريبي على الشوفان',
            'description_en' => 'Demo offer on oats',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDays(2),
            'allow_coupons' => true,
            'status' => 'active',
        ]);
        FlashSaleItem::query()->updateOrCreate(['flash_sale_id' => $flash->id, 'product_variant_id' => $oats->id], [
            'discount_type' => 'price',
            'sale_price_piasters' => 8000,
            'qty_allocated' => 20,
            'qty_sold' => 3,
            'qty_reserved' => 0,
            'max_per_customer' => 4,
            'sold_out_behavior' => 'revert_price',
        ]);

        Banner::query()->firstOrCreate(['image_path' => 'banners/home-demo.jpg'], [
            'alt_ar' => 'عرض البروتين',
            'alt_en' => 'Protein offer',
            'link_url' => '/products',
            'sort_order' => 1,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'is_active' => true,
        ]);

        $this->cart(self::GUEST_CART_TOKEN, null, $oats, 'DEMO10');
        $this->cart(self::CUSTOMER_CART_TOKEN, $customer->id, $bar, null);

        $barBatch = $this->batch($bar, 'BAR-40', 40, 100, 6000);
        $address = [
            'governorate_id' => $cairo->id,
            'area_id' => $nasr->id,
            'line' => 'شارع عباس العقاد',
            'building' => '12',
            'floor' => '3',
            'apartment' => '8',
        ];

        $orders = [
            ['HT-1001', 'pending_payment', 'pending', 'paymob', null, 1, 'reserved', null],
            ['HT-1012', 'pending_payment', 'review', 'paymob', null, 1, 'reserved', null],
            ['HT-1002', 'confirmed', 'cod_pending', 'cod', $customer, 1, 'committed', null],
            ['HT-1013', 'confirmed', 'cod_pending', 'cod', null, 1, 'committed', null],
            ['HT-1003', 'being_prepared', 'cod_pending', 'cod', $customer, 1, 'committed', null],
            ['HT-1004', 'out_for_delivery', 'cod_pending', 'cod', null, 1, 'committed', 'HT-TRK-1004'],
            ['HT-1005', 'delivered', 'cod_collected', 'cod', $customer, 1, 'committed', null],
            ['HT-1006', 'cancelled', 'cod_pending', 'cod', null, 1, 'released', null],
            ['HT-1007', 'return_requested', 'cod_collected', 'cod', $customer, 1, 'committed', null],
            ['HT-1008', 'returned', 'refund_pending', 'paymob', $customer, 1, 'committed', null],
            ['HT-1009', 'refunded', 'refunded', 'paymob', $customer, 1, 'committed', null],
            ['HT-1010', 'expired', 'failed', 'paymob', null, 1, 'released', null],
            ['HT-1011', 'payment_failed', 'failed', 'paymob', null, 1, 'released', null],
        ];
        foreach ($orders as [$number, $status, $payment, $method, $owner, $qty, $allocation, $tracking]) {
            $this->order($number, $status, $payment, $method, $owner, $bar, $barBatch, $address, $qty, $allocation, $tracking, $admin, $number === 'HT-1005' ? $coupon : null);
        }

        $this->content();
        $this->stockAndAlerts($admin, $barBatch, $oats);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(CatalogReader::class)->bump();
        Cache::forget('content:contact');
        Cache::forget('content:faqs');
        Cache::forget('store:public');
        foreach (['about', 'returns', 'shipping', 'contact'] as $key) {
            Cache::forget('content:page:'.$key);
        }
    }

    private function contact(): void
    {
        StoreSetting::current()->update([
            'phone' => '01000000000',
            'email' => 'hello@healthy-testy.local',
            'whatsapp' => '201000000000',
            'free_shipping_threshold_piasters' => 50000,
            'tax_rate_bp' => 1400,
        ]);
    }

    private function area(Governorate $governorate, string $ar, string $en): Area
    {
        return Area::query()->updateOrCreate(
            ['governorate_id' => $governorate->id, 'name_en' => $en],
            ['name_ar' => $ar, 'is_active' => true]
        );
    }

    private function rate(Governorate $governorate, ?Area $area, int $fee): void
    {
        ShippingRate::query()->updateOrCreate(
            ['governorate_id' => $governorate->id, 'area_id' => $area?->id],
            ['fee_piasters' => $fee, 'eta_min_days' => 1, 'eta_max_days' => 3, 'is_active' => true]
        );
    }

    private function category(string $slug, string $ar, string $en): Category
    {
        return Category::query()->updateOrCreate(['slug' => $slug], [
            'name_ar' => $ar,
            'name_en' => $en,
            'name_ar_norm' => ArabicNormalizer::normalize($ar),
            'name_en_norm' => ArabicNormalizer::normalize($en),
            'sort_order' => 1,
            'is_active' => true,
        ]);
    }

    private function brand(string $slug, string $ar, string $en): Brand
    {
        return Brand::query()->updateOrCreate(['slug' => $slug], [
            'name_ar' => $ar,
            'name_en' => $en,
            'name_ar_norm' => ArabicNormalizer::normalize($ar),
            'name_en_norm' => ArabicNormalizer::normalize($en),
            'is_active' => true,
        ]);
    }

    private function product(Category $category, Brand $brand, string $sku, string $ar, string $en, int $price, int $grams, int $reorder, array $tags, array $allergens, int $expiresInDays): ProductVariant
    {
        $existing = ProductVariant::query()->where('sku', $sku)->first();
        if ($existing !== null) {
            return $existing;
        }
        $product = Product::query()->create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'status' => 'active',
            'name_ar' => $ar,
            'name_en' => $en,
            'description_ar' => $ar.' وصف',
            'description_en' => $en.' description',
            'name_ar_norm' => ArabicNormalizer::normalize($ar),
            'name_en_norm' => ArabicNormalizer::normalize($en),
            'ingredients_ar' => $ar.' مكوّن',
            'ingredients_en' => $en.' ingredient',
            'ingredients_ar_norm' => ArabicNormalizer::normalize($ar.' مكوّن'),
            'ingredients_en_norm' => ArabicNormalizer::normalize($en.' ingredient'),
            'storage_ar' => 'مكان بارد وجاف',
            'storage_en' => 'Cool and dry',
            'country_of_origin_ar' => 'مصر',
            'country_of_origin_en' => 'Egypt',
            'manufacturer_ar' => 'هيلثي تيستي',
            'manufacturer_en' => 'Healthy Testy',
            'expiry_display' => 'nearest_batch',
            'shelf_life_months' => 12,
        ]);
        NutritionFact::query()->create([
            'product_id' => $product->id,
            'serving_size' => 40,
            'serving_unit' => 'g',
            'per_100_calories' => 380,
            'per_100_protein' => 20,
            'per_serving_calories' => 152,
            'per_serving_protein' => 8,
        ]);
        ProductCertification::query()->create([
            'product_id' => $product->id,
            'name_ar' => 'ترخيص هيئة الغذاء',
            'name_en' => 'Food authority license',
        ]);
        $product->dietaryTags()->sync($tags);
        $product->allergens()->sync($allergens);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => $sku,
            'name_ar' => $grams.' جم',
            'name_en' => $grams.' g',
            'net_weight_grams' => $grams,
            'price_piasters' => $price,
            'reorder_qty' => $reorder,
            'is_active' => true,
        ]);
        ProductImage::query()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'path' => 'products/'.strtolower($sku).'.jpg',
            'alt_ar' => $ar,
            'alt_en' => $en,
            'sort_order' => 1,
        ]);
        $this->batch($variant, $sku.'-SOON', $expiresInDays, $sku === 'DEMO-OATS-400' ? 6 : 100, 6000);

        return $variant;
    }

    private function batch(ProductVariant $variant, string $lot, int $days, int $qty, int $cost): Batch
    {
        $batch = Batch::query()->firstOrCreate(
            ['product_variant_id' => $variant->id, 'lot_code' => $lot],
            [
                'expires_on' => now(config('store.timezone'))->addDays($days)->toDateString(),
                'qty_on_hand' => $qty,
                'qty_reserved' => 0,
                'unit_cost_piasters' => $cost,
            ]
        );
        StockMovement::query()->firstOrCreate(
            ['batch_id' => $batch->id, 'type' => 'inbound', 'note' => 'demo'],
            [
                'product_variant_id' => $variant->id,
                'qty_delta' => $qty,
                'created_at' => now(),
            ]
        );

        return $batch;
    }

    private function cart(string $token, ?int $customerId, ProductVariant $variant, ?string $coupon): void
    {
        $cart = Cart::query()->updateOrCreate(['token' => $token], [
            'customer_id' => $customerId,
            'coupon_code' => $coupon,
            'expires_at' => now()->addDays(30),
        ]);
        CartItem::query()->updateOrCreate(
            ['cart_id' => $cart->id, 'product_variant_id' => $variant->id],
            ['qty' => 2]
        );
    }

    private function order(
        string $number,
        string $status,
        string $paymentStatus,
        string $method,
        ?Customer $customer,
        ProductVariant $variant,
        Batch $batch,
        array $address,
        int $qty,
        string $allocation,
        ?string $tracking,
        Admin $admin,
        ?Coupon $coupon,
    ): void {
        if (Order::query()->where('number', $number)->exists()) {
            return;
        }
        $unit = 15000;
        $couponDiscount = $coupon === null ? 0 : 1500;
        $shipping = 3500;
        $subtotal = $unit * $qty;
        $open = in_array($status, ['pending_payment', 'expired', 'payment_failed'], true);
        $delivered = in_array($status, ['delivered', 'return_requested', 'returned', 'refunded'], true);
        $order = Order::query()->create([
            'number' => $number,
            'customer_id' => $customer?->id,
            'guest_name' => $customer === null ? 'ضيف تجريبي' : null,
            'guest_mobile' => $customer === null ? self::GUEST_MOBILE : null,
            'guest_email' => $customer === null && $method === 'paymob' ? 'guest@healthy-testy.local' : null,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'payment_method' => $method,
            'governorate_id' => $address['governorate_id'],
            'area_id' => $address['area_id'],
            'address_line' => $address['line'],
            'building' => $address['building'],
            'floor' => $address['floor'],
            'apartment' => $address['apartment'],
            'address_snapshot' => $address,
            'merchandise_subtotal_piasters' => $subtotal,
            'coupon_discount_piasters' => $couponDiscount,
            'coupon_id' => $coupon?->id,
            'coupon_code' => $coupon?->code,
            'shipping_fee_piasters' => $shipping,
            'total_piasters' => $subtotal - $couponDiscount + $shipping,
            'tracking_number' => $tracking,
            'reservation_expires_at' => $status === 'pending_payment' ? now()->addMinutes(15) : ($status === 'expired' ? now()->subHour() : null),
            'confirmed_at' => $open ? null : now()->subDays(2),
            'delivered_at' => $delivered ? now()->subHours(6) : null,
            'cancelled_at' => $status === 'cancelled' ? now()->subDay() : null,
            'unopened_ack' => in_array($status, ['return_requested', 'returned', 'refunded'], true),
        ]);
        $line = OrderLine::query()->create([
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'sku' => $variant->sku,
            'product_name_ar' => $variant->product->name_ar,
            'product_name_en' => $variant->product->name_en,
            'variant_name_ar' => $variant->name_ar,
            'variant_name_en' => $variant->name_en,
            'qty' => $qty,
            'unit_base_price_piasters' => $unit,
            'unit_sale_price_piasters' => $unit,
            'coupon_discount_piasters' => $couponDiscount,
            'line_total_piasters' => $subtotal - $couponDiscount,
        ]);
        OrderAllocation::query()->create([
            'order_line_id' => $line->id,
            'batch_id' => $batch->id,
            'qty' => $qty,
            'unit_cost_piasters' => $batch->unit_cost_piasters,
            'state' => $allocation,
        ]);
        if ($allocation === 'reserved') {
            $batch->increment('qty_reserved', $qty);
            StockMovement::query()->create([
                'batch_id' => $batch->id,
                'product_variant_id' => $variant->id,
                'type' => 'reserved',
                'qty_delta' => $qty,
                'order_id' => $order->id,
                'note' => 'demo',
                'created_at' => now(),
            ]);
        }
        if ($allocation === 'committed') {
            $batch->decrement('qty_on_hand', $qty);
            StockMovement::query()->create([
                'batch_id' => $batch->id,
                'product_variant_id' => $variant->id,
                'type' => 'outbound',
                'qty_delta' => -$qty,
                'order_id' => $order->id,
                'note' => 'demo',
                'created_at' => now(),
            ]);
        }
        Payment::query()->create([
            'order_id' => $order->id,
            'provider' => $method,
            'status' => $paymentStatus,
            'amount_piasters' => $order->total_piasters,
            'paymob_order_id' => $method === 'paymob' ? 'paymob-'.$number : null,
            'paymob_transaction_id' => $method === 'paymob' ? 'txn-'.$number : null,
        ]);
        DB::table('order_status_histories')->insert([
            'order_id' => $order->id,
            'from_status' => null,
            'to_status' => $status,
            'admin_id' => $admin->id,
            'note' => 'demo',
            'created_at' => now(),
        ]);
        if ($number === 'HT-1003') {
            DB::table('order_notes')->insert([
                'order_id' => $order->id,
                'admin_id' => $admin->id,
                'body' => 'تم تجهيز البار',
                'created_at' => now(),
            ]);
        }
        if ($coupon !== null) {
            CouponRedemption::query()->create([
                'coupon_id' => $coupon->id,
                'order_id' => $order->id,
                'customer_id' => $customer?->id,
                'discount_piasters' => $couponDiscount,
                'status' => 'consumed',
            ]);
        }
        $return = match ($status) {
            'cancelled' => ['cancellation', 'approved', 'غيّر العميل رأيه'],
            'return_requested' => ['return', 'pending', 'العبوة مغلقة'],
            'returned' => ['return', 'approved', 'العبوة مغلقة'],
            'refunded' => ['return', 'approved', 'تم الرد'],
            default => null,
        };
        if ($return !== null) {
            ReturnRequest::query()->create([
                'order_id' => $order->id,
                'type' => $return[0],
                'reason' => $return[2],
                'unopened_ack' => $return[0] === 'return',
                'status' => $return[1],
                'admin_id' => $return[1] === 'pending' ? null : $admin->id,
                'resolution_note' => $return[1] === 'pending' ? null : 'demo',
            ]);
        }
    }

    private function content(): void
    {
        $pages = [
            'about' => ['من نحن', 'About', 'متجر أكل صحي مصري.', 'An Egyptian healthy food store.'],
            'returns' => ['الاسترجاع', 'Returns', 'الاسترجاع خلال 48 ساعة لعبوة غير مفتوحة.', 'Returns within 48 hours for an unopened pack.'],
            'shipping' => ['الشحن', 'Shipping', 'الشحن حسب المحافظة والمنطقة.', 'Shipping follows the governorate and area.'],
            'contact' => ['التواصل', 'Contact', 'الهاتف والبريد وواتساب من إعدادات المتجر.', 'Phone, email, and WhatsApp come from store settings.'],
        ];
        foreach ($pages as $key => [$titleAr, $titleEn, $bodyAr, $bodyEn]) {
            Page::query()->updateOrCreate(['key' => $key], [
                'title_ar' => $titleAr,
                'title_en' => $titleEn,
                'body_ar' => $bodyAr,
                'body_en' => $bodyEn,
            ]);
        }
        $faqs = [
            ['مدة الشحن؟', 'How long is shipping?', 'من يوم إلى ثلاثة أيام.', 'One to three days.', 1, true],
            ['هل الدفع عند الاستلام متاح؟', 'Is cash on delivery available?', 'نعم.', 'Yes.', 2, true],
            ['سؤال مخفي', 'Hidden question', 'لا يظهر للزائر.', 'Hidden from visitors.', 3, false],
        ];
        foreach ($faqs as [$qAr, $qEn, $aAr, $aEn, $sort, $active]) {
            Faq::query()->updateOrCreate(['question_en' => $qEn], [
                'question_ar' => $qAr,
                'answer_ar' => $aAr,
                'answer_en' => $aEn,
                'sort_order' => $sort,
                'is_active' => $active,
            ]);
        }
    }

    private function stockAndAlerts(Admin $admin, Batch $barBatch, ProductVariant $oats): void
    {
        $posted = StocktakeSession::query()->where('status', 'posted')->where('admin_id', $admin->id)->first();
        if ($posted === null) {
            $posted = StocktakeSession::query()->create([
                'status' => 'posted',
                'admin_id' => $admin->id,
                'posted_at' => now()->subDay(),
            ]);
            StocktakeLine::query()->create([
                'stocktake_session_id' => $posted->id,
                'batch_id' => $barBatch->id,
                'counted_qty' => $barBatch->qty_on_hand,
                'system_qty' => $barBatch->qty_on_hand,
            ]);
        }
        if (! StocktakeSession::query()->where('status', 'open')->exists()) {
            $open = StocktakeSession::query()->create(['status' => 'open', 'admin_id' => $admin->id]);
            $oatsBatch = Batch::query()->where('product_variant_id', $oats->id)->where('lot_code', 'DEMO-OATS-400-SOON')->first();
            if ($oatsBatch !== null) {
                StocktakeLine::query()->create([
                    'stocktake_session_id' => $open->id,
                    'batch_id' => $oatsBatch->id,
                    'counted_qty' => (int) $oatsBatch->qty_on_hand,
                    'system_qty' => (int) $oatsBatch->qty_on_hand,
                ]);
            }
        }

        $today = now(config('store.timezone'))->toDateString();
        $soon = Batch::query()->where('lot_code', 'DEMO-OATS-400-SOON')->first();
        $mid = Batch::query()->where('lot_code', 'OATS-70')->first();
        if ($soon !== null) {
            foreach (['expiry_30' => 30, 'expiry_60' => 60, 'expiry_90' => 90] as $type => $days) {
                AdminNotification::query()->firstOrCreate([
                    'type' => $type,
                    'subject_type' => 'batch',
                    'subject_id' => $soon->id,
                    'alert_on' => $today,
                ], [
                    'title' => 'صلاحية خلال '.$days.' يومًا',
                    'body' => 'Batch '.$soon->id.' expires on '.$soon->expires_on->toDateString(),
                ]);
            }
        }
        if ($mid !== null) {
            AdminNotification::query()->firstOrCreate([
                'type' => 'expiry_90',
                'subject_type' => 'batch',
                'subject_id' => $mid->id,
                'alert_on' => $today,
            ], [
                'title' => 'صلاحية خلال 90 يومًا',
                'body' => 'Batch '.$mid->id.' expires on '.$mid->expires_on->toDateString(),
            ]);
        }
        AdminNotification::query()->firstOrCreate([
            'type' => 'low_stock',
            'subject_type' => 'variant',
            'subject_id' => $oats->id,
            'alert_on' => $today,
        ], [
            'title' => 'نقص مخزون',
            'body' => 'SKU '.$oats->sku.' is below reorder '.$oats->reorder_qty,
            'read_at' => now(),
        ]);
    }
}
