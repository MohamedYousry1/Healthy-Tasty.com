# TRD: Healthy Testy — Laravel API

العقد التقني للنسخة الأولى. المصدر: `docs/specs/healthy-food-ecommerce-prd.md`. هذه الوثيقة تثبت الهيكل، الجداول، المسارات، الباكدجات، كاش Redis، وتكامل Paymob. لا تحتوي على كود التطبيق.

| البند | القيمة |
|---|---|
| التطبيق | Laravel 13، PHP 8.4، API فقط |
| القاعدة | MySQL 8، جداول `utf8mb4_unicode_ci` |
| التشغيل المحلي | Docker Compose: PHP، MySQL، Redis، phpMyAdmin، طابور، وجدولة |
| الكاش | Redis 7 مشترك بين حاويات التطبيق والطابور والجدولة. الطابور يبقى على MySQL |
| الهيكل | `app/Modules` من غير باكدج وحدات |
| المعرّفات | `bigint` في المسارات. رقم الطلب البشري منفصل |
| المبالغ | أعداد صحيحة بالقروش. 150.00 EGP = `15000` |
| الترجمة | أعمدة `*_ar` و `*_en`. الرد `{ "ar": "", "en": "" }` |
| الشحن | محافظات ومناطق |
| الدفع | COD + Paymob Accept بالمسار القديم (auth token ثم payment key ثم iframe) |
| التاريخ | 3 نوفمبر 2026 |

---

## 1. ما تغطيه الوثيقة

الـ PRD يثبت قواعد البيع والشرائح. الـ TRD يثبت كيف تُبنى داخل Laravel واحد:

- صور Docker وأوامر التشغيل.
- حدود الوحدات والدوال التي يجوز لوحدة أن تناديها من وحدة أخرى.
- ERD ثم Schema لكل جدول في الـ MVP.
- كل مسار: الطريقة، المسار، الصلاحية، الشريحة، جسم الطلب، وجسم الرد.
- باكدجات Composer.
- تسلسل Paymob والويبهوك و HMAC.
- مفاتيح Redis: ماذا يُحفظ، مدته، ومتى يُمسح.
- الأوامر المجدولة واختبارات القبول.

Phase 2 و Phase 3 بلا جداول وبلا مسارات هنا. الاستثناء الوحيد: جداول Spatie للصلاحيات تُنشأ في الشريحة 1، والدور الوحيد المسنَد هو `admin`.

---

## 2. التشغيل

### 2.1 الصور

| الخدمة | الصورة | المنفذ على ويندوز | الأمر |
|---|---|---|---|
| `app` | بناء محلي من `php:8.4-cli` | `8000` | `php artisan serve --host=0.0.0.0 --port=8000` |
| `queue` | نفس بناء PHP | بلا منفذ | `php artisan queue:work --sleep=1 --tries=3 --timeout=120` |
| `scheduler` | نفس بناء PHP | بلا منفذ | `php artisan schedule:work` |
| `mysql` | `mysql:8.4` | `3306` | مع ملف `my.cnf` أدناه |
| `redis` | `redis:7-alpine` | `6379` | بلا حجم Docker. إعادة التشغيل تفرغ الكاش |
| `phpmyadmin` | `phpmyadmin:5` | `8081` | يتصل بالمضيف `mysql` |

امتدادات PHP في الصورة: `pdo_mysql`, `mbstring`, `gd`, `zip`, `bcmath`, `opcache`, `intl`, `redis`. `opcache` كاش لبايت كود PHP، وامتداد `redis` هو عميل كاش البيانات في القسم 10. مجلد المشروع مربوط على `/var/www/html`. حجم بيانات MySQL حجم Docker اسمه `mysql_data`، فيظهر في phpMyAdmin لأن الحاوية متصلة بنفس خادم MySQL.

`docker/mysql/my.cnf`:

```ini
[mysqld]
character-set-server = utf8mb4
collation-server = utf8mb4_unicode_ci
ngram_token_size = 2
innodb_ft_min_token_size = 2
```

`ngram_token_size` يُضبط قبل أول migration. فهرس `FULLTEXT` العربي يعتمد عليه.

### 2.2 أوامر يومية

من PowerShell داخل مجلد المشروع:

```powershell
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan storage:link
docker compose exec app php artisan test
```

- التطبيق: `http://localhost:8000`
- phpMyAdmin: `http://localhost:8081`
- مستخدم القاعدة المعروض في phpMyAdmin: `healthy` / كلمة المرور من `.env`
- الاتصال من HeidiSQL على ويندوز: المضيف `127.0.0.1` والمنفذ `3306`

ملف `scripts/artisan.ps1` يمرر الوسائط إلى `docker compose exec app php artisan`. ملف `scripts/composer.ps1` يفعل المثل مع Composer. الكود واحد في الحالتين.

ويبهوك Paymob لا يصل إلى `localhost`. تجربة الدفع المحلية تحتاج نفق HTTPS، وعنوان النفق يُسجَّل في لوحة Paymob كـ Transaction processed callback.

### 2.3 متغيرات البيئة

```dotenv
APP_URL=http://localhost:8000
APP_TIMEZONE=UTC
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=healthy_testy
DB_USERNAME=healthy
DB_PASSWORD=healthy
CACHE_STORE=redis
REDIS_CLIENT=phpredis
REDIS_HOST=redis
REDIS_PORT=6379
QUEUE_CONNECTION=database
SESSION_DRIVER=array
FILESYSTEM_DISK=public
SANCTUM_EXPIRATION=10080

ADMIN_EMAIL=admin@healthy-testy.local
ADMIN_PASSWORD=change-me

GOOGLE_CLIENT_ID=

PAYMOB_API_KEY=
PAYMOB_INTEGRATION_ID=
PAYMOB_IFRAME_ID=
PAYMOB_HMAC_SECRET=
PAYMOB_BASE_URL=https://accept.paymob.com

CORS_ALLOWED_ORIGINS=*
```

منطقة تقييم الكوبون والفلاش سيل ثابتة في `config/store.php` باسم `Africa/Cairo`. أعمدة الوقت في القاعدة UTC. الردود الزمنية ISO-8601 بإزاحة القاهرة عند عرض نافذة عرض، و UTC في باقي الحقول مع الإزاحة `Z`.

---

## 3. الباكدجات

تُطلب بإصدارات تدعم Laravel 13. الأرقام الدنيا المتوقعة:

| الباكدج | الدور | متى يُستخدم |
|---|---|---|
| `laravel/framework` `^13.0` | الإطار | الكل |
| `laravel/sanctum` | رموز العميل والأدمن | الشريحة 1 |
| `spatie/laravel-permission` | صلاحيات الأدمن | الشريحة 1 |
| `google/auth` | التحقق من Google ID token | الشريحة 1 |
| `maatwebsite/excel` | استيراد المنتجات وتصدير التقارير | الشريحة 3 |
| `barryvdh/laravel-dompdf` | PDF التقارير | الشريحة 3 |
| `pestphp/pest` + `pest-plugin-laravel` | اختبارات | تطوير |
| `laravel/pint` | تنسيق | تطوير |

عميل HTTP المدمج يستدعي Paymob. البحث فهرس MySQL. الطابور جدول في MySQL. الكاش Redis حتى تشارك حاويات `app` و `queue` و `scheduler` نفس المفاتيح، بلا باكدج `predis`. لا جدول `cache`، ولا Sanctum cookies، ولا Scout، ولا باكدج وحدات، ولا باكدج وسيط لـ Paymob.

---

## 4. هيكل المشروع

```text
app/
  Modules/
    Identity/
    Catalog/
    Inventory/
    Shipping/
    Cart/
    Marketing/
    Orders/
    Payments/
    Content/
    Reporting/
  Shared/
    Http/ApiResponse.php
    Locale/ArabicNormalizer.php
    Locale/BilingualData.php
    Money/Piasters.php
    Idempotency/IdempotencyStore.php
docker/
  php/Dockerfile
  mysql/my.cnf
scripts/
  artisan.ps1
  composer.ps1
routes/api.php
```

كل وحدة:

```text
Actions/
Models/
Http/Controllers/Public/
Http/Controllers/Admin/
Http/Requests/
Http/Resources/
Routes/api.php
Database/Migrations/
Providers/{Module}ServiceProvider.php
Services/{Module}Gateway.php
```

`routes/api.php` يستدعي مسارات الوحدات تحت `/api/v1`. مزود الوحدة يحمّل مساراتها و migrations الخاصة بها. النماذج والـ Actions ليست واجهة عامة لباقي الوحدات.

### 4.1 ما يجوز نداؤه عبر الحدود

الطلب، أثناء معاملة قاعدة واحدة، ينادي هذه الدوال فقط:

| البوابة | الدوال |
|---|---|
| `CatalogGateway` | `variantSnapshot(int $variantId): VariantSnapshot` |
| `InventoryGateway` | `availableQty`, `nearestExpiry`, `reserve`, `commit`, `release` |
| `ShippingGateway` | `quote(governorateId, areaId, merchandiseSubtotal): ShippingQuote` |
| `MarketingGateway` | `priceLines`, `reservePromotions`, `commitPromotions`, `releasePromotions` |

