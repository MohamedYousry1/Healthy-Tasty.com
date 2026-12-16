# Tasks — Phase 1

ترتيب البناء من قسم 15 في الـ TRD. الأساس المشترك في `BACKEND.md`. الشحن في `SHIPPING_INTEGRATION.md`. العقد في `docs/api/`.

كل بند يغلق باختبار الميزة المقابل في `docs/planning/phases/phase-1.md` حيث ينطبق.

## 1. الهوية

- [x] Migrations: `customers`, `customer_addresses`, `admins`, Sanctum, Spatie, password reset.
- [x] رفض عميل بلا بريد وبلا موبايل. البريد والموبايل فريدان وكل منهما اختياري بشرط وجود الآخر.
- [x] عنوان افتراضي واحد. تعيين الجديد يلغي السابق داخل المعاملة.
- [x] `POST /auth/register` يقبل بريدًا أو موبايلًا. الرد 201 مع `token` و `customer`.
- [x] `POST /auth/login`, `POST /auth/logout` يلغي الرمز الحالي.
- [x] `POST /auth/google` يتحقق بالباكدج `google/auth` من التوقيع والجمهور `GOOGLE_CLIENT_ID`. الرمز بلا بريد أو ببريد غير موثّق عند Google يُرفض. الربط بـ `google_sub` ثم بالبريد. حساب جديد بلا موبايل مسموح. النجاح 200 في الإنشاء والدخول. حساب غير موثّق يُستولى عليه وتُلغى جلساته. حساب موثّق يحتفظ بكلمة المرور. بريد مربوط بحساب Google آخر يرجع 409.
- [x] التسجيل والدخول بالبريد يقبلان `@gmail.com` فقط. Google وتعديل الملف لا يفرضان Gmail.
- [x] بطاقة العميل ترجع `email_verified`. التسجيل ببريد يرسل رابطًا موقّعًا لستين دقيقة. `GET /auth/email/verify/{id}/{hash}` و `POST /auth/email/resend`. غياب التوثيق لا يمنع الشراء.
- [x] تغيير البريد يمسح التوثيق و `google_sub`، ويستبدل كلمة المرور، ويلغي الرموز، ويرسل رابطًا جديدًا. البريد وكلمة المرور لا يتغيران معًا. إعادة التعيين توثّق البريد إن كان فارغًا وتلغي الرموز. `password_confirmation` لا يُقرأ من العميل.
- [x] `POST /auth/forgot-password` و `POST /auth/reset-password` على جداول الاستعادة بالبريد.
- [x] حد 5 طلبات في الدقيقة لكل IP على التسجيل والدخول.
- [x] إن وُجدت `X-Cart-Token` عند التسجيل أو الدخول: دمج السلة. سلة الحساب الفارغة تُحذف. نفس المتغير تُجمع كمياته.
- [x] `GET/PATCH /customer/me` والعناوين: قائمة، إنشاء، تعديل، حذف.
- [x] `POST /admin/auth/login` و logout و `GET /admin/me`.

## 2. الكتالوج والقواميس

- [x] تصنيفات بعمق مستويين. الأب بلا أب. slug فريد. أعمدة `*_norm`.
- [x] براندات، مسببات البذور (`nuts`, `lactose`, `gluten`, `sesame`, `soy`)، وسوم البذور (`keto`, `vegan`, `gluten_free`, `sugar_free`, `high_protein`, `diabetic_friendly`).
- [x] منتج بحالات `draft`, `active`, `hidden`. إخفاء بدل الحذف إذا وُجدت بنود طلب أو دفعات.
- [x] `POST /admin/products` يقبل المتغيرات الاختيارية في نفس الجسم حتى تصبح السلعة قابلة للبيع في طلب واحد.
- [x] تغذية `per_100` و `per_serving`. شهادات. صور بحد 5MB.
- [x] متغير بلا عمود كمية. `price_piasters` و `reorder_qty`. تعديل السعر يكتب `variant_price_logs`.
- [x] فهرس FULLTEXT ngram على الاسم والمكونات باللغتين.
- [x] كاش `catalog:categories`, `catalog:brands`, `catalog:allergens`, `catalog:dietary-tags`, `catalog:product:{id}`, و `catalog:version`.
- [x] مسارات الأدمن للتصنيف والبراند والقاموس والمنتج والصورة والمتغير حسب 11.2.

## 3. المخزون ثم القراءة

- [x] `batches` بكود تشغيلة فريد مع المتغير، `expires_on`, `qty_on_hand`, `qty_reserved`, `unit_cost_piasters`.
- [x] المتاح = `qty_on_hand - qty_reserved` حيث الصلاحية لم تنتهِ بتوقيت القاهرة.
- [x] `POST /admin/variants/{id}/batches` و `PATCH /admin/batches/{id}`.
- [x] حركة يدوية `damaged` أو `adjustment` أو `inbound` فقط. `reserved` و `outbound` و `released` يكتبها مسار الطلب.
- [x] `GET /admin/stock-movements`.
- [x] كاش `catalog:qty:{variant_id}` لخمس عشرة ثانية للعرض فقط. تأكيد الطلب لا يمسحه. تعديل دفعة أو حركة أدمن يمسحه.
- [x] `GET /products` بالفلاتر: `q`, `category_id`, `brand_id`, `dietary_tag_ids[]`, `exclude_allergen_ids[]`, `price_min_piasters`, `price_max_piasters`, `sort`, `page`, `per_page`.
- [x] الفلاتر بـ AND. الوسوم كلها مطلوبة. أي مسبب مختار يخفي المنتج. تصنيف الأب يضم الأبناء.
- [x] `GET /products/{id}` للمنتج `active` فقط، مع الوصف والمكونات والتخزين والمنشأ والمصنّع والترخيص والشهادات والتغذية والمتغيرات.
- [x] `GET /search/suggestions` بعد حرفين، حد 10، كاش `search:suggest:{q}`، حد معدل 60 في الدقيقة.
- [x] `catalog:best-selling` والأمر `catalog:rebuild-best-selling` كل 15 دقيقة.
- [x] `flash: null` و `rating_avg: 0` في البطاقة.

