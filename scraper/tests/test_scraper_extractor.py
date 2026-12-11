import hashlib
import json

import httpx
import pytest
import respx
from openai import OpenAI

import fetcher
from extractor import process_targets
from fetcher import (
    FetchError,
    clean_html,
    combined_hash,
    crawl,
    fetch_and_clean,
    is_challenge_page,
    is_error_page,
)
from bs4 import BeautifulSoup

HTML = """
<html>
  <head>
    <script>secret tracker</script>
    <style>.hidden { display: none; }</style>
  </head>
  <body>
    <nav>nav merit should vanish</nav>
    <footer>footer schedule should vanish</footer>
    <noscript>noscript notice</noscript>
    <main>
      <h1>Admissions</h1>
      <p>Registration deadline for the fall merit list.</p>
      <a href="/admissions/merit-list">Merit list</a>
    </main>
  </body>
</html>
"""

STORED_HASH = "stored-hash"
API = "http://api.test"


def test_html_cleaning_is_deterministic_and_strips_chrome():
    first = clean_html(HTML, "https://nust.edu.pk/admissions/")
    second = clean_html(HTML, "https://nust.edu.pk/admissions/")

    assert first["content_hash"] == second["content_hash"]
    assert len(first["content_hash"]) == 64
    assert "secret tracker" not in first["text"]
    assert "footer schedule" not in first["text"]
    assert "nav merit" not in first["text"]
    assert "Registration deadline" in first["text"]
    assert first["links"] == [{
        "href": "https://nust.edu.pk/admissions/merit-list",
        "text": "Merit list",
    }]


def _targets(content_hash):
    return [{
        "id": 7,
        "name": "NUST",
        "slug": "nust",
        "official_url": "https://nust.edu.pk/admissions/",
        "content_hash": content_hash,
    }]


def _completion(events):
    return {
        "id": "chatcmpl-test",
        "object": "chat.completion",
        "created": 1,
        "model": "openai/gpt-oss-20b",
        "choices": [{
            "index": 0,
            "message": {"role": "assistant", "content": json.dumps({"events": events})},
            "finish_reason": "stop",
        }],
    }


def test_unchanged_hash_skips_groq_and_ingest():
    cleaned = clean_html(HTML, "https://nust.edu.pk/admissions/")
    with respx.mock(assert_all_called=False) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(return_value=httpx.Response(200, json=_targets(cleaned["content_hash"])))
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(return_value=httpx.Response(500))
        ingest = router.post(f"{API}/api/v1/internal/ingest").mock(return_value=httpx.Response(200, json={"ok": True}))

        results = process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: None,
        )

    assert results[0]["skipped"] is True
    assert groq.call_count == 0
    assert ingest.call_count == 0


def test_registry_slug_skips_groq_on_empty_linked_pages():
    """LUMS crawl follows FAQ links; empty parser pages must not call Groq or abort ingest."""
    from pathlib import Path

    fixture = Path(__file__).parent / "fixtures" / "lums_critical_dates.html"
    main = clean_html(
        fixture.read_text(encoding="utf-8"),
        "https://admission.lums.edu.pk/critical-dates-all-programmes",
    )
    empty = clean_html(
        "<html><body><h1>FAQs</h1><p>No dates here.</p></body></html>",
        "https://admission.lums.edu.pk/admission-faqs",
    )

    def fake_fetch(url):
        if "faqs" in url:
            return empty
        page = dict(main)
        page["links"] = [{"href": "https://admission.lums.edu.pk/admission-faqs", "text": "FAQs"}]
        return page

    targets = [{
        "id": 58,
        "name": "LUMS",
        "slug": "lums",
        "official_url": "https://admission.lums.edu.pk/critical-dates-all-programmes",
        "content_hash": "old",
    }]

    with respx.mock(assert_all_called=False) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(
            return_value=httpx.Response(200, json=targets)
        )
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(
            return_value=httpx.Response(500)
        )
        ingest = router.post(f"{API}/api/v1/internal/ingest").mock(
            return_value=httpx.Response(200, json={"ok": True})
        )

        results = process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=fake_fetch,
            force=True,
            sleep=lambda seconds: None,
        )

    assert "error" not in results[0]
    assert results[0]["events"]
    assert groq.call_count == 0
    assert ingest.call_count == 1


