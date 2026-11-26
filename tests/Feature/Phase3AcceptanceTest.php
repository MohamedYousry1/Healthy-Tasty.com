<?php

namespace Tests\Feature;

use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Services\ProductSheet;
use App\Modules\Content\Models\StoreSetting;
use App\Modules\Identity\Models\Customer;
use App\Modules\Identity\Models\CustomerAddress;
use App\Modules\Inventory\Models\AdminNotification;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderAllocation;
use App\Modules\Orders\Models\OrderLine;
use App\Modules\Shipping\Models\Governorate;
use App\Modules\Shipping\Models\ShippingRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * قبول الـ PRD الشريحة 3:
 * - استيراد ملف فيه صف صالح وصف تالف ينتج تقرير أخطاء ولا يفقد الصف الصالح.
 * - Overview يعرض مبيعات الفترة، طلبات تحتاج إجراء، ونقص مخزون، ودفعة داخل 30 يومًا.
 * - صفحات السياسات وFAQ باللغتين مقروءة من الـ API العام.
 * - رقم واتساب موجود في إعدادات التواصل.
 * - تصدير تقرير مبيعات إلى Excel.
 *
 * قبول الـ TRD الشريحة 3:
 * استيراد صف صالح وصف تالف. overview يعرض نافذة 30 يومًا. صفحة FAQ باللغتين. تصدير Excel يُنشئ ملفًا غير فارغ.
 */
