# مراجعة الشريحة 1

- التاريخ: 2026-11-05 20:49 UTC
- الحكم: غير مطابقة: الشريحة لا تغطي كل ما ثبّته الـ TRD والـ PRD.
- المهام: 138 مغلقة من 143
- مسارات العقد في الكود: 77 من 77
- جداول الشريحة في migrations: 32 من 32

المصدر: `docs/specs/healthy-food-ecommerce-trd.md` قسم 11 و 14، و`docs/specs/healthy-food-ecommerce-prd.md` قسم 14، ومهام `docs/planning/tasks/`. العقد الآلي هو ملفا OpenAPI.
هذا الملف يُستبدل في كل تشغيل.

## المهام المفتوحة

- `docs/planning/tasks/BACKEND.md`: الشريحة 3: `maatwebsite/excel`, `barryvdh/laravel-dompdf`.
- `docs/planning/tasks/BACKEND.md`: تطوير: `pestphp/pest`, `pest-plugin-laravel`, `laravel/pint`.
- `docs/planning/tasks/BACKEND.md`: داخل كل وحدة: Actions, Models, Http/Controllers/Public, Http/Controllers/Admin, Http/Requests, Http/Resources, Routes/api.php, Database/Migrations, Providers, Services/{Module}Gateway.php.
- `docs/planning/tasks/BACKEND.md`: Pest على حاوية `app`، وقاعدة `healthy_testy_test` على نفس خادم MySQL.
- `docs/planning/tasks/BACKEND.md`: كل بند قبول في ملفات `docs/planning/phases/` له اختبار ميزة.

## مسارات الشريحة الغائبة عن الكود

كل مسارات هذه الشريحة لها أثر في ملفات PHP.

## الجداول الغائبة

جداول الشريحة مذكورة في migrations.

## قبول الـ PRD

- موجود في `tests/Feature/Phase1AcceptanceTest.php`: إنشاء منتج باللغتين مع قيمة غذائية ومكونات وشارة حساسية ومتغيرين ودُفعتين بتواريخ مختلفة
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: التصفح بالتصنيف، جمع وسوم غذائية، واستبعاد مسبب، وبحث بالعربي وبالإنجليزي على الاسم والبراند والمكوّن
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: صفحة المنتج تعرض أقرب صلاحية من الدفعة المتاحة الأقدم
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: سلة زائر تبقى بعد طلب جديد من غير تسجيل، ثم تندمج عند الدخول
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: ضيف ينهي طلب COD، فيُخصم من الدفعة الأقرب صلاحية، ويظهر الطلب بحالة `confirmed`
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: ضيف يختار Paymob، لا يُخصم تثبيتًا قبل الويبهوك، وويبهوك بمبلغ مختلف لا يؤكد الطلب
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: أدمن يغيّر الحالة إلى `out_for_delivery` ثم `delivered`، والعميل يقرأ التتبع
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: طلب إلغاء قبل الخروج للتسليم يُرجع الكمية والكوبون (الكوبون يُختبر فعليًا في الشريحة 2). في الشريحة 1 يُرجع الكمية
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: طلب استرجاع بعد التسليم لمنتج مفتوح يُرفض

## قبول الـ TRD

- موجود في `tests/Feature/Phase1AcceptanceTest.php`: منتج بلغتين ومتغيرين ودُفعتين
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: فلتر وسم واستبعاد حساسية
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: بحث عربي وإنجليزي بعد التطبيع
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: أقرب صلاحية هي الأقدم المتاحة
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: سلة زائر تبقى ثم تندمج عند الدخول
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: COD يخصم من الدفعة الأقدم
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: طلبان متزامنان على آخر كمية ينجح أحدهما
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: ويبهوك مكرر لا يخصم مرتين
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: ويبهوك بمبلغ مختلف يضع `review`
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: إلغاء قبل الشحن يرجع الكمية
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: استرجاع منتج مفتوح يُرفض
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: انتقال حالة ممنوع يرجع 409
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: الكاش: القراءة الثانية للتصنيفات من Redis
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: تعديل تصنيف يظهر في القراءة التالية
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: صفحتا قائمة مفتاحان مختلفان
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: تعديل السعر لا يُرجع السعر القديم
- موجود في `tests/Feature/Phase1AcceptanceTest.php`: اختبار HMAC يستخدم المثال الرسمي من وثائق Paymob لقيمة معروفة، ثم حالة توقيع خاطئ

## ما لا يثبته هذا التقرير وحده

وجود مسار أو اسم جدول لا يثبت قاعدة البيع. الحجز الذري، والويبهوك المكرر، وآخر كمية، ودمج السلة تبقى على اختبارات Pest في `scripts/test-phase.ps1`. بند قبول بلا اختبار يُحسب فجوة حتى لو المسار موجود.
