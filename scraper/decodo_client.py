"""Fetch pages through Decodo Web Data API (no local browser)."""

from __future__ import annotations

import os
from typing import Any

import httpx

from fetcher import clean_html
from runlog import log

DEFAULT_API_URL = "https://data.decodo.com/v1/scrape"


class DecodoError(Exception):
    """Decodo request failed or returned unusable content."""


def scrape(url: str, *, http: httpx.Client | None = None) -> dict:
    """Scrape `url` via Decodo and return a clean_html-compatible page dict."""
    token = os.environ.get("DECODO_API_TOKEN", "").strip()
    if not token:
        raise DecodoError("DECODO_API_TOKEN is empty")

    api_url = os.environ.get("DECODO_API_URL", DEFAULT_API_URL).strip() or DEFAULT_API_URL
    proxy_pool = os.environ.get("DECODO_PROXY_POOL", "premium").strip() or "premium"
    headless = os.environ.get("DECODO_HEADLESS", "html").strip() or "html"

    payload = {
        "url": url,
        "proxy_pool": proxy_pool,
        "headless": headless,
    }

    owns = http is None
    client = http or httpx.Client(timeout=90.0, follow_redirects=True)
    try:
        log(f"decodo scrape {url}")
        response = client.post(
            api_url,
            json=payload,
            headers={
                "accept": "application/json",
                "content-type": "application/json",
                "authorization": f"Bearer {token}",
            },
        )
    except httpx.HTTPError as exc:
        raise DecodoError(f"Decodo transport error for {url}: {exc}") from exc
    finally:
        if owns:
            client.close()

    if response.status_code >= 400:
        raise DecodoError(f"Decodo HTTP {response.status_code} for {url}: {response.text[:300]}")

    try:
        data = response.json()
    except ValueError as exc:
        raise DecodoError(f"Decodo returned non-JSON for {url}") from exc

    html = _extract_html(data)
    if not html or len(html.strip()) < 40:
        raise DecodoError(f"Decodo returned empty HTML for {url}")

    page = clean_html(html, url)
    page["url"] = url
    return page


def _extract_html(payload: Any) -> str | None:
    """Best-effort pull of HTML from Decodo's JSON envelope."""
    if payload is None:
        return None
    if isinstance(payload, str):
        text = payload.strip()
        if text.startswith("<") or "<html" in text.lower():
            return text
        return None
    if not isinstance(payload, dict):
        return None

    for key in ("html", "content", "body", "page_html", "raw_html"):
        value = payload.get(key)
        if isinstance(value, str) and value.strip():
            # Prefer HTML-looking payloads over markdown-only strings.
            if "<" in value or key == "html":
                return value

    for key in ("result", "data", "results"):
        nested = payload.get(key)
        if isinstance(nested, list) and nested:
            found = _extract_html(nested[0])
            if found:
                return found
        found = _extract_html(nested)
        if found:
            return found

    # Last resort: markdown field wrapped so parsers still see something.
    markdown = payload.get("markdown")
    if isinstance(markdown, str) and markdown.strip():
        return f"<html><body><pre>{markdown}</pre></body></html>"

    return None