`MarketingGateway` في الشريحة 1 يرجّع سعر الأساس وبلا خصم. منطق الكوبون والفلاش سيل يضاف داخل نفس الكلاس في الشريحة 2، وعقد الدوال لا يتغير.

التقارير تقرأ عبر استعلامات وحدتها. لا تكتب في جداول التشغيل.

### 4.2 الحراس

`config/auth.php`:

- حارس `customer` ومزوّد نموذج `Customer`.
- حارس `admin` ومزوّد نموذج `Admin`.

Sanctum على النموذجين. قدرة الرمز `customer` أو `admin`. وسيط المسارات: `auth:customer` أو `auth:admin` ثم `permission:{name}` من Spatie على الأدمن فقط.

الصلاحيات: `catalog.manage`, `inventory.manage`, `orders.manage`, `marketing.manage`, `content.manage`, `reports.view`, `payments.view`, `settings.manage`. الـ seeder ينشئ دور `admin` ويمنحه الكل، وينشئ أدمن من `ADMIN_EMAIL` و `ADMIN_PASSWORD`.

---

## 5. معايير الـ API

الأساس `/api/v1`. JSON. الاستثناء: فاتورة وبوليصة الشريحة 1 ترجع `text/html`. PDF الشريحة 3 يرجع `application/pdf`.

### 5.1 الغلاف

نجاح قائمة:

```json
{
  "data": [],
  "meta": { "page": 1, "per_page": 20, "total": 140, "last_page": 7 },
  "errors": []
}
```

نجاح عنصر: `meta` كائن فارغ. فشل:

```json
{
  "data": null,
  "meta": {},
  "errors": [
    {
      "code": "validation_error",
      "field": "name.ar",
      "message": { "ar": "الاسم العربي مطلوب", "en": "Arabic name is required" }
    }
  ]
}
```

| الحالة | المعنى |
|---|---|
| 401 | `unauthenticated` |
| 403 | `forbidden` |
| 404 | `not_found` |
| 409 | تعارض مخزون أو مفتاح تكرار أو انتقال حالة ممنوع |
| 422 | `validation_error` أو قاعدة عمل مثل `coupon_minimum` |
| 429 | `rate_limited` |

رموز العمل: `stock_unavailable`, `reservation_expired`, `coupon_invalid`, `coupon_minimum`, `coupon_limit`, `coupon_not_combinable`, `flash_limit`, `payment_amount_mismatch`, `idempotency_conflict`, `invalid_status_transition`, `return_window_closed`, `opened_not_returnable`.

### 5.2 الترويسة والترقيم والحدود

- `Authorization: Bearer {token}`
- `X-Cart-Token` على مسارات السلة والطلب
- `Idempotency-Key` إلزامي على `POST /api/v1/orders`. نفس المفتاح ونفس الفاعل ونفس بصمة الجسم ترجع الرد المخزن. جسم مختلف يرجع 409.
- `page` و `per_page`. الافتراضي 20 والحد 100.
- الفرز `sort=cheapest|newest|best_selling|rating`.
- حد المعدل: تسجيل الدخول والتسجيل 5 في الدقيقة لكل IP، إنشاء الطلب 10، الاقتراحات 60، الويبهوك 60. العدادات في Redis كما في القسم 10.

الحقول الثنائية في الطلب والرد:

```json
"name": { "ar": "لوز محمص", "en": "Roasted almonds" }
```

الحفظ يرفض غياب `ar` أو `en` في الحقول الإلزامية. قبل الحفظ تُبنى أعمدة `*_norm` بحذف التشكيل والتطويل، وتوحيد الألف، وتحويل ى إلى ي وة إلى ه، وجعل الإنجليزية صغيرة.

الموبايل المصري `01` ثم 9 أرقام. يُخزن 11 رقمًا. Paymob يستقبله `+20` ثم الرقم من غير الصفر الأول.

### 5.3 CORS والملفات

المصادر من `CORS_ALLOWED_ORIGINS`. الترويسات المسموحة: `Authorization`, `Content-Type`, `X-Cart-Token`, `Idempotency-Key`.

الصور: `multipart/form-data`، حد 5MB، الأنواع jpeg و png و webp. القرص `public` تحت `products/{product_id}/`. الرد يعطي `url` مطلقًا من `APP_URL`.

---

## 6. ERD

```mermaid
erDiagram
  customers ||--o{ customer_addresses : has
  customers ||--o{ carts : has
  customers ||--o{ orders : places
  governorates ||--o{ areas : contains
  governorates ||--o{ shipping_rates : prices
  areas ||--o{ shipping_rates : prices
  governorates ||--o{ customer_addresses : in
  categories ||--o{ categories : parent
  categories ||--o{ products : classifies
  brands ||--o{ products : makes
  products ||--|| nutrition_facts : has
  products ||--o{ product_variants : has
  products ||--o{ product_images : has
  products }o--o{ allergens : contains
  products }o--o{ dietary_tags : tagged
  products ||--o{ product_certifications : has
  product_variants ||--o{ batches : stocked
  batches ||--o{ stock_movements : moves
  carts ||--o{ cart_items : holds
  product_variants ||--o{ cart_items : referenced
  orders ||--o{ order_lines : contains
  order_lines ||--o{ order_allocations : draws
  batches ||--o{ order_allocations : allocated
  orders ||--o{ payments : paid_by
  orders ||--o{ order_status_histories : logs
  coupons ||--o{ coupon_scopes : limits
  coupons ||--o{ coupon_redemptions : used
  flash_sales ||--o{ flash_sale_items : includes
  product_variants ||--o{ flash_sale_items : discounted
```

أدمن، صفحات، FAQ، بانرات، وإشعارات الأدمن كيانات مستقلة بلا علاقة بيع. التقارير بلا جداول تشغيل.

قاعدة الحذف: إخفاء المنتج بدل حذفه إذا وُجدت بنود طلب أو دفعات. الصور ونطاقات الكوبون وبنود السلة تُحذف مع أبيها. بنود الطلب والدفعات `ON DELETE RESTRICT`.

---

## 7. Schema

الأعمدة `id bigint unsigned` و `created_at` و `updated_at` موجودة في كل جدول تشغيلي ما لم يُذكر عكس ذلك. المبالغ `bigint unsigned`. المفاتيح الأجنبية `restrict` إلا ما يُذكر.

### 7.1 Identity — الشريحة 1

`customers`

| العمود | النوع | القيد |
|---|---|---|
| `name` | varchar(150) | |
| `email` | varchar(190) nullable | unique |
| `mobile` | varchar(11) nullable | unique |
| `password` | varchar(255) | |
| `google_sub` | varchar(255) nullable | unique |
| `email_verified_at` | timestamp nullable | |

التطبيق يرفض سجلًا بلا بريد وبلا موبايل. بطاقة العميل ترجع `email_verified` من هذا العمود. غياب التوثيق لا يقفل الدخول ولا السلة ولا الطلب.

التسجيل والدخول بالبريد يقبلان عنوان `@gmail.com` فقط. Google وتعديل الملف لا يفرضان ذلك. التسجيل ببريد يرسل رابط توثيق موقّعًا لستين دقيقة على `GET /api/v1/auth/email/verify/{id}/{hash}`. إعادة الإرسال `POST /api/v1/auth/email/resend` بقدرة `customer`. تغيير البريد يمسح `email_verified_at` و `google_sub`، ويستبدل كلمة المرور، ويلغي الرموز، ثم يرسل الرابط من جديد. إعادة تعيين كلمة المرور تضبط `email_verified_at` إن كان فارغًا وتلغي الرموز.

`customer_addresses`: `customer_id`, `label` nullable, `governorate_id`, `area_id` nullable, `line`, `building` nullable, `floor` nullable, `apartment` nullable, `notes` nullable, `is_default` boolean. عنوان افتراضي واحد لكل عميل، ويُلغى السابق داخل المعاملة.

`admins`: `name`, `email` unique, `password`.

جداول Sanctum و Spatie القياسية: `personal_access_tokens`, `permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`. جداول استعادة كلمة مرور العميل بالبريد.

### 7.2 Shipping — الشريحة 1

`governorates`: `code` unique, `name_ar`, `name_en`, `is_active`. الـ seeder يزرع محافظات مصر السبع والعشرين باللغتين. الرسوم ليست على هذا الجدول.

`areas`: `governorate_id`, `name_ar`, `name_en`, `is_active`. فارغ إلى أن يضيف الأدمن مناطقًا.

`shipping_rates`: `governorate_id`, `area_id` nullable, `fee_piasters`, `eta_min_days`, `eta_max_days`, `is_active`.

فهرس فريد على `area_id` حيث القيمة غير فارغة. فهرس فريد على `governorate_id` حيث `area_id` فارغ. التسعير: معدل المنطقة إن وُجد، وإلا معدل المحافظة.

### 7.3 Catalog — الشريحة 1

