"""Builds are reproducible: unchanged data gives byte-identical outputs, so the weekly crawler only proposes a
pull request when event data really changed (not just build timestamps)."""
from __future__ import annotations

import datetime as dt
import shutil
import sys
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))

import build  # noqa: E402

OUTPUTS = ["events.ics", "events-itsm.ics", "events-dach.ics", "events.json", "watchlist.json", "events.xlsx"]


def _build_into(tmp: Path, monkeypatch) -> dict[str, bytes]:
    monkeypatch.setattr(build, "DOCS", tmp / "docs")
    monkeypatch.setattr(build, "DATA", tmp / "data")
    build.main()
    files = {name: (tmp / "docs" / name).read_bytes() for name in OUTPUTS}
    files["EVENTS.md"] = (tmp / "EVENTS.md").read_bytes()
    return files


def test_rebuild_without_changes_is_byte_identical(tmp_path, monkeypatch):
    (tmp_path / "data").mkdir()
    shutil.copy(ROOT / "data" / "watchlist.yaml", tmp_path / "data" / "watchlist.yaml")
    first = _build_into(tmp_path, monkeypatch)
    time.sleep(2.1)   # past the 2-second resolution of zip timestamps, so a fresh "now" would show
    second = _build_into(tmp_path, monkeypatch)
    changed = [name for name in first if first[name] != second[name]]
    assert not changed, f"unchanged data, but these outputs differ: {changed}"


def test_changed_data_gets_a_new_build_time(tmp_path, monkeypatch):
    monkeypatch.setattr(build, "DOCS", tmp_path)
    (tmp_path / "events.json").write_text(
        '{"generated": "2020-01-01T00:00:00+00:00", "events": [{"id": "a"}]}', encoding="utf-8")
    (tmp_path / "watchlist.json").write_text("[]", encoding="utf-8")
    old = dt.datetime(2020, 1, 1, tzinfo=dt.timezone.utc)
    assert build.build_time([{"id": "a"}], []) == old
    assert build.build_time([{"id": "b"}], []) > old
    assert build.build_time([{"id": "a"}], [{"title": "x"}]) > old
