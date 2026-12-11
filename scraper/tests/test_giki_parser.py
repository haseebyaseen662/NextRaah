from datetime import date
from pathlib import Path

from parsers.giki import parse_html

FIXTURE = Path(__file__).parent / "fixtures" / "giki_undergraduate_admissions.html"
TODAY = date(2026, 1, 1)


def test_giki_important_dates():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    assert len(events) == 7

    by_date = {event["date"]: event for event in events}
    assert by_date["2026-03-15"]["event_type"] == "registration_open"
    assert by_date["2026-06-15"]["event_type"] == "registration_deadline"
    assert by_date["2026-06-20"]["event_type"] == "other"
    assert "financial assistance" in by_date["2026-06-20"]["title"].lower()
    assert by_date["2026-07-06"]["event_type"] == "entry_test"
    assert by_date["2026-07-21"]["event_type"] == "merit_list"
    assert by_date["2026-08-29"]["event_type"] == "other"
    assert "joining" in by_date["2026-08-29"]["title"].lower()
    assert by_date["2026-08-31"]["event_type"] == "other"
    assert "commencement" in by_date["2026-08-31"]["title"].lower()

    assert all(event["admission_level"] == "undergraduate" for event in events)
    assert all(event["campus_city"] == "Topi" for event in events)
