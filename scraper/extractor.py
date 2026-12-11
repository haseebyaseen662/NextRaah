"""Pull admission targets, extract events with Groq, and post them to the API."""

from __future__ import annotations

import json
import os
import re
import time
from datetime import UTC, datetime
from typing import Callable

import httpx
from dotenv import load_dotenv
from openai import APIConnectionError, APIStatusError, OpenAI, RateLimitError

from fetch_router import fetch_page
from fetcher import combined_hash, crawl, is_challenge_page
from parsers import REGISTRY, parse_for_slug
from runlog import log

# SHA-256 of "" — written when a timed-out UET run "succeeded" with empty pages.
EMPTY_CONTENT_HASH = "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855"
MIN_USABLE_TEXT = 40

GROQ_BASE_URL = "https://api.groq.com/openai/v1"

# Pages are sent to Groq in chunks so long schedule pages are never cut off.
CHUNK_SIZE = 6000
CHUNK_OVERLAP = 500
EVENT_SCHEMA = {
    "type": "json_schema",
    "json_schema": {
        "name": "admission_events",
        "strict": True,
        "schema": {
            "type": "object",
            "additionalProperties": False,
            "properties": {
                "events": {
                    "type": "array",
                    "items": {
                        "type": "object",
                        "additionalProperties": False,
                        "properties": {
                            "event_type": {
                                "type": "string",
                                "enum": [
                                    "registration_open",
                                    "registration_deadline",
                                    "entry_test",
                                    "merit_list",
                                    "other",
                                ],
                            },
                            "admission_level": {
                                "type": ["string", "null"],
                                "enum": [
                                    "undergraduate",
                                    "masters",
                                    "phd",
                                    "other",
                                    None,
                                ],
                            },
                            "campus_city": {"type": ["string", "null"]},
                            "campus_name": {"type": ["string", "null"]},
                            "title": {"type": "string"},
                            "date": {"type": ["string", "null"]},
                            "status": {
                                "type": "string",
                                "enum": ["open", "upcoming", "closed", "live"],
                            },
                        },
                        "required": [
                            "event_type",
                            "admission_level",
                            "campus_city",
                            "campus_name",
                            "title",
                            "date",
                            "status",
                        ],
                    },
                }
            },
            "required": ["events"],
        },
    },
}

SYSTEM_PROMPT = (
    "Extract Pakistani university admission events from the page or PDF text. "
    'Return a single json object of the form {"events": [...]}; never markdown. '
    "Dates must be YYYY-MM-DD or null. Do not invent events that are not in the text. "
    "Prefer concrete admission milestones (registration open/deadline, entry test, "
    "merit list, fee challan deadline, class commencement) over page publication dates. "
    "Titles must identify the specific test or deadline (e.g. 'LCAT', 'NET Series 1', "
    "'GMAT/GRE/HAT-II deadline', 'ECAT') — never a bare 'Entry test' or 'Registration'. "
    "Do not put campus or city words in the title; put them in campus_city / campus_name. "
    "Set campus_city and campus_name when the source names a campus or city; otherwise null. "
    "Never use 'All campuses' as campus_name. "
    "Set admission_level from the source: undergraduate (BS/BSc/BA/undergrad/NET/ECAT/LCAT), "
    "masters (MS/MSc/MA/MBA/MPhil/GMAT/GRE/HAT), phd (PhD/doctoral), "
    "other (diploma/certificate), or null only when the source truly does not specify. "
    "For entry tests and registration events, prefer separate events when undergrad and "
    "masters dates differ. "
    "When a date is written in prose such as 'Classes will commence from 14 December 2026' "
    "or 'Last Date: 21 December 2026', convert that date to YYYY-MM-DD. "
    "If several distinct milestones appear, emit one event per milestone. "
    "If only 'TBA' / 'to be announced' is present, set date to null."
)
EVENT_TYPES = frozenset({"registration_open", "registration_deadline", "entry_test", "merit_list", "other"})
ADMISSION_LEVELS = frozenset({"undergraduate", "masters", "phd", "other"})
EVENT_STATUSES = frozenset({"open", "upcoming", "closed", "live"})
DATE_FORMATS = (
    "%d %b %Y", "%d %B %Y", "%b %d, %Y", "%B %d, %Y", "%b %d %Y", "%B %d %Y",
    "%d-%b-%Y", "%d-%B-%Y", "%d/%m/%Y", "%d-%m-%Y", "%Y/%m/%d",
    "%d/%m/%y", "%d-%m-%y",
)
# Pull a date out of surrounding prose when Groq returns a sentence instead of ISO.
DATE_IN_TEXT = re.compile(
    r"\b("
    r"\d{4}-\d{2}-\d{2}"
    r"|\d{1,2}\s+(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?\s+\d{4}"
    r"|(?:January|February|March|April|May|June|July|August|September|October|November|December)"
    r"\s+\d{1,2},?\s+\d{4}"
    r"|\d{1,2}[-/]\d{1,2}[-/]\d{2,4}"
    r")\b",
    re.IGNORECASE,
)
RETRY_LIMIT = 6
# Groq TPM messages ask to retry in seconds ("7.2225s"); TPD (daily quota)
# messages ask for minutes or hours ("15m47.376s"). Waiting out a daily quota
# would stall the run for 15+ min per university, so anything beyond this
# budget fails fast with an actionable message instead.
MAX_RATE_LIMIT_WAIT = 120.0
DEFAULT_GROQ_MODEL = "llama-3.3-70b-versatile"
DEFAULT_GROQ_MODELS = (
    "llama-3.3-70b-versatile,openai/gpt-oss-20b"
)
_RETRY_WAIT_RE = re.compile(
    r"try again in (?:(\d+)\s*h)?\s*(?:(\d+)\s*m)?\s*(?:(\d+(?:\.\d+)?)\s*s)?",
    re.IGNORECASE,
)


