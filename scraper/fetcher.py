"""Fetch official pages and reduce them to normalized text plus a SHA-256 hash."""

from __future__ import annotations

import hashlib
import io
import re
import sys
import time
from typing import Callable
from urllib.parse import urldefrag, urljoin, urlparse

import httpx
from bs4 import BeautifulSoup

from runlog import log

# Discover article pages, downloads hubs, and PDFs — not only classic "admission" URLs.
# admission.uet.edu.pk/news/{id} articles and /uploads/...pdf files carry the real dates.
LINK_PATTERN = re.compile(
    r"merit|result|admit|deadline|schedule|admission|news/\d+|download|prospectus|"
    r"circular|notification|walk-?in|ecat|challan|\.pdf(?:$|\?)|/uploads/",
    re.IGNORECASE,
)
CHALLENGE_MARKERS = ("just a moment", "cf-challenge", "attention required", "enable javascript")

# Never follow static assets or authenticated areas. PDFs are intentionally allowed.
ASSET_PATTERN = re.compile(
    r"\.(?:jpe?g|png|gif|webp|svg|css|js|woff2?|ttf|eot|mp4|webm|zip|rar|docx?|xlsx?|pptx?)(?:$|\?)",
    re.IGNORECASE,
)
AUTH_PATTERN = re.compile(r"/(?:login|signin|sign-in|logout|session|wp-admin)(?:/|$|\?)", re.IGNORECASE)
NEWS_ARTICLE_PATTERN = re.compile(r"/news/\d+(?:$|\?)", re.IGNORECASE)
PDF_URL_PATTERN = re.compile(r"\.pdf(?:$|\?)", re.IGNORECASE)
PDF_CONTEXT_PATTERN = re.compile(
    r"schedule|date|deadline|prospectus|calendar|merit|admission|fee|challan|guideline|form|result",
    re.IGNORECASE,
)

# How many same-site sub-pages (merit/schedule/deadline links) to follow per university.
MAX_SUBPAGES = 5
# News listing hubs (UET /news) need more article + PDF follows than a single schedule page.
NEWS_HUB_SUBPAGES = 18
MAX_PDF_SUBPAGES = 8
# Politeness delay between page fetches on the same host.
PAGE_DELAY = 2.0

# Links worth the limited sub-page budget go first: "dates to remember",
# updates and announcements are where test dates and deadlines actually live.
PRIORITY_PATTERN = re.compile(
    r"dates?-?to-?remember|important[- ]dates|deadline|schedule|updates?|announcement|"
    r"test[- ]date|merit|walk-?in|downloads?|prospectus|news/\d+",
    re.IGNORECASE,
)
SECONDARY_PATTERN = re.compile(r"merit|result|\bnet\b|apply|registration|admission|news|pdf", re.IGNORECASE)

# Visible text markers meaning the page content is gated behind a bot challenge.
# Used to flag a university as "blocked" instead of ingesting garbage.
CHALLENGE_TEXT_MARKERS = (
    "just a moment",
    "attention required",
    "checking your browser",
    "verify you are human",
    "cf-challenge",
)


def is_challenge_page(text: str) -> bool:
    lowered = text.lower()
    return any(marker in lowered for marker in CHALLENGE_TEXT_MARKERS)


# Visible-text markers of a hard server error page (IIS/nginx/Apache style).
# These are never fixed by a browser, so they must not be ingested as content.
ERROR_PAGE_MARKERS = (
    "403 - forbidden",
    "403 forbidden",
    "404 - not found",
    "404 not found",
    "401 - unauthorized",
    "500 - internal server error",
    "access is denied",
    "the resource cannot be found",
)


class FetchError(Exception):
    """The server answered with a hard error page instead of real content."""


class NeedsRemoteRender(Exception):
    """httpx got a challenge, empty shell, or exhausted transport — use Decodo."""

    def __init__(self, url: str, reason: str):
        self.url = url
        self.reason = reason
        super().__init__(f"{reason}: {url}")


def is_error_page(text: str) -> bool:
    lowered = text.lower()
    return any(marker in lowered for marker in ERROR_PAGE_MARKERS)


