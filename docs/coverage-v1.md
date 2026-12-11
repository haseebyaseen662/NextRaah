# Uni-Notifier v1 university coverage evaluation

Evaluation of which catalog universities Uni-Notifier can reliably show users from official schedule pages in v1 — with honest limits on campus, program level, entry tests, merit/live status, and medical (MDCAT) coverage.

Related ops allowlist: [scrape-v1.md](scrape-v1.md).

## Bottom line

**6 universities are scrape-active** — the only ones the tool automatically pulls from official pages:

- General: `nust`, `lums`, `fast-nuces`, `pieas`, `giki`, `iba`

Medical universities (UHS, NUMS) are **out of v1**. Inaccessible / flaky hosts are **removed from the catalog** (not kept as empty inactive cards): UET, Punjab University, COMSATS, Air University, Bahria, UCP. KMU is excluded by product decision.

**You cannot honestly promise “100% perfect dates”.** Sources are official; deterministic parsers cover the active set, with Groq only as a fallback. Every event keeps a `source_url`.

## Product taxonomy

| Field | Values |
|-------|--------|
| `event_type` | `registration_open`, `registration_deadline`, `entry_test`, `merit_list`, `other` |
| `admission_level` | `undergraduate`, `masters`, `phd`, `other` |
| `status` | `open`, `upcoming`, `closed`, `live` |
| Campus | `campus_city` / `campus_name` when the official text names them |
| Provenance | `source_url` |

Named tests (NET, LCAT, …) live in `universities.test_name` and event titles.

## Education stream → suggested unis

| Stream | Track | Preferred tests | Dream suggestions |
|--------|-------|-----------------|-------------------|
| FSC | Engineering | NET, GIKI, FAST, PIEAS | `nust`, `giki`, `fast-nuces`, `pieas` |
| ICS | Computing | NET, FAST, LCAT, IBA | `nust`, `fast-nuces`, `lums`, `iba` |
| ICOM | Business | LCAT, IBA | `lums`, `iba` |
| A Level / Other | user picks track | from track | same as track |

Free plan locks **one** dream university until upgrade.

## Medical coverage

None in v1. Not in catalog: UHS, NUMS, KMU, SZABMU, BUMHS, Sindh split boards.

## Honesty bar

Safe: dates sourced from official admissions URLs; `source_url` on events; only public scrapeable unis in catalog.

Unsafe: “100% guaranteed no wrong date” — LLM extraction and postponed-date fingerprints remain risks.