def test_empty_timeout_pages_do_not_count_as_success():
    """UET often times out; an empty crawl must fail, not write the SHA-256 of ''."""
    empty = {"text": "", "content_hash": hashlib.sha256(b"").hexdigest(), "links": []}
    with respx.mock(assert_all_called=False) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(
            return_value=httpx.Response(200, json=_targets(STORED_HASH))
        )
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(
            return_value=httpx.Response(200, json=_completion([]))
        )
        ingest = router.post(f"{API}/api/v1/internal/ingest").mock(
            return_value=httpx.Response(200, json={"ok": True})
        )

        results = process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: empty,
            force=True,
            sleep=lambda seconds: None,
        )

    assert "error" in results[0]
    assert "no usable content" in results[0]["error"]
    assert groq.call_count == 0
    assert ingest.call_count == 0


def _groq() -> OpenAI:
    return OpenAI(
        api_key="test",
        base_url="https://api.groq.com/openai/v1",
        max_retries=0,
        http_client=httpx.Client(),
    )


def test_changed_hash_calls_groq_schema_and_posts_ingest():
    cleaned = clean_html(HTML, "https://nust.edu.pk/admissions/")
    events = [{
        "event_type": "merit_list",
        "title": "First merit list",
        "date": "2026-08-01",
        "status": "upcoming",
    }]
    with respx.mock(assert_all_called=True) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(return_value=httpx.Response(200, json=_targets(STORED_HASH)))
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(
            return_value=httpx.Response(200, json=_completion(events))
        )
        ingest = router.post(f"{API}/api/v1/internal/ingest").mock(return_value=httpx.Response(200, json={"ok": True}))

        results = process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: None,
        )

    assert groq.call_count == 1
    request_body = json.loads(groq.calls[0].request.content)
    assert request_body["response_format"]["type"] == "json_schema"
    assert len(request_body["messages"][1]["content"]) <= 6000
    assert ingest.call_count == 1
    posted = json.loads(ingest.calls[0].request.content)
    assert posted["university_id"] == 7
    assert posted["new_content_hash"] == cleaned["content_hash"]
    assert posted["events"][0]["title"] == "First merit list"
    assert results[0]["skipped"] is False


def test_artifact_dir_writes_page_text_and_meta(tmp_path):
    cleaned = clean_html(HTML, "https://nust.edu.pk/admissions/")
    artifact_dir = tmp_path / "nust"
    with respx.mock(assert_all_called=False) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(
            return_value=httpx.Response(200, json=_targets(STORED_HASH))
        )
        router.post("https://api.groq.com/openai/v1/chat/completions").mock(
            return_value=httpx.Response(200, json=_completion([{
                "event_type": "merit_list",
                "title": "Merit",
                "date": "2026-08-01",
                "status": "upcoming",
            }]))
        )
        router.post(f"{API}/api/v1/internal/ingest").mock(
            return_value=httpx.Response(200, json={"ok": True})
        )

        process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: None,
            artifact_dir=str(artifact_dir),
        )

    meta_path = artifact_dir / "meta.json"
    page_path = artifact_dir / "page-1.txt"
    assert meta_path.is_file()
    assert page_path.is_file()
    meta = json.loads(meta_path.read_text(encoding="utf-8"))
    assert meta["slug"] == "nust"
    assert meta["error"] is None
    assert "Admissions" in page_path.read_text(encoding="utf-8")


def test_groq_429_is_retried_before_ingest():
    cleaned = clean_html(HTML, "https://nust.edu.pk/admissions/")
    events = [{
        "event_type": "registration_deadline",
        "title": "Deadline",
        "date": None,
        "status": "open",
    }]
    with respx.mock(assert_all_called=True) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(return_value=httpx.Response(200, json=_targets(None)))
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(side_effect=[
            httpx.Response(429, json={"error": {"message": "rate limit", "type": "rate_limit_error"}}),
            httpx.Response(200, json=_completion(events)),
        ])
        ingest = router.post(f"{API}/api/v1/internal/ingest").mock(return_value=httpx.Response(200, json={"ok": True}))
        sleeps = []

        process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: sleeps.append(seconds),
        )

    assert groq.call_count == 2
    assert ingest.call_count == 1
    # sleeps = [2.0s crawl politeness delay before the sub-page, 1.0s Groq retry backoff]
    assert 1.0 in sleeps
    assert 2.0 in sleeps


