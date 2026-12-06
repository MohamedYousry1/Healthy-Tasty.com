# Health Testy — System Design and Architecture

هذه الوثيقة تصف النظام كما هو مبني في المستودع وقت كتابتها. كل ادعاء تقني مربوط بملف أو صنف أو مسار موجود. ما لم يُتحقق منه مكتوب صراحة `Unknown / Not verified`. التوصيات منفصلة عن السلوك المنفَّذ.

This document describes the system as it exists in the repository at the time of writing. Technical claims point at a real file, class, or route. Anything that could not be verified is marked `Unknown / Not verified`. Recommendations are kept separate from implemented behavior.

Verified stack from `composer.json` and `composer.lock`:

| Piece | Evidence |
|---|---|
| Language | PHP `^8.3` (`composer.json`). Docker image is `php:8.4-cli` (`docker/php/Dockerfile`). |
| Framework | Laravel `v13.40.0` (`laravel/framework` in `composer.lock`). |
| API auth | Laravel Sanctum `v4.3.3`. |
| Admin permissions | `spatie/laravel-permission` `8.4.0`. |
| Spreadsheets | `maatwebsite/excel` `3.1.70`. |
| PDF | `barryvdh/laravel-dompdf` `v3.1.2`. |
| Google ID tokens | `google/auth` `v1.55.3`. |
| Database declared | MySQL 8.4 in `docker-compose.yml`. `DB_CONNECTION=mysql` in `.env.example`. |
| Cache declared | Redis 7 (`CACHE_STORE=redis` in `.env.example`). |
| Queue declared | Database driver (`QUEUE_CONNECTION=database` in `.env.example`). Tables `jobs`, `job_batches`, `failed_jobs`. |

No application source file was changed to produce this document.

---

## 1. Project Overview

### العربية

Health Testy متجر إلكتروني للأغذية الصحية، مبني كواجهة برمجة تطبيقات (HTTP API) على Laravel. الاسم في الإعدادات هو `Healthy Testy`، والعملة المعلنة `EGP`، والمنطقة الزمنية التجارية `Africa/Cairo` في `config/store.php`.

المشكلة التي يحلها الكود: بيع منتجات غذائية لها دفعات وصلاحية، مع سلة، وشحن داخل محافظات مصر، ودفع عند الاستلام (COD) أو بطاقة عبر Paymob، ثم تشغيل الطلب من لوحة أدمن (كتالوج، مخزون، شحن، تسويق، محتوى، تقارير).

المستخدمون الفعليون في الكود ثلاثة أطراف:

- الزائر: يتصفح الكتالوج ويملك سلة برمز `X-Cart-Token`، ويمكنه إنشاء طلب بدون حساب.
- العميل: سجل `customers`، يدخل برمز Sanctum قدرته `customer`.
- الأدمن: سجل `admins`، يدخل برمز قدرته `admin`، وكل مسار إداري يطلب صلاحية Spatie محددة.

لا توجد شاشات متجر داخل المستودع. `routes/web.php` يعرض صفحة Laravel الترحيبية فقط، و`resources/` يحتوي `welcome.blade.php`. مجموعات Postman في `postman/collections/` هي عميل موثّق للـ API. وثيقة التخطيط `docs/planning/phases/phase-4.md` تصف واجهة عميل مستقبلية تستهلك نفس العقد ولا تضيف مسارات. هذه الواجهة غير موجودة في كود التطبيق.

ما هو داخل النظام الآن (من المسارات والكود، لا من الخطة وحدها):

- هوية العميل والأدمن، بما فيها Google ID token واستعادة كلمة المرور بالبريد.
- كتالوج ثنائي اللغة: تصنيفات بمستويين، براندات، مسببات حساسية، وسوم غذائية، منتجات، متغيرات، صور، تغذية، شهادات.
- مخزون بالدفعات، حركات، جرد، تنبيهات صلاحية ونقص.
- شحن يدوي بالمحافظة والمنطقة، وعرض سعر.
- سلة ضيف لمدة 30 يومًا من آخر لمس، ودمجها عند الدخول.
- طلب ضيف أو عميل، كوبون واحد، فلاش سيل، بانرات.
- إلغاء، استرجاع، فاتورة HTML، بوليصة HTML، تحصيل COD.
- صفحات `about|returns|shipping|contact`، أسئلة شائعة، إعدادات المتجر.
- تقارير تشغيل وتصدير مبيعات `xlsx` أو `pdf`.
- استيراد منتجات عبر طابور.

ما هو خارج الكود المنفَّذ، ويظهر كمؤجَّل في وثائق التخطيط (`docs/specs/README.md` و`docs/planning/phases/phase-3.md` و`phase-4.md`) ولم يُعثر له على جداول أو مسارات:

- مراجعات المنتجات. العمود `products.rating_avg` موجود وقيمته الافتراضية `0`، ولا يوجد جدول تقييمات.
- أدوار موظفين متعددة. الدور المزروع الوحيد هو `admin` بكل الصلاحيات (`database/seeders/DatabaseSeeder.php`).
- ربط شركة شحن. التتبع حقل نصي `orders.tracking_number` يكتبه الأدمن.
- WhatsApp Business API. التواصل رقم في `store_settings.whatsapp` ويُبنى منه رابط `wa.me` داخل المحتوى.
- ولاء، قائمة أمنيات، اشتراك، سلة متروكة، مقالات، أوامر شراء وموردون.
- واجهة المتجر نفسها.

`README.md` في جذر المستودع يحتوي علامات تعارض Git (`<<<<<<< HEAD`) بين قالب Laravel وعنوان `# Healthy-Tasty.com`. هذا الملف ليس مصدرًا موثوقًا لوصف المنتج.

### English

Health Testy is a healthy-food store implemented as an HTTP API on Laravel. Configuration names the app `Healthy Testy`, declares currency `EGP`, and sets the business timezone to `Africa/Cairo` in `config/store.php`.

The code sells food products that are stocked in dated batches, with a cart, Egypt governorate shipping, cash on delivery or a Paymob card payment, and an admin surface for catalog, inventory, shipping, marketing, content, and reports.

The code has three actors:

- A guest browses the catalog, owns a cart identified by `X-Cart-Token`, and can place an order without an account.
- A customer is a `customers` row and authenticates with a Sanctum token whose ability is `customer`.
- An admin is an `admins` row, authenticates with ability `admin`, and each admin route also requires one Spatie permission.

There is no storefront in this repository. `routes/web.php` returns the Laravel welcome view, and `resources/` contains `welcome.blade.php`. The Postman collections under `postman/collections/` are a documented API client. `docs/planning/phases/phase-4.md` describes a future customer UI that consumes the existing contract and adds no routes. That UI is not present in the application code.

Implemented scope, taken from routes and code:

- Customer and admin identity, including a Google ID token and email password reset.
- A bilingual catalog: two-level categories, brands, allergens, dietary tags, products, variants, images, nutrition, and certifications.
- Batch inventory, stock movements, stocktakes, expiry alerts, and low-stock alerts.
- Manual governorate and area shipping with a quote.
- A guest cart that lives 30 days from the last touch, merged on login.
- Guest or customer checkout, one coupon, flash sales, and banners.
- Cancellation, returns, an HTML invoice, an HTML waybill, and COD collection.
- Pages `about|returns|shipping|contact`, FAQs, and store settings.
- Operational reports and a sales export as `xlsx` or `pdf`.
- A queued product import.

Planning documents (`docs/specs/README.md`, `docs/planning/phases/phase-3.md`, `phase-4.md`) defer the following, and the application has no tables or routes for them:

- Product reviews. `products.rating_avg` exists and defaults to `0`. There is no reviews table.
- Multiple staff roles. The seeder creates one role, `admin`, with every permission (`database/seeders/DatabaseSeeder.php`).
- A courier integration. Tracking is the text column `orders.tracking_number`, written by an admin.
- The WhatsApp Business API. Contact is `store_settings.whatsapp`, and content builds a `wa.me` link from it.
- Loyalty, wishlists, subscriptions, abandoned carts, articles, purchase orders, and suppliers.
- The storefront UI itself.

The root `README.md` still contains Git conflict markers (`<<<<<<< HEAD`) between the Laravel skeleton and the heading `# Healthy-Tasty.com`. That file is not a reliable product description.

---

## 2. Main Actors and User Journeys

### العربية

**الزائر.** يقرأ `GET /api/v1/categories` و`/brands` و`/products` و`/products/{id}` و`/search/suggestions` و`/governorates` و`/flash-sales/today` و`/banners` و`/pages/{key}` و`/faqs` و`/contact` و`GET /api/v1/health`. ينشئ سلة `POST /api/v1/cart` ويحفظ الترويسة `X-Cart-Token`. يضيف بنودًا، يعاين كوبونًا، يطلب عرض شحن، ثم `POST /api/v1/orders`. يتتبع بـ `GET /api/v1/orders/track` (رقم الطلب والموبايل). يلغي كضيف بـ `POST /api/v1/orders/{number}/cancellations` إذا كانت الحالة `confirmed` أو `being_prepared` والموبايل يطابق.

**العميل.** يسجل أو يدخل عبر `AuthService` (`app/Modules/Identity/Services/AuthService.php`). الرمز يُنشأ بـ `createToken('customer', ['customer'])`. بعد الدخول تُدمج سلة الضيف إن وُجدت الترويسة (`CartService::merge`). يدير الملف والعناوين تحت `/api/v1/customer/`*. يرى طلباته ويلغيها ويطلب استرجاعًا بعد `delivered` إذا أقر أن العبوة غير مفتوحة وداخل `return_window_hours`.

**الأدمن.** `POST /api/v1/admin/auth/login` يعيد رمزًا بقدرة `admin`. الصلاحيات الثمانية المزروعة: `catalog.manage`, `inventory.manage`, `orders.manage`, `marketing.manage`, `content.manage`, `reports.view`, `payments.view`, `settings.manage`. مسار بدون الصلاحية المطابقة يرجع 403 من middleware Spatie.

**Paymob.** نظام خارجي. يستدعي `POST /api/v1/payments/paymob/webhook`. ليس مستخدمًا بشريًا.

**البريد.** Laravel Mail يرسل رابط/رمز استعادة كلمة المرور (`CustomerResetPassword`) وتنبيهات المخزون (`AdminAlertMail`) عندما يكون المرسِل `smtp`. في Docker المحلي الملتقط هو Mailpit. لا يوجد WhatsApp API.

**المجدول.** أوامر Artisan في `routes/console.php`، وتشغّلها خدمة `scheduler` في Docker إن كانت تعمل.

رحلة الشراء من البداية للنهاية:

1. الزائر يتصفح المنتجات النشطة (`status = active`) مع الكمية المتاحة المحسوبة من الدفعات غير المنتهية.
2. `POST /cart` ينشئ `carts.token` عشوائيًا (64 خانة hex) و`expires_at = now + 30 days`.
3. إضافة بند تستدعي `CatalogGateway::variantSnapshot` ثم `MarketingGateway::assertCanAdd`. لا يُحجز مخزون في السلة.
4. عند التسجيل أو الدخول، `CartService::merge` يضم بنود الضيف إلى سلة العميل أو ينسب سلة الضيف للعميل.
5. عرض الشحن يحسب رسوم المحافظة/المنطقة وحد الشحن المجاني.
6. `POST /orders` مع `Idempotency-Key` و`X-Cart-Token`. COD يؤكد فورًا ويخصم المخزون. Paymob يترك الحجز ويُرجع رابط iframe.
7. ويبهوك Paymob الناجح يثبت الحجز. الفشل أو انتهاء `reservation_expires_at` يحرر الحجز ويضع الحالة `payment_failed`.
8. الأدمن ينقل `confirmed → being_prepared → out_for_delivery → delivered`، ويكتب رقم التتبع، ويحصّل COD.
9. العميل قد يلغي قبل الخروج للتوصيل، أو يطلب استرجاعًا بعد التسليم. الأدمن يوافق (`returned` ويعيد الكمية للدفعات) أو يرفض (يعود الطلب إلى `delivered`).

### English

**Guest.** Reads `GET /api/v1/categories`, `/brands`, `/products`, `/products/{id}`, `/search/suggestions`, `/governorates`, `/flash-sales/today`, `/banners`, `/pages/{key}`, `/faqs`, `/contact`, and `GET /api/v1/health`. Creates a cart with `POST /api/v1/cart` and keeps the `X-Cart-Token` header. Adds lines, previews a coupon, quotes shipping, then calls `POST /api/v1/orders`. Tracks with `GET /api/v1/orders/track` (order number and mobile). Cancels as a guest with `POST /api/v1/orders/{number}/cancellations` when the status is `confirmed` or `being_prepared` and the mobile matches.

**Customer.** Registers or logs in through `AuthService` (`app/Modules/Identity/Services/AuthService.php`). The token is `createToken('customer', ['customer'])`. Login merges a guest cart when the header is present (`CartService::merge`). Profile and addresses live under `/api/v1/customer/`*. The customer lists orders, cancels them, and requests a return after `delivered` when they acknowledge an unopened pack and the order is inside `return_window_hours`.

**Admin.** `POST /api/v1/admin/auth/login` returns a token with ability `admin`. The eight seeded permissions are `catalog.manage`, `inventory.manage`, `orders.manage`, `marketing.manage`, `content.manage`, `reports.view`, `payments.view`, and `settings.manage`. A route whose permission does not match returns 403 from the Spatie middleware.

**Paymob.** An external system. It calls `POST /api/v1/payments/paymob/webhook`. It is not a human user.

**Mail.** Laravel Mail sends the password-reset message (`CustomerResetPassword`) and inventory alerts (`AdminAlertMail`) when the mailer is `smtp`. Local Docker captures mail in Mailpit. There is no WhatsApp API.

**Scheduler.** Artisan commands in `routes/console.php` run when the Docker `scheduler` service is up.

Purchase journey:

1. The guest browses products with `status = active`. Available quantity is derived from unexpired batches.
2. `POST /cart` creates a random `carts.token` (64 hex characters) and `expires_at = now + 30 days`.
3. Adding a line calls `CatalogGateway::variantSnapshot` and `MarketingGateway::assertCanAdd`. The cart does not reserve stock.
4. On register or login, `CartService::merge` copies guest lines onto the customer cart, or attaches the guest cart to the customer.
5. The shipping quote resolves the governorate or area fee and the free-shipping threshold.
6. `POST /orders` requires `Idempotency-Key` and `X-Cart-Token`. COD confirms immediately and commits stock. Paymob keeps the reservation and returns an iframe URL.
7. A successful Paymob webhook commits the reservation. Failure, or passage of `reservation_expires_at`, releases it and sets `payment_failed`.
8. An admin moves `confirmed → being_prepared → out_for_delivery → delivered`, writes a tracking number, and collects COD.
9. The customer may cancel before the order is out for delivery, or request a return after delivery. The admin approves (`returned`, stock goes back to the batches) or rejects (the order returns to `delivered`).

---

## 3. System Design Fundamentals

### العربية

**Modular monolith (تطبيق واحد مكوّن من وحدات).** المعنى: عملية PHP واحدة، وقاعدة واحدة، وحدود داخلية بين المجلدات. السبب هنا: كل وحدة تجارة تملك مساراتها ونماذجها، والطلب يقدر يستدعي بوابات الوحدات الأخرى داخل معاملة واحدة. المكان: `app/Modules/{Identity,Catalog,Inventory,Shipping,Cart,Orders,Payments,Content,Marketing,Reporting}`. `routes/api.php` يحمّل ملف مسارات كل وحدة. المثال: `PlaceOrder` يستدعي `CatalogGateway` و`InventoryGateway` و`ShippingGateway` و`MarketingGateway` و`PaymobClient` دون HTTP داخلي.

**API contract بغلاف ثابت.** المعنى: كل رد JSON له `data` و`meta` و`errors`. السبب: العميل والأدمن وPostman يقرأون شكلًا واحدًا، والأخطاء ثنائية اللغة. المكان: `App\Shared\Http\ApiResponse` و`bootstrap/app.php`. المثال: خطأ الأعمال `stock_unavailable` يرجع 409 مع `message.ar` و`message.en`.

**Stateless token authentication.** المعنى: لا جلسة متصفح للـ API. الرمز يُرسل في `Authorization: Bearer`. السبب: المتجر والأدمن عميلان منفصلان على نفس الأصل `/api/v1`. المكان: حارسان `customer` و`admin` في `config/auth.php`، وكلاهما `driver = sanctum`. `SESSION_DRIVER=array` في `.env.example`، أي أن الجلسة ليست مخزن الهوية.

**Ability ثم Permission.** المعنى: القدرة (`customer` أو `admin`) تمنع استخدام رمز الطرف الآخر. الصلاحية تضيّق مسارات الأدمن. السبب: رمز عميل مسروق لا يفتح `/admin`، ورمز أدمن بلا `orders.manage` لا يدير الطلبات. المكان: `EnsureTokenAbility` ثم `permission:{name},admin`.

**المال أعداد صحيحة بالقروش.** المعنى: `15000` تعني 150.00 جنيه. لا تُخزن المبالغ كـ float. السبب: خصم النسبة والقسمة يجب أن يكونا حتميين. المكان: أعمدة `*_piasters`، و`percent_bp` حيث `10000 = 100%`. `MarketingGateway::priceLines` يحسب خصم النسبة بـ `intdiv($eligible * percent_bp, 10000)`. `Piasters::display` يقسم على 100 للعرض فقط في HTML.

**لقطة الطلب (order snapshot).** المعنى: سطر الطلب ينسخ الاسم والسعر، والعنوان يُنسخ إلى `address_snapshot`. السبب: تغيير سعر المنتج أو اسم المحافظة لاحقًا لا يغيّر فاتورة قديمة. المكان: `order_lines` و`orders.address_snapshot` في هجرة الطلبات. الفاتورة في `OrderWorkflow::invoice` تقرأ اللقطة لا الكتالوج الحي.

**FEFO للمخزون.** المعنى: أول دفعة تنتهي هي أول دفعة تُباع. السبب: غذاء له تاريخ صلاحية. المكان: `InventoryGateway::reserve` يرتب الدفعات بـ `orderBy('expires_on')` ويقفلها بـ `lockForUpdate`.

**الحجز ثم التثبيت (reserve then commit).** المعنى: الكمية المتبقية = `qty_on_hand - qty_reserved`. الحجز يزيد `qty_reserved` ولا ينقص المتوفر الفعلي إلا عند التثبيت. السبب: طلب Paymob قد يفشل خلال دقائق، والسلة لا يجوز أن تبيع نفس الكمية لشخصين. COD يثبت في نفس معاملة الإنشاء. Paymob يثبت في الويبهوك.

**Idempotency للطلب.** المعنى: نفس المفتاح ونفس الفاعل ونفس بصمة الجسم يعيدان الرد المخزن. جسم مختلف مع نفس المفتاح يرجع 409 `idempotency_conflict`. السبب: إعادة إرسال نموذج الدفع لا تنشئ طلبين. المكان: ترويسة `Idempotency-Key` في `OrderController::store`، والجدول `idempotency_keys`، والصنف `IdempotencyStore`. هذا المسار فقط. بقية المسارات بلا مفتاح تكرار.

**Cache-aside للقراءة.** المعنى: القراءة تحاول Redis أولًا، وعند الغياب تقرأ MySQL ثم تكتب المفتاح. السبب: شجرة التصنيفات وصفحة المنتج لا تتغير مع كل نقرة، أما الكمية فقصيرة العمر. المكان: `CatalogReader`، `ShippingGateway`، `ContentStore`، `MarketingGateway::flashToday`، `ReportQuery::overview`.

**Transactional inventory.** المعنى: إنشاء الطلب وقفل السلة وحجز الدفعات وتسجيل التخصيص تحدث داخل `DB::transaction`. السبب: فشل منتصف الطريق يجب أن يرجع الكمية. المكان: `PlaceOrder::handle`. استدعاء Paymob نفسه خارج هذه المعاملة، وفشله يطلق معاملة ثانية تحرّر الحجز.

### English

**Modular monolith.** One PHP process and one database, with folder boundaries inside the app. A checkout can call other modules inside one database transaction. The folders are `app/Modules/{Identity,Catalog,Inventory,Shipping,Cart,Orders,Payments,Content,Marketing,Reporting}`. `routes/api.php` loads each module route file. `PlaceOrder` calls `CatalogGateway`, `InventoryGateway`, `ShippingGateway`, `MarketingGateway`, and `PaymobClient` with in-process method calls, not internal HTTP.

**A fixed API envelope.** Every JSON response has `data`, `meta`, and `errors`. Clients and Postman share one shape, and errors carry Arabic and English. The types are `App\Shared\Http\ApiResponse` and the renderers in `bootstrap/app.php`. The business error `stock_unavailable` returns HTTP 409 with `message.ar` and `message.en`.

**Stateless token authentication.** The API does not use a browser session. The caller sends `Authorization: Bearer`. The store and the admin are two clients of the same `/api/v1` origin. Guards `customer` and `admin` in `config/auth.php` both use `driver = sanctum`. `.env.example` sets `SESSION_DRIVER=array`, so the session store is not the identity store.

