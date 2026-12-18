"""Static checks for the WordPress plugin (the run-time tests are in tests/wordpress/run.php, see its header)."""
from __future__ import annotations

import re
import sys
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))

import package_plugin  # noqa: E402

SOURCE = (package_plugin.PLUGIN / "pgc-next-event.php").read_text(encoding="utf-8")


def test_zip_is_up_to_date(tmp_path):
    fresh = package_plugin.build(tmp_path / "fresh.zip").read_bytes()
    assert package_plugin.ZIP.read_bytes() == fresh, "run: python scripts/package_plugin.py"
    with zipfile.ZipFile(package_plugin.ZIP) as z:
        assert z.namelist() == ["pgc-next-event/pgc-next-event.php"]


def test_source_url_matches_the_calendar_site():
    # the plugin reads events.json from the site the calendar's CSP names; if the repository moves, both must change
    html = (ROOT / "docs" / "index.html").read_text(encoding="utf-8")
    site = re.search(r"connect-src 'self' (https://[^\s;\"]+)", html).group(1)
    assert f"const PGC_NE_SOURCE = '{site}events.json';" in SOURCE


def test_safe_defaults():
    assert SOURCE.count("defined( 'ABSPATH' ) || exit;") == 1           # no direct access
    assert "Update URI:        false" in SOURCE                         # never replaced by a wordpress.org plugin
    assert "wp_safe_remote_get(" in SOURCE and "wp_remote_get(" not in SOURCE.replace("wp_safe_remote_get(", "")
    assert "'limit_response_size'" in SOURCE and "'timeout'" in SOURCE
    for risky in ("echo ", "print ", "eval(", "add_action( 'wp_ajax", "register_rest_route", "update_option( $", "$_GET", "$_POST", "$_REQUEST"):
        assert risky not in SOURCE, risky


def test_event_fields_are_escaped_on_output():
    # every event field that reaches the HTML goes through esc_html / esc_attr / esc_url (or the date formatter,
    # whose result is escaped); a bare ". $event[" concatenation would be an XSS hole
    assert not re.search(r"\.\s*\$event\[", SOURCE)
    for field in ("title", "start", "url"):
        assert re.search(rf"esc_(html|attr|url)\( \$event\['{field}'\]", SOURCE), field