class GroqDailyQuotaDeferred(Exception):
    """TPD exhausted — Laravel should release the job until retry_after."""

    def __init__(self, retry_after: float, detail: str = ""):
        self.retry_after = max(1.0, float(retry_after))
        self.error_code = "groq_tpd"
        when = (
            f"retry after ~{self.retry_after / 60:.0f} min"
            if self.retry_after > 60
            else "retry later today"
        )
        message = (
            f"Groq daily token quota exhausted; {when} or upgrade at "
            f"console.groq.com/settings/billing."
        )
        if detail:
            message = f"{message} Original: {detail[:160]}"
        super().__init__(message)


def groq_model_ladder(primary: str | None = None) -> list[str]:
    """Ordered free-tier models: GROQ_MODELS, else GROQ_MODEL / default."""
    raw = os.environ.get("GROQ_MODELS", "").strip() or DEFAULT_GROQ_MODELS
    models = [part.strip() for part in raw.split(",") if part.strip()]
    if primary:
        primary = primary.strip()
        if primary and primary not in models:
            models = [primary, *models]
        elif primary:
            models = [primary, *[m for m in models if m != primary]]
    if not models:
        models = [DEFAULT_GROQ_MODEL]
    return models


def groq_client(http: httpx.Client | None = None) -> OpenAI:
    return OpenAI(
        api_key=os.environ.get("GROQ_API_KEY", ""),
        base_url=GROQ_BASE_URL,
        max_retries=0,
        timeout=60,
        http_client=http or httpx.Client(timeout=60),
    )


def extract_events(
    text: str,
    client: OpenAI,
    model: str,
    sleep: Callable[[float], None] = time.sleep,
    models: list[str] | None = None,
) -> list[dict]:
    """Extract admission events from a page, chunking long text so no dates are lost."""
    ladder = models or [model]
    merged: dict[tuple, dict] = {}
    for chunk in _chunks(text):
        for event in _extract_chunk(chunk, client, ladder, sleep):
            key = (
                event["event_type"],
                event.get("admission_level"),
                event.get("campus_city"),
                event.get("campus_name"),
                str(event["title"]).strip().lower(),
                event.get("date"),
                event["status"],
            )
            merged.setdefault(key, event)
    return list(merged.values())


