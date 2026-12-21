# Specs

العقد المعتمد في هذا المجلد:

| الوثيقة | الدور |
|---|---|
| `docs/specs/healthy-food-ecommerce-spec.md` | قصص المستخدم والأولوية الأصلية |
| `docs/specs/healthy-food-ecommerce-prd.md` | ماذا يُبنى، قواعد البيع، وما يُؤجَّل |
| `docs/specs/healthy-food-ecommerce-trd.md` | كيف يُبنى: Docker، الجداول، المسارات، Redis، Paymob |

المجلدات تحت `docs/` مشتقة من الـ TRD لترتيب البناء. عند تعارض، الـ TRD هو المرجع.

توثيق البريد، وقصر بريد التسجيل والدخول على Gmail، وقواعد ربط Google، موثّقة في الـ TRD وعقد العميل بعد وجودها في الكود. الشرائح 1–3 مهامها مغلقة في `docs/planning/tasks/`. الشريحة 4 لم تبدأ، وقرار قواميس الفلاتر العامة ما زال مفتوحًا في `docs/planning/phases/phase-4.md`. الشريحة 5 لوحة Filament، وقراراتها في `docs/planning/phases/ask-5.md`.

| المسار | المحتوى |
|---|---|
| `docs/planning/phases/` | نطاق كل شريحة تسليم وقبولها. `phase-4.md` واجهة العميل، و`ask-4.md` أسئلتها. `phase-5.md` لوحة الأدمن، و`ask-5.md` أسئلتها |
| `docs/planning/tasks/` | ترتيب المهام داخل الشريحة، بالإضافة إلى الأساس الخلفي والشحن |
| `docs/api/openapi-customer.yaml` | عقد المسارات العامة ومسارات العميل |
| `docs/api/openapi-admin.yaml` | عقد مسارات الأدمن |
| `docs/api/CUSTOMER_API_SPEC.md` | شرح عقد العميل للقارئ |
| `docs/reviews/` | تقارير تُكتب عند تشغيل سكربتات الشريحة |

بعد إغلاق مهام شريحة كاملة:

```powershell
.\scripts\review-phase.ps1 -Phase 1
.\scripts\test-phase.ps1 -Phase 1
```

الأول يكتب `docs/reviews/phase-1-feedback.md` ويقارن المهام والكود بقبول الـ TRD والـ PRD. الثاني يكتب `docs/reviews/phase-1-test.md` ويشغّل اختبارات Pest للمجموعة `phase1` ثم يراجع أخطاء العقد وتجربة استخدام الـ API. استبدل الرقم للشريحة 2 أو 3. الشريحة 1 تضم مهام `BACKEND.md` و`SHIPPING_INTEGRATION.md`.

أسماء الملفات `phase-1` و `phase-2` و `phase-3` هي شرائح الـ MVP في قسم 15 من الـ TRD. `phase-4` واجهة العميل فوق عقد تلك الشرائح، من غير قواعد بيع جديدة، ولا تدخل سكربت المراجعة حتى تُبنى الشاشات. مرحلة المنتج المؤجّلة (مراجعات، أدوار، شركات شحن، ولاء) تبقى خارج هذه الملفات.