def _get_with_fallbacks(
    http: httpx.Client,
    url: str,
    sleep: Callable[[float], None] = time.sleep,
) -> httpx.Response:
    """GET with retries, plus the broken-TLS retry some .edu.pk hosts need.

    admission.uet.edu.pk serves expired or self-signed certificates, so a
    certificate failure retries without verification (public content, not
    authenticated traffic) instead of dropping the university. Any other
    transport failure propagates so the fetch router can try Decodo.
    """
    try:
        return _get_with_retries(http, url, sleep=sleep)
    except httpx.ConnectError as exc:
        if not _is_tls_verification_error(exc):
            raise
        log(f"TLS verification failed for {url}; retrying without certificate checks")
        plain = _insecure_client()
        try:
            return _get_with_retries(plain, url, sleep=sleep)
        finally:
            plain.close()


def fetch_and_clean(url: str, client: httpx.Client | None = None, sleep: Callable[[float], None] = time.sleep) -> dict:
    """Fetch with httpx only. Raises NeedsRemoteRender when Decodo should take over."""
    owns_client = client is None
    http = client or httpx.Client(follow_redirects=True, timeout=30)
    try:
        try:
            response = _get_with_fallbacks(http, url, sleep=sleep)
        except httpx.TransportError as exc:
            # No local Playwright: signal the fetch router to try Decodo.
            raise NeedsRemoteRender(url, f"transport {type(exc).__name__}") from exc
        content_type = response.headers.get("content-type", "")
        if _is_pdf(url, content_type):
            return _from_pdf(response.content, url)
        # Hard 403/404/500 (IIS/nginx) — not a JS challenge.
        if response.status_code >= 400 and is_error_page(response.text) and not is_challenge_page(response.text):
            raise FetchError(f"HTTP {response.status_code} error page from {url}")
        if _needs_remote_render(response.status_code, response.text, content_type):
            raise NeedsRemoteRender(url, "challenge or empty JS shell")
        page = clean_html(response.text, url)
        if is_error_page(page["text"]):
            raise FetchError(f"HTTP {response.status_code} error page from {url}")
        if is_challenge_page(page["text"]) or len(page["text"].strip()) < 40:
            raise NeedsRemoteRender(url, "challenge or empty after clean")
        return page
    finally:
        if owns_client:
            http.close()


# Hosts like pieas.edu.pk drop roughly 1-in-3 connections (measured), and
# nust.edu.pk resets connections intermittently, so transient transport
# errors are retried with exponential backoff before the university is
# marked failed. Five attempts ride out a bad minute on a flaky host.
RETRY_ATTEMPTS = 5
RETRY_BACKOFF = 2.0


def _is_tls_verification_error(exc: Exception) -> bool:
    """True for certificate-verification failures (expired/self-signed TLS)."""
    text = str(exc).lower()
    return "certificate" in text or "ssl" in text or "tls" in text


def _insecure_client() -> httpx.Client:
    """A client that skips certificate verification (broken-TLS .edu.pk hosts)."""
    return httpx.Client(follow_redirects=True, timeout=30, verify=False)


def _get_with_retries(
    http: httpx.Client,
    url: str,
    attempts: int = RETRY_ATTEMPTS,
    sleep: Callable[[float], None] = time.sleep,
) -> httpx.Response:
    delay = RETRY_BACKOFF
    for attempt in range(1, attempts + 1):
        try:
            return http.get(url)
        except httpx.TransportError as exc:
            # TransportError covers ConnectError, ConnectTimeout, ReadTimeout,
            # WriteTimeout and protocol resets — the WinError 10060 family.
            if attempt == attempts:
                raise
            log(f"transient error on {url} ({type(exc).__name__}), retry {attempt}/{attempts - 1}")
            sleep(delay)
            delay *= 2
    raise RuntimeError("unreachable")  # pragma: no cover - loop always returns/raises


