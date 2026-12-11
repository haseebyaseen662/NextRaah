from datetime import date
from pathlib import Path

from fetcher import clean_html
from parsers.nust import parse_html

FIXTURE = Path(__file__).parent / "fixtures" / "nust_dates_to_remember.html"
TODAY = date(2026, 10, 1)


def test_nust_series_one_registration_and_cbnet():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)

    opens = [
        event
        for event in events
        if event["title"] == "NET Series 1 registration" and event["event_type"] == "registration_open"
    ]
    deadlines = [
        event
        for event in events
        if event["title"] == "NET Series 1 registration"
        and event["event_type"] == "registration_deadline"
    ]
    tests = [
        event
        for event in events
        if event["title"] == "NET Series 1 CBNET" and event["event_type"] == "entry_test"
    ]

    assert opens and opens[0]["date"] == "2026-10-04"
    assert deadlines and deadlines[0]["date"] == "2026-11-19"
    assert tests and tests[0]["date"] == "2026-11-17"
    assert tests[0]["campus_city"] == "Islamabad"
    assert opens[0]["admission_level"] == "undergraduate"
    assert opens[0]["status"] == "upcoming"


def test_nust_act_sat_score_deadline():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    scores = [event for event in events if event["title"] == "ACT / SAT scores deadline"]
    assert scores and scores[0]["date"] == "2027-07-25"


def test_nust_commencement_and_selection():
    events = parse_html(FIXTURE.read_text(encoding="utf-8"), today=TODAY)
    commence = [event for event in events if "Classes commence" in event["title"]]
    selection = [event for event in events if "selection of candidates" in event["title"].lower()]

    assert any(event["date"] == "2026-09-01" for event in commence)
    assert selection and selection[0]["date"] == "2026-08-01"


def test_nust_empty_html_returns_nothing():
    assert parse_html("<html><body><p>No tables</p></body></html>") == []


def test_clean_html_preserves_markup_for_parser():
    raw = FIXTURE.read_text(encoding="utf-8")
    page = clean_html(raw, "https://nust.edu.pk/admissions/undergraduates/dates-to-remember/")
    assert page["html"]
    assert "Series" in page["html"]
    events = parse_html(page["html"], today=TODAY)
    assert any(event["date"] == "2026-10-04" for event in events)
    # Hash still comes from flattened text, not raw html noise.
    assert len(page["content_hash"]) == 64
