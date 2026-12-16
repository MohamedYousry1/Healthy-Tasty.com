# Customer API

عقد المتجر والعميل. الملف الآلي هو `openapi-customer.yaml`. مسارات الأدمن في `openapi-admin.yaml`. عند اختلاف التفاصيل، الـ TRD يبقى المرجع ثم يُحدَّث الملفان معًا.

الأساس المحلي: `http://localhost:8000/api/v1`.

كل عملية في الملفين موسومة بـ `x-slice`:

| الشريحة | ما يضاف للعميل |
|---|---|
| 1 | تصفح، سلة، شحن، طلب، حساب، تتبع، إلغاء، استرجاع |
| 2 | كوبون على السلة، `coupon_code` على الطلب، فلاش سيل، بانر. `flash` في البطاقة لم يعد `null` |
| 3 | صفحات، أسئلة، تواصل وواتساب |

## الغلاف

نجاح عنصر:

```json
{ "data": {}, "meta": {}, "errors": [] }
```

نجاح قائمة:

```json
{
  "data": [],
  "meta": { "page": 1, "per_page": 20, "total": 140, "last_page": 7 },
  "errors": []
}
```

`per_page` الافتراضي 20 والحد 100.

فشل:

```json
{
  "data": null,
  "meta": {},
  "errors": [
    {
      "code": "validation_error",
      "field": "name.ar",
      "message": { "ar": "الاسم العربي مطلوب", "en": "Arabic name is required" }
    }
  ]
}
```

| الحالة | الرمز |
|---|---|
| 401 | `unauthenticated` |
| 403 | `forbidden` |
| 404 | `not_found` |
| 409 | تعارض مخزون أو مفتاح تكرار أو انتقال حالة |
| 422 | `validation_error` أو قاعدة عمل |
| 429 | `rate_limited` |

رموز العمل: `stock_unavailable`, `reservation_expired`, `coupon_invalid`, `coupon_minimum`, `coupon_limit`, `coupon_not_combinable`, `flash_limit`, `payment_amount_mismatch`, `idempotency_conflict`, `invalid_status_transition`, `return_window_closed`, `opened_not_returnable`.

## شكل الحقول

- المبالغ أعداد صحيحة بالقروش. 150.00 EGP = `15000`. الواجهة لا تحسب سعرًا ولا خصمًا ولا مخزونًا.
- المحتوى الثنائي `{ "ar": "", "en": "" }`. غياب لغة في حقل إلزامي يُرفض. اسم العميل وعنوانه حقل نصي واحد.
- الموبايل `01` ثم 9 أرقام.
- نافذة العرض بتوقيت القاهرة مع الإزاحة. باقي الأوقات UTC مع `Z`.
- الصور في الرد عنوان مطلق من `APP_URL`.

## الترويسات

| الترويسة | متى |
|---|---|
| `Authorization: Bearer {token}` | مسارات العميل بعد التسجيل أو الدخول. قدرة الرمز `customer` |
| `X-Cart-Token` | قراءة السلة وتعديلها وعرض الشحن وإنشاء الطلب. اختيارية عند التسجيل والدخول و Google لدمج سلة الزائر |
| `Idempotency-Key` | إلزامية على `POST /orders`. نفس المفتاح ونفس الفاعل ونفس بصمة الجسم ترجع الرد المخزن. جسم مختلف يرجع 409 |

CORS يسمح بهذه الترويسات مع `Content-Type`.

حد المعدل لكل IP في الدقيقة: التسجيل والدخول 5، إنشاء الطلب 10، الاقتراحات 60، ويبهوك Paymob 60.

## أثر جانبي يجب أن يعرفه المتصل

- `POST /orders` مع COD يخصم من أقدم دفعة صالحة داخل المعاملة ويرجع `confirmed` / `cod_pending`.
- `POST /orders` مع Paymob يحجز ولا يخصم. الرد فيه `payment.iframe_url` والحالة `pending_payment`. حالة المال تتغير فقط بالويبهوك أو انتهاء المهلة، لا بعودة المتصفح.
- ويبهوك بتوقيع خاطئ يرجع 401 ولا يغيّر الطلب. تكرار معاملة مؤكدة يرجع 200 بلا أثر ثانٍ. اختلاف المبلغ يضع المال `review`. القاعدة غير المتاحة ترجع 500 حتى يعيد Paymob المحاولة.
- إلغاء الضيف يحتاج `mobile` و `reason`، ومسموح قبل `out_for_delivery`.
- استرجاع بعد التسليم يحتاج `unopened_ack: true` وداخل `return_window_hours` من `delivered_at`.
- `POST /cart/coupon` يعاين الخصم فقط. الاستخدام يُثبت داخل إنشاء الطلب في الشريحة 2.
- كمية الفلاش سيل المعروضة من الكاش لا تجيز البيع. الرفض يأتي من المعاملة برمز `flash_limit` أو `stock_unavailable`.

## مسارات العميل

التفاصيل والأمثلة في `openapi-customer.yaml`.

