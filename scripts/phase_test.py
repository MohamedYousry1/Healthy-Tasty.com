"""Run a slice's tests and review API UX against the contract and the code.

Writes docs/reviews/phase-N-test.md.
Exit 1 when tests fail, the app or its tests are missing, or a contract/code defect is open.
Suggestions do not fail the run by themselves.
"""

from __future__ import annotations

import argparse
import re
import shutil
import subprocess
import sys
from datetime import datetime, timezone
from pathlib import Path

from phase_lib import deref, operations_for, php_blobs, request_schema, walk_schemas


CREATE_PREFIXES = ("create", "register", "add", "admincreate", "adminopen", "adminupload", "adminimport", "adminadd")


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--phase", type=int, required=True, choices=(1, 2, 3))
    parser.add_argument("--repo", type=Path, required=True)
    args = parser.parse_args()
    repo = args.repo.resolve()
    phase = args.phase
    ops = operations_for(repo, phase)
    defects: list[str] = []
    suggestions: list[str] = []
    passes: list[str] = []

    _contract_checks(ops, defects, suggestions, passes)
    _code_checks(repo, defects, suggestions, passes)
    test_result = _run_tests(repo, phase)
    if not test_result["ran"]:
        defects.append(test_result["reason"])
    elif test_result["code"] != 0:
        defects.append(f"Pest خرج بالكود {test_result['code']}.")
    else:
        passes.append("Pest لهذه الشريحة خرج بنجاح.")

    if defects:
        verdict = "غير مقبولة: فيه خطأ، أو الاختبارات لم تثبت أن الشريحة سليمة."
    elif suggestions:
        verdict = "الاختبارات والعقد بلا خطأ مفتوح. فيه اقتراح تجربة استخدام لا يكسر الـ TRD."
    else:
        verdict = "مقبولة: لا أخطاء مفتوحة، والعقد يطابق فحوصات التجربة المستخدمة هنا."

    now = datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M UTC")
    lines = [
        f"# اختبار الشريحة {phase}",
        "",
        f"- التاريخ: {now}",
        f"- الحكم: {verdict}",
        f"- أخطاء: {len(defects)}",
        f"- اقتراحات: {len(suggestions)}",
        "",
        "الفحص يغطي تشغيل Pest، ثم عقد OpenAPI الخاص بالشريحة، ثم كود `app/` إن وُجد.",
        "اقتراح التجربة لا يفشل التشغيل. الخطأ يفشله.",
        "هذا الملف يُستبدل في كل تشغيل.",
        "",
        "## تشغيل الاختبارات",
        "",
        "```text",
        test_result["output"].rstrip() or "(no output)",
        "```",
        "",
        "## أخطاء",
        "",
    ]
    lines.extend(_bullets(defects, "لا أخطاء مفتوحة."))
    lines += ["", "## ما هو سليم في تجربة الاستخدام", ""]
    lines.extend(_bullets(passes, "لا بنود سليمة سُجّلت."))
    lines += ["", "## ما هو أفضل من المطبق", ""]
    if suggestions:
        lines.append("كل بند هنا بديل أوضح لمتصل الـ API. الـ TRD لا يلزمه، فلا تغيّر العقد الصامت من أجل الاقتراح وحده.")
        lines.append("")
    lines.extend(_bullets(suggestions, "لا اقتراح إضافي على هذه الشريحة."))
    lines.append("")

    out = repo / "docs" / "reviews" / f"phase-{phase}-test.md"
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text("\n".join(lines), encoding="utf-8")
    print(out)
    return 1 if defects else 0


def _bullets(items: list[str], empty: str) -> list[str]:
    if not items:
        return [empty]
    return [f"- {item}" for item in items]