def _chunks(text: str, size: int = CHUNK_SIZE, overlap: int = CHUNK_OVERLAP) -> list[str]:
    if len(text) <= size:
        return [text]
    step = size - overlap
    chunks = []
    for start in range(0, len(text), step):
        chunk = text[start : start + size]
        if not chunk.strip():
            continue
        chunks.append(chunk)
        if start + size >= len(text):
            break
    return chunks


def _sanitize_events(raw) -> list[dict]:
    """Coerce Groq's output into exactly what the ingest API accepts.

    The API validates dates, enum values and title length: one bad value
    would 422 the whole university, so anything questionable is repaired
    here instead of failing the run.
    """
    if not isinstance(raw, list):
        return []
    events = []
    for item in raw:
        if not isinstance(item, dict):
            continue
        title = str(item.get("title") or "").strip()[:255]
        if not title:
            continue
        event_type = item.get("event_type")
        status = item.get("status")
        level = item.get("admission_level")
        if isinstance(level, str):
            level = level.strip().lower()
            # Common source synonyms → enum values.
            if level in {"undergrad", "ug", "bs", "bachelors", "bachelor"}:
                level = "undergraduate"
            elif level in {"master", "ms", "msc", "mba", "mphil", "postgraduate", "pg"}:
                level = "masters"
            elif level in {"doctoral", "doctorate"}:
                level = "phd"
        campus_city = item.get("campus_city")
        campus_name = item.get("campus_name")
        campus_city = str(campus_city).strip()[:120] if isinstance(campus_city, str) and campus_city.strip() else None
        campus_name = str(campus_name).strip()[:120] if isinstance(campus_name, str) and campus_name.strip() else None
        if campus_name and re.search(r"^\s*all\s+campuses?\s*$", campus_name, re.I):
            campus_name = None
        events.append({
            "event_type": event_type if isinstance(event_type, str) and event_type in EVENT_TYPES else "other",
            "admission_level": level if isinstance(level, str) and level in ADMISSION_LEVELS else None,
            "campus_city": campus_city,
            "campus_name": campus_name,
            "title": title,
            "date": _normalize_date(item.get("date")),
            "status": status if isinstance(status, str) and status in EVENT_STATUSES else "upcoming",
        })
    return events


def _normalize_date(value) -> str | None:
    """Return YYYY-MM-DD, or null when the value is not a real date.

    Groq sometimes emits 'TBA', partial dates, or a whole sentence such as
    'Classes will commence from 14 December 2026'. Laravel's `date` rule would
    reject those and abort the ingest, so we coerce known formats and scrape
    the first plausible calendar date out of prose.
    """
    if value is None:
        return None
    text = str(value).strip()
    if not text:
        return None
    lowered = text.lower()
    if lowered in {"tba", "tbd", "n/a", "na", "to be announced", "not announced"}:
        return None
    parsed = _parse_date_token(text)
    if parsed is not None:
        return parsed
    match = DATE_IN_TEXT.search(text)
    if match is None:
        return None
    return _parse_date_token(match.group(1))


def _parse_date_token(text: str) -> str | None:
    text = text.strip().rstrip(".")
    iso = re.match(r"\d{4}-\d{2}-\d{2}", text)  # also accepts "2026-07-22T00:00:00"
    if iso:
        token = iso.group(0)
        try:
            datetime.strptime(token, "%Y-%m-%d")
        except ValueError:
            return None
        return token
    for fmt in DATE_FORMATS:
        try:
            return datetime.strptime(text, fmt).strftime("%Y-%m-%d")
        except ValueError:
            continue
    return None


def _rate_limit_wait(exc: Exception, fallback: float) -> float:
    """Parse Groq's suggested retry delay: '7.2225s', '15m47.376s', '1h5m'."""
    match = _RETRY_WAIT_RE.search(str(exc))
    if match is None or not any(match.groups()):
        return fallback
    hours, minutes, seconds = (float(group or 0) for group in match.groups())
    suggested = hours * 3600 + minutes * 60 + seconds
    return max(fallback, suggested + 1.0)


