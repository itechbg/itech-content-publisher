"""Public frontend smoke for an editor-approved WooCommerce fixture."""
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

url = os.environ["ICP_WOO_TEST_URL"]
with urllib.request.urlopen(url, timeout=30) as response:
    html = response.read().decode("utf-8", errors="replace")
    assert response.status == 200
parsed = Metadata()
parsed.feed(html)
assert "ICP SEO approved title" in parsed.title, parsed.title
assert "ICP SEO approved description for the visible product." in parsed.meta.get("description", []), parsed.meta.get("description")
print("PASS: public product title and description rendered after approval")