def _contract_checks(ops, defects, suggestions, passes) -> None:
    bare: list[str] = []
    money_bad: list[str] = []
    passwords: list[str] = []
    creates_without_201: list[str] = []
    writes_without_422: list[str] = []
    secured_without_401: list[str] = []
    lists_without_page: list[str] = []
    rate_limited_without_header: list[str] = []
    identity_without_one_of: list[str] = []

    for op in ops:
        label = f"{op.method} {op.path}"
        has_body = bool((op.raw.get("requestBody") or {}).get("content"))
        if (
            has_body
            and op.method in ("POST", "PATCH", "PUT")
            and "422" not in op.responses
            and op.operation_id != "paymobWebhook"
        ):
            writes_without_422.append(label)
        if op.secured == "required" and "401" not in op.responses:
            secured_without_401.append(label)
        if "429" in op.responses and not _has_header(op, "Retry-After"):
            rate_limited_without_header.append(label)
        if op.operation_id.lower().startswith(CREATE_PREFIXES) and "201" not in op.responses:
            creates_without_201.append(f"{label} (`{op.operation_id}`)")
        if _response_uses(op, "PaginationMeta") and not _has_parameter(op, "page"):
            lists_without_page.append(label)
        if op.operation_id in ("register", "login"):
            schema = request_schema(op) or {}
            if "oneOf" not in schema and "anyOf" not in schema:
                identity_without_one_of.append(label)
        _scan_operation_schemas(op, bare, money_bad, passwords)

    if writes_without_422:
        defects.append("كتابة بلا رد 422، فالعميل لا يرى أخطاء الحقول معًا: " + _join(writes_without_422))
    else:
        passes.append("عمليات الكتابة في الشريحة توثّق 422 لأخطاء التحقق وقواعد العمل.")

    if secured_without_401:
        defects.append(
            f"{len(secured_without_401)} مسار دخوله إلزامي من غير رد 401 في العقد. الواجهة لن تفرّق انتهاء الرمز عن رفض الصلاحية 403. أولها: "
            + _join(secured_without_401)
        )
    else:
        passes.append("المسارات ذات الدخول الإلزامي توثّق 401.")

    if money_bad:
        defects.append("حقول قروش نوعها ليس integer، والـ TRD يثبت المبلغ عددًا صحيحًا: " + _join(money_bad))
    else:
        passes.append("حقول `*_piasters` في الشريحة أعداد صحيحة.")

    if bare:
        defects.append(
            "ردود فيها كائن بلا حقول. الواجهة لا تعرف ماذا تعرض: " + _join(bare)
        )
    else:
        passes.append("أشكال الرد في الشريحة تسمّي حقولها.")

    if lists_without_page:
        defects.append("قائمة مرقّمة بلا معامل `page`: " + _join(lists_without_page))
    else:
        passes.append("القوائم المرقّمة في الشريحة تقبل `page`.")

    if creates_without_201:
        suggestions.append(
            "إنشاء مورد بلا 201. رد 201 يفرّق عند الواجهة بين «اتعمل» و«اتقرأ»: " + _join(creates_without_201)
        )
    if rate_limited_without_header:
        suggestions.append(
            "رد 429 بلا ترويسة `Retry-After`. الـ TRD لا يلزمها، وإضافتها تخلّي الواجهة تنتظر بدل ما تعيد الطلب فورًا: "
            + _join(rate_limited_without_header)
        )
    if identity_without_one_of:
        suggestions.append(
            "التسجيل أو الدخول يقبل الشكل كحقول اختيارية منفصلة. `oneOf` بين البريد والموبايل يمنع عميلًا مولَّدًا يرسل جسمًا بلا أي منهما: "
            + _join(identity_without_one_of)
        )
    if passwords:
        suggestions.append(
            "حقول `password` في جسم الطلب ليست `writeOnly`. التعليم لا يغيّر السلوك، ويمنع أداة التوثيق من عرض كلمة المرور كحقل راجع: "
            + _join(passwords)
        )
    if not any(item.startswith("الغلاف لا يرجّع") for item in suggestions):
        suggestions.append(
            "الغلاف لا يرجّع `request_id` داخل `meta`. إضافته لا تكسر الـ TRD، وتخلي بلاغ الواجهة قابلًا للتتبع في السجل."
        )


def _scan_operation_schemas(op, bare, money_bad, passwords) -> None:
    nodes = []
    for response in (op.raw.get("responses") or {}).values():
        content = (response or {}).get("content") or {}
        for body in content.values():
            schema = body.get("schema")
            if isinstance(schema, dict):
                nodes.append(schema)
    request = ((op.raw.get("requestBody") or {}).get("content") or {})
    for body in request.values():
        schema = body.get("schema")
        if isinstance(schema, dict):
            nodes.append(schema)

    def visit(path: str, node: dict):
        if not isinstance(node, dict):
            return
        name = path.rsplit("/", 1)[-1]
        if name in ("meta", "example", "examples"):
            return
        properties = node.get("properties") or {}
        if (
            node.get("type") == "object"
            and not properties
            and not node.get("allOf")
            and not node.get("oneOf")
            and not node.get("anyOf")
            and not node.get("additionalProperties")
            and name not in ("meta",)
            and "/meta" not in path
        ):
            bare.append(f"{op.operation_id} {path}")
        for key, schema in properties.items():
            if not isinstance(schema, dict):
                continue
            resolved = deref(op.doc, schema)
            if key.endswith("_piasters") and resolved.get("type") not in (None, "integer"):
                money_bad.append(f"{op.operation_id}.{key}")
            if key == "password" and not schema.get("writeOnly") and not resolved.get("writeOnly"):
                passwords.append(op.operation_id)

    for node in nodes:
        walk_schemas(node, op.doc, op.operation_id, visit)