def _is_daily_quota(exc: Exception) -> bool:
    """Groq labels the two limits explicitly: 'tokens per minute (TPM)' vs
    'tokens per day (TPD)'. Only the daily one is worth failing fast on."""
    message = str(exc)
    return "per day" in message or "TPD" in message


def _rate_limit_error(exc: Exception, wait: float) -> Exception:
    """Daily-quota exhaustion: structured defer for Laravel; else leave TPM alone."""
    if not _is_daily_quota(exc):
        return exc
    return GroqDailyQuotaDeferred(wait, detail=str(exc))


def _advance_model(ladder: list[str], index: int) -> int | None:
    nxt = index + 1
    return nxt if nxt < len(ladder) else None


def _extract_chunk(
    text: str,
    client: OpenAI,
    models: list[str] | str,
    sleep: Callable[[float], None],
) -> list[dict]:
    trimmed = text[:CHUNK_SIZE]
    ladder = [models] if isinstance(models, str) else list(models)
    if not ladder:
        ladder = [DEFAULT_GROQ_MODEL]
    model_index = 0
    delay = 1.0
    json_object_mode = False
    last_error: Exception | None = None
    for attempt in range(RETRY_LIMIT * len(ladder)):
        model = ladder[model_index]
        try:
            request: dict = {}
            if "gpt-oss" in model:
                # Reasoning tokens count against Groq's 8k TPM budget: low
                # effort cut completion tokens ~1379 -> ~332 in live probes.
                request["reasoning_effort"] = "low"
            completion = client.chat.completions.create(
                model=model,
                messages=[
                    {"role": "system", "content": SYSTEM_PROMPT},
                    {"role": "user", "content": trimmed},
                ],
                response_format={"type": "json_object"} if json_object_mode else EVENT_SCHEMA,
                **request,
            )
            content = completion.choices[0].message.content or '{"events":[]}'
            payload = json.loads(content)
            events = payload.get("events") if isinstance(payload, dict) else payload
            if not isinstance(events, list):
                raise ValueError(f"unexpected Groq response shape: {type(payload).__name__}")
            return _sanitize_events(events)
        except ValueError as exc:
            # Malformed JSON (or a shape we can't use). Switch to plain JSON
            # mode, which never fails schema validation server-side, and retry.
            last_error = exc
            if not json_object_mode:
                json_object_mode = True
                log(f"groq returned unusable json ({type(exc).__name__}), retrying as plain json")
                continue
            if attempt >= RETRY_LIMIT * len(ladder) - 1:
                raise
            sleep(delay)
            delay = min(delay * 2, 30.0)
        except RateLimitError as exc:
            last_error = exc
            wait = _rate_limit_wait(exc, delay)
            if _is_daily_quota(exc):
                # Do not burn the ladder on TPD — same key, same daily bucket.
                raise _rate_limit_error(exc, wait) from exc
            wait = min(wait, MAX_RATE_LIMIT_WAIT)
            log(f"groq TPM on {model}, waiting {wait:.1f}s then advancing ladder")
            sleep(wait)
            nxt = _advance_model(ladder, model_index)
            if nxt is not None:
                model_index = nxt
                delay = 1.0
                json_object_mode = False
                log(f"groq switching to model {ladder[model_index]}")
                continue
            if attempt >= RETRY_LIMIT * len(ladder) - 1:
                raise
            delay = min(delay * 2, 30.0)
        except APIConnectionError as exc:
            # Transient network trouble (request timeouts, dropped
            # connections): retry with backoff like a rate limit instead of
            # failing the whole university run.
            last_error = exc
            if attempt >= RETRY_LIMIT * len(ladder) - 1:
                raise
            log(f"groq connection failed ({type(exc).__name__}), retrying in {delay:.1f}s (attempt {attempt + 1})")
            sleep(delay)
            delay = min(delay * 2, 30.0)
        except APIStatusError as exc:
            status = getattr(exc, "status_code", None)
            message = str(exc)
            json_validation = status == 400 and (
                "failed_generation" in message or "validate JSON" in message
            )
            if json_validation and not json_object_mode:
                # Strict schema rejected the generation server-side: retry the
                # same text as plain JSON (the prompt already says "json").
                last_error = exc
                json_object_mode = True
                log(f"groq rejected the strict schema (attempt {attempt + 1}), retrying as plain json")
                continue
            if status == 429:
                last_error = exc
                wait = _rate_limit_wait(exc, delay)
                if _is_daily_quota(exc):
                    raise _rate_limit_error(exc, wait) from exc
                wait = min(wait, MAX_RATE_LIMIT_WAIT)
                log(f"groq TPM on {model}, waiting {wait:.1f}s then advancing ladder")
                sleep(wait)
                nxt = _advance_model(ladder, model_index)
                if nxt is not None:
                    model_index = nxt
                    delay = 1.0
                    json_object_mode = False
                    log(f"groq switching to model {ladder[model_index]}")
                    continue
                if attempt >= RETRY_LIMIT * len(ladder) - 1:
                    raise
                delay = min(delay * 2, 30.0)
                continue
            raise  # any other 4xx/5xx is a real error, not transient
    raise last_error if last_error else RuntimeError("groq returned no usable response")


