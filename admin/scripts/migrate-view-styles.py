#!/usr/bin/env python3
from __future__ import annotations

import re
from pathlib import Path

VIEWS = Path(__file__).resolve().parents[1] / "src" / "views"
LAYOUT = Path(__file__).resolve().parents[1] / "src" / "layouts" / "AdminLayout.vue"

FONT_REPLACEMENTS = [
    (
        "font-family: 'Songti SC', 'Noto Serif SC', Georgia, serif;",
        "font-family: var(--font-sans);",
    ),
    (
        "font-family: Georgia, 'Songti SC', serif;",
        "font-family: var(--font-sans);",
    ),
    (
        "font-family: Georgia, 'Times New Roman', serif;",
        "font-family: var(--font-sans);",
    ),
    (
        "font-family: Georgia, serif;",
        "font-family: var(--font-sans);",
    ),
    (
        "font-family: 'PingFang SC', 'Microsoft YaHei', sans-serif;",
        "font-family: var(--font-sans);",
    ),
]

# Map leftover warm/terracotta page colors onto the new token system.
HEX_MAP = {
    # Brand / accent (legacy orange → green brand or amber accent)
    "#aa4627": "var(--brand-dark)",
    "#a9411c": "var(--brand-dark)",
    "#a0522f": "var(--brand-dark)",
    "#a04d26": "var(--brand-dark)",
    "#a14723": "var(--brand-dark)",
    "#8d4b2a": "var(--brand-dark)",
    "#7f381e": "var(--brand-dark)",
    "#8d3d1d": "var(--accent-dark)",
    "#9b421f": "var(--accent-dark)",
    "#9b4825": "var(--accent-dark)",
    "#9c4b27": "var(--accent-dark)",
    "#9c4b28": "var(--accent-dark)",
    "#a54723": "var(--accent-dark)",
    "#966a4d": "var(--accent-dark)",
    "#b25730": "var(--accent)",
    "#b1714e": "var(--accent)",
    "#c4a992": "var(--ink-muted)",
    "#e86834": "var(--brand)",
    "#ee6a35": "var(--brand)",
    "#f58b51": "var(--brand-light)",
    "#ffb068": "var(--brand-light)",
    "#e3b18e": "var(--accent)",
    "#e6b898": "var(--accent)",
    "#2f6b4a": "var(--brand)",
    "#3d7258": "var(--brand)",
    "#3f6b54": "var(--brand)",
    "#496b58": "var(--brand)",
    # Ink
    "#573b2b": "var(--ink)",
    "#3a2b21": "var(--ink)",
    "#3d2d22": "var(--ink)",
    "#4d3829": "var(--ink)",
    "#45352a": "var(--ink)",
    "#2b211a": "var(--ink)",
    "#1c1917": "var(--ink)",
    # Soft / muted text
    "#887668": "var(--ink-soft)",
    "#938173": "var(--ink-muted)",
    "#9b897b": "var(--ink-muted)",
    "#9a8778": "var(--ink-muted)",
    "#978372": "var(--ink-muted)",
    "#958274": "var(--ink-muted)",
    "#948172": "var(--ink-muted)",
    "#806c5d": "var(--ink-soft)",
    "#806c5c": "var(--ink-soft)",
    "#8c7b6d": "var(--ink-soft)",
    "#8c7d70": "var(--ink-muted)",
    "#78685c": "var(--ink-soft)",
    "#74685f": "var(--ink-soft)",
    "#6f5b4b": "var(--ink-soft)",
    "#6f5c4e": "var(--ink-soft)",
    "#6d5a4b": "var(--ink-soft)",
    "#826f60": "var(--ink-soft)",
    "#816b5c": "var(--ink-soft)",
    "#8b6c59": "var(--ink-soft)",
    "#8c7770": "var(--ink-muted)",
    "#8e7c6f": "var(--ink-muted)",
    "#917c70": "var(--ink-muted)",
    "#918173": "var(--ink-muted)",
    "#978476": "var(--ink-muted)",
    "#9e8c7d": "var(--ink-muted)",
    "#a09082": "var(--ink-muted)",
    "#a28f80": "var(--ink-muted)",
    "#a08b7b": "var(--ink-muted)",
    "#715d4e": "var(--ink-soft)",
    "#654f3e": "var(--ink-soft)",
    "#927f70": "var(--ink-muted)",
    "#8e7878": "var(--ink-muted)",
    "#8d6012": "var(--warning)",
    "#526e83": "var(--tone-ready)",
    "#777777": "var(--ink-muted)",
    "#777": "var(--ink-muted)",
    # Lines / borders
    "#eadfd2": "var(--line)",
    "#e8ddd1": "var(--line)",
    "#e8dccf": "var(--line)",
    "#e8dccd": "var(--line)",
    "#e9ded2": "var(--line)",
    "#e7dacd": "var(--line)",
    "#e2d4c4": "var(--line)",
    "#e4d6c5": "var(--line)",
    "#e9dfd3": "var(--line)",
    "#ecdfc1": "var(--line)",
    "#d8e6d9": "var(--line)",
    "#e2d4c4": "var(--line)",
    "#f0cabc": "var(--line)",
    "#f0e8de": "var(--line)",
    "#f1e8dd": "var(--line)",
    "#e8ddcf": "var(--line)",
    # Surfaces / soft fills
    "#f6f2eb": "var(--paper)",
    "#fff0e5": "var(--brand-soft)",
    "#edf4ee": "var(--success-soft)",
    "#fffdf9": "var(--surface)",
    "#fffaf3": "var(--surface)",
    "#f7eee3": "var(--paper)",
    "#f1eae2": "var(--paper)",
    "#faf6f0": "var(--paper)",
    "#f9f3eb": "var(--paper)",
    "#f4ede4": "var(--paper)",
    "#efe7e2": "var(--paper)",
    "#efe7e0": "var(--paper)",
    "#f8f0e5": "var(--paper)",
    "#f0e8de": "var(--paper)",
    "#fff4ec": "var(--accent-soft)",
    "#fff1e2": "var(--accent-soft)",
    "#fff5ea": "var(--accent-soft)",
    "#ffeadb": "var(--accent-soft)",
    "#ffead8": "var(--accent-soft)",
    "#ffe7d1": "var(--accent-soft)",
    "#fff2ce": "var(--warning-soft)",
    "#e7f2e8": "var(--tone-cooking-soft)",
    "#eaf3eb": "var(--brand-soft)",
    "#eaf1f5": "var(--tone-ready-soft)",
    "#f0e9e8": "var(--tone-refund-soft)",
    "#eeeeee": "var(--paper)",
    "#eee": "var(--paper)",
    "#ca9b78": "var(--accent)",
    "#906144": "var(--accent-dark)",
}


