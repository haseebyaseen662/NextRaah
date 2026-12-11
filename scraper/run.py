"""Run the admission scraper against the Laravel ingest API."""

from __future__ import annotations

import argparse

from extractor import main_from_env


def build_parser() -> argparse.ArgumentParser:
    parser = argparse.ArgumentParser(description="Fetch official admission pages and ingest changes.")
    parser.add_argument("--dry-run", action="store_true", help="Print content hashes and skip Groq and ingest.")
    parser.add_argument("--force", action="store_true", help="Call Groq even when the content hash is unchanged.")
    parser.add_argument("--university-slug", default=None, help="Limit the run to one seeded slug.")
    parser.add_argument(
        "--artifact-dir",
        default=None,
        help="Write page text and meta.json under this directory after a usable fetch.",
    )
    return parser


def main(argv: list[str] | None = None) -> None:
    args = build_parser().parse_args(argv)
    main_from_env(
        force=args.force,
        dry_run=args.dry_run,
        university_slug=args.university_slug,
        artifact_dir=args.artifact_dir,
    )


if __name__ == "__main__":
    main()
