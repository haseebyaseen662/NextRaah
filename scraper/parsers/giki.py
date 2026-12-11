"""Parse GIKI undergraduate Important Dates table without an LLM."""

from __future__ import annotations

import re
from datetime import date

from bs4 import BeautifulSoup, Tag

from parsers.dates import parse_date_range, parse_date_token, status_for_date

CAMPUS_CITY = "Topi"


def parse_html(html: str, *, today: date | None = None) -> list[dict]:
    soup = BeautifulSoup(html, "html.parser")
    table = _important_dates_table(soup)
    if table is None:
        return []
    events: list[dict] = []
    for row in table.find_all("tr"):
        cells = [_cell_text(cell) for cell in row.find_all(["td", "th"])]
        if len(cells) < 2:
            continue
        label, value = cells[0], cells[1]
        if not label or not value:
            continue
        mapping = _label_mapping(label)
        if mapping is None:
            continue
        event_type, title = mapping
        start, _end = parse_date_range(value)
        iso = start or parse_date_token(value)
        if not iso:
            continue
        events.append(_event(event_type, title or label, iso, today))
    return _dedupe(events)


def _important_dates_table(soup: BeautifulSoup) -> Tag | None:
    for table in soup.find_all("table"):
        heading = ""
        prev = table.find_previous(["h1", "h2", "h3", "h4", "h5", "strong", "b", "p"])
        if prev is not None:
            heading = _cell_text(prev).lower()
        probe = " ".join(
            _cell_text(cell) for cell in table.find_all(["th", "td"])[:12]
        ).lower()
        blob = f"{heading} {probe}"
        if "important dates" in blob:
            return table
        known = (
            "application start" in probe
            and "application deadline" in probe
            and ("admission test" in probe or "merit list" in probe)
        )
        if known:
            return table
    return None


def _label_mapping(label: str) -> tuple[str, str] | None:
    lower = label.lower()
    if "financial assistance" in lower:
        return "other", label
    if "application start" in lower:
        return "registration_open", label
    if "application deadline" in lower:
        return "registration_deadline", label
    if "admission test" in lower:
        return "entry_test", label
    if "merit list" in lower:
        return "merit_list", label
    if "joining" in lower or "orientation" in lower:
        return "other", label
    if "commencement of class" in lower:
        return "other", label
    return None


def _event(event_type: str, title: str, iso_date: str, today: date | None) -> dict:
    return {
        "event_type": event_type,
        "admission_level": "undergraduate",
        "campus_city": CAMPUS_CITY,
        "campus_name": None,
        "title": title[:255],
        "date": iso_date,
        "status": status_for_date(iso_date, today=today),
    }


def _cell_text(cell) -> str:
    if isinstance(cell, str):
        text = cell
    else:
        text = cell.get_text(" ", strip=True)
    return re.sub(r"\s+", " ", text.replace("\xa0", " ")).strip()


def _dedupe(events: list[dict]) -> list[dict]:
    seen: set[tuple] = set()
    unique: list[dict] = []
    for event in events:
        key = (
            event["event_type"],
            event.get("admission_level"),
            event["title"].strip().lower(),
            event.get("date"),
        )
        if key in seen:
            continue
        seen.add(key)
        unique.append(event)
    return unique