**Ability, then permission.** The ability (`customer` or `admin`) stops one party’s token from acting as the other party. The permission narrows admin routes. A stolen customer token cannot open `/admin`, and an admin token without `orders.manage` cannot manage orders. The middleware order is `EnsureTokenAbility`, then `permission:{name},admin`.

**Money is integer piasters.** `15000` means 150.00 EGP. Amounts are not stored as floats, so percentage splits stay deterministic. Columns are `*_piasters`. `percent_bp` uses `10000 = 100%`. `MarketingGateway::priceLines` computes a percent discount with `intdiv($eligible * percent_bp, 10000)`. `Piasters::display` divides by 100 only when rendering HTML.

**Order snapshot.** An order line copies names and prices, and the address is copied into `address_snapshot`. A later catalog or governorate edit does not rewrite an old invoice. The columns live on `order_lines` and `orders.address_snapshot`. `OrderWorkflow::invoice` reads the snapshot, not the live catalog.

**FEFO inventory.** The batch that expires first is allocated first. Food has an expiry date. `InventoryGateway::reserve` orders batches with `orderBy('expires_on')` and locks them with `lockForUpdate`.

**Reserve, then commit.** Available quantity is `qty_on_hand - qty_reserved`. A reservation increases `qty_reserved` and does not reduce on-hand quantity until commit. A Paymob attempt can fail within minutes, and two carts must not sell the last unit twice. COD commits inside the create transaction. Paymob commits in the webhook.

**Idempotency on order create.** The same key, actor, and body hash return the stored response. The same key with a different body returns 409 `idempotency_conflict`. A retried checkout form must not create two orders. The header is `Idempotency-Key` in `OrderController::store`, stored in `idempotency_keys` by `IdempotencyStore`. Other routes have no idempotency key.

**Cache-aside reads.** A read tries Redis first. On a miss it reads MySQL and writes the key. Category trees change rarely. Quantity must stay short-lived. The readers are `CatalogReader`, `ShippingGateway`, `ContentStore`, `MarketingGateway::flashToday`, and `ReportQuery::overview`.

**Transactional inventory.** Creating the order, locking the cart, reserving batches, and writing allocations happen inside `DB::transaction` in `PlaceOrder::handle`. The Paymob HTTP call sits outside that transaction. If it fails, a second transaction releases the reservation.

---

## 4. High-Level System Architecture

### العربية

النظام عملية Laravel واحدة. العميل الحقيقي المتوقع هو تطبيق أو Postman خارج هذا المستودع. الخادم في Docker هو `php artisan serve` على المنفذ 8000، وهذا خادم تطوير وليس خادم إنتاج. لا يوجد ملف Nginx أو Caddy في المستودع.

المكونات الموجودة في `docker-compose.yml`:

- `app`: PHP يشغّل Laravel.
- `queue`: `php artisan queue:work --sleep=1 --tries=3 --timeout=120`.
- `scheduler`: `php artisan schedule:work`.
- `mysql`: MySQL 8.4، وقاعدة باسم `healthy_testy`، وسكربت تهيئة ينشئ قاعدة الاختبار.
- `redis`: Redis 7 للكاش حسب `.env.example`. الطابور ليس Redis.
- `mailpit`: يلتقط SMTP على المنفذ 1025، وواجهة قراءة على 8025.
- `phpmyadmin`: واجهة قاعدة محلية.

لا توجد خدمة Paymob داخل Docker. التطبيق يخرج إليها عبر HTTPS من `PaymobClient` إلى `PAYMOB_BASE_URL` (القيمة الافتراضية في الكود `https://accept.paymob.com`). Google يُستدعى للتحقق من ID token عبر مكتبة `google/auth`، وليس عبر مسار خاص في هذا التطبيق.

`Reporting` و`Payments` لا يملكان مجلد هجرات. جداول الدفع جزء من هجرة الطلبات. التقارير تقرأ جداول موجودة.

التوضيح التالي يطابق الحاويات والنداءات الموجودة. كلمات السر المحلية في `docker-compose.yml` و`.env.example` مُهملة هنا عمدًا.

### English

The system is one Laravel process. The expected caller is an application or Postman collection outside this repository. Docker runs `php artisan serve` on port 8000. That is a development server. The repository has no Nginx or Caddy configuration.

`docker-compose.yml` defines:

- `app`: PHP running Laravel.
- `queue`: `php artisan queue:work --sleep=1 --tries=3 --timeout=120`.
- `scheduler`: `php artisan schedule:work`.
- `mysql`: MySQL 8.4, database name `healthy_testy`, plus an init script that creates the test database.
- `redis`: Redis 7 for cache, as declared in `.env.example`. The queue does not use Redis.
- `mailpit`: SMTP capture on port 1025 and a reading UI on 8025.
- `phpmyadmin`: a local database UI.

Paymob is not a Compose service. `PaymobClient` calls `PAYMOB_BASE_URL` over HTTPS. The code default is `https://accept.paymob.com`. Google ID tokens are verified by the `google/auth` library. This app does not expose its own Google callback route.

`Reporting` and `Payments` have no migrations folder. Payment tables are created with the orders migration. Reports read tables that already exist.

The diagram matches the containers and calls that exist. Local passwords in `docker-compose.yml` and `.env.example` are omitted on purpose.

الرسم يبيّن من ينادي من. السهم من العميل إلى التطبيق هو HTTP. السهم من التطبيق إلى MySQL أو Redis أو Paymob هو اتصال صادر. Mailpit يستقبل بريد Laravel عندما يكون `MAIL_MAILER=smtp`.

The diagram shows who calls whom. The client-to-app arrow is HTTP. The app-to-MySQL, Redis, and Paymob arrows are outbound connections. Mailpit receives Laravel mail when `MAIL_MAILER=smtp`.

```mermaid
flowchart LR
  guest[Guest or customer client]
  admin[Admin client]
  paymob[Paymob]
  google[Google ID token verification]
  app[Laravel app api/v1]
  queue[queue worker]
  scheduler[scheduler]
  mysql[(MySQL)]
  redis[(Redis cache)]
  mail[Mailpit or SMTP]

  guest -->|HTTP JSON| app
  admin -->|HTTP JSON Bearer admin| app
  paymob -->|POST payments/paymob/webhook| app
  app -->|auth tokens and payment key| paymob
  app -->|verify ID token| google
  app --> mysql
  app --> redis
  app -->|password reset and inventory alerts| mail
  queue --> mysql
  queue --> redis
  scheduler --> mysql
  scheduler --> redis
  scheduler -->|inventory:alerts mail| mail
```

- العميل والأدمن يمران من نفس التطبيق. الفرق حارس Sanctum والصلاحية، لا خادم ثانٍ.
- الطابور يقرأ جدول `jobs` في MySQL. المهمة الوحيدة المُرسلة في الكود هي `ImportProducts`.
- المجدول يشغّل الأوامر الخمسة في `routes/console.php`. بدون هذه الخدمة تبقى الحجوزات المنتهية معلقة ويبقى الاستيراد في الجدول.
- Redis لا يُستخدم كطابور في الإعداد المعلن. مفاتيح الكاش موصوفة في القسم 14.
- Guests, customers, and admins share one application. The split is the Sanctum guard and the permission, not a second server.
- The worker reads the `jobs` table in MySQL. The only job the application dispatches is `ImportProducts`.
- The scheduler runs the five commands in `routes/console.php`. Without that process, expired Paymob reservations stay reserved and imports stay in the table.
- The declared configuration does not use Redis as the queue. Cache keys are listed in section 14.

---

## 5. Application Structure and Responsibilities

### العربية

الجذر يتبع هيكل Laravel 13، والمنطق التجاري موضوع في وحدات لا في `app/Http` فقط.

| المسار | لماذا يوجد |
|---|---|
| `bootstrap/app.php` | يضبط مسارات `web` و`api` و`console`، والسابقة `api/v1`، وفحص `/up`، وأسماء middleware، وعارض أخطاء JSON. |
| `bootstrap/providers.php` | يسجل `AppServiceProvider` و`ModuleServiceProvider` فقط. |
| `routes/api.php` | `GET /health` ثم تحميل مسارات الوحدات العشر. |
| `routes/web.php` | صفحة ترحيب. ليست المتجر. |
| `routes/console.php` | جدولة الأوامر الخمسة. |
| `app/Providers/AppServiceProvider.php` | يضبط حارس Spatie الافتراضي على `admin`، ويعرّف حدود المعدل `auth` و`orders` و`suggestions` و`webhook`. |
| `app/Providers/ModuleServiceProvider.php` | يحمّل هجرات Identity, Shipping, Catalog, Inventory, Cart, Orders, Content, Marketing بهذا الترتيب حتى تُحترم المفاتيح الأجنبية. |
| `app/Shared/Http` | `ApiResponse` و`BusinessException` و`ApiFormRequest`. الصنف الأخير لا يوجد له ابن في `app/`. التحقق الفعلي يتم بـ `$request->validate` أو رمي `BusinessException` داخل الخدمات. |
| `app/Shared/Auth/EnsureTokenAbility.php` | يرفض الرمز الذي لا يملك القدرة المطلوبة. |
| `app/Shared/Idempotency/IdempotencyStore.php` | قراءة وكتابة `idempotency_keys`. |
| `app/Shared/Money/Piasters.php` | عرض المبلغ وتحويل موبايل مصري إلى صيغة Paymob. |
| `app/Shared/Locale` | `BilingualData` و`ArabicNormalizer` للبحث والنصوص الثنائية. |
| `app/Models/User.php` وجدول `users` | بقايا قالب Laravel. مسارات المتجر لا تستخدم هذا النموذج. الهوية في `Customer` و`Admin`. |
| `app/Console/Commands` | الأوامر المجدولة. |
| `database/migrations` | جداول Laravel وSanctum وSpatie و`jobs`. |
| `database/seeders/DatabaseSeeder.php` | محافظات مصر، مسببات، وسوم، صف `store_settings` رقم 1، صفحات أربع، دور `admin`، وأدمن واحد من `config/store.php`. |
| `tests/Feature` | `Phase1AcceptanceTest` و`Phase2AcceptanceTest` و`Phase3AcceptanceTest` و`AllEndpointsSmokeTest`. |
| `docs/api` | عقود OpenAPI مذكورة في `docs/specs/README.md`. هذه الوثيقة تصف الكود إذا اختلف عن عقد مكتوب. |
| `postman/` | مجموعات Customer وAdmin وبيئة Local. |

كل وحدة تجارة تتبع شكلًا قريبًا: `Routes/api.php`، `Http/Controllers` مقسومة `Public` و`Admin` حيث يلزم، `Models`، `Services` أو `Actions`، وأحيانًا `Database/Migrations`.

الاعتماد وقت إنشاء الطلب متعمد وموثّق في تعليق `docs/planning/phases/phase-1.md` ومطابق للكود: `PlaceOrder` لا يكتب جداول الكتالوج أو المخزون مباشرة إلا عبر البوابات. الاستثناءات: `PlaceOrder` يقرأ `Cart` و`StoreSetting` و`Governorate` و`Area` و`CustomerAddress` ويكتب `Order` و`OrderLine` و`Payment` بنفسه. إذن البوابات تغطي التسعير والمخزون والشحن والعروض، بينما ملكية صف الطلب تبقى داخل وحدة Orders.

`CatalogAdminController` يفوّض الكتابة إلى `ProductWriter`. القراءة العامة في `CatalogReader`. `InventoryAdminController` يكتب دفعات وحركات. `StocktakeService` يرحّل الجرد. `OrderAdminController` يفوّض الانتقالات إلى `OrderWorkflow`.

لا يوجد مجلد `Events` أو `Listeners` أو `Policies` تحت `app/`. البحث عن `implements ShouldQueue` يجد `ImportProducts` فقط.

### English

The root is a Laravel 13 layout. Commerce logic lives in modules, not only under `app/Http`.

| Path | Why it exists |
|---|---|
| `bootstrap/app.php` | Registers `web`, `api`, and `console` routes, the `api/v1` prefix, the `/up` health check, middleware aliases, and JSON exception rendering. |
| `bootstrap/providers.php` | Registers only `AppServiceProvider` and `ModuleServiceProvider`. |
| `routes/api.php` | `GET /health`, then the ten module route files. |
| `routes/web.php` | The welcome page. It is not the store. |
| `routes/console.php` | Schedules the five commands. |
| `app/Providers/AppServiceProvider.php` | Sets the default Spatie guard to `admin` and defines rate limiters `auth`, `orders`, `suggestions`, and `webhook`. |
| `app/Providers/ModuleServiceProvider.php` | Loads migrations for Identity, Shipping, Catalog, Inventory, Cart, Orders, Content, and Marketing in that order so foreign keys resolve. |
| `app/Shared/Http` | `ApiResponse`, `BusinessException`, and `ApiFormRequest`. No class in `app/` extends `ApiFormRequest`. Live validation uses `$request->validate` or throws `BusinessException` from services. |
| `app/Shared/Auth/EnsureTokenAbility.php` | Rejects a token that lacks the required ability. |
| `app/Shared/Idempotency/IdempotencyStore.php` | Reads and writes `idempotency_keys`. |
| `app/Shared/Money/Piasters.php` | Formats money and converts an Egyptian mobile into Paymob’s form. |
| `app/Shared/Locale` | `BilingualData` and `ArabicNormalizer` for search and bilingual fields. |
| `app/Models/User.php` and the `users` table | Laravel skeleton leftovers. Store routes do not use this model. Identity is `Customer` and `Admin`. |
| `app/Console/Commands` | The scheduled commands. |
| `database/migrations` | Laravel, Sanctum, Spatie, and `jobs` tables. |
| `database/seeders/DatabaseSeeder.php` | Egypt governorates, allergens, dietary tags, `store_settings` row 1, four pages, the `admin` role, and one admin from `config/store.php`. |
| `tests/Feature` | `Phase1AcceptanceTest`, `Phase2AcceptanceTest`, `Phase3AcceptanceTest`, and `AllEndpointsSmokeTest`. |
| `docs/api` | OpenAPI contracts named by `docs/specs/README.md`. This document follows the code when a written contract differs. |
| `postman/` | Customer and Admin collections and the Local environment. |

A commerce module usually has `Routes/api.php`, `Http/Controllers` split into `Public` and `Admin`, `Models`, `Services` or `Actions`, and sometimes `Database/Migrations`.

Checkout dependencies match the note in `docs/planning/phases/phase-1.md` and the code: `PlaceOrder` reaches catalog, stock, shipping, and promotions through gateways. It still reads `Cart`, `StoreSetting`, `Governorate`, `Area`, and `CustomerAddress` itself, and it writes `Order`, `OrderLine`, and `Payment` itself. The gateways own pricing, stock, shipping, and promotions. The order row stays inside the Orders module.

`CatalogAdminController` delegates writes to `ProductWriter`. Public reads go through `CatalogReader`. `InventoryAdminController` writes batches and movements. `StocktakeService` posts a stocktake. `OrderAdminController` delegates transitions to `OrderWorkflow`.

There is no `Events`, `Listeners`, or `Policies` directory under `app/`. The only `implements ShouldQueue` class is `ImportProducts`.

---

## 6. Request Lifecycle

### العربية

كل مسار API يدخل من `bootstrap/app.php` بالسابقة `api/v1`. Laravel يمرر الطلب على middleware العامة للإطار (منها CORS من `config/cors.php` للمسارات `api/*`). الترويسات المسموحة المعلنة: `Authorization`, `Content-Type`, `X-Cart-Token`, `Idempotency-Key`. `supports_credentials` قيمته `false`.

بعد ذلك يطابق Laravel المسار في ملف الوحدة. بعض المسارات عامة. بعضها يضيف `throttle:{name}`. مسارات العميل تضيف `auth:customer` ثم `ability:customer`. مسارات الأدمن تضيف `auth:admin` ثم `ability:admin` ثم `permission:{name},admin`.

`POST /orders` استثناء مهم: المسار نفسه بلا `auth:customer`. `OptionalCustomer::resolve` يقرأ الرمز إن وُجد. غيابه يعني ضيفًا. وجود رمز بلا قدرة `customer` أو لغير `Customer` يرمي 401. بهذا يمكن للعميل المسجّل إرسال الرمز على مسار عام، ويُربط `orders.customer_id`.

التحقق ليس طبقة Form Request موحدة. `OrderController::track` يستخدم `$request->validate`. `PlaceOrder` يرمي `BusinessException` لقواعد التجارة. أخطاء الإطار تُترجم في `bootstrap/app.php`:

| الاستثناء | HTTP | `errors[].code` |
|---|---|---|
| `BusinessException` | الحالة التي يحملها الاستثناء | `errorCode` مثل `stock_unavailable` |
| `ValidationException` | 422 | `validation_error` ونص Laravel في `ar` و`en` معًا |
| `AuthenticationException` | 401 | `unauthenticated` |
| `AuthorizationException` أو HTTP 403 | 403 | `forbidden` |
| `ModelNotFoundException` أو 404 | 404 | `not_found` |
| HTTP 429 | 429 | `rate_limited` |

المتحكم يستدعي Action أو Service أو Gateway. الكتابة المهمة تفتح `DB::transaction`. القراءة قد تمر على `Cache`. الرد يرجع عبر `ApiResponse::ok` أو `response()->json` كما في إنشاء الطلب، لأن جسم idempotency مخزن مسبقًا بشكل الغلاف.

مثال مسار إنشاء الطلب، بالملفات:

1. العميل: `POST /api/v1/orders` مع الجسم و`Idempotency-Key` و`X-Cart-Token` واختياريًا `Authorization`.
2. المسار: `app/Modules/Orders/Routes/api.php` → `OrderController::store`، ومعه `throttle:orders` (10 طلبات في الدقيقة لكل IP).
3. التحقق الأولي: المفتاح وترويسة السلة مطلوبان، وإلا 422.
4. الهوية الاختيارية: `OptionalCustomer::resolve`.
5. `PlaceOrder::handle`: إعادة idempotency، فحص طريقة الدفع وإعدادات المتجر، ثم معاملة.
6. داخل المعاملة: قفل السلة، العنوان، لقطات المتغيرات، التسعير، عرض الشحن، رقم `HT-YYYYMMDD-######`، صفوف الطلب، `InventoryGateway::reserve`، `MarketingGateway::reservePromotions`، و`commit` إذا كانت الطريقة `cod`، ثم صف `payments`، ثم حذف بنود السلة.
7. خارج المعاملة: إن كانت `paymob`، `PaymobClient::iframeFor`. الفشل يحرر الحجز ويضع `payment_failed`.
8. `IdempotencyStore::store` ثم HTTP 201.

### English

Every API route enters through `bootstrap/app.php` with the prefix `api/v1`. Laravel then applies framework middleware, including CORS from `config/cors.php` for `api/*`. The declared allowed headers are `Authorization`, `Content-Type`, `X-Cart-Token`, and `Idempotency-Key`. `supports_credentials` is `false`.

Laravel matches the route in the module file. Some routes are public. Some add `throttle:{name}`. Customer routes add `auth:customer` and `ability:customer`. Admin routes add `auth:admin`, `ability:admin`, and `permission:{name},admin`.

`POST /orders` is a deliberate exception: the route has no `auth:customer` middleware. `OptionalCustomer::resolve` reads a bearer token when one is present. Absence means a guest. A token that lacks the `customer` ability, or that does not belong to a `Customer`, throws 401. A logged-in customer can therefore send a token on a public route and the order stores `orders.customer_id`.

Validation is not one Form Request layer. `OrderController::track` uses `$request->validate`. `PlaceOrder` throws `BusinessException` for commerce rules. Framework errors are translated in `bootstrap/app.php`:

| Exception | HTTP | `errors[].code` |
|---|---|---|
| `BusinessException` | the status carried by the exception | `errorCode`, for example `stock_unavailable` |
| `ValidationException` | 422 | `validation_error`, with the Laravel text copied into both `ar` and `en` |
| `AuthenticationException` | 401 | `unauthenticated` |
| `AuthorizationException` or HTTP 403 | 403 | `forbidden` |
| `ModelNotFoundException` or 404 | 404 | `not_found` |
| HTTP 429 | 429 | `rate_limited` |

The controller calls an Action, Service, or Gateway. Important writes open `DB::transaction`. Reads may go through `Cache`. The response uses `ApiResponse::ok`, or `response()->json` for order creation because the idempotency body is already stored in the envelope shape.

Order creation, file by file:

1. Client: `POST /api/v1/orders` with a body, `Idempotency-Key`, `X-Cart-Token`, and an optional `Authorization` header.
2. Route: `app/Modules/Orders/Routes/api.php` to `OrderController::store`, plus `throttle:orders` (10 requests per minute per IP).
3. First check: the key and the cart header are required, or the response is 422.
4. Optional identity: `OptionalCustomer::resolve`.
5. `PlaceOrder::handle`: idempotency replay, payment method, store flags, then a transaction.
6. Inside the transaction: lock the cart, resolve the address, snapshot variants, price lines, quote shipping, allocate `HT-YYYYMMDD-######`, write order rows, `InventoryGateway::reserve`, `MarketingGateway::reservePromotions`, `commit` when the method is `cod`, write `payments`, delete cart items.
7. Outside the transaction: for `paymob`, `PaymobClient::iframeFor`. Failure releases the reservation and sets `payment_failed`.
8. `IdempotencyStore::store`, then HTTP 201.

