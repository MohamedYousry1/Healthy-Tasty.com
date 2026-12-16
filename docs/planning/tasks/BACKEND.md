# Backend — أساس التطبيق

مهام مشتركة قبل مسارات الشرائح. المرجع: أقسام TRD 2 و 3 و 4 و 5 و 10. كل شريحة تُكمل فوق هذا الأساس ولا تعيد تعريف الغلاف أو الحراس أو وحدة المال.

## 1. التشغيل

- [x] `docker-compose` بالخدمات: `app` من `php:8.4-cli` على المنفذ 8000، `queue` بأمر `queue:work --sleep=1 --tries=3 --timeout=120`، `scheduler` بأمر `schedule:work`، `mysql:8.4` على 3306، `redis:7-alpine` على 6379 بلا حجم، `phpmyadmin:5` على 8081.
- [x] امتدادات الصورة: `pdo_mysql`, `mbstring`, `gd`, `zip`, `bcmath`, `opcache`, `intl`, `redis`.
- [x] `docker/mysql/my.cnf` يضبط `utf8mb4_unicode_ci` و `ngram_token_size = 2` و `innodb_ft_min_token_size = 2` قبل أول migration.
- [x] حجم Docker باسم `mysql_data`.
- [x] `scripts/artisan.ps1` و `scripts/composer.ps1` يمرران الوسائط إلى الحاوية.
- [x] أوامر اليوم من قسم 2.2: compose، install، key، migrate --seed، storage:link، test.
- [x] `.env` وفق قسم 2.3. منطقة تقييم الكوبون والفلاش سيل في `config/store.php` باسم `Africa/Cairo`. أعمدة الوقت UTC.

## 2. الباكدجات

تُطلب بإصدارات تدعم Laravel 13:

- [x] الشريحة 1: `laravel/framework ^13.0`, `laravel/sanctum`, `spatie/laravel-permission`, `google/auth`.
- [x] الشريحة 3: `maatwebsite/excel`, `barryvdh/laravel-dompdf`.
- [x] تطوير: `laravel/pint` في `require-dev`.
- [ ] تطوير: `pestphp/pest` و `pest-plugin-laravel`. غير مثبتين. الاختبارات الحالية PHPUnit.
- [x] بلا `predis`، وبلا جدول `cache`، وبلا Sanctum cookies، وبلا Scout، وبلا باكدج وحدات، وبلا وسيط Paymob. عميل HTTP المدمج يستدعي Paymob. الطابور `database`.

## 3. الوحدات

- [x] `app/Modules` للوحدات: Identity, Catalog, Inventory, Shipping, Cart, Marketing, Orders, Payments, Content, Reporting.
- [ ] داخل كل وحدة: Actions, Models, Http/Controllers/Public, Http/Controllers/Admin, Http/Requests, Http/Resources, Routes/api.php, Database/Migrations, Providers, Services/{Module}Gateway.php. الموجود: مسارات ونماذج وخدمات. Actions في Orders و Payments. لا مجلد `Http/Requests` ولا `Http/Resources` ولا `Providers` لكل وحدة. Identity و Cart و Content بلا بوابة باسم الوحدة.
- [x] `routes/api.php` يحمّل مسارات الوحدات تحت `/api/v1`.
- [x] النماذج والـ Actions ليست واجهة عامة. النداء عبر الحدود يقتصر على بوابات قسم 4.1 أثناء معاملة الطلب.
- [x] التقارير تقرأ عبر استعلاماتها ولا تكتب في جداول التشغيل.

مشترك في `app/Shared`:

- [x] `Http/ApiResponse.php` الغلاف `data` / `meta` / `errors`.
- [x] `Locale/ArabicNormalizer.php` و `Locale/BilingualData.php`.
- [x] `Money/Piasters.php`. كل مبلغ `bigint` بالقروش. 150.00 EGP = `15000`.
- [x] `Idempotency/IdempotencyStore.php` لجدول `idempotency_keys`.

## 4. الدخول