def load_targets(api_base: str, secret: str, client: httpx.Client) -> list[dict]:
    response = client.get(
        f"{api_base.rstrip('/')}/api/v1/internal/targets",
        headers={"Authorization": f"Bearer {secret}"},
    )
    response.raise_for_status()
    return list(response.json())


def post_ingest(api_base: str, secret: str, body: dict, client: httpx.Client) -> None:
    response = client.post(
        f"{api_base.rstrip('/')}/api/v1/internal/ingest",
        headers={"Authorization": f"Bearer {secret}"},
        json=body,
    )
    response.raise_for_status()


def write_artifacts(artifact_dir: str, summary: dict, usable_pages: list[dict] | None = None) -> None:
    """Persist crawl text + meta for offline debugging (Laravel scrape queue)."""
    os.makedirs(artifact_dir, exist_ok=True)
    pages = usable_pages or []
    for index, page in enumerate(pages):
        text = str(page.get("text") or "")
        path = os.path.join(artifact_dir, f"page-{index + 1}.txt")
        with open(path, "w", encoding="utf-8") as handle:
            handle.write(text)
    meta = {
        "slug": summary.get("slug"),
        "university_id": summary.get("university_id"),
        "content_hash": summary.get("content_hash"),
        "pages": summary.get("pages") or [],
        "blocked": summary.get("blocked") or [],
        "skipped": bool(summary.get("skipped")),
        "events_count": len(summary.get("events") or []),
        "error": summary.get("error"),
        "error_code": summary.get("error_code"),
        "retry_after": summary.get("retry_after"),
        "written_at": datetime.now(UTC).isoformat().replace("+00:00", "Z"),
    }
    with open(os.path.join(artifact_dir, "meta.json"), "w", encoding="utf-8") as handle:
        json.dump(meta, handle, indent=2)


