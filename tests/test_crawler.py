"""Crawler robustness tests: malformed third-party input must not crash a run (run: python -m pytest -q tests)."""
from __future__ import annotations

import datetime as dt
import sys
from pathlib import Path

import pytest

ROOT = Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))

import crawl  # noqa: E402
from common import sanitize_event, slugify  # noqa: E402

FUTURE = crawl.TODAY + dt.timedelta(days=200)  # inside the crawl window whenever the tests run
NEXT_YEAR = crawl.TODAY.year + 1


def jsonld(body: str) -> str:
    return f'<html><script type="application/ld+json">{body}</script></html>'


def ics(*vevents: str) -> str:
    body = "".join(f"BEGIN:VEVENT\r\n{v}END:VEVENT\r\n" for v in vevents)
    return f"BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//test//EN\r\n{body}END:VCALENDAR\r\n"


# ----------------------------------------------------------------- dates

@pytest.mark.parametrize("value", ["2027-02-30", "2027-13-01", "2027-00-10", "TBA", "", None])
def test_parse_date_returns_none_for_impossible_dates(value):
    assert crawl.parse_date(value) is None


def test_parse_date_accepts_datetime_strings():
    assert crawl.parse_date("2027-03-09T09:00:00+01:00") == dt.date(2027, 3, 9)


# ----------------------------------------------------------------- JSON-LD

def test_jsonld_event_with_impossible_date_is_skipped():
    page = jsonld('{"@type":"Event","name":"ITSM Day","startDate":"2027-02-30","url":"https://x.example/e"}')
    assert crawl.from_jsonld(page, "https://x.example/") == []


def test_jsonld_tolerates_object_and_list_values():
    page = jsonld('{"@type":["Event",{"x":1}],"name":{"@value":"ITSM Day"},"startDate":"2027-03-03",'
                  '"url":["https://x.example/itsm-day"],'
                  '"location":{"address":{"addressLocality":{"@value":"Berlin"},'
                  '"addressCountry":{"@type":"Country","name":"DE"}}}}')
    [c] = crawl.from_jsonld(page, "https://x.example/")
    assert (c["title"], c["location"], c["url"]) == ("ITSM Day", "Berlin, DE", "https://x.example/itsm-day")


def test_jsonld_virtual_location_is_online():
    page = jsonld('{"@type":"Event","name":"ITSM Webinar","startDate":"2027-03-03",'
                  '"location":{"@type":"VirtualLocation","url":"https://x.example/live"}}')
    [c] = crawl.from_jsonld(page, "https://x.example/")
    assert c["location"] == "Online"


def test_jsonld_deeply_nested_block_is_skipped():
    page = jsonld("[" * 100_000 + "]" * 100_000)
    assert crawl.from_jsonld(page, "https://x.example/") == []


# ----------------------------------------------------------------- iCalendar

def test_ics_skips_vevent_without_start_and_keeps_the_rest():
    feed = ics("SUMMARY:No start\r\n",
               "SUMMARY:ITSM Forum\r\nDTSTART;VALUE=DATE:20270303\r\nDTEND;VALUE=DATE:20270305\r\n")
    [c] = crawl.from_ics(feed, "https://x.example/feed.ics")
    assert (c["title"], c["start"], c["end"]) == ("ITSM Forum", dt.date(2027, 3, 3), dt.date(2027, 3, 4))


def test_ics_mixed_datetime_start_and_date_end():
    feed = ics("SUMMARY:ITSM Forum\r\nDTSTART:20270303T090000Z\r\nDTEND;VALUE=DATE:20270304\r\n")
    [c] = crawl.from_ics(feed, "https://x.example/feed.ics")
    assert (c["start"], c["end"]) == (dt.date(2027, 3, 3), dt.date(2027, 3, 3))


def test_ics_timed_event_keeps_its_last_day():
    feed = ics("SUMMARY:ITSM Forum\r\nDTSTART:20270303T090000Z\r\nDTEND:20270304T170000Z\r\n")
    [c] = crawl.from_ics(feed, "https://x.example/feed.ics")
    assert (c["start"], c["end"]) == (dt.date(2027, 3, 3), dt.date(2027, 3, 4))