def test_groq_timeout_is_retried_before_ingest():
    """A transient Groq timeout must not fail the whole university run."""
    cleaned = clean_html(HTML, "https://nust.edu.pk/admissions/")
    events = [{
        "event_type": "registration_deadline",
        "title": "Deadline",
        "date": None,
        "status": "open",
    }]
    with respx.mock(assert_all_called=True) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(return_value=httpx.Response(200, json=_targets(None)))
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(side_effect=[
            httpx.ConnectTimeout("Request timed out"),
            httpx.Response(200, json=_completion(events)),
        ])
        ingest = router.post(f"{API}/api/v1/internal/ingest").mock(return_value=httpx.Response(200, json={"ok": True}))

        results = process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: None,
        )

    assert groq.call_count == 2  # timeout, then success
    assert ingest.call_count == 1
    assert results[0]["skipped"] is False


def test_crawl_follows_same_site_links_only():
    landing = clean_html(
        HTML + '<a href="https://evil.example.com/deadline">External deadline</a>',
        "https://nust.edu.pk/admissions/",
    )
    fetched = []

    def fake_fetch(url):
        fetched.append(url)
        if url == "https://nust.edu.pk/admissions/":
            return landing
        return {"text": "sub page text", "content_hash": "b" * 64, "links": []}

    pages = crawl("https://nust.edu.pk/admissions/", fetcher=fake_fetch, sleep=lambda seconds: None)

    # Same-site merit link followed; foreign deadline link ignored.
    assert fetched == [
        "https://nust.edu.pk/admissions/",
        "https://nust.edu.pk/admissions/merit-list",
    ]
    assert len(pages) == 2
    assert pages[0]["url"] == "https://nust.edu.pk/admissions/"
    assert pages[1]["url"] == "https://nust.edu.pk/admissions/merit-list"


def test_uet_news_hub_follows_articles_downloads_and_date_pdfs():
    """admission.uet.edu.pk/news hides titles behind 'Read more' and PDFs behind
    'Download'; the crawler must use card context, seed /downloads, and prefer
    news/{id} articles plus date-bearing PDFs within the news-hub budget."""
    from fetcher import NEWS_HUB_SUBPAGES

    news_html = """
    <html><body>
      <article>
        <h2>ADP Admissions Fall 2026: First Merit List Announced</h2>
        <a href="/news/97">Read more</a>
      </article>
      <article>
        <h2>Undergraduate Admissions Spring 2027 – Non-ECAT Based Programs</h2>
        <a href="/news/91">Read full article</a>
      </article>
      <a href="https://evil.example.com/news/1">External news</a>
    </body></html>
    """
    downloads_html = """
    <html><body>
      <div>
        <h3>Undergraduate Admission Schedule 2026</h3>
        <a href="/uploads/downloads/schedule-2026.pdf">Download</a>
      </div>
      <div>
        <h3>Campus brochure photos</h3>
        <a href="/uploads/downloads/brochure.pdf">Download</a>
      </div>
    </body></html>
    """
    article_html = """
    <html><body>
      <h1>ADP Admissions Fall 2026: First Merit List Announced</h1>
      <p>Classes will commence from 14 December 2026.</p>
    </body></html>
    """

    fetched = []

    def fake_fetch(url):
        fetched.append(url)
        if url.rstrip("/") == "https://admission.uet.edu.pk/news":
            return clean_html(news_html, url)
        if url.rstrip("/") == "https://admission.uet.edu.pk/downloads":
            return clean_html(downloads_html, url)
        if url.endswith(".pdf"):
            return {
                "text": "Last Date for fee submission is 21 December 2026.",
                "content_hash": hashlib.sha256(url.encode()).hexdigest(),
                "links": [],
            }
        return clean_html(article_html, url)

    pages = crawl(
        "https://admission.uet.edu.pk/news",
        fetcher=fake_fetch,
        sleep=lambda seconds: None,
    )

    assert NEWS_HUB_SUBPAGES >= 18
    assert "https://admission.uet.edu.pk/news/97" in fetched
    assert "https://admission.uet.edu.pk/news/91" in fetched
    assert "https://admission.uet.edu.pk/downloads" in fetched
    assert "https://admission.uet.edu.pk/uploads/downloads/schedule-2026.pdf" in fetched
    # Brochure PDF has no schedule/date context, so it must not burn PDF budget.
    assert "https://admission.uet.edu.pk/uploads/downloads/brochure.pdf" not in fetched
    assert "https://evil.example.com/news/1" not in fetched
    assert any(page["url"].endswith("/news/97") for page in pages)