def replace_hex(match: re.Match[str]) -> str:
    raw = match.group(0)
    key = raw.lower()
    if len(key) == 4:
        # Expand #abc → #aabbcc for lookup
        key = "#" + "".join(ch * 2 for ch in key[1:])
    return HEX_MAP.get(key, raw)


def migrate_file(path: Path) -> bool:
    text = path.read_text(encoding="utf-8")
    original = text
    for old, new in FONT_REPLACEMENTS:
        text = text.replace(old, new)
    text = re.sub(r"#[0-9a-fA-F]{3,8}\b", replace_hex, text)
    text = text.replace(
        "box-shadow: 0 9px 22px rgba(70, 50, 36, 0.035);",
        "box-shadow: var(--shadow-sm);",
    )
    text = text.replace(
        "box-shadow: 0 8px 20px rgba(70, 50, 36, 0.03);",
        "box-shadow: var(--shadow-sm);",
    )
    text = text.replace(
        "box-shadow: 0 8px 18px rgba(70, 50, 36, 0.035);",
        "box-shadow: var(--shadow-sm);",
    )
    if text != original:
        path.write_text(text, encoding="utf-8", newline="\n")
        return True
    return False


def main() -> None:
    paths = sorted(VIEWS.glob("*.vue"))
    if LAYOUT.exists():
        paths.append(LAYOUT)
    for path in paths:
        if migrate_file(path):
            print(f"updated {path.name}")
        else:
            print(f"unchanged {path.name}")


if __name__ == "__main__":
    main()
