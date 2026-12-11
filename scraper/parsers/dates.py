"""Shared date parsing for university schedule parsers (no LLM)."""

from __future__ import annotations

import re
from datetime import date, datetime

MONTH_ONLY = re.compile(
    r"^(January|February|March|April|May|June|July|August|September|October|November|December)"
    r"\s*,?\s*(\d{4})$",
    re.IGNORECASE,
)
MONTH_ABBREV_ONLY = re.compile(
    r"^(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?\s*,?\s*(\d{4})$",
    re.IGNORECASE,
)
# "4 Oct – 19 Nov 2026" / "17 Nov - 1 Dec 2026" / "Apr – May 2027"
RANGE_SPLIT = re.compile(r"\s*[–—-]\s*")
ONWARDS = re.compile(r"\bonwards\b", re.IGNORECASE)
WEEKDAY_FULL = re.compile(
    r"(?:Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday),?\s+",
    re.IGNORECASE,
)
# FAST/IBA: "May 20 (Wed)", "Jul 4 (Sat)", "July 1st and 2nd, 2026"
WEEKDAY_PAREN = re.compile(
    r"\s*\(\s*(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)\s*\)",
    re.IGNORECASE,
)
ORDINAL_DAY = re.compile(r"\b(\d{1,2})(?:st|nd|rd|th)\b", re.IGNORECASE)
AND_DAY_JOIN = re.compile(
    r"\b(\d{1,2})\s+and\s+(\d{1,2})\b",
    re.IGNORECASE,
)
TIME_TAIL = re.compile(
    r"\s+\d{1,2}:\d{2}\s*(?:AM|PM)?\s*(?:\(\s*PKT\s*\))?\s*$",
    re.IGNORECASE,
)
# e.g. "06 August 2026 (4:00 PM)" / "13 September 2026 10:00 AM*"
PAREN_TIME = re.compile(
    r"\s*\(\s*\d{1,2}:\d{2}\s*(?:AM|PM)?\s*\)\s*",
    re.IGNORECASE,
)
MILITARY_TIME_TAIL = re.compile(
    r"\s+by\s+\d{3,4}\s*hours?\s*$",
    re.IGNORECASE,
)
FULL_DATE = re.compile(
    r"\b("
    r"(?:January|February|March|April|May|June|July|August|September|October|November|December)"
    r"\s+\d{1,2},?\s+\d{4}"
    r"|\d{1,2}\s+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?\s+\d{4}"
    r"|(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?\s+\d{1,2},?\s+\d{4}"
    r")\b",
    re.IGNORECASE,
)
DATE_FORMATS = (
    "%d %b %Y",
    "%d %B %Y",
    "%b %d, %Y",
    "%B %d, %Y",
    "%b %d %Y",
    "%B %d %Y",
    "%d-%b-%Y",
    "%d-%B-%Y",
)


def parse_date_token(text: str, *, default_year: int | None = None) -> str | None:
    """Return YYYY-MM-DD for a single calendar date token, or None."""
    text = _strip_noise(text)
    if not text:
        return None
    lowered = text.lower()
    if lowered in {"tba", "tbd", "n/a", "na", "to be announced", "not announced", "-", "–", "—"}:
        return None
    iso = re.match(r"\d{4}-\d{2}-\d{2}", text)
    if iso:
        token = iso.group(0)
        try:
            datetime.strptime(token, "%Y-%m-%d")
        except ValueError:
            return None
        return token
    if default_year is not None and not re.search(r"\d{4}", text):
        text = f"{text} {default_year}"
    month_only = MONTH_ONLY.match(text) or MONTH_ABBREV_ONLY.match(text)
    if month_only:
        try:
            return datetime.strptime(f"1 {month_only.group(1)} {month_only.group(2)}", "%d %B %Y").strftime(
                "%Y-%m-%d"
            )
        except ValueError:
            try:
                return datetime.strptime(
                    f"1 {month_only.group(1)} {month_only.group(2)}", "%d %b %Y"
                ).strftime("%Y-%m-%d")
            except ValueError:
                return None
    for fmt in DATE_FORMATS:
        try:
            return datetime.strptime(text, fmt).strftime("%Y-%m-%d")
        except ValueError:
            continue
    match = FULL_DATE.search(text)
    if match:
        return parse_date_token(match.group(1), default_year=default_year)
    return None


