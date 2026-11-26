# مراجعة الشريحة 3

- التاريخ: 2026-11-25 19:55 UTC
- الحكم: مطابقة: مهام الشريحة مغلقة، ومساراتها وجداولها موجودة، ولكل بند قبول أثر في الاختبارات.
- المهام: 29 مغلقة من 29
- مسارات العقد في الكود: 23 من 23
- جداول الشريحة في migrations: 5 من 5

المصدر: `docs/specs/healthy-food-ecommerce-trd.md` قسم 11 و 14، و`docs/specs/healthy-food-ecommerce-prd.md` قسم 14، ومهام `docs/planning/tasks/`. العقد الآلي هو ملفا OpenAPI.
هذا الملف يُستبدل في كل تشغيل.

## المهام المفتوحة

لا توجد بنود مفتوحة.

## مسارات الشريحة الغائبة عن الكود

كل مسارات هذه الشريحة لها أثر في ملفات PHP.

## الجداول الغائبة

جداول الشريحة مذكورة في migrations.

## مسارات الشرائح السابقة التي لم تُعثر عليها

لم يُرصد غياب لمسار شريحة أسبق، أو لا يوجد كود بعد.

## قبول الـ PRD

- موجود في `tests/Feature/Phase3AcceptanceTest.php`: استيراد ملف فيه صف صالح وصف تالف ينتج تقرير أخطاء ولا يفقد الصف الصالح
- موجود في `tests/Feature/AllEndpointsSmokeTest.php`: Overview يعرض مبيعات الفترة، طلبات تحتاج إجراء، ونقص مخزون، ودفعة داخل 30 يومًا
- موجود في `tests/Feature/Phase3AcceptanceTest.php`: صفحات السياسات وFAQ باللغتين مقروءة من الـ API العام
- موجود في `tests/Feature/Phase3AcceptanceTest.php`: رقم واتساب موجود في إعدادات التواصل
- موجود في `tests/Feature/Phase3AcceptanceTest.php`: تصدير تقرير مبيعات إلى Excel

## قبول الـ TRD

- موجود في `tests/Feature/Phase3AcceptanceTest.php`: استيراد صف صالح وصف تالف
- موجود في `tests/Feature/AllEndpointsSmokeTest.php`: overview يعرض نافذة 30 يومًا
- موجود في `tests/Feature/Phase3AcceptanceTest.php`: صفحة FAQ باللغتين
- موجود في `tests/Feature/Phase3AcceptanceTest.php`: تصدير Excel يُنشئ ملفًا غير فارغ

## ما لا يثبته هذا التقرير وحده

وجود مسار أو اسم جدول لا يثبت قاعدة البيع. الحجز الذري، والويبهوك المكرر، وآخر كمية، ودمج السلة تبقى على اختبارات Pest في `scripts/test-phase.ps1`. بند قبول بلا اختبار يُحسب فجوة حتى لو المسار موجود.
