"""Compare one finished slice with the TRD, the PRD, and the OpenAPI contract.

Writes docs/reviews/phase-N-feedback.md and exits 1 when the slice is not met.
"""

from __future__ import annotations

import argparse
import sys
from datetime import datetime, timezone
from pathlib import Path

from phase_lib import (
    PHASE_TABLES,
    acceptance_evidence,
    operations_for,
    php_blobs,
    prd_acceptance,
    route_present,
    table_present,
    test_blobs,
    trd_acceptance,
    parse_tasks,
)


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--phase", type=int, required=True, choices=(1, 2, 3))
    parser.add_argument("--repo", type=Path, required=True)
    args = parser.parse_args()
    repo = args.repo.resolve()
    phase = args.phase

    tasks = parse_tasks(repo, phase)
    open_tasks = [item for item in tasks if not item.done]
    prd = prd_acceptance(repo, phase)
    trd = trd_acceptance(repo, phase)
    ops = operations_for(repo, phase)
    code = php_blobs(repo)
    tests = test_blobs(repo)
    app_exists = (repo / "artisan").exists()

    missing_routes = []
    present_routes = []
    for op in ops:
        hit = route_present(code, op.method, op.path) if app_exists else None
        row = (op, hit)
        if hit:
            present_routes.append(row)
        else:
            missing_routes.append(row)

    earlier_missing = []
    if phase > 1 and app_exists:
        for op in operations_for(repo, None):
            if op.slice_no < phase and route_present(code, op.method, op.path) is None:
                earlier_missing.append(op)

    missing_tables = []
    present_tables = []
    for table in PHASE_TABLES[phase]:
        hit = table_present(code, table) if app_exists else None
        if hit:
            present_tables.append((table, hit))
        else:
            missing_tables.append(table)

    prd_rows = [(item, acceptance_evidence(item, tests)) for item in prd]
    trd_rows = [(item, acceptance_evidence(item, tests)) for item in trd]
    prd_gap = [item for item, hit in prd_rows if hit is None]
    trd_gap = [item for item, hit in trd_rows if hit is None]

    ready = not open_tasks and not missing_routes and not missing_tables and not prd_gap and not trd_gap and not earlier_missing
    if not app_exists:
        verdict = "غير مكتملة: لا يوجد تطبيق Laravel في المستودع بعد."
    elif ready:
        verdict = "مطابقة: مهام الشريحة مغلقة، ومساراتها وجداولها موجودة، ولكل بند قبول أثر في الاختبارات."
    else:
        verdict = "غير مطابقة: الشريحة لا تغطي كل ما ثبّته الـ TRD والـ PRD."

    now = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M UTC")
    lines = [
        f"# مراجعة الشريحة {phase}",
        "",
        f"- التاريخ: {now}",
        f"- الحكم: {verdict}",
        f"- المهام: {len(tasks) - len(open_tasks)} مغلقة من {len(tasks)}",
        f"- مسارات العقد في الكود: {len(present_routes)} من {len(ops)}",
        f"- جداول الشريحة في migrations: {len(present_tables)} من {len(PHASE_TABLES[phase])}",
        "",
        "المصدر: `docs/specs/healthy-food-ecommerce-trd.md` قسم 11 و 14، و`docs/specs/healthy-food-ecommerce-prd.md` قسم 14، ومهام `docs/planning/tasks/`. العقد الآلي هو ملفا OpenAPI.",
        "هذا الملف يُستبدل في كل تشغيل.",
        "",
        "## المهام المفتوحة",
        "",
    ]
    if not open_tasks:
        lines.append("لا توجد بنود مفتوحة.")
    elif len(open_tasks) > 25:
        lines.append(f"{len(open_tasks)} بندًا ما زال مفتوحًا. الشريحة لا تُعتبر منتهية قبل إغلاقها في ملفات المهام.")
        counts: dict[str, int] = {}
        for item in open_tasks:
            counts[item.source] = counts.get(item.source, 0) + 1
        for source, count in counts.items():
            lines.append(f"- `{source}`: {count} مفتوح")
    else:
        for item in open_tasks:
            lines.append(f"- `{item.source}`: {item.text}")

    lines += ["", "## مسارات الشريحة الغائبة عن الكود", ""]
    if not app_exists:
        lines.append(f"لا يوجد `artisan`. مسارات هذه الشريحة في العقد: {len(ops)}، ولا كود PHP لمقارنتها.")
        lines.append("")
    if app_exists and missing_routes:
        lines.append("| الطريقة | المسار | الملف | العملية |")
        lines.append("|---|---|---|---|")
        for op, _hit in missing_routes:
            lines.append(f"| {op.method} | `{op.path}` | `{op.spec}` | `{op.operation_id}` |")
    elif app_exists:
        lines.append("كل مسارات هذه الشريحة لها أثر في ملفات PHP.")

    lines += ["", "## الجداول الغائبة", ""]
    if missing_tables:
        for table in missing_tables:
            lines.append(f"- `{table}`")
    else:
        lines.append("جداول الشريحة مذكورة في migrations.")

    if phase > 1:
        lines += ["", "## مسارات الشرائح السابقة التي لم تُعثر عليها", ""]
        if not earlier_missing:
            lines.append("لم يُرصد غياب لمسار شريحة أسبق، أو لا يوجد كود بعد.")
        else:
            for op in earlier_missing:
                lines.append(f"- الشريحة {op.slice_no}: `{op.method} {op.path}`")

    lines += ["", "## قبول الـ PRD", ""]
    lines.extend(_acceptance_lines(prd_rows))
    lines += ["", "## قبول الـ TRD", ""]
    lines.extend(_acceptance_lines(trd_rows))
    lines += [
        "",
        "## ما لا يثبته هذا التقرير وحده",
        "",
        "وجود مسار أو اسم جدول لا يثبت قاعدة البيع. الحجز الذري، والويبهوك المكرر، وآخر كمية، ودمج السلة تبقى على اختبارات Pest في `scripts/test-phase.ps1`. بند قبول بلا اختبار يُحسب فجوة حتى لو المسار موجود.",
        "",
    ]

    out = repo / "docs" / "reviews" / f"phase-{phase}-feedback.md"
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text("\n".join(lines), encoding="utf-8")
    print(out)
    return 0 if ready else 1


def _acceptance_lines(rows: list[tuple[str, str | None]]) -> list[str]:
    if not rows:
        return ["لم يُستخرج بند قبول. راجع عنوان الشريحة في الوثيقة."]
    lines = []
    for bullet, hit in rows:
        if hit:
            lines.append(f"- موجود في `{hit}`: {bullet}")
        else:
            lines.append(f"- بلا اختبار يربطه: {bullet}")
    return lines


if __name__ == "__main__":
    sys.path.insert(0, str(Path(__file__).resolve().parent))
    raise SystemExit(main())
