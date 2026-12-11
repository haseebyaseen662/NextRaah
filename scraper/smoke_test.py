"""Local smoke check. This script never opens a network connection."""

from fetcher import clean_html

FIXTURE = """
<html>
  <head>
    <script>secret tracker</script>
    <style>.hidden { display: none; }</style>
  </head>
  <body>
    <nav>Ignore this navigation merit link <a href="/old-merit">nav merit</a></nav>
    <main>
      <h1>NUST admissions</h1>
      <p>The registration deadline is published on the admission page.</p>
      <a href="/admissions/merit-list">First merit list</a>
    </main>
    <footer>Footer schedule should be stripped</footer>
    <noscript>noscript notice</noscript>
  </body>
</html>
"""


def main() -> None:
    result = clean_html(FIXTURE, "https://nust.edu.pk/admissions/")
    print(result["content_hash"])
    for link in result["links"]:
        print(f"{link['text']} {link['href']}")


if __name__ == "__main__":
    main()
