"""Parse LUMS Critical Dates programme blocks without an LLM."""

from __future__ import annotations

import re
from datetime import date

from bs4 import BeautifulSoup, NavigableString, Tag

from parsers.dates import first_year_in_text, parse_date_range, parse_date_token, status_for_date

MIN_CYCLE_YEAR = 2026

HEADING_LEVEL = {
    "undergraduate": "undergraduate",
    "mba": "masters",
    "executive mba": "masters",
    "ms ": "masters",
    "mphil": "masters",
    "ll.m": "masters",
    "llm": "masters",
    "phd": "phd",
}

PROGRAMME_SHORT = {
    "undergraduate programmes": "UG",
    "mba": "MBA",
    "executive mba": "Executive MBA",
    "ms economics": "MS Economics",
    "ll.m": "LL.M",
}

LINE_DATE = re.compile(
    r"(?P<label>.+?)\s+"
    r"(?:"
    r"(?:Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday),?\s+"
    r")?"
    r"(?P<date>"
    r"(?:January|February|March|April|May|June|July|August|September|October|November|December)"
    r"\s+\d{1,2},?\s+\d{4}"
    r"(?:\s*[–—-]\s*"
    r"(?:Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday),?\s+"
    r"(?:January|February|March|April|May|June|July|August|September|October|November|December)"
    r"\s+\d{1,2},?\s+\d{4})?"
    r")"
    r"(?:\s+\d{1,2}:\d{2}\s*(?:AM|PM)?(?:\s*\(\s*PKT\s*\))?)?"
    r"\s*$",
    re.IGNORECASE,
)


def parse_html(html: str, *, today: date | None = None) -> list[dict]:
    soup = BeautifulSoup(html, "html.parser")
    events: list[dict] = []
    for heading in soup.find_all(["h2", "h3", "h4"]):
        heading_text = _norm(heading.get_text(" ", strip=True))
        if not _is_programme_heading(heading_text):
            continue
        if _is_stale_heading(heading_text):
            continue
        level = _admission_level(heading_text)
        short = _programme_short(heading_text)
        for line in _lines_after_heading(heading):
            event = _line_to_event(line, level=level, programme=short, today=today)
            if event:
                events.append(event)
    if not events:
        events.extend(_parse_markdownish_text(soup.get_text("\n", strip=True), today=today))
    return _dedupe(events)


def parse_text(text: str, *, today: date | None = None) -> list[dict]:
    """Parse Decodo-style Markdown / plain text with ### programme headings."""
    return _dedupe(_parse_markdownish_text(text, today=today))


def _parse_markdownish_text(text: str, *, today: date | None) -> list[dict]:
    events: list[dict] = []
    # Prefer ### sections; ignore the noisy calendar dump before the first one.
    parts = re.split(r"(?m)^###\s+", text)
    if len(parts) <= 1:
        return events
    for block in parts[1:]:
        lines = [line.strip() for line in block.splitlines() if line.strip()]
        if not lines:
            continue
        heading = _norm(lines[0])
        if not _is_programme_heading(heading) or _is_stale_heading(heading):
            continue
        level = _admission_level(heading)
        short = _programme_short(heading)
        for line in lines[1:]:
            if line.startswith("#"):
                break
            event = _line_to_event(line, level=level, programme=short, today=today)
            if event:
                events.append(event)
    return events


def _lines_after_heading(heading: Tag) -> list[str]:
    lines: list[str] = []
    for sibling in heading.next_siblings:
        if isinstance(sibling, NavigableString):
            text = _norm(str(sibling))
            if text:
                lines.append(text)
            continue
        if not isinstance(sibling, Tag):
            continue
        if sibling.name in {"h2", "h3", "h4"}:
            break
        if sibling.name in {"script", "style", "nav", "footer"}:
            continue
        # Each row/paragraph is one deadline line when possible
        if sibling.name in {"tr", "li", "p", "div"}:
            text = _norm(sibling.get_text(" ", strip=True))
            if text:
                lines.append(text)
            continue
        for child in sibling.find_all(["tr", "li", "p"], recursive=True):
            text = _norm(child.get_text(" ", strip=True))
            if text:
                lines.append(text)
    return lines


