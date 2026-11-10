# Tasks — Phase 3

تبدأ بعد دمج الشريحة 2. القبول والنطاق في `docs/planning/phases/phase-3.md`.

## 1. المحتوى

- [ ] جداول `pages` و `faqs` إن لم تُنشأ مع مخطط الشريحة 1. المفاتيح `about`, `returns`, `shipping`, `contact`.
- [ ] `GET /pages/{key}` من `content:page:{key}`.
- [ ] `GET /faqs` للأسئلة النشطة مرتبة بـ `sort_order`، من `content:faqs`.
- [ ] `GET/PATCH /admin/pages/{key}` و CRUD الأسئلة. الصلاحية `content.manage`. الكتابة تمسح المفتاح.
- [ ] `GET /contact` من `content:contact`: هاتف، بريد، واتساب، ورابط `https://wa.me/{number}`.
- [ ] `PATCH /admin/settings` الموجود من الشريحة 1 هو مصدر هذه الحقول، ويمسح `store:public` و `content:contact`.
- [ ] `tax_rate_bp` يظهر على فاتورة العرض. لا يُضاف إلى `total_piasters`.

## 2. الصلاحية والجرد

- [ ] `inventory:expire-batches` يوميًا 00:10 بتوقيت القاهرة. حركة `expired` ثم تصفير `qty_on_hand` إذا `qty_reserved = 0`.
- [ ] `inventory:alerts` يوميًا 08:00. إشعارات `expiry_30`, `expiry_60`, `expiry_90`, `low_stock`.
- [ ] جدول `admin_notifications` بفريد (`type`, `subject_type`, `subject_id`, `alert_on`) حتى لا يتكرر تنبيه اليوم نفسه.
- [ ] بريد للأدمن إذا كان SMTP مضبوطًا. غيابه لا يمنع حفظ الإشعار.
- [ ] `GET /admin/notifications` و `PATCH /admin/notifications/{id}/read`. الصلاحية `inventory.manage`.
- [ ] `stocktake_sessions` و `stocktake_lines`.
- [ ] `POST /admin/stocktakes` يفتح جلسة. `POST .../lines` يسجل `counted_qty` و `system_qty`. `POST .../post` يكتب `adjustment` بالفرق وينقل الحالة إلى `posted`.

## 3. التقارير

- [ ] `GET /admin/reports/overview?period=today|week|month` من كاش 60 ثانية.
- [ ] شكل الرد: مبيعات، عدد، متوسط، `needs_action`, `low_stock` أول 20, `expiring` أول 20 خلال 30 يومًا, `top_products` خمسة.
- [ ] تعريف الطلب المحسوب والربح والشحن المستقل كما في المرحلة.
- [ ] `GET /admin/reports/sales` و `expiry` و `shipping-returns` من MySQL بلا كاش.
- [ ] `GET /admin/reports/sales/export?format=xlsx|pdf`. الصلاحية `reports.view`.
- [ ] الباكدجات `maatwebsite/excel` و `barryvdh/laravel-dompdf` تُضاف هنا.

## 4. الاستيراد والتصدير والعملاء

- [ ] `POST /admin/products/import` بحقل `file`. Job `products:import` على طابور القاعدة.
- [ ] أعمدة الملف: الأسماء والأوصاف والمكونات باللغتين، `sku`, `price_piasters`, `category_slug`, `brand_slug`، أكواد الحساسية والوسوم مفصولة بفاصلة، وأرقام التغذية لكل 100 جم وللحصة.
- [ ] صف تالف لا يسقط الصفوف السليمة. الرد `accepted` و `rejected[]` برقم الصف ورمز ورسالة ثنائية.
- [ ] بعد الصفوف المقبولة: `INCR catalog:version` ومسح مفاتيح المنتجات المتأثرة.
- [ ] `GET /admin/products/export`. الصلاحية `catalog.manage`.
- [ ] `GET /admin/customers` و `GET /admin/customers/{id}`: الاسم والموبايل والبريد وعدد الطلبات وإجماليها، والتفاصيل تضم العناوين وأرقام الطلبات. الصلاحية `orders.manage`.

## 5. تشغيل التسليم

- [ ] أمر نسخ يومي: `mysqldump` من حاوية `mysql` إلى ملف خارج الصورة. ليس endpoint.
- [ ] اختبارات القبول: استيراد مختلط، overview لنافذة 30 يومًا، FAQ باللغتين، ملف Excel غير فارغ.
- [ ] التأكد أن مسارات الشريحة 1 و 2 ما زالت خضراء بعد رفع نسخة الكتالوج عند الاستيراد.
