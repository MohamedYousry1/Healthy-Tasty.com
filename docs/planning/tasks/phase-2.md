# Tasks — Phase 2

تبدأ بعد دمج الشريحة 1. لا تغيّر توقيع `MarketingGateway`. التفاصيل والقبول في `docs/planning/phases/phase-2.md`.

## 1. الكوبون على طلب مؤكد

- [x] جداول `coupons`, `coupon_scopes`, `coupon_redemptions`.
- [x] `code_norm` فريد بعد التطبيع. الأنواع `percent`, `fixed`, `free_shipping`.
- [x] نطاق `include` أو `exclude` على منتج أو تصنيف أو براند. بلا صفوف يعني كل المنتجات.
- [x] `POST /cart/coupon` و `DELETE /cart/coupon` للتحقق والعرض فقط. التثبيت داخل `POST /orders`.
- [x] `coupon_code` الاختياري على جسم الطلب.
- [x] حساب النسبة والسقف والحد الأدنى ورفض الدمج ورفض الكوبون الثاني حسب قواعد المرحلة.
- [x] أثناء Paymob: redemption بحالة `reserved`. عند التأكيد `consumed`. عند الإلغاء أو انتهاء المهلة `released`.
- [x] إلغاء الطلب يرجع استخدام الكوبون مع كمية المخزون.
- [x] مسارات الأدمن: قائمة، إنشاء، قراءة، تعديل، تكرار، تقرير. الصلاحية `marketing.manage`.
- [x] التقرير من لقطات الطلب: عدد الاستخدامات، مجموع الخصم، مجموع المبيعات.

## 2. الفلاش سيل

- [x] جداول `flash_sales` و `flash_sale_items`. الزوج (`flash_sale_id`, `product_variant_id`) فريد.
- [x] إنشاء ورفض `qty_allocated` الأكبر من المتاح.
- [x] أوقات القاهرة تُخزن UTC.
- [x] التحديث الشرطي لكمية العرض داخل نفس معاملة حجز الدفعة.
- [x] `sold_out_behavior`: `revert_price` أو `show_sold_out`.
- [x] `max_per_customer` يحسب `reserved` و `committed` للعميل أو لموبايل الضيف.
- [x] `GET /flash-sales/today` للعروض التي وقت القاهرة داخل نافذتها و `stopped_at` فارغ. كل عنصر فيه `starts_at`, `ends_at`, `server_now`، والمنتجات بسعرها الأصلي وسعر العرض والمتبقي.
- [x] ملء `flash` في بطاقة المنتج والقائمة من `marketing:flash-today`، لا من جسم المنتج المخزن لساعات.
- [x] `POST /admin/flash-sales/{id}/stop` يضبط `stopped_at` والحالة `ended`.
- [x] الأمر `flash-sales:sync-status` كل دقيقة، ويمسح كاش اليوم. القراءة لا تنتظره.
- [x] إنشاء أو تعديل أو إيقاف يرفع `catalog:version` ويمسح `marketing:flash-today`.
- [x] تقرير البند والعرض: `qty_sold`, `qty_remaining`, `revenue_piasters`. بلا عداد زوار.
- [x] آخر كمية لا تُباع لطلبين متزامنين.

## 3. البانر

- [x] جدول `banners`: مسار صورة، نص بديل باللغتين، رابط اختياري، ترتيب، نافذة اختيارية، `is_active`.
- [x] `GET /banners` من `marketing:banners` لمدة 60 ثانية.
- [x] `GET/POST /admin/banners` و `PATCH/DELETE /admin/banners/{id}`.
- [x] الكتابة تمسح كاش البانر.

## 4. إغلاق الشريحة

- [x] اختبارات القبول الستة في مرحلة الخصومات.
- [x] طلب بلا كوبون وبلا بند عرض يطابق أرقام الشريحة 1.
- [x] تقرير الكوبون وتقرير العرض يطابقان لقطات الطلب لا أرقامًا معاد حسابها من السعر الحالي.