def _line_to_event(
    line: str,
    *,
    level: str | None,
    programme: str,
    today: date | None,
) -> dict | None:
    line = _norm(line)
    if not line or len(line) < 8:
        return None
    match = LINE_DATE.match(line)
    if match:
        label = _norm(match.group("label"))
        date_blob = match.group("date")
    else:
        # Fallback: split label from the first weekday/month date occurrence
        date_match = re.search(
            r"(?:Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday),?\s+"
            r"((?:January|February|March|April|May|June|July|August|September|October|November|December)"
            r"\s+\d{1,2},?\s+\d{4}"
            r"(?:\s*[–—-]\s*(?:Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday),?\s+"
            r"(?:January|February|March|April|May|June|July|August|September|October|November|December)"
            r"\s+\d{1,2},?\s+\d{4})?)",
            line,
            re.IGNORECASE,
        )
        if not date_match:
            return None
        label = _norm(line[: date_match.start()])
        date_blob = date_match.group(1)
    if not label:
        return None
    start, end = parse_date_range(date_blob)
    iso = start or parse_date_token(date_blob)
    if not iso:
        return None
    event_type, title = _classify(label, programme)
    if end and end != start and event_type == "merit_list":
        # Keep start as the decision window opening; mention end in title.
        title = f"{title} (through {end})"
    return {
        "event_type": event_type,
        "admission_level": level,
        "campus_city": "Lahore",
        "campus_name": "DHA Campus",
        "title": title[:255],
        "date": iso,
        "status": status_for_date(iso, today=today),
    }


def _classify(label: str, programme: str) -> tuple[str, str]:
    lower = label.lower()
    prefix = f"{programme} · " if programme else ""
    if "activation" in lower and "application" in lower:
        return "registration_open", f"{prefix}Online application opens".strip(" ·")
    if "online application deadline" in lower or (
        "application deadline" in lower and "financial" not in lower
    ):
        # UG line uses "UG Online Application Deadline"
        title = "Online Application Deadline" if "ug " in lower or lower.startswith("ug") else label
        if lower.startswith("ug "):
            title = "Online Application Deadline"
        return "registration_deadline", f"{prefix}{title}".strip()
    if "lcat" in lower or "lums common admission test" in lower:
        return "entry_test", f"{prefix}LCAT".strip(" ·")
    if "lgat" in lower or "lums graduate admission test" in lower:
        title = "LGAT"
        if "sbasse subject" in lower:
            title = "LGAT and SBASSE Subject Test"
        return "entry_test", f"{prefix}{title}".strip(" ·")
    if "sbasse subject test" in lower:
        return "entry_test", f"{prefix}SBASSE Subject Test".strip(" ·")
    if "admission decision" in lower:
        return "merit_list", f"{prefix}Admission Decisions".strip(" ·")
    if "commencement of class" in lower:
        return "other", f"{prefix}Commencement of Classes".strip(" ·")
    if "completion of admission" in lower:
        return "other", f"{prefix}Completion of Admission Process".strip(" ·")
    if "financial aid" in lower:
        return "other", f"{prefix}Financial Aid Application deadline".strip(" ·")
    if "supporting document" in lower or "fee payment" in lower or "application fee" in lower:
        return "other", f"{prefix}Supporting documents / fee deadline".strip(" ·")
    if re.search(r"\b(sat|act|gmat|gre|hat)\b", lower):
        return "other", f"{prefix}{label}".strip(" ·")[:255]
    return "other", f"{prefix}{label}".strip(" ·")[:255]


def _is_programme_heading(text: str) -> bool:
    lower = text.lower()
    if lower.startswith("critical dates") or lower.startswith("admission calendar"):
        return False
    keys = (
        "undergraduate",
        "mba",
        "ms ",
        "ms(",
        "mphil",
        "phd",
        "ll.m",
        "llm",
    )
    return any(key in lower for key in keys)


def _is_stale_heading(text: str) -> bool:
    year = first_year_in_text(text)
    if year is not None and year < MIN_CYCLE_YEAR:
        return True
    return "spring 2022" in text.lower()


def _admission_level(heading: str) -> str | None:
    lower = heading.lower()
    if "undergraduate" in lower:
        return "undergraduate"
    if lower.startswith("phd") or " phd" in lower:
        return "phd"
    for key, level in HEADING_LEVEL.items():
        if key in lower:
            return level
    return "masters"


def _programme_short(heading: str) -> str:
    lower = heading.lower()
    for key, short in PROGRAMME_SHORT.items():
        if lower.startswith(key) or key in lower:
            return short
    if "undergraduate" in lower:
        return "UG"
    if lower.startswith("phd"):
        return "PhD"
    if lower.startswith("ms"):
        # Truncate long MS lists
        return "MS"
    if "mphil" in lower:
        return "MPhil"
    return heading.split("(")[0].strip()[:40]


def _norm(text: str) -> str:
    return re.sub(r"\s+", " ", text.replace("\xa0", " ")).strip()


def _dedupe(events: list[dict]) -> list[dict]:
    seen: set[tuple] = set()
    unique: list[dict] = []
    for event in events:
        key = (
            event["event_type"],
            event.get("admission_level"),
            event.get("campus_city"),
            event["title"].strip().lower(),
            event.get("date"),
        )
        if key in seen:
            continue
        seen.add(key)
        unique.append(event)
    return unique