def parse_date_range(
    text: str,
    *,
    default_year: int | None = None,
) -> tuple[str | None, str | None]:
    """Parse a cell that may be a single date, a range, or 'X onwards'."""
    cleaned = _strip_noise(_normalize_cell(text))
    if not cleaned or cleaned in {"-", "–", "—"}:
        return None, None
    # "July 02 and 03, 2026" / "August 22 & 23, 2026" → treat as a two-day range
    and_join = AND_DAY_JOIN.search(cleaned) or re.search(
        r"\b(\d{1,2})\s*&\s*(\d{1,2})\b",
        cleaned,
    )
    if and_join and re.search(r"\d{4}", cleaned):
        month_match = re.search(
            r"(January|February|March|April|May|June|July|August|September|October|November|December|"
            r"Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*",
            cleaned,
            re.IGNORECASE,
        )
        year_match = re.search(r"(\d{4})", cleaned)
        if month_match and year_match:
            month = month_match.group(0)
            year = year_match.group(1)
            start = parse_date_token(f"{and_join.group(1)} {month} {year}")
            end = parse_date_token(f"{and_join.group(2)} {month} {year}")
            return start, end
    onwards = bool(ONWARDS.search(cleaned))
    cleaned = ONWARDS.sub("", cleaned).strip()
    # Slash-separated alternate dates: "Jul 4 (Sat) / Jul 11 (Sat)" — caller may split;
    # here take first segment only when both sides look like full dates with /
    if " / " in cleaned and RANGE_SPLIT.search(cleaned) is None:
        first = cleaned.split(" / ", 1)[0].strip()
        start = parse_date_token(first, default_year=default_year)
        return start, start if start and not onwards else (start, None)
    parts = RANGE_SPLIT.split(cleaned, maxsplit=1)
    if len(parts) == 1:
        start = parse_date_token(parts[0], default_year=default_year)
        return start, None if onwards else start
    left, right = parts[0].strip(), parts[1].strip()
    year = None
    year_match = re.search(r"(\d{4})", right) or re.search(r"(\d{4})", left)
    if year_match:
        year = int(year_match.group(1))
    elif default_year is not None:
        year = default_year
    if year is not None and not re.search(r"\d{4}", left):
        left = f"{left} {year}"
    if year is not None and not re.search(r"\d{4}", right):
        right = f"{right} {year}"
    start = parse_date_token(left, default_year=default_year)
    end = parse_date_token(right, default_year=default_year)
    if onwards:
        return start, None
    return start, end


def _strip_noise(text: str) -> str:
    text = WEEKDAY_FULL.sub("", text.strip())
    text = WEEKDAY_PAREN.sub("", text)
    text = ORDINAL_DAY.sub(r"\1", text)
    text = PAREN_TIME.sub(" ", text)
    text = MILITARY_TIME_TAIL.sub("", text)
    text = TIME_TAIL.sub("", text).strip().rstrip(".")
    text = re.sub(r"[*]+", "", text)
    return _normalize_cell(text)


def status_for_date(iso_date: str | None, today: date | None = None) -> str:
    if iso_date is None:
        return "upcoming"
    day = today or date.today()
    try:
        event_day = datetime.strptime(iso_date, "%Y-%m-%d").date()
    except ValueError:
        return "upcoming"
    if event_day < day:
        return "closed"
    return "upcoming"


def first_year_in_text(text: str) -> int | None:
    match = re.search(r"\b(20\d{2})\b", text)
    return int(match.group(1)) if match else None


def _normalize_cell(text: str) -> str:
    text = text.replace("\xa0", " ")
    text = re.sub(r"\s+", " ", text).strip()
    return text
