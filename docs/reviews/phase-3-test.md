# اختبار الشريحة 3

- التاريخ: 2026-11-25 20:01 UTC
- الحكم: الاختبارات والعقد بلا خطأ مفتوح. فيه اقتراح تجربة استخدام لا يكسر الـ TRD.
- أخطاء: 0
- اقتراحات: 2

الفحص يغطي تشغيل Pest، ثم عقد OpenAPI الخاص بالشريحة، ثم كود `app/` إن وُجد.
اقتراح التجربة لا يفشل التشغيل. الخطأ يفشله.
هذا الملف يُستبدل في كل تشغيل.

## تشغيل الاختبارات

```text

  [30;42;1m PASS [39;49;22m[39m Tests\Feature\Phase3AcceptanceTest[39m
  [32;1m✓[39;22m[90m [39m[90mimport keeps a valid row when another row is invalid[39m[90m               [39m [90m96.28s[39m  
  [32;1m✓[39;22m[90m [39m[90moverview shows the thirty day window sales and actions[39m[90m              [39m [90m2.34s[39m  
  [32;1m✓[39;22m[90m [39m[90mpages and faq are bilingual and contact shows whatsapp[39m[90m              [39m [90m1.94s[39m  
  [32;1m✓[39;22m[90m [39m[90msales excel export is not empty[39m[90m                                     [39m [90m3.61s[39m  
  [32;1m✓[39;22m[90m [39m[90mstocktake posts the difference and alerts do not repeat[39m[90m             [39m [90m4.18s[39m  

  [90mTests:[39m    [32;1m5 passed[39;22m[90m (96 assertions)[39m
  [90mDuration:[39m [39m121.66s[39m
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

- إنشاء مورد بلا 201. رد 201 يفرّق عند الواجهة بين «اتعمل» و«اتقرأ»: POST /admin/stocktakes/{id}/lines (`adminAddStocktakeLines`)؛ POST /admin/products/import (`adminImportProducts`)
- الغلاف لا يرجّع `request_id` داخل `meta`. إضافته لا تكسر الـ TRD، وتخلي بلاغ الواجهة قابلًا للتتبع في السجل.
