"""Parse FAST-NUCES Admission Schedule table without an LLM."""

from __future__ import annotations

import re
from datetime import date

from bs4 import BeautifulSoup

from parsers.dates import first_year_in_text, parse_date_range, parse_date_token, status_for_date


def parse_html(html: str, *, today: date | None = None) -> list[dict]:
    soup = BeautifulSoup(html, "html.parser")
    year = _schedule_year(soup) or 2026
    table = _schedule_table(soup)
    if table is None:
        return []
    events: list[dict] = []
    for row in table.find_all("tr"):
        cells = [_cell_text(cell) for cell in row.find_all(["td", "th"])]
        if len(cells) < 2:
            continue
        label = cells[0]
        ug = cells[1] if len(cells) > 1 else ""
        grad = cells[2] if len(cells) > 2 else ""
        lower = label.lower()
        if "application submission" in lower:
            events.extend(_submission_events(ug, "undergraduate", "UG", year, today))
            events.extend(_submission_events(grad, "masters", "Graduate", year, today))
        elif "admission test" in lower:
            events.extend(_ug_test_events(ug, year, today))
            events.extend(_grad_test_events(grad, year, today))
        elif "merit list" in lower:
            events.extend(_single(ug, "merit_list", "UG · Merit list", "undergraduate", year, today))
            events.extend(_single(grad, "merit_list", "Graduate · Merit list", "masters", year, today))
        elif "interview" in lower:
            events.extend(_single(grad, "other", "Graduate · Interviews", "masters", year, today))
        elif "formalit" in lower:
            events.extend(_window_events(ug, "undergraduate", "UG · Admission formalities", year, today))
            events.extend(_window_events(grad, "masters", "Graduate · Admission formalities", year, today))
        elif "commencement" in lower:
            events.extend(_single(ug, "other", "UG · Commencement of classes", "undergraduate", year, today))
            events.extend(_single(grad, "other", "Graduate · Commencement of classes", "masters", year, today))
    return _dedupe(events)


def _schedule_table(soup: BeautifulSoup):
    for table in soup.find_all("table"):
        header = " ".join(_cell_text(cell).lower() for cell in table.find_all(["th", "td"])[:6])
        if "undergraduate" in header and "graduate" in header:
            return table
    return None


def _schedule_year(soup: BeautifulSoup) -> int | None:
    text = soup.get_text(" ", strip=True)
    match = re.search(r"schedule\s+20(\d{2})", text, re.IGNORECASE)
    if match:
        return int(f"20{match.group(1)}")
    return first_year_in_text(text)


def _submission_events(
    cell: str,
    level: str,
    prefix: str,
    year: int,
    today: date | None,
) -> list[dict]:
    start, end = parse_date_range(cell, default_year=year)
    events: list[dict] = []
    if start:
        events.append(_event("registration_open", f"{prefix} · Application submission", start, level, today))
    if end and end != start:
        events.append(
            _event("registration_deadline", f"{prefix} · Application submission", end, level, today)
        )
    return events


def _window_events(
    cell: str,
    level: str,
    title: str,
    year: int,
    today: date | None,
) -> list[dict]:
    start, end = parse_date_range(cell, default_year=year)
    events: list[dict] = []
    if start:
        events.append(_event("other", f"{title} open", start, level, today))
    if end and end != start:
        events.append(_event("other", f"{title} deadline", end, level, today))
    elif start and not end:
        events.append(_event("other", title, start, level, today))
    return events


def _ug_test_events(cell: str, year: int, today: date | None) -> list[dict]:
    start, end = parse_date_range(cell, default_year=year)
    events: list[dict] = []
    if start:
        events.append(_event("entry_test", "UG · Admission test", start, "undergraduate", today))
    if end and end != start:
        events.append(_event("entry_test", "UG · Admission test ends", end, "undergraduate", today))
    return events


def _grad_test_events(cell: str, year: int, today: date | None) -> list[dict]:
    if not cell or cell.strip() in {"-", "–", "—"}:
        return []
    events: list[dict] = []
    if re.search(r"\bHAT\b", cell, re.IGNORECASE):
        events.append(
            _event(
                "other",
                "Graduate · HAT (HEC) alternative",
                None,
                "masters",
                today,
            )
        )
    # "NU Admission Test Jul 4 (Sat) / Jul 11 (Sat)"
    nu_match = re.search(
        r"NU Admission Test\s*(.+)$",
        cell,
        re.IGNORECASE | re.DOTALL,
    )
    blob = nu_match.group(1) if nu_match else cell
    for part in re.split(r"\s*/\s*", blob):
        part = part.strip()
        if not part or re.search(r"\bHAT\b", part, re.IGNORECASE):
            continue
        start, _ = parse_date_range(part, default_year=year)
        iso = start or parse_date_token(part, default_year=year)
        if iso:
            level = "phd" if re.search(r"\bphd\b", cell, re.IGNORECASE) and "hat-subject" in cell.lower() else "masters"
            events.append(_event("entry_test", "Graduate · NU Admission Test", iso, level, today))
    return events


def _single(
    cell: str,
    event_type: str,
    title: str,
    level: str,
    year: int,
    today: date | None,
) -> list[dict]:
    if not cell or cell.strip() in {"-", "–", "—"}:
        return []
    start, _ = parse_date_range(cell, default_year=year)
    iso = start or parse_date_token(cell, default_year=year)
    if not iso:
        return []
    return [_event(event_type, title, iso, level, today)]


def _event(
    event_type: str,
    title: str,
    iso_date: str | None,
    level: str,
    today: date | None,
) -> dict:
    return {
        "event_type": event_type,
        "admission_level": level,
        "campus_city": None,
        "campus_name": None,
        "title": title[:255],
        "date": iso_date,
        "status": status_for_date(iso_date, today=today),
    }


def _cell_text(cell) -> str:
    return re.sub(r"\s+", " ", cell.get_text(" ", strip=True)).replace("\xa0", " ").strip()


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
