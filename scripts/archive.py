"""Preserve a previous source version in _Old before editing it."""
from __future__ import annotations

import shutil
import sys
from datetime import datetime
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]


def archive(names: list[str]) -> None:
    destination = ROOT / "_Old" / datetime.now().strftime("%Y%m%d-%H%M%S-%f")
    for name in names:
        source = (ROOT / name).resolve()
        source.relative_to(ROOT)
        if source.is_file() and "_Old" not in source.relative_to(ROOT).parts:
            target = destination / source.relative_to(ROOT)
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.move(str(source), str(target))
            shutil.copy2(target, source)
            print(f"Archiviert: {source.relative_to(ROOT)}")


if __name__ == "__main__":
    archive(sys.argv[1:])