def test_normalize_date_pulls_dates_from_prose_and_common_formats():
    from extractor import _normalize_date

    assert _normalize_date("14 December 2026") == "2026-12-14"
    assert _normalize_date("December 01, 2026") == "2026-12-01"
    assert _normalize_date("Classes will commence from 14 December 2026.") == "2026-12-14"
    assert _normalize_date("Last Date: 21 December 2026") == "2026-12-21"
    assert _normalize_date("TBA") is None
    assert _normalize_date("to be announced") is None


def test_combined_hash_detects_sub_page_changes():
    landing = {"text": "landing text"}
    subpage = {"text": "schedule text"}

    # Single page: combined hash equals that page's own content hash.
    assert combined_hash([landing]) == hashlib.sha256("landing text".encode()).hexdigest()

    # Adding a sub-page changes the hash even when the landing page is identical.
    with_sub = combined_hash([landing, subpage])
    assert with_sub != combined_hash([landing])
    assert with_sub != combined_hash([landing, {"text": "different schedule text"}])


def test_long_pages_are_chunked_and_duplicate_events_merged():
    long_text = ("Registration deadline is 2026-09-01. " * 600).strip()  # ~22k chars
    cleaned = {
        "text": long_text,
        "content_hash": hashlib.sha256(long_text.encode()).hexdigest(),
        "links": [],
    }
    events = [{
        "event_type": "registration_deadline",
        "title": "Registration Deadline",
        "date": "2026-09-01",
        "status": "open",
    }]

    with respx.mock(assert_all_called=True) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(
            return_value=httpx.Response(200, json=_targets(STORED_HASH))
        )
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(
            return_value=httpx.Response(200, json=_completion(events))
        )
        ingest = router.post(f"{API}/api/v1/internal/ingest").mock(
            return_value=httpx.Response(200, json={"ok": True})
        )

        process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: None,
        )

    # The long page was split into several Groq calls instead of one 6,000-char slice.
    assert groq.call_count > 1
    # The same event found in every chunk is only ingested once.
    posted = json.loads(ingest.calls[0].request.content)
    assert len(posted["events"]) == 1
    assert posted["events"][0]["date"] == "2026-09-01"


def test_challenge_pages_are_flagged_blocked_and_never_ingested():
    challenged = {
        "text": "Just a moment... Checking your browser before accessing nust.edu.pk.",
        "content_hash": "c" * 64,
        "links": [],
    }

    with respx.mock(assert_all_called=False) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(
            return_value=httpx.Response(200, json=_targets(STORED_HASH))
        )
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(
            return_value=httpx.Response(200, json=_completion([]))
        )
        ingest = router.post(f"{API}/api/v1/internal/ingest").mock(
            return_value=httpx.Response(200, json={"ok": True})
        )

        results = process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: challenged,
            sleep=lambda seconds: None,
        )

    assert results[0]["blocked"] == ["https://nust.edu.pk/admissions/"]
    assert results[0]["events"] == []
    assert groq.call_count == 0
    assert ingest.call_count == 0


def _visible_challenge(html: str) -> bool:
    soup = BeautifulSoup(html, "html.parser")
    for tag in soup.find_all(["script", "style", "noscript"]):
        tag.decompose()
    visible = " ".join(soup.get_text(" ", strip=True).split())
    return is_challenge_page(visible)


def test_challenge_detection_reads_visible_text_not_scripts():
    # A real challenge wall (visible text) is detected...
    wall = "<html><body><h1>Just a moment</h1><p>Checking your browser</p></body></html>"
    assert _visible_challenge(wall) is True

    # ...but a healthy page whose *scripts* mention "cf-challenge" is not.
    healthy = (
        '<html><head><script>if (x) {"cf-challenge": true}</script></head>'
        "<body><h1>Admissions</h1><p>Registration deadline for the fall merit list.</p></body></html>"
    )
    assert _visible_challenge(healthy) is False


def test_error_pages_are_detected_and_never_ingested():
    # IIS/nginx style hard errors look like content to a naive scraper...
    assert is_error_page("403 - Forbidden: Access is denied. Server Error 403") is True
    assert is_error_page("404 Not Found nginx") is True

    # ...but a real admissions page is not one, and challenge walls stay on the
    # blocked path (Decodo fallback) rather than the error path.
    assert is_error_page("Registration deadline for the fall merit list.") is False
    assert is_error_page("Just a moment... Checking your browser") is False


