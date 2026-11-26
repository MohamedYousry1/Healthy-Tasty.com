# Tasks — Phase 4

تبدأ بعد قبول الشريحة 3. قرارات `docs/planning/phases/ask-4.md` مغلقة: واجهة في مستودع مستقل، عقد العميل فقط، العربية أولًا مع RTL وتبديل إنجليزي، إتمام الضيف يبقى. الإطار ومكتبة العرض وعنوان الأصل لم يُسمَّيا بعد. لا مسار جديد ولا جدول. التفاصيل والقبول في `docs/planning/phases/phase-4.md`. العقد `docs/api/openapi-customer.yaml`.

## 1. حدود الواجهة

- [ ] أصل الواجهة من `CORS_ALLOWED_ORIGINS`. عنوان رجوع Paymob صفحة انتظار، لا مصدر حالة.
- [ ] كل طلب من عقد العميل تحت `/api/v1`. لا استدعاء لـ `/api/v1/admin` ولا تخزين رمز أدمن.
- [ ] الغلاف `data` / `meta` / `errors`. القوائم تقرأ `page` و `per_page` و `total` و `last_page`.
- [ ] المبالغ من الحقول المنتهية بـ `_piasters` وتُعرض بالجنيه بخانتين. الواجهة لا تعيد حساب خصم أو شحن أو ضريبة.
- [ ] حقول المحتوى تُعرض من `ar` أو `en` حسب لغة الشاشة. اسم العميل وعنوانه حقل واحد.
- [ ] رمز العميل في `Authorization: Bearer`. الخروج يستدعي `POST /auth/logout` ثم يمسح الرمز محليًا.
- [ ] `X-Cart-Token` يُحفظ بعد `POST /cart` ويُرسل مع السلة والشحن والطلب، ومع التسجيل والدخول و Google لدمج السلة.
- [ ] `Idempotency-Key` جديد لكل محاولة `POST /orders`. إعادة نفس المحاولة بنفس الجسم لا تنشئ طلبًا ثانيًا.
- [ ] رموز `errors[].code` تظهر برسالة مفهومة، ومنها `stock_unavailable` و `coupon_minimum` و `coupon_not_combinable` و `flash_limit` و `return_window_closed` و `opened_not_returnable`. حالة 429 لا تعيد الإرسال فورًا.

## 2. المتجر

- [ ] الرئيسية من `GET /banners` و `GET /flash-sales/today` و `GET /categories`.
- [ ] عدّاد العرض من `starts_at` و `ends_at` و `server_now`. نفاد الكمية يتبع `sold_out_behavior` الراجع في البطاقة.
- [ ] القائمة من `GET /products`. الفلاتر معًا: تصنيف، براند، وسوم غذائية، استبعاد مسببات، مدى سعر، و `q`.
- [ ] الفرز `cheapest` و `newest` و `best_selling` و `rating`. التقييم يُعرض كما رجع، وقيمته صفر حتى تُبنى المراجعات.
- [ ] الترقيم من `meta`. تغيير الفلتر يعيد الصفحة إلى الأولى.
- [ ] الاقتراحات من `GET /search/suggestions` بعد حرفين، بحد 10، والنوع `product` أو `brand`.
- [ ] صفحة المنتج من `GET /products/{id}`: المتغير وسعره ووزنه، التغذية لكل 100 جم ولكل حصة، المكونات، شارات الحساسية، التخزين، المنشأ، الشهادات.
- [ ] أقرب صلاحية، أو عبارة الحد الأدنى إن رجعت السياسة هكذا. المصدر الرد لا نص مثبت.
- [ ] شارة الفلاش من `flash` حين لا يكون `null`. المنتج `hidden` أو `draft` لا يُعرض من مسار عام.

## 3. السلة

- [ ] إنشاء السلة عند أول إضافة إن غاب الرمز. العمر 30 يومًا من آخر تحديث على السيرفر.
- [ ] `GET /cart` ثم `POST /cart/items` و `PATCH /cart/items/{id}` و `DELETE /cart/items/{id}`.
- [ ] نفس المتغير بند واحد. الكمية تتعدل على البند القائم.
- [ ] الإضافة لا تعرض الحجز كخصم مخزون. الرفض عند إنشاء الطلب فقط.
- [ ] `GET /governorates` ثم `POST /cart/shipping-quote` بعد المحافظة والمنطقة. الرسوم والمدة والمتبقي للشحن المجاني من الرد.
- [ ] `POST /cart/coupon` للمعاينة و `DELETE /cart/coupon` للإزالة. جملة الخصم من رد السلة. التثبيت داخل الطلب.