طلب أدمن محمي يمر بثلاث بوابات قبل المتحكم. طلب كتالوج عام لا يمر بحارس.

A protected admin request passes three gates before the controller. A public catalog request does not.

```mermaid
flowchart TD
  client[Client] --> prefix["bootstrap/app.php prefix api/v1"]
  prefix --> cors[CORS config/cors.php]
  cors --> route[Module route file]
  route --> throttle{throttle named?}
  throttle -->|yes| limit[RateLimiter in AppServiceProvider]
  throttle -->|no| gate
  limit --> gate{auth middleware?}
  gate -->|public| controller[Controller]
  gate -->|customer or admin| sanctum[Sanctum guard]
  sanctum --> ability[EnsureTokenAbility]
  ability --> perm{admin permission?}
  perm -->|yes| spatie[Spatie PermissionMiddleware]
  perm -->|no| controller
  spatie --> controller
  controller --> logic[Action Service or Gateway]
  logic --> db[(MySQL transaction or read)]
  logic --> cache[(Redis when the method caches)]
  logic --> external[Paymob or mail when that path needs it]
  db --> response[ApiResponse or stored JSON body]
  cache --> response
  external --> response
```

The public product list stops at `CatalogController`, which calls `CatalogReader`. That reader may hit Redis keys `catalog:products:v…` and `catalog:qty:{id}` and then MySQL on a miss. It does not authenticate.

قائمة المنتجات العامة تتوقف عند `CatalogController` ثم `CatalogReader`. القارئ قد يلمس مفاتيح `catalog:products:v…` و`catalog:qty:{id}` ثم MySQL عند الغياب. لا مصادقة.

---

## 7. Database Design

### العربية

المحرك المعلن MySQL. المبالغ `unsignedBigInteger` بالقروش. المعرفات `id()` أي `bigint`. الحذف غالبًا `restrictOnDelete` حتى لا يختفي منتج له طلبات، مع استثناءات `cascadeOnDelete` لأبناء يملكهم الأب (صور المنتج، بنود السلة، بنود الفلاش سيل، نطاقات الكوبون، بنود الجرد).

**لماذا الجداول الكبرى موجودة**

- `customers` و`customer_addresses` و`admins`: طرفان مختلفان، لا جدول مستخدم واحد. كلمة المرور تُعمّى عبر cast `hashed` على النموذجين.
- `governorates` و`areas` و`shipping_rates`: شحن يدوي. البذرة تزرع 27 محافظة في `DatabaseSeeder`.
- `categories` حتى `variant_price_logs`: الكتالوج. `products` له فهرس `FULLTEXT` بمحلل `ngram` على الاسم والمكونات.
- `batches` و`stock_movements`: المخزون الفعلي. الكمية المتاحة ليست عمودًا مخزنًا. تُحسب `qty_on_hand - qty_reserved`.
- `carts` و`cart_items`: سلة بلا حجز. `coupon_code` أُضيف في هجرة التسويق.
- `orders` وما يتبعها: لقطة البيع والدفع.
- `idempotency_keys`: رد إنشاء الطلب.
- `coupons` و`coupon_scopes` و`coupon_redemptions` و`flash_sales` و`flash_sale_items` و`banners`: التسويق.
- `store_settings`: صف تشغيلي واحد بالمفتاح `id = 1` (`StoreSetting::current` مستخدم في الكود).
- `pages` و`faqs`: محتوى عام.
- `stocktake_sessions` و`stocktake_lines` و`admin_notifications`: تشغيل المرحلة الثالثة.
- `personal_access_tokens`: رموز Sanctum متعددة الأشكال لـ `Customer` و`Admin`.
- جداول Spatie: `roles` و`permissions` وجداول الربط، والحارس `admin`.
- `jobs` و`failed_jobs`: طابور قاعدة البيانات.
- `users` و`sessions`: قالب الإطار. `sessions.user_id` بلا مفتاح أجنبي ظاهر إلى `users` في الهجرة. لا مسار متجر يقرأ `users`.

**واحد إلى واحد**

- `nutrition_facts.product_id` فريد: منتج واحد له صف تغذية واحد على الأكثر.
- `coupon_redemptions.order_id` فريد: طلب واحد له استرداد كوبون واحد على الأكثر.
- `store_settings` صف مقصود بالمفتاح 1. القيد هو المفتاح الابتدائي لا قيد "صف واحد فقط" إضافي.

**واحد إلى كثير**

- عميل لديه عناوين، وسلال، وطلبات.
- محافظة لديه مناطق وأسعار وعناوين وطلبات.
- تصنيف أب إلى أبناء عبر `categories.parent_id`.
- المنتج لديه متغيرات(الأنواع) وصور وشهادات.
- متغير(النوع) لديه دفعات وبنود سلة وبنود طلب وبنود فلاش.
- طلب لديه سطور ومدفوعات وملاحظات وطلبات استرجاع وتاريخ حالات.
- سطر طلب لديه تخصيصات دفعات.
- دفعة مخزون لديه حركات.
- كوبون لديه نطاقات واستردادات.
- فلاش سيل لديه بنوده.
- جلسة جرد لديه بنودها.

**كثير إلى كثير**

- `product_allergen` بين `products` و`allergens`، والمفتاح الابتدائي الزوج.
- `product_dietary_tag` بين `products` و`dietary_tags`.
- Spatie: الأدمن إلى الأدوار، والدور إلى الصلاحيات. في البذرة النتيجة العملية أدمن واحد ودور واحد وكل الصلاحيات.

**قيود مهمة**

- فريد: `customers.email` و`customers.mobile` و`customers.google_sub` (كلها nullable، وMySQL يسمح بعدة NULL في الفريد).
- فريد: `product_variants.sku`، `orders.number`، `carts.token`، `coupons.code_norm`، زوج `(cart_id, product_variant_id)`، زوج `(product_variant_id, lot_code)`، زوج `(flash_sale_id, product_variant_id)`، `payments.paymob_transaction_id`.
- فريد مركب: `(actor_type, actor_key, idempotency_key)`.
- `shipping_rates`: فهرس فريد على `area_id`، وفهرس فريد وظيفي بحيث لكل محافظة سعر احتياطي واحد عندما `area_id` فارغ.
- `admin_notifications`: فريد `(type, subject_type, subject_id, alert_on)` لمنع تكرار التنبيه في نفس اليوم.
- حالات التعداد في MySQL حيث وُجدت `enum`: طريقة الدفع، حالة التخصيص، نوع الحركة، نوع الكوبون، حالة الفلاش، حالة الجرد، نوع الإشعار. حالة الطلب نفسها `string` وليست `enum`، والانتقالات يفرضها `OrderWorkflow` لا المخطط.

**ملكية البيانات**

- الكتالوج يملك تعريف المنتج. المخزون يملك الكميات على المتغير. الطلب يملك اللقطة ولا يحدّث سعر الكتالوج.
- حذف منتج: `ProductWriter::hideOrDelete` يحذف الصف فقط إذا لم تُشر إليه بنود طلب أو دفعات، وإلا يضع `status = hidden`.
- حذف العميل يضبط `orders.customer_id` و`carts.customer_id` إلى NULL (`nullOnDelete`) ويمنع حذف العميل إذا بقيت عناوين (`restrictOnDelete` على `customer_addresses`). لا يوجد مسار حذف عميل في المسارات التي فُحصت.

العلاقات في الرسوم التالية مأخوذة من المفاتيح الأجنبية في الهجرات. أعمدة بلا مفتاح أجنبي، مثل `stock_movements.order_id`، أُضيف مفتاحها لاحقًا في هجرة الطلبات. `orders.coupon_id` و`order_lines.flash_sale_item_id` أُضيف مفتاحاهما في هجرة التسويق.

### English

The declared engine is MySQL. Money columns are `unsignedBigInteger` piasters. Identifiers are `id()`, so `bigint`. Deletes are mostly `restrictOnDelete` so a product that was ordered cannot disappear. `cascadeOnDelete` is used where the parent owns the child: product images, cart items, flash-sale items, coupon scopes, and stocktake lines.

**Why the major tables exist**

- `customers`, `customer_addresses`, and `admins` are two different parties, not one users table. Both models hash passwords with the `hashed` cast.
- `governorates`, `areas`, and `shipping_rates` are manual shipping. The seeder inserts 27 Egypt governorates.
- `categories` through `variant_price_logs` are the catalog. `products` has a `FULLTEXT` index with the `ngram` parser on names and ingredients.
- `batches` and `stock_movements` are physical stock. Available quantity is not a stored column. It is `qty_on_hand - qty_reserved`.
- `carts` and `cart_items` are a cart without a reservation. `coupon_code` is added by the marketing migration.
- `orders` and its children are the sale and payment snapshot.
- `idempotency_keys` stores the create-order response.
- `coupons`, `coupon_scopes`, `coupon_redemptions`, `flash_sales`, `flash_sale_items`, and `banners` are marketing.
- `store_settings` is one operational row with primary key `id = 1` (`StoreSetting::current` is what the code calls).
- `pages` and `faqs` are public content.
- `stocktake_sessions`, `stocktake_lines`, and `admin_notifications` are the later operations slice.
- `personal_access_tokens` holds polymorphic Sanctum tokens for `Customer` and `Admin`.
- Spatie tables hold `roles`, `permissions`, and the pivot tables, on guard `admin`.
- `jobs` and `failed_jobs` are the database queue.
- `users` and `sessions` are framework skeleton tables. The users migration does not add a foreign key from `sessions.user_id` to `users`. No store route reads `users`.

**One to one**

- `nutrition_facts.product_id` is unique: a product has at most one nutrition row.
- `coupon_redemptions.order_id` is unique: an order has at most one coupon redemption.
- `store_settings` is intended as row 1. The constraint is the primary key, not an extra single-row check.

**One to many**

- A customer has addresses, carts, and orders.
- A governorate has areas, rates, addresses, and orders.
- A category has children through `categories.parent_id`.
- A product has variants, images, and certifications.
- A variant has batches, cart items, order lines, and flash-sale items.
- An order has lines, payments, notes, return requests, and status history.
- An order line has batch allocations.
- A batch has movements.
- A coupon has scopes and redemptions.
- A flash sale has items.
- A stocktake session has lines.

**Many to many**

- `product_allergen` joins `products` and `allergens` with a composite primary key.
- `product_dietary_tag` joins `products` and `dietary_tags`.
- Spatie joins admins to roles and roles to permissions. The seed result is one admin, one role, and every permission.

**Important constraints**

- Unique: `customers.email`, `customers.mobile`, and `customers.google_sub` (all nullable; MySQL allows many NULLs in a unique index).
- Unique: `product_variants.sku`, `orders.number`, `carts.token`, `coupons.code_norm`, `(cart_id, product_variant_id)`, `(product_variant_id, lot_code)`, `(flash_sale_id, product_variant_id)`, and `payments.paymob_transaction_id`.
- Composite unique: `(actor_type, actor_key, idempotency_key)`.
- `shipping_rates`: a unique index on `area_id`, and a functional unique index so each governorate has one fallback rate when `area_id` is null.
- `admin_notifications`: unique `(type, subject_type, subject_id, alert_on)` so the same alert is not inserted twice on the same day.
- MySQL `enum` columns exist for payment method, allocation state, movement type, coupon type, flash-sale status, stocktake status, and notification type. Order status is a `string`, not an `enum`. `OrderWorkflow` enforces transitions, not the schema.

**Ownership**

- The catalog owns the product definition. Inventory owns quantities on the variant. The order owns the snapshot and does not write the catalog price back.
- `ProductWriter::hideOrDelete` deletes the product only when no order line and no batch references its variants. Otherwise it sets `status = hidden`.
- Deleting a customer nulls `orders.customer_id` and `carts.customer_id` (`nullOnDelete`) and is blocked while addresses remain (`restrictOnDelete` on `customer_addresses`). No customer-delete route was found.

The diagrams use foreign keys from the migrations. `stock_movements.order_id` receives its foreign key in the orders migration. `orders.coupon_id` and `order_lines.flash_sale_item_id` receive theirs in the marketing migration.

كتالوج ومخزون. المنتج يُحذف متسلسلًا إلى المتغيرات والصور. الدفعة تمنع حذف المتغير.

Catalog and inventory. Deleting a product cascades to variants and images. A batch restricts deleting the variant.

```mermaid
erDiagram
  categories ||--o{ categories : parent_id
  categories ||--o{ products : category_id
  brands ||--o{ products : brand_id
  products ||--o{ product_variants : product_id
  products ||--o| nutrition_facts : product_id
  products ||--o{ product_images : product_id
  products ||--o{ product_certifications : product_id
  products }o--o{ allergens : product_allergen
  products }o--o{ dietary_tags : product_dietary_tag
  product_variants ||--o{ batches : product_variant_id
  product_variants ||--o{ variant_price_logs : product_variant_id
  batches ||--o{ stock_movements : batch_id
  admins ||--o{ variant_price_logs : admin_id
```

هوية وشحن وسلة وطلب. `payments.order_id` إلزامي. `orders.customer_id` اختياري للضيف.

Identity, shipping, cart, and order. `payments.order_id` is required. `orders.customer_id` is optional for a guest.

```mermaid
erDiagram
  customers ||--o{ customer_addresses : customer_id
  customers ||--o{ carts : customer_id
  customers ||--o{ orders : customer_id
  governorates ||--o{ areas : governorate_id
  governorates ||--o{ shipping_rates : governorate_id
  areas ||--o{ shipping_rates : area_id
  governorates ||--o{ customer_addresses : governorate_id
  governorates ||--o{ orders : governorate_id
  carts ||--o{ cart_items : cart_id
  product_variants ||--o{ cart_items : product_variant_id
  orders ||--o{ order_lines : order_id
  orders ||--o{ payments : order_id
  orders ||--o{ return_requests : order_id
  orders ||--o{ order_status_histories : order_id
  orders ||--o{ order_notes : order_id
  product_variants ||--o{ order_lines : product_variant_id
  order_lines ||--o{ order_allocations : order_line_id
  batches ||--o{ order_allocations : batch_id
```

تسويق وجرد ومحتوى.

Marketing, stocktake, and content.

```mermaid
erDiagram
  coupons ||--o{ coupon_scopes : coupon_id
  coupons ||--o{ coupon_redemptions : coupon_id
  orders ||--o| coupon_redemptions : order_id
  coupons ||--o{ orders : coupon_id
  flash_sales ||--o{ flash_sale_items : flash_sale_id
  product_variants ||--o{ flash_sale_items : product_variant_id
  flash_sale_items ||--o{ order_lines : flash_sale_item_id
  admins ||--o{ stocktake_sessions : admin_id
  stocktake_sessions ||--o{ stocktake_lines : stocktake_session_id
  batches ||--o{ stocktake_lines : batch_id
  pages {
    string key
  }
  faqs {
    int sort_order
  }
  store_settings {
    int id
  }
  admin_notifications {
    string type
  }
```

---

## 8. Core Business Flows

خمسة تدفقات مرتبة بأثرها على المال والمخزون. كل تدفق يشرح الغرض، ثم الخطوات، ثم الرسمين.

Five flows, ordered by how directly they move money and stock. Each one states the purpose, the steps, and both diagrams.

### 8.1 Place an order

#### العربية

**الغرض.** تحويل سلة إلى طلب مدفوع عند الاستلام فورًا، أو طلب بانتظار البطاقة مع حجز مخزون وعروض.

**المحفز.** `POST /api/v1/orders`.

**الطلب.** جسم JSON فيه `payment_method` (`cod` أو `paymob`)، وعنوان أو `address_id` للعميل، واختياريًا `coupon_code` و`save_address`. الترويسات: `Idempotency-Key` و`X-Cart-Token`. الرمز اختياري.

**المصادقة.** لا middleware `auth`. `OptionalCustomer` يربط العميل أو يترك الطلب ضيفًا. حد المعدل `orders`: 10 في الدقيقة لكل IP.

**التحقق.** المفتاح وترويسة السلة. الطريقة ضمن القيمتين. `store_settings.cod_enabled` أو `paymob_enabled`. السلة موجودة وغير منتهية وغير فارغة. المتغير نشط والمنتج `active`. موبايل `01` ثم 9 أرقام. البريد مطلوب لـ Paymob. كوبون السلة وكوبون الجسم إن اختلفا يرميان `coupon_limit`. المخزون الناقص يرمي `stock_unavailable` ويرجع المعاملة.

**المتحكم.** `OrderController::store` → `PlaceOrder::handle`.

**المنطق.** `IdempotencyStore::replay` قبل أي كتابة. داخل المعاملة: `lockForUpdate` على السلة، `CatalogGateway::variantSnapshot`، `MarketingGateway::bindCheckout` و`priceLines`، `ShippingGateway::quote`، قفل صف `store_settings` رقم 1، `nextNumber()`، إنشاء الطلب والسطور، `InventoryGateway::reserve`، `reservePromotions`، ثم `commit` و`commitPromotions` لطريقة `cod` فقط. تُحذف بنود السلة داخل المعاملة حتى لـ Paymob. بعد الالتزام، Paymob يُستدعى. فشله معاملة تحرير منفصلة.

**قاعدة البيانات.** إدخال `orders` و`order_lines` و`order_allocations` و`stock_movements` و`payments`، وتحديث `batches.qty_reserved`، وربما `qty_on_hand` في COD، وصف `coupon_redemptions`، وتحديث `flash_sale_items`، وحذف `cart_items`. رقم الطلب: `HT-` + تاريخ القاهرة `Ymd` + تسلسل من 6 خانات، بقفل صفوف نفس اليوم.

**خارجي.** Paymob فقط عند `paymob`: مصادقة، إنشاء طلب، مفتاح دفع، ورابط iframe (`PaymobClient::iframeFor`). لا بريد عند إنشاء الطلب.

**أحداث وطابور وكاش.** لا حدث Laravel ولا Job. الكاش لا يُمسح هنا. كمية الكتالوج المعروضة قد تتخلف حتى 15 ثانية (`catalog:qty:{id}`).

**الرد.** 201: `number`, `status`, `payment_status`, `payment_method`, `total_piasters`, و`payment.iframe_url` أو `null`. COD: الحالة `confirmed` والدفع `cod_pending`. Paymob: الحالة `pending_payment` والدفع `pending`، و`reservation_expires_at = now + reservation_minutes` (البذرة 15).

**أخطاء.** 422 تحقق أو دفع متوقف أو تعذر بدء الدفع. 404 سلة أو عنوان محفوظ غير موجود. 409 مخزون أو تعارض مفتاح تكرار. 429 معدل. إعادة نفس المفتاح والجسم ترجع الجسم المخزن بلا طلب ثانٍ، وهذا يحدث فقط إذا اكتمل `IdempotencyStore::store`. فشل قبل الحفظ لا يكتب المفتاح.

**تفاصيل حساب ظاهرة في الكود.** `merchandise_subtotal_piasters` هو مجموع `unit_sale * qty` بعد سعر الفلاش. `flash_discount_piasters` يُخزن منفصلًا. كوبون `free_shipping` يصفر الرسوم وينسخ الرسوم الأصلية إلى `coupon_discount_piasters`، بينما `total_piasters` لا يطرح `summary['coupon_discount']` لأن قيمته صفر في هذا النوع. كوبون النسبة أو المبلغ الثابت يُطرح مرة من الإجمالي ويوزَّع على السطور.

#### English

**Purpose.** Turn a cart into an order that is confirmed immediately for cash on delivery, or waiting for a card payment with stock and promotions reserved.

**Trigger.** `POST /api/v1/orders`.

**Request.** JSON with `payment_method` (`cod` or `paymob`), an address or a customer `address_id`, and optional `coupon_code` and `save_address`. Headers: `Idempotency-Key` and `X-Cart-Token`. The bearer token is optional.

**Authentication.** There is no `auth` middleware. `OptionalCustomer` attaches a customer or leaves a guest order. The `orders` limiter allows 10 requests per minute per IP.

**Validation.** The key and cart header are required. The method must be one of the two values. `store_settings.cod_enabled` or `paymob_enabled` must allow it. The cart must exist, be unexpired, and be non-empty. The variant must be active and the product `active`. Mobile must match `01` plus 9 digits. Email is required for Paymob. A cart coupon and a body coupon that differ throw `coupon_limit`. Missing stock throws `stock_unavailable` and rolls the transaction back.

**Controller.** `OrderController::store` calls `PlaceOrder::handle`.

**Logic.** `IdempotencyStore::replay` runs before any write. Inside the transaction: `lockForUpdate` on the cart, `CatalogGateway::variantSnapshot`, `MarketingGateway::bindCheckout` and `priceLines`, `ShippingGateway::quote`, a lock on `store_settings` row 1, `nextNumber()`, order and line inserts, `InventoryGateway::reserve`, `reservePromotions`, then `commit` and `commitPromotions` only for `cod`. Cart items are deleted inside the transaction, including for Paymob. After commit, Paymob is called. Its failure opens a separate release transaction.

