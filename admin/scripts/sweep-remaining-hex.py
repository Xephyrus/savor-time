#!/usr/bin/env python3
"""Replace leftover warm/terracotta hex colors in admin views with design tokens."""
from __future__ import annotations

import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1] / "src"
SKIP = {"tokens.css", "element-theme.css"}

# Explicit map for known leftovers (normalized lowercase 6-digit).
MAP: dict[str, str] = {
    # borders / lines
    "#eee3d8": "var(--line)",
    "#e5d8ca": "var(--line)",
    "#e5d5c4": "var(--line)",
    "#e6d8c6": "var(--line)",
    "#ead8c4": "var(--line)",
    "#e7dacb": "var(--line)",
    "#eaded2": "var(--line)",
    "#eaded1": "var(--line)",
    "#e6d6c5": "var(--line)",
    "#e3cdb9": "var(--line)",
    "#e3d4c3": "var(--line-strong)",
    "#ebd0bd": "var(--line-strong)",
    "#eadbb5": "var(--warning)",
    "#d5976c": "var(--accent)",
    # muted text
    "#897668": "var(--ink-muted)",
    "#968374": "var(--ink-muted)",
    "#8d7867": "var(--ink-muted)",
    "#a18d7c": "var(--ink-muted)",
    "#9a8777": "var(--ink-muted)",
    "#9b8778": "var(--ink-muted)",
    "#947c67": "var(--ink-muted)",
    "#8b7766": "var(--ink-muted)",
    "#978273": "var(--ink-muted)",
    "#b39a85": "var(--ink-muted)",
    "#9f8a78": "var(--ink-muted)",
    "#9d8b7c": "var(--ink-muted)",
    "#8e765e": "var(--ink-muted)",
    "#8e7a6a": "var(--ink-muted)",
    "#8a7565": "var(--ink-muted)",
    "#9e7a65": "var(--ink-muted)",
    "#a19284": "var(--ink-muted)",
    "#c5af9c": "var(--ink-muted)",
    "#988475": "var(--ink-muted)",
    "#aa9582": "var(--ink-muted)",
    "#a18f7f": "var(--ink-muted)",
    "#9f8b7a": "var(--ink-muted)",
    "#a58a74": "var(--ink-muted)",
    "#809284": "var(--ink-muted)",
    "#c29370": "var(--ink-muted)",
    "#c18b67": "var(--ink-muted)",
    # soft / body text
    "#655040": "var(--ink-soft)",
    "#65503e": "var(--ink-soft)",
    "#6c5746": "var(--ink-soft)",
    "#776252": "var(--ink-soft)",
    "#5e4837": "var(--ink-soft)",
    "#6f533f": "var(--ink-soft)",
    "#594433": "var(--ink-soft)",
    "#77533b": "var(--ink-soft)",
    "#5c4432": "var(--ink-soft)",
    "#4b3525": "var(--ink-soft)",
    "#49372a": "var(--ink-soft)",
    "#473425": "var(--ink)",
    "#423022": "var(--ink)",
    "#332318": "var(--ink)",
    "#302117": "var(--ink)",
    # brand greens
    "#7ca08a": "var(--brand-light)",
    "#46705a": "var(--brand)",
    "#3e7056": "var(--brand)",
    "#3d6d52": "var(--brand)",
    "#3d7158": "var(--brand)",
    "#6c9a7c": "var(--brand-light)",
    "#e8f3eb": "var(--brand-soft)",
    "#e1f0e4": "var(--brand-soft)",
    # accent / warning / amber
    "#e2824d": "var(--accent)",
    "#d6a72f": "var(--warning)",
    "#d6a230": "var(--warning)",
    "#e3874e": "var(--accent)",
    "#d5814d": "var(--accent)",
    "#d08a40": "var(--accent)",
    "#b17a4d": "var(--accent)",
    "#8a6213": "var(--accent-dark)",
    "#8b6213": "var(--accent-dark)",
    "#8a6317": "var(--accent-dark)",
    "#fff1ca": "var(--warning-soft)",
    "#fff1c8": "var(--warning-soft)",
    "#fffdf3": "var(--warning-soft)",
    "#ffe6d1": "var(--accent-soft)",
    "#ffeadc": "var(--accent-soft)",
    "#fff3e9": "var(--accent-soft)",
    "#fff3e8": "var(--accent-soft)",
    "#fff7ee": "var(--accent-soft)",
    "#fff8f0": "var(--accent-soft)",
    "#fff8ef": "var(--accent-soft)",
    "#fffaf4": "var(--surface)",
    "#f8f3ec": "var(--paper)",
    "#fbf6ef": "var(--paper)",
    # terracotta / danger-ish warm
    "#a44c25": "var(--danger)",
    "#9d4d27": "var(--danger)",
    "#9e4a24": "var(--danger)",
    "#9e542e": "var(--danger)",
    "#9a4825": "var(--danger)",
    "#a34527": "var(--danger)",
    "#9e4821": "var(--danger)",
    "#994521": "var(--danger)",
    "#a64c25": "var(--danger)",
    "#9d4a25": "var(--danger)",
    "#9d4b26": "var(--danger)",
    "#8d5d40": "var(--ink-muted)",
    "#8a5b3d": "var(--ink-muted)",
    "#946246": "var(--ink-soft)",
    "#a34f2c": "var(--danger)",
    "#985b3b": "var(--ink-soft)",
    "#ffe9df": "var(--danger-soft)",
    # accent borders / callouts
    "#e2b08c": "var(--accent)",
    "#e2b28e": "var(--accent)",
    "#e19a77": "var(--accent)",
    "#d89a6e": "var(--accent)",
    # ready / info blue
    "#486779": "var(--tone-ready)",
    "#e9f1f5": "var(--tone-ready-soft)",
    # login gradient mid
    "#1f2a24": "var(--brand-dark)",
}


def normalize(hex_color: str) -> str:
    h = hex_color.lower()
    if len(h) == 4:
        h = "#" + "".join(ch * 2 for ch in h[1:])
    if len(h) > 7:
        h = h[:7]
    return h


def main() -> None:
    paths = [
        p
        for p in list(ROOT.rglob("*.vue")) + list(ROOT.rglob("*.css"))
        if p.name not in SKIP
    ]
    unknown: dict[str, set[str]] = {}
    changed = 0

    for path in paths:
        text = path.read_text(encoding="utf-8")
        original = text

        def repl(match: re.Match[str]) -> str:
            raw = match.group(0)
            key = normalize(raw)
            if key in MAP:
                return MAP[key]
            unknown.setdefault(key, set()).add(str(path.relative_to(ROOT)))
            return raw

        text = re.sub(r"#[0-9a-fA-F]{3,8}\b", repl, text)
        if text != original:
            path.write_text(text, encoding="utf-8", newline="\n")
            changed += 1
            print(f"updated {path.relative_to(ROOT)}")

    print(f"done, {changed} files")
    if unknown:
        print("UNMAPPED:")
        for color, files in sorted(unknown.items()):
            print(f"  {color}: {', '.join(sorted(files))}")


if __name__ == "__main__":
    main()
