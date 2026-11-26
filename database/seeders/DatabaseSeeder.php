<?php

namespace Database\Seeders;

use App\Modules\Catalog\Models\Allergen;
use App\Modules\Catalog\Models\DietaryTag;
use App\Modules\Content\Models\Page;
use App\Modules\Content\Models\StoreSetting;
use App\Modules\Identity\Models\Admin;
use App\Modules\Shipping\Models\Governorate;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $governorates = [
            ['cairo', 'القاهرة', 'Cairo'],
            ['giza', 'الجيزة', 'Giza'],
            ['alexandria', 'الإسكندرية', 'Alexandria'],
            ['dakahlia', 'الدقهلية', 'Dakahlia'],
            ['red_sea', 'البحر الأحمر', 'Red Sea'],
            ['beheira', 'البحيرة', 'Beheira'],
            ['fayoum', 'الفيوم', 'Fayoum'],
            ['gharbia', 'الغربية', 'Gharbia'],
            ['ismailia', 'الإسماعيلية', 'Ismailia'],
            ['monufia', 'المنوفية', 'Monufia'],
            ['minya', 'المنيا', 'Minya'],
            ['qalyubia', 'القليوبية', 'Qalyubia'],
            ['new_valley', 'الوادي الجديد', 'New Valley'],
            ['suez', 'السويس', 'Suez'],
            ['aswan', 'أسوان', 'Aswan'],
            ['assiut', 'أسيوط', 'Assiut'],
            ['beni_suef', 'بني سويف', 'Beni Suef'],
            ['port_said', 'بورسعيد', 'Port Said'],
            ['damietta', 'دمياط', 'Damietta'],
            ['sharqia', 'الشرقية', 'Sharqia'],
            ['south_sinai', 'جنوب سيناء', 'South Sinai'],
            ['kafr_el_sheikh', 'كفر الشيخ', 'Kafr El Sheikh'],
            ['matrouh', 'مطروح', 'Matrouh'],
            ['luxor', 'الأقصر', 'Luxor'],
            ['qena', 'قنا', 'Qena'],
            ['north_sinai', 'شمال سيناء', 'North Sinai'],
            ['sohag', 'سوهاج', 'Sohag'],
        ];
        foreach ($governorates as [$code, $ar, $en]) {
            Governorate::query()->updateOrCreate(['code' => $code], ['name_ar' => $ar, 'name_en' => $en, 'is_active' => true]);
        }

        $allergens = [
            ['nuts', 'مكسرات', 'Nuts'],
            ['lactose', 'لاكتوز', 'Lactose'],
            ['gluten', 'جلوتين', 'Gluten'],
            ['sesame', 'سمسم', 'Sesame'],
            ['soy', 'صويا', 'Soy'],
        ];
        foreach ($allergens as [$code, $ar, $en]) {
            Allergen::query()->updateOrCreate(['code' => $code], ['name_ar' => $ar, 'name_en' => $en]);
        }

        $tags = [
            ['keto', 'كيتو', 'Keto'],
            ['vegan', 'نباتي', 'Vegan'],
            ['gluten_free', 'خالٍ من الجلوتين', 'Gluten free'],
            ['sugar_free', 'خالٍ من السكر', 'Sugar free'],
            ['high_protein', 'عالي البروتين', 'High protein'],
            ['diabetic_friendly', 'مناسب لمرضى السكر', 'Diabetic friendly'],
        ];
        foreach ($tags as [$code, $ar, $en]) {
            DietaryTag::query()->updateOrCreate(['code' => $code], ['name_ar' => $ar, 'name_en' => $en]);
        }

        StoreSetting::query()->updateOrCreate(['id' => 1], [
            'store_name_ar' => 'هيلثي تيستي',
            'store_name_en' => 'Healthy Testy',
            'currency' => 'EGP',
            'reservation_minutes' => 15,
            'return_window_hours' => 48,
            'phone' => '01000000000',
            'email' => 'hello@healthy-testy.local',
            'whatsapp' => '201000000000',
            'cod_enabled' => true,
            'paymob_enabled' => true,
            'tax_rate_bp' => 0,
        ]);

        foreach (['about', 'returns', 'shipping', 'contact'] as $key) {
            Page::query()->updateOrCreate(['key' => $key], [
                'title_ar' => $key,
                'title_en' => $key,
                'body_ar' => $key,
                'body_en' => $key,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $names = [
            'catalog.manage', 'inventory.manage', 'orders.manage', 'marketing.manage',
            'content.manage', 'reports.view', 'payments.view', 'settings.manage',
        ];
        foreach ($names as $name) {
            Permission::findOrCreate($name, 'admin');
        }
        $role = Role::findOrCreate('admin', 'admin');
        $role->syncPermissions(Permission::query()->where('guard_name', 'admin')->get());
        $admin = Admin::query()->updateOrCreate(['email' => config('store.admin_email')], [
            'name' => 'Store Admin',
            'password' => config('store.admin_password'),
        ]);
        $admin->syncRoles([$role]);
    }
}