`categories`: `parent_id` nullable, `name_ar`, `name_en`, `name_ar_norm`, `name_en_norm`, `slug` unique, `sort_order`, `is_active`. الأب بلا أب. العمق مستويان فقط.

`brands`: نفس حقول الاسم والـ slug و `is_active`.

`products`

| العمود | النوع |
|---|---|
| `category_id`, `brand_id` | FK |
| `status` | enum `draft`, `active`, `hidden` |
| `name_ar`, `name_en`, `description_ar`, `description_en` | text / varchar |
| `name_ar_norm`, `name_en_norm` | varchar |
| `ingredients_ar`, `ingredients_en` | text |
| `ingredients_ar_norm`, `ingredients_en_norm` | text |
| `storage_ar`, `storage_en` | text |
| `country_of_origin_ar`, `country_of_origin_en` | varchar |
| `manufacturer_ar`, `manufacturer_en` | varchar |
| `food_authority_license` | varchar nullable |
| `expiry_display` | enum `nearest_batch`, `shelf_life` |
| `shelf_life_months` | unsigned nullable. إلزامي إذا كان العرض `shelf_life` |
| `rating_avg` | decimal(3,2) default 0 |
| `rating_count` | unsigned default 0 |
| `meta_title_ar`, `meta_title_en` | varchar nullable |
| `meta_description_ar`, `meta_description_en` | varchar nullable |

فهرس `FULLTEXT` مع `WITH PARSER ngram` على `name_ar`, `name_en`, `ingredients_ar`, `ingredients_en`.

`product_variants`: `product_id`, `sku` unique, `name_ar`, `name_en`, `net_weight_grams` nullable, `price_piasters`, `reorder_qty` default 0, `is_active`. لا عمود كمية. الكمية تُشتق من الدفعات.

`product_images`: `product_id`, `product_variant_id` nullable, `path`, `alt_ar`, `alt_en`, `sort_order`.

`nutrition_facts`: `product_id` unique. `serving_size` decimal(8,2), `serving_unit` varchar. لكل من `per_100` و `per_serving`: `calories`, `protein`, `carbs`, `sugar`, `fat`, `fiber`, `sodium` كـ decimal(10,2).

`allergens`: `code` unique. البذور: `nuts`, `lactose`, `gluten`, `sesame`, `soy` مع الاسمين.

`product_allergen`: المفتاح (`product_id`, `allergen_id`).

`dietary_tags`: `code` unique. البذور: `keto`, `vegan`, `gluten_free`, `sugar_free`, `high_protein`, `diabetic_friendly`.

`product_dietary_tag`: المفتاح (`product_id`, `dietary_tag_id`).

`product_certifications`: `product_id`, `name_ar`, `name_en`.

`variant_price_logs`: `product_variant_id`, `admin_id`, `old_price_piasters`, `new_price_piasters`, `created_at`. هذا سجل نشاط السعر في الشريحة 1.

### 7.4 Inventory — الشريحة 1، والجرد في الشريحة 3

`batches`

| العمود | النوع | القيد |
|---|---|---|
| `product_variant_id` | FK | |
| `lot_code` | varchar(64) | unique مع المتغير |
| `expires_on` | date | |
| `qty_on_hand` | int unsigned | |
| `qty_reserved` | int unsigned | |
| `unit_cost_piasters` | bigint unsigned | |

فهرس `expires_on`. الكمية المتاحة للبيع = `qty_on_hand - qty_reserved` حيث `expires_on >= اليوم` بتوقيت القاهرة.

`stock_movements`: `batch_id`, `product_variant_id`, `type` enum `inbound`, `outbound`, `reserved`, `released`, `damaged`, `expired`, `adjustment`, `qty_delta` int، `order_id` nullable, `admin_id` nullable, `note` nullable, `created_at`.

`stocktake_sessions` الشريحة 3: `status` enum `open`, `posted`, `admin_id`, `posted_at` nullable.

`stocktake_lines`: `stocktake_session_id`, `batch_id`, `counted_qty`, `system_qty`. الترحيل يكتب حركة `adjustment` بالفرق.

### 7.5 Cart — الشريحة 1

`carts`: `token` char(64) unique, `customer_id` nullable, `expires_at`. مدة الحياة 30 يومًا من آخر تحديث.

`cart_items`: `cart_id` cascade, `product_variant_id`, `qty` unsigned. فريد (`cart_id`, `product_variant_id`).

### 7.6 Orders و Payments — الشريحة 1

`idempotency_keys`: `actor_type` enum `customer`, `guest`, `actor_key` varchar, `idempotency_key` varchar, `request_hash` char(64), `response_code` smallint, `response_body` json, `created_at`. فريد (`actor_type`, `actor_key`, `idempotency_key`).

`orders`

| العمود | النوع |
|---|---|
| `number` | varchar unique. الشكل `HT-YYYYMMDD-` ثم تسلسل يومي من 6 خانات |
| `customer_id` | FK nullable |
| `guest_name`, `guest_mobile`, `guest_email` | nullable. البريد إلزامي في التطبيق إذا كانت الطريقة `paymob` |
| `status` | enum الحالات التشغيلية في القسم 8 |
| `payment_status` | enum حالات المال في القسم 8 |
| `payment_method` | enum `cod`, `paymob` |
| `governorate_id`, `area_id` nullable | |
| `address_line`, `building`, `floor`, `apartment` | |
| `address_snapshot` | json للاسمين وقت الشراء |
| `merchandise_subtotal_piasters` | بعد الفلاش سيل وقبل الكوبون |
| `flash_discount_piasters`, `coupon_discount_piasters` | |
| `coupon_id` nullable, `coupon_code` nullable | لقطة |
| `shipping_fee_piasters`, `total_piasters` | |
| `tracking_number` nullable | |
| `reservation_expires_at` nullable | |
| `confirmed_at`, `delivered_at`, `cancelled_at` | nullable |
| `unopened_ack` | boolean default false |

`order_lines`: `order_id`, `product_variant_id`, `sku`, أسماء المنتج والمتغير باللغتين، `qty`, `unit_base_price_piasters`, `unit_sale_price_piasters`, `flash_discount_piasters`, `coupon_discount_piasters`, `line_total_piasters`, `flash_sale_item_id` nullable.

`order_allocations`: `order_line_id`, `batch_id`, `qty`, `unit_cost_piasters`, `state` enum `reserved`, `committed`, `released`. البند قد يسحب من أكثر من دفعة إذا كانت الأقرب لا تكفي.

`order_status_histories`: `order_id`, `from_status` nullable, `to_status`, `admin_id` nullable, `note` nullable, `created_at`.

`order_notes`: `order_id`, `admin_id`, `body`, `created_at`.

`return_requests`: `order_id`, `type` enum `cancellation`, `return`, `reason`, `unopened_ack`, `status` enum `pending`, `approved`, `rejected`, `admin_id` nullable, `resolution_note` nullable.

`payments`: `order_id`, `provider` enum `paymob`, `cod`, `status`, `amount_piasters`, `paymob_order_id` nullable, `paymob_transaction_id` nullable unique, `integration_id` nullable, `raw_callback` json nullable.

### 7.7 Marketing — الشريحة 2

`coupons`: `code`, `code_norm` unique، `internal_description` nullable, `type` enum `percent`, `fixed`, `free_shipping`, `value_piasters` nullable, `percent_bp` nullable (2000 = 20%)، `max_discount_piasters` nullable, `min_subtotal_piasters` default 0, `starts_at`, `ends_at`, `usage_limit` nullable, `usage_limit_per_customer` nullable, `combinable_with_flash` boolean, `is_active`.

`coupon_scopes`: `coupon_id` cascade, `mode` enum `include`, `exclude`, `scope_type` enum `product`, `category`, `brand`, `scope_id`. بلا صفوف = كل المنتجات.

`coupon_redemptions`: `coupon_id`, `order_id` unique, `customer_id` nullable, `guest_mobile` nullable, `discount_piasters`, `status` enum `reserved`, `consumed`, `released`.

`flash_sales`: `name_ar`, `name_en`, `description_ar`, `description_en` nullable, `banner_path` nullable, `starts_at`, `ends_at`, `allow_coupons`, `status` enum `draft`, `scheduled`, `active`, `ended`, `stopped_at` nullable.

`flash_sale_items`: `flash_sale_id`, `product_variant_id` فريدان معًا، `discount_type` enum `price`, `percent`, `sale_price_piasters` nullable, `percent_bp` nullable, `qty_allocated`, `qty_sold`, `qty_reserved`, `max_per_customer` nullable, `sold_out_behavior` enum `revert_price`, `show_sold_out`.

`banners`: `image_path`, `alt_ar`, `alt_en`, `link_url` nullable, `sort_order`, `starts_at` nullable, `ends_at` nullable, `is_active`.

### 7.8 Content والإشعارات — الأعمدة مع الشريحة 1، والمسارات العامة في الشريحة 3

`store_settings` صف واحد `id = 1`:

