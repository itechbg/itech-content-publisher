"""Public frontend check for the editor-approved article on a disposable site."""
import os
import urllib.request
from html.parser import HTMLParser

class Metadata(HTMLParser):
    def __init__(self):
        super().__init__()
        self.in_title = False
        self.title = ""
        self.meta = {}
    def handle_starttag(self, tag, attrs):
        if tag == "title":
            self.in_title = True
        if tag == "meta":
            attrs = dict(attrs)
            key = attrs.get("name") or attrs.get("property")
            if key:
                self.meta.setdefault(key, []).append(attrs.get("content", ""))
    def handle_endtag(self, tag):
        if tag == "title":
            self.in_title = False
    def handle_data(self, data):
        if self.in_title:
            self.title += data

with urllib.request.urlopen(os.environ["ICP_ARTICLE_TEST_URL"], timeout=30) as response:
    assert response.status == 200
    html = response.read().decode("utf-8", errors="replace")
parsed = Metadata()
parsed.feed(html)
assert "SEO заглавие" in parsed.title, (parsed.title, parsed.meta.get("og:title"), parsed.meta.get("description"), "Rank Math" in html)
assert "Описание" in parsed.meta.get("description", []), parsed.meta.get("description")
print("PASS: public article SEO title and description rendered after editor approval")
