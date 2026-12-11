"""Choose httpx vs Decodo for each URL (no local Playwright)."""

from __future__ import annotations

import os
import time
from typing import Callable

import httpx

from decodo_client import DecodoError, scrape as decodo_scrape
from fetcher import NeedsRemoteRender, fetch_and_clean, is_challenge_page
from runlog import log


def fetch_mode() -> str:
    mode = os.environ.get("SCRAPE_FETCH_MODE", "fallback").strip().lower()
    if mode not in {"direct", "decodo", "fallback"}:
        return "fallback"
    return mode


def has_decodo_token() -> bool:
    return bool(os.environ.get("DECODO_API_TOKEN", "").strip())


def fetch_page(
    url: str,
    client: httpx.Client | None = None,
    sleep: Callable[[float], None] = time.sleep,
) -> dict:
    """Fetch one URL using SCRAPE_FETCH_MODE (direct / decodo / fallback)."""
    mode = fetch_mode()
    token = has_decodo_token()

    if mode == "decodo":
        if not token:
            raise DecodoError("SCRAPE_FETCH_MODE=decodo but DECODO_API_TOKEN is empty")
        return decodo_scrape(url)

    try:
        page = fetch_and_clean(url, client=client, sleep=sleep)
    except NeedsRemoteRender as exc:
        if mode == "fallback" and token:
            log(f"httpx needs remote render ({exc.reason}); trying Decodo for {url}")
            return decodo_scrape(url)
        raise
    except httpx.TransportError:
        if mode == "fallback" and token:
            log(f"httpx transport failed; trying Decodo for {url}")
            return decodo_scrape(url)
        raise

    if mode == "fallback" and token:
        text = str(page.get("text") or "")
        if is_challenge_page(text) or len(text.strip()) < 40:
            log(f"httpx page unusable; trying Decodo for {url}")
            return decodo_scrape(url)

    return page