| العمود | الافتراضي |
|---|---|
| `store_name_ar`, `store_name_en` | Healthy Testy |
| `currency` | `EGP` |
| `phone`, `email`, `whatsapp` | nullable |
| `free_shipping_threshold_piasters` | nullable |
| `reservation_minutes` | 15 |
| `return_window_hours` | 48 |
| `cod_enabled`, `paymob_enabled` | true |
| `tax_rate_bp` | 0. للعرض على الفاتورة في الشريحة 3. لا يُضاف فوق سعر البيع |

`pages`: `key` unique (`about`, `returns`, `shipping`, `contact`), `title_ar`, `title_en`, `body_ar`, `body_en`.

`faqs`: `question_ar`, `question_en`, `answer_ar`, `answer_en`, `sort_order`, `is_active`.

`admin_notifications`: `type` enum `low_stock`, `expiry_30`, `expiry_60`, `expiry_90`, `subject_type`, `subject_id`, `alert_on` date, `title`, `body`, `read_at` nullable. فريد (`type`, `subject_type`, `subject_id`, `alert_on`).

---

## 8. حالات الطلب والمال

تشغيلية: `pending_payment`, `confirmed`, `being_prepared`, `out_for_delivery`, `delivered`, `cancelled`, `return_requested`, `returned`, `refunded`, `expired`, `payment_failed`.

مالية: `unpaid`, `pending`, `paid`, `failed`, `cod_pending`, `cod_collected`, `refund_pending`, `refunded`, `review`.

انتقالات الأدمن المسموحة:

| من | إلى |
|---|---|
| `confirmed` | `being_prepared`, `cancelled` |
| `being_prepared` | `out_for_delivery`, `cancelled` |
| `out_for_delivery` | `delivered` |
| `delivered` | `return_requested` عبر طلب العميل |
| `return_requested` | `returned` أو العودة إلى `delivered` عند الرفض |

الإلغاء مسموح قبل `out_for_delivery`. بعد الموافقة تُرجع الكمية إلى الدفعة إذا كان `expires_on` ما زال صالحًا، ويُحرَّر الكوبون. Paymob المدفوع ينتقل ماله إلى `refund_pending` ثم `refunded` بعد نجاح استدعاء الاسترداد. COD غير المحصّل يعود ماله إلى `unpaid`. COD المحصّل يصبح `refund_pending` ويُعلَّم `refunded` بقرار أدمن يدوي.

COD عند الإنشاء: تشغيل `confirmed` ومال `cod_pending`. التحصيل اليدوي: `PATCH` ينقل المال إلى `cod_collected`.

Paymob عند الإنشاء: تشغيل `pending_payment` ومال `pending` وتخصيص `reserved`. نجاح الويبهوك: `commit` ثم تشغيل `confirmed` ومال `paid`. فشل الويبهوك أو انتهاء المهلة: `release` ثم `payment_failed` أو `expired`.

### 8.1 الحجز الذري

داخل معاملة، وبعد `SELECT ... FOR UPDATE` على دفعات المتغير المرتبة بـ `expires_on` التصاعدي وغير المنتهية:

```sql
UPDATE batches
SET qty_reserved = qty_reserved + :qty
WHERE id = :id
  AND qty_on_hand - qty_reserved >= :qty
```

إذا كان الصف المتأثر صفرًا تُجرَّب الدفعة التالية. إذا بقيت كمية بلا دفعة يُلغى الطلب بـ `stock_unavailable`.

COD يكمل في نفس المعاملة بنقل الكمية من `qty_reserved` إلى خصم `qty_on_hand` وحالة التخصيص `committed`. Paymob يثبّت هذا النقل عند الويبهوك فقط.

الفلاش سيل، في الشريحة 2، داخل نفس المعاملة:

```sql
UPDATE flash_sale_items
SET qty_reserved = qty_reserved + :qty
WHERE id = :id
  AND qty_allocated - qty_sold - qty_reserved >= :qty
```

الأمر المجدول كل دقيقة يحرر الحجوزات التي تجاوزت `reservation_expires_at`. هذا القفل هو فيصل بيع آخر قطعة وكل قطعة. كاش القسم 10 لا يُقرأ داخل هذه المعاملة.

---

## 9. السعر والبحث

ترتيب السطر: سعر المتغير، ثم فلاش سيل ساري، ثم كوبون واحد على البنود المؤهلة، ثم الشحن.

- نسبة الكوبون: `min(أهل_البند * percent_bp / 10000, max_discount_piasters)`.
- المبلغ الثابت لا يتجاوز مجموع البنود المؤهلة.
- الشحن المجاني يصغّر `shipping_fee_piasters`.
- الحد الأدنى يُقاس على `merchandise_subtotal` قبل الكوبون وبعد الفلاش سيل.
- كوبون غير قابل للدمج يُرفض إذا كان أي بند تحت فلاش سيل.
- كوبون ثانٍ على الطلب يُرفض.
- الاستخدام `reserved` أثناء مهلة Paymob، و `consumed` عند التأكيد، و `released` عند الإلغاء أو انتهاء المهلة.

سعر الفلاش سيل: سعر ثابت، أو `base * (10000 - percent_bp) / 10000`. نفاد الكمية مع `revert_price` يرجع السعر الأساسي. مع `show_sold_out` يرفض إضافة البند طوال بقاء العرض. حد العميل يحسب الكميات `reserved` و `committed` لنفس العميل أو نفس موبايل الضيف.

البحث الكامل على المنتجات النشطة فقط: `MATCH ... AGAINST (? IN NATURAL LANGUAGE MODE)` على حقول المنتج، مع `LIKE 'term%'` على أسماء المنتج والبراند المطبّعة. الاقتراح بعد حرفين، على الاسم والبراند فقط، والحد 10.

الفلاتر تُجمع بـ AND. وسوم الغذاء كلها مطلوبة. استبعاد المسبب يخفي المنتج إذا احتوى أي مسبب مختار. اختيار تصنيف أب يضم أبناءه. الأرخص حسب أقل سعر متغير فعال. الأحدث حسب `products.created_at`. الأكثر مبيعًا عدد بنود الطلبات المؤكدة خلال 30 يومًا، ويُقرأ من `catalog:best-selling` في القسم 10 بدل حسابه داخل كل طلب قائمة. `rating` يستخدم `rating_avg` ويبقى صفرًا حتى Phase 2.

حقول `flash` في بطاقة المنتج موجودة من الشريحة 1 وقيمتها `null`. الشريحة 2 تملؤها.

---

## 10. كاش Redis

الكاش مخزن مشترك بين حاويات `app` و `queue` و `scheduler`. الطابور يبقى جدول MySQL. إعادة تشغيل Redis تفرغ المفاتيح، والقراءة التالية تبنيها من MySQL. الكاش ليس مصدر الكمية ولا سعر لحظة الشراء، وحجز المخزون يبقى معاملة القسم 8.1.

المفتاح هو اسم النتيجة داخل Redis. أول طلب لأي زائر، إذا كان المفتاح غائبًا أو منتهيًا، يقرأ MySQL ويحفظ النتيجة. أي طلب لاحق بنفس المفتاح يقرأ Redis. الكاش ليس خاصًا بالزائر الذي ملأه.

### 10.1 المسح والنسخة

مورد بمفتاح واحد يُمسح لحظة كتابته من الأدمن. الطلب التالي يبنيه من القاعدة.

قوائم `GET /products` مفاتيحها بعدد الفلاتر والصفحات، فمسحها بالاسم غير مضمون. مفتاح `catalog:version` عدد صحيح يبدأ من 1. كل قائمة تُحفظ باسم فيه هذا الرقم. الكتابة التي تغيّر الكتالوج تنفّذ `INCR`. القراءة التالية تطلب الرقم الجديد، والمفاتيح القديمة تبقى حتى تنتهي مدتها ولا تُقرأ.

الكتابة التي ترفع النسخة: المنتج، صوره، متغيراته، سعره، تغذيته، شهاداته، ربطه بحساسية أو وسم غذاء، التصنيف، البراند، استيراد المنتجات، وإنشاء فلاش سيل أو تعديله أو إيقافه.

مدة المفتاح شبكة أمان إذا فات المسح. انتهاء المدة يعيد البناء من MySQL.

### 10.2 ما يُخزَّن

