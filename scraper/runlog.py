"""Run reporting that survives piped-output loss.

Output written to stdout/stderr after Playwright launches Chromium is
unreliable when the scraper runs inside a piped process (Laravel's
`scraper:run` command), so every progress line is also appended to
scraper.log, which the command tails after the run.
"""

from __future__ import annotations

import os
import sys
from datetime import datetime

# Tests override this: pytest lines written here would otherwise be tailed by
# `php artisan scraper:run` and masquerade as real run output.
LOG_PATH = os.environ.get("SCRAPER_LOG_PATH") or os.path.join(
    os.path.dirname(os.path.abspath(__file__)), "scraper.log"
)


def log(message: str) -> None:
    """Report a progress line to stderr and to scraper.log."""
    print(message, file=sys.stderr, flush=True)
    try:
        with open(LOG_PATH, "a", encoding="utf-8") as handle:
            handle.write(f"{datetime.now():%Y-%m-%d %H:%M:%S} {message}\n")
    except OSError:
        pass  # logging must never break a run
