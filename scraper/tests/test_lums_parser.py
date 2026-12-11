from datetime import date
from pathlib import Path

from parsers.lums import parse_html, parse_text

FIXTURE = Path(__file__).parent / "fixtures" / "lums_critical_dates.html"
TODAY = date(2026, 12, 1)


def test_lums_ug_lcat_and_application_deadline():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)

    lcat = [event for event in events if event["title"] == "UG · LCAT"]
    ug_deadline = [
        event
        for event in events
        if event["event_type"] == "registration_deadline"
        and event["admission_level"] == "undergraduate"
    ]

    assert lcat and lcat[0]["date"] == "2027-03-21"
    assert lcat[0]["event_type"] == "entry_test"
    assert lcat[0]["campus_city"] == "Lahore"
    assert any(event["date"] == "2027-01-27" for event in ug_deadline)


def test_lums_mba_deadline_and_level():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    mba = [
        event
        for event in events
        if event["admission_level"] == "masters"
        and event["event_type"] == "registration_deadline"
        and "MBA" in event["title"]
        and "Executive" not in event["title"]
    ]
    assert mba and mba[0]["date"] == "2027-04-06"


def test_lums_skips_spring_2022_sections():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    assert not any(event.get("date", "").startswith("2022") for event in events)


def test_lums_phd_level():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    phd = [event for event in events if event["admission_level"] == "phd"]
    assert phd
    assert any(event["date"] == "2027-04-06" for event in phd)


def test_lums_markdown_text_path():
    text = """
# noise calendar
27th Jan 2027 UG Online Application Deadline Wednesday, January 27, 2027

### Undergraduate Programmes (SDSB/MGSHSS/SBASSE/SAHSOL/SOE)
UG Online Application Deadline Wednesday, January 27, 2027 05:00 PM ( PKT )
LUMS Common Admission Test (LCAT) Sunday, March 21, 2027 12:00 AM ( PKT )

### PhD Chemical and Environmental Engineering (Spring 2022)
Online Application Deadline Tuesday, October 04, 2022 05:00 PM ( PKT )
"""
    events = parse_text(text, today=TODAY)
    assert any(event["date"] == "2027-03-21" and "LCAT" in event["title"] for event in events)
    assert not any(str(event.get("date") or "").startswith("2022") for event in events)
