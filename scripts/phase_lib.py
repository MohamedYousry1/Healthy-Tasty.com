"""Shared readers for the phase review and phase test scripts."""

from __future__ import annotations

import re
from dataclasses import dataclass
from pathlib import Path

import yaml

TASK_FILES = {
    1: [
        "docs/planning/tasks/phase-1.md",
        "docs/planning/tasks/BACKEND.md",
        "docs/planning/tasks/SHIPPING_INTEGRATION.md",
    ],
    2: ["docs/planning/tasks/phase-2.md"],
    3: ["docs/planning/tasks/phase-3.md"],
}

# Tables introduced by each slice. Source: TRD section 7.
PHASE_TABLES = {
    1: [
        "customers",
        "customer_addresses",
        "admins",
        "personal_access_tokens",
        "permissions",
        "roles",
        "governorates",
        "areas",
        "shipping_rates",
        "categories",
        "brands",
        "products",
        "product_variants",
        "product_images",
        "nutrition_facts",
        "allergens",
        "dietary_tags",
        "product_certifications",
        "variant_price_logs",
        "batches",
        "stock_movements",
        "carts",
        "cart_items",
        "idempotency_keys",
        "orders",
        "order_lines",
        "order_allocations",
        "order_status_histories",
        "order_notes",
        "return_requests",
        "payments",
        "store_settings",
    ],
    2: [
        "coupons",
        "coupon_scopes",
        "coupon_redemptions",
        "flash_sales",
        "flash_sale_items",
        "banners",
    ],
    3: [
        "stocktake_sessions",
        "stocktake_lines",
        "pages",
        "faqs",
        "admin_notifications",
    ],
}


@dataclass
class TaskItem:
    source: str
    done: bool
    text: str


@dataclass
class Operation:
    spec: str
    method: str
    path: str
    slice_no: int
    operation_id: str
    summary: str
    secured: str
    responses: list[str]
    raw: dict
    doc: dict


def read_text(path: Path) -> str:
    return path.read_text(encoding="utf-8")


def load_yaml(path: Path) -> dict:
    return yaml.safe_load(read_text(path))


def parse_tasks(repo: Path, phase: int) -> list[TaskItem]:
    items: list[TaskItem] = []
    for relative in TASK_FILES[phase]:
        path = repo / relative
        if not path.exists():
            items.append(TaskItem(relative, False, f"ملف المهام غير موجود: {relative}"))
            continue
        for line in read_text(path).splitlines():
            match = re.match(r"^\s*-\s+\[([ xX])\]\s+(.+?)\s*$", line)
            if match:
                items.append(TaskItem(relative, match.group(1).lower() == "x", match.group(2)))
    return items


def prd_acceptance(repo: Path, phase: int) -> list[str]:
    text = read_text(repo / "docs" / "specs" / "healthy-food-ecommerce-prd.md")
    anchor = text.find("## 14. مقاييس قبول الشرائح")
    if anchor >= 0:
        text = text[anchor:]
    marker = f"### الشريحة {phase}"
    start = text.find(marker)
    if start < 0:
        return []
    rest = text[start + len(marker) :]
    nxt = re.search(r"\n### |\n## ", rest)
    block = rest[: nxt.start()] if nxt else rest
    return [_clean(item) for item in re.findall(r"^-\s+(.+)$", block, re.M)]


def trd_acceptance(repo: Path, phase: int) -> list[str]:
    text = read_text(repo / "docs" / "specs" / "healthy-food-ecommerce-trd.md")
    match = re.search(rf"^الشريحة {phase}: (.+)$", text, re.M)
    if not match:
        return []
    parts = [_clean(part) for part in match.group(1).split("؛") if part.strip()]
    expanded: list[str] = []
    for part in parts:
        if "الكاش:" in part:
            before, after = part.split("الكاش:", 1)
            if before.strip():
                expanded.append(_clean(before))
            expanded.append(_clean("الكاش: " + after))
        else:
            expanded.append(part)
    if phase == 1:
        hmac = re.search(r"^اختبار HMAC.+$", text, re.M)
        if hmac:
            expanded.append(_clean(hmac.group(0)))
    return expanded


def _clean(value: str) -> str:
    return re.sub(r"\s+", " ", value).strip(" .")


def resolve_ref(doc: dict, ref: str):
    node = doc
    for part in ref.lstrip("#/").split("/"):
        part = part.replace("~1", "/").replace("~0", "~")
        if not isinstance(node, dict) or part not in node:
            return None
        node = node[part]
    return node


def security_mode(op: dict, doc: dict) -> str:
    """Return public, optional, or required."""
    security = op["security"] if "security" in op else doc.get("security", [])
    if not security:
        return "public"
    has_open = any(item == {} for item in security)
    has_scheme = any(bool(item) for item in security)
    if has_scheme and has_open:
        return "optional"
    if has_scheme:
        return "required"
    return "public"