**Database.** Inserts `orders`, `order_lines`, `order_allocations`, `stock_movements`, and `payments`. Updates `batches.qty_reserved`, and `qty_on_hand` for COD. May insert `coupon_redemptions` and update `flash_sale_items`. Deletes `cart_items`. The number is `HT-` plus the Cairo `Ymd` date plus a 6-digit sequence, after locking that day’s rows.

**External.** Paymob only for `paymob`: auth token, ecommerce order, payment key, and iframe URL (`PaymobClient::iframeFor`). Order creation sends no mail.

**Events, jobs, cache.** No Laravel event and no job. This path does not forget cache keys. Displayed catalog quantity can lag for up to 15 seconds (`catalog:qty:{id}`).

**Response.** HTTP 201 with `number`, `status`, `payment_status`, `payment_method`, `total_piasters`, and `payment.iframe_url` or `null`. COD status is `confirmed` and payment status `cod_pending`. Paymob status is `pending_payment` and payment status `pending`, with `reservation_expires_at = now + reservation_minutes` (the seed uses 15).

**Errors.** 422 for validation, a disabled method, or a payment that could not start. 404 for a missing cart or saved address. 409 for stock or an idempotency conflict. 429 for the rate limit. Replaying the same key and body returns the stored body and does not create a second order, and that happens only after `IdempotencyStore::store` has run. A failure before that store does not write the key.

**Totals, as the code computes them.** `merchandise_subtotal_piasters` is the sum of `unit_sale * qty` after the flash price. `flash_discount_piasters` is stored beside it. A `free_shipping` coupon zeroes the fee and copies the original fee into `coupon_discount_piasters`. `total_piasters` does not subtract `summary['coupon_discount']` in that case because the summary discount is 0. A percent or fixed coupon is subtracted once from the total and spread across the lines.

الخطوات من وجهة نظر الأعمال: السلة تُقفل حتى لا يُباع محتواها مرتين معًا، السعر يُحسب من الكتالوج والعروض لا من رقم يرسله العميل، المخزون يُحجز قبل حفظ الرد، وPaymob يُنادى فقط بعد حفظ الطلب لأن معرف التاجر يجب أن يوجد أولًا.

From the business point of view: the cart is locked so its contents are not sold twice at once, the price comes from the catalog and promotions rather than from a number the client sends, stock is reserved before the response is stored, and Paymob is called only after the order exists because the merchant reference has to exist first.

```mermaid
flowchart TD
  startNode[POST /api/v1/orders] --> headers{Key and cart token?}
  headers -->|no| e422[422 validation_error]
  headers -->|yes| replay{Same idempotency row?}
  replay -->|same hash| stored[Return stored body]
  replay -->|different hash| e409[409 idempotency_conflict]
  replay -->|missing| tx[DB transaction]
  tx --> cartLock[Lock cart]
  cartLock --> price[Price and quote]
  price --> reserve[Reserve stock and promotions]
  reserve --> method{payment_method}
  method -->|cod| commit[Commit stock and promotions]
  method -->|paymob| hold[Leave reservation]
  commit --> clear[Delete cart items and commit]
  hold --> clear
  clear --> pay{paymob?}
  pay -->|no| saveKey[Store idempotency 201]
  pay -->|yes| iframe[PaymobClient iframeFor]
  iframe -->|throws| release[Release and set payment_failed]
  release --> ePay[422 Payment could not be started]
  iframe -->|url| saveKey
```

```mermaid
sequenceDiagram
  participant Client
  participant OrderController
  participant PlaceOrder
  participant IdempotencyStore
  participant Marketing as MarketingGateway
  participant Inventory as InventoryGateway
  participant Paymob as PaymobClient
  participant MySQL
  Client->>OrderController: POST /orders
  OrderController->>PlaceOrder: handle
  PlaceOrder->>IdempotencyStore: replay
  IdempotencyStore->>MySQL: select idempotency_keys
  PlaceOrder->>MySQL: begin and lock cart
  PlaceOrder->>Marketing: priceLines and reservePromotions
  PlaceOrder->>Inventory: reserve
  alt cod
    PlaceOrder->>Inventory: commit
    PlaceOrder->>Marketing: commitPromotions
  end
  PlaceOrder->>MySQL: insert order payment and delete cart items
  PlaceOrder->>MySQL: commit
  opt paymob
    PlaceOrder->>Paymob: iframeFor
    Paymob-->>PlaceOrder: iframe URL or exception
  end
  PlaceOrder->>IdempotencyStore: store
  OrderController-->>Client: 201 JSON
```

الملفات: `app/Modules/Orders/Http/Controllers/Public/OrderController.php` (`store`)، `app/Modules/Orders/Actions/PlaceOrder.php` (`handle`, `address`, `nextNumber`)، `app/Modules/Inventory/Services/InventoryGateway.php` (`reserve`, `commit`)، `app/Modules/Marketing/Services/MarketingGateway.php` (`priceLines`, `reservePromotions`, `commitPromotions`)، `app/Modules/Payments/Services/PaymobClient.php` (`iframeFor`)، `app/Shared/Idempotency/IdempotencyStore.php`.

Files: `app/Modules/Orders/Http/Controllers/Public/OrderController.php` (`store`), `app/Modules/Orders/Actions/PlaceOrder.php` (`handle`, `address`, `nextNumber`), `app/Modules/Inventory/Services/InventoryGateway.php` (`reserve`, `commit`), `app/Modules/Marketing/Services/MarketingGateway.php` (`priceLines`, `reservePromotions`, `commitPromotions`), `app/Modules/Payments/Services/PaymobClient.php` (`iframeFor`), `app/Shared/Idempotency/IdempotencyStore.php`.

### 8.2 Paymob webhook and reservation expiry

#### العربية

**الغرض.** تثبيت البيع بعد نجاح البطاقة، أو تحرير المخزون عند الفشل أو اختلاف المبلغ أو انتهاء مهلة الحجز.

**المحفز.** `POST /api/v1/payments/paymob/webhook`، أو كل دقيقة الأمر `reservations:release`.

**الطلب.** جسم Paymob فيه `obj`، والتوقيع في query أو الجسم باسم `hmac`. حد `webhook`: 60 في الدقيقة لكل IP. لا رمز أدمن.

**المصادقة.** `PaymobHmac::valid` يحسب HMAC-SHA512 على حقول مرتبة ويقارن بـ `hash_equals`. الفشل 401 ولا يكتب شيئًا. السر من `config('services.paymob.hmac_secret')` أي `PAYMOB_HMAC_SECRET`. القيمة غير مذكورة هنا.

**التحقق.** بعد التوقيع، يُبحث عن `payments.paymob_order_id` المطابق `obj.order.id`. غيابه يخرج من المعاملة ويرد 200 `ok` بلا تغيير. إذا كانت حالة الطلب `confirmed` أو حالة الدفع `review` أو الحالة ليست `pending_payment`، يخرج بلا تغيير. هذا يجعل تكرار معاملة مؤكدة بلا أثر.

**المتحكم.** `PaymobWebhookController` يستدعي `HandlePaymobWebhook`.

**المنطق.** داخل قفل الصف: إن كان `pending` في جسم Paymob، يحفظ `raw_callback` ويتوقف. إن نجح الدفع والمبلغ لا يساوي `total_piasters` أو العملة ليست `EGP`، يحرر المخزون والعروض ويضع `payment_status = review` ويبقي حالة الطلب `pending_payment`. إن نجح وتطابق المبلغ، `commit` ثم الحالة `confirmed` والدفع `paid` مع سطر في `order_status_histories`. وإلا تحرير والحالة `payment_failed`.

**الأمر.** `ReleaseReservations::handle` يختار `status = pending_payment` و`reservation_expires_at < now()`، يقفل الطلب، يعيد الفحص، يحرر، ويضع `payment_failed`. لا يستثني `payment_status = review`. لذلك طلب راجع بسبب اختلاف مبلغ قد يصبح `payment_failed` عندما تنتهي المهلة. تحرير المخزون للمرة الثانية آمن لأن `release` يتخطى التخصيص ذا الحالة `released`.

**قاعدة البيانات.** تحديث `orders` و`payments` و`batches` و`order_allocations` و`flash_sale_items` و`coupon_redemptions`.

**خارجي.** لا نداء صادر في الويبهوك. Paymob هو المتصل. فشل قاعدة البيانات أثناء المعاملة يرجع استثناء 500 حتى يعيد Paymob الإرسال. هذا سلوك Laravel الافتراضي عند استثناء غير ممسوك، لا معالج خاص مكتوب في `HandlePaymobWebhook`.

**الرد.** 200 `{status: ok}` حتى عند الطلب المجهول بعد توقيع صحيح، وعند التكرار.

#### English

**Purpose.** Commit the sale after a successful card payment, or release stock on failure, on an amount mismatch, or when the reservation window ends.

**Trigger.** `POST /api/v1/payments/paymob/webhook`, or the `reservations:release` command every minute.

**Request.** A Paymob body with `obj`, and the signature in the query or body as `hmac`. The `webhook` limiter allows 60 requests per minute per IP. There is no admin token.

**Authentication.** `PaymobHmac::valid` computes HMAC-SHA512 over an ordered field list and compares it with `hash_equals`. Failure returns 401 and writes nothing. The secret is `config('services.paymob.hmac_secret')`, from `PAYMOB_HMAC_SECRET`. The value is not copied here.

**Validation.** After the signature, the code looks up `payments.paymob_order_id` equal to `obj.order.id`. A miss leaves the transaction and returns 200 `ok` with no write. If the order status is `confirmed`, or the payment status is `review`, or the status is not `pending_payment`, it returns without changes. A repeated callback for an already confirmed order therefore has no effect.

**Controller.** `PaymobWebhookController` invokes `HandlePaymobWebhook`.

**Logic.** Under the row lock: if Paymob marks the object `pending`, the code stores `raw_callback` and stops. If success is true and the amount is not `total_piasters` or the currency is not `EGP`, it releases stock and promotions, sets `payment_status = review`, and leaves the order status at `pending_payment`. If success matches the amount, it commits, sets status `confirmed` and payment status `paid`, and inserts `order_status_histories`. Otherwise it releases and sets `payment_failed`.

**Command.** `ReleaseReservations::handle` selects `status = pending_payment` and `reservation_expires_at < now()`, locks the order, rechecks, releases, and sets `payment_failed`. It does not exclude `payment_status = review`. An order parked in review because of an amount mismatch can later become `payment_failed` when the window ends. A second inventory release is safe because `release` skips an allocation whose state is already `released`.

**Database.** Updates `orders`, `payments`, `batches`, `order_allocations`, `flash_sale_items`, and `coupon_redemptions`.

**External.** The webhook makes no outbound call. Paymob is the caller. A database failure inside the transaction becomes an uncaught exception and HTTP 500, so Paymob can retry. That is Laravel’s default for an unhandled exception. `HandlePaymobWebhook` has no special 500 branch.

**Response.** 200 `{status: ok}` for an unknown order after a valid signature, and for a duplicate.

الويبهوك لا يثق بجسم غير موقّع. بعد التوقيع، القفل يمنع معالجته مرتين في وقت واحد. الأمر المجدول يغطي العميل الذي أغلق صفحة الدفع.

The webhook does not trust an unsigned body. After the signature check, the lock stops two deliveries from being applied together. The scheduled command covers a customer who closed the payment page.

```mermaid
flowchart TD
  hook[POST webhook] --> sig{HMAC valid?}
  sig -->|no| u401[401 unauthenticated]
  sig -->|yes| lockPay[Lock payment and order]
  lockPay --> known{Payment row?}
  known -->|no| ok1[200 ok no write]
  known -->|yes| state{Already confirmed or review or not pending?}
  state -->|yes| ok2[200 ok no write]
  state -->|no| pending{obj.pending?}
  pending -->|yes| saveRaw[Save raw callback]
  pending -->|no| match{Success and amount EGP?}
  match -->|mismatch| review[Release and payment_status review]
  match -->|success| paid[Commit and status confirmed]
  match -->|failed| failed[Release and payment_failed]
  tick[reservations:release each minute] --> old[pending_payment past reservation_expires_at]
  old --> failed
```

```mermaid
sequenceDiagram
  participant Paymob
  participant Webhook as HandlePaymobWebhook
  participant Hmac as PaymobHmac
  participant Inventory as InventoryGateway
  participant Marketing as MarketingGateway
  participant MySQL
  Paymob->>Webhook: POST obj and hmac
  Webhook->>Hmac: valid
  alt bad signature
    Webhook-->>Paymob: 401
  else good signature
    Webhook->>MySQL: lock payment and order
    alt success and amount matches
      Webhook->>Inventory: commit
      Webhook->>Marketing: commitPromotions
      Webhook->>MySQL: status confirmed payment paid
    else failed or mismatch
      Webhook->>Inventory: release
      Webhook->>Marketing: releasePromotions
    end
    Webhook-->>Paymob: 200 ok
  end
```

الملفات: `app/Modules/Payments/Http/Controllers/Public/PaymobWebhookController.php`، `app/Modules/Payments/Actions/HandlePaymobWebhook.php`، `app/Modules/Payments/Services/PaymobHmac.php` (`concatenate`, `valid`)، `app/Console/Commands/ReleaseReservations.php` (`handle`).

Files: `app/Modules/Payments/Http/Controllers/Public/PaymobWebhookController.php`, `app/Modules/Payments/Actions/HandlePaymobWebhook.php`, `app/Modules/Payments/Services/PaymobHmac.php` (`concatenate`, `valid`), `app/Console/Commands/ReleaseReservations.php` (`handle`).

### 8.3 Cancel and return

#### العربية

**الغرض.** إيقاف طلب لم يخرج للتوصيل وإعادة المخزون، أو فتح استرجاع بعد التسليم بشرط العبوة المغلقة والمهلة.

**المحفز.**

- ضيف: `POST /api/v1/orders/{number}/cancellations` مع `mobile` و`reason`.
- عميل: `POST /api/v1/customer/orders/{number}/cancellations` و`POST .../returns`.
- أدمن: `PATCH /api/v1/admin/orders/{number}/status` و`POST /api/v1/admin/return-requests/{id}/decision`.

**المصادقة.** مسارات العميل: `auth:customer` و`ability:customer`. مسارات الأدمن: `auth:admin` و`ability:admin` و`permission:orders.manage,admin`. إلغاء الضيف بلا رمز، والموبايل يجب أن يطابق `guest_mobile` أو موبايل العميل، وإلا 404 حتى لا يكشف وجود الطلب.

**التحقق.** `reason` مطلوب. الاسترجاع يحتاج `unopened_ack` المنطقي. `OrderWorkflow::cancel` يسمح فقط بـ `confirmed` و`being_prepared`. غير ذلك 409 `invalid_status_transition`. الاسترجاع يحتاج `delivered`، وإقرارًا صحيحًا، و`delivered_at + return_window_hours` في المستقبل (البذرة 48 ساعة). العبوة المفتوحة: 422 `opened_not_returnable`. انتهاء المهلة: 422 `return_window_closed`.

**المتحكم.** `OrderController::cancelGuest` و`cancel` و`returnOrder`. `OrderAdminController::status` و`decide`.

**المنطق.** `cancel` يقفل الطلب، `InventoryGateway::release`، `MarketingGateway::releasePromotions`، يضبط الدفع: COD المعلق يصبح `unpaid`، والمدفوع أو المحصّل يصبح `refund_pending`. ينشئ `return_requests` من نوع `cancellation` وحالة `approved`. إن كان Paymob و`refund_pending` يستدعي `PaymobClient::refund` داخل المعاملة. `requestReturn` لا يحرر مخزونًا. يضع `return_requested`. `decideReturn` عند `approved` ينتقل إلى `returned` فيحرر المخزون هناك، ثم قد يستدعي الاسترداد. عند `rejected` يعود إلى `delivered` إذا كانت الحالة `return_requested`.

**قاعدة البيانات.** تحديث الطلب والدفع والتخصيصات والدفعات، وإدخال تاريخ الحالة و`return_requests`.

**خارجي.** `PaymobClient::refund` إلى `/api/acceptance/void_refund/refund` عندما يوجد `paymob_transaction_id`. فشل HTTP يحفظ `refund_pending` ويعيد false. نجاحه يضع `refunded`. إن لم يوجد معرف معاملة يعيد false بلا نداء.

**الرد.** غلاف `ApiResponse` فيه رقم الطلب والحالة.

**مسار بديل.** انتقال الأدمن إلى `cancelled` من `confirmed` أو `being_prepared` يستدعي `cancel` من داخل معاملة `transition`. Laravel يفتح savepoint للمعاملة الداخلية. `out_for_delivery` لا يملك انتقال إلغاء في الخريطة.

#### English

**Purpose.** Stop an order that is not yet out for delivery and put stock back, or open a return after delivery when the pack is unopened and the window is still open.

**Trigger.**

- Guest: `POST /api/v1/orders/{number}/cancellations` with `mobile` and `reason`.
- Customer: `POST /api/v1/customer/orders/{number}/cancellations` and `POST .../returns`.
- Admin: `PATCH /api/v1/admin/orders/{number}/status` and `POST /api/v1/admin/return-requests/{id}/decision`.

**Authentication.** Customer routes use `auth:customer` and `ability:customer`. Admin routes use `auth:admin`, `ability:admin`, and `permission:orders.manage,admin`. Guest cancellation has no token. The mobile must match `guest_mobile` or the customer mobile, or the response is 404 so the endpoint does not reveal that the order exists.

**Validation.** `reason` is required. A return needs boolean `unopened_ack`. `OrderWorkflow::cancel` allows only `confirmed` and `being_prepared`. Anything else is 409 `invalid_status_transition`. A return needs `delivered`, a true acknowledgement, and `delivered_at + return_window_hours` still in the future (the seed uses 48 hours). An opened pack is 422 `opened_not_returnable`. A closed window is 422 `return_window_closed`.

**Controller.** `OrderController::cancelGuest`, `cancel`, and `returnOrder`. `OrderAdminController::status` and `decide`.

**Logic.** `cancel` locks the order, calls `InventoryGateway::release` and `MarketingGateway::releasePromotions`, and sets payment status: pending COD becomes `unpaid`, and a collected or paid order becomes `refund_pending`. It inserts a `return_requests` row of type `cancellation` and status `approved`. For Paymob with `refund_pending` it calls `PaymobClient::refund` inside the transaction. `requestReturn` does not release stock. It sets `return_requested`. `decideReturn` with `approved` moves to `returned`, which releases stock, and may then call refund. `rejected` moves back to `delivered` when the status is `return_requested`.

**Database.** Updates the order, payments, allocations, and batches. Inserts status history and `return_requests`.

**External.** `PaymobClient::refund` posts to `/api/acceptance/void_refund/refund` when `paymob_transaction_id` exists. A failed HTTP response stores `refund_pending` and returns false. Success sets `refunded`. Missing a transaction id returns false with no call.

**Response.** An `ApiResponse` envelope with the order number and status.

**Alternate path.** An admin transition to `cancelled` from `confirmed` or `being_prepared` calls `cancel` from inside `transition`’s transaction. Laravel opens a savepoint for the inner transaction. `out_for_delivery` has no cancel edge in the map.

```mermaid
flowchart TD
  req[Cancel or return request] --> who{Caller}
  who -->|guest| mobile{Mobile matches?}
  mobile -->|no| missing[404 not_found]
  mobile -->|yes| cancel
  who -->|customer| owns{owns order?}
  owns -->|no| missing
  owns -->|yes| kind{cancel or return}
  who -->|admin status| kind
  kind -->|cancel| allowed{confirmed or being_prepared?}
  allowed -->|no| bad[409 invalid_status_transition]
  allowed -->|yes| rel[Release stock and promotions]
  rel --> payState[Update payment status]
  payState --> refund{Paymob refund_pending?}
  refund -->|yes| paymob[PaymobClient refund]
  kind -->|return| delivered{delivered and unopened and window?}
  delivered -->|no| retErr[409 or 422]
  delivered -->|yes| asked[status return_requested]
  asked --> decision{Admin decision}
  decision -->|approved| returned[status returned and release stock]
  decision -->|rejected| back[status delivered]
```

```mermaid
sequenceDiagram
  participant Client
  participant Controller as OrderController or OrderAdminController
  participant Workflow as OrderWorkflow
  participant Inventory as InventoryGateway
  participant Paymob as PaymobClient
  Client->>Controller: cancel or return or decision
  Controller->>Workflow: cancel or requestReturn or decideReturn
  alt cancel
    Workflow->>Inventory: release
    Workflow->>Paymob: refund when Paymob and refund_pending
  else return request
    Workflow->>Workflow: status return_requested no stock change
  else approved decision
    Workflow->>Inventory: release inside transition to returned
    Workflow->>Paymob: refund when paid Paymob
  end
  Controller-->>Client: order number and status
```

الملفات: `app/Modules/Orders/Actions/OrderWorkflow.php` (`cancel`, `requestReturn`, `transition`, `decideReturn`)، `app/Modules/Payments/Services/PaymobClient.php` (`refund`).