def _response_uses(op, schema_name: str) -> bool:
    found = False

    def visit(path: str, node: dict):
        nonlocal found
        if schema_name in path:
            found = True

    for response in (op.raw.get("responses") or {}).values():
        content = (response or {}).get("content") or {}
        for body in content.values():
            schema = body.get("schema")
            if isinstance(schema, dict):
                walk_schemas(schema, op.doc, "", visit)
    return found


def _has_parameter(op, name: str) -> bool:
    for param in op.raw.get("parameters") or []:
        if not isinstance(param, dict):
            continue
        if param.get("name") == name:
            return True
        ref = param.get("$ref")
        if isinstance(ref, str):
            target = op.doc
            for part in ref.lstrip("#/").split("/"):
                target = target.get(part, {}) if isinstance(target, dict) else {}
            if isinstance(target, dict) and target.get("name") == name:
                return True
    return False


def _has_header(op, header: str) -> bool:
    for response in (op.raw.get("responses") or {}).values():
        headers = (response or {}).get("headers") or {}
        if header in headers:
            return True
    return False


def _code_checks(repo: Path, defects, suggestions, passes) -> None:
    blobs = [(path, text) for path, text in php_blobs(repo) if path.startswith("app/")]
    if not blobs:
        defects.append("لا يوجد كود تطبيق تحت `app/` لفحص أخطاء التشغيل أو تسريب حقول.")
        return
    debug_hits = []
    password_hits = []
    env_hits = []
    envelope_hits = []
    for relative, text in blobs:
        for needle in ("dd(", "dump(", "var_dump(", "ray("):
            if re.search(rf"(?<![\w]){re.escape(needle)}", text):
                debug_hits.append(f"{relative} ({needle})")
        if "/Http/Resources/" in relative or relative.endswith("Resource.php"):
            if re.search(r"['\"]password['\"]", text):
                password_hits.append(relative)
        if re.search(r"(?<!config\()env\(", text):
            env_hits.append(relative)
        if "response()->json(" in text and "data" not in text:
            envelope_hits.append(relative)
    if debug_hits:
        defects.append("بقايا تصحيح ستظهر للمستخدم أو توقف الطلب: " + _join(debug_hits))
    else:
        passes.append("لا `dd` ولا `dump` ولا `var_dump` في `app/`.")
    if password_hits:
        defects.append("مورد API يمرّر كلمة المرور في الرد: " + _join(password_hits))
    else:
        passes.append("موارد الـ API لا تذكر حقل `password`.")
    if envelope_hits:
        defects.append("رد JSON بلا مفتاح `data`، والغلاف الموحّد يتكسر عند الواجهة: " + _join(envelope_hits))
    if env_hits:
        suggestions.append(
            "`env()` داخل `app/` ينكسر بعد تخزين الإعدادات. انقل القراءة إلى `config/`: " + _join(env_hits)
        )


def _run_tests(repo: Path, phase: int) -> dict:
    if not (repo / "artisan").exists():
        return {
            "ran": False,
            "code": None,
            "reason": "لا يوجد `artisan`. لا يمكن الجزم بغياب أخطاء التشغيل قبل وجود التطبيق واختبارات الشريحة.",
            "output": "artisan: not found",
        }
    group = f"phase{phase}"
    compose = _compose_file(repo)
    if compose and shutil.which("docker"):
        command = ["docker", "compose", "-f", str(compose), "exec", "-T", "app", "php", "artisan", "test", "--group", group]
    elif shutil.which("php"):
        command = ["php", "artisan", "test", "--group", group]
    else:
        return {
            "ran": False,
            "code": None,
            "reason": "لا Docker ولا PHP على الجهاز، فاختبارات الشريحة لم تُشغَّل.",
            "output": "php and docker: not found",
        }
    try:
        completed = subprocess.run(
            command,
            cwd=repo,
            capture_output=True,
            text=True,
            timeout=900,
            encoding="utf-8",
            errors="replace",
        )
    except (OSError, subprocess.TimeoutExpired) as exc:
        return {"ran": False, "code": None, "reason": f"تعذر تشغيل الاختبارات: {exc}", "output": str(exc)}
    output = (completed.stdout or "") + (completed.stderr or "")
    return {"ran": True, "code": completed.returncode, "reason": "", "output": output[-8000:]}


def _compose_file(repo: Path) -> Path | None:
    for name in ("docker-compose.yml", "docker-compose.yaml", "compose.yml", "compose.yaml"):
        path = repo / name
        if path.exists():
            return path
    return None


def _join(items: list[str]) -> str:
    unique = list(dict.fromkeys(items))
    shown = unique[:12]
    extra = len(unique) - len(shown)
    text = "؛ ".join(shown)
    if extra > 0:
        text += f"؛ و{extra} غيرها"
    return text


if __name__ == "__main__":
    sys.path.insert(0, str(Path(__file__).resolve().parent))
    raise SystemExit(main())