def test_fetch_retries_transient_connection_errors():
    """Hosts like pieas.edu.pk drop ~1-in-3 connections; retries must absorb it."""
    calls = {"n": 0}

    def flaky_get(url):
        calls["n"] += 1
        if calls["n"] < 3:
            raise httpx.ConnectError("connection timed out", request=httpx.Request("GET", url))
        return httpx.Response(200, text=HTML, request=httpx.Request("GET", url))

    class FlakyClient:
        def get(self, url):
            return flaky_get(url)

    page = fetch_and_clean("https://pieas.edu.pk/", client=FlakyClient(), sleep=lambda seconds: None)

    assert calls["n"] == 3  # two failures, then success
    assert "Registration deadline" in page["text"]


def test_fetch_retries_ssl_handshake_timeouts():
    """ConnectTimeout (SSL handshake) is the exact WinError 10060 failure mode."""
    calls = {"n": 0}

    class SlowTLSClient:
        def get(self, url):
            calls["n"] += 1
            if calls["n"] < 2:
                raise httpx.ConnectTimeout("The handshake operation timed out", request=httpx.Request("GET", url))
            return httpx.Response(200, text=HTML, request=httpx.Request("GET", url))

    page = fetch_and_clean("https://www.nu.edu.pk/", client=SlowTLSClient(), sleep=lambda seconds: None)

    assert calls["n"] == 2
    assert "Registration deadline" in page["text"]


def test_fetch_gives_up_after_retries_and_signals_remote_render():
    """Direct fetches are retried RETRY_ATTEMPTS times, then NeedsRemoteRender
    is raised so the Decodo router can take over (no local Playwright)."""
    calls = {"n": 0}

    class DeadClient:
        def get(self, url):
            calls["n"] += 1
            raise httpx.ConnectError("no route to host", request=httpx.Request("GET", url))

    with pytest.raises(fetcher.NeedsRemoteRender):
        fetch_and_clean("https://dead.example/", client=DeadClient(), sleep=lambda seconds: None)

    assert calls["n"] == fetcher.RETRY_ATTEMPTS


def test_fetch_signals_remote_render_when_direct_connections_are_exhausted():
    """nust.edu.pk resets: after retries, NeedsRemoteRender lets Decodo rescue."""
    calls = {"n": 0}

    class ResettingClient:
        def get(self, url):
            calls["n"] += 1
            raise httpx.ReadError(
                "Connection reset by peer",
                request=httpx.Request("GET", url),
            )

    with pytest.raises(fetcher.NeedsRemoteRender) as excinfo:
        fetch_and_clean("https://nust.edu.pk/admissions/", client=ResettingClient(), sleep=lambda seconds: None)

    assert calls["n"] == fetcher.RETRY_ATTEMPTS
    assert "nust.edu.pk" in str(excinfo.value)


def test_needs_remote_render_judges_visible_text_not_html_size():
    """JS portals ship KBs of HTML that render almost no text (React mount
    shells). Remote-render detection must look at visible content."""
    from fetcher import _needs_remote_render

    shell = (
        "<html><head><script>" + "var x=1;" * 600 + "</script></head>"
        "<body><div id='root'>COMSATS Admission Portal</div></body></html>"
    )
    assert len(shell) > 40  # raw source is big…
    assert _needs_remote_render(200, shell, "text/html") is True  # …visible text is not

    normal = "<html><body>" + "Registration deadline for spring admissions. " * 5 + "</body></html>"
    assert _needs_remote_render(200, normal, "text/html") is False


def test_fetch_retries_without_certificate_checks_on_self_signed_tls(monkeypatch):
    """admission.uet.edu.pk serves a self-signed cert; its pages are public
    content, so the fetch falls back to an unverified connection instead of
    dropping the university. Non-TLS errors must not trigger the fallback."""

    class SelfSignedClient:
        def get(self, url):
            raise httpx.ConnectError(
                "[SSL: CERTIFICATE_VERIFY_FAILED] certificate verify failed: self-signed certificate",
                request=httpx.Request("GET", url),
            )

    class PlainClient:
        def __init__(self):
            self.calls = 0

        def get(self, url):
            self.calls += 1
            return httpx.Response(200, text=HTML, request=httpx.Request("GET", url))

        def close(self):
            pass

    plain = PlainClient()
    monkeypatch.setattr(fetcher, "_insecure_client", lambda: plain)

    page = fetch_and_clean(
        "https://admission.uet.edu.pk/news/",
        client=SelfSignedClient(),
        sleep=lambda seconds: None,
    )

    assert plain.calls == 1
    assert "Registration deadline" in page["text"]

    # A plain connection failure still raises NeedsRemoteRender after retries
    # (Decodo takes over in fallback mode via fetch_router).
    class DeadClient:
        def get(self, url):
            raise httpx.ConnectError("no route to host", request=httpx.Request("GET", url))

    with pytest.raises(fetcher.NeedsRemoteRender):
        fetch_and_clean("https://dead.example/", client=DeadClient(), sleep=lambda seconds: None)


