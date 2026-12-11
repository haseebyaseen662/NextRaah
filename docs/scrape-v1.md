# V1 scrape allowlist

V1 only scrapes universities with public, structured date/schedule pages.

Coverage evaluation (what dates/levels/campuses each uni can support): [coverage-v1.md](coverage-v1.md).

## Active (scraped)

| Slug | Schedule / dates URL |
|------|----------------------|
| `nust` | https://nust.edu.pk/admissions/undergraduates/dates-to-remember/ |
| `lums` | https://admission.lums.edu.pk/critical-dates-all-programmes |
| `fast-nuces` | https://www.nu.edu.pk/Admissions/Schedule |
| `pieas` | https://admissions.pieas.edu.pk/Admissions/schedule.html |
| `giki` | https://giki.edu.pk/admissions/admissions-undergraduates/ |
| `iba` | https://admissions.iba.edu.pk/admission-schedule-fall2026.php |

Catalog includes **only** these public sources. Medical universities (UHS, NUMS) are out of v1. Inaccessible / flaky hosts (UET, PU, COMSATS, Air, Bahria, UCP) are removed from the product, not kept inactive.

## Production scrape ops (launch decisions)

- **No Horizon at launch.** Use `QUEUE_CONNECTION=database` + `php artisan queue:work`.
- **No dashboard “Scrape now”.** Scrapes are scheduler-only: **07:00** and **19:00** (`APP_TIMEZONE`, default `Asia/Karachi`).
- Required processes: `schedule:work` (or cron `schedule:run`) + `queue:work --timeout=900`.
- Redis is **optional** (dashboard snapshot prefers it, falls back to default cache).
- Subscriptions / paywall stay **off** until payment gateway is live.
- Horizon + Redis queue is a later upgrade if job volume or ops visibility needs it.

## Re-enable or add a university later

1. Point `universities.official_url` at a public dates/schedule page (not a news hub).
2. Add the slug to `UniversitySeeder` with `is_active = true` (and a rule parser when possible).
3. Prefer routine scrapes **without** `--force` so unchanged hashes skip Groq and save free-tier quota.

## Groq free-tier catch-up

- Single `GROQ_API_KEY` with `GROQ_MODELS` ladder (TPM advances to next model; TPD defers).
- Deferred items are re-queued by `scraper:catch-up` while the batch deadline is open.
