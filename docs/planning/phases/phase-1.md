# Phase 1 — البيع الأساسي

شريحة التسليم الأولى من `docs/specs/healthy-food-ecommerce-trd.md`. الهدف: زائر يتصفح كتالوجًا غذائيًا، يملأ سلة، ويُتم طلب COD أو Paymob. أدمن يدير الكتالوج والدفعات والطلبات والشحن.

المصدر: أقسام TRD 2–12 للوحدات المذكورة هنا، والمسارات 11.1 و 11.2، والقبول في قسم 14، وترتيب البناء في قسم 15.

هذه الشريحة ليست مرحلة المنتج المؤجّلة. المراجعات، أدوار الموظفين، وربط شركة الشحن تبقى خارجها.

## يعتمد على

لا شيء سابق داخل المنتج. هذه الشريحة تُنشئ التشغيل: Docker، القاعدة، Redis، الحراس، وجداول Spatie. الدور الوحيد المسنَد هو `admin` بكل الصلاحيات.

## داخل النطاق

- Identity للعميل والأدمن: تسجيل، دخول، Google ID token، توثيق البريد، استعادة كلمة المرور بالبريد، عناوين العميل. بريد التسجيل والدخول `@gmail.com` فقط، والتوثيق لا يقفل الشراء.
- كتالوج ثنائي اللغة: تصنيفات بمستويين، براندات، مسببات، وسوم غذائية، منتج، متغيرات، صور، تغذية، شهادات.
- مخزون بالدفعات: كمية متاحة مشتقة، أقرب صلاحية، حركات يدوية `damaged` و `adjustment` و `inbound`.
- شحن بمناطق يدوية وعرض سعر. التفاصيل في `docs/planning/tasks/SHIPPING_INTEGRATION.md`.
- سلة زائر 30 يومًا، ودمجها عند دخول العميل.
- طلب ضيف أو عميل. COD يُخصم فورًا. Paymob يحجز ثم يثبّت عند الويبهوك.
- إلغاء قبل `out_for_delivery`، واسترجاع بعد التسليم بشرط الإقرار بأن العبوة غير مفتوحة وداخل `return_window_hours`.
- فاتورة HTML وبوليصة HTML من لقطة الطلب.
- كاش القراءة في قسم 10 ما عدا مفاتيح المحتوى والتسويق والتقارير.

## خارج النطاق

- كوبون، فلاش سيل، بانر، وتقاريرهما. الشريحة 2. حقل `flash` في البطاقة موجود وقيمته `null`.
- صفحات، FAQ، تواصل واتساب، جرد، تنبيهات، overview، استيراد وتصدير. الشريحة 3.
- `rating_avg` يبقى صفرًا. معامل الفرز `rating` يعمل والعقود لا تتغير لاحقًا.
- `MarketingGateway` يرجّع سعر الأساس بلا خصم. توقيع الدوال لا يتغير في الشريحة 2.

## الوحدات

`Identity`, `Catalog`, `Inventory`, `Shipping`, `Cart`, `Marketing` (سعر أساس فقط), `Orders`, `Payments`, `Content` (صف `store_settings` فقط).

حدود النداء أثناء معاملة الطلب واحدة: `CatalogGateway.variantSnapshot`, `InventoryGateway` (`availableQty`, `nearestExpiry`, `reserve`, `commit`, `release`), `ShippingGateway.quote`, `MarketingGateway` (`priceLines`, `reservePromotions`, `commitPromotions`, `releasePromotions`).

## الجداول

Identity: `customers`, `customer_addresses`, `admins`, جداول Sanctum و Spatie، وجداول استعادة كلمة المرور.

Shipping: `governorates` (بذور محافظات مصر السبع والعشرين), `areas`, `shipping_rates`.

Catalog: `categories`, `brands`, `products`, `product_variants`, `product_images`, `nutrition_facts`, `allergens`, `product_allergen`, `dietary_tags`, `product_dietary_tag`, `product_certifications`, `variant_price_logs`.

Inventory: `batches`, `stock_movements`. بلا `stocktake_*`.

Cart: `carts`, `cart_items`.

Orders: `idempotency_keys`, `orders`, `order_lines`, `order_allocations`, `order_status_histories`, `order_notes`, `return_requests`, `payments`.

Content: صف `store_settings` رقم 1. أعمدة الصفحات و FAQ تُنشأ مع الشريحة 1 إذا لزم ثبات المخطط، ومساراتها العامة في الشريحة 3.

المبالغ أعداد صحيحة بالقروش. المعرّف في المسار `bigint`. رقم الطلب البشري `HT-YYYYMMDD-` ثم تسلسل يومي من 6 خانات.

