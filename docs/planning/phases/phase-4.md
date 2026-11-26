# Phase 4 — واجهة العميل

شريحة الواجهة. تُبنى بعد قبول الشريحة 3. لا تضيف مسارًا ولا جدولًا ولا قاعدة بيع. تستهلك العقد القائم في `docs/api/openapi-customer.yaml` وشرحه في `docs/api/CUSTOMER_API_SPEC.md`.

المصدر: قصص Epics 1–5 في `docs/specs/healthy-food-ecommerce-spec.md`، وقواعد الأقسام 8 و 9 من الـ PRD، ومسارات العميل في الشرائح 1–3.

هذه الشريحة ليست مرحلة المنتج المؤجّلة. المراجعات، المقارنة، قائمة الأمنيات، إعادة الطلب، الولاء، والاشتراك الدوري تبقى خارجها. وليست لوحة أدمن.

ترتيب البناء في `docs/planning/tasks/phase-4.md`. قرارات `docs/planning/phases/ask-4.md` مغلقة.

## يعتمد على

الشرائح 1 و 2 و 3 مقبولة: الكتالوج، السلة، الشحن، الطلب، الحساب، التتبع، الإلغاء، الاسترجاع، الكوبون، الفلاش سيل، البانر، الصفحات، الأسئلة، والتواصل.

الواجهة لا تحسب سعرًا ولا خصمًا ولا مخزونًا ولا ضريبة. كل رقم معروض يأتي من الرد. المبالغ قروش صحيحة: `15000` تُعرض 150.00 جنيه.

## مسار الأدمن

يبقى كما هو. لا سيرفر ثانٍ، ولا أساس مسار جديد، ولا نقل لمسارات `/api/v1/admin`.

الفصل قائم داخل التطبيق الواحد:

- مسارات الأدمن تحت `/api/v1/admin`، بحارس `admin` وقدرة الرمز `admin` واسم الصلاحية.
- مسارات المتجر والعميل تحت `/api/v1` من غير مقطع `admin`، وقدرة رمز العميل `customer`.
- عقدان: `openapi-customer.yaml` و `openapi-admin.yaml`.

واجهة هذه الشريحة تقرأ عقد العميل فقط. لا تستدعي `/admin` ولا تخزّن رمز أدمن. لوحة الأدمن، إن بُنيت لاحقًا، عميل ثانٍ على نفس التطبيق ونفس الأصل `/api/v1`.

## داخل النطاق

المتجر العام، ثم حساب العميل بعد الدخول. اللغة المعروضة تُختار في الواجهة. الرد دائمًا فيه `ar` و `en` لحقول المحتوى. اسم العميل وعنوانه حقل واحد.

### المتجر

- الرئيسية: بانرات `GET /banners`، عروض اليوم `GET /flash-sales/today`، وشجرة التصنيفات `GET /categories`.
- القائمة: `GET /products` مع `category_id` و `brand_id` و `dietary_tag_ids[]` و `exclude_allergen_ids[]` و `price_min_piasters` و `price_max_piasters` و `q` و `sort` والترقيم. الفلاتر تُجمع معًا. الفرز: `cheapest` و `newest` و `best_selling` و `rating`. قيمة التقييم تبقى صفرًا، والفرز يعمل.
- البحث: `GET /search/suggestions` بعد حرفين، بحد 10، والنوع `product` أو `brand`.
- صفحة المنتج: `GET /products/{id}`. المتغير بسعره ووزنه. التغذية لكل 100 جم ولكل حصة. المكونات. شارات الحساسية. أقرب صلاحية، أو عبارة الحد الأدنى للصلاحية إن رجعت السياسة هكذا. التخزين والمنشأ والشهادات. شارة الفلاش من جسم `flash` حين لا يكون `null`. العدّاد من `starts_at` و `ends_at` و `server_now`.
- السلة: إنشاء `POST /cart` ثم حفظ `X-Cart-Token`. القراءة والتعديل والحذف على بنودها. عمر السلة 30 يومًا من آخر تحديث على السيرفر. الإضافة لا تحجز مخزونًا.
- الشحن في السلة: `POST /cart/shipping-quote` بعد المحافظة والمنطقة. الرد هو الرسوم والمدة والمتبقي لحد الشحن المجاني إن وُجد حد.
- الكوبون: `POST /cart/coupon` معاينة فقط، و `DELETE /cart/coupon` لإزالته. التثبيت داخل `POST /orders`.
- إتمام الطلب: `POST /orders` مع `Idempotency-Key`. ضيف يرسل الاسم والموبايل والعنوان. عميل مسجّل يرسل `address_id`، أو عنوانًا جديدًا مع `save_address: true`. الدفع `cod` أو `paymob` كما رجعه عرض الطرق.
- COD: الطلب يرجع `confirmed` والمال `cod_pending`.
- Paymob: الطلب يبقى `pending_payment` والرد فيه `payment.iframe_url`. صفحة رجوع المتصفح ليست تأكيدًا. الشاشة تعرض انتظار التأكيد وتقرأ الحالة من الطلب. انتهاء المهلة (الافتراضي 15 دقيقة) أو فشل الدفع يظهر `expired` أو `payment_failed`.
- تتبع الضيف: `GET /orders/track` برقم الطلب والموبايل. الحالة ورقم التتبع إن كتبه الأدمن. إلغاء الضيف `POST /orders/{number}/cancellations` بالموبايل والسبب، قبل `out_for_delivery`.
- المحتوى: `GET /pages/{key}` للمفاتيح `about` و `returns` و `shipping` و `contact`. `GET /faqs`. `GET /contact` وفيه رابط `https://wa.me/{number}` حين يكون الرقم مضبوطًا.