def operations_for(repo: Path, phase: int | None = None) -> list[Operation]:
    found: list[Operation] = []
    for name in ("openapi-customer.yaml", "openapi-admin.yaml"):
        path = repo / "docs" / "api" / name
        doc = load_yaml(path)
        for route, item in (doc.get("paths") or {}).items():
            if not isinstance(item, dict):
                continue
            for method, op in item.items():
                if method.startswith("x-") or method in ("parameters", "summary", "description", "servers"):
                    continue
                if not isinstance(op, dict):
                    continue
                slice_no = int(op.get("x-slice") or 0)
                if phase is not None and slice_no != phase:
                    continue
                found.append(
                    Operation(
                        spec=name,
                        method=method.upper(),
                        path=route,
                        slice_no=slice_no,
                        operation_id=str(op.get("operationId") or ""),
                        summary=str(op.get("summary") or ""),
                        secured=security_mode(op, doc),
                        responses=[str(code) for code in (op.get("responses") or {})],
                        raw=op,
                        doc=doc,
                    )
                )
    return found


def php_blobs(repo: Path) -> list[tuple[str, str]]:
    roots = [repo / "app", repo / "routes", repo / "database"]
    blobs: list[tuple[str, str]] = []
    for root in roots:
        if not root.exists():
            continue
        for path in root.rglob("*.php"):
            blobs.append((str(path.relative_to(repo)).replace("\\", "/"), read_text(path)))
    return blobs


def test_blobs(repo: Path) -> list[tuple[str, str]]:
    root = repo / "tests"
    if not root.exists():
        return []
    blobs = []
    for path in root.rglob("*.php"):
        blobs.append((str(path.relative_to(repo)).replace("\\", "/"), read_text(path)))
    return blobs


def route_present(blobs: list[tuple[str, str]], method: str, path: str) -> str | None:
    parts = [part for part in path.strip("/").split("/") if part and not part.startswith("{")]
    if not parts:
        return None
    tail: list[str] = []
    for part in reversed(path.strip("/").split("/")):
        if part.startswith("{"):
            break
        tail.append(part)
    tail_text = "/".join(reversed(tail)).lower()
    method_l = method.lower()
    tokens = ("patch", "put") if method_l in ("patch", "put") else (method_l,)

    def has_method(low: str, position: int, length: int) -> bool:
        window = low[max(0, position - 500) : position + length + 160]
        return any(f"::{token}" in window or f"->{token}" in window for token in tokens)

    for relative, text in blobs:
        low = text.lower()
        needle = tail_text or parts[-1].lower()
        start = 0
        while True:
            position = low.find(needle, start)
            if position < 0:
                break
            if has_method(low, position, len(needle)):
                index = 0
                ordered = True
                window_start = max(0, position - 500)
                region = low[window_start : position + len(needle) + 160]
                for part in parts:
                    found = region.find(part.lower(), index)
                    if found < 0:
                        ordered = False
                        break
                    index = found + len(part)
                if ordered:
                    return relative
            start = position + len(needle)
    return None


def table_present(blobs: list[tuple[str, str]], table: str) -> str | None:
    needles = (
        f"'{table}'",
        f'"{table}"',
        f"create_{table}_table",
    )
    for relative, text in blobs:
        if "database/migrations" not in relative and "Database/Migrations" not in relative:
            continue
        lowered = text.lower()
        if any(needle.lower() in lowered for needle in needles):
            return relative
    return None


def acceptance_evidence(bullet: str, blobs: list[tuple[str, str]]) -> str | None:
    snippet = bullet[:28]
    latin = re.findall(r"[A-Za-z][A-Za-z0-9_]{3,}", bullet)
    for relative, text in blobs:
        if snippet and snippet in text:
            return relative
        if latin and all(token.lower() in text.lower() for token in latin):
            return relative
    return None


def deref(doc: dict, node: dict, seen: set[str] | None = None) -> dict:
    seen = seen or set()
    if not isinstance(node, dict):
        return {}
    ref = node.get("$ref")
    if isinstance(ref, str) and ref not in seen:
        seen.add(ref)
        target = resolve_ref(doc, ref)
        if isinstance(target, dict):
            return deref(doc, target, seen)
    return node


def walk_schemas(node, doc: dict, path: str, visit, seen: set[str] | None = None):
    seen = seen if seen is not None else set()
    if isinstance(node, dict):
        if "$ref" in node and isinstance(node["$ref"], str):
            ref = node["$ref"]
            if ref in seen:
                return
            seen.add(ref)
            target = resolve_ref(doc, ref)
            leaf = ref.split("/")[-1]
            visit(path + "/" + leaf, target if isinstance(target, dict) else node)
            if isinstance(target, dict):
                walk_schemas(target, doc, path + "/" + leaf, visit, seen)
            return
        visit(path, node)
        for key, value in node.items():
            if key in ("example", "examples", "description", "summary"):
                continue
            walk_schemas(value, doc, f"{path}/{key}", visit, seen)
    elif isinstance(node, list):
        for index, value in enumerate(node):
            walk_schemas(value, doc, f"{path}/{index}", visit, seen)


def request_schema(op: Operation) -> dict | None:
    content = ((op.raw.get("requestBody") or {}).get("content") or {})
    for body in content.values():
        schema = body.get("schema")
        if isinstance(schema, dict):
            return deref(op.doc, schema)
    return None