def test_groq_requests_use_low_reasoning_effort_to_stay_under_tpm():
    """gpt-oss reasoning tokens eat the 8k TPM budget: low effort cut 1379 -> 332."""
    cleaned = clean_html(HTML, "https://nust.edu.pk/admissions/")
    with respx.mock(assert_all_called=True) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(
            return_value=httpx.Response(200, json=_targets(STORED_HASH))
        )
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(
            return_value=httpx.Response(200, json=_completion([]))
        )
        router.post(f"{API}/api/v1/internal/ingest").mock(
            return_value=httpx.Response(200, json={"ok": True})
        )

        process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: None,
        )

    request_body = json.loads(groq.calls[0].request.content)
    assert request_body["reasoning_effort"] == "low"
    assert request_body["response_format"]["type"] == "json_schema"


def test_groq_429_honours_the_server_suggested_wait():
    """Groq's message says 'try again in 14.8s'; ignoring it burns every retry."""
    cleaned = clean_html(HTML, "https://nust.edu.pk/admissions/")
    rate_limited = {
        "error": {
            "message": (
                "Rate limit reached for model `openai/gpt-oss-20b` "
                "(TPM): Limit 8000, Used 5999, Requested 3800. Please try again in 14.8275s."
            ),
            "type": "rate_limit_error",
        }
    }
    with respx.mock(assert_all_called=True) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(
            return_value=httpx.Response(200, json=_targets(None))
        )
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(side_effect=[
            httpx.Response(429, json=rate_limited),
            httpx.Response(200, json=_completion([])),
        ])
        router.post(f"{API}/api/v1/internal/ingest").mock(
            return_value=httpx.Response(200, json={"ok": True})
        )
        sleeps = []

        process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: sleeps.append(seconds),
        )

    assert groq.call_count == 2
    # 14.8275s suggested + 1s margin, not the old blind 1.0s backoff.
    assert any(seconds >= 15.8 for seconds in sleeps)


def test_rate_limit_wait_parses_seconds_minutes_and_hours():
    from extractor import _rate_limit_wait

    class Fake(Exception):
        pass

    # TPM style: seconds.
    assert _rate_limit_wait(Fake("Please try again in 7.2225s."), 1.0) == 8.2225
    # TPD style: minutes + seconds (the format that broke the real run).
    assert _rate_limit_wait(Fake("Please try again in 15m47.376s."), 1.0) == 948.376
    # Hours + minutes.
    assert _rate_limit_wait(Fake("Please try again in 1h5m."), 1.0) == 3901.0
    # No suggestion at all falls back to the exponential delay.
    assert _rate_limit_wait(Fake("rate limit"), 4.0) == 4.0
    # Never sleeps less than the caller's backoff.
    assert _rate_limit_wait(Fake("Please try again in 0.5s."), 4.0) == 4.0


def test_daily_quota_fails_fast_instead_of_stalling_the_run():
    """TPD messages ask to wait 15+ min: fail fast with a clear message, don't sleep."""
    from extractor import (
        GroqDailyQuotaDeferred,
        _is_daily_quota,
        _rate_limit_error,
        _rate_limit_wait,
    )

    daily = Exception(
        "Error code: 429 - Rate limit reached on tokens per day (TPD): "
        "Limit 200000, Used 199899, Requested 2294. Please try again in 15m47.376s."
    )
    assert _is_daily_quota(daily) is True
    wait = _rate_limit_wait(daily, 1.0)
    assert wait > 900  # parsed from "15m47.376s", not the 1s fallback

    error = _rate_limit_error(daily, wait)
    assert isinstance(error, GroqDailyQuotaDeferred)
    assert error.error_code == "groq_tpd"
    assert error.retry_after > 900
    assert "daily token quota exhausted" in str(error)
    assert "console.groq.com" in str(error)
    # It must tell the user when to come back, not just what broke.
    assert "retry" in str(error).lower()

    # A per-minute (TPM) limit must NOT fail fast: those waits are seconds
    # long and retrying through them is exactly what fixed pieas/nust/lums.
    tpm = Exception(
        "Rate limit reached on tokens per minute (TPM): Limit 8000, "
        "Used 5684. Please try again in 7.2225s."
    )
    assert _is_daily_quota(tpm) is False
    assert _rate_limit_error(tpm, 8.2225) is tpm  # untouched: keep retrying