### الحساب

- التسجيل والدخول: `POST /auth/register` و `POST /auth/login` ببريد أو موبايل. `POST /auth/google` برمز Google ID token. `POST /auth/forgot-password` ثم `POST /auth/reset-password`. الخروج `POST /auth/logout` يلغي الرمز الحالي.
- إن وُجد `X-Cart-Token` عند التسجيل أو الدخول تُدمج سلة الزائر. نفس المتغير تُجمع كمياته.
- نظرة الحساب: الاسم من `GET /customer/me`، آخر الطلبات من `GET /customer/orders`، والعنوان الافتراضي من `GET /customer/addresses`. بلا مؤشرات مبيعات.
- الملف: `PATCH /customer/me` للاسم والبريد والموبايل، ومع تغيير كلمة المرور الحقلان `password` و `password_confirmation`. السجل يبقى ببريد أو موبايل.
- العناوين: قائمة وإنشاء وتعديل وحذف. عنوان افتراضي واحد.
- الطلبات: `GET /customer/orders` و `GET /customer/orders/{number}` من لقطة الطلب: البنود، خصم الفلاش، خصم الكوبون، الشحن، الحالة، رقم التتبع.
- الإلغاء: `POST /customer/orders/{number}/cancellations` قبل `out_for_delivery`، مع سبب. الزر يختفي بعد الخروج للتسليم.
- الاسترجاع: `POST /customer/orders/{number}/returns` بعد `delivered` وداخل `return_window_hours` من `delivered_at` (الافتراضي 48 ساعة) ومع `unopened_ack: true`. القرار للأدمن بعد الإرسال.

## حالات تظهر للعميل

التشغيل: `pending_payment`، `confirmed`، `being_prepared`، `out_for_delivery`، `delivered`، `cancelled`، `return_requested`، `returned`، `refunded`، `expired`، `payment_failed`.

المال منفصل: `unpaid`، `pending`، `paid`، `failed`، `cod_pending`، `cod_collected`، `refund_pending`، `refunded`. الواجهة تعرض جملة مفهومة (مدفوع، دفع عند الاستلام، بانتظار التحصيل، فشل، انتهت المهلة) من غير إظهار اسم الحقل الداخلي كعنوان.

رسائل الرفض تُقرأ من `errors[].code`: `stock_unavailable`، `reservation_expired`، `coupon_invalid`، `coupon_minimum`، `coupon_limit`، `coupon_not_combinable`، `flash_limit`، `payment_amount_mismatch`، `idempotency_conflict`، `invalid_status_transition`، `return_window_closed`، `opened_not_returnable`، ومع 401 و 422 و 429.

## خارج النطاق

- أي مسار تحت `/api/v1/admin`، بما فيه الفاتورة والبوليصة والتقارير والجرد.
- مقارنة منتجين، مراجعات، «نبّهني عند التوفر»، إعادة الطلب بنقرة، قائمة أمنيات، اشتراك دوري، نقاط ولاء، OTP قبل COD.
- فوري أو محفظة كبوابة مستقلة. ما يفعّله التاجر داخل Paymob يظهر في صفحة Paymob.
- رقم تتبّع تكتبه الواجهة، أو استدعاء شركة شحن.
- ضريبة تُضاف فوق سعر البيع. `tax_rate_bp` عرض على فاتورة الأدمن.
- مقالات ووصفات، وحدث مشاهدة للفلاش سيل.
- تطبيق موبايل. هذه الشريحة واجهة ويب.

## القبول

- زائر يصفّي بوسم غذائي ويستبعد مسببًا، ويفتح منتجًا بلغتين ويرى أقرب صلاحية.
- سلة زائر تبقى برمزها، ثم تندمج بعد الدخول، ونفس المتغير لا يتكرر كبندين.
- ضيف يتمم COD ويرى `confirmed`. طلب ثانٍ على آخر كمية يظهر `stock_unavailable` لأحدهما.
- ضيف يختار Paymob فيبقى الطلب `pending_payment` بعد رجوع المتصفح، ولا تُعرض شاشة نجاح إلا بعد تغيّر الحالة من قراءة الطلب.
- كوبون تحت الحد الأدنى يظهر `coupon_minimum`. كوبون لا يُدمج مع فلاش ساري يظهر `coupon_not_combinable`.
- عميل يلغي قبل `out_for_delivery`. بعد هذه الحالة زر الإلغاء غير موجود.
- استرجاع بعبوة مفتوحة يُرفض بـ `opened_not_returnable`. خارج النافذة يُرفض بـ `return_window_closed`.
- صفحات السياسات والأسئلة ورابط واتساب تُقرأ من الـ API، لا من نص مثبت في الواجهة.
- لا طلب من الواجهة يضرب `/api/v1/admin`.

الدمج بعد إغلاق `ask-4.md` ثم اخضرار هذه المسارات على الواجهة، من غير تغيير عقد الشرائح 1–3.
