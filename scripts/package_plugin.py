"""Build wordpress/pgc-next-event.zip (upload it in WordPress under Plugins → Add New → Upload Plugin).

The zip is reproducible: same plugin file, same zip bytes. tests/test_wordpress_plugin.py fails if it is outdated.
Run: python scripts/package_plugin.py
"""
from __future__ import annotations

import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
PLUGIN = ROOT / "wordpress" / "pgc-next-event"
ZIP = ROOT / "wordpress" / "pgc-next-event.zip"
FILES = ["pgc-next-event.php"]


def build(target: Path = ZIP) -> Path:
    with zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as z:
        for name in FILES:
            info = zipfile.ZipInfo(f"pgc-next-event/{name}", date_time=(2026, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o644 << 16
            z.writestr(info, (PLUGIN / name).read_bytes())
    return target


if __name__ == "__main__":
    print(build())