# ----------------------------------------------------------------- ids

def test_non_latin_title_gets_an_id_the_build_accepts():
    ev_id = f"{slugify('Конференция ИТ-сервис')}-2027"
    ev = sanitize_event({"id": ev_id, "title": "x", "start": "2027-01-01", "url": "https://x.example/"})
    assert ev["id"] == ev_id
    assert slugify("ITSM Summit Österreich") == "itsm-summit-oesterreich"


# ----------------------------------------------------------------- date updates (AI vs. structured data)

def _tentative_event() -> dict:
    d = dt.date(NEXT_YEAR, 5, 10)
    return {"id": "itsm-summit-berlin", "title": "ITSM Summit Berlin", "start": d, "end": d,
            "status": "tentative", "url": "https://summit.example/itsm"}


def _candidate(how: str) -> dict:
    d = dt.date(NEXT_YEAR, 5, 20)
    return {"title": "ITSM Summit Berlin", "start": d, "end": d, "location": "Berlin, DE",
            "url": "https://summit.example/itsm", "description_en": "", "description_de": "", "_how": how}


def test_ai_extracted_date_never_confirms_a_tentative_event():
    ev = _tentative_event()
    added, changed = [], []
    crawl.merge_candidates([_candidate("claude")], {"name": "S", "url": "https://summit.example/"}, [ev], added, changed)
    assert ev["status"] == "tentative" and ev["start"] == dt.date(NEXT_YEAR, 5, 10)
    assert added == [] and len(changed) == 1
    assert changed[0].startswith("PRÜFEN") and "KI-Extraktion" in changed[0]


@pytest.mark.parametrize("how", ["json-ld", "ics"])
def test_structured_date_confirms_a_tentative_event(how):
    ev = _tentative_event()
    added, changed = [], []
    crawl.merge_candidates([_candidate(how)], {"name": "S", "url": "https://summit.example/"}, [ev], added, changed)
    assert ev["status"] == "confirmed" and ev["start"] == dt.date(NEXT_YEAR, 5, 20)
    assert len(changed) == 1 and not changed[0].startswith("PRÜFEN")


def test_confirmed_event_is_never_changed():
    ev = dict(_tentative_event(), status="confirmed")
    added, changed = [], []
    crawl.merge_candidates([_candidate("json-ld")], {"name": "S", "url": "https://summit.example/"}, [ev], added, changed)
    assert ev["start"] == dt.date(NEXT_YEAR, 5, 10)
    assert "bestätigtes Event" in changed[0]


# ----------------------------------------------------------------- one bad source must not abort the run

class _Resp:
    def __init__(self, text: str, ctype: str = "text/html"):
        self.text, self.headers = text, {"content-type": ctype}


def test_one_malformed_source_does_not_abort_the_crawl(monkeypatch):
    good = jsonld('{"@type":"Event","name":"ITSM Summit Berlin","startDate":"%s",'
                  '"url":"https://good.example/itsm"}' % FUTURE.isoformat())
    pages = {
        "https://bad.example/feed.ics": _Resp("<html>moved</html>", "text/calendar"),   # HTML served as a feed
        "https://worse.example/": _Resp(jsonld('{"@type":"Event","name":"x","startDate":"2027-02-30"}')),
        "https://good.example/": _Resp(good),
    }
    monkeypatch.setattr(crawl, "fetch", lambda client, url: pages[url])
    sources = [{"name": "Bad", "url": "https://bad.example/feed.ics"},
               {"name": "Worse", "url": "https://worse.example/"},
               {"name": "Good", "url": "https://good.example/"}]
    events: list[dict] = []
    added, changed, failed = crawl.crawl_sources(None, sources, events, use_claude=False)
    assert failed == ["Bad"]
    assert [e["title"] for e in events] == ["ITSM Summit Berlin"] and len(added) == 1