def crawl(
    url: str,
    *,
    fetcher: Callable[[str], dict] | None = None,
    max_subpages: int | None = None,
    delay: float = PAGE_DELAY,
    sleep: Callable[[float], None] = time.sleep,
) -> list[dict]:
    """Fetch an official landing page plus its relevant same-site sub-pages.

    Only links matching LINK_PATTERN that stay on the university's own site are
    followed, so every fetched page is an official source. Within the sub-page
    budget, links that look like they carry dates (dates-to-remember, news
    articles, PDFs, schedules) are fetched first. News hubs such as
    admission.uet.edu.pk/news get a larger budget so article bodies and a few
    date-bearing PDFs are included. Returns pages with the landing page first,
    de-duplicated by content hash and each tagged with its "url".
    """
    fetch = fetcher or fetch_and_clean
    budget = MAX_SUBPAGES if max_subpages is None else max_subpages
    if max_subpages is None:
        budget = _subpage_budget(url)
    landing = fetch(url)
    landing["url"] = url
    pages = [landing]
    seen_hashes = {landing["content_hash"]}
    visited = {_normalize_url(url)}
    base_host = (urlparse(url).hostname or "").lower()

    followed = 0
    pdf_followed = 0
    pending = list(landing.get("links", []))
    pending.extend(_seed_extra_links(url, base_host))
    while followed < budget and pending:
        # Always take the most date-relevant link first (dates-to-remember,
        # news articles, updates, announcements) so the limited budget lands
        # on pages that actually carry test dates and deadlines.
        link = max(pending, key=lambda item: _link_priority(item))
        pending.remove(link)
        candidate = _eligible(link.get("href", ""), base_url=url, base_host=base_host, visited=visited)
        if candidate is None:
            continue
        if PDF_URL_PATTERN.search(candidate):
            if pdf_followed >= MAX_PDF_SUBPAGES:
                continue
            # Use path + anchor text only — never the hostname. UET lives on
            # admission.uet.edu.pk, so matching "admission" against the full URL
            # would let every PDF through.
            pdf_haystack = f"{link.get('text', '')} {urlparse(candidate).path}"
            if not PDF_CONTEXT_PATTERN.search(pdf_haystack):
                # Bare "Download" buttons with no schedule/date context burn
                # the PDF budget on files that never mention dates.
                continue
        visited.add(candidate)
        followed += 1
        if PDF_URL_PATTERN.search(candidate):
            pdf_followed += 1
        sleep(delay)  # politeness: never hammer the same host
        try:
            page = fetch(candidate)
        except Exception:  # one broken link must not kill the university
            continue
        page["url"] = candidate
        pending.extend(page.get("links", []))
        if page["content_hash"] in seen_hashes:
            continue
        seen_hashes.add(page["content_hash"])
        pages.append(page)

    return pages


def _subpage_budget(url: str) -> int:
    """News listing hubs need more follows than a single schedule page."""
    path = (urlparse(url).path or "").lower().rstrip("/")
    if path.endswith("/news") or path == "news":
        return NEWS_HUB_SUBPAGES
    return MAX_SUBPAGES


def _seed_extra_links(url: str, base_host: str) -> list[dict]:
    """Inject known date-bearing hubs that the landing nav may not expose clearly."""
    extras: list[dict] = []
    if base_host == "admission.uet.edu.pk":
        extras.append({
            "href": "https://admission.uet.edu.pk/downloads",
            "text": "downloads prospectus schedule forms merit challan guidelines",
        })
        # Ensure the news index itself is always considered when scraping a
        # deeper UET URL (e.g. a single article bookmark).
        if "/news" not in (urlparse(url).path or "").lower():
            extras.append({
                "href": "https://admission.uet.edu.pk/news",
                "text": "news admissions merit deadline schedule",
            })
    return extras


def _link_priority(link: dict) -> int:
    """Rank a candidate link: news articles / dates / PDFs first."""
    href = link.get("href", "")
    text = link.get("text", "")
    path = urlparse(href).path if href else ""
    haystack = f"{text} {path}"
    if NEWS_ARTICLE_PATTERN.search(href):
        return 3
    if PDF_URL_PATTERN.search(href) and PDF_CONTEXT_PATTERN.search(haystack):
        return 3
    if PRIORITY_PATTERN.search(haystack):
        return 2
    if SECONDARY_PATTERN.search(haystack):
        return 1
    return 0


def combined_hash(pages: list[dict]) -> str:
    """SHA-256 over every fetched page's text so sub-page changes are detected.

    For a single page this equals that page's own content_hash.
    """
    joined = "\n".join(page["text"] for page in pages)
    return hashlib.sha256(joined.encode("utf-8")).hexdigest()


