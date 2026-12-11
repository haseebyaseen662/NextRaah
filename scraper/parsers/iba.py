"""Parse IBA Fall admission schedule tables — undergraduate columns only."""

from __future__ import annotations

import re
from datetime import date

from bs4 import BeautifulSoup, Tag

from parsers.dates import parse_date_range, parse_date_token, status_for_date

SHARED_STAGES = ("orientation gala", "commencement of classes", "admission package")
SKIP_STAGES = (
    "foundation",
    "summer semester",
    "business orientation",
    "academic immersion",
    "special summer",
)


def parse_html(html: str, *, today: date | None = None) -> list[dict]:
    soup = BeautifulSoup(html, "html.parser")
    events: list[dict] = []
    for round_no, table in _round_tables(soup):
        events.extend(_parse_round_table(table, round_no=round_no, today=today))
    return _dedupe(events)


def _round_tables(soup: BeautifulSoup) -> list[tuple[int, Tag]]:
    found: list[tuple[int, Tag]] = []
    for table in soup.find_all("table"):
        probe = " ".join(
            _cell_text(cell) for cell in table.find_all(["th", "td"])[:12]
        ).lower()
        # Prefer explicit Round-1 / Round-2 markers near the table
        heading = ""
        prev = table.find_previous(["h1", "h2", "h3", "h4", "h5", "strong", "b", "p"])
        if prev is not None:
            heading = _cell_text(prev).lower()
        blob = f"{heading} {probe}"
        if "round-1" in blob or "round 1" in blob:
            found.append((1, table))
        elif "round-2" in blob or "round 2" in blob:
            found.append((2, table))
    return found


def _parse_round_table(table: Tag, *, round_no: int, today: date | None) -> list[dict]:
    rows = _expanded_rows(table)
    if not rows:
        return []
    level_row = _find_row(rows, "level")
    programs_row = _find_row(rows, "programs")
    if level_row is None:
        return []
    ug_indexes = [
        index
        for index, cell in enumerate(level_row)
        if index > 0 and cell.lower().startswith("undergraduate")
    ]
    if not ug_indexes:
        return []
    program_labels = {
        index: _short_program(programs_row[index] if programs_row and index < len(programs_row) else "")
        for index in ug_indexes
    }
    events: list[dict] = []
    for row in rows:
        if not row:
            continue
        stage = row[0]
        stage_l = stage.lower()
        if stage_l in {"level", "rounds", "programs", "stages"} or not stage:
            continue
        if any(skip in stage_l for skip in SKIP_STAGES):
            continue
        mapping = _stage_mapping(stage_l)
        if mapping is None:
            continue
        event_type, title_suffix = mapping
        shared = any(key in stage_l for key in SHARED_STAGES)
        if shared:
            # Spanned / repeated cells — take first parseable UG value once
            for index in ug_indexes:
                cell = row[index] if index < len(row) else ""
                if not cell:
                    # colspan: often only one date cell after the label
                    for candidate in row[1:]:
                        if _usable_cell(candidate):
                            cell = candidate
                            break
                emitted = _cell_events(
                    cell,
                    event_type=event_type,
                    title=f"UG · R{round_no} {title_suffix}",
                    today=today,
                )
                if emitted:
                    events.extend(emitted)
                    break
            continue
        for index in ug_indexes:
            cell = row[index] if index < len(row) else ""
            if not _usable_cell(cell):
                continue
            prog = program_labels.get(index) or "UG"
            events.extend(
                _cell_events(
                    cell,
                    event_type=event_type,
                    title=f"{prog} · R{round_no} {title_suffix}",
                    today=today,
                )
            )
    return events


def _expanded_rows(table: Tag) -> list[list[str]]:
    """Expand colspan so each logical column has a cell value."""
    rows: list[list[str]] = []
    for tr in table.find_all("tr"):
        expanded: list[str] = []
        for cell in tr.find_all(["td", "th"]):
            text = _cell_text(cell)
            span = int(cell.get("colspan") or 1)
            for _ in range(max(span, 1)):
                expanded.append(text)
        if expanded:
            rows.append(expanded)
    return rows


def _find_row(rows: list[list[str]], label: str) -> list[str] | None:
    for row in rows:
        if row and row[0].lower().strip() == label:
            return row
    return None


def _stage_mapping(stage_l: str) -> tuple[str, str] | None:
    if "online forms availability" in stage_l or "forms availability" in stage_l:
        return "registration_open", "forms open"
    if "form submission deadline" in stage_l:
        return "registration_deadline", "form deadline"
    if "admit card" in stage_l:
        return "other", "admit cards"
    if "aptitude test date" in stage_l:
        return "entry_test", "aptitude test"
    if "aptitude test result" in stage_l or stage_l.startswith("announcement of result"):
        return "other", "test result"
    if "interview" in stage_l:
        return "other", "interviews"
    if "final result" in stage_l:
        return "merit_list", "final result"
    if "admission package" in stage_l:
        return "other", "admission package"
    if "orientation gala" in stage_l:
        return "other", "orientation gala"
    if "commencement of class" in stage_l:
        return "other", "commencement of classes"
    return None


def _short_program(raw: str) -> str:
    lower = raw.lower()
    if "bba" in lower or "bsacf" in lower or "bsba" in lower:
        return "BBA/BSACF/BSBA"
    if "bs (cs" in lower or "bs(cs" in lower or "cs / math" in lower:
        return "BS CS/Math"
    if "bseco" in lower or "bsem" in lower or "bseds" in lower or "bsss" in lower:
        return "BSECO/BSEM/BSEDS/BSSS"
    if not raw:
        return "UG"
    return re.sub(r"\s+", " ", raw)[:40]


def _usable_cell(cell: str) -> bool:
    if not cell:
        return False
    lowered = cell.lower().strip()
    if lowered in {"-", "–", "—", "not applicable", "n/a"}:
        return False
    return True


def _cell_events(
    cell: str,
    *,
    event_type: str,
    title: str,
    today: date | None,
) -> list[dict]:
    start, end = parse_date_range(cell)
    iso = start or parse_date_token(cell)
    if not iso:
        return []
    events = [
        {
            "event_type": event_type,
            "admission_level": "undergraduate",
            "campus_city": "Karachi",
            "campus_name": None,
            "title": title[:255],
            "date": iso,
            "status": status_for_date(iso, today=today),
        }
    ]
    # Multi-day interview/admit windows: keep start only (title implies window)
    _ = end
    return events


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
