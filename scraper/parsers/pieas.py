"""Parse PIEAS BS (undergraduate) admission schedule — skip MS / MPhil / PhD."""

from __future__ import annotations

import re
from datetime import date

from bs4 import BeautifulSoup, Tag

from parsers.dates import FULL_DATE, parse_date_range, parse_date_token, status_for_date

CAMPUS_CITY = "Islamabad"


def parse_html(html: str, *, today: date | None = None) -> list[dict]:
    soup = BeautifulSoup(html, "html.parser")
    table = _bs_schedule_table(soup)
    if table is None:
        return []
    events: list[dict] = []
    for row in table.find_all("tr"):
        cells = row.find_all(["td", "th"])
        if len(cells) < 2:
            continue
        label = _cell_text(cells[0])
        value = _cell_value_text(cells[1])
        if not label or not value:
            continue
        mapping = _label_mapping(label)
        if mapping is None:
            continue
        event_type, title = mapping
        iso = _parse_iso(value)
        if not iso:
            continue
        events.append(_event(event_type, f"BS · {title}", iso, today))
    return _dedupe(events)


def _bs_schedule_table(soup: BeautifulSoup) -> Tag | None:
    for heading in soup.find_all(["h1", "h2", "h3", "h4", "h5"]):
        text = _cell_text(heading).lower()
        if _is_graduate_heading(text):
            continue
        if "bs admissions" in text or (
            text.startswith("bs ") and "admission" in text
        ):
            table = heading.find_next("table")
            if table is not None:
                return table
    # Fallback: first table whose rows look like the BS undergraduate schedule
    for table in soup.find_all("table"):
        prev = table.find_previous(["h1", "h2", "h3", "h4", "h5"])
        if prev is not None and _is_graduate_heading(_cell_text(prev).lower()):
            continue
        probe = " ".join(
            _cell_text(cell) for cell in table.find_all(["td", "th"])[:16]
        ).lower()
        if "first written test" in probe and "undergraduate" in probe:
            return table
    return None


def _is_graduate_heading(text: str) -> bool:
    return (
        "ms admissions" in text
        or "mphil" in text
        or ("phd" in text and "bs" not in text)
        or "kinpoe" in text
        or "nibge" in text
    )


def _label_mapping(label: str) -> tuple[str, str] | None:
    lower = label.lower()
    if "late fee" in lower:
        return "other", label
    if "portal opens for second" in lower or (
        "second" in lower and "portal opens" in lower
    ):
        return "registration_open", label
    if "application portal opens" in lower:
        return "registration_open", label
    if "last date" in lower and "second" in lower:
        return "registration_deadline", label
    if "last date" in lower and "first" in lower:
        return "registration_deadline", label
    if "last date to apply" in lower:
        return "registration_deadline", label
    if "first written test" in lower and "result" not in lower:
        return "entry_test", label
    if "second written test" in lower:
        return "entry_test", label
    if "merit list" in lower:
        return "merit_list", label
    if "joining" in lower:
        return "other", label
    if any(
        key in lower
        for key in (
            "advertisement",
            "admit slip",
            "test result",
            "merit number",
            "preferen",
        )
    ):
        return "other", label
    return None


def _parse_iso(value: str) -> str | None:
    """Prefer the last calendar date when a cell contains a reschedule note."""
    found: list[str] = []
    for match in FULL_DATE.finditer(value):
        iso = parse_date_token(match.group(1))
        if iso and iso not in found:
            found.append(iso)
    if len(found) >= 2:
        return found[-1]
    start, _end = parse_date_range(value)
    return start or parse_date_token(value) or (found[0] if found else None)


def _cell_value_text(cell: Tag) -> str:
    """Drop struck-through revisions so only the current date text remains."""
    clone = BeautifulSoup(str(cell), "html.parser")
    root = clone.find(["td", "th"]) or clone
    for tag in root.find_all(["del", "s", "strike"]):
        tag.decompose()
    text = _cell_text(root)
    # Markdown-style strikethrough if HTML still contains ~~...~~
    text = re.sub(r"~[^~]+~", " ", text)
    return re.sub(r"\s+", " ", text).strip()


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
