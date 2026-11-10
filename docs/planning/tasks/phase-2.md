# Tasks — Phase 2

تبدأ بعد دمج الشريحة 1. لا تغيّر توقيع `MarketingGateway`. التفاصيل والقبول في `docs/planning/phases/phase-2.md`.

## 1. الكوبون على طلب مؤكد

- [ ] جداول `coupons`, `coupon_scopes`, `coupon_redemptions`.
- [ ] `code_norm` فريد بعد التطبيع. الأنواع `percent`, `fixed`, `free_shipping`.
- [ ] نطاق `include` أو `exclude` على منتج أو تصنيف أو براند. بلا صفوف يعني كل المنتجات.
- [ ] `POST /cart/coupon` و `DELETE /cart/coupon` للتحقق والعرض فقط. التثبيت داخل `POST /orders`.
- [ ] `coupon_code` الاختياري على جسم الطلب.
- [ ] حساب النسبة والسقف والحد الأدنى ورفض الدمج ورفض الكوبون الثاني حسب قواعد المرحلة.
- [ ] أثناء Paymob: redemption بحالة `reserved`. عند التأكيد `consumed`. عند الإلغاء أو انتهاء المهلة `released`.
- [ ] إلغاء الطلب يرجع استخدام الكوبون مع كمية المخزون.
- [ ] مسارات الأدمن: قائمة، إنشاء، قراءة، تعديل، تكرار، تقرير. الصلاحية `marketing.manage`.
- [ ] التقرير من لقطات الطلب: عدد الاستخدامات، مجموع الخصم، مجموع المبيعات.

## 2. الفلاش سيل

- [ ] جداول `flash_sales` و `flash_sale_items`. الزوج (`flash_sale_id`, `product_variant_id`) فريد.
- [ ] إنشاء ورفض `qty_allocated` الأكبر من المتاح.
- [ ] أوقات القاهرة تُخزن UTC.
- [ ] التحديث الشرطي لكمية العرض داخل نفس معاملة حجز الدفعة.
- [ ] `sold_out_behavior`: `revert_price` أو `show_sold_out`.
- [ ] `max_per_customer` يحسب `reserved` و `committed` للعميل أو لموبايل الضيف.
- [ ] `GET /flash-sales/today` للعروض التي وقت القاهرة داخل نافذتها و `stopped_at` فارغ. كل عنصر فيه `starts_at`, `ends_at`, `server_now`، والمنتجات بسعرها الأصلي وسعر العرض والمتبقي.
- [ ] ملء `flash` في بطاقة المنتج والقائمة من `marketing:flash-today`، لا من جسم المنتج المخزن لساعات.
- [ ] `POST /admin/flash-sales/{id}/stop` يضبط `stopped_at` والحالة `ended`.
- [ ] الأمر `flash-sales:sync-status` كل دقيقة، ويمسح كاش اليوم. القراءة لا تنتظره.
- [ ] إنشاء أو تعديل أو إيقاف يرفع `catalog:version` ويمسح `marketing:flash-today`.
- [ ] تقرير البند والعرض: `qty_sold`, `qty_remaining`, `revenue_piasters`. بلا عداد زوار.
- [ ] آخر كمية لا تُباع لطلبين متزامنين.

## 3. البانر

- [ ] جدول `banners`: مسار صورة، نص بديل باللغتين، رابط اختياري، ترتيب، نافذة اختيارية، `is_active`.
- [ ] `GET /banners` من `marketing:banners` لمدة 60 ثانية.
- [ ] `GET/POST /admin/banners` و `PATCH/DELETE /admin/banners/{id}`.
- [ ] الكتابة تمسح كاش البانر.

## 4. إغلاق الشريحة

- [ ] اختبارات القبول الستة في مرحلة الخصومات.
- [ ] طلب بلا كوبون وبلا بند عرض يطابق أرقام الشريحة 1.
- [ ] تقرير الكوبون وتقرير العرض يطابقان لقطات الطلب لا أرقامًا معاد حسابها من السعر الحالي.
