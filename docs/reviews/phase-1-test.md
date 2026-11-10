# اختبار الشريحة 1

- التاريخ: 2026-11-05 20:54 UTC
- الحكم: الاختبارات والعقد بلا خطأ مفتوح. فيه اقتراح تجربة استخدام لا يكسر الـ TRD.
- أخطاء: 0
- اقتراحات: 5

الفحص يغطي تشغيل Pest، ثم عقد OpenAPI الخاص بالشريحة، ثم كود `app/` إن وُجد.
اقتراح التجربة لا يفشل التشغيل. الخطأ يفشله.
هذا الملف يُستبدل في كل تشغيل.

## تشغيل الاختبارات

```text

  [30;42;1m PASS [39;49;22m[39m Tests\Feature\Phase1AcceptanceTest[39m
  [32;1m✓[39;22m[90m [39m[90mcatalog filters search expiry and cache[39m[90m                            [39m [90m47.94s[39m  
  [32;1m✓[39;22m[90m [39m[90mvisitor cart survives and merges on login[39m[90m                           [39m [90m3.49s[39m  
  [32;1m✓[39;22m[90m [39m[90msame variant quantities are summed on merge[39m[90m                         [39m [90m2.35s[39m  
  [32;1m✓[39;22m[90m [39m[90mcod commits oldest batch and second order loses last unit[39m[90m           [39m [90m3.42s[39m  
  [32;1m✓[39;22m[90m [39m[90mpaymob webhook duplicate mismatch and hmac[39m[90m                          [39m [90m3.13s[39m  
  [32;1m✓[39;22m[90m [39m[90mcancel return tracking and illegal transition[39m[90m                       [39m [90m2.55s[39m  
  [32;1m✓[39;22m[90m [39m[90mshipping quote uses area then governorate and free threshold[39m[90m        [39m [90m2.58s[39m  
  [32;1m✓[39;22m[90m [39m[90mpassword reset stores a token[39m[90m                                       [39m [90m3.19s[39m  

  [90mTests:[39m    [32;1m8 passed[39;22m[90m (163 assertions)[39m
  [90mDuration:[39m [39m82.49s[39m
```

## أخطاء

لا أخطاء مفتوحة.

## ما هو سليم في تجربة الاستخدام

- عمليات الكتابة في الشريحة توثّق 422 لأخطاء التحقق وقواعد العمل.
- المسارات ذات الدخول الإلزامي توثّق 401.
- حقول `*_piasters` في الشريحة أعداد صحيحة.
- أشكال الرد في الشريحة تسمّي حقولها.
- القوائم المرقّمة في الشريحة تقبل `page`.
- لا `dd` ولا `dump` ولا `var_dump` في `app/`.
- موارد الـ API لا تذكر حقل `password`.
- Pest لهذه الشريحة خرج بنجاح.

## ما هو أفضل من المطبق

كل بند هنا بديل أوضح لمتصل الـ API. الـ TRD لا يلزمه، فلا تغيّر العقد الصامت من أجل الاقتراح وحده.

- إنشاء مورد بلا 201. رد 201 يفرّق عند الواجهة بين «اتعمل» و«اتقرأ»: POST /cart/items (`addCartItem`)
- رد 429 بلا ترويسة `Retry-After`. الـ TRD لا يلزمها، وإضافتها تخلّي الواجهة تنتظر بدل ما تعيد الطلب فورًا: GET /search/suggestions؛ POST /orders؛ POST /auth/register؛ POST /auth/login؛ POST /payments/paymob/webhook
- التسجيل أو الدخول يقبل الشكل كحقول اختيارية منفصلة. `oneOf` بين البريد والموبايل يمنع عميلًا مولَّدًا يرسل جسمًا بلا أي منهما: POST /auth/register؛ POST /auth/login
- حقول `password` في جسم الطلب ليست `writeOnly`. التعليم لا يغيّر السلوك، ويمنع أداة التوثيق من عرض كلمة المرور كحقل راجع: register؛ login؛ resetPassword؛ updateMe؛ adminLogin
- الغلاف لا يرجّع `request_id` داخل `meta`. إضافته لا تكسر الـ TRD، وتخلي بلاغ الواجهة قابلًا للتتبع في السجل.
