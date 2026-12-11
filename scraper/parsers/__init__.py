"""Deterministic university schedule parsers (no LLM)."""

from __future__ import annotations

from collections.abc import Callable

from parsers import fast_nuces, giki, iba, lums, nust, pieas

ParserFn = Callable[..., list[dict]]

REGISTRY: dict[str, ParserFn] = {
    "nust": nust.parse_html,
    "lums": lums.parse_html,
    "fast-nuces": fast_nuces.parse_html,
    "iba": iba.parse_html,
    "giki": giki.parse_html,
    "pieas": pieas.parse_html,
}


def parse_for_slug(slug: str | None, html: str | None, **kwargs) -> list[dict] | None:
    """Run a registered parser, or return None when the slug has no parser / no HTML."""
    if not slug or not html:
        return None
    parser = REGISTRY.get(slug)
    if parser is None:
        return None
    return parser(html, **kwargs)