Files: `app/Modules/Orders/Actions/OrderWorkflow.php` (`cancel`, `requestReturn`, `transition`, `decideReturn`), `app/Modules/Payments/Services/PaymobClient.php` (`refund`).

### 8.4 Cart, coupon, and flash price

#### العربية

**الغرض.** تجميع الكميات قبل الحجز، وإظهار سعر الفلاش والكوبون، ومنع كوبون ثانٍ.

**المحفز.** مسارات `app/Modules/Cart/Routes/api.php`: إنشاء السلة، قراءتها، إضافة بند، تعديل كمية، حذف، عرض شحن، تطبيق كوبون، إزالة كوبون. عامة. الهوية للدمج تأتي من تسجيل الدخول لا من هذه المسارات.

**التحقق.** `CartService::find` يرفض السلة الغائبة أو `expires_at` الماضي بـ 404. إضافة بند تستدعي `variantSnapshot` (404 إذا غاب المتغير) و`assertCanAdd`. تطبيق كوبون يستدعي `priceLines`، والكوبون غير الصالح يرمي `coupon_invalid` أو `coupon_minimum` ويعيد `coupon_code` السابق. كوبون مختلف عن المخزن يرمي `coupon_limit`.

**المنطق.** `create` يكتب رمزًا بـ `bin2hex(random_bytes(32))`. كل لمس يمدد الصلاحية 30 يومًا (`touch`). `priceLines` يبحث عن فلاش سيل نشط يغطي الكمية. `sold_out_behavior = show_sold_out` يمنع الشراء إذا لم تكف الكمية المخصصة (`qty_allocated - qty_sold - qty_reserved`). `revert_price` يسقط الخصم ويعود لسعر المتغير عندما لا تغطي الكمية. الكوبون يُطبّع بـ `ArabicNormalizer` ويُقارن مع `code_norm`. الأنواع: `percent` و`fixed` و`free_shipping`. النطاقات `include` أو `exclude` على منتج أو تصنيف أو براند في `coupon_scopes`. `withinLimits` يفحص `usage_limit` و`usage_limit_per_customer` (تفاصيل العد في `MarketingGateway`). الدمج في `CartService::merge` يقفل سلة العميل الأخرى. إن كانت فارغة تُحذف وتُنسب سلة الضيف. وإلا تُجمع الكميات ويُحذف ضيف.

**قاعدة البيانات.** `carts` و`cart_items`. لا تخصيص مخزون.

**الرد.** `CartService::present`: البنود والمجموع وخصم الفلاش والكوبون. حقول الشحن والإجمالي في هذا الرد `null` حتى مسار عرض الشحن، الذي يرجع كائن `ShippingGateway::quote`.

**كاش.** لا كاش للسلة. سعر الفلاش العام `marketing:flash-today` لمدة 60 ثانية يُستخدم في بطاقة المنتج عبر `overlayCard`، بينما تسعير السلة يستدعي `dealsFor` من القاعدة مباشرة (مسار `priceLines` لا يقرأ ذلك المفتاح).

#### English

**Purpose.** Collect quantities before any reservation, show the flash price and the coupon, and refuse a second coupon.

**Trigger.** Routes in `app/Modules/Cart/Routes/api.php`: create, read, add a line, set a quantity, delete, quote shipping, apply a coupon, remove a coupon. They are public. Identity for a merge comes from login, not from these routes.

**Validation.** `CartService::find` returns 404 when the cart is missing or `expires_at` is past. Adding a line calls `variantSnapshot` (404 when the variant is missing) and `assertCanAdd`. Applying a coupon calls `priceLines`. An invalid coupon throws `coupon_invalid` or `coupon_minimum` and restores the previous `coupon_code`. A different coupon from the stored one throws `coupon_limit`.

**Logic.** `create` writes `bin2hex(random_bytes(32))`. Every touch extends expiry by 30 days (`touch`). `priceLines` looks for an active flash sale that covers the quantity. `sold_out_behavior = show_sold_out` blocks the purchase when allocated quantity is short (`qty_allocated - qty_sold - qty_reserved`). `revert_price` drops the discount and uses the variant price when the allocation does not cover the line. The coupon is normalized with `ArabicNormalizer` and compared to `code_norm`. Types are `percent`, `fixed`, and `free_shipping`. Scopes are `include` or `exclude` on a product, category, or brand in `coupon_scopes`. `withinLimits` checks `usage_limit` and `usage_limit_per_customer`. `CartService::merge` locks the customer’s other cart. An empty one is deleted and the guest cart is attached. Otherwise quantities are summed and the guest cart is deleted.

**Database.** `carts` and `cart_items`. No stock allocation.

**Response.** `CartService::present` returns lines, merchandise, flash discount, and coupon discount. Shipping and grand total in that payload are `null` until the quote route, which returns the `ShippingGateway::quote` object.

**Cache.** The cart is not cached. The public flash list `marketing:flash-today` lasts 60 seconds and is used on the product card through `overlayCard`. Cart pricing calls `dealsFor` against the database. `priceLines` does not read that cache key.

```mermaid
flowchart TD
  add[POST /cart/items] --> snap[CatalogGateway variantSnapshot]
  snap --> cap[MarketingGateway assertCanAdd]
  cap --> row[Insert or increase cart_items]
  row --> extend[expires_at plus 30 days]
  coupon[POST /cart/coupon] --> one{Another coupon stored?}
  one -->|yes| limit[422 coupon_limit]
  one -->|no| price[priceLines]
  price -->|invalid| keep[Restore previous code and throw]
  price -->|ok| save[Save carts.coupon_code]
  login[AuthService register or login] --> merge[CartService merge]
  merge --> lock[Lock the other customer cart]
```

```mermaid
sequenceDiagram
  participant Client
  participant CartController
  participant CartService
  participant Catalog as CatalogGateway
  participant Marketing as MarketingGateway
  Client->>CartController: POST /cart/items
  CartController->>CartService: addItem
  CartService->>Catalog: variantSnapshot
  CartService->>Marketing: assertCanAdd
  CartService->>CartService: touch expires_at
  CartController-->>Client: cart presentation
  Client->>CartController: POST /cart/coupon
  CartController->>CartService: applyCoupon
  CartService->>Marketing: priceLines
  Marketing-->>CartService: summary or BusinessException
```

الملفات: `app/Modules/Cart/Http/Controllers/Public/CartController.php`، `app/Modules/Cart/Services/CartService.php`، `app/Modules/Marketing/Services/MarketingGateway.php` (`priceLines`, `assertCanAdd`, `normalizeCode`)، `app/Modules/Shipping/Services/ShippingGateway.php` (`quote`).

Files: `app/Modules/Cart/Http/Controllers/Public/CartController.php`, `app/Modules/Cart/Services/CartService.php`, `app/Modules/Marketing/Services/MarketingGateway.php` (`priceLines`, `assertCanAdd`, `normalizeCode`), `app/Modules/Shipping/Services/ShippingGateway.php` (`quote`).

### 8.5 Inventory expiry, alerts, and stocktake

#### العربية

**الغرض.** إخراج الكمية المنتهية من المتاح، وتنبيه الأدمن، ومطابقة العد الفعلي مع النظام.

**المحفز.**

- `inventory:expire-batches` يوميًا 00:10 بتوقيت `Africa/Cairo`.
- `inventory:alerts` يوميًا 08:00 بنفس المنطقة.
- أدمن بصلاحية `inventory.manage`: `POST /api/v1/admin/stocktakes` ثم `POST /admin/stocktakes/{id}/lines` ثم `POST /admin/stocktakes/{id}/post`.
- حركات يدوية: `POST /api/v1/admin/batches/{id}/movements` عبر `InventoryAdminController::storeMovement`.

**المنطق.** `InventoryMaintenance::expireBatches` يختار دفعة `expires_on` قبل اليوم و`qty_on_hand > 0` و`qty_reserved = 0`، يقفلها، يكتب حركة `expired` بفرق سالب، ويصفر `qty_on_hand`، ويمسح `catalog:qty:{variant}`. دفعة ما زال عليها حجز تُترك. `raiseAlerts` ينشئ `admin_notifications` للصلاحية خلال 30 و60 و90 يومًا (`expiry_30` و`expiry_60` و`expiry_90`) ولنقص دون `reorder_qty` (`low_stock`). الفريد اليومي يمنع التكرار. البريد يُرسل إذا `config('mail.default') === 'smtp'` إلى كل `admins.email`. فشل البريد يُبتلع والتنبيه يبقى.

**الجرد.** `StocktakeService::post` يقفل الجلسة. الحالة يجب أن تكون `open`. لكل بند يقفل الدفعة، والفرق بين `counted_qty` و`system_qty` يصبح حركة `adjustment` ويحدّث `qty_on_hand`. الجلسة تصبح `posted`.

**الرد.** أوامر Artisan تطبع عددًا وترجع نجاحًا. مسارات الأدمن غلاف JSON. لا يوجد مسار عام لهذه العمليات.

#### English

**Purpose.** Remove expired quantity from what can be sold, warn admins, and align a physical count with the system.

**Trigger.**

- `inventory:expire-batches` daily at 00:10 in `Africa/Cairo`.
- `inventory:alerts` daily at 08:00 in the same timezone.
- An admin with `inventory.manage`: `POST /api/v1/admin/stocktakes`, then `POST /admin/stocktakes/{id}/lines`, then `POST /admin/stocktakes/{id}/post`.
- Manual movements: `POST /api/v1/admin/batches/{id}/movements` through `InventoryAdminController::storeMovement`.

**Logic.** `InventoryMaintenance::expireBatches` selects a batch whose `expires_on` is before today, with `qty_on_hand > 0` and `qty_reserved = 0`, locks it, writes an `expired` movement with a negative delta, sets `qty_on_hand` to 0, and forgets `catalog:qty:{variant}`. A batch that still has a reservation is left alone. `raiseAlerts` inserts `admin_notifications` for expiry inside 30, 60, and 90 days (`expiry_30`, `expiry_60`, `expiry_90`) and for available quantity below `reorder_qty` (`low_stock`). The daily unique key blocks duplicates. Mail is sent when `config('mail.default') === 'smtp'` to every `admins.email`. A mail failure is swallowed and the notification row remains.

**Stocktake.** `StocktakeService::post` locks the session. The status must be `open`. For each line it locks the batch. The difference between `counted_qty` and `system_qty` becomes an `adjustment` movement and updates `qty_on_hand`. The session becomes `posted`.

**Response.** The Artisan commands print a count and return success. Admin routes return the JSON envelope. There is no public route for these operations.

```mermaid
flowchart TD
  midnight[inventory:expire-batches] --> pick[Unreserved expired batches]
  pick --> zero[Movement expired and qty_on_hand 0]
  morning[inventory:alerts] --> windows[expiry_30 expiry_60 expiry_90]
  morning --> low[low_stock below reorder_qty]
  windows --> note[admin_notifications unique per day]
  low --> note
  note --> smtp{mailer is smtp?}
  smtp -->|yes| mail[AdminAlertMail]
  smtp -->|no| stored[Row only]
  admin[POST stocktakes id post] --> lock[Lock session and batches]
  lock --> adj[Movement adjustment]
  adj --> posted[status posted]
```

```mermaid
sequenceDiagram
  participant Scheduler
  participant Expire as ExpireBatches
  participant Alerts as InventoryAlerts
  participant Maintenance as InventoryMaintenance
  participant Mail
  participant Admin
  participant Stock as StocktakeService
  Scheduler->>Expire: daily 00:10 Africa/Cairo
  Expire->>Maintenance: expireBatches
  Scheduler->>Alerts: daily 08:00 Africa/Cairo
  Alerts->>Maintenance: raiseAlerts
  Maintenance->>Mail: send when smtp
  Admin->>Stock: post stocktake
  Stock->>Stock: lockForUpdate and adjustment movement
```

الملفات: `app/Modules/Inventory/Services/InventoryMaintenance.php`، `app/Modules/Inventory/Services/StocktakeService.php`، `app/Console/Commands/ExpireBatches.php`، `app/Console/Commands/InventoryAlerts.php`، `app/Modules/Inventory/Mail/AdminAlertMail.php`، `routes/console.php`.

Files: `app/Modules/Inventory/Services/InventoryMaintenance.php`, `app/Modules/Inventory/Services/StocktakeService.php`, `app/Console/Commands/ExpireBatches.php`, `app/Console/Commands/InventoryAlerts.php`, `app/Modules/Inventory/Mail/AdminAlertMail.php`, `routes/console.php`.

---

## 9. Entity Lifecycle and State Management

### العربية

الحالات التالية موجودة في الكود. لا تُعرض حالات مقترحة كأنها منفَّذة.

**طلب** `orders.status`**.** القيم التي يكتبها الكود: `pending_payment`, `confirmed`, `being_prepared`, `out_for_delivery`, `delivered`, `return_requested`, `returned`, `cancelled`, `payment_failed`. خريطة الأدمن في `OrderWorkflow::transition`:

| من | إلى |
|---|---|
| `confirmed` | `being_prepared`, `cancelled` |
| `being_prepared` | `out_for_delivery`, `cancelled` |
| `out_for_delivery` | `delivered` |
| `delivered` | `return_requested` |
| `return_requested` | `returned`, `delivered` |

`pending_payment` و`payment_failed` ليستا في الخريطة. خروجهما يتم بالويبهوك أو `reservations:release` أو فشل `iframeFor`. إنشاء COD يبدأ من `confirmed` مباشرة.

**دفع** `orders.payment_status` **و**`payments.status`**.** القيم المكتوبة: `cod_pending`, `pending`, `paid`, `failed`, `review`, `unpaid`, `refund_pending`, `refunded`, `cod_collected`. تحصيل COD في `OrderAdminController::collectCod` يشترط الطريقة `cod` والحالة `cod_pending`، والصلاحية `payments.view` لا `orders.manage`. لا يغيّر `orders.status`.

**تخصيص** `order_allocations.state`**.** `reserved` ثم `committed` عند التثبيت، أو `released` عند التحرير. `release` لصف `committed` يعيد الكمية إلى `qty_on_hand` ولا يلمس `qty_reserved`.

**كوبون** `coupon_redemptions.status`**.** `reserved` عند إنشاء الطلب، `consumed` عند التثبيت، `released` عند التحرير.

**فلاش** `flash_sales.status`**.** التعداد: `draft`, `scheduled`, `active`, `ended`. `SyncFlashSales` ينقل `scheduled` إلى `active` عندما تبدأ النافذة، و`scheduled` أو `active` إلى `ended` عند `ends_at` إذا كان `stopped_at` فارغًا. `MarketingAdminController::stopFlashSale` يضع `ended` و`stopped_at` فورًا.

**منتج** `products.status`**.** `draft`, `active`, `hidden`. المتجر العام يقرأ `active` فقط. `hideOrDelete` قد يحذف الصف أو يخفيه.

**جرد** `stocktake_sessions.status`**.** `open` ثم `posted`. لا انتقال عكسي في الكود.

**استرجاع** `return_requests.status`**.** `pending` ثم `approved` أو `rejected`. إلغاء العميل أو الضيف ينشئ صفًا `approved` مباشرة ونوعه `cancellation`.

### English

The states below are the ones the code writes. Proposed states are not drawn as if they were implemented.

**Order** `orders.status`**.** Values the code writes: `pending_payment`, `confirmed`, `being_prepared`, `out_for_delivery`, `delivered`, `return_requested`, `returned`, `cancelled`, `payment_failed`. The admin map in `OrderWorkflow::transition` is:

| From | To |
|---|---|
| `confirmed` | `being_prepared`, `cancelled` |
| `being_prepared` | `out_for_delivery`, `cancelled` |
| `out_for_delivery` | `delivered` |
| `delivered` | `return_requested` |
| `return_requested` | `returned`, `delivered` |

`pending_payment` and `payment_failed` are not in that map. They change through the webhook, `reservations:release`, or a failed `iframeFor`. A COD order is created already `confirmed`.

**Payment** `orders.payment_status` **and** `payments.status`**.** Written values: `cod_pending`, `pending`, `paid`, `failed`, `review`, `unpaid`, `refund_pending`, `refunded`, `cod_collected`. `OrderAdminController::collectCod` requires method `cod` and status `cod_pending`, and the permission is `payments.view`, not `orders.manage`. It does not change `orders.status`.

**Allocation** `order_allocations.state`**.** `reserved`, then `committed` on commit, or `released` on release. `release` of a `committed` row adds the quantity back to `qty_on_hand` and does not touch `qty_reserved`.

**Coupon** `coupon_redemptions.status`**.** `reserved` when the order is created, `consumed` on commit, `released` on release.

**Flash sale** `flash_sales.status`**.** The enum is `draft`, `scheduled`, `active`, `ended`. `SyncFlashSales` moves `scheduled` to `active` when the window starts, and `scheduled` or `active` to `ended` when `ends_at` passes and `stopped_at` is null. `MarketingAdminController::stopFlashSale` sets `ended` and `stopped_at` immediately.

**Product** `products.status`**.** `draft`, `active`, `hidden`. The public catalog reads `active` only. `hideOrDelete` may delete the row or hide it.

**Stocktake** `stocktake_sessions.status`**.** `open`, then `posted`. The code has no reverse transition.

**Return request** `return_requests.status`**.** `pending`, then `approved` or `rejected`. A customer or guest cancellation inserts an `approved` row of type `cancellation` immediately.

حالة الطلب. `review` حالة دفع وليست حالة طلب، لذلك ليست عقدة هنا.

Order status. `review` is a payment status, not an order status, so it is not a node here.

```mermaid
stateDiagram-v2
  [*] --> confirmed: COD place
  [*] --> pending_payment: Paymob place
  pending_payment --> confirmed: webhook amount matches
  pending_payment --> payment_failed: webhook failure or reservations release or iframe failure
  confirmed --> being_prepared: admin
  being_prepared --> out_for_delivery: admin
  out_for_delivery --> delivered: admin
  delivered --> return_requested: customer or admin
  return_requested --> returned: decision approved
  return_requested --> delivered: decision rejected
  confirmed --> cancelled: customer guest or admin
  being_prepared --> cancelled: customer guest or admin
```

```mermaid
stateDiagram-v2
  [*] --> reserved: InventoryGateway reserve
  reserved --> committed: commit
  reserved --> released: release before commit
  committed --> released: release after delivery return or cancel of a committed order
```

```mermaid
stateDiagram-v2
  [*] --> draft
  draft --> scheduled: admin save when dates are in the future
  scheduled --> active: flash-sales sync-status
  scheduled --> ended: window ended or stop
  active --> ended: window ended or stop
```

انتقالات `draft` إلى `scheduled` تعتمد على ما يحفظه `MarketingAdminController` في حقول التاريخ و`status`. الأمر المجدول لا ينقل `draft`. إن اختلفت قيمة ابتدائية يكتبها نموذج الحفظ عن هذا الرسم، فالمصدر هو `saveFlash` في ذلك المتحكم. الفحص هنا يؤكد `stopFlashSale` والأمر `SyncFlashSales` فقط كانتقالات آلية.

Moves from `draft` to `scheduled` depend on the dates and `status` saved by `MarketingAdminController`. The scheduler does not move `draft`. If the save method writes a different initial status, that method is the source. This inspection confirms `stopFlashSale` and `SyncFlashSales` as the automatic edges.

---

## 10. Background Processing and Integrations

### العربية

**Jobs.** الصنف الوحيد: `App\Modules\Catalog\Jobs\ImportProducts`. يُرسَل من `ProductExchangeController::import` بعد `ProductSheet::classify`. الصفوف المرفوضة ترجع في الرد فورًا ولا تدخل المهمة. الصفوف المقبولة تُنفذ في `ProductWriter::import` كل صف على حدة، ثم `CatalogReader::bump` ومسح `catalog:product:{id}`. الطابور المعلن `database`. عامل Docker يعيد المحاولة 3 مرات ثم `failed_jobs`. الاختبارات تضبط `QUEUE_CONNECTION=sync` في `phpunit.xml`، فالاستيراد أثناء الاختبار يتم في الطلب نفسه. لا `$tries` على الصنف. فشل منتصف المهمة يترك الصفوف التي التزمت قبل الاستثناء. لا معاملة واحدة حول كل الصفوف في `handle`.

**Queues.** جدول `jobs` من `database/migrations/0001_01_01_000002_create_jobs_table.php`. الإعداد `config/queue.php` الافتراضي `env('QUEUE_CONNECTION', 'database')`. Redis معرف كاتصال طابور ممكن في ملف الإعداد، و`.env.example` يختار `database`.

**Events وListeners.** لا أصناف أحداث ولا مستمعين في `app/`.

**Notifications.** `CustomerResetPassword` قناة `mail`، والنص يحوي رمز الاستعادة نفسه. `Password::broker('customers')` في `AuthService::forgot` و`reset`. نجاح النسيان لا يكشف إن كان البريد موجودًا: `forgot` لا يفحص حالة الإرسال. `AdminAlertMail` بريد Mailable لا إشعار Laravel.

**Webhooks.** مسار واحد: Paymob، القسم 8.2. لا توقيع وارد آخر.