## 4. إتمام الطلب والدفع

- [ ] ضيف: الاسم والموبايل والعنوان في جسم `POST /orders`، بجانب رابط لإنشاء حساب.
- [ ] عميل: `address_id`، أو عنوان جديد مع `save_address: true`.
- [ ] طرق الدفع المعروضة `cod` و `paymob` كما رجعت في السلة أو إعداد المتجر العام.
- [ ] COD يعرض النجاح عند `confirmed` والمال `cod_pending`.
- [ ] Paymob يفتح `payment.iframe_url` ويبقي الشاشة على `pending_payment`.
- [ ] رجوع المتصفح من Paymob يقرأ حالة الطلب ولا يرسم نجاحًا قبل `confirmed`. `expired` و `payment_failed` شاشات فشل.
- [ ] فشل إنشاء الطلب يعرض الرمز الراجع: مخزون، كوبون، فلاش، أو تعارض مفتاح التكرار.

## 5. التتبع والمحتوى

- [ ] تتبع الضيف `GET /orders/track` برقم الطلب والموبايل: الحالة ورقم التتبع إن وُجد.
- [ ] إلغاء الضيف `POST /orders/{number}/cancellations` بالموبايل والسبب، والزر قبل `out_for_delivery` فقط.
- [ ] الصفحات `GET /pages/{key}` للمفاتيح `about` و `returns` و `shipping` و `contact`.
- [ ] الأسئلة من `GET /faqs` مرتبة كما رجعت.
- [ ] التواصل من `GET /contact`. رابط واتساب `https://wa.me/{number}` حين يكون الرقم موجودًا، ويختفي حين يغيب.

## 6. الحساب

- [ ] `POST /auth/register` و `POST /auth/login` ببريد أو موبايل. حد الواجهة يحترم رفض 429.
- [ ] `POST /auth/google` يرسل رمز Google ID token بعد موافقة الشاشة. الواجهة لا تتحقق من التوقيع.
- [ ] `POST /auth/forgot-password` بالبريد، ثم `POST /auth/reset-password` بالرمز والبريد وكلمة المرور وتأكيدها.
- [ ] التسجيل والدخول و Google يرسلون `X-Cart-Token` إن وُجدت سلة زائر.
- [ ] نظرة الحساب: `GET /customer/me`، آخر الطلبات من `GET /customer/orders`، والعنوان الافتراضي من `GET /customer/addresses`. بلا أرقام مبيعات.
- [ ] `PATCH /customer/me` للاسم والبريد والموبايل. تغيير كلمة المرور يرسل `password` و `password_confirmation`. الحساب يبقى ببريد أو موبايل.
- [ ] العناوين: `GET/POST /customer/addresses` و `PATCH/DELETE /customer/addresses/{id}`. افتراضي واحد. تعيين الجديد يلغي السابق على السيرفر.

## 7. طلبات العميل

- [ ] القائمة `GET /customer/orders` والتفاصيل `GET /customer/orders/{number}` من لقطة الطلب: البنود، خصم الفلاش، خصم الكوبون، الشحن، الإجمالي، الحالة، رقم التتبع.
- [ ] جملة حالة المال منفصلة عن جملة حالة التشغيل: مدفوع، دفع عند الاستلام، بانتظار التحصيل، فشل، انتهت المهلة.
- [ ] الإلغاء `POST /customer/orders/{number}/cancellations` بالسبب، ظاهر قبل `out_for_delivery` فقط.
- [ ] الاسترجاع `POST /customer/orders/{number}/returns` بعد `delivered`، مع السبب و `unopened_ack: true`، وداخل نافذة `return_window_hours` من `delivered_at`.
- [ ] `opened_not_returnable` و `return_window_closed` يظهران كما رجعا. بعد الإرسال الحالة `return_requested` إلى أن يقرر الأدمن.

## 8. إغلاق الشريحة

- [ ] مسار قبول المرحلة على الواجهة: فلاتر، صلاحية، دمج سلة، COD، انتظار Paymob، كوبون مرفوض، إلغاء، استرجاع مرفوض، صفحات من الـ API.
- [ ] لا طلب شبكة من الواجهة نحو `/api/v1/admin`.
- [ ] عقد الشرائح 1–3 بلا تغيير. هذه الشريحة لا تضيف مسارًا ولا عمودًا.
