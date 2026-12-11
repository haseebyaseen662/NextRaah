from datetime import date
from pathlib import Path

from parsers.pieas import parse_html

FIXTURE = Path(__file__).parent / "fixtures" / "pieas_admission_schedule.html"
TODAY = date(2026, 1, 1)


def test_pieas_bs_key_dates():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)

    assert events
    assert all(event["admission_level"] == "undergraduate" for event in events)
    assert all(event["campus_city"] == "Islamabad" for event in events)
    assert all(event["title"].startswith("BS ·") for event in events)

    by_date_type = {(event["date"], event["event_type"]) for event in events}

    assert ("2026-02-08", "registration_open") in by_date_type
    assert ("2026-03-26", "registration_deadline") in by_date_type
    assert ("2026-04-01", "other") in by_date_type  # first-test late fee
    assert ("2026-04-12", "entry_test") in by_date_type
    assert ("2026-04-15", "registration_open") in by_date_type  # second portal
    assert ("2026-06-30", "registration_deadline") in by_date_type
    assert ("2026-07-12", "entry_test") in by_date_type
    assert ("2026-07-27", "merit_list") in by_date_type
    assert ("2026-09-01", "merit_list") in by_date_type
    assert ("2026-09-07", "other") in by_date_type  # joining

    # Struck-through first-test deadline must not win
    assert not any(event["date"] == "2026-03-05" for event in events)
    # Reschedule: June 14 tentative must not win over July 12
    assert not any(
        event["date"] == "2026-06-14" and event["event_type"] == "entry_test"
        for event in events
    )


def test_pieas_skips_ms_and_phd_tables():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    # MS joining / MS written test must not appear
    assert not any(event["date"] == "2026-11-16" for event in events)
    assert not any(event["date"] == "2026-04-11" for event in events)
    assert not any("ms" in event["title"].lower() for event in events)
    assert not any("mphil" in event["title"].lower() for event in events)
    assert not any("phd" in event["title"].lower() for event in events)


def test_pieas_seven_merit_lists():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    merit = [event for event in events if event["event_type"] == "merit_list"]
    assert len(merit) == 7
    assert {event["date"] for event in merit} == {
        "2026-07-27",
        "2026-07-31",
        "2026-08-07",
        "2026-08-13",
        "2026-08-19",
        "2026-08-25",
        "2026-09-01",
    }