**Scheduled tasks** من `routes/console.php`:

| الأمر | التكرار | الأثر |
|---|---|---|
| `reservations:release` | كل دقيقة | يحرر طلبات Paymob المنتهية |
| `flash-sales:sync-status` | كل دقيقة | يحدّث حالة الفلاش ويمسح `marketing:flash-today` |
| `catalog:rebuild-best-selling` | كل 15 دقيقة | يكتب `catalog:best-selling` إلى الأبد من كميات الطلبات المؤكدة حتى المسلَّمة |
| `inventory:expire-batches` | 00:10 القاهرة | تصفير الدفعات المنتهية غير المحجوزة |
| `inventory:alerts` | 08:00 القاهرة | إشعارات وبريد |

**واجهات خارجية.**

- Paymob: `PaymobClient` و`PaymobHmac`. رمز المصادقة يُخزن `paymob:auth-token` لمدة 50 دقيقة. `refund` يقرأ الكاش وإن غاب يطلب رمزًا جديدًا ولا يكتب الكاش في ذلك الفرع.
- Google: `GoogleIdToken::verify` عبر `Google\Auth\AccessToken` والجمهور `GOOGLE_CLIENT_ID`.
- SMTP: استعادة كلمة المرور وتنبيهات المخزون.

**Cache.** موصوف في القسم 14. ليس طابورًا.

**الفشل.** مهمة استيراد فاشلة تبقى في `failed_jobs` بعد محاولات العامل. لا معالج `failed()` مخصص على `ImportProducts`. أمر المجدول الذي يرمي استثناءً يسجله Laravel في السجل. تنبيه البريد الفاشل لا يعيد المحاولة. ويبهوك Paymob الفاشل بخطأ قاعدة يرجع 500 ليعيد Paymob المحاولة. نداء iframe الفاشل يعوَّض بتحرير داخل التطبيق.

### English

**Jobs.** The only class is `App\Modules\Catalog\Jobs\ImportProducts`. `ProductExchangeController::import` dispatches it after `ProductSheet::classify`. Rejected rows return in the HTTP response and never enter the job. Accepted rows run through `ProductWriter::import` one by one, then `CatalogReader::bump` and a forget of `catalog:product:{id}`. The declared queue is `database`. The Docker worker retries 3 times and then writes `failed_jobs`. Tests set `QUEUE_CONNECTION=sync` in `phpunit.xml`, so an import during tests runs inside the request. The class sets no `$tries`. A failure in the middle leaves rows that committed before the exception. `handle` does not wrap every row in one transaction.

**Queues.** The `jobs` table comes from `database/migrations/0001_01_01_000002_create_jobs_table.php`. `config/queue.php` defaults to `env('QUEUE_CONNECTION', 'database')`. Redis is configured as a possible queue connection in that file. `.env.example` selects `database`.

**Events and listeners.** `app/` has no event classes and no listeners.

**Notifications.** `CustomerResetPassword` uses the `mail` channel and includes the reset token in the body. `AuthService::forgot` and `reset` use `Password::broker('customers')`. Forgot-password does not check the broker status, so the response does not reveal whether the email exists. `AdminAlertMail` is a Mailable, not a Laravel notification.

**Webhooks.** One route: Paymob, section 8.2. No other inbound signature.

**Scheduled tasks** from `routes/console.php`:

| Command | When | Effect |
|---|---|---|
| `reservations:release` | every minute | releases expired Paymob orders |
| `flash-sales:sync-status` | every minute | updates flash-sale status and forgets `marketing:flash-today` |
| `catalog:rebuild-best-selling` | every 15 minutes | writes `catalog:best-selling` forever from quantities on orders whose status is confirmed through delivered |
| `inventory:expire-batches` | 00:10 Cairo | zeroes unreserved expired batches |
| `inventory:alerts` | 08:00 Cairo | notifications and mail |

**External APIs.**

- Paymob: `PaymobClient` and `PaymobHmac`. The auth token is cached as `paymob:auth-token` for 50 minutes. `refund` reads the cache and, on a miss, requests a new token without writing the cache in that branch.
- Google: `GoogleIdToken::verify` uses `Google\Auth\AccessToken` and the audience `GOOGLE_CLIENT_ID`.
- SMTP: password reset and inventory alerts.

**Cache.** Section 14. It is not the queue.

**Failure.** A failed import remains in `failed_jobs` after the worker’s attempts. `ImportProducts` has no custom `failed()` method. A scheduler command that throws is logged by Laravel. A failed alert email is not retried. A Paymob webhook that hits a database error returns 500 so Paymob can retry. A failed iframe call is compensated by a release inside the app.

---

## 11. Authentication and Security

### العربية

**العميل.** `AuthService::register` و`login` يقبلان بريدًا أو موبايلًا. كلمة المرور تُتحقق بـ `Hash::check` وتُخزن عبر cast `hashed`. الرمز Sanctum بقدرة `customer`. `logout` في المتحكمات يحذف الرمز الحالي (المسار موجود في ملف المسارات). `google` يتحقق من ID token ثم يجد `google_sub` أو البريد أو ينشئ عميلًا بكلمة عشوائية. `reset` يحذف كل رموز العميل بعد النجاح. انتهاء الرمز من إعداد Sanctum: `.env.example` يضع `SANCTUM_EXPIRATION=10080` دقيقة. هذا مفتاح إعداد لا سر.

**الأدمن.** `adminLogin` يتحقق من البريد وكلمة المرور وينشئ رمزًا بقدرة `admin`. النموذج يستخدم `HasRoles` والحارس `admin`. لا مسار تسجيل أدمن عام. الأدمن يُزرع في `DatabaseSeeder` من `config('store.admin_email')` و`config('store.admin_password')`.

**التفويض.** لا Policies. القرار: middleware القدرة + صلاحية Spatie على المسار. `EnsureTokenAbility` يرجع 403 `forbidden` إذا غابت القدرة، حتى لو نجح `auth`. هذا يفصل "من أنت" عن "ماذا يستطيع هذا الرمز".

**التحقق.** مزيج من قواعد Laravel و`BusinessException`. أخطاء التحقق من الإطار تضع نفس النص في `ar` و`en` (`bootstrap/app.php`). رسائل الأعمال مكتوبة باللغتين في الكود.

**حدود المعدل.** `auth` 5/دقيقة/IP على التسجيل والدخول وGoogle ودخول الأدمن. `forgot` و`reset` بلا هذا القيد في ملف المسارات. `orders` 10. `suggestions` 60. `webhook` 60.

**أسرار.** مفاتيح Paymob وGoogle تُقرأ من البيئة عبر `config/services.php`. لا تُطبع في الردود التي فُحصت. رمز استعادة كلمة المرور يُرسل داخل البريد كنص واضح، لا كرابط واجهة، لأن الواجهة غير مبنية. ويبهوك يرفض HMAC الخاطئ. مقارنة التوقيع `hash_equals`.

**CORS.** الأصول من `CORS_ALLOWED_ORIGINS`، والافتراضي في المثال `*`. الاعتماديات غير مدعومة.

**فجوات ظاهرة من الكود، وليست ميزات أمان منفَّذة.**

- مسار نسيان كلمة المرور بلا `throttle:auth`.
- `OptionalCustomer` على إنشاء الطلب يجعل أي رمز عميل غير صالح يفشل الطلب كله بـ 401، بما فيه محاولة الضيف التي أرسلت رمزًا تالفًا.
- لا قفل حساب بعد محاولات دخول فاشلة غير حد الـ IP.
- لا تدوير إجباري لكل رموز الأدمن عند تغيير كلمة المرور. تغيير كلمة الأدمن غير موجود كمسار.
- `users` و`sessions` ما زالا في المخطط بلا استخدام تجاري.
- سر HMAC فارغ سيجعل كل توقيع غير فارغ يفشل `hash_equals`، أو يطابق سلسلة محسوبة من سر فارغ إذا أرسل المتصل نفس الحساب. السلوك الفعلي يعتمد على قيمة البيئة. `Unknown / Not verified` لقيمة بيئة جهاز معين.
- لا CSRF على API لأن المصادقة بالرمز و`supports_credentials` معطلة. هذا مناسب لـ API بالمرمز. صفحة `web` الترحيبية لا تحمل نماذج متجر.

### English

**Customer.** `AuthService::register` and `login` accept an email or a mobile. Passwords are checked with `Hash::check` and stored through the `hashed` cast. The Sanctum token ability is `customer`. Logout routes exist and delete the current token in the auth controllers. `google` verifies an ID token, then finds `google_sub` or email, or creates a customer with a random password. `reset` deletes all of that customer’s tokens after success. Token lifetime comes from Sanctum configuration: `.env.example` sets `SANCTUM_EXPIRATION=10080` minutes. That is a setting, not a secret.

**Admin.** `adminLogin` checks email and password and creates a token with ability `admin`. The model uses `HasRoles` and guard `admin`. There is no public admin-registration route. The seeder creates the admin from `config('store.admin_email')` and `config('store.admin_password')`.

**Authorization.** There are no policies. The decision is ability middleware plus a Spatie permission on the route. `EnsureTokenAbility` returns 403 `forbidden` when the ability is missing, even after `auth` succeeded. That separates "who you are" from "what this token may do".

**Validation.** A mix of Laravel rules and `BusinessException`. Framework validation copies one message into both `ar` and `en` (`bootstrap/app.php`). Business messages are written in both languages in the code.

**Rate limits.** `auth` is 5 per minute per IP on register, login, Google, and admin login. `forgot` and `reset` do not use that limiter in the route file. `orders` is 10. `suggestions` is 60. `webhook` is 60.

**Secrets.** Paymob and Google keys are read from the environment through `config/services.php`. The inspected responses do not print them. The password-reset token is mailed as plain text, not as a storefront link, because the storefront is not built. The webhook rejects a bad HMAC. The comparison is `hash_equals`.

**CORS.** Origins come from `CORS_ALLOWED_ORIGINS`. The example default is `*`. Credentials are not supported.

**Gaps visible in the code. These are not implemented security features.**

- The forgot-password route has no `throttle:auth`.
- `OptionalCustomer` on order creation turns any invalid customer token into a 401 for the whole order, including a guest attempt that sent a bad token.
- There is no account lock beyond the per-IP limiter.
- There is no forced revocation of every admin token on password change. No admin password-change route exists.
- `users` and `sessions` remain in the schema with no commerce use.
- An empty HMAC secret makes `hash_equals` fail for a non-empty signature, or match a digest of an empty secret if the caller computes the same digest. The live result depends on the environment value. `Unknown / Not verified` for any one machine’s environment.
- CSRF is not applied to the API because authentication is a bearer token and `supports_credentials` is false. That matches a token API. The welcome `web` page has no store forms.

---

## 12. Transactions and Concurrency

### العربية

**معاملات قاعدة البيانات.** `DB::transaction` مستخدم في `PlaceOrder::handle`، وتحرير Paymob الفاشل، و`OrderWorkflow::cancel` و`requestReturn` و`transition`، و`HandlePaymobWebhook`، و`ReleaseReservations`، و`CartService::merge`، و`InventoryMaintenance::expireBatches`، و`StocktakeService`، و`InventoryAdminController`، و`ProductWriter`، و`CustomerController` للعناوين، و`MarketingAdminController` للكوبون والفلاش.

**أقفال.** `lockForUpdate` على السلة عند الشراء، وصف الإعدادات وآخر رقم طلب، ودفعات المخزون، وبنود الفلاش، والكوبون، والطلب عند الإلغاء أو انتهاء الحجز أو الويبهوك، وجلسة الجرد والدفعة عند الترحيل. هذا قفل متشائم (pessimistic lock) طوال المعاملة.

**لا قفل تفاؤلي.** لا عمود `version` على الطلب أو الدفعة. السلامة من القفل ومن القيود الفريدة لا من مقارنة نسخة.

**قيود فريدة تمنع التكرار.** رقم الطلب، رمز السلة، SKU، دفعة `(variant, lot_code)`، مفتاح idempotency، معاملة Paymob، استرداد كوبون لكل طلب، تنبيه أدمن يومي.

**Idempotency.** القراءة ثم الكتابة في `IdempotencyStore` ليست داخل معاملة إنشاء الطلب، والتخزين يحدث بعد الالتزام. طلبان متوازيان بنفس المفتاح قد يتجاوزان `replay` معًا قبل أن يوجد الصف. القيد الفريد يفشل أحدهما باستثناء قاعدة غير محوَّل إلى `idempotency_conflict`. قد يكون الطلب الثاني قد أُنشئ أصلًا إذا سبق إدراج المفتاح. هذا سباق ممكن من ترتيب الكود.

**رقم الطلب.** `nextNumber` يقفل صفوف البادئة `HT-{day}-` الموجودة. إدراج أول رقم في يوم جديد لا يجد صفًا ليقفله. القيد الفريد على `orders.number` يجعل الخاسر يرمي استثناء تكرار لا إعادة محاولة. لا حلقة retry في `PlaceOrder`.

**تحديث شرطي.** حجز الدفعة: `whereRaw('qty_on_hand - qty_reserved >= ?')` ثم تحديث. إن رجع `updated = 0` تنتقل الحلقة لدفعة أخرى. حجز الفلاش مشابه على `qty_allocated - qty_sold - qty_reserved`.

**إعادة المحاولة.** عامل الطابور `--tries=3` لاستيراد المنتجات. ويبهوك Paymob يعتمد على إعادة الإرسال من Paymob عند 500. لا backoff مكتوب في الكود لنداء iframe. `Http::throw` يفشل المسار ويعوّض بالتحرير.

**سباقات أخرى.** `CartService::addItem` بلا قفل. طلبان يضيفان نفس المتغير لسلة بلا بند قد يصطدمان بالقيد الفريد `(cart_id, product_variant_id)`. `collectCod` يحدّث بلا `lockForUpdate`. طلبتان متزامنتان تحصّلان نفس COD مرتين وتكتبان نفس الحالة، والنتيجة صف واحد `cod_collected` بلا أثر مالي ثانٍ ظاهر في الكود. دمج السلة مقفول. انتهاء الحجز مقفول ويعيد فحص الحالة.

### English

**Database transactions.** `DB::transaction` is used in `PlaceOrder::handle`, the Paymob failure release, `OrderWorkflow::cancel`, `requestReturn`, and `transition`, `HandlePaymobWebhook`, `ReleaseReservations`, `CartService::merge`, `InventoryMaintenance::expireBatches`, `StocktakeService`, `InventoryAdminController`, `ProductWriter`, `CustomerController` for addresses, and `MarketingAdminController` for coupons and flash sales.

**Locks.** `lockForUpdate` covers the cart at checkout, the settings row and the latest order number, inventory batches, flash-sale items, the coupon, the order during cancel or expiry or the webhook, and the stocktake session and batch during post. That is a pessimistic lock for the rest of the transaction.

**No optimistic lock.** Orders and batches have no `version` column. Safety comes from locks and unique constraints, not from comparing a version.

**Unique constraints that block duplicates.** Order number, cart token, SKU, batch `(variant, lot_code)`, idempotency key, Paymob transaction id, one coupon redemption per order, and one admin alert per subject per day.

**Idempotency.** The read and the write in `IdempotencyStore` are not inside the order transaction, and the store runs after commit. Two parallel requests with the same key can both pass `replay` before the row exists. The unique constraint then fails one of them with a database exception that is not mapped to `idempotency_conflict`. The second request may already have created an order if it inserted the order before the key insert. That race follows from the current order of operations.

**Order numbers.** `nextNumber` locks existing rows with the prefix `HT-{day}-`. The first number of a new day finds no row to lock. The unique constraint on `orders.number` makes the loser throw a duplicate-key exception. `PlaceOrder` has no retry loop.

**Conditional update.** Batch reserve uses `whereRaw('qty_on_hand - qty_reserved >= ?')` and then updates. When `updated = 0`, the loop tries the next batch. Flash reserve does the same with `qty_allocated - qty_sold - qty_reserved`.

**Retries.** The queue worker’s `--tries=3` applies to product import. The Paymob webhook relies on Paymob resending after a 500. The iframe call has no backoff in code. `Http::throw` fails the path and the app compensates by releasing.

**Other races.** `CartService::addItem` does not lock. Two requests that add the same variant to a cart with no line can hit the unique `(cart_id, product_variant_id)` constraint. `collectCod` updates without `lockForUpdate`. Two overlapping collections write the same `cod_collected` status. The code shows no second money movement. Cart merge is locked. Reservation expiry is locked and rechecks the status.

---

## 13. Error Handling and Failure Scenarios

### العربية

**تحقق.** `BusinessException` يحمل رمزًا وحقلًا اختياريًا ورسالتين. `ValidationException` يصبح 422 `validation_error`. مثال: `OrderController::track` يرفض غياب `number` أو `mobile` برسائل Laravel.

**مصادقة.** دخول خاطئ: `AuthService` يرمي `unauthenticated` 401. غياب الرمز على مسار `auth:customer`: عارض الإطار 401. رمز بلا قدرة: `EnsureTokenAbility` 403. صلاحية ناقصة: Spatie 403 ثم العارض يوحّدها إلى `forbidden`.

**قاعدة البيانات.** انتهاك فريد غير ممسوك، مثل رقم طلب متزامن أو بند سلة مكرر، يصبح خطأ 500 ما لم يُمسك. `InventoryMaintenance::notify` يمسك `UniqueConstraintViolationException` للتنبيه المكرر ويعاملها كـ "موجود". بقية المسارات لا تفعل ذلك بشكل عام.

**API خارجي.** فشل iframe: تحرير الحجز و422 `validation_error` برسالة "تعذر بدء الدفع". الطلب يبقى `payment_failed` والسلة فُرغت أصلًا. إعادة المحاولة بنفس مفتاح idempotency ترجع 422 المخزن إن كان الحفظ قد تم. في الكود، `throw` يحدث قبل `idempotency->store`، فالمفتاح لا يُحفظ لفشل الدفع، وإعادة الإرسال تنشئ محاولة جديدة على سلة فارغة فترجع 422 "السلة فارغة" أو 404. هذا مسار فشل جزئي مؤكد: الطلب الفاشل موجود، والسلة فارغة، والمفتاح غير مخزن.

**ويبهوك.** توقيع خاطئ 401 بلا كتابة. دفع غير مطابق: `review` مع تحرير. طلب مجهول بعد توقيع صحيح: 200 بلا كتابة.

**مهمة فاشلة.** الاستيراد يذهب إلى `failed_jobs` بعد المحاولات. الصفوف السابقة تبقى.

**طلبات مكررة.** إنشاء الطلب مغطى بالمفتاح مع الفجوة في القسم 12. تحصيل COD وإضافة بند السلة وتغيير حالة الطلب بلا مفتاح تكرار.

**فشل جزئي آخر.** `decideReturn` قد يثبّت `returned` داخل معاملة ثم ينادي Paymob. فشل الاسترداد يترك الطلب مرتجعًا والدفع `refund_pending`. `ReportQuery::merchandise` يطرح `flash_discount_piasters` و`coupon_discount_piasters` من `merchandise_subtotal_piasters`. إنشاء الطلب يخزن المجموع من `unit_sale` بعد الفلاش أصلًا، ويخزن خصم الشحن المجاني للكوبون داخل `coupon_discount_piasters`. نتيجة التقرير إذن ليست نفس إجمالي الدفع. هذا اختلاف حسابي ظاهر بمقارنة `PlaceOrder` و`ReportQuery`، لا افتراض.

**غير معالج.** لا صفحة صيانة مخصصة للـ API غير سلوك Laravel. لا تنبيه إذا فشل `reservations:release` بصمت جزئي. دفعة منتهية ما زال `qty_reserved > 0` تبقى ظاهرة حتى يُفرج الحجز، ثم لا يعيد الأمر المحاولة إلا في اليوم التالي لأن الشرط `expires_on < today` سيتحقق مجددًا في التشغيل التالي ما دامت الكمية أكبر من صفر. التشغيل اليومي التالي يعالجها. هذا معالج بالتكرار اليومي لا فور الإفراج.

### English

**Validation.** `BusinessException` carries a code, an optional field, and two messages. `ValidationException` becomes 422 `validation_error`. Example: `OrderController::track` rejects a missing `number` or `mobile` with Laravel’s messages.

**Authentication.** Bad credentials: `AuthService` throws `unauthenticated` 401. A missing token on an `auth:customer` route: the framework renderer returns 401. A token without the ability: `EnsureTokenAbility` returns 403. A missing permission: Spatie returns 403 and the renderer maps it to `forbidden`.

**Database.** An uncaught unique violation, such as a concurrent order number or a duplicate cart line, becomes a 500 unless something catches it. `InventoryMaintenance::notify` catches `UniqueConstraintViolationException` for a duplicate alert and treats it as already stored. Other paths do not do that in general.

**External API.** Iframe failure releases the reservation and returns 422 `validation_error` with "Payment could not be started". The order stays `payment_failed` and the cart was already emptied. A retry with the same idempotency key would return the stored 422 only if the key had been stored. In the code, `throw` happens before `idempotency->store`, so the key is not stored for a payment start failure. A retry creates a new attempt against an empty cart and returns 422 "Cart is empty" or 404. That partial failure is visible in the code: the failed order exists, the cart is empty, and the key was not stored.