| طريقة | مسار | قفل | شريحة |
|---|---|---|---|
| GET | `/health` | عام | 1 |
| GET | `/categories` | عام | 1 |
| GET | `/brands` | عام | 1 |
| GET | `/products` | عام | 1 |
| GET | `/products/{id}` | عام | 1 |
| GET | `/search/suggestions` | عام | 1 |
| GET | `/governorates` | عام | 1 |
| POST | `/cart` | عام | 1 |
| GET | `/cart` | سلة | 1 |
| POST | `/cart/items` | سلة | 1 |
| PATCH | `/cart/items/{id}` | سلة | 1 |
| DELETE | `/cart/items/{id}` | سلة | 1 |
| POST | `/cart/shipping-quote` | سلة | 1 |
| POST | `/orders` | سلة + Idempotency | 1 |
| GET | `/orders/track` | عام، رقم وموبايل | 1 |
| POST | `/orders/{number}/cancellations` | ضيف | 1 |
| POST | `/auth/register` | عام | 1 |
| POST | `/auth/login` | عام | 1 |
| POST | `/auth/google` | عام | 1 |
| POST | `/auth/forgot-password` | عام | 1 |
| POST | `/auth/reset-password` | عام | 1 |
| GET | `/auth/email/verify/{id}/{hash}` | رابط موقّع | 1 |
| POST | `/auth/email/resend` | عميل | 1 |
| POST | `/auth/logout` | عميل | 1 |
| GET | `/customer/me` | عميل | 1 |
| PATCH | `/customer/me` | عميل | 1 |
| GET | `/customer/addresses` | عميل | 1 |
| POST | `/customer/addresses` | عميل | 1 |
| PATCH | `/customer/addresses/{id}` | عميل | 1 |
| DELETE | `/customer/addresses/{id}` | عميل | 1 |
| GET | `/customer/orders` | عميل | 1 |
| GET | `/customer/orders/{number}` | عميل | 1 |
| POST | `/customer/orders/{number}/cancellations` | عميل | 1 |
| POST | `/customer/orders/{number}/returns` | عميل | 1 |
| POST | `/payments/paymob/webhook` | HMAC | 1 |
| POST | `/cart/coupon` | سلة | 2 |
| DELETE | `/cart/coupon` | سلة | 2 |
| GET | `/flash-sales/today` | عام | 2 |
| GET | `/banners` | عام | 2 |
| GET | `/pages/{key}` | عام | 3 |
| GET | `/faqs` | عام | 3 |
| GET | `/contact` | عام | 3 |

فلاتر `GET /products`: `q`, `category_id`, `brand_id`, `dietary_tag_ids[]`, `exclude_allergen_ids[]`, `price_min_piasters`, `price_max_piasters`, `sort`, `page`, `per_page`.

`sort` إحدى: `cheapest`, `newest`, `best_selling`, `rating`. التقييم يبقى صفرًا حتى تُبنى المراجعات خارج هذا الإصدار.

مفاتيح الصفحات: `about`, `returns`, `shipping`, `contact`.

## ما ثبّته العقد لأن الـ TRD سمّى المسار دون جسم

هذه ليست قواعد بيع جديدة. هي شكل JSON حتى يستطيع المتصل بناء الطلب:

- استعادة كلمة المرور ترسل `email`. إعادة التعيين ترسل `token` من الرسالة مع `email` و `password`. الحقل `password_confirmation` لا يُقرأ. النجاح يضبط `email_verified_at` إن كان فارغًا ويلغي كل رموز العميل.
- التسجيل والدخول بالبريد يقبلان `@gmail.com` فقط، بلا حساسية لحالة الأحرف. الدخول بالموبايل بلا هذا القيد. Google وتعديل الملف لا يفرضان Gmail.
- بطاقة العميل فيها `email_verified`. غياب التوثيق لا يمنع الدخول ولا السلة ولا الطلب.
- التسجيل ببريد يرسل رسالة توثيق. فشل الإرسال يُسجَّل ولا يلغي الحساب. الرابط `GET /auth/email/verify/{id}/{hash}` موقّع لستين دقيقة، وبلا رمز دخول. التكرار يرجع `already_verified`. معرّف أو بصمة لا تطابق البريد الحالي: 422 على `hash`. توقيع ناقص أو منتهٍ: 403. `POST /auth/email/resend` للعميل، ويرجع 200 بلا إرسال إذا غاب البريد أو كان موثّقًا.
- Google يرفض رمزًا بلا بريد أو ببريد غير موثّق عند Google. النجاح دائمًا 200، بما فيه إنشاء الحساب. حساب كلمة المرور غير الموثّق يُستولى عليه: تُستبدل كلمة المرور وتُلغى جلساته. الحساب الموثّق يحتفظ بكلمة المرور وجلساته ويُربَط `google_sub` فقط. بريد مربوط بحساب Google آخر: 409 `conflict`.
- تعديل الملف يرسل أيًا من `name`, `email`, `mobile`, و `password` وحده لتغيير كلمة المرور. البريد وكلمة المرور لا يتغيران في طلب واحد. تغيير البريد يمسح التوثيق و`google_sub`، ويستبدل كلمة المرور بقيمة عشوائية، ويلغي كل الرموز بما فيها رمز هذا الطلب، ثم يرسل رسالة توثيق. الرد يبقى 200 وعلى المتصل الدخول من جديد. السجل يبقى ببريد أو موبايل.
- اقتراحات البحث عنصر فيها `type` (`product` أو `brand`) و `id` و `name` الثنائي. الحد 10 بعد حرفين.
- جسم رد الويبهوك غير محدد في الـ TRD. Paymob يتفرع على رمز الحالة. الغلاف `{ "data": { "status": "ok" } }` للسجلات فقط.

## ما لا يفعله هذا العقد

- لا يصدر حالة الدفع من صفحة رجوع المتصفح.
- لا يستدعي شركة شحن. رقم التتبع يكتبه الأدمن ويظهر في `GET /orders/track`.
- لا يضيف الضريبة فوق سعر البيع. `tax_rate_bp` عرض على فاتورة الأدمن في الشريحة 3.
- واتساب رابط `https://wa.me/{number}` من إعدادات المتجر، وليس WhatsApp Business API.