def process_targets(
    *,
    api_base: str,
    secret: str,
    model: str,
    groq: OpenAI | None = None,
    http: httpx.Client | None = None,
    fetcher=fetch_page,
    force: bool = False,
    dry_run: bool = False,
    university_slug: str | None = None,
    artifact_dir: str | None = None,
    sleep: Callable[[float], None] = time.sleep,
    delay: float = 2.0,
    models: list[str] | None = None,
) -> list[dict]:
    owns_http = http is None
    http_client = http or httpx.Client(timeout=30)
    ladder = models or [model]
    results = []
    try:
        try:
            targets = load_targets(api_base, secret, http_client)
        except httpx.HTTPError as exc:
            raise SystemExit(
                f"Cannot reach the Laravel API at {api_base} ({exc.__class__.__name__}). "
                "Start it with: php artisan serve"
            ) from exc
        if university_slug:
            targets = [target for target in targets if target.get("slug") == university_slug]
        for index, target in enumerate(targets):
            if index > 0:
                sleep(delay)
            try:
                pages = crawl(
                    target["official_url"],
                    fetcher=fetcher,
                    delay=delay,
                    sleep=sleep,
                )
            except Exception as exc:  # a dead domain must not stop the run
                log(f"{target.get('slug') or target['id']} fetch failed: {exc}")
                summary = {
                    "slug": target.get("slug"),
                    "university_id": target["id"],
                    "content_hash": None,
                    "pages": [],
                    "blocked": [],
                    "skipped": False,
                    "events": [],
                    "error": str(exc),
                }
                if artifact_dir:
                    write_artifacts(artifact_dir, summary)
                results.append(summary)
                continue
            # Sub-page timeouts are swallowed inside crawl(); that must not count as
            # success when every page is empty (SHA-256 of "" looks like a real hash).
            usable = [
                page for page in pages
                if len(str(page.get("text") or "").strip()) >= MIN_USABLE_TEXT
                and not is_challenge_page(page.get("text") or "")
            ]
            if not usable:
                blocked_only = [
                    page.get("url", target["official_url"])
                    for page in pages
                    if is_challenge_page(page.get("text") or "")
                ]
                if blocked_only and len(blocked_only) == len(pages):
                    # Bot wall on every page: flag for retry, do not hard-fail the uni.
                    summary = {
                        "slug": target.get("slug"),
                        "university_id": target["id"],
                        "content_hash": None,
                        "pages": [page.get("url", target["official_url"]) for page in pages],
                        "blocked": blocked_only,
                        "skipped": False,
                        "events": [],
                    }
                    log(
                        f"{summary['slug'] or summary['university_id']} "
                        f"note: blocked by challenge pages: {', '.join(blocked_only)}"
                    )
                    if artifact_dir:
                        write_artifacts(artifact_dir, summary, pages)
                    results.append(summary)
                    continue
                message = (
                    "no usable content from official URL "
                    "(connection timeouts or empty pages) — retry when the host is reachable"
                )
                log(f"{target.get('slug') or target['id']} fetch failed: {message}")
                summary = {
                    "slug": target.get("slug"),
                    "university_id": target["id"],
                    "content_hash": None,
                    "pages": [page.get("url", target["official_url"]) for page in pages],
                    "blocked": [],
                    "skipped": False,
                    "events": [],
                    "error": message,
                }
                if artifact_dir:
                    write_artifacts(artifact_dir, summary, pages)
                results.append(summary)
                continue

            new_hash = combined_hash(usable)
            stored = target.get("content_hash")
            # A page still behind a bot challenge carries no real content: flag it
            # and retry next run instead of hashing/ingesting the challenge text.
            blocked = [
                page.get("url", target["official_url"])
                for page in pages
                if is_challenge_page(page["text"])
            ]
            summary = {
                "slug": target.get("slug"),
                "university_id": target["id"],
                "content_hash": new_hash,
                "pages": [page.get("url", target["official_url"]) for page in usable],
                "blocked": blocked,
                "skipped": False,
                "events": [],
            }
            if blocked:
                log(
                    f"{summary['slug'] or summary['university_id']} "
                    f"note: skipped challenge pages during crawl: {', '.join(blocked)}"
                )
            # Never overwrite a good stored hash with the empty-content sentinel.
            if new_hash == EMPTY_CONTENT_HASH:
                message = "refusing to ingest empty content hash"
                log(f"{summary['slug'] or summary['university_id']} fetch failed: {message}")
                summary["error"] = message
                if artifact_dir:
                    write_artifacts(artifact_dir, summary, usable)
                results.append(summary)
                continue
            unchanged = stored and stored == new_hash and not force
            if dry_run or unchanged:
                summary["skipped"] = True
                log(f"{summary['slug'] or summary['university_id']} {new_hash} skipped={summary['skipped']}")
                if artifact_dir:
                    write_artifacts(artifact_dir, summary, usable)
                results.append(summary)
                continue
            try:
                # Extract page by page (rule parsers for known slugs, else Groq),
                # then merge so the same event found on two pages is only sent once.
                merged: dict[tuple, dict] = {}
                slug = target.get("slug")
                for page in usable:
                    source_url = page.get("url", target["official_url"])
                    parsed = parse_for_slug(slug, page.get("html"))
                    # Registered parsers own the slug: never fall back to Groq on
                    # an empty linked page (that used to abort ingest of good pages).
                    if slug in REGISTRY:
                        page_events = _sanitize_events(parsed or [])
                        if page_events:
                            log(
                                f"{slug} parser extracted "
                                f"{len(page_events)} event(s) from {source_url}"
                            )
                        else:
                            log(
                                f"{slug} parser returned no events for {source_url}; "
                                "skipping page"
                            )
                    elif parsed:
                        page_events = _sanitize_events(parsed)
                        log(
                            f"{slug or target['id']} parser extracted "
                            f"{len(page_events)} event(s) from {source_url}"
                        )
                    else:
                        page_events = extract_events(
                            page["text"],
                            groq or groq_client(),
                            ladder[0],
                            sleep=sleep,
                            models=ladder,
                        )
                    for event in page_events:
                        key = (
                            event["event_type"],
                            event.get("admission_level"),
                            event.get("campus_city"),
                            event.get("campus_name"),
                            str(event["title"]).strip().lower(),
                            event.get("date"),
                            event["status"],
                        )
                        if key not in merged:
                            merged[key] = {**event, "source_url": source_url}
                events = list(merged.values())
                summary["events"] = events
                post_ingest(
                    api_base,
                    secret,
                    {
                        "university_id": target["id"],
                        "new_content_hash": new_hash,
                        "events": [
                            {
                                "event_type": event["event_type"],
                                "admission_level": event.get("admission_level"),
                                "campus_city": event.get("campus_city"),
                                "campus_name": event.get("campus_name"),
                                "title": event["title"],
                                "date": event.get("date"),
                                "status": event["status"],
                                "source_url": event["source_url"],
                            }
                            for event in events
                        ],
                    },
                    http_client,
                )
            except GroqDailyQuotaDeferred as exc:
                summary["error"] = str(exc)
                summary["error_code"] = exc.error_code
                summary["retry_after"] = int(exc.retry_after)
                log(f"{summary['slug'] or summary['university_id']} deferred: {exc}")
            except Exception as exc:  # one university must not stop the run
                summary["error"] = str(exc)
                log(f"{summary['slug'] or summary['university_id']} failed: {exc}")
            if artifact_dir:
                write_artifacts(artifact_dir, summary, usable)
            results.append(summary)
        return results
    finally:
        if owns_http:
            http_client.close()


