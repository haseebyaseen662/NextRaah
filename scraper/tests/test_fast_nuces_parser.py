from datetime import date
from pathlib import Path

from parsers.fast_nuces import parse_html

FIXTURE = Path(__file__).parent / "fixtures" / "fast_admission_schedule.html"
TODAY = date(2026, 5, 1)


def test_fast_ug_application_window():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    opens = [
        event
        for event in events
        if event["title"] == "UG · Application submission" and event["event_type"] == "registration_open"
    ]
    deadlines = [
        event
        for event in events
        if event["title"] == "UG · Application submission"
        and event["event_type"] == "registration_deadline"
    ]
    assert opens and opens[0]["date"] == "2026-05-20"
    assert deadlines and deadlines[0]["date"] == "2026-06-30"
    assert opens[0]["admission_level"] == "undergraduate"
    assert opens[0]["campus_city"] is None


def test_fast_ug_merit_and_commencement():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    merit = [event for event in events if event["title"] == "UG · Merit list"]
    commence = [event for event in events if event["title"] == "UG · Commencement of classes"]
    assert merit and merit[0]["date"] == "2026-07-22"
    assert merit[0]["event_type"] == "merit_list"
    assert commence and commence[0]["date"] == "2026-08-17"


def test_fast_grad_nu_test_dates():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    tests = [
        event
        for event in events
        if event["title"] == "Graduate · NU Admission Test" and event["event_type"] == "entry_test"
    ]
    dates = {event["date"] for event in tests}
    assert "2026-07-04" in dates
    assert "2026-07-11" in dates
