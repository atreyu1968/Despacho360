#!/usr/bin/env python3
"""Verify local Markdown references after generating the real screenshots."""
import re
from pathlib import Path
from urllib.parse import unquote
root=Path(__file__).resolve().parents[1]
files=[root/"README.md",*sorted((root/"docs").glob("*.md"))]
missing=[]
total=0
for doc in files:
    for m in re.finditer(r"\]\(([^)\n]+)\)",doc.read_text(encoding="utf-8")):
        target=m.group(1).strip().split("#",1)[0]
        if not target or "://" in target or target.startswith(("mailto:","/")):
            continue
        dest=(doc.parent/unquote(target)).resolve()
        if not dest.is_relative_to(root):
            missing.append(f"{doc.relative_to(root)}: referencia fuera del repositorio: {target}")
            continue
        total+=1
        if not dest.exists():
            missing.append(f"{doc.relative_to(root)}: {target}")
if missing:
    raise SystemExit("\n".join(missing))
print(f"OK: {total} enlaces locales comprobados en {len(files)} documentos.")