def main_from_env(**kwargs) -> list[dict]:
    # scraper/.env first, then project-root .env (Laravel worker / shared secrets).
    load_dotenv()
    load_dotenv(os.path.join(os.path.dirname(__file__), "..", ".env"))
    slug = kwargs.get("university_slug")
    needs_groq = slug is None or slug not in REGISTRY
    if (
        not kwargs.get("dry_run")
        and needs_groq
        and not os.environ.get("GROQ_API_KEY", "").strip()
    ):
        raise SystemExit(
            "GROQ_API_KEY is empty. Add it to scraper/.env (GROQ_API_KEY=gsk_...) "
            "and rerun, or use --dry-run / a parser slug (nust,lums,fast-nuces,iba)."
        )
    primary = os.environ.get("GROQ_MODEL", DEFAULT_GROQ_MODEL)
    results = process_targets(
        api_base=os.environ.get("API_BASE_URL", "http://127.0.0.1:8000"),
        secret=os.environ.get("INGEST_API_SECRET", ""),
        model=primary,
        models=groq_model_ladder(primary),
        **kwargs,
    )
    # Never claim success when universities failed: the summary line is what
    # `php artisan scraper:run` prints, and the exit code drives its verdict.
    failed = [r for r in results if r.get("error")]
    blocked = [r for r in results if r.get("blocked")]
    ok = len(results) - len(failed) - len(blocked)
    summary = f"run summary: {ok}/{len(results)} succeeded"
    if blocked:
        summary += f" — blocked (bot challenge, retrying next run): {', '.join(r.get('slug') or str(r['university_id']) for r in blocked)}"
    if failed:
        summary += " — failed: " + ", ".join(
            f"{r.get('slug') or r['university_id']} ({r['error'][:80]})" for r in failed
        )
    log(summary)
    if failed:
        raise SystemExit(1)
    return results
