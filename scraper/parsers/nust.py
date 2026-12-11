"""Parse NUST undergraduate Dates to Remember tables without an LLM."""

from __future__ import annotations

import re
from datetime import date

from bs4 import BeautifulSoup

from parsers.dates import parse_date_range, parse_date_token, status_for_date

CENTRE_CITIES = {
    "isb": "Islamabad",
    "qta": "Quetta",
    "kci": "Karachi",
    "glt": "Gilgit",
}
SERIES_RE = re.compile(r"series\s*[–—-]?\s*(\d+)", re.IGNORECASE)


def parse_html(html: str, *, today: date | None = None) -> list[dict]:
    soup = BeautifulSoup(html, "html.parser")
    events: list[dict] = []
    events.extend(_parse_net_tables(soup, today=today))
    events.extend(_parse_act_sat_tables(soup, today=today))
    events.extend(_parse_commencement_tables(soup, today=today))
    events.extend(_parse_selection(soup, today=today))
    return _dedupe(events)


def _parse_net_tables(soup: BeautifulSoup, *, today: date | None) -> list[dict]:
    events: list[dict] = []
    for table in soup.find_all("table"):
        headers = [_cell_text(cell).lower() for cell in table.find_all("th")]
        if not headers:
            first = table.find("tr")
            if first:
                headers = [_cell_text(cell).lower() for cell in first.find_all(["th", "td"])]
        joined = " ".join(headers)
        if "cbnet" not in joined and "pbnet" not in joined:
            continue
        if "online registration" not in joined and "registration" not in joined:
            continue
        rows = table.find_all("tr")
        start = 1 if table.find("th") else 1
        for row in rows[start:]:
            cells = [_cell_text(cell) for cell in row.find_all(["td", "th"])]
            if len(cells) < 3:
                continue
            series = _series_label(cells[0])
            if series is None:
                continue
            reg_start, reg_end = parse_date_range(cells[1])
            if reg_start:
                events.append(
                    _event(
                        "registration_open",
                        f"NET {series} registration",
                        reg_start,
                        today=today,
                    )
                )
            if reg_end and reg_end != reg_start:
                events.append(
                    _event(
                        "registration_deadline",
                        f"NET {series} registration",
                        reg_end,
                        today=today,
                    )
                )
            elif reg_end is None and reg_start and "onwards" not in cells[1].lower():
                # Single-sided or vague registration still emits open when we have a start.
                pass
            cbnet_cell = cells[2] if len(cells) > 2 else ""
            pbnet_cell = cells[3] if len(cells) > 3 else ""
            centre_cell = cells[4] if len(cells) > 4 else ""
            events.extend(
                _test_events_from_cell(
                    f"NET {series} CBNET",
                    cbnet_cell,
                    centre_cell,
                    today=today,
                )
            )
            events.extend(
                _test_events_from_cell(
                    f"NET {series} PBNET",
                    pbnet_cell,
                    centre_cell,
                    today=today,
                )
            )
    return events


def _parse_act_sat_tables(soup: BeautifulSoup, *, today: date | None) -> list[dict]:
    events: list[dict] = []
    for heading in soup.find_all(["h1", "h2", "h3", "h4", "h5", "h6", "strong", "b", "p"]):
        title = _cell_text(heading)
        if "ACT" not in title.upper() or "SAT" not in title.upper():
            continue
        table = heading.find_next("table")
        if table is None:
            continue
        for row in table.find_all("tr"):
            cells = [_cell_text(cell) for cell in row.find_all(["td", "th"])]
            if len(cells) < 2:
                continue
            if "online registration" in cells[0].lower() or (
                parse_date_range(cells[0])[0] and "last date" in " ".join(cells).lower()
            ):
                # Header row or data row with registration + last date columns
                pass
            # Data row: registration range | last date for scores
            if re.search(r"\d", cells[0]) and (
                "registration" not in cells[0].lower() or parse_date_range(cells[0])[0]
            ):
                # Prefer rows where first cell looks like a date range
                if _looks_like_date_cell(cells[0]):
                    reg_start, reg_end = parse_date_range(cells[0])
                    if reg_start:
                        events.append(
                            _event(
                                "registration_open",
                                "ACT / SAT basis registration",
                                reg_start,
                                today=today,
                            )
                        )
                    if reg_end and reg_end != reg_start:
                        events.append(
                            _event(
                                "registration_deadline",
                                "ACT / SAT basis registration",
                                reg_end,
                                today=today,
                            )
                        )
                    score_date = parse_date_token(cells[1]) or parse_date_range(cells[1])[0]
                    if score_date:
                        events.append(
                            _event(
                                "other",
                                "ACT / SAT scores deadline",
                                score_date,
                                today=today,
                            )
                        )
        break
    # Fallback: any two-column table near ACT/SAT with date-like cells
    if not events:
        for table in soup.find_all("table"):
            headers = " ".join(_cell_text(cell).lower() for cell in table.find_all("th"))
            if "act" not in headers and "sat" not in headers and "score" not in headers:
                body = " ".join(_cell_text(cell).lower() for cell in table.find_all("td")[:4])
                if "act" not in body and "sat" not in body:
                    # Check preceding heading text via previous siblings is hard; use header keywords
                    if "last date" not in headers and "online registration" not in headers:
                        continue
            for row in table.find_all("tr"):
                cells = [_cell_text(cell) for cell in row.find_all("td")]
                if len(cells) < 2 or not _looks_like_date_cell(cells[0]):
                    continue
                reg_start, reg_end = parse_date_range(cells[0])
                if reg_start:
                    events.append(
                        _event(
                            "registration_open",
                            "ACT / SAT basis registration",
                            reg_start,
                            today=today,
                        )
                    )
                if reg_end and reg_end != reg_start:
                    events.append(
                        _event(
                            "registration_deadline",
                            "ACT / SAT basis registration",
                            reg_end,
                            today=today,
                        )
                    )
                score_date = parse_date_token(cells[1]) or parse_date_range(cells[1])[0]
                if score_date:
                    events.append(
                        _event(
                            "other",
                            "ACT / SAT scores deadline",
                            score_date,
                            today=today,
                        )
                    )
            if events:
                break
    return events