- [x] حارس `customer` على نموذج `Customer`، وحارس `admin` على نموذج `Admin`.
- [x] Sanctum على النموذجين. قدرة الرمز `customer` أو `admin`.
- [x] وسيط `auth:customer` أو `auth:admin` ثم `permission:{name}` على الأدمن فقط.
- [x] Seeder ينشئ الصلاحيات الثمانية، ودور `admin` بكلها، وأدمن من `ADMIN_EMAIL` و `ADMIN_PASSWORD`.
- [x] لا أدوار جزئية في هذا الإصدار. الأسماء ثابتة حتى تُسند لاحقًا من غير تغيير العقد.

## 5. عقد HTTP المشترك

- [x] JSON تحت `/api/v1`. الاستثناءات: فاتورة وبوليصة `text/html` في الشريحة 1، و PDF `application/pdf` في الشريحة 3.
- [x] نجاح عنصر: `meta` كائن فارغ. نجاح قائمة: `page`, `per_page` الافتراضي 20 والحد 100, `total`, `last_page`.
- [x] الأخطاء: 401 `unauthenticated`, 403 `forbidden`, 404 `not_found`, 409 تعارض, 422 `validation_error` أو قاعدة عمل, 429 `rate_limited`.
- [x] رموز العمل: `stock_unavailable`, `reservation_expired`, `coupon_invalid`, `coupon_minimum`, `coupon_limit`, `coupon_not_combinable`, `flash_limit`, `payment_amount_mismatch`, `idempotency_conflict`, `invalid_status_transition`, `return_window_closed`, `opened_not_returnable`.
- [x] الترويسات: `Authorization: Bearer`, `X-Cart-Token`, `Idempotency-Key`.
- [x] CORS من `CORS_ALLOWED_ORIGINS` ويسمح بهذه الترويسات مع `Content-Type`.
- [x] الحقول الثنائية في الطلب والرد `{ "ar": "", "en": "" }`. الحفظ يرفض غياب أي لغة في الإلزامي، ويبني `*_norm` قبل الكتابة.
- [x] الموبايل المصري `01` ثم 9 أرقام، ويُخزن 11 رقمًا. Paymob يستقبل `+20` من غير الصفر الأول.
- [x] الردود الزمنية ISO-8601. نافذة العرض بإزاحة القاهرة. باقي الحقول UTC مع `Z`.
- [x] الصور `multipart` بحد 5MB وأنواع jpeg و png و webp على القرص `public` تحت `products/{product_id}/`. الرد `url` مطلق من `APP_URL`.
- [x] حد المعدل في Redis: الدخول والتسجيل 5 لكل IP في الدقيقة، إنشاء الطلب 10، الاقتراحات 60، الويبهوك 60.

## 6. الكاش

- [x] `CACHE_STORE=redis` و `REDIS_CLIENT=phpredis`. الكاش مشترك بين `app` و `queue` و `scheduler`.
- [x] إعادة تشغيل Redis تفرغ المفاتيح والقراءة التالية تبنيها من MySQL.
- [x] الكاش ليس مصدر كمية البيع ولا سعر لحظة الشراء.
- [x] `catalog:version` يبدأ من 1 ويزيد عند كتابة الكتالوج المذكورة في 10.1. قوائم المنتجات تُحفظ باسم فيه رقم النسخة.
- [x] ما يبقى على MySQL مذكور في 10.3 ولا يُضاف إلى Redis لاحقًا لتسريع القراءة.

## 7. الاختبار

- [ ] Pest على حاوية `app`، وقاعدة `healthy_testy_test` على نفس خادم MySQL. البند ما زال مفتوحًا لأن Pest غير مثبت.
- [x] قبول الشرائح 1 و 2 و 3، وسلوك Google وتوثيق البريد، مغطى بـ PHPUnit في `tests/Feature/Phase1AcceptanceTest.php` و `Phase2AcceptanceTest.php` و `Phase3AcceptanceTest.php` و `GoogleSignInTest.php`، مع `AllEndpointsSmokeTest.php`.
- [x] اختبار HMAC يستخدم المثال الرسمي من وثائق Paymob لقيمة معروفة، ثم حالة توقيع خاطئ.

العقد الذي يستهلكه العميل والأدمن: `docs/api/`.