| المفتاح | المحتوى | المدة | المسح |
|---|---|---|---|
| `catalog:categories` | شجرة التصنيفات النشطة في مستويين. رد `GET /categories` | 24 ساعة | إنشاء أو تعديل أو حذف تصنيف، مع رفع النسخة |
| `catalog:brands` | البراندات النشطة. رد `GET /brands` | 24 ساعة | إنشاء أو تعديل أو حذف براند، مع رفع النسخة |
| `catalog:allergens` | قاموس المسببات المستخدم في بطاقة المنتج ومسار الأدمن | 24 ساعة | تغيير القاموس |
| `catalog:dietary-tags` | قاموس وسوم الغذاء | 24 ساعة | تغيير القاموس |
| `catalog:product:{id}` | جسم `GET /products/{id}` من غير `available_qty` و `nearest_expiry` وحقل `flash` | 6 ساعات | تعديل المنتج أو صوره أو متغيراته أو سعره أو تغذيته أو شهاداته، مع رفع النسخة |
| `catalog:products:v{version}:{query}` | بطاقات `GET /products` من غير الكميتين ومن غير `flash`. الاستعلام المطبّع جزء من المفتاح | 10 دقائق | رفع النسخة يجعل المفتاح القديم غير مقروء |
| `catalog:qty:{variant_id}` | `available_qty` و `nearest_expiry` للعرض على البطاقة فقط | 15 ثانية | تعديل دفعة أو حركة مخزون من الأدمن. تأكيد الطلب لا يمسحه |
| `catalog:best-selling` | عدد بنود الطلبات المؤكدة خلال 30 يومًا لكل منتج. فرز `best_selling` يقرأه | 15 دقيقة | يزيد عند التأكيد وينقص عند الإلغاء أو الاسترداد. الأمر المجدول يعيد بناء النافذة |
| `search:suggest:{q}` | رد `GET /search/suggestions` | 10 دقائق | رفع نسخة الكتالوج |
| `shipping:governorates` | محافظات نشطة ومعها المناطق النشطة. رد `GET /governorates` | 24 ساعة | تعديل منطقة |
| `shipping:rate:{governorate_id}:{area_id}` | `fee_piasters` و `eta_min_days` و `eta_max_days`. غياب المنطقة يُمثَّل بـ `0` | 24 ساعة | تعديل سعر الشحن |
| `store:public` | حد الشحن المجاني، `cod_enabled`، `paymob_enabled`، `reservation_minutes`، الهاتف، البريد، واتساب | 24 ساعة | `PATCH /admin/settings` |
| `content:page:{key}` | رد `GET /pages/{key}` | 24 ساعة | تعديل الصفحة |
| `content:faqs` | رد `GET /faqs` | 24 ساعة | إنشاء أو تعديل أو حذف سؤال |
| `content:contact` | رد `GET /contact` | 24 ساعة | تعديل الإعدادات |
| `marketing:banners` | رد `GET /banners` للبانرات النشطة داخل نافذتها | 60 ثانية | إنشاء أو تعديل أو حذف بانر |
| `marketing:flash-today` | رد `GET /flash-sales/today`: الاسم، النافذة، `server_now`، سعر العرض، و `remaining_qty` للعرض | 60 ثانية | إنشاء العرض أو تعديله أو إيقافه أو `flash-sales:sync-status` |
| `paymob:auth-token` | رمز `POST /api/auth/tokens` | 50 دقيقة | تنتهي وحدها. فشل الاستدعاء لا يكتب المفتاح |
| `reports:overview:{period}` | رد `GET /admin/reports/overview` حيث `period` هو `today` أو `week` أو `month` | 60 ثانية | تنتهي وحدها |

`q` في مفتاح الاقتراح هو قيمة `GET /search/suggestions?q=` بعد تطبيع القسم 5.2: حذف التشكيل والتطويل، توحيد الألف، تحويل ى إلى ي وة إلى ه، وجعل الإنجليزية صغيرة. `لَوْز` و `لوز` مفتاح واحد. الاقتراح يبدأ بعد حرفين، على اسم المنتج والبراند فقط، والحد 10.

مفتاح القائمة يرتّب المعاملات حتى لا يختلف اسم المفتاح باختلاف ترتيب المصفوفة في الطلب. مثال صفحة الأرخص الثانية في النسخة 42 ومن غير فلاتر:

```text
catalog:products:v42:q=:category=:brand=:tags=:exclude=:min=:max=:sort=cheapest:page=2:per_page=20
```

المعاملات هي `q` المطبّع، `category_id`، `brand_id`، `dietary_tag_ids` مرتبة، `exclude_allergen_ids` مرتبة، `price_min_piasters`، `price_max_piasters`، `sort`، `page`، `per_page`. صفحة 1 وصفحة 2 مفتاحان.

رد القائمة ورد تفاصيل المنتج يدمجان الجسم الثابت مع `catalog:qty:{variant_id}` قبل الإرسال. حقل `flash` يُدمج من `marketing:flash-today`، لا من جسم المنتج المحفوظ لساعات. `remaining_qty` في هذا المفتاح للعرض خلال 60 ثانية.

`POST /cart/shipping-quote` يقرأ `shipping:rate` و `store:public` ثم يحسب الرسوم على مجموع السلة الحالي. جسم عرض الشحن نفسه لا يُحفظ، لأن أصناف السلة تتغير.

حد المعدل في القسم 5.2 يستخدم مخزن Redis نفسه: التسجيل وتسجيل الدخول 5 في الدقيقة لكل IP، إنشاء الطلب 10، الاقتراحات 60، الويبهوك 60. النافذة دقيقة واحدة.

### 10.3 ما يبقى على MySQL

هذه القراءات لا تُحفظ في Redis، وتُنفَّذ على القاعدة في كل طلب:

- السلة: إنشاؤها، `GET /cart`، تعديل البنود، ودمجها عند تسجيل الدخول.
- `POST /orders` وحجز الدفعات. كل كمية، بما فيها الأخيرة، تدخل `DB::transaction` مع `lockForUpdate()` ثم التحديث الشرطي في القسم 8.1. `catalog:qty` لا يخصم مخزونًا.
- كمية الفلاش سيل عند الشراء: التحديث الشرطي على `flash_sale_items` داخل المعاملة نفسها. `remaining_qty` المحفوظ في Redis لا يجيز البيع.
- التحقق من الكوبون وتثبيت استخدامه، وجدول `idempotency_keys`.
- الويبهوك، التتبع، الإلغاء، والاسترجاع.
- `customer/me`، العناوين، وطلبات العميل.
- قوائم الأدمن للطلبات والمنتجات والعملاء وحركات المخزون، وتقارير غير `overview`.
- فاتورة HTML، بوليصة HTML، وملفات التصدير.

---

## 11. المسارات

المسارات بلا قفل في عمود الصلاحية عامة. `customer` تعني `auth:customer`. `admin` تعني `auth:admin` مع الصلاحية المكتوبة.

### 11.1 الشريحة 1 — عام وعميل

| طريقة | مسار | قفل | الوظيفة |
|---|---|---|---|
| GET | `/api/v1/health` | | `{ "data": { "status": "ok" } }` |
| GET | `/api/v1/categories` | | شجرة مستويين للنشط |
| GET | `/api/v1/brands` | | البراندات النشطة |
| GET | `/api/v1/products` | | قائمة بالفلاتر |
| GET | `/api/v1/products/{id}` | | منتج نشط فقط |
| GET | `/api/v1/search/suggestions` | | `q` |
| GET | `/api/v1/governorates` | | محافظات نشطة ومعها المناطق النشطة |
| POST | `/api/v1/cart` | | ينشئ سلة ويرجع `token` |
| GET | `/api/v1/cart` | سلة | |
| POST | `/api/v1/cart/items` | سلة | |
| PATCH | `/api/v1/cart/items/{id}` | سلة | |
| DELETE | `/api/v1/cart/items/{id}` | سلة | |
| POST | `/api/v1/cart/shipping-quote` | سلة | |
| POST | `/api/v1/orders` | سلة + Idempotency | ضيف أو عميل |
| GET | `/api/v1/orders/track` | | `number` و `mobile` |
| POST | `/api/v1/orders/{number}/cancellations` | | ضيف. الجسم فيه `mobile` و `reason` |
| POST | `/api/v1/auth/register` | | |
| POST | `/api/v1/auth/login` | | |
| POST | `/api/v1/auth/google` | | |
| POST | `/api/v1/auth/forgot-password` | | |
| POST | `/api/v1/auth/reset-password` | | `email` و `token` و `password`. بلا `password_confirmation` من العميل |
| GET | `/api/v1/auth/email/verify/{id}/{hash}` | رابط موقّع | 60 دقيقة. بلا رمز دخول |
| POST | `/api/v1/auth/email/resend` | customer | صامت إن غاب البريد أو كان موثّقًا |
| POST | `/api/v1/auth/logout` | customer | يلغي الرمز الحالي |
| GET | `/api/v1/customer/me` | customer | |
| PATCH | `/api/v1/customer/me` | customer | |
| GET | `/api/v1/customer/addresses` | customer | |
| POST | `/api/v1/customer/addresses` | customer | |
| PATCH | `/api/v1/customer/addresses/{id}` | customer | |
| DELETE | `/api/v1/customer/addresses/{id}` | customer | |
| GET | `/api/v1/customer/orders` | customer | |
| GET | `/api/v1/customer/orders/{number}` | customer | |
| POST | `/api/v1/customer/orders/{number}/cancellations` | customer | |
| POST | `/api/v1/customer/orders/{number}/returns` | customer | |
| POST | `/api/v1/payments/paymob/webhook` | HMAC | بلا جلسة |

قائمة المنتجات. الاستعلام: `q`, `category_id`, `brand_id`, `dietary_tag_ids[]`, `exclude_allergen_ids[]`, `price_min_piasters`, `price_max_piasters`, `sort`, `page`, `per_page`.

