# Shipping — مناطق الشحن

الشحن في هذا الإصدار مناطق يدوية داخل وحدة `Shipping`. لا استدعاء لبوسطة أو أرامكس أو ميلرز، ولا تسوية تحصيل COD مع شركة شحن. ذلك مؤجّل في مرحلة المنتج، ورقم التتبع هنا حقل يكتبه الأدمن.

المصدر: TRD 7.2، بوابة `ShippingGateway.quote`، مفاتيح `shipping:*`، ومسارات المحافظات والمناطق والأسعار والبوليصة.

تُبنى داخل الشريحة 1 بعد الكتالوج وقبل السلة، حسب ترتيب قسم 15.

## البيانات

- [x] `governorates`: `code` فريد، `name_ar`, `name_en`, `is_active`. Seeder لمحافظات مصر السبع والعشرين باللغتين. الرسوم ليست على هذا الجدول.
- [x] `areas`: تابعة لمحافظة، بالاسمين و `is_active`. الجدول فارغ حتى يضيف الأدمن مناطقًا.
- [x] `shipping_rates`: `governorate_id`, `area_id` اختياري، `fee_piasters`, `eta_min_days`, `eta_max_days`, `is_active`.
- [x] فهرس فريد على `area_id` حيث القيمة غير فارغة. فهرس فريد على `governorate_id` حيث `area_id` فارغ.

## التسعير

- [x] `ShippingGateway.quote(governorateId, areaId, merchandiseSubtotal): ShippingQuote`.
- [x] معدل المنطقة إن وُجد، وإلا معدل المحافظة.
- [x] حد الشحن المجاني من `store_settings.free_shipping_threshold_piasters`. عند بلوغه تصبح الرسوم صفرًا.
- [x] الكوبون `free_shipping` في الشريحة 2 يصغّر الرسوم بعد هذا الحساب، داخل `MarketingGateway` لا داخل جدول الأسعار.
- [x] `POST /cart/shipping-quote` يقرأ `shipping:rate:{governorate_id}:{area_id}` و `store:public` ثم يحسب على مجموع السلة الحالي. جسم العرض نفسه لا يُحفظ. غياب المنطقة في المفتاح يُمثَّل بـ `0`.
- [x] الرد يملأ `shipping_fee_piasters`, `eta_min_days`, `eta_max_days`, `amount_remaining_for_free_shipping_piasters`, `total_piasters`.
- [x] الحقل الرقمي للمتبقي حتى الشحن المجاني جزء من رد السلة من الشريحة 1. عرض غني في الواجهة ليس جزءًا من هذا الـ API.

## الكاش

| المفتاح | المحتوى | المدة | المسح |
|---|---|---|---|
| `shipping:governorates` | محافظات نشطة ومعها المناطق النشطة | 24 ساعة | تعديل منطقة |
| `shipping:rate:{governorate_id}:{area_id}` | الرسوم ونافذة الأيام | 24 ساعة | تعديل سعر |

`GET /governorates` يقرأ المفتاح الأول. قائمة الأدمن للمناطق والأسعار تبقى على MySQL.

## المسارات

عام، الشريحة 1:

- [x] `GET /api/v1/governorates`

عميل، الشريحة 1، ترويسة السلة:

- [x] `POST /api/v1/cart/shipping-quote` بالجسم `governorate_id` و `area_id`

أدمن بصلاحية `settings.manage`:

- [x] `GET` و `POST /api/v1/admin/areas`
- [x] `PATCH /api/v1/admin/areas/{id}`
- [x] `GET` و `POST /api/v1/admin/shipping-rates`
- [x] `PATCH /api/v1/admin/shipping-rates/{id}`

حد الشحن المجاني يُعدَّل مع باقي `store_settings` عبر `GET/PATCH /admin/settings`، لا بمسار شحن مستقل.

## الطلب والبوليصة

- [x] لقطة العنوان على الطلب: المحافظة، المنطقة الاختيارية، السطر، المبنى، الدور، الشقة، و `address_snapshot` لاسمي المحافظة والمنطقة وقت الشراء.
- [x] `shipping_fee_piasters` على الطلب بعد تطبيق حد الشحن المجاني.
- [x] `PATCH /admin/orders/{number}/tracking` يكتب `tracking_number`. التتبع العام يرجعه مع الحالة وأسماء البنود والكميات.
- [x] `GET /admin/orders/{number}/waybill` يرجع HTML من اللقطة، وفيه رقم التتبع.
- [x] عنوان بلا معدل نشط يفشل التحقق عند عرض الشحن وعند إنشاء الطلب. لا سعر افتراضي صامت.

## القبول

- [x] محافظة مفعّلة بلا منطقة تُسعَّر بمعدل المحافظة.
- [x] منطقة لها معدل خاص تُسعَّر به لا بمعدل المحافظة.
- [x] مجموع البضاعة عند حد الشحن المجاني أو فوقه يرجع رسومًا صفرًا والمتبقي صفرًا.
- [x] تحت الحد، `amount_remaining_for_free_shipping_piasters` يساوي الفرق.
- [x] تعديل سعر من الأدمن يظهر في عرض الشحن التالي بعد مسح `shipping:rate`.
- [x] البوليصة تعرض عنوان اللقطة ورقم التتبع بعد أن يكتبه الأدمن، لا عنوانًا حيًا من جدول العميل.