def _eligible(href: str, *, base_url: str, base_host: str, visited: set[str]) -> str | None:
    """Return the normalized absolute URL if this link may be crawled, else None."""
    absolute, _fragment = urldefrag(urljoin(base_url, href))
    parsed = urlparse(absolute)
    if parsed.scheme not in ("http", "https"):
        return None
    if not _same_site(base_host, (parsed.hostname or "").lower()):
        return None
    if ASSET_PATTERN.search(parsed.path) or AUTH_PATTERN.search(parsed.path):
        return None
    normalized = parsed._replace(fragment="").geturl()
    if normalized in visited:
        return None
    return normalized


def _same_site(base_host: str, host: str) -> bool:
    """True when both hosts belong to the same site (host or subdomain chain).

    e.g. nust.edu.pk ↔ admissions.nust.edu.pk is allowed; nust.edu.pk ↔
    lums.edu.pk is not. This keeps the crawl strictly on official sources.
    """
    if not base_host or not host:
        return False
    return host == base_host or host.endswith("." + base_host) or base_host.endswith("." + host)


def _normalize_url(url: str) -> str:
    parsed, _fragment = urldefrag(url)
    return parsed


def clean_html(html: str, base_url: str) -> dict:
    soup = BeautifulSoup(html, "html.parser")
    for tag in soup.find_all(["script", "style", "nav", "footer", "noscript"]):
        tag.decompose()

    links = []
    seen: set[str] = set()
    for anchor in soup.find_all("a", href=True):
        href = urljoin(base_url, anchor.get("href", ""))
        text = _anchor_context(anchor)
        if not (LINK_PATTERN.search(href) or LINK_PATTERN.search(text) or PDF_URL_PATTERN.search(href)):
            continue
        if href in seen:
            continue
        seen.add(href)
        links.append({"href": href, "text": text})

    text = _normalize(" ".join(soup.get_text(" ", strip=True).split()))
    return {
        "text": text,
        "html": str(soup),
        "content_hash": hashlib.sha256(text.encode("utf-8")).hexdigest(),
        "links": links,
    }


def _anchor_context(anchor) -> str:
    """Prefer the anchor label; if it is empty/'Read more'/'Download', use the card text.

    UET news cards often wrap the real title in a sibling while the clickable
    control says only 'Read more'. Downloads rows label every PDF 'Download'.
    Parent context keeps those links discoverable and prioritizable.
    """
    text = " ".join(anchor.get_text(" ", strip=True).split())
    if len(text) >= 12 and text.lower() not in {"read more", "read full article", "download", "click here"}:
        return text
    parent = anchor.find_parent(["article", "li", "tr", "figure", "section", "div"])
    if parent is None:
        return text
    context = " ".join(parent.get_text(" ", strip=True).split())
    if not context:
        return text
    return context[:240]


def _from_pdf(payload: bytes, url: str) -> dict:
    from pypdf import PdfReader

    reader = PdfReader(io.BytesIO(payload))
    text = _normalize(" ".join((page.extract_text() or "") for page in reader.pages))
    return {
        "text": text,
        "html": None,
        "content_hash": hashlib.sha256(text.encode("utf-8")).hexdigest(),
        "links": [{"href": url, "text": "pdf"}] if LINK_PATTERN.search(url) else [],
    }


def _is_pdf(url: str, content_type: str) -> bool:
    lowered = content_type.lower()
    return "pdf" in lowered or url.lower().split("?", 1)[0].endswith(".pdf")


def _needs_remote_render(status: int, text: str, content_type: str) -> bool:
    """True when httpx content needs Decodo (challenge / empty JS shell)."""
    if _is_pdf("", content_type):
        return False
    lowered = text.lower()
    if status >= 400 or len(text.strip()) < 40:
        return True
    # JS portals can ship large HTML with almost no visible text.
    if _visible_text_length(text) < 40:
        return True
    return any(marker in lowered for marker in CHALLENGE_MARKERS)


def _visible_text_length(html: str) -> int:
    """Length of what a user would actually see, ignoring scripts and chrome."""
    soup = BeautifulSoup(html, "html.parser")
    for tag in soup.find_all(["script", "style", "nav", "footer", "noscript"]):
        tag.decompose()
    return len(soup.get_text(" ", strip=True))


def _normalize(text: str) -> str:
    return re.sub(r"\s+", " ", text).strip()
