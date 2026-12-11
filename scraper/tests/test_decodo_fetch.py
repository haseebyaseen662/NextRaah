import hashlib

import httpx
import pytest
import respx

from decodo_client import DecodoError, scrape
from fetch_router import fetch_page
from fetcher import NeedsRemoteRender, clean_html
from parsers.iba import parse_html

SAMPLE_HTML = """
<html><body>
  <h1>Admission Schedule</h1>
  <table>
    <tr><th>Undergraduate Programs</th><th>Graduate</th></tr>
    <tr><td>Admission Application Submission</td>
        <td>May 20 (Wed) - Jun 30 (Tue)</td>
        <td>May 20 (Wed) - Jun 30 (Tue)</td></tr>
  </table>
  <p>Registration deadline for the fall merit list appears here for hash length.</p>
</body></html>
"""


def test_decodo_scrape_normalizes_html(monkeypatch):
    monkeypatch.setenv("DECODO_API_TOKEN", "test-token")
    with respx.mock(assert_all_called=True) as router:
        router.post("https://data.decodo.com/v1/scrape").mock(
            return_value=httpx.Response(200, json={"html": SAMPLE_HTML})
        )
        page = scrape("https://example.edu/schedule")

    assert "Registration deadline" in page["text"]
    assert page["html"]
    assert len(page["content_hash"]) == 64
    assert page["url"] == "https://example.edu/schedule"


def test_decodo_scrape_requires_token(monkeypatch):
    monkeypatch.delenv("DECODO_API_TOKEN", raising=False)
    with pytest.raises(DecodoError, match="DECODO_API_TOKEN"):
        scrape("https://example.edu/")


def test_fallback_uses_decodo_after_needs_remote_render(monkeypatch):
    monkeypatch.setenv("DECODO_API_TOKEN", "test-token")
    monkeypatch.setenv("SCRAPE_FETCH_MODE", "fallback")
    calls = {"decodo": 0}

    def boom(url, client=None, sleep=None):
        raise NeedsRemoteRender(url, "challenge")

    def fake_decodo(url):
        calls["decodo"] += 1
        page = clean_html(SAMPLE_HTML, url)
        page["url"] = url
        return page

    monkeypatch.setattr("fetch_router.fetch_and_clean", boom)
    monkeypatch.setattr("fetch_router.decodo_scrape", fake_decodo)

    page = fetch_page("https://nust.edu.pk/admissions/")
    assert calls["decodo"] == 1
    assert "Registration deadline" in page["text"]


def test_direct_mode_never_calls_decodo(monkeypatch):
    monkeypatch.setenv("DECODO_API_TOKEN", "test-token")
    monkeypatch.setenv("SCRAPE_FETCH_MODE", "direct")
    calls = {"decodo": 0}

    def boom(url, client=None, sleep=None):
        raise NeedsRemoteRender(url, "challenge")

    def fake_decodo(url):
        calls["decodo"] += 1
        return clean_html(SAMPLE_HTML, url)

    monkeypatch.setattr("fetch_router.fetch_and_clean", boom)
    monkeypatch.setattr("fetch_router.decodo_scrape", fake_decodo)

    with pytest.raises(NeedsRemoteRender):
        fetch_page("https://nust.edu.pk/admissions/")
    assert calls["decodo"] == 0


def test_mocked_decodo_html_feeds_parser(monkeypatch):
    fixture = (
        __import__("pathlib").Path(__file__).parent
        / "fixtures"
        / "iba_admission_schedule_fall2026.html"
    ).read_text(encoding="utf-8")
    monkeypatch.setenv("DECODO_API_TOKEN", "test-token")
    with respx.mock(assert_all_called=True) as router:
        router.post("https://data.decodo.com/v1/scrape").mock(
            return_value=httpx.Response(200, json={"html": fixture})
        )
        page = scrape("https://admissions.iba.edu.pk/admission-schedule-fall2026.php")

    events = parse_html(page["html"])
    assert events
    assert any(event["date"] == "2026-01-21" for event in events)
    # Hash is derived from cleaned text, not raw bytes of the fixture file.
    assert page["content_hash"] == hashlib.sha256(page["text"].encode("utf-8")).hexdigest()
