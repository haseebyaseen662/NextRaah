from datetime import date
from pathlib import Path

from parsers.iba import parse_html

FIXTURE = Path(__file__).parent / "fixtures" / "iba_admission_schedule_fall2026.html"
TODAY = date(2025, 12, 1)


def test_iba_round1_ug_deadlines_and_tests():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)

    bba_deadline = [
        event
        for event in events
        if event["event_type"] == "registration_deadline"
        and "BBA/BSACF/BSBA" in event["title"]
        and "R1" in event["title"]
    ]
    bs_test = [
        event
        for event in events
        if event["event_type"] == "entry_test"
        and "BS CS/Math" in event["title"]
        and "R1" in event["title"]
    ]
    sess_final = [
        event
        for event in events
        if event["event_type"] == "merit_list"
        and "BSECO/BSEM/BSEDS/BSSS" in event["title"]
        and "R1" in event["title"]
    ]

    assert bba_deadline and bba_deadline[0]["date"] == "2026-01-21"
    assert bs_test and bs_test[0]["date"] == "2026-03-01"
    assert sess_final and sess_final[0]["date"] == "2026-04-14"
    assert all(event["admission_level"] == "undergraduate" for event in events)
    assert all(event["campus_city"] == "Karachi" for event in events)


def test_iba_skips_graduate_mba_dates():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    # MBA aptitude from graduate columns in the real page / noise line
    assert not any(event.get("date") == "2026-04-26" for event in events)
    assert not any("MBA" in event["title"] for event in events)


def test_iba_round2_ug_form_deadline():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    r2 = [
        event
        for event in events
        if event["event_type"] == "registration_deadline" and "R2" in event["title"]
    ]
    assert r2
    assert all(event["date"] == "2026-06-10" for event in r2)


def test_iba_commencement_deduped():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    commence = [event for event in events if "commencement of classes" in event["title"].lower()]
    assert len(commence) == 1
    assert commence[0]["date"] == "2026-08-24"