#[Group('phase3')]
class Phase3AcceptanceTest extends TestCase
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

    public function test_import_keeps_a_valid_row_when_another_row_is_invalid(): void
    {
        $admin = $this->adminToken();
        $this->withToken($admin)->postJson('/api/v1/admin/categories', [
            'name' => ['ar' => 'مكسرات', 'en' => 'Nuts'],
            'slug' => 'nuts',
        ])->assertCreated();
        $this->withToken($admin)->postJson('/api/v1/admin/brands', [
            'name' => ['ar' => 'تيستي', 'en' => 'Testy'],
            'slug' => 'testy',
        ])->assertCreated();
        Cache::forever('catalog:version', 1);

        $file = $this->spreadsheet([
            $this->row('فستق', 'Pistachio', 'PIST-1', 'nuts', 'testy', '15000'),
            $this->row('لوز', 'Almond', 'PIST-1', 'nuts', 'testy', '9000'),
        ]);
        $response = $this->withToken($admin)->post('/api/v1/admin/products/import', ['file' => $file]);
        $response->assertOk();
        $this->assertSame(1, $response->json('data.accepted'));
        $this->assertSame(3, $response->json('data.rejected.0.row'));
        $this->assertSame('validation_error', $response->json('data.rejected.0.code'));
        $this->assertSame('SKU مكرر', $response->json('data.rejected.0.message.ar'));
        $this->assertSame('Duplicate SKU', $response->json('data.rejected.0.message.en'));
        $this->assertNotNull(ProductVariant::query()->where('sku', 'PIST-1')->first());
        $this->assertSame(1, ProductVariant::query()->where('sku', 'PIST-1')->count());
        $this->assertGreaterThan(1, (int) Cache::get('catalog:version'));
        $this->flushHeaders();
        $this->getJson('/api/v1/categories')->assertOk();
        $this->getJson('/api/v1/products')->assertOk();
    }

    public function test_overview_shows_the_thirty_day_window_sales_and_actions(): void
    {
        $admin = $this->adminToken();
        $variant = ProductVariant::query()->create([
            'product_id' => $this->productId($admin),
            'sku' => 'OAT-1',
            'name_ar' => 'شوفان',
            'name_en' => 'Oats',
            'price_piasters' => 15000,
            'reorder_qty' => 10,
            'is_active' => true,
        ]);
        $soon = Batch::query()->create([
            'product_variant_id' => $variant->id,
            'lot_code' => 'SOON',
            'expires_on' => now('Africa/Cairo')->addDays(10)->toDateString(),
            'qty_on_hand' => 2,
            'qty_reserved' => 0,
            'unit_cost_piasters' => 1000,
        ]);
        Batch::query()->create([
            'product_variant_id' => $variant->id,
            'lot_code' => 'LATER',
            'expires_on' => now('Africa/Cairo')->addDays(40)->toDateString(),
            'qty_on_hand' => 4,
            'qty_reserved' => 0,
            'unit_cost_piasters' => 1000,
        ]);
        $cairo = Governorate::query()->where('code', 'cairo')->first();
        ShippingRate::query()->updateOrCreate(['governorate_id' => $cairo->id, 'area_id' => null], [
            'fee_piasters' => 3500,
            'eta_min_days' => 1,
            'eta_max_days' => 3,
            'is_active' => true,
        ]);
        $order = $this->order($cairo->id, 'HT-20261125-000010', 'confirmed', now(), 15000, 3500);
        $line = OrderLine::query()->create([
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'sku' => 'OAT-1',
            'product_name_ar' => 'شوفان',
            'product_name_en' => 'Oats',
            'variant_name_ar' => 'شوفان',
            'variant_name_en' => 'Oats',
            'qty' => 2,
            'unit_base_price_piasters' => 7500,
            'unit_sale_price_piasters' => 7500,
            'line_total_piasters' => 15000,
        ]);
        OrderAllocation::query()->create([
            'order_line_id' => $line->id,
            'batch_id' => $soon->id,
            'qty' => 2,
            'unit_cost_piasters' => 1000,
            'state' => 'committed',
        ]);
        $this->order($cairo->id, 'HT-20261125-000011', 'pending_payment', null, 0, 0);
        $this->order($cairo->id, 'HT-20261125-000012', 'confirmed', now()->subDays(10), 5000, 0);

        $overview = $this->withToken($admin)->getJson('/api/v1/admin/reports/overview?period=month')->assertOk()->json('data');
        $this->assertSame(20000, $overview['sales_piasters']);
        $this->assertSame(2, $overview['order_count']);
        $this->assertSame(10000, $overview['average_order_piasters']);
        $this->assertSame(2, $overview['needs_action']['new']);
        $this->assertSame(1, $overview['needs_action']['pending_payment']);
        $this->assertSame(1, $overview['needs_action']['late']);
        $this->assertSame($soon->id, $overview['expiring'][0]['batch_id']);
        $this->assertCount(1, $overview['expiring']);
        $this->assertSame('OAT-1', $overview['low_stock'][0]['sku']);
        $this->assertSame(6, $overview['low_stock'][0]['available_qty']);
        $this->assertSame(2, $overview['top_products'][0]['qty']);

        $sales = $this->withToken($admin)->getJson('/api/v1/admin/reports/sales')->assertOk()->json('data');
        $this->assertSame(20000, $sales['sales_piasters']);
        $this->assertSame(18000, $sales['profit_piasters']);
        $this->assertSame(3500, $sales['shipping_fee_piasters']);
        $this->withToken($admin)->getJson('/api/v1/admin/reports/expiry')->assertOk()->assertJsonFragment(['batch_id' => $soon->id]);
        $this->withToken($admin)->getJson('/api/v1/admin/reports/shipping-returns')->assertOk()->assertJsonPath('data.shipping_fee_piasters', 3500);
    }

    public function test_pages_and_faq_are_bilingual_and_contact_shows_whatsapp(): void
    {
        $admin = $this->adminToken();
        $this->withToken($admin)->patchJson('/api/v1/admin/pages/about', [
            'title' => ['ar' => 'من نحن', 'en' => 'About us'],
            'body' => ['ar' => 'قصة المتجر', 'en' => 'Store story'],
        ])->assertOk();
        $this->withToken($admin)->postJson('/api/v1/admin/faqs', [
            'question' => ['ar' => 'كيف أسترجع؟', 'en' => 'How do I return?'],
            'answer' => ['ar' => 'خلال 48 ساعة', 'en' => 'Within 48 hours'],
            'sort_order' => 1,
            'is_active' => true,
        ])->assertCreated();
        $this->withToken($admin)->postJson('/api/v1/admin/faqs', [
            'question' => ['ar' => 'مخفي', 'en' => 'Hidden'],
            'answer' => ['ar' => 'لا', 'en' => 'No'],
            'is_active' => false,
        ])->assertCreated();
        $this->withToken($admin)->patchJson('/api/v1/admin/settings', [
            'whatsapp' => '201000000000',
            'phone' => '01000000000',
            'email' => 'hello@healthy-testy.local',
            'tax_rate_bp' => 1400,
        ])->assertOk();
        $this->flushHeaders();

        $this->getJson('/api/v1/pages/about')->assertOk()
            ->assertJsonPath('data.title.ar', 'من نحن')
            ->assertJsonPath('data.title.en', 'About us')
            ->assertJsonPath('data.body.en', 'Store story');
        $faqs = $this->getJson('/api/v1/faqs')->assertOk()->json('data');
        $this->assertCount(1, $faqs);
        $this->assertSame('كيف أسترجع؟', $faqs[0]['question']['ar']);
        $this->assertSame('How do I return?', $faqs[0]['question']['en']);
        $this->assertSame('خلال 48 ساعة', $faqs[0]['answer']['ar']);
        $this->assertSame('Within 48 hours', $faqs[0]['answer']['en']);
        $this->getJson('/api/v1/contact')->assertOk()
            ->assertJsonPath('data.whatsapp', '201000000000')
            ->assertJsonPath('data.whatsapp_url', 'https://wa.me/201000000000');
        StoreSetting::current()->update(['whatsapp' => '209999999999']);
        $this->getJson('/api/v1/contact')->assertJsonPath('data.whatsapp', '201000000000');

        $cairo = Governorate::query()->where('code', 'cairo')->first();
        $order = $this->order($cairo->id, 'HT-20261125-000020', 'confirmed', now(), 15000, 3500);
        $invoice = $this->withToken($admin)->get('/api/v1/admin/orders/'.$order->number.'/invoice')->assertOk()->getContent();
        $this->assertStringContainsString('14.00%', $invoice);
        $this->assertStringContainsString('185.00', $invoice);
    }

    public function test_sales_excel_export_is_not_empty(): void
    {
        $admin = $this->adminToken();
        $xlsx = $this->withToken($admin)->get('/api/v1/admin/reports/sales/export?format=xlsx');
        $xlsx->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->getContent());
        $this->assertGreaterThan(100, strlen($xlsx->getContent()));
        $pdf = $this->withToken($admin)->get('/api/v1/admin/reports/sales/export?format=pdf');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $catalog = $this->withToken($admin)->get('/api/v1/admin/products/export');
        $catalog->assertOk();
        $this->assertStringStartsWith('PK', $catalog->getContent());
    }

    public function test_stocktake_posts_the_difference_and_alerts_do_not_repeat(): void
    {
        $admin = $this->adminToken();
        $variant = ProductVariant::query()->create([
            'product_id' => $this->productId($admin),
            'sku' => 'BAR-1',
            'name_ar' => 'بار',
            'name_en' => 'Bar',
            'price_piasters' => 5000,
            'reorder_qty' => 20,
            'is_active' => true,
        ]);
        $batch = Batch::query()->create([
            'product_variant_id' => $variant->id,
            'lot_code' => 'COUNT',
            'expires_on' => now('Africa/Cairo')->addDays(20)->toDateString(),
            'qty_on_hand' => 5,
            'qty_reserved' => 0,
            'unit_cost_piasters' => 500,
        ]);
        $held = Batch::query()->create([
            'product_variant_id' => $variant->id,
            'lot_code' => 'HELD',
            'expires_on' => now('Africa/Cairo')->subDay()->toDateString(),
            'qty_on_hand' => 4,
            'qty_reserved' => 2,
            'unit_cost_piasters' => 500,
        ]);
        $expired = Batch::query()->create([
            'product_variant_id' => $variant->id,
            'lot_code' => 'OLD',
            'expires_on' => now('Africa/Cairo')->subDay()->toDateString(),
            'qty_on_hand' => 3,
            'qty_reserved' => 0,
            'unit_cost_piasters' => 500,
        ]);

        $session = $this->withToken($admin)->postJson('/api/v1/admin/stocktakes', [])->assertCreated()->json('data');
        $this->assertSame('open', $session['status']);
        $this->withToken($admin)->postJson('/api/v1/admin/stocktakes/'.$session['id'].'/lines', [
            'lines' => [['batch_id' => $batch->id, 'counted_qty' => 8]],
        ])->assertOk()->assertJsonPath('data.lines.0.system_qty', 5);
        $posted = $this->withToken($admin)->postJson('/api/v1/admin/stocktakes/'.$session['id'].'/post')->assertOk()->json('data');
        $this->assertSame('posted', $posted['status']);
        $this->assertSame(8, (int) $batch->fresh()->qty_on_hand);
        $this->assertNotNull(StockMovement::query()->where('batch_id', $batch->id)->where('type', 'adjustment')->where('qty_delta', 3)->first());
        $this->withToken($admin)->postJson('/api/v1/admin/stocktakes/'.$session['id'].'/post')->assertStatus(409);

        Artisan::call('inventory:expire-batches');
        $this->assertSame(0, (int) $expired->fresh()->qty_on_hand);
        $this->assertSame(4, (int) $held->fresh()->qty_on_hand);
        $this->assertNotNull(StockMovement::query()->where('batch_id', $expired->id)->where('type', 'expired')->first());

        Mail::fake();
        Artisan::call('inventory:alerts');
        $first = AdminNotification::query()->count();
        $this->assertGreaterThan(0, $first);
        $this->assertTrue(AdminNotification::query()->where('type', 'expiry_30')->where('subject_id', $batch->id)->exists());
        $this->assertTrue(AdminNotification::query()->where('type', 'low_stock')->where('subject_id', $variant->id)->exists());
        Artisan::call('inventory:alerts');
        $this->assertSame($first, AdminNotification::query()->count());
        Mail::assertNothingSent();

        config(['mail.default' => 'smtp']);
        $other = ProductVariant::query()->create([
            'product_id' => $variant->product_id,
            'sku' => 'BAR-2',
            'name_ar' => 'بار ٢',
            'name_en' => 'Bar 2',
            'price_piasters' => 5000,
            'reorder_qty' => 9,
            'is_active' => true,
        ]);
        Artisan::call('inventory:alerts');
        Mail::assertSent(\App\Modules\Inventory\Mail\AdminAlertMail::class);
        $this->assertTrue(AdminNotification::query()->where('type', 'low_stock')->where('subject_id', $other->id)->exists());

        $note = $this->withToken($admin)->getJson('/api/v1/admin/notifications?unread=1')->assertOk()->json('data.0.id');
        $read = $this->withToken($admin)->patchJson('/api/v1/admin/notifications/'.$note.'/read')->assertOk()->json('data.read_at');
        $this->assertIsString($read);

        $customer = Customer::query()->create([
            'name' => 'Soha',
            'email' => 'soha@example.com',
            'mobile' => '01000000000',
            'password' => 'password',
        ]);
        CustomerAddress::query()->create([
            'customer_id' => $customer->id,
            'governorate_id' => Governorate::query()->where('code', 'cairo')->value('id'),
            'line' => 'التسعين',
            'is_default' => true,
        ]);
        $this->order(Governorate::query()->where('code', 'cairo')->value('id'), 'HT-20261125-000030', 'confirmed', now(), 15000, 0, $customer->id);
        $this->withToken($admin)->getJson('/api/v1/admin/customers?q=Soha')->assertOk()
            ->assertJsonPath('data.0.order_count', 1)
            ->assertJsonPath('data.0.order_total_piasters', 15000);
        $this->withToken($admin)->getJson('/api/v1/admin/customers/'.$customer->id)->assertOk()
            ->assertJsonPath('data.order_numbers.0', 'HT-20261125-000030')
            ->assertJsonPath('data.addresses.0.line', 'التسعين');
    }

    private function adminToken(): string
    {
        return $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@healthy-testy.local',
            'password' => 'password',
        ])->assertOk()->json('data.token');
    }

    private function productId(string $admin): int
    {
        $category = $this->withToken($admin)->postJson('/api/v1/admin/categories', [
            'name' => ['ar' => 'قسم', 'en' => 'Cat'],
            'slug' => 'cat-'.strtolower(str()->random(6)),
        ])->json('data.id');
        $brand = $this->withToken($admin)->postJson('/api/v1/admin/brands', [
            'name' => ['ar' => 'براند', 'en' => 'Brand'],
            'slug' => 'brand-'.strtolower(str()->random(6)),
        ])->json('data.id');

        return $this->withToken($admin)->postJson('/api/v1/admin/products', [
            'category_id' => $category,
            'brand_id' => $brand,
            'status' => 'active',
            'name' => ['ar' => 'منتج', 'en' => 'Product'],
            'variants' => [[
                'sku' => 'BASE-'.strtoupper(str()->random(4)),
                'name' => ['ar' => 'عبوة', 'en' => 'Pack'],
                'price_piasters' => 10000,
            ]],
        ])->assertCreated()->json('data.id');
    }

    private function order(int $governorateId, string $number, string $status, $confirmedAt, int $merchandise, int $shipping, ?int $customerId = null): Order
    {
        return Order::query()->create([
            'number' => $number,
            'customer_id' => $customerId,
            'status' => $status,
            'payment_status' => $status === 'pending_payment' ? 'pending' : 'cod_pending',
            'payment_method' => 'cod',
            'governorate_id' => $governorateId,
            'address_line' => 'street',
            'address_snapshot' => ['governorate' => ['ar' => 'القاهرة', 'en' => 'Cairo'], 'area' => ['ar' => '', 'en' => '']],
            'merchandise_subtotal_piasters' => $merchandise,
            'flash_discount_piasters' => 0,
            'coupon_discount_piasters' => 0,
            'shipping_fee_piasters' => $shipping,
            'total_piasters' => $merchandise + $shipping,
            'confirmed_at' => $confirmedAt,
        ]);
    }

    private function row(string $ar, string $en, string $sku, string $category, string $brand, string $price): array
    {
        $values = array_fill_keys(ProductSheet::HEADERS, '');
        $values['name_ar'] = $ar;
        $values['name_en'] = $en;
        $values['description_ar'] = 'وصف';
        $values['description_en'] = 'Description';
        $values['ingredients_ar'] = 'مكوّن';
        $values['ingredients_en'] = 'Ingredient';
        $values['sku'] = $sku;
        $values['price_piasters'] = $price;
        $values['category_slug'] = $category;
        $values['brand_slug'] = $brand;
        $values['allergen_codes'] = 'nuts';
        $values['dietary_tag_codes'] = 'vegan';
        $values['serving_size'] = '40';
        $values['serving_unit'] = 'g';
        $values['per_100_calories'] = '380';
        $values['per_serving_calories'] = '150';

        return array_values($values);
    }

    private function spreadsheet(array $dataRows): UploadedFile
    {
        $sheet = new Spreadsheet;
        $sheet->getActiveSheet()->fromArray(array_merge([ProductSheet::HEADERS], $dataRows));
        $path = storage_path('app/phase3-import-'.str()->random(8).'.xlsx');
        (new Xlsx($sheet))->save($path);

        return new UploadedFile($path, 'products.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
