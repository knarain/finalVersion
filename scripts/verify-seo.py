"""Validate a completed Next.js export without executing client JavaScript."""
from pathlib import Path
from html.parser import HTMLParser
import json, sys, re, xml.etree.ElementTree as ET

environment = sys.argv[1]
output = Path(sys.argv[2])
pages = json.loads(Path("lib/seo-pages.json").read_text(encoding="utf8"))
site = "https://www.rashmiphotography.com"
class HTML(HTMLParser):
    def __init__(self, text):
        super().__init__()
        self.title = ""
        self.h1 = []
        self.meta = {}
        self.canonical = []
        self.links = []
        self.images = []
        self.json = []
        self.in_title = False
        self.in_h1 = False
        self.in_json = False
        self.buffer = ""
        self.ids = set()
        self.lang = None
        self.feed(text)
    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if a.get("id"): self.ids.add(a["id"])
        if tag == "html": self.lang = a.get("lang")
        if tag == "title": self.in_title = True
        if tag == "h1": self.in_h1 = True; self.buffer = ""
        if tag == "meta": self.meta[a.get("name") or a.get("property")] = a.get("content", "")
        if tag == "link" and a.get("rel") == "canonical": self.canonical.append(a["href"])
        if tag == "a": self.links.append(a.get("href", ""))
        if tag == "img": self.images.append(a)
        if tag == "script" and a.get("type") == "application/ld+json": self.in_json = True; self.buffer = ""
    def handle_data(self, data):
        if self.in_title: self.title += data
        if self.in_h1 or self.in_json: self.buffer += data
    def handle_endtag(self, tag):
        if tag == "title": self.in_title = False
        if tag == "h1": self.in_h1 = False; self.h1.append(self.buffer.strip())
        if tag == "script" and self.in_json:
            self.json.append(json.loads(self.buffer))
            self.in_json = False

targets = [("/", "Wedding Photographers in Hyderabad | Rashmi Photography")] + [
    ("/" + p["slug"] + "/", p["title"]) for p in pages]
parsed = {path: HTML(Path("out" + path + "index.html").read_text(encoding="utf8")) for path, _ in targets}
mapfile = Path("out/sitemap.xml")
urls = [x.text for x in ET.fromstring(mapfile.read_text()).iter() if x.tag.endswith("loc")]
assert set(urls) == (set(site + path for path, _ in targets) if environment == "production" else set())
previous = {}
backup = Path("E:/rashmi-photography-live/public_html")
for path, _ in targets:
    source = backup / path.strip("/") / "index.html"
    if source.exists():
        previous[path] = HTML(source.read_text(encoding="utf8")).title

records = []
for path, title in targets:
    p = parsed[path]
    assert p.title == title, (path, p.title)
    assert p.lang == "en-IN"
    assert len(p.h1) == 1, (path, p.h1)
    assert p.meta.get("description")
    assert p.canonical == [site + path], (path, p.canonical)
    assert p.meta["robots"] == ("noindex, nofollow" if environment == "staging" else "index, follow")
    assert p.meta["og:locale"] == "en_IN"
    assert p.meta["og:url"] == site + path
    assert p.meta["twitter:card"] == "summary_large_image"
    assert p.json and all(item.get("@context") == "https://schema.org" for item in p.json)
    internal = [url for url in p.links if url.startswith("/") or url.startswith("#")]
    for url in internal:
        route, _, anchor = url.partition("#")
        route = route.split("?")[0] or path
        file = Path("out") / route.lstrip("/")
        if not file.suffix: file = file / "index.html"
        assert file.is_file(), (path, url)
        if anchor:
            target = parsed.get(route) or HTML(file.read_text(encoding="utf8"))
            assert anchor in target.ids, (path, url)
    for image in p.images:
        assert image.get("alt"), (path, image)
        assert image.get("width") and image.get("height"), (path, image)
        src = image["src"]
        if src.startswith("/"): assert (Path("out") / src.lstrip("/")).is_file(), (path, src)
    for name in ["og:image", "twitter:image"]:
        src = p.meta[name]
        assert src.startswith(site + "/")
        assert (Path("out") / src.removeprefix(site + "/")).is_file()
    records.append({
        "page_url": site + path, "previous_title": previous.get(path, "New route"),
        "new_title": title, "meta_description": p.meta["description"],
        "canonical": p.canonical[0],
        "structured_data": [node["@type"] for obj in p.json for node in obj.get("@graph", [])],
        "indexability": p.meta["robots"], "internal_link_count": len(internal), "validation_result": "PASS"
    })
private = 0
for file in Path("out").rglob("*.html"):
    page = HTML(file.read_text(encoding="utf8"))
    protected = str(file).replace("\\", "/").startswith(("out/admin/", "out/login/", "out/albums/"))
    if environment == "staging" or protected:
        assert "noindex" in page.meta.get("robots", ""), file
        assert "nofollow" in page.meta.get("robots", ""), file
        private += 1
assert all("/" + p["slug"] + "/" in parsed["/"].links for p in pages)
robots = Path("out/robots.txt").read_text()
assert site + "/sitemap.xml" in robots
if environment == "staging": assert "Disallow: /" in robots
output.parent.mkdir(parents=True, exist_ok=True)
output.write_text(json.dumps({"environment":environment, "sitemap_url_count":len(urls), "restricted_html_count":private, "pages":records},indent=2),encoding="utf8")
print(environment, "PASS", len(records), "public pages;", len(urls), "sitemap URLs;", private, "restricted HTML files")