def _parse_commencement_tables(soup: BeautifulSoup, *, today: date | None) -> list[dict]:
    events: list[dict] = []
    for heading in soup.find_all(["h1", "h2", "h3", "h4", "h5", "h6"]):
        heading_text = _cell_text(heading)
        if "commencement" not in heading_text.lower():
            continue
        # Collect tables until the next major heading of another top section
        for sibling in heading.find_all_next(["table", "h1", "h2", "h3", "h4", "h5"]):
            if sibling.name in {"h1", "h2", "h3", "h4", "h5"}:
                sib_text = _cell_text(sibling).lower()
                if "commencement" in sib_text:
                    continue
                if sibling.name in {"h1", "h2", "h3"} and "programme" not in sib_text:
                    # Stop at unrelated major sections (e.g. Submission of ACT)
                    if any(
                        key in sib_text
                        for key in ("submission", "selection", "schedule of", "act / sat")
                    ):
                        break
                    if sibling.name in {"h1", "h2"}:
                        break
                continue
            for row in sibling.find_all("tr"):
                cells = [_cell_text(cell) for cell in row.find_all(["td", "th"])]
                if len(cells) < 2:
                    continue
                label, when = cells[0], cells[1]
                if not label or not _looks_like_date_cell(when):
                    continue
                if label.lower() in {"scee, smme", "online registration"}:
                    pass
                start, _ = parse_date_range(when)
                iso = start or parse_date_token(when)
                if not iso:
                    continue
                schools = label.strip()
                title = f"Classes commence · {schools}" if schools else "Classes commence"
                events.append(_event("other", title[:255], iso, today=today))
    return events


def _parse_selection(soup: BeautifulSoup, *, today: date | None) -> list[dict]:
    text = soup.get_text(" ", strip=True)
    match = re.search(
        r"Selection of candidates.*?start(?:ing)?\s+in\s+"
        r"((?:January|February|March|April|May|June|July|August|September|October|November|December)"
        r"\s+\d{4})",
        text,
        re.IGNORECASE | re.DOTALL,
    )
    if not match:
        return []
    iso = parse_date_token(match.group(1))
    if not iso:
        return []
    return [
        _event(
            "other",
            "UG selection of candidates starts",
            iso,
            today=today,
        )
    ]


def _test_events_from_cell(
    title: str,
    cell: str,
    centre_cell: str,
    *,
    today: date | None,
) -> list[dict]:
    if not cell or cell.strip() in {"-", "–", "—"}:
        return []
    cities = _cities_from_text(f"{cell} {centre_cell}")
    # Series-2 style cells pack multiple centre windows:
    # "23 Jan 2027 onwards (Isb) 20 – 22 Mar 2027 (Qta)".
    # Do not split plain ranges like "17 Nov – 1 Dec 2026" on the end date.
    if re.search(r"\)\s+\d", cell):
        fragments = [fragment.strip() for fragment in re.split(r"\)\s+(?=\d)", cell) if fragment.strip()]
        fragments = [
            fragment if fragment.endswith(")") else f"{fragment})"
            for fragment in fragments
        ]
    else:
        fragments = [cell]
    events: list[dict] = []
    for fragment in fragments:
        start, _end = parse_date_range(fragment)
        if not start:
            start = parse_date_token(fragment)
        if not start:
            continue
        frag_cities = _cities_from_text(fragment) or cities or [None]
        # One city window in the fragment → prefer that city only.
        if _cities_from_text(fragment):
            frag_cities = _cities_from_text(fragment)
        for city in frag_cities:
            events.append(
                _event(
                    "entry_test",
                    title,
                    start,
                    campus_city=city,
                    today=today,
                )
            )
    return events


def _cities_from_text(text: str) -> list[str]:
    found: list[str] = []
    for code, city in CENTRE_CITIES.items():
        if re.search(rf"\b{code}\b", text, re.IGNORECASE):
            if city not in found:
                found.append(city)
    return found


def _series_label(raw: str) -> str | None:
    match = SERIES_RE.search(raw)
    if not match:
        return None
    return f"Series {match.group(1)}"


def _looks_like_date_cell(text: str) -> bool:
    return bool(
        re.search(
            r"\d{4}|(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec|"
            r"January|February|March|April|May|June|July|August|September|October|November|December)",
            text,
            re.IGNORECASE,
        )
    )


def _cell_text(cell) -> str:
    return re.sub(r"\s+", " ", cell.get_text(" ", strip=True)).replace("\xa0", " ").strip()


def _event(
    event_type: str,
    title: str,
    iso_date: str | None,
    *,
    campus_city: str | None = None,
    today: date | None = None,
) -> dict:
    return {
        "event_type": event_type,
        "admission_level": "undergraduate",
        "campus_city": campus_city,
        "campus_name": None,
        "title": title[:255],
        "date": iso_date,
        "status": status_for_date(iso_date, today=today),
    }


def _dedupe(events: list[dict]) -> list[dict]:
    seen: set[tuple] = set()
    unique: list[dict] = []
    for event in events:
        key = (
            event["event_type"],
            event.get("admission_level"),
            event.get("campus_city"),
            event.get("campus_name"),
            event["title"].strip().lower(),
            event.get("date"),
            event["status"],
        )
        if key in seen:
            continue
        seen.add(key)
        unique.append(event)
    return unique