## 4. الشحن والسلة

- [x] مهام `SHIPPING_INTEGRATION.md`.
- [x] `GET /governorates` من الكاش.
- [x] `POST /cart` بجسم فارغ يصدر `token` طوله 64 خانة ويستمر 30 يومًا من آخر تحديث.
- [x] `GET /cart` وبنود الإضافة والتعديل والحذف. ترويسة `X-Cart-Token`.
- [x] فريد (`cart_id`, `product_variant_id`).
- [x] `POST /cart/shipping-quote`.
- [x] قراءة السلة من MySQL في كل طلب. لا كاش لبند السلة.

## 5. الطلب COD

- [x] `POST /orders` بترويسة `Idempotency-Key` إلزامية، وحد 10 في الدقيقة.
- [x] ضيف يرسل `customer` و `address`. عميل يرسل `address_id` أو عنوانًا جديدًا مع `save_address: true`.
- [x] `payment_method: cod`. البريد ليس إلزاميًا في COD.
- [x] معاملة واحدة: لقطة المتغير، تسعير البوابة التسويقية بسعر الأساس، عرض الشحن، ثم حجز الدفعة الأقرب صلاحية بالتحديث الشرطي في 8.1.
- [x] COD ينقل الحجز إلى `committed` في نفس المعاملة. الحالة `confirmed` والمال `cod_pending`.
- [x] نفاد الكمية بعد تجربة الدفعات: `stock_unavailable` وإلغاء المعاملة.
- [x] طلبان متزامنان على آخر كمية: واحد ينجح.
- [x] الرد 201: `number`, `status`, `payment_status`, `payment_method`, `total_piasters`, `payment: null`.
- [x] رقم بشري `HT-YYYYMMDD-######`.

## 6. Paymob

- [x] إعدادات `PAYMOB_*`. التجربة المحلية عبر نفق HTTPS لأن الويبهوك لا يصل إلى localhost.
- [x] بعد حفظ الطلب وحجز المخزون، وخارج قفل الصفوف: رمز المصادقة (كاش 50 دقيقة)، ثم طلب التجارة، ثم مفتاح الدفع.
- [x] `amount_cents` يساوي قروش النظام. العملة `EGP`. `merchant_order_id` رقم طلبنا. `expiration` = `reservation_minutes * 60`.
- [x] فشل HTTP يحرر الحجز وينقل الطلب إلى `payment_failed`.
- [x] الرد يبقي `pending_payment` ويضيف `payment.iframe_url`.
- [x] `POST /payments/paymob/webhook` بتحقق HMAC على ترتيب الحقول في قسم 12. حد 60 في الدقيقة.
- [x] جدول الأثر في قسم 12: تكرار بلا أثر، نجاح يثبّت، فشل يحرر، `pending` يبقي الحجز، اختلاف مبلغ يضع `review`.
- [x] إعادة توجيه المتصفح ليست مصدر الحالة. لا مسار يقرأها.
- [x] الأمر `reservations:release` كل دقيقة.
- [x] استرداد Paymob بعد موافقة الأدمن عبر `POST /api/acceptance/void_refund/refund`. الفشل يبقي `refund_pending`.

## 7. ما بعد الدفع

- [x] `GET /orders/track` بالرقم والموبايل المطابق. البنود أسماء وكميات فقط.
- [x] إلغاء ضيف بالجسم `mobile` و `reason`. إلغاء عميل بـ `reason`. مسموح قبل `out_for_delivery`.
- [x] بعد الموافقة ترجع الكمية إلى الدفعة إذا كانت الصلاحية سارية.
- [x] COD غير المحصّل يعود ماله `unpaid`. COD المحصّل يصبح `refund_pending` ثم `refunded` بقرار أدمن.
- [x] استرجاع بعد التسليم بجسم `reason` و `unopened_ack`. رفض المفتوح ورفض ما خرج عن `return_window_hours`.
- [x] قائمة طلبات العميل وتفاصيل طلبه.
- [x] أدمن: قائمة بالفلاتر `status`, `payment_method`, `governorate_id`, `date_from`, `date_to`, `q`. تفاصيل. تغيير حالة مع سجل. تتبع. ملاحظة. قرار استرجاع. تحصيل COD بصلاحية `payments.view`.
- [x] فاتورة HTML وبوليصة HTML من اللقطة: الاسمان، الكميات، القروش بخانتين للعرض، الشحن، الإجمالي، العنوان، ورقم التتبع في البوليصة.
- [x] انتقال ممنوع يرجع 409.

## 8. الإعدادات التي تُقرأ هنا

- [x] `GET/PATCH /admin/settings` بجسم `store_settings` كامل.
- [x] هذه الشريحة تقرأ مهلة الحجز وحد الشحن المجاني ومفتاحي COD و Paymob.
- [x] حقول واتساب والضريبة تُحفظ في نفس الجسم ولا تُعرض في API عام حتى الشريحة 3.
- [x] مسح `store:public` عند التعديل.
