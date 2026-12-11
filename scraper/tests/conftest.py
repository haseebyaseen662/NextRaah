import os

# Keep pytest output out of scraper.log: RunScraper tails that file after every
# run, so interleaved test lines would masquerade as real scraper progress.
os.environ.setdefault("SCRAPER_LOG_PATH", os.devnull)