**Webhook.** A bad signature is 401 with no write. A mismatched payment becomes `review` and releases stock. An unknown order after a valid signature is 200 with no write.

**Failed job.** The import lands in `failed_jobs` after the attempts. Earlier rows remain.

**Duplicate requests.** Order creation has a key, with the gap in section 12. COD collection, cart line adds, and status changes have no idempotency key.

**Another partial failure.** `decideReturn` can commit `returned` and then call Paymob. A failed refund leaves the order returned and the payment `refund_pending`. `ReportQuery::merchandise` subtracts `flash_discount_piasters` and `coupon_discount_piasters` from `merchandise_subtotal_piasters`. Order creation stores the subtotal from `unit_sale`, which is already after the flash price, and stores a free-shipping waiver inside `coupon_discount_piasters`. The report total is therefore not the same number as the amount paid. That is an arithmetic difference visible by comparing `PlaceOrder` and `ReportQuery`.

**Not handled as a dedicated path.** There is no custom API maintenance payload beyond Laravel’s default. There is no alert when `reservations:release` fails part way. An expired batch that still has `qty_reserved > 0` stays until the reservation is released. The next daily run can expire it, because the command’s date condition is true again while on-hand quantity remains. That recovery is the next daily run, not an immediate follow-up when the reservation is released.

---

## 14. Cache and Performance

### العربية

الكاش منفَّذ. المتجر المعلن Redis (`CACHE_STORE=redis`). ملف `config/cache.php` يجعل الافتراضي `database` إذا غاب المتغير. لا هجرة لجدول `cache`. تشغيل بمتجر `database` دون إنشاء الجدول سيفشل. الإعداد المرفق مع Docker وphpunit يختار Redis.

| المفتاح | TTL | أين يُكتب | متى يُمسح |
|---|---|---|---|
| `catalog:categories` | 86400 ثانية | `CatalogReader::categories` | `bump` |
| `catalog:brands` | 86400 | `brands` | `bump` |
| `catalog:allergens` | 86400 | `allergens` | لا نداء `forget` مطابق في نتائج البحث. يبقى حتى الانتهاء. |
| `catalog:dietary-tags` | 86400 | `dietaryTags` | نفس الملاحظة. |
| `catalog:version` | إلى الأبد | `version` / `bump` | `increment` لا حذف |
| `catalog:products:v{version}:…` | 600 | `list` | مفتاح جديد عند رفع النسخة. المفتاح القديم ينتهي وحده. |
| `catalog:product:{id}` | 600 | تفاصيل المنتج | `forgetProduct` ومهمة الاستيراد |
| `catalog:qty:{variantId}` | 15 | `qty` | حركات المخزون والجرد والانتهاء وتحديث المتغير |
| `catalog:best-selling` | إلى الأبد | `RebuildBestSelling` | الكتابة التالية تستبدل القيمة |
| `search:suggest:{term}` | 300 | الاقتراحات | انتهاء زمني |
| `shipping:governorates` | 86400 | `GovernorateController` | تحديث المناطق في `ShippingAdminController` |
| `shipping:rate:{governorate}:{area}` | 86400 | `ShippingGateway::quote` | `ShippingGateway::forgetRate` |
| `store:public` | 86400 | `ShippingGateway` | `SettingsAdminController` |
| `content:page:{key}` | 86400 | `ContentStore::page` | `savePage` |
| `content:faqs` | 86400 | `ContentStore` | تعديل الأسئلة |
| `content:contact` | 86400 | `ContentStore` | الإعدادات |
| `marketing:flash-today` | 60 | `flashToday` | إيقاف الفلاش والأمر `SyncFlashSales` وحفظ الفلاش |
| `marketing:banners` | 60 | `banners` | كتابة البانر |
| `reports:overview:{period}` | 60 | `ReportQuery::overview` | انتهاء زمني فقط. لا `forget` عند طلب جديد. |
| `paymob:auth-token` | 3000 ثانية | `iframeFor` | انتهاء زمني. فرع الاسترداد لا يحدّثه دائمًا. |

**التحميل المسبق.** `CatalogReader::query` يستخدم `with` للبراند والتصنيف والوسوم والمسببات والصور والمتغيرات. `PlaceOrder` يحمّل `items.variant.product`. `InventoryGateway::commit` يحمّل التخصيصات مع السطور.

**N+1 ممكن.** `withQty` بعد الكاش يستدعي `qty` لكل متغير. كل استدعاء محمي بمفتاح 15 ثانية، وأول مرة لكل متغير استعلامان (`availableQty` و`nearestExpiry`). `ReportQuery::lowStock` و`raiseAlerts` يمران على كل متغير ذي `reorder_qty > 0` ويستدعيان `availableQty` لكل واحد. `overlayCard` على كل بطاقة يقرأ قائمة الفلاش المخزنة ثم يلف عليها في PHP.

**فهارس.** `expires_on` على الدفعات، `paymob_order_id`، فريد الأرقام والرموز، `FULLTEXT ngram` للبحث. البحث يجمع `LIKE` على أعمدة `*_norm` مع `MATCH ... AGAINST` بالنص الأصلي. التطبيع في `ArabicNormalizer`.

**تحسين موجود.** كمية المنتج قصيرة العمر بينما بطاقة المنتج 10 دقائق، فالكاش لا يجمّد المخزون عشر دقائق. **تحسين غير موجود:** إبطال `reports:overview:`* عند تأكيد طلب، وفهرس مركب موثّق على `orders.status, confirmed_at` للتقارير. وجود فهرس ثانوي غير ظاهر في الهجرات يُترك `Unknown / Not verified` إن أُضيف يدويًا على قاعدة حية.

### English

Caching is implemented. The declared store is Redis (`CACHE_STORE=redis`). `config/cache.php` falls back to `database` when the variable is absent. There is no `cache` table migration. Running with the `database` store without creating that table will fail. Docker and phpunit select Redis.

| Key | TTL | Written by | Forgotten when |
|---|---|---|---|
| `catalog:categories` | 86400 seconds | `CatalogReader::categories` | `bump` |
| `catalog:brands` | 86400 | `brands` | `bump` |
| `catalog:allergens` | 86400 | `allergens` | no matching `forget` in the search results. It lives until TTL. |
| `catalog:dietary-tags` | 86400 | `dietaryTags` | same note. |
| `catalog:version` | forever | `version` / `bump` | `increment`, not a delete |
| `catalog:products:v{version}:…` | 600 | `list` | a new key when the version increments. The old key expires on its own. |
| `catalog:product:{id}` | 600 | product detail | `forgetProduct` and the import job |
| `catalog:qty:{variantId}` | 15 | `qty` | stock movements, stocktake, expiry, variant update |
| `catalog:best-selling` | forever | `RebuildBestSelling` | the next write replaces it |
| `search:suggest:{term}` | 300 | suggestions | TTL |
| `shipping:governorates` | 86400 | `GovernorateController` | area updates in `ShippingAdminController` |
| `shipping:rate:{governorate}:{area}` | 86400 | `ShippingGateway::quote` | `ShippingGateway::forgetRate` |
| `store:public` | 86400 | `ShippingGateway` | `SettingsAdminController` |
| `content:page:{key}` | 86400 | `ContentStore::page` | `savePage` |
| `content:faqs` | 86400 | `ContentStore` | FAQ edits |
| `content:contact` | 86400 | `ContentStore` | settings updates |
| `marketing:flash-today` | 60 | `flashToday` | flash stop, `SyncFlashSales`, flash save |
| `marketing:banners` | 60 | `banners` | banner writes |
| `reports:overview:{period}` | 60 | `ReportQuery::overview` | TTL only. No `forget` when a new order is confirmed. |
| `paymob:auth-token` | 3000 seconds | `iframeFor` | TTL. The refund branch does not always refresh it. |

**Eager loading.** `CatalogReader::query` uses `with` for brand, category, tags, allergens, images, and variants. `PlaceOrder` loads `items.variant.product`. `InventoryGateway::commit` loads allocations with the lines.

**Possible N+1.** `withQty` calls `qty` per variant after the page cache. Each call is protected by a 15-second key. The first miss for a variant is two queries (`availableQty` and `nearestExpiry`). `ReportQuery::lowStock` and `raiseAlerts` walk every variant with `reorder_qty > 0` and call `availableQty` for each. `overlayCard` reads the cached flash list and loops it in PHP for every card.

**Indexes.** `expires_on` on batches, `paymob_order_id`, unique numbers and tokens, and the `FULLTEXT ngram` search index. Search combines `LIKE` on `*_norm` columns with `MATCH ... AGAINST` on the original text. Normalization is `ArabicNormalizer`.

**An optimization that exists.** Quantity TTL is short while the product card lasts 10 minutes, so the card cache does not freeze stock for ten minutes. **An optimization that does not exist:** invalidating `reports:overview:`* when an order is confirmed, and a migration-defined composite index on `orders.status, confirmed_at` for reports. A secondary index added by hand on a live database is `Unknown / Not verified`.

---

## 15. Deployment and Runtime Architecture

### العربية

**محليًا، حسب الملفات.** `docker-compose.yml` يبني `docker/php/Dockerfile` (PHP 8.4 مع `pdo_mysql`, `gd`, `zip`, `redis`, Composer 2). ثلاثة أدوار لنفس الصورة: `app` و`queue` و`scheduler`. المنفذ المنشور للتطبيق 8000. MySQL 3306. Redis 6379. Mailpit 8025 و1025. phpMyAdmin 8081. الأوامر: `php artisan serve`, `queue:work`, `schedule:work`.

**الإعداد.** `.env.example` يضبط MySQL على المضيف `mysql`، والكاش Redis على المضيف `redis`، والطابور `database`، والبريد `mailpit`. أسماء المتغيرات الحساسة: `APP_KEY`, `DB_PASSWORD`, `ADMIN_PASSWORD`, `GOOGLE_CLIENT_ID`, `PAYMOB_API_KEY`, `PAYMOB_HMAC_SECRET`, `PAYMOB_INTEGRATION_ID`, `PAYMOB_IFRAME_ID`. القيم غير منسوخة في هذه الوثيقة.

**اختبارات.** `phpunit.xml` يجبر MySQL على قاعدة اختبار، وRedis، وطابور `sync`، وبريد `array`. اسم القاعدة في الملف `healthy_testy_test`. سكربت Docker `docker/mysql/init.sql` ينشئها. `Unknown / Not verified` إن كانت قاعدة جهازك أُنشئت قبل إضافة هذا السكربت، لأن تهيئة MySQL لا تعيد التشغيل على حجم موجود.

**إنتاج.** لا ملف نشر سحابي، ولا Kubernetes، ولا Nginx، ولا CI workflow ظاهر في المستودع (البحث لم يجد إعداد إنتاج منفصل). `composer.json` يملك سكربت `setup` يشغّل `migrate --force` و`npm run build`. الواجهة المبنية من Vite هي أصول Laravel الافتراضية لا متجر. كيف تُشغَّل البيئة الحية: `Unknown / Not verified`.

الرسم التالي يصف Docker المحلي فقط، لأنه التكوين الوحيد المكتوب.

### English

**Locally, from the files.** `docker-compose.yml` builds `docker/php/Dockerfile` (PHP 8.4 with `pdo_mysql`, `gd`, `zip`, `redis`, and Composer 2). Three roles share that image: `app`, `queue`, and `scheduler`. Published ports: application 8000, MySQL 3306, Redis 6379, Mailpit 8025 and 1025, phpMyAdmin 8081. Commands: `php artisan serve`, `queue:work`, and `schedule:work`.

**Configuration.** `.env.example` points MySQL at host `mysql`, Redis cache at host `redis`, the queue at `database`, and mail at `mailpit`. Sensitive variable names: `APP_KEY`, `DB_PASSWORD`, `ADMIN_PASSWORD`, `GOOGLE_CLIENT_ID`, `PAYMOB_API_KEY`, `PAYMOB_HMAC_SECRET`, `PAYMOB_INTEGRATION_ID`, `PAYMOB_IFRAME_ID`. Values are not copied into this document.

**Tests.** `phpunit.xml` forces MySQL onto a test database, Redis, queue `sync`, and mail `array`. The database name in that file is `healthy_testy_test`. `docker/mysql/init.sql` creates it. Whether a machine created its MySQL volume before that script existed is `Unknown / Not verified`, because MySQL init does not re-run on an existing volume.

**Production.** The repository has no cloud deploy file, no Kubernetes manifest, no Nginx config, and no separate production runtime that this inspection found. `composer.json` has a `setup` script that runs `migrate --force` and `npm run build`. The Vite build is the default Laravel asset pipeline, not a storefront. How a live environment is operated is `Unknown / Not verified`.

The diagram is local Docker only, because that is the only runtime written down.

هذا شكل التشغيل المحلي. الإنتاج غير مرسوم لأنه غير موجود في الملفات.

This is the local runtime. Production is not drawn because the files do not describe it.

```mermaid
flowchart LR
  browser[HTTP client on port 8000] --> app[app php artisan serve]
  app --> mysql[(mysql 8.4)]
  app --> redis[(redis 7)]
  app --> mailpit[mailpit]
  queue[queue worker] --> mysql
  queue --> redis
  scheduler[schedule:work] --> mysql
  scheduler --> redis
  scheduler --> mailpit
  pma[phpMyAdmin port 8081] --> mysql
```

---

## 16. System Design Decisions

كل قرار الآتي ظاهر في الكود. جملة "لماذا قد يُختار" تفسير هندسي، ومعلَّمة كذلك، وليست محضر اجتماع.

Each decision below is visible in the code. A sentence that says why it may have been chosen is an engineering reading, labeled as such, not a meeting record.

### 16.1 Modular monolith with gateways

**ما اختير.** وحدات PHP داخل تطبيق واحد، وبوابات `*Gateway` لعبور الحدود أثناء الطلب.

**لماذا قد يُختار.** معاملة SQL واحدة تستطيع حجز المخزون وتثبيت الكوبون معًا. خدمة شبكة لكل وحدة كانت ستكسر هذه الذرية أو تحتاج saga.

**المزايا.** نشر واحد، تتبع طلب واحد، استدعاء مباشر.

**العيوب.** أي وحدة تستطيع تجاوز البوابة. `PlaceOrder` أصلًا يلمس نماذج الشحن والمحتوى مباشرة. الحدود عرفية.

**بديل.** خدمات منفصلة، أو طبقة داخلية لا تُستورد النماذج عبرها. مع النمو، تقرير يقرأ كل الجداول سيظل أسهل داخل عملية واحدة، بينما فريقان يعدّلان `PlaceOrder` سيتصادمان.

**Verified.** الهيكل والنداءات موجودة. **Hypothesis.** دافع الاختيار.

### 16.2 Two authenticatable models

**ما اختير.** `Customer` و`Admin`، لا دور على جدول `users`.

**لماذا قد يُختار.** العميل يدخل ببريد أو موبايل أو Google. الأدمن له صلاحيات Spatie. خلطهما في جدول واحد يخلط استعادة كلمة المرور.

**المزايا.** رموز بقدرات مختلفة. حذف عميل لا يمس الأدمن.

**العيوب.** جدول `users` الزائد يربك القارئ. لا موظف بدور جزئي.

**بديل.** جدول واحد مع guard واحد وأدوار. عند النمو إلى فريق تشغيل، Spatie جاهز على حارس `admin` لإضافة أدوار، وهذا توصية لا سلوك حالي.

### 16.3 Piasters and basis points

**ما اختير.** أعداد صحيحة، و`intdiv` للنسب.

**المزايا.** لا أخطاء فاصلة عائمة في الخصم.

**العيوب.** كل عرض يجب أن يقسم على 100. من ينسى ذلك يعرض 15000 جنيه بدل 150. الفاتورة تستخدم `Piasters::display`. التقرير يرجع القروش خامًا وهذا متعمد للـ API.

**بديل.** `decimal` في MySQL. الأصعب في التوزيع العادل للخصم.

### 16.4 Reserve on order, not on cart

**ما اختير.** السلة لا تلمس `qty_reserved`. الحجز يبدأ في `PlaceOrder`.

**المزايا.** سلة متروكة لا تجمّد البضاعة 30 يومًا.

**العيوب.** السعر والكمية قد يتغيران بين السلة والدفع. الكود يعيد الفحص داخل المعاملة ويرمي `stock_unavailable`.

**بديل.** حجز قصير عند إضافة السلة. يحتاج وظيفة تحرير إضافية لكل سلة.

### 16.5 Paymob reservation window

**ما اختير.** COD يلتزم فورًا. Paymob يحجز `reservation_minutes` ثم ويبهوك أو أمر كل دقيقة.

**المزايا.** البطاقة لا تخصم مخزونًا قبل الدفع، والعميل لا ينتظر إلى الأبد.

**العيوب.** نافذتان للحقيقة: المعاملة ثم HTTP. فشل ما بعد الالتزام يحتاج تعويضًا، وهو مكتوب لفشل iframe. اختلاف المبلغ يترك الطلب `pending_payment` مع دفع `review`، والأمر قد يحوله لاحقًا إلى `payment_failed`.

**بديل.** حالة طلب `payment_review` صريحة في خريطة الانتقال حتى لا يلمسها محرر الحجوزات. غير منفَّذ.

### 16.6 Redis cache and database queue

**ما اختير.** الكاش Redis والطابور MySQL في `.env.example`.

**المزايا.** مهمة الاستيراد تبقى بعد إعادة تشغيل Redis. الكاش يُضحى به.

**العيوب.** خدمتان للذاكرة والحالة. عامل الطابور إلزامي وإلا لا يكتمل الاستيراد.

**بديل.** طابور Redis. أسرع وأقل متانة إذا ضاع Redis قبل المعالجة. القرار الحالي أوضح لعملية واحدة.

### 16.7 Snapshots and FEFO

**ما اختير.** نسخ الاسم والسعر والعنوان، وتخصيص أقرب صلاحية.

**المزايا.** الفاتورة ثابتة. الهدر من الصلاحية أقل.

**العيوب.** لقطة عنوان JSON بلا مخطط صارم على مستوى القاعدة. التخصيص من عدة دفعات يعدد `order_allocations`.

### 16.8 Single admin role

**ما اختير.** دور `admin` بكل الصلاحيات، والمسارات تفحص اسم الصلاحية رغم ذلك.

**المزايا.** المسار جاهز لدور لاحق بلا تغيير التوقيع.

**العيوب.** اليوم كل أدمن يرى كل شيء لأن البذرة تعطيه كل الصلاحيات. لا واجهة لإسناد دور.

**Verified.** البذرة والمسارات. **Recommendation.** أدوار موظفين لاحقًا، غير مبنية.

---

## 17. Missing Pieces, Risks, and Improvement Opportunities

### Confirmed issues

هذه سلوكيات ظاهرة من الكود أو من ملف مكسور، لا اقتراحات.

These are behaviors visible in the code, or a broken file, not suggestions.

1. `README.md` يحتوي علامات تعارض Git ولا يصف التشغيل.
2. فشل بدء Paymob يفرّغ السلة ويبقي طلب `payment_failed` ولا يخزن مفتاح idempotency، فإعادة الإرسال لا تعيد نفس الرد.
3. `IdempotencyStore::store` بعد الالتزام، والقراءة غير مقفولة مع إنشاء الطلب. السباق في القسم 12 ممكن.
4. `nextNumber` بلا إعادة محاولة عند تعارض أول رقم في اليوم.
5. `reservations:release` يختار كل `pending_payment` منتهي، بما فيه طلب `payment_status = review`، ويكتب `payment_failed`.
6. `ReportQuery::merchandise` يطرح خصم الفلاش وخصم الكوبون من مجموع مخزون أصلًا بعد سعر الفلاش، ويطرح أيضًا قيمة الشحن المجاني المخزنة في `coupon_discount_piasters`. أرقام التقرير لا تطابق `total_piasters`.
7. `CartService::addItem` بلا قفل قد يصطدم بالقيد الفريد.
8. مسارا `forgot-password` و`reset-password` بلا `throttle:auth`.
9. لا جدول `cache` رغم أن افتراضي `config/cache.php` هو `database` عند غياب المتغير.
10. `CustomerResetPassword` يرسل الرمز في نص البريد بلا رابط واجهة. الواجهة غير موجودة، فالرمز هو الآلية المنفَّذة.

### Potential risks