## المسارات

العقد الآلي: `docs/api/openapi-customer.yaml` و `docs/api/openapi-admin.yaml`. العمليات موسومة `x-slice: 1`.

عام وعميل: الصحة، التصنيفات، البراندات، قائمة المنتجات وتفاصيلها، الاقتراحات، المحافظات، السلة وبنودها وعرض الشحن، إنشاء الطلب، التتبع، إلغاء الضيف، التسجيل والدخول و Google واستعادة كلمة المرور، ملف العميل وعناوينه وطلباته وإلغاؤها واسترجاعها، ويبهوك Paymob.

أدمن: دخول وخروج و `me`، تصنيفات وبراندات وقواميس ومنتجات وصور ومتغيرات، دفعات وحركات، مناطق وأسعار شحن وإعدادات، طلبات وحالتها وتتبعها وملاحظاتها وقرار الاسترجاع وتحصيل COD، فاتورة HTML وبوليصة HTML.

صلاحيات هذه الشريحة تُزرع كلها: `catalog.manage`, `inventory.manage`, `orders.manage`, `marketing.manage`, `content.manage`, `reports.view`, `payments.view`, `settings.manage`. المسارات تستخدم ما يخصها فقط.

## سلوك مثبت

- غلاف الرد: `data`, `meta`, `errors`. القائمة فيها `page`, `per_page`, `total`, `last_page`.
- `Idempotency-Key` إلزامي على `POST /orders`. نفس المفتاح ونفس الفاعل ونفس بصمة الجسم ترجع الرد المخزن. جسم مختلف يرجع 409 `idempotency_conflict`.
- الحجز داخل معاملة مع `SELECT ... FOR UPDATE` ثم تحديث شرطي على الدفعة الأقرب صلاحية. COD ينقل التخصيص إلى `committed` في نفس المعاملة. Paymob يبقى `reserved` حتى الويبهوك.
- انتقالات الحالة الممنوعة ترجع 409 `invalid_status_transition`.
- استرجاع مفتوح: `opened_not_returnable`. خارج النافذة: `return_window_closed`.
- ويبهوك: HMAC-SHA512 ثم `hash_equals`. تكرار معاملة مؤكدة يرجع 200 بلا أثر. اختلاف المبلغ أو العملة يضع المال `review` ويحرر الحجز. فشل التحقق 401 بلا تغيير. القاعدة غير المتاحة 500 حتى يعيد Paymob الإرسال.
- البحث: تطبيع عربي ثم FULLTEXT ngram و `LIKE` على الاسم والبراند. الاقتراح بعد حرفين وبحد 10.
- الفرز: `cheapest`, `newest`, `best_selling`, `rating`.

## الكاش والأوامر

مفاتيح هذه الشريحة: `catalog:*`, `search:suggest:{q}`, `shipping:*`, `store:public`, `paymob:auth-token`, وعدادات المعدل.

يبقى على MySQL: السلة، إنشاء الطلب، الويبهوك، التتبع، الإلغاء، الاسترجاع، ملف العميل، قوائم الأدمن، الفاتورة، والبوليصة.

| الأمر | التكرار | الأثر |
|---|---|---|
| `reservations:release` | كل دقيقة | يحرر حجوزات `pending_payment` بعد المهلة |
| `catalog:rebuild-best-selling` | كل 15 دقيقة | يعيد بناء نافذة 30 يومًا |

## القبول

من قسم 14 في الـ TRD:

- منتج بلغتين ومتغيرين ودُفعتين.
- فلتر وسم واستبعاد حساسية.
- بحث عربي وإنجليزي بعد التطبيع.
- أقرب صلاحية هي الأقدم المتاحة.
- سلة زائر تبقى ثم تندمج عند الدخول.
- COD يخصم من الدفعة الأقدم.
- طلبان متزامنان على آخر كمية ينجح أحدهما.
- ويبهوك مكرر لا يخصم مرتين، وويبهوك بمبلغ مختلف يضع `review`.
- إلغاء قبل الشحن يرجع الكمية.
- استرجاع منتج مفتوح يُرفض.
- انتقال حالة ممنوع يرجع 409.
- القراءة الثانية للتصنيفات من Redis، وتعديل التصنيف يظهر في القراءة التالية.
- صفحتا قائمة مفتاحان مختلفان.
- تعديل السعر لا يُرجع السعر القديم.

الدمج بعد اخضرار هذه الاختبارات.

## التسليم

Docker يعمل على المنافذ في قسم 2، والبذور تنشئ الأدمن والمحافظات والقواميس، ومسار الصحة يرجع `status: ok`.