def test_groq_model_ladder_prefers_env_list(monkeypatch):
    from extractor import groq_model_ladder

    monkeypatch.setenv(
        "GROQ_MODELS",
        "llama-3.1-8b-instant,llama-3.3-70b-versatile,openai/gpt-oss-20b",
    )
    assert groq_model_ladder() == [
        "llama-3.1-8b-instant",
        "llama-3.3-70b-versatile",
        "openai/gpt-oss-20b",
    ]
    assert groq_model_ladder("openai/gpt-oss-20b")[0] == "openai/gpt-oss-20b"


def test_tpm_advances_to_next_model_in_ladder():
    """TPM on the first model should wait, then call the next ladder model."""
    cleaned = clean_html(HTML, "https://nust.edu.pk/admissions/")
    rate_limited = {
        "error": {
            "message": (
                "Rate limit reached for model `llama-3.1-8b-instant` "
                "(TPM): Limit 8000, Used 5999, Requested 3800. Please try again in 2.5s."
            ),
            "type": "rate_limit_error",
        }
    }
    with respx.mock(assert_all_called=True) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(
            return_value=httpx.Response(200, json=_targets(None))
        )
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(side_effect=[
            httpx.Response(429, json=rate_limited),
            httpx.Response(200, json=_completion([])),
        ])
        router.post(f"{API}/api/v1/internal/ingest").mock(
            return_value=httpx.Response(200, json={"ok": True})
        )
        sleeps = []

        process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="llama-3.1-8b-instant",
            models=["llama-3.1-8b-instant", "llama-3.3-70b-versatile"],
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: sleeps.append(seconds),
        )

    assert groq.call_count == 2
    first = json.loads(groq.calls[0].request.content)
    second = json.loads(groq.calls[1].request.content)
    assert first["model"] == "llama-3.1-8b-instant"
    assert second["model"] == "llama-3.3-70b-versatile"
    assert any(seconds >= 3.5 for seconds in sleeps)


def test_tpd_writes_structured_defer_meta(tmp_path):
    """TPD must not burn the ladder; meta carries error_code + retry_after for Laravel."""
    cleaned = clean_html(HTML, "https://nust.edu.pk/admissions/")
    daily = {
        "error": {
            "message": (
                "Rate limit reached on tokens per day (TPD): "
                "Limit 200000, Used 199899, Requested 2294. Please try again in 15m47.376s."
            ),
            "type": "rate_limit_error",
        }
    }
    artifact_dir = tmp_path / "artifacts"
    with respx.mock(assert_all_called=False) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(
            return_value=httpx.Response(200, json=_targets(None))
        )
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(
            return_value=httpx.Response(429, json=daily)
        )

        results = process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="llama-3.1-8b-instant",
            models=["llama-3.1-8b-instant", "llama-3.3-70b-versatile", "openai/gpt-oss-20b"],
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: None,
            artifact_dir=str(artifact_dir),
        )

    assert groq.call_count == 1  # did not advance ladder
    assert results[0]["error_code"] == "groq_tpd"
    assert results[0]["retry_after"] > 900
    meta = json.loads((artifact_dir / "meta.json").read_text(encoding="utf-8"))
    assert meta["error_code"] == "groq_tpd"
    assert meta["retry_after"] > 900