1. `php artisan serve` داخل Docker ليس مناسبًا لحمل إنتاج. لا بديل مكتوب.
2. نظرة عامة التقارير تتخلف حتى 60 ثانية، والكمية المعروضة حتى 15 ثانية. قد يرى العميل وحدة ثم يفشل `stock_unavailable`.
3. استيراد المنتجات يلتزم صفًا صفًا. فشل المهمة يترك جزءًا مستوردًا.
4. `release` بعد `committed` يعيد الكمية إلى `qty_on_hand` حتى لو اقتربت الصلاحية. الأمر اليومي التالي يقدر يصفّرها إن انتهت. بين اللحظتين قد تُباع دفعة مرتجعة منتهية إن كان `expires_on` ما زال ضمن شرط `reserve` (`>= today`). إن كان التاريخ قبل اليوم فـ `reserve` يتخطاها. الخطر أضيق: دفعة صالحة أُعيدت بعد مرتجع تُباع مجددًا، وهذا مقصود، بينما دفعة منتهية لا تدخل `reserve`.
5. أدمن واحد بكل الصلاحيات. تسرب رمزه يصل إلى التقارير والمدفوعات والكتالوج.
6. CORS الافتراضي في المثال `*`.
7. قفل رقم الطلب وصف الإعدادات يجعل إنشاء الطلبات متسلسلًا على صف الإعدادات. هذا أمان للتسلسل وتكلفة تحت التزامن العالي.

### Missing or unverified information

- بيئة الإنتاج والمضيف والنسخ الاحتياطي الحي: `Unknown / Not verified`. وثيقة المرحلة 3 تذكر `mysqldump` كإجراء تشغيل لا كمسار تطبيق. لا سكربت dump داخل `app/`.
- هل قاعدة محلية قديمة طُبقت عليها كل الهجرات: `Unknown / Not verified` دون تشغيل `migrate:status`، وهذا الفحص لم يغيّر قاعدة البيانات.
- قيم أسرار البيئة على جهازك: غير مقروءة عمدًا.
- عقد OpenAPI مقابل كل فرع: هذه الوثيقة تتبع PHP. أي فرق مع `docs/api/*.yaml` يحتاج مقارنة ملف بملف، ولم تُعرض كل الفروقات هنا.
- سلوك `saveFlash` الابتدائي لحالة `draft` مقابل `scheduled`: مؤكد وجود الحقول والأمر `SyncFlashSales`. كل تفرعات نموذج الحفظ لم تُسرد سطرًا سطرًا.

### Recommended improvements

مرتبة بالأثر. لا تُنفَّذ في هذا الطلب.

Ordered by impact. Not implemented by this task.

1. إدخال idempotency داخل نفس معاملة الطلب، أو حجز المفتاح بقيد فريد قبل إنشاء الطلب، حتى يفشل التوازي بشكل مفهوم.
2. عند فشل iframe، إما إبقاء بنود السلة أو تخزين رد الفشل تحت نفس المفتاح مع رقم الطلب الفاشل.
3. استثناء `payment_status = review` من `reservations:release`، أو حالة طلب خاصة لا يلمسها الأمر.
4. محاذاة `ReportQuery` مع طريقة تخزين `PlaceOrder` للمجموع وخصم الفلاش والشحن المجاني.
5. قفل السلة أو `updateOrCreate` في `addItem`.
6. إعادة محاولة قصيرة لتوليد رقم الطلب عند التعارض.
7. `throttle` على استعادة كلمة المرور.
8. عامل طابور ومجدول في أي تشغيل حقيقي، لأن الكود يفترضهما.
9. أدوار Spatie جزئية عندما يظهر موظفون. الجداول جاهزة.
10. إخراج `README.md` من حالة التعارض وكتابة طريقة التشغيل المحلية فيه.

---

## 18. Learning Roadmap Based on This Project

### العربية ثم English لكل موضوع

المسار من الأسهل إلى الأصعب. بعد كل موضوع يجب أن تستطيع شرح الملف المذكور بصوت عالٍ.

The path runs from easier to harder. After each topic you should be able to explain the named file out loud.

**1. System architecture**

- تعلم: تطبيق واحد متعدد الوحدات، وعميل HTTP خارجي، وDocker المحلي.
- لماذا: بدونه تبحث عن frontend غير موجود.
- افحص: `routes/api.php`، `bootstrap/app.php`، `docker-compose.yml`، `app/Providers/ModuleServiceProvider.php`.
- تمرين: ارسم من الذاكرة الأسهم بين `app` و`queue` و`mysql` و`redis`، ثم طابقها مع القسم 4.
- بعده: تفسر لماذا Paymob خارج Docker ولماذا الطابور ليس Redis.

**2. Request lifecycle**

- تعلم: السابقة `api/v1`، الحارس، القدرة، الصلاحية، غلاف JSON.
- لماذا: كل مسار أدمن يفشل لواحد من هذه الأسباب الثلاثة.
- افحص: `bootstrap/app.php`، `EnsureTokenAbility`، مسارًا في `app/Modules/Catalog/Routes/api.php`.
- تمرين: تتبع `GET /api/v1/products` حتى `CatalogReader::list` واذكر أين لا يوجد `auth`.
- بعده: ترسم flowchart القسم 6 من غير النظر.

**3. Database design**

- تعلم: مفتاح أجنبي، `restrict` مقابل `cascade`، وفريد مركب، وenum مقابل string.
- لماذا: حالة الطلب string عمدًا حتى يبقى الانتقال في PHP.
- افحص: هجرات `Orders` و`Catalog` و`Inventory`.
- تمرين: اذكر ثلاثة قيود فريدة تمنع طلبًا أو سلة مكررة.
- بعده: تفسر لماذا `nutrition_facts` واحد لواحد و`order_lines` واحد لكثير.

**4. API design**

- تعلم: غلاف `data/meta/errors`، وترقيم `page/per_page/total/last_page`، وترويسات `X-Cart-Token` و`Idempotency-Key`.
- لماذا: Postman والعقد مبنيان على هذا الغلاف.
- افحص: `ApiResponse`، `OrderController::store`، مجموعة Postman لوضع الطلب.
- تمرين: ما الفرق بين 409 `stock_unavailable` و409 `idempotency_conflict`؟
- بعده: تكتب مثال رد خطأ باللغتين من غير اختراع حقول.

**5. Business logic**

- تعلم: الفرق بين سلة وطلب ولقطة سعر.
- لماذا: السعر الذي يدفعه العميل ليس عمود السلة.
- افحص: `CartService::present` و`PlaceOrder::handle` حتى حساب `total`.
- تمرين: احسب إجماليًا ورقيًا لسطرين مع فلاش وكوبون نسبة، ثم طابقه مع `priceLines`.
- بعده: تفسر لماذا `merchandise_subtotal_piasters` بعد الفلاش.

**6. SOLID where it shows up**

- تعلم: مسؤولية واحدة ظاهرة: `PaymobHmac` يوقع، `PaymobClient` يتصل، `HandlePaymobWebhook` يقرر، `InventoryGateway` يحرك الكمية.
- لماذا: تغيير ترتيب حقول HMAC لا يجب أن يمس المخزون.
- افحص: تلك الملفات الأربعة.
- تمرين: أي صنف يخالف حدًا ضيقًا؟ `PlaceOrder` ينسق كثيرًا. هذا منسق (application service) لا قاعدة بيانات.
- بعده: تسمي اعتماديات `PlaceOrder` الخمس من الذاكرة.

**7. Transactions**

- تعلم: ماذا يرجع عند استثناء داخل `DB::transaction`.
- لماذا: حجز نصف السطور كارثة.
- افحص: `PlaceOrder` من بداية المعاملة حتى `commit`، وكتلة `catch` بعدها.
- تمرين: أي كتابات تبقى إذا رمى `reserve` في السطر الثاني؟
- بعده: تفسر لماذا نداء Paymob خارج المعاملة.

**8. Caching**

- تعلم: TTL والإبطال ومفتاح يتضمن `catalog:version`.
- لماذا: قائمة المنتجات تتغير بتغير النسخة لا بحذف كل المفاتيح.
- افحص: `CatalogReader::list` و`bump` و`qty`.
- تمرين: لماذا الكمية 15 ثانية والبطاقة 600؟
- بعده: تذكر مفتاحًا لا يُمسح عند تعديل البيانات (`reports:overview`).

**9. Queues**

- تعلم: `ShouldQueue`، جدول `jobs`، الفرق بين `sync` في الاختبار و`database` في المثال.
- لماذا: الاستيراد لا يبقي طلب HTTP مفتوحًا لكل الصفوف.
- افحص: `ImportProducts`، `ProductExchangeController::import`، خدمة `queue` في Compose.
- تمرين: ماذا يرى الأدمن في الرد قبل أن يعمل العامل؟
- بعده: تفسر `accepted` مقابل صفوف ظهرت فعلًا في `products`.

**10. Events**

- تعلم: هذا المشروع لا يستخدم أحداث Laravel.
- لماذا: التدفق مباشر وقابل للتتبع داخل المعاملة.
- افحص: غياب مجلد Events، ووجود نداءات مباشرة في `OrderWorkflow`.
- تمرين: أي أثر جانبي اليوم سيكون مرشحًا لحدث لو كبر النظام؟ بريد تأكيد الطلب غير موجود أصلًا.
- بعده: لا تخترع مستمعًا عند قراءة الكود.

**11. Webhooks**

- تعلم: تحقق التوقيع قبل القفل، والرد 200 للتكرار.
- لماذا: Paymob يعيد الإرسال.
- افحص: `PaymobHmac` و`HandlePaymobWebhook`.
- تمرين: ماذا يحدث لو نجح الدفع والمبلغ اختلف؟
- بعده: ترسم sequence القسم 8.2.

**12. Authentication**

- تعلم: Sanctum personal access token، وقدرة، وcast كلمة المرور، وGoogle `sub`.
- لماذا: الضيف والعميل يتشاركان مسار الطلب.
- افحص: `AuthService`، `OptionalCustomer`، `config/auth.php`.
- تمرين: لماذا رمز أدمن على `POST /orders` يرجع 401 من `OptionalCustomer`؟
- بعده: تفرق بين 401 و403 في هذا المشروع.

**13. Authorization**

- تعلم: Spatie permission على الحارس `admin`.
- لماذا: القدرة `admin` لا تكفي لكل المسارات.
- افحص: `DatabaseSeeder` وقائمة middleware في `Orders/Routes/api.php` لسطر `cod-collected`.
- تمرين: أي صلاحية تحصّل COD، وأي صلاحية تغيّر الحالة؟
- بعده: تفسر غياب Policies.

**14. Concurrency**

- تعلم: `lockForUpdate` والتحديث الشرطي.
- لماذا: آخر وحدة غذائية.
- افحص: `InventoryGateway::reserve`.
- تمرين: ماذا يعني `updated === 0` داخل الحلقة؟
- بعده: تشرح FEFO بجملة واحدة.

**15. Idempotency**

- تعلم: المفتاح + الفاعل + بصمة الجسم.
- لماذا: إعادة نموذج الدفع.
- افحص: `IdempotencyStore` وبداية `PlaceOrder::handle`.
- تمرين: أين تُخزن البصمة بالنسبة لـ `DB::transaction`؟
- بعده: تسمي السباق في القسم 12.

**16. Error handling**

- تعلم: `BusinessException` مقابل أخطاء الإطار.
- لماذا: العميل يعرض `message.ar` أو `message.en`.
- افحص: `bootstrap/app.php` و`ApiResponse::error`.
- تمرين: لماذا رسالة التحقق من Laravel ليست مترجمة إلى العربية في العارض؟
- بعده: تعدد رموز 409 التي رأيتها.

**17. Performance**

- تعلم: eager loading، وفهرس FULLTEXT، وN+1 المحمي بالكاش.
- لماذا: صفحة منتجات بلا `with` كانت ستضرب القاعدة لكل علاقة.
- افحص: `CatalogReader::query` و`withQty`.
- تمرين: كم استعلام كمية في أسوأ حال لصفحة فيها 20 منتجًا بمتغيرين قبل أن يسخن الكاش؟
- بعده: تميز كاش البطاقة عن كاش الكمية.

**18. Deployment**

- تعلم: ثلاثة عمليات PHP على نفس الكود.
- لماذا: المجدول والطابور ليسا داخل `artisan serve`.
- افحص: `docker-compose.yml` و`routes/console.php`.
- تمرين: ماذا يتوقف إذا أوقفت حاوية `scheduler` فقط؟
- بعده: تقول بوضوح إن الإنتاج `Unknown / Not verified`.

---

## 19. System Glossary

| المصطلح | العربية | English |
|---|---|---|
| Modular monolith | تطبيق واحد فيه وحدات بمجلدات، بلا شبكة داخلية بينه وبين نفسه. | One application split into module folders, with in-process calls. |
| `api/v1` | سابقة كل مسارات المتجر والأدمن. | The prefix on store and admin routes. |
| Sanctum | حزمة رموز Laravel. الرمز هنا personal access token. | Laravel’s token package. Tokens here are personal access tokens. |
| Ability | قدرة على الرمز: `customer` أو `admin`. | A token ability: `customer` or `admin`. |
| Permission | صلاحية Spatie مثل `orders.manage`. | A Spatie permission such as `orders.manage`. |
| Guard | حارس مصادقة. `customer` و`admin` و`web`. | An auth guard. `customer`, `admin`, and `web`. |
| Piaster | قرش. 100 قرش = 1 جنيه. الأعمدة `*_piasters`. | One piaster. 100 piasters = 1 EGP. Columns are `*_piasters`. |
| `percent_bp` | نقطة أساس. 10000 = 100 بالمئة. | A basis point field. 10000 = 100 percent. |
| Guest | زائر بلا `customer_id`، وسلته برمز. | A shopper with no `customer_id`. The cart token identifies the cart. |
| `X-Cart-Token` | ترويسة رمز السلة، ليست رمز دخول. | The cart token header. It is not a login token. |
| `Idempotency-Key` | مفتاح يمنع تكرار إنشاء الطلب لنفس الجسم. | A key that stops a repeated order create for the same body. |
| Snapshot | نسخة الاسم والسعر والعنوان على الطلب. | The copied name, price, and address stored on the order. |
| FEFO | أول صلاحية تنتهي تُصرف أولًا. | First expired, first out. The earliest expiry is allocated first. |
| `qty_on_hand` | الكمية الفعلية في الدفعة. | Physical quantity on the batch. |
| `qty_reserved` | كمية محجوزة لطلبات لم تُثبت أو لم تُلغَ. | Quantity reserved for orders not yet committed or released. |
| Available | `qty_on_hand - qty_reserved` للدفعة غير المنتهية. | `qty_on_hand - qty_reserved` on an unexpired batch. |
| Reserve | زيادة المحجوز وكتابة تخصيص `reserved`. | Increase reserved quantity and write an allocation in state `reserved`. |
| Commit | إنقاص الفعلي والمحجوز ونقل التخصيص إلى `committed`. | Decrease on-hand and reserved, and set the allocation to `committed`. |
| Release | إرجاع الكمية حسب حالة التخصيص ثم `released`. | Return quantity according to the allocation state, then mark `released`. |
| COD | الدفع عند الاستلام. الحالة الأولى `cod_pending`. | Cash on delivery. The first payment status is `cod_pending`. |
| Paymob | بوابة البطاقة. النجاح يأتي بويبهوك موقّع. | The card gateway. Success arrives as a signed webhook. |
| HMAC | توقيع SHA512 على حقول Paymob. | The SHA512 signature over Paymob fields. |
| Flash sale | تخفيض مؤقت على متغير بكمية مخصصة. | A timed discount on a variant with an allocated quantity. |
| Coupon | كوبون واحد على السلة: نسبة أو مبلغ أو شحن مجاني. | One cart coupon: percent, fixed amount, or free shipping. |
| `code_norm` | شكل الكوبون بعد التطبيع للمقارنة. | The coupon code after normalization, used for lookup. |
| Governorate / area | محافظة ومنطقة، وعليهما سعر شحن. | A governorate and an area, each able to carry a shipping rate. |
| Waybill | بوليصة HTML من لقطة العنوان. | An HTML delivery slip built from the address snapshot. |
| Stocktake | جلسة جرد `open` ثم `posted`. | A count session that moves from `open` to `posted`. |
| `BusinessException` | خطأ تجاري برمز ورسالتين. | A commerce error with a code and two messages. |
| Cache-aside | اقرأ الكاش ثم القاعدة عند الغياب. | Read the cache, then the database on a miss. |
| TTL | عمر المفتاح بالثواني. | How long a cache key lives, in seconds. |
| Queue worker | عملية `queue:work` تنفذ `ImportProducts`. | The `queue:work` process that runs `ImportProducts`. |
| Scheduler | عملية `schedule:work` تشغّل أوامر `routes/console.php`. | The `schedule:work` process that runs the commands in `routes/console.php`. |
| Gateway | صنف يمثل بوابة وحدة: مخزون أو شحن أو تسويق أو كتالوج. | A class that is another module’s doorway: inventory, shipping, marketing, or catalog. |
| `OptionalCustomer` | يقرأ رمز العميل إن وُجد على مسار عام. | Resolves a customer token when a public route received one. |
| `rating_avg` | عمود موجود وقيمته الافتراضية صفر. لا مراجعات. | A column that exists and defaults to zero. There are no reviews. |
| Mailpit | ملتقط بريد محلي في Docker. | The local mail catcher in Docker. |
| `Unknown / Not verified` | معلومة لا تكفي الملفات لإثباتها. | A fact the files are not enough to prove. |

---

## Route index

فهرس المسارات كما هي في ملفات `Routes/api.php` تحت السابقة `api/v1`. لم تُخترع مسارات إضافية.

The route index matches the `Routes/api.php` files under the `api/v1` prefix. No extra routes were added.

عامة: `GET /health`, `POST /auth/register`, `POST /auth/login`, `POST /auth/google`, `POST /auth/forgot-password`, `POST /auth/reset-password`, `GET /categories`, `GET /brands`, `GET /products`, `GET /products/{id}`, `GET /search/suggestions`, `GET /governorates`, `POST /cart`, `GET /cart`, `POST /cart/items`, `PATCH /cart/items/{id}`, `DELETE /cart/items/{id}`, `POST /cart/shipping-quote`, `POST /cart/coupon`, `DELETE /cart/coupon`, `POST /orders`, `GET /orders/track`, `POST /orders/{number}/cancellations`, `POST /payments/paymob/webhook`, `GET /flash-sales/today`, `GET /banners`, `GET /pages/{key}`, `GET /faqs`, `GET /contact`.

Public: `GET /health`, `POST /auth/register`, `POST /auth/login`, `POST /auth/google`, `POST /auth/forgot-password`, `POST /auth/reset-password`, `GET /categories`, `GET /brands`, `GET /products`, `GET /products/{id}`, `GET /search/suggestions`, `GET /governorates`, `POST /cart`, `GET /cart`, `POST /cart/items`, `PATCH /cart/items/{id}`, `DELETE /cart/items/{id}`, `POST /cart/shipping-quote`, `POST /cart/coupon`, `DELETE /cart/coupon`, `POST /orders`, `GET /orders/track`, `POST /orders/{number}/cancellations`, `POST /payments/paymob/webhook`, `GET /flash-sales/today`, `GET /banners`, `GET /pages/{key}`, `GET /faqs`, `GET /contact`.

عميل (`auth:customer` + `ability:customer`): `POST /auth/logout`, `GET /customer/me`, `PATCH /customer/me`, `GET /customer/addresses`, `POST /customer/addresses`, `PATCH /customer/addresses/{id}`, `DELETE /customer/addresses/{id}`, `GET /customer/orders`, `GET /customer/orders/{number}`, `POST /customer/orders/{number}/cancellations`, `POST /customer/orders/{number}/returns`.

Customer (`auth:customer` + `ability:customer`): `POST /auth/logout`, `GET /customer/me`, `PATCH /customer/me`, `GET /customer/addresses`, `POST /customer/addresses`, `PATCH /customer/addresses/{id}`, `DELETE /customer/addresses/{id}`, `GET /customer/orders`, `GET /customer/orders/{number}`, `POST /customer/orders/{number}/cancellations`, `POST /customer/orders/{number}/returns`.

أدمن مشترك (`auth:admin` + `ability:admin`): `POST /admin/auth/login` عام مع `throttle:auth`، ثم `POST /admin/auth/logout` و`GET /admin/me`.

Shared admin (`auth:admin` + `ability:admin`): public `POST /admin/auth/login` with `throttle:auth`, then `POST /admin/auth/logout` and `GET /admin/me`.

| الصلاحية / Permission | أمثلة المسارات / Example routes |
|---|---|
| `catalog.manage` | `/admin/categories`, `/admin/brands`, `/admin/products`, import, export, images, variants |
| `inventory.manage` | `/admin/variants/{id}/batches`, `/admin/batches/{id}`, movements, notifications, stocktakes |
| `orders.manage` | `/admin/orders`, status, tracking, notes, return decision, invoice, waybill, `/admin/customers` |
| `payments.view` | `PATCH /admin/orders/{number}/cod-collected` |
| `settings.manage` | `/admin/areas`, `/admin/shipping-rates`, `/admin/settings` |
| `content.manage` | `/admin/pages/{key}`, `/admin/faqs` |
| `marketing.manage` | `/admin/coupons`, `/admin/flash-sales`, `/admin/banners` |
| `reports.view` | `/admin/reports/overview`, `sales`, `expiry`, `shipping-returns`, `sales/export` |

`GET /up` مسار صحة Laravel من `bootstrap/app.php` وليس داخل `routes/api.php`.

`GET /up` is Laravel’s health route from `bootstrap/app.php`. It is not declared in `routes/api.php`.