```json
{
  "data": [
    {
      "id": 15,
      "name": { "ar": "لوز محمص", "en": "Roasted almonds" },
      "brand": { "id": 3, "name": { "ar": "هيلثي", "en": "Healthy" } },
      "category": { "id": 2, "name": { "ar": "مكسرات", "en": "Nuts" } },
      "price_from_piasters": 8500,
      "available_qty": 30,
      "nearest_expiry_date": "2027-02-01",
      "shelf_life_months": null,
      "dietary_tags": [{ "id": 2, "code": "vegan", "name": { "ar": "نباتي", "en": "Vegan" } }],
      "allergens": [{ "id": 1, "code": "nuts", "name": { "ar": "مكسرات", "en": "Nuts" } }],
      "image_url": "http://localhost:8000/storage/products/15/a.webp",
      "flash": null,
      "rating_avg": 0
    }
  ],
  "meta": { "page": 1, "per_page": 20, "total": 1, "last_page": 1 },
  "errors": []
}
```

`GET /products/{id}` يزيد: `description`, `ingredients`, `storage`, `country_of_origin`, `manufacturer`, `food_authority_license`, `certifications`, `nutrition` بكلا العمودين `per_100` و `per_serving`, و `variants[]` فيها `id`, `sku`, `name`, `net_weight_grams`, `price_piasters`, `available_qty`, `images`.

إنشاء سلة: `POST /cart` بجسم فارغ.

```json
{ "data": { "token": "64hex", "items": [], "merchandise_subtotal_piasters": 0, "flash_discount_piasters": 0, "shipping_fee_piasters": null, "amount_remaining_for_free_shipping_piasters": null, "total_piasters": null, "server_now": "2026-11-03T19:49:00+02:00" }, "meta": {}, "errors": [] }
```

العميل يرسل `token` بعد ذلك في `X-Cart-Token`.

بند السلة:

```json
{ "variant_id": 40, "qty": 2 }
```

عرض الشحن:

```json
{ "governorate_id": 1, "area_id": 12 }
```

الرد يملأ `shipping_fee_piasters` و `eta_min_days` و `eta_max_days` و `amount_remaining_for_free_shipping_piasters` و `total_piasters`.

تسجيل عميل. أحد الحقلين `email` أو `mobile` يكفي:

```json
{ "name": "Soha", "email": "soha@gmail.com", "mobile": "01000000000", "password": "secret12" }
```

البريد إن وُجد يجب أن يكون `@gmail.com`. الرد `201` ومعه `data.token` و `data.customer` و `email_verified: false` حتى يُفتح الرابط. إن وُجدت ترويسة سلة تُدمج السلة في الحساب وتُحذف سلة الحساب القديمة إن كانت فارغة، أو تُجمع الكميات لنفس المتغير.

Google:

```json
{ "id_token": "eyJ..." }
```

`google/auth` يتحقق من التوقيع والجمهور `GOOGLE_CLIENT_ID`. الرمز يجب أن يحمل بريدًا و `email_verified: true`. الربط بـ `google_sub` ثم بالبريد، وإلا يُنشأ حساب بلا موبايل. النجاح `200` في الحالين. حساب كلمة مرور غير موثّق يُستولى عليه وتُلغى جلساته. حساب موثّق يحتفظ بكلمة المرور والجلسات. بريد مربوط بـ `google_sub` آخر يرجع `409`. حساب Google العائد لا يستبدل بريدًا مختلفًا مخزّنًا.

طلب ضيف COD:

```json
{
  "payment_method": "cod",
  "customer": { "name": "Soha", "mobile": "01000000000", "email": null },
  "address": {
    "governorate_id": 1,
    "area_id": 12,
    "line": "شارع التسعين",
    "building": "5",
    "floor": "2",
    "apartment": "3"
  },
  "address_id": null
}
```

العميل المسجّل يرسل `address_id` بدل كتلة `address`، أو كتلة جديدة تُحفظ إذا أرسل `save_address: true`.

رد COD `201`:

```json
{
  "data": {
    "number": "HT-20261103-000001",
    "status": "confirmed",
    "payment_status": "cod_pending",
    "payment_method": "cod",
    "total_piasters": 23500,
    "payment": null
  },
  "meta": {},
  "errors": []
}
```

رد Paymob يبقي الطلب `pending_payment` ويضيف:

```json
"payment": { "iframe_url": "https://accept.paymob.com/api/acceptance/iframes/123?payment_token=TOKEN" }
```

التتبع: `GET /orders/track?number=HT-20261103-000001&mobile=01000000000`. الموبايل يجب أن يطابق الطلب. الرد: `number`, `status`, `payment_status`, `tracking_number`, `items` بالأسماء والكميات فقط.

إلغاء:

```json
{ "reason": "غيّرت رأيي" }
```

استرجاع بعد التسليم:

```json
{ "reason": "العبوة مغلقة", "unopened_ack": true }
```

`unopened_ack: false` يرجع `opened_not_returnable`. خارج نافذة `return_window_hours` من `delivered_at` يرجع `return_window_closed`.

### 11.2 الشريحة 1 — أدمن

| طريقة | مسار | صلاحية |
|---|---|---|
| POST | `/api/v1/admin/auth/login` | |
| POST | `/api/v1/admin/auth/logout` | admin |
| GET | `/api/v1/admin/me` | admin |
| GET, POST | `/api/v1/admin/categories` | `catalog.manage` |
| PATCH, DELETE | `/api/v1/admin/categories/{id}` | `catalog.manage` |
| GET, POST | `/api/v1/admin/brands` | `catalog.manage` |
| PATCH, DELETE | `/api/v1/admin/brands/{id}` | `catalog.manage` |
| GET | `/api/v1/admin/allergens` | `catalog.manage` |
| GET | `/api/v1/admin/dietary-tags` | `catalog.manage` |
| GET, POST | `/api/v1/admin/products` | `catalog.manage` |
| GET, PATCH | `/api/v1/admin/products/{id}` | `catalog.manage` |
| POST | `/api/v1/admin/products/{id}/images` | `catalog.manage` |
| PATCH, DELETE | `/api/v1/admin/products/{id}/images/{imageId}` | `catalog.manage` |
| POST | `/api/v1/admin/products/{id}/variants` | `catalog.manage` |
| PATCH | `/api/v1/admin/variants/{id}` | `catalog.manage` |
| GET, POST | `/api/v1/admin/variants/{id}/batches` | `inventory.manage` |
| PATCH | `/api/v1/admin/batches/{id}` | `inventory.manage` |
| POST | `/api/v1/admin/batches/{id}/movements` | `inventory.manage` |
| GET | `/api/v1/admin/stock-movements` | `inventory.manage` |
| GET, POST | `/api/v1/admin/areas` | `settings.manage` |
| PATCH | `/api/v1/admin/areas/{id}` | `settings.manage` |
| GET, POST | `/api/v1/admin/shipping-rates` | `settings.manage` |
| PATCH | `/api/v1/admin/shipping-rates/{id}` | `settings.manage` |
| GET, PATCH | `/api/v1/admin/settings` | `settings.manage` |
| GET | `/api/v1/admin/orders` | `orders.manage` |
| GET | `/api/v1/admin/orders/{number}` | `orders.manage` |
| PATCH | `/api/v1/admin/orders/{number}/status` | `orders.manage` |
| PATCH | `/api/v1/admin/orders/{number}/tracking` | `orders.manage` |
| POST | `/api/v1/admin/orders/{number}/notes` | `orders.manage` |
| POST | `/api/v1/admin/return-requests/{id}/decision` | `orders.manage` |
| PATCH | `/api/v1/admin/orders/{number}/cod-collected` | `payments.view` |
| GET | `/api/v1/admin/orders/{number}/invoice` | `orders.manage` |
| GET | `/api/v1/admin/orders/{number}/waybill` | `orders.manage` |

دخول الأدمن:

```json
{ "email": "admin@healthy-testy.local", "password": "admin123456" }
```

إنشاء منتج. المتغيرات والدفعات الأولى اختيارية في نفس الجسم حتى يقدر الكتالوج يجهز سلعة قابلة للبيع في طلب واحد:

```json
{
  "category_id": 2,
  "brand_id": 3,
  "status": "active",
  "name": { "ar": "لوز محمص", "en": "Roasted almonds" },
  "description": { "ar": "...", "en": "..." },
  "ingredients": { "ar": "لوز، ملح", "en": "Almonds, salt" },
  "storage": { "ar": "مكان جاف", "en": "Dry place" },
  "country_of_origin": { "ar": "مصر", "en": "Egypt" },
  "manufacturer": { "ar": "هيلثي", "en": "Healthy" },
  "food_authority_license": "NFSA-1",
  "expiry_display": "nearest_batch",
  "shelf_life_months": null,
  "allergen_ids": [1],
  "dietary_tag_ids": [2],
  "certifications": [{ "name": { "ar": "عضوي", "en": "Organic" } }],
  "nutrition": {
    "serving_size": 30,
    "serving_unit": "g",
    "per_100": { "calories": 579, "protein": 21, "carbs": 22, "sugar": 4, "fat": 50, "fiber": 12, "sodium": 1 },
    "per_serving": { "calories": 174, "protein": 6, "carbs": 7, "sugar": 1, "fat": 15, "fiber": 4, "sodium": 0 }
  },
  "variants": [
    { "sku": "ALM-250", "name": { "ar": "250 جم", "en": "250 g" }, "net_weight_grams": 250, "price_piasters": 8500, "reorder_qty": 5 }
  ],
  "meta_title": { "ar": "...", "en": "..." },
  "meta_description": { "ar": "...", "en": "..." }
}
```