def test_groq_schema_rejection_falls_back_to_json_object_mode():
    """'Failed to validate JSON' 400s must retry as plain JSON, not fail the university."""
    cleaned = clean_html(HTML, "https://nust.edu.pk/admissions/")
    bad_request = {
        "error": {
            "message": "Failed to validate JSON. Please adjust your prompt. See 'failed_generation' for more details.",
            "type": "invalid_request_error",
        }
    }
    with respx.mock(assert_all_called=True) as router:
        router.get(f"{API}/api/v1/internal/targets").mock(
            return_value=httpx.Response(200, json=_targets(None))
        )
        groq = router.post("https://api.groq.com/openai/v1/chat/completions").mock(side_effect=[
            httpx.Response(400, json=bad_request),
            httpx.Response(200, json=_completion([])),
        ])
        ingest = router.post(f"{API}/api/v1/internal/ingest").mock(
            return_value=httpx.Response(200, json={"ok": True})
        )

        results = process_targets(
            api_base=API,
            secret="test-ingest-secret",
            model="openai/gpt-oss-20b",
            groq=_groq(),
            fetcher=lambda url: cleaned,
            sleep=lambda seconds: None,
        )

    assert groq.call_count == 2
    first = json.loads(groq.calls[0].request.content)
    second = json.loads(groq.calls[1].request.content)
    assert first["response_format"]["type"] == "json_schema"
    assert second["response_format"]["type"] == "json_object"
    assert ingest.call_count == 1
    assert "error" not in results[0]


def test_events_are_sanitized_before_reaching_ingest():
    """One bad date or enum would 422 the whole university: repair instead of reject."""
    from extractor import _normalize_date, _sanitize_events

    raw = [
        {"event_type": "exam_day", "title": "  Entry test  ", "date": "22 July 2026", "status": "maybe"},
        {"event_type": "merit_list", "title": "TBA list", "date": "TBA", "status": "upcoming"},
        {"event_type": "entry_test", "title": "x" * 300, "date": "2026-07-22T00:00:00", "status": "live"},
        {"event_type": "registration_open", "title": "", "date": None, "status": "open"},
        "not a dict",
        {"event_type": ["weird"], "title": "Bad date", "date": "2026-02-30", "status": {"nested": 1}},
    ]

    events = _sanitize_events(raw)

    assert len(events) == 4
    assert events[0] == {
        "event_type": "other",
        "admission_level": None,
        "campus_city": None,
        "campus_name": None,
        "title": "Entry test",
        "date": "2026-07-22",
        "status": "upcoming",
    }
    assert events[1]["date"] is None          # "TBA" is not a date
    assert events[1]["admission_level"] is None
    assert len(events[2]["title"]) == 255      # capped under the API's max:255
    assert events[2]["date"] == "2026-07-22"   # ISO datetime truncated
    assert events[3]["event_type"] == "other"  # unhashable enum coerced
    assert events[3]["status"] == "upcoming"

    leveled = _sanitize_events([{
        "event_type": "entry_test",
        "admission_level": "undergrad",
        "title": "NET for BS applicants",
        "date": "2026-12-06",
        "status": "upcoming",
    }])
    assert leveled[0]["admission_level"] == "undergraduate"
    assert _normalize_date("2026-02-30") is None  # impossible calendar day
    assert _normalize_date(None) is None
    assert _normalize_date("Classes will commence from 14 December 2026.") == "2026-12-14"
    assert _sanitize_events({"events": []}) == []  # non-list payload tolerated


def test_run_summary_exits_nonzero_when_a_university_fails(monkeypatch):
    """'Scraper finished successfully' after failures was the original bug."""
    import extractor

    monkeypatch.setenv("GROQ_API_KEY", "gsk_test")
    monkeypatch.setenv("API_BASE_URL", API)
    monkeypatch.setenv("INGEST_API_SECRET", "test-ingest-secret")
    monkeypatch.setattr(extractor, "process_targets", lambda **kwargs: [
        {"slug": "ok-u", "university_id": 1, "blocked": [], "events": []},
        {"slug": "bad-u", "university_id": 2, "blocked": [], "events": [], "error": "groq 429"},
    ])

    with pytest.raises(SystemExit) as excinfo:
        extractor.main_from_env()

    assert excinfo.value.code == 1


def test_run_summary_passes_when_every_university_succeeds(monkeypatch):
    import extractor

    monkeypatch.setenv("GROQ_API_KEY", "gsk_test")
    monkeypatch.setenv("API_BASE_URL", API)
    monkeypatch.setenv("INGEST_API_SECRET", "test-ingest-secret")
    monkeypatch.setattr(extractor, "process_targets", lambda **kwargs: [
        {"slug": "ok-u", "university_id": 1, "blocked": [], "events": []},
    ])

    results = extractor.main_from_env()

    assert len(results) == 1