دفعة:

```json
{ "lot_code": "L2601", "expires_on": "2027-02-01", "qty_on_hand": 40, "unit_cost_piasters": 5000 }
```

حركة يدوية. `damaged` و `adjustment` و `inbound` فقط من هذا المسار. `reserved` و `outbound` و `released` يكتبها مسار الطلب:

```json
{ "type": "damaged", "qty": 2, "note": "كيس ممزق" }
```

قائمة الطلبات. الاستعلام: `status`, `payment_method`, `governorate_id`, `date_from`, `date_to`, `q` على الرقم أو الموبايل.

تغيير الحالة:

```json
{ "status": "being_prepared", "note": "دخل التجهيز" }
```

التتبع:

```json
{ "tracking_number": "LOCAL-1001" }
```

قرار الاسترجاع:

```json
{ "decision": "approved", "note": "العبوة مغلقة" }
```

`invoice` و `waybill` يردان HTML من لقطة الطلب: الأسماء باللغتين، الكميات، أسعار القروش محوّلة للعرض بخانتين، الشحن، الإجمالي، العنوان، ورقم التتبع في البوليصة.

`GET/PATCH /admin/settings` يحوي حقول `store_settings`. الشريحة 1 تستخدم مهلة الحجز، حد الشحن المجاني، ومفتاحي COD و Paymob. حقول واتساب والضريبة تبقى في نفس الجسم وتُعرض للعميل في الشريحة 3.

### 11.3 الشريحة 2 — التسويق

| طريقة | مسار | قفل |
|---|---|---|
| GET | `/api/v1/flash-sales/today` | |
| GET | `/api/v1/banners` | |
| POST | `/api/v1/cart/coupon` | سلة |
| DELETE | `/api/v1/cart/coupon` | سلة |
| GET, POST | `/api/v1/admin/coupons` | `marketing.manage` |
| GET, PATCH | `/api/v1/admin/coupons/{id}` | `marketing.manage` |
| POST | `/api/v1/admin/coupons/{id}/duplicate` | `marketing.manage` |
| GET | `/api/v1/admin/coupons/{id}/report` | `marketing.manage` |
| GET, POST | `/api/v1/admin/flash-sales` | `marketing.manage` |
| GET, PATCH | `/api/v1/admin/flash-sales/{id}` | `marketing.manage` |
| POST | `/api/v1/admin/flash-sales/{id}/stop` | `marketing.manage` |
| GET | `/api/v1/admin/flash-sales/{id}/report` | `marketing.manage` |
| GET, POST | `/api/v1/admin/banners` | `marketing.manage` |
| PATCH, DELETE | `/api/v1/admin/banners/{id}` | `marketing.manage` |

تطبيق كوبون على السلة، قبل الطلب، للتحقق فقط. التثبيت يحدث داخل `POST /orders`:

```json
{ "code": "SEHA20" }
```

جسم الطلب في هذه الشريحة يزيد `coupon_code` الاختياري. غيابه يعني بلا كوبون.

إنشاء كوبون:

```json
{
  "code": "SEHA20",
  "internal_description": "إطلاق",
  "type": "percent",
  "percent_bp": 2000,
  "value_piasters": null,
  "max_discount_piasters": 10000,
  "min_subtotal_piasters": 30000,
  "starts_at": "2026-11-01T00:00:00+02:00",
  "ends_at": "2026-11-30T23:59:00+02:00",
  "usage_limit": 500,
  "usage_limit_per_customer": 1,
  "combinable_with_flash": false,
  "is_active": true,
  "scopes": [{ "mode": "include", "scope_type": "category", "scope_id": 2 }]
}
```

تقرير الكوبون:

```json
{
  "data": {
    "uses": 12,
    "discount_total_piasters": 84000,
    "sales_total_piasters": 640000
  },
  "meta": {},
  "errors": []
}
```

إنشاء فلاش سيل. الأوقات تُرسل بإزاحة القاهرة وتُخزن UTC:

```json
{
  "name": { "ar": "عرض اليوم", "en": "Today deal" },
  "description": { "ar": "...", "en": "..." },
  "starts_at": "2026-11-04T10:00:00+02:00",
  "ends_at": "2026-11-04T22:00:00+02:00",
  "allow_coupons": false,
  "status": "scheduled",
  "items": [
    {
      "variant_id": 40,
      "discount_type": "price",
      "sale_price_piasters": 7000,
      "qty_allocated": 20,
      "max_per_customer": 3,
      "sold_out_behavior": "show_sold_out"
    }
  ]
}
```

الحفظ يرفض `qty_allocated` أكبر من المتاح المخزني. `POST .../stop` يضبط `stopped_at` والحالة `ended`. القراءة التالية للسلة تحسب السعر من غير العرض.

`GET /flash-sales/today` يرجع العروض التي وقت القاهرة داخل نافذتها و `stopped_at` فارغ. كل عنصر فيه `starts_at`, `ends_at`, `server_now`, والمنتجات بسعرها الأصلي وسعر العرض والمتبقي.

تقرير العرض: `qty_sold`, `qty_remaining`, `revenue_piasters` لكل بند وللعرض. بلا عداد زوار.

بطاقة المنتج بعد الشريحة 2 تستبدل `flash: null` بـ:

```json
"flash": {
  "id": 3,
  "name": { "ar": "عرض اليوم", "en": "Today deal" },
  "ends_at": "2026-11-04T20:00:00Z",
  "server_now": "2026-11-04T12:00:00Z",
  "sale_price_piasters": 7000,
  "remaining_qty": 4,
  "sold_out": false
}
```

### 11.4 الشريحة 3 — محتوى وتقارير واستيراد

| طريقة | مسار | قفل |
|---|---|---|
| GET | `/api/v1/pages/{key}` | |
| GET | `/api/v1/faqs` | |
| GET | `/api/v1/contact` | الهاتف والبريد ورقم واتساب ورابط `https://wa.me/{number}` |
| GET, PATCH | `/api/v1/admin/pages/{key}` | `content.manage` |
| GET, POST | `/api/v1/admin/faqs` | `content.manage` |
| PATCH, DELETE | `/api/v1/admin/faqs/{id}` | `content.manage` |
| GET | `/api/v1/admin/notifications` | `inventory.manage` |
| PATCH | `/api/v1/admin/notifications/{id}/read` | `inventory.manage` |
| POST | `/api/v1/admin/stocktakes` | `inventory.manage` |
| POST | `/api/v1/admin/stocktakes/{id}/lines` | `inventory.manage` |
| POST | `/api/v1/admin/stocktakes/{id}/post` | `inventory.manage` |
| GET | `/api/v1/admin/reports/overview` | `reports.view` |
| GET | `/api/v1/admin/reports/sales` | `reports.view` |
| GET | `/api/v1/admin/reports/expiry` | `reports.view` |
| GET | `/api/v1/admin/reports/shipping-returns` | `reports.view` |
| GET | `/api/v1/admin/reports/sales/export` | `reports.view` |
| POST | `/api/v1/admin/products/import` | `catalog.manage` |
| GET | `/api/v1/admin/products/export` | `catalog.manage` |
| GET | `/api/v1/admin/customers` | `orders.manage` |
| GET | `/api/v1/admin/customers/{id}` | `orders.manage` |

`overview` استعلام `period=today|week|month`. الرد: `sales_piasters`, `order_count`, `average_order_piasters`, `needs_action` (جديدة، معلقة الدفع، متأخرة عن `eta_max_days`)، `low_stock` أول 20، `expiring` أول 20 خلال 30 يومًا، `top_products` خمسة.

الطلب المحسوب: الحالات من `confirmed` حتى `delivered` و `return_requested`. يخرج `cancelled` و `payment_failed` و `expired`. المستردَد يُخصم في تاريخ الاسترداد. الربح = صافي البضاعة بعد الخصم − مجموع `qty * unit_cost_piasters` من التخصيصات `committed`. الشحن بند مستقل.

`export` استعلام `format=xlsx|pdf`.

استيراد `multipart` بالحقل `file`. صف تالف لا يمنع صفًا صالحًا. الرد:

```json
{
  "data": {
    "accepted": 10,
    "rejected": [
      { "row": 4, "code": "validation_error", "message": { "ar": "SKU مكرر", "en": "Duplicate SKU" } }
    ]
  },
  "meta": {},
  "errors": []
}
```

أعمدة الملف: أسماء وأوصاف ومكونات باللغتين، `sku`, `price_piasters`, `category_slug`, `brand_slug`, أكواد الحساسية والوسوم مفصولة بفاصلة، وأرقام التغذية لكل 100 جم وللحصة.

عميل الأدمن: الاسم، الموبايل، البريد، وعدد الطلبات وإجماليها. تفاصيله تضم عناوينه وأرقام طلباته.

---

## 12. تكامل Paymob

المسار القديم على `PAYMOB_BASE_URL`. المبلغ `amount_cents` ويساوي قروش النظام. العملة `EGP`.

الاستدعاءات الثلاثة تحدث بعد حفظ الطلب وحجز المخزون، خارج قفل الصفوف. فشل HTTP يحرر الحجز وينقل الطلب إلى `payment_failed`.

1. `POST /api/auth/tokens` بالجسم `{ "api_key": "..." }`. الرمز يُحفظ في Redis بالمفتاح `paymob:auth-token` لمدة 50 دقيقة، كما في القسم 10.
2. `POST /api/ecommerce/orders` بترويسة `Authorization: Bearer {token}` وجسم فيه `auth_token`, `delivery_needed: false`, `amount_cents`, `currency`, `merchant_order_id` = رقم طلبنا، و `items` من لقطة البنود (`name`, `amount_cents`, `quantity`). الرد `id` يُحفظ في `payments.paymob_order_id`.
3. `POST /api/acceptance/payment_keys` بجسم:

```json
{
  "auth_token": "...",
  "amount_cents": 23500,
  "expiration": 900,
  "order_id": 77821,
  "billing_data": {
    "first_name": "Soha",
    "last_name": "Customer",
    "email": "soha@example.com",
    "phone_number": "+201000000000",
    "street": "شارع التسعين",
    "building": "5",
    "floor": "2",
    "apartment": "3",
    "city": "القاهرة",
    "state": "القاهرة",
    "country": "EG",
    "postal_code": "NA",
    "shipping_method": "NA"
  },
  "currency": "EGP",
  "integration_id": 123456,
  "lock_order_when_paid": true
}
```

`expiration` = `reservation_minutes * 60`. رابط الرد:

```text
{PAYMOB_BASE_URL}/api/acceptance/iframes/{PAYMOB_IFRAME_ID}?payment_token={token}
```

عنوان الويبهوك يُسجَّل في لوحة Paymob، وهو:

```text
{APP_URL}/api/v1/payments/paymob/webhook
```

جسم المعالجة `TRANSACTION` يحتوي `obj`. التحقق HMAC-SHA512 بالمفتاح `PAYMOB_HMAC_SECRET` على النص المتصل بقيم هذه المفاتيح بهذا الترتيب، والقيم المنطقية `true` و `false` بحروف صغيرة:

```text
amount_cents, created_at, currency, error_occured, has_parent_transaction,
obj.id, integration_id, is_3d_secure, is_auth, is_capture, is_refunded,
is_standalone_payment, is_voided, order.id, owner, pending,
source_data.pan, source_data.sub_type, source_data.type, success
```

المقارنة بـ `hash_equals` مع معامل `hmac` في الاستعلام. فشل التحقق يرجع 401 ولا يغيّر الطلب.

بعد تحقق سليم:

| شرط الرد | الأثر |
|---|---|
| `paymob_transaction_id` موجود والطلب مؤكد | 200 بلا أثر ثانٍ |
| `success = true` و `pending = false` والمبلغ والعملة يطابقان اللقطة | `commit` المخزون والعرض والكوبون، ثم `confirmed` / `paid` |
| `success = false` | `release` ثم `payment_failed` / `failed` |
| `pending = true` | يبقى الحجز |
| المبلغ أو العملة لا يطابق | المال `review`، تحرير الحجز، الطلب لا يُؤكد |

قاعدة البيانات إذا كانت غير متاحة ترجع 500 حتى يعيد Paymob الإرسال.

الاسترداد بعد موافقة الأدمن: `POST /api/acceptance/void_refund/refund` بجسم `auth_token`, `transaction_id`, `amount_cents`. نجاحه ينقل المال إلى `refunded`. فشله يبقي `refund_pending` ويخزن الجسم في `raw_callback`.

إعادة توجيه متصفح العميل بعد الدفع ليست مصدر الحالة. لا مسار API يقرأ نتيجتها.

---

## 13. الأوامر المجدولة

| الأمر | التكرار | الشريحة | الأثر |
|---|---|---|---|
| `reservations:release` | كل دقيقة | 1 | يحرر تخصيصات الطلبات المتجاوزة للمهلة إذا كانت `pending_payment` |
| `flash-sales:sync-status` | كل دقيقة | 2 | ينقل `scheduled` إلى `active` ثم إلى `ended` حسب القاهرة و `stopped_at`. القراءة لا تنتظر هذا الأمر لتحسب السعر. يمسح `marketing:flash-today` |
| `catalog:rebuild-best-selling` | كل 15 دقيقة | 1 | يعيد بناء `catalog:best-selling` من بنود 30 يومًا حتى يخرج ما جاوز النافذة |
| `inventory:expire-batches` | يوميًا 00:10 القاهرة | 3 | دفعة منتهية ومتبقيها أكبر من صفر: حركة `expired` ثم `qty_on_hand = 0` إذا كان `qty_reserved = 0` |
| `inventory:alerts` | يوميًا 08:00 القاهرة | 3 | إشعارات 30 و 60 و 90 يومًا ونقص ما دون `reorder_qty`، وبريد للأدمن إذا كان SMTP مضبوطًا |
| `products:import` | عند رفع الملف | 3 | Job على طابور القاعدة. بعد الصفوف المقبولة يرفع `catalog:version` ويمسح مفاتيح المنتجات المتأثرة |

نسخ القاعدة اليومي أمر تشغيل على الحجم `mysql_data`، وليس مسارًا في التطبيق. يُنفَّذ مع تسليم الشريحة 3 بأمر `mysqldump` من حاوية `mysql` إلى ملف خارج الصورة.

---

## 14. الاختبارات

Pest على حاوية `app`، وقاعدة اختبار منفصلة `healthy_testy_test` في نفس خادم MySQL. كل بند قبول في الـ PRD له اختبار ميزة:

الشريحة 1: منتج بلغتين ومتغيرين ودُفعتين؛ فلتر وسم واستبعاد حساسية؛ بحث عربي وإنجليزي بعد التطبيع؛ أقرب صلاحية هي الأقدم المتاحة؛ سلة زائر تبقى ثم تندمج عند الدخول؛ COD يخصم من الدفعة الأقدم؛ طلبان متزامنان على آخر كمية ينجح أحدهما؛ ويبهوك مكرر لا يخصم مرتين؛ ويبهوك بمبلغ مختلف يضع `review`؛ إلغاء قبل الشحن يرجع الكمية؛ استرجاع منتج مفتوح يُرفض؛ انتقال حالة ممنوع يرجع 409. الكاش: القراءة الثانية للتصنيفات من Redis؛ تعديل تصنيف يظهر في القراءة التالية؛ صفحتا قائمة مفتاحان مختلفان؛ تعديل السعر لا يُرجع السعر القديم.

الشريحة 2: كوبون تحت الحد الأدنى يُرفض وفوقه يُقبل؛ الاستخدام يُحسب عند التأكيد ويُرجع عند الإلغاء؛ كوبون ثانٍ يُرفض؛ آخر كمية فلاش سيل لا تُباع لطلبين؛ الإيقاف اليدوي يغيّر سعر قراءة السلة التالية؛ التقرير يطابق لقطات الطلب.

الشريحة 3: استيراد صف صالح وصف تالف؛ overview يعرض نافذة 30 يومًا؛ صفحة FAQ باللغتين؛ تصدير Excel يُنشئ ملفًا غير فارغ.

اختبار HMAC يستخدم المثال الرسمي من وثائق Paymob لقيمة معروفة، ثم حالة توقيع خاطئ.

---

## 15. ترتيب البناء

**الشريحة 1.** Docker و PHP و MySQL و Redis و phpMyAdmin، ثم Identity للأدمن والعميل، ثم المحافظات، ثم الكتالوج والقواميس مع كاش القسم 10، ثم الدفعات، ثم قراءة البحث، ثم معدلات الشحن، ثم السلة، ثم طلب COD، ثم Paymob والويبهوك، ثم دمج السلة، ثم الإلغاء والاسترجاع والفاتورة HTML.

**الشريحة 2.** الكوبون على طلب مؤكد، ثم الفلاش سيل مع التحديث الذري وكاش `marketing:flash-today`، ثم البانر، ثم تقريري الكوبون والعرض.

**الشريحة 3.** الصفحات و FAQ وبيانات التواصل مع مفاتيح `content:`*، ثم تنبيهات الصلاحية والجرد، ثم overview والتقارير والتصدير، ثم استيراد المنتجات مع رفع `catalog:version`.

كل شريحة تُدمج بعد اخضرار اختبارات قسم 14 الخاصة بها.
