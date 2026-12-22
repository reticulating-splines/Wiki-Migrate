"""
PmWiki -> neutral content tree.

Reads a PmWiki `wiki.d` directory and produces, for every real page, a tree of
block and inline nodes that knows nothing about WordPress. Serializers (see
gutenberg.py) turn that tree into a target format.

Block nodes (dicts with a "t" key):
  heading   {level, c:[inline]}
  para      {c:[inline], align?}
  list      {ordered, items:[{c:[inline], sub:[list]?}]}
  image     {src, align?, caption:[inline]?, href?}
  sep       {}
  group     {style, children:[block], title?}
  columns   {cols:[[block]], style?}
  include   {page, start?, end?}
  pre       {text}

Inline nodes:
  text {v} | strong {c} | em {c} | small {c} | big {c} | color {color, c}
  link {href, c}  (href is a Ref)  | img {src} | br | anchor {name}

A Ref is a dict: {"kind": "page"|"upload"|"url"|"anchor", ...}
"""
from __future__ import annotations

import html
import os
import re
from dataclasses import dataclass, field

IMG_EXT = (".jpg", ".jpeg", ".png", ".gif", ".webp")

SKIP_GROUPS = {"Site", "SiteAdmin", "PmWiki", "Main"}
SKIP_NAMES = {"RecentChanges", "GroupHeader", "GroupFooter", "GroupAttributes", "AllRecentChanges"}

# Site context. A site is one or more PmWiki installs ("wikis"), each served
# under a URL prefix ("" for /wiki/wiki.php, "oven" for /oven/wiki/wiki.php).
# Page keys are "Group.Name" in the unprefixed wiki and "prefix:Group.Name"
# elsewhere. Parsing is single-threaded, so the current wiki is module state.
SITE = {"hosts": [], "wikis": {"": {"default_group": "Main"}}, "intermap": {}, "fields": {}, "static_root": None}
CURRENT = {"wiki": ""}


def configure(hosts, wikis, intermap=None, static_root=None):
    """hosts: ["example.ca"]; wikis: {prefix: {"default_group": ...}};
    intermap: {"Gardens-Uploads": "/gardens/wiki/uploads/", ...} (PmWiki InterMap
    entries pointing at this site); static_root: the source folder, so links to
    plain files on the site (photo and PDF folders) can be imported as media."""
    SITE["hosts"] = [h.lower().removeprefix("www.") for h in hosts]
    SITE["wikis"] = wikis
    SITE["intermap"] = {k.lower(): v for k, v in (intermap or {}).items()}
    SITE["static_root"] = static_root
    # Field-Pages: /gardens/wiki/wiki.d/  ->  field "gardens" is wiki prefix "gardens"
    SITE["fields"] = {}
    for k, v in SITE["intermap"].items():
        m = re.match(r"^/(?:(.+?)/)?wiki/wiki\.d/?$", v)
        if k.endswith("-pages") and m and (m.group(1) or "").lower() in wikis:
            SITE["fields"][k[:-6]] = (m.group(1) or "").lower()


def read_intermap(paths) -> dict:
    """Collect 'Name:  /path/' lines from InterMap pages and farmmap.txt files."""
    out = {}
    for path in paths:
        if not os.path.exists(path):
            continue
        if os.path.basename(path).endswith(".txt"):
            text = _decode(open(path, "rb").read())
        else:
            text = read_pagefile(path).get("text", "")
        for m in re.finditer(r"^\s*([A-Za-z][\w]*-[A-Za-z][\w-]*):\s+(\S+)\s*$", text, re.M):
            out.setdefault(m.group(1), m.group(2))
    return out


def set_wiki(prefix: str):
    CURRENT["wiki"] = prefix


def pkey(wiki: str, name: str) -> str:
    return f"{wiki}:{name}" if wiki else name


def split_key(key: str) -> tuple[str, str]:
    return tuple(key.split(":", 1)) if ":" in key else ("", key)


def upload_key(wiki: str, path: str) -> str:
    return ("upload:" + (f"{wiki}/" if wiki else "") + path).lower()


# --------------------------------------------------------------------------
# Loading
# --------------------------------------------------------------------------
@dataclass
class Page:
    name: str            # page key: Group.Name or prefix:Group.Name
    group: str
    pname: str
    text: str
    time: int
    author: str
    title: str | None = None
    private: bool = False
    wiki: str = ""
    blocks: list = field(default_factory=list)


def _decode(b: bytes) -> str:
    try:
        return b.decode("utf-8")
    except UnicodeDecodeError:
        return b.decode("cp1252", "replace")


def _unescape(s: str) -> str:
    return s.replace("%0a", "\n").replace("%3c", "<").replace("%25", "%")


def read_pagefile(path: str) -> dict:
    out = {}
    with open(path, "rb") as fh:
        for raw in fh:
            raw = raw.rstrip(b"\n")
            if b"=" not in raw:
                continue
            k, v = raw.split(b"=", 1)
            k = k.decode("latin-1")
            if ":" in k:  # history entries (diff:..., author:...)
                continue
            out[k] = _unescape(_decode(v))
    return out


PAGEFILE = re.compile(r"^[A-Z0-9][\w-]*\.[A-Z0-9][\w-]*$")


def load_pages(wikid: str, wiki: str = "") -> dict[str, Page]:
    pages: dict[str, Page] = {}
    private_groups = set()
    files = os.listdir(wikid)
    for f in files:
        if f.endswith(".GroupAttributes"):
            d = read_pagefile(os.path.join(wikid, f))
            if d.get("passwdread"):
                private_groups.add(f.split(".")[0])
    site_attr = os.path.join(wikid, "SiteAdmin.SiteAttributes")
    for f in sorted(files):
        if not PAGEFILE.match(f):
            continue
        group, pname = f.split(".", 1)
        if group in SKIP_GROUPS or pname in SKIP_NAMES or group.startswith(("XX", "Xx", "OLD")):
            continue
        d = read_pagefile(os.path.join(wikid, f))
        text = d.get("text", "")
        if not text.strip():
            continue
        p = Page(
            name=pkey(wiki, f), group=group, pname=pname, text=text,
            time=int(d.get("time", "0") or 0), author=d.get("author", ""),
            private=group in private_groups or bool(d.get("passwdread")), wiki=wiki,
        )
        p.ctime = int(d.get("ctime", p.time) or p.time)
        m = re.search(r"\(:title\s+(.*?):\)", text)
        if m:
            p.title = m.group(1).strip()
        pages[p.name] = p
    return pages


# --------------------------------------------------------------------------
# Names
# --------------------------------------------------------------------------
def spaced(name: str) -> str:
    s = re.sub(r"(?<=[a-z])(?=[A-Z0-9])|(?<=[0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])", " ", name)
    return s.strip()


def kebab(name: str) -> str:
    s = spaced(name).lower()
    s = re.sub(r"[^a-z0-9]+", "-", s)
    return s.strip("-")


def normalize_pagename(target: str, current_group: str, wiki: str | None = None) -> str | None:
    """Turn a PmWiki link target into a page key (or None)."""
    wiki = CURRENT["wiki"] if wiki is None else wiki
    t = target.strip()
    t = re.sub(r"#.*$", "", t)
    t = re.sub(r"[?&].*$", "", t)
    if not t:
        return None
    t = t.replace("/", ".")
    def cap(w):
        return w[:1].upper() + w[1:]
    if "." in t:
        g, n = t.split(".", 1)
    else:
        g, n = current_group, t
    g = "".join(cap(w) for w in re.split(r"[\s_]+", g) if w)
    n = "".join(cap(w) for w in re.split(r"[\s_]+", n) if w)
    g = re.sub(r"[^\w-]", "", g)
    n = re.sub(r"[^\w-]", "", n)
    if not n:
        n = "FrontPage"
    if not g:
        return None
    return pkey(wiki, f"{g}.{n}")


# --------------------------------------------------------------------------
# URL classification
# --------------------------------------------------------------------------
LEGACY_PATH = re.compile(
    r"^/(?:(?P<prefix>[\w/-]+?)/)?wiki/(?:(?P<up>uploads/(?P<file>.+))|wiki\.php(?:(?:\?n=|\?pagename=|/)(?P<page>[\w./ -]+))?(?P<rest>[?&#].*)?)$",
    re.I,
)


def _upload_ref(wiki: str, path: str, current_group: str = "") -> dict:
    path, _, anchor = path.partition("#")
    if current_group and "/" not in path:
        path = f"{current_group}/{path}"
    ref = {"kind": "upload", "wiki": wiki, "path": path}
    if anchor:
        ref["anchor"] = anchor
    return ref


def _site_path(path: str, current_group: str) -> dict | None:
    m = LEGACY_PATH.match(path)
    if not m:
        return None
    prefix = (m.group("prefix") or "").lower()
    if prefix not in SITE["wikis"]:
        if prefix == "" and len(SITE["wikis"]) == 1:
            prefix = next(iter(SITE["wikis"]))
        elif prefix and "" in SITE["wikis"]:
            return None  # some other folder on the host
        elif prefix:
            return None
    if m.group("up"):
        return _upload_ref(prefix, m.group("file"))
    page = m.group("page")
    if not page:
        dg = SITE["wikis"][prefix].get("default_group", "Main")
        return {"kind": "page", "page": pkey(prefix, f"{dg}.FrontPage")}
    ref = {"kind": "page", "page": normalize_pagename(page, SITE["wikis"][prefix].get("default_group", "Main"), prefix)}
    rest = m.group("rest") or ""
    if "#" in rest:
        ref["anchor"] = rest.split("#", 1)[1]
    return ref


STATIC_EXT = IMG_EXT + (".pdf", ".doc", ".docx", ".xls", ".xlsx", ".ppt", ".pptx", ".rtf", ".txt",
                        ".mp3", ".mp4", ".mov", ".htm", ".html", ".csv", ".zip")


def _static_file(path: str) -> dict | None:
    """A plain file on the site (not a wiki upload) that exists in the source."""
    root = SITE.get("static_root")
    if not root:
        return None
    rel = re.sub(r"[?#].*$", "", path).lstrip("/")
    from urllib.parse import unquote
    rel = unquote(rel)
    if not rel or ".." in rel or not rel.lower().endswith(STATIC_EXT):
        return None
    if os.path.isfile(os.path.join(root, rel)):
        return {"kind": "file", "path": rel}
    return None


def intermap_ref(u: str, current_group: str) -> dict | None:
    m = re.match(r"^([A-Za-z][\w]*-[A-Za-z][\w-]*):(.*)$", u.strip())
    if not m:
        return None
    base = SITE["intermap"].get(m.group(1).lower())
    if base is None:
        return None
    rest = m.group(2).strip()
    if m.group(1).lower().endswith(("-wiki", "-pages")):
        field = m.group(1).lower().rsplit("-", 1)[0]
        wiki = SITE["fields"].get(field)
        if wiki is not None:
            dg = SITE["wikis"][wiki].get("default_group", "Main")
            pn = normalize_pagename(rest, dg, wiki)
            if pn:
                return {"kind": "page", "page": pn}
    path = base + rest if base.startswith("/") else None
    if not path:
        return {"kind": "url", "url": base + rest}
    r = _site_path(path, current_group) or _static_file(path)
    if r:
        return r
    host = SITE["hosts"][0] if SITE["hosts"] else ""
    return {"kind": "url", "url": f"https://{host}{path}" if host else path}


def classify_url(url: str, current_group: str) -> dict:
    wiki = CURRENT["wiki"]
    u = url.strip()
    if "&" in u:  # authors pasted URLs with &amp; / &#40; in them; browsers decoded these
        u = re.sub(r"[\u200b-\u200f\u2028\u2029\u2060\ufeff]", "", html.unescape(u)).strip()
    im = intermap_ref(u, current_group) if SITE["intermap"] else None
    if im:
        return im
    if u.startswith("Uploads:") or u.startswith("Attach:"):
        path = u.split(":", 1)[1].strip()
        return _upload_ref(wiki, path, current_group)
    if u.startswith("Path:"):
        u = u[5:].strip()
        if not u.startswith("/"):
            u = "/" + u
        r = _site_path(u, current_group)
        return r or {"kind": "url", "url": u}
    if u.startswith("mailto:"):
        return {"kind": "url", "url": u}
    m = re.match(r"https?://(?:www\.)?([^/:?#]+)(?::\d+)?(/[^#]*)?(#.*)?$", u, re.I)
    if m and m.group(1).lower() in SITE["hosts"]:
        path = m.group(2) or "/"
        r = _site_path(path, current_group)
        if r:
            if m.group(3) and r["kind"] in ("page", "upload"):
                r["anchor"] = m.group(3)[1:]
            return r
        if path in ("/", "/index.html", "/index.php"):
            return {"kind": "home"}
        return _static_file(path) or {"kind": "url", "url": u}
    if re.match(r"https?://", u, re.I):
        return {"kind": "url", "url": u}
    if u.startswith("/"):
        r = _site_path(u, current_group) or _static_file(u)
        return r or {"kind": "url", "url": u}
    if u.startswith("#"):
        return {"kind": "anchor", "anchor": u[1:]}
    pn = normalize_pagename(u, current_group)
    if not pn:
        return {"kind": "url", "url": u}
    ref = {"kind": "page", "page": pn}
    if "#" in u:
        ref["anchor"] = u.split("#", 1)[1]
    return ref


def is_image_ref(ref: dict) -> bool:
    if ref["kind"] in ("upload", "file"):
        return ref["path"].lower().endswith(IMG_EXT)
    if ref["kind"] == "url":
        return ref["url"].lower().split("?")[0].endswith(IMG_EXT)
    return False


# --------------------------------------------------------------------------
# Inline parsing
# --------------------------------------------------------------------------
COLORS = {
    "blue": "blue", "hot": "hot", "red": "hot", "purple": "purple",
    "green": "green", "maroon": "maroon",
}

INLINE_RE = re.compile(
    r"""
    (?P<escape>\[=(?P<escv>.*?)=\])
  | (?P<link>\[\[(?P<linkv>.*?)\]\])
  | (?P<bi>''''')
  | (?P<b>''')
  | (?P<i>'')
  | (?P<smallo>\[-{1,3}) | (?P<smallc>-{1,3}\])
  | (?P<bigo>\[\+{1,3}) | (?P<bigc>\+{1,3}\])
  | (?P<br>\\\\\\?)
  | (?P<style>%(?P<stylev>[a-zA-Z][\w\s=#'".:,;()-]*?|)%)
  | (?P<upload>(?:Uploads|Attach|Path|[A-Z][A-Za-z0-9]*-[A-Z][A-Za-z0-9-]*):[^\s|\]'"<>%(]+)
  | (?P<url>(?:https?|mailto):[^\s|\]'"<>%]+)
  | (?P<code>@@(?P<codev>.*?)@@)
    """,
    re.X,
)

TOGGLES = {"b": "strong", "i": "em"}


class InlineParser:
    def __init__(self, group: str):
        self.group = group

    def parse(self, s: str) -> list:
        root = {"t": "root", "c": []}
        stack = [root]
        pending_newwin = False

        def cur():
            return stack[-1]["c"]

        def open_(t, **kw):
            n = {"t": t, "c": [], **kw}
            cur().append(n)
            stack.append(n)

        def close(t):
            for i in range(len(stack) - 1, 0, -1):
                if stack[i]["t"] == t:
                    del stack[i:]
                    return True
            return False

        def text(v):
            if not v:
                return
            if "&" in v:  # PmWiki passed HTML entities (&eacute; &#8203;) straight to the browser
                v = html.unescape(v)
            c = cur()
            if c and c[-1]["t"] == "text":
                c[-1]["v"] += v
            else:
                c.append({"t": "text", "v": v})

        pos = 0
        for m in INLINE_RE.finditer(s):
            text(s[pos:m.start()])
            pos = m.end()
            g = m.lastgroup
            if g == "escape":
                text(m.group("escv"))
            elif g == "code":
                text(m.group("codev"))
            elif g == "link":
                cur().append(self._link(m.group("linkv")))
            elif g == "bi":
                if not close("em"):
                    open_("strong"); open_("em")
                else:
                    close("strong")
            elif g in TOGGLES:
                t = TOGGLES[g]
                if not close(t):
                    open_(t)
            elif g == "smallo":
                open_("small")
            elif g == "smallc":
                if not close("small"):
                    text(m.group())
            elif g == "bigo":
                open_("big")
            elif g == "bigc":
                if not close("big"):
                    text(m.group())
            elif g == "br":
                cur().append({"t": "br"})
            elif g == "style":
                v = (m.group("stylev") or "").strip()
                words = v.split()
                if not words:  # %% closes styles
                    close("color")
                    continue
                w0 = words[0].lower()
                if w0 == "newwin":
                    pending_newwin = True
                elif w0 in COLORS:
                    close("color")
                    open_("color", color=COLORS[w0])
                elif w0.startswith("color="):
                    close("color")
                    open_("color", color=w0.split("=", 1)[1].strip("'\""))
                # center/lfloat/rfloat/block/img/item etc. are layout-only here
            elif g == "upload":
                if "{$" in m.group():
                    continue  # a skin/page variable path (e.g. {$SkinDirUrl}/magnify.gif)
                pfx = m.group().split(":", 1)[0]
                if pfx not in ("Uploads", "Attach", "Path") and pfx.lower() not in SITE["intermap"]:
                    text(m.group())
                    continue
                ref = classify_url(m.group(), self.group)
                if is_image_ref(ref):
                    cur().append({"t": "img", "src": ref})
                else:
                    cur().append({"t": "link", "href": ref, "c": [{"t": "text", "v": m.group().split(":", 1)[1].split("/")[-1]}]})
            elif g == "url":
                u = m.group().rstrip(".,;)")
                tail = m.group()[len(u):]
                ref = classify_url(u, self.group)
                if is_image_ref(ref):
                    cur().append({"t": "img", "src": ref})
                else:
                    cur().append({"t": "link", "href": ref, "c": [{"t": "text", "v": ref.get("url") or html.unescape(u)}]})
                text(tail)
        text(s[pos:])
        return root["c"]

    def _link(self, v: str) -> dict:
        v = v.strip()
        cm = re.match(r"^!([\w-]+)$", v)
        if cm:  # [[!Name]] is a category link
            return {"t": "link", "href": {"kind": "page", "page": pkey(CURRENT["wiki"], f"Category.{cm.group(1)}")},
                    "c": [{"t": "text", "v": spaced(cm.group(1))}]}
        if v.startswith("#") and "|" not in v and " " not in v:
            return {"t": "anchor", "name": v[1:]}
        if "|" in v:
            target, label = v.split("|", 1)
        elif "->" in v:
            label, target = v.split("->", 1)
        else:
            target, label = v, None
        target, label = target.strip(), (label.strip() if label is not None else None)
        # (http://)www.foo -> display hides the parenthesised part
        disp_default = re.sub(r"\(.*?\)", "", target)
        target = target.replace("(", "").replace(")", "")
        if re.match(r"www\.", target):
            target = "http://" + target
        ref = classify_url(target, self.group)
        if label is None:
            if ref["kind"] == "page":
                label_nodes = [{"t": "pagetitle", "page": ref["page"]}]
            elif ref["kind"] == "upload" and is_image_ref(ref):
                return {"t": "img", "src": ref}
            else:
                label_nodes = [{"t": "text", "v": html.unescape(disp_default)}]
        elif label in ("+", "!+"):
            label_nodes = [{"t": "pagetitle", "page": ref.get("page"), "group": label == "!+"}]
        else:
            # label might itself be an image: [[Uploads:x.pdf|Uploads:x.jpg]]
            lref = classify_url(label, self.group) if re.match(r"(Uploads|Attach|Path):|https?://\S+\.(jpe?g|png|gif)$", label, re.I) else None
            if lref and is_image_ref(lref):
                return {"t": "img", "src": lref, "href": ref}
            label_nodes = self.parse(label)
        return {"t": "link", "href": ref, "c": label_nodes}


# --------------------------------------------------------------------------
# Block parsing
# --------------------------------------------------------------------------
DIRECTIVE_LINE = re.compile(r"^\s*\(:([\w/-]+)\s*(.*?):\)\s*$")
GROUP_OPEN = {
    "letter": "letter",
    "announce-block": "announce",
    "document-block": "document",
}
GROUP_CLOSE = {"/letter": "letter", "/announce": "announce", "/document": "document",
               "letterend": "letter", "announceend": "announce", "documentend": "document"}
IMG_LINE = re.compile(
    r"""^%(?:block\s+)?(?P<cls>[lr]?frame|lfloat|rfloat|center|img[^%]*)%\s*
        (?P<src>(?:Uploads|Attach|Path|[A-Z][A-Za-z0-9]*-[A-Z][A-Za-z0-9-]*):[^\s%(|]+|https?://\S+?\.(?:jpe?g|png|gif))\s*
        (?:\|\s*(?P<cap>.*))?$""",
    re.X | re.I,
)


class BlockParser:
    def __init__(self, page: Page):
        self.page = page
        self.inl = InlineParser(page.group)

    # Pre-process: strip things that never render
    def _prep(self, text: str) -> list[str]:
        t = text.replace("\r", "")
        # A hidden conditional runs to the next (:if...:) of any kind, as in PmWiki
        # (authors also wrote "(:if end:)" and "(:ifend:)").
        t = re.sub(r"\(:if\s+(?:false|auth\s+\w+)\s*:\).*?(?=\(:if|\Z)", "", t, flags=re.S | re.I)
        t = re.sub(r"\(:if[^:]*:\)", "", t, flags=re.I)
        t = re.sub(r"\(:ifend:\)", "", t, flags=re.I)
        t = re.sub(r"^(\s*)>>[^<\n]*<<[ \t]*(?=\S)", r"\1", t, flags=re.M)  # >>style<< text
        t = re.sub(r"\(:(title|description|keywords|input|comment|noleft|noright|nogroupheader|notitle|toc|notoc|quicktoc)[^)]*?:\)", "", t)
        t = re.sub(r"\[\[<<\]\]", "\n", t)
        t = re.sub(r"\[(?:-{1,6}|\+{1,6})\]", "", t)  # empty [--] / [++] caption placeholders
        t = re.sub(r"\[\[([^\]|]+)\|\[(\+\+?|--?)([^\]]*)\]\](\+\+?|--?)\]", r"[\2[[\1|\3]]\4]", t)
        # search boxes -> one search block
        t = re.sub(r"\(:(googlesearch|wikisearch|searchbox)[^)\n]*?:\)", "\n(:celos-search:)\n", t)
        t = re.sub(r"\(:/?imagebox[^)\n]*?:\)", "\n", t)
        t = re.sub(r"""\(:scriptedlink\b[^)\n]*?text=(['"])(.*?)\1[^)\n]*?:\)""", r"\2", t)
        # a block directive that starts a line with text after it: split the line
        t = re.sub(r"^(\s*\(:(?:block-divider|block-spacer|item-divider|announce-block|document-block|letter|/letter|/announce|/document|pane|paneend|cell|cellnr|tableend|crossbar-\w+|/crossbar|sidebar-[\w-]+|/sidebar|html|htmlend)[^)\n]*?:\))[ \t]*(\S)", r"\1\n\2", t, flags=re.M)
        # a box/table/tab closer typed at the end of a text line still closes it
        t = re.sub(r"(?<=\S)[ \t]*(\(:(?:/announce|/letter|/document|/sidebar|/crossbar|tableend|paneend|tabsend|htmlend)\s*:\))", r"\n\1", t)
        t = re.sub(r"(?<=\S)[ \t]*\(:[\w/-]+[^)\n]*?:\)", "", t)
        t = re.sub(r"(?<!')'{4}(?!')", "", t)  # emphasis left empty once a directive inside it is gone
        # [[''[-target|label-]'']]: formatting typed inside the link brackets goes outside them
        t = re.sub(r"\[\[((?:''+|\[[-+]{1,2})+)([^|\]]+)\|([^\]]*?)((?:[-+]{1,2}\]|''+)+)\]\]", r"\1[[\2|\3]]\4", t)
        t = re.sub(r"\[@(.*?)@\]", lambda m: "[=" + m.group(1) + "=]", t, flags=re.S)
        # join continuation lines ending with a single backslash
        t = re.sub(r"(?<!\\)\\\n", " ", t)
        return t.split("\n")

    def parse(self) -> list:
        lines = self._prep(self.page.text)
        root = {"children": []}
        stack = [root]
        para: list[str] = []
        listbuf: list[str] = []
        tablebuf: list[str] = []
        htmlbuf: list[str] | None = None

        def out():
            top = stack[-1]
            if top.get("t") == "columns":  # content before the first (:cell:)
                if not top["rows"]:
                    top["rows"].append([])
                cell = {"t": "cell", "children": []}
                top["rows"][-1].append(cell)
                stack.append(cell)
                return cell["children"]
            return top["children"]

        def flush_para():
            nonlocal para
            if para:
                txt = " ".join(l.strip() for l in para).strip()
                para = []
                if txt:
                    self._emit_para(txt, out())

        def flush_list():
            nonlocal listbuf
            if listbuf:
                out().append(self._list(listbuf))
                listbuf = []

        def flush_table():
            nonlocal tablebuf
            if tablebuf:
                t = self._table(tablebuf)
                if t:
                    out().append(t)
                tablebuf = []

        def flush():
            flush_para(); flush_list(); flush_table()

        def push(node):
            out().append(node)
            stack.append(node)

        def pop(pred):
            for i in range(len(stack) - 1, 0, -1):
                if pred(stack[i]):
                    del stack[i:]
                    return

        for line in lines:
            raw = line.rstrip()
            if htmlbuf is not None:  # inside (:html:) ... (:htmlend:)
                if re.match(r"^\s*\(:htmlend:\)\s*$", raw):
                    h = "\n".join(htmlbuf).strip()
                    if h:
                        out().append({"t": "html", "html": h})
                    htmlbuf = None
                else:
                    htmlbuf.append(raw)
                continue
            dm = DIRECTIVE_LINE.match(raw)
            if dm:
                name, args = dm.group(1).lower(), dm.group(2)
                flush()
                if name == "block-spacer":  # the wiki's spacer started the next part below any floated photos
                    out().append({"t": "clear"})
                    continue
                if name == "celos-search":
                    if not getattr(self, "_searched", False):
                        out().append({"t": "search"})
                        self._searched = True
                    continue
                if name in ("block-divider", "section-divider", "section-divider-low", "item-divider"):
                    out().append({"t": "sep"})
                elif name == "html":
                    htmlbuf = []
                elif name == "slideshow":
                    push({"t": "group", "style": "slideshow", "children": [], "_n": 0})
                elif name == "slide":
                    show = next((n for n in reversed(stack) if n.get("style") == "slideshow"), None)
                    if show is not None:
                        show["_n"] += 1
                    # a slideshow shows its first slide; the rest were rotating alternates
                    push({"t": "group", "style": "skip" if show is not None and show["_n"] > 1 else "slide", "children": []})
                elif name == "slideend":
                    pop(lambda n: n.get("style") in ("slide", "skip"))
                elif name == "slideshowend":
                    pop(lambda n: n.get("style") == "slideshow")
                elif name.startswith("crossbar-"):
                    push({"t": "group", "style": "crossbar", "variant": name.split("-", 1)[1], "children": []})
                elif name == "/crossbar":
                    pop(lambda n: n.get("style") == "crossbar")
                elif re.match(r"sidebar-(left|right)-(narrow|medium|wide)$", name):
                    side, width = name.split("-")[1:]
                    push({"t": "group", "style": f"sidebar-{side}", "variant": width, "children": []})
                elif name == "/sidebar":
                    pop(lambda n: str(n.get("style", "")).startswith("sidebar-"))
                elif name == "includefieldpage":
                    m = re.match(r"field=(\S+)\s+([\w./-]+)(?:#(\w*)(?:#(\w*))?)?", args.strip())
                    if m:
                        wiki = SITE["fields"].get(m.group(1).lower())
                        if wiki is not None:
                            dg = SITE["wikis"][wiki].get("default_group", "Main")
                            out().append({"t": "include", "page": normalize_pagename(m.group(2), dg, wiki),
                                          "start": m.group(3) or None, "end": m.group(4) or None})
                elif name == "pagelist":
                    a = dict(re.findall(r"(\w+)=(\"[^\"]*\"|'[^']*'|\S+)", args))
                    a = {k: v.strip("'\"") for k, v in a.items()}
                    if not ({"trail", "request", "req", "count", "order"} & set(a)):
                        out().append({"t": "pagelist", "args": a, "wiki": CURRENT["wiki"],
                                      "current": self.page.name})
                elif name in ("thumblist", "thumbgallery"):
                    a = dict(re.findall(r"(\w+)=(\S+)", args))
                    out().append({"t": "gallery", "wiki": CURRENT["wiki"],
                                  "group": a.get("group", self.page.group).strip("'\"")})
                elif name == "includeurl":
                    u = args.strip().split()[0] if args.strip() else ""
                    if u:
                        label = "Map (opens Google Maps)" if "maps.google" in u else u
                        out().append({"t": "para", "c": [{"t": "link", "href": {"kind": "url", "url": u.replace("&output=embed", "")},
                                                           "c": [{"t": "text", "v": label}]}]})
                elif name in GROUP_OPEN:
                    push({"t": "group", "style": GROUP_OPEN[name], "children": []})
                elif name in GROUP_CLOSE:
                    pop(lambda n: n.get("style") == GROUP_CLOSE[name])
                elif name == "tabs":
                    labels = re.match(r"""(['"])(.*?)\1""", args)
                    labels = [x.strip() for x in labels.group(2).split(",")] if labels else []
                    push({"t": "group", "style": "tabs", "labels": labels, "children": [], "_pane": 0})
                elif name == "pane":
                    tabs = next((n for n in reversed(stack) if n.get("style") == "tabs"), None)
                    title = None
                    if tabs is not None and tabs["_pane"] < len(tabs["labels"]):
                        title = tabs["labels"][tabs["_pane"]]
                        tabs["_pane"] += 1
                    push({"t": "group", "style": "pane", "title": title, "children": []})
                elif name == "paneend":
                    pop(lambda n: n.get("style") == "pane")
                elif name == "tabsend":
                    pop(lambda n: n.get("style") == "tabs")
                elif name == "table":
                    push({"t": "columns", "style": args, "rows": [], "children": None})
                elif name in ("cellnr", "cell"):
                    tbl = next((n for n in reversed(stack) if n.get("t") == "columns"), None)
                    if tbl is None:
                        continue
                    pop(lambda n: n.get("t") == "cell")
                    if name == "cellnr" or not tbl["rows"]:
                        tbl["rows"].append([])
                    cell = {"t": "cell", "children": []}
                    tbl["rows"][-1].append(cell)
                    stack.append(cell)
                elif name == "tableend":
                    pop(lambda n: n.get("t") == "columns")
                elif name in ("include", "includepage"):
                    m = re.match(r"([\w./]+)(?:#(\w*)(?:#(\w*))?)?", args.strip())
                    if m:
                        out().append({"t": "include",
                                      "page": normalize_pagename(m.group(1), self.page.group),
                                      "start": m.group(2) or None, "end": m.group(3) or None})
                elif re.match(r"div\d*(end)?$", name):
                    pass  # layout wrappers; content flows through
                elif name.startswith("imagebox") or name.startswith("sidebar"):
                    pass
                else:
                    pass  # unknown directive: drop silently
                continue

            stripped = raw.strip()
            if stripped.startswith("||"):
                flush_para(); flush_list()
                tablebuf.append(stripped)
                continue
            if tablebuf:
                flush_table()
            if not stripped:
                flush()
                continue
            # wikistyle block markers >>class<< and >><<
            if re.match(r"^>>[^<]*<<$", stripped):
                flush()
                continue
            if stripped.startswith(("*", "#")) and re.match(r"^[*#]+\s*\S", stripped):
                flush_para()
                listbuf.append(stripped)
                continue
            if listbuf and not re.match(r"^[*#]", stripped):
                flush_list()
            hm = re.match(r"^(!{1,6})\s*(.*)$", stripped)
            if hm:
                flush()
                content = hm.group(2).strip()
                dv = re.match(r"^%block\s+section-?divider-?([a-z]*)[^%]*%", content, re.I)
                hv = None if dv else re.match(r"^%block\s+(home-header|[^%]*background-color)[^%]*%", content, re.I)
                content = re.sub(r"^%[^%]*%", "", content)
                if content:
                    node = {"t": "heading", "level": len(hm.group(1)), "c": self.inl.parse(content)}
                    if dv:
                        d = dv.group(1).lower()
                        node["divider"] = d if d in ("major", "high", "mid", "low") else "low"
                    elif hv:  # Dufferin home page: maroon title bars and yellow-highlighted headings
                        node["divider"] = "home" if hv.group(1).lower() == "home-header" else "highlight"
                    out().append(node)
                continue
            if re.match(r"^-{4,}\s*$", stripped):
                flush()
                out().append({"t": "sep"})
                continue
            im = IMG_LINE.match(stripped)
            if im:
                flush()
                out().append(self._image(im))
                continue
            if raw.startswith(" ") and not para and len(stripped) > 0 and raw[:2] != "  " and False:
                pass
            # paragraph-level style prefixes like "%center%" or "->"
            para.append(stripped)
        flush()
        return self._finalize(root["children"])

    def _table(self, lines: list[str]) -> dict | None:
        rows = []
        for l in lines:
            if re.match(r"^\|\|[^|]*$", l):  # "||border=1": table attributes
                continue
            body = l[2:]
            body = re.sub(r"\|\|\s*$", "", body)
            row, span = [], 1
            for part in body.split("||"):
                if part == "":
                    span += 1  # "||||": the next cell spans an extra column
                    continue
                head = part.startswith("!")
                txt = (part[1:] if head else part).strip()
                align = None
                if part.startswith(" ") and part.endswith(" ") and txt:
                    align = "center"
                elif part.endswith(" ") is False and part.startswith(" ") and txt:
                    align = "right"
                cell = {"head": head, "c": self.inl.parse(txt)}
                if span > 1:
                    cell["span"] = span
                    span = 1
                if align:
                    cell["align"] = align
                row.append(cell)
            if span > 1 and row:
                row[-1]["span"] = row[-1].get("span", 1) + span - 1
            if row:
                rows.append(row)
        return {"t": "table", "rows": rows} if rows else None

    def _image(self, m) -> dict:
        cls = m.group("cls").lower()
        align = "right" if cls in ("rframe", "rfloat") else "left" if cls in ("lframe", "lfloat") else \
            "center" if cls == "center" else None
        ref = classify_url(m.group("src"), self.page.group)
        cap = (m.group("cap") or "").strip()
        cap = re.sub(r"^%[^%]*%", "", cap).strip()
        node = {"t": "image", "src": ref, "align": align}
        if cap:
            node["caption"] = self.inl.parse(cap)
        return node

    def _emit_para(self, txt: str, out: list):
        align = None
        m = re.match(r"^%(center|right|left)%\s*", txt, re.I)
        if m:
            align = m.group(1).lower()
            txt = txt[m.end():]
        txt = re.sub(r"^-+[<>]\s*", "", txt)  # PmWiki indents (->, -->, -<)
        # %block rframe% applied to a paragraph that starts with an image
        bm = re.match(r"^%(?:block\s+)?([lr]?frame|[lr]float|center)(?:\s[^%]*)?%\s*", txt) \
            or re.match(r"^()(?=\[\[[^|\]]+\|\s*(?:Uploads|Attach|Path|[A-Z][A-Za-z0-9]*-[A-Za-z][\w-]*):[^\]]+\]\]\s*\|)", txt)
        if bm:
            # [%block rframe%][[target|Uploads:pic.jpg]] | caption  -> linked, captioned image
            lm = re.match(r"^\[\[([^|\]]+)\|\s*((?:Uploads|Attach|Path|[A-Z][A-Za-z0-9]*-[A-Za-z][\w-]*):[^\]\s|]+|https?://\S+?\.(?:jpe?g|png|gif))\s*\]\]\s*(?:\|\s*(.*))?$",
                          txt[bm.end():], re.I)
            if lm and is_image_ref(classify_url(lm.group(2), self.page.group)):
                cls = (bm.group(1) or "").lower()
                node = {"t": "image", "src": classify_url(lm.group(2), self.page.group),
                        "align": "right" if cls in ("rframe", "rfloat") else "left" if cls in ("lframe", "lfloat") else "center" if cls == "center" else None,
                        "href": classify_url(lm.group(1).strip().replace("(", "").replace(")", ""), self.page.group)}
                cap = re.sub(r"^%[^%]*%", "", (lm.group(3) or "").strip()).strip()
                if cap:
                    node["caption"] = self.inl.parse(cap)
                out.append(node)
                return
            im = IMG_LINE.match(f"%{bm.group(1)}%" + txt[bm.end():])
            if im:
                out.append(self._image(im))
                return
            fc = (bm.group(1) or "").lower()
            if fc and not align:
                align = "right" if fc in ("rframe", "rfloat") else "left" if fc in ("lframe", "lfloat") else "center"
            txt = txt[bm.end():]
        inl = self.inl.parse(txt)
        # A paragraph that is just a standalone image becomes an image block.
        meaningful = [n for n in inl if not (n["t"] == "text" and not n["v"].strip())]
        if len(meaningful) == 1 and meaningful[0]["t"] == "img":
            n = meaningful[0]
            node = {"t": "image", "src": n["src"], "align": align}
            if n.get("href"):
                node["href"] = n["href"]
            out.append(node)
            return
        # "picture | caption" with no frame style: a captioned picture, not text with a stray bar
        if len(meaningful) > 1 and meaningful[0]["t"] == "img" and sum(n["t"] == "img" for n in meaningful) == 1 \
                and meaningful[1]["t"] == "text" and re.match(r"\s*\|", meaningful[1]["v"]):
            n = meaningful[0]
            node = {"t": "image", "src": n["src"], "align": align or "center"}
            if n.get("href"):
                node["href"] = n["href"]
            first = re.sub(r"^\s*\|+\s*", "", meaningful[1]["v"])
            cap = ([dict(meaningful[1], v=first)] if first else []) + inl[inl.index(meaningful[1]) + 1:]
            if any(c["t"] != "text" or c["v"].strip() for c in cap):
                node["caption"] = cap
            out.append(node)
            return
        node = {"t": "para", "c": inl}
        if align:
            node["align"] = align
        out.append(node)

    def _list(self, lines: list[str]) -> dict:
        def build(items, depth):
            lst = {"t": "list", "ordered": items[0][1][depth - 1] == "#", "items": []}
            i = 0
            while i < len(items):
                d, marks, content = items[i]
                if d == depth:
                    lst["items"].append({"c": self.inl.parse(content), "sub": None})
                    i += 1
                elif d > depth:
                    j = i
                    while j < len(items) and items[j][0] > depth:
                        j += 1
                    sub = build(items[i:j], depth + 1)
                    if lst["items"]:
                        lst["items"][-1]["sub"] = sub
                    else:
                        lst["items"].append({"c": [], "sub": sub})
                    i = j
                else:
                    i += 1
            return lst
        parsed = []
        for l in lines:
            m = re.match(r"^([*#]+)\s*(.*)$", l)
            parsed.append((len(m.group(1)), m.group(1), m.group(2)))
        # normalise depth jumps
        base = min(p[0] for p in parsed)
        parsed = [(d - base + 1, mk[base - 1:], c) for d, mk, c in parsed]
        return build(parsed, 1)

    def _finalize(self, blocks: list) -> list:
        out = []
        for b in blocks:
            if b.get("t") == "columns":
                rows = []
                for row in b["rows"]:
                    rows.append([self._finalize(c["children"]) for c in row])
                b = {"t": "columns", "style": b["style"], "rows": rows}
            elif b.get("t") == "group":
                b = {k: v for k, v in b.items() if not k.startswith("_")}
                b["children"] = self._finalize(b["children"])
                if not b["children"]:
                    continue
            out.append(b)
        # drop separators at the very start/end and doubled separators
        # (and spacers that sit next to a separator, which already clears, or another spacer)
        cleaned = []
        for b in out:
            if b["t"] in ("sep", "clear") and (not cleaned or cleaned[-1]["t"] in ("sep", "clear")):
                if b["t"] == "sep" and cleaned and cleaned[-1]["t"] == "clear":
                    cleaned[-1] = b
                continue
            cleaned.append(b)
        while cleaned and cleaned[-1]["t"] in ("sep", "clear"):
            cleaned.pop()
        return cleaned


# --------------------------------------------------------------------------
# Site-level
# --------------------------------------------------------------------------
def group_titles(wikid: str) -> dict[str, str]:
    out = {}
    p = os.path.join(wikid, "Site.GroupTitles")
    if os.path.exists(p):
        txt = read_pagefile(p).get("text", "")
        for m in re.finditer(r"^(\w+)(?:\.FrontPage)?:(.+)$", txt, re.M):
            out[m.group(1)] = m.group(2).strip()
    return out


def folder_list(wikid: str, default_group: str = "Main", wiki: str = "") -> list[dict]:
    """Site.FolderList -> nested [{target, label, children}]"""
    p = os.path.join(wikid, "Site.FolderList")
    if not os.path.exists(p):
        return []
    txt = read_pagefile(p).get("text", "")
    txt = re.sub(r"\(:if\s+false\s*:\).*?\(:ifend:\)", "", txt, flags=re.S)
    items: list[dict] = []
    for line in txt.split("\n"):
        m = re.match(r"^(\*+)\s*(?:%[^%]*%)?\[\[([^|\]]+)(?:\|([^\]]*))?\]\]", line.strip())
        if not m:
            continue
        depth = len(m.group(1))
        target = m.group(2).strip()
        if re.match(r"https?://|Path:", target):
            ref = classify_url(target, default_group)
            if ref["kind"] != "page":
                continue
            key = ref["page"]
        else:
            key = normalize_pagename(target.replace("(", "").replace(")", ""), default_group, wiki)
        node = {"target": key, "label": (m.group(3) or "").strip() or None, "children": []}
        if depth == 1 or not items:
            items.append(node)
        else:
            items[-1]["children"].append(node)
    return items


def header_block(wikid: str, default_group: str = "Main", wiki: str = "") -> dict:
    """Pull tabs, logo and header art out of Site.HeaderBlock."""
    out = {"tabs": [], "logo": None, "header_art": None}
    p = os.path.join(wikid, "Site.HeaderBlock")
    if not os.path.exists(p):
        return out
    txt = read_pagefile(p).get("text", "")
    m = re.search(r"background-image:\s*url\(([^)]+)\)", txt)
    if m:
        out["header_art"] = m.group(1).strip("'\" `").replace("`", "")
    m = re.search(r"%img image-logo%(?:\[\[[^|\]]*\|)?(?:Path:)?([^\s\]]+)", txt)
    if m:
        out["logo"] = m.group(1)
    tm = re.search(r">>tabstrip[^<]*<<(.*?)>><<", txt, re.S)
    if tm:
        for line in tm.group(1).split("\n"):
            lm = re.match(r"^\*\s*(?:%[^%]*%)?\[\[([^|\]]+)(?:\|([^\]]*))?\]\]", line.strip())
            if not lm:
                continue
            target, label = lm.group(1).strip(), (lm.group(2) or "").strip()
            set_wiki(wiki)
            if re.match(r"https?://", target):
                ref = classify_url(target, default_group)
            else:
                key = normalize_pagename(target.replace("(", "").replace(")", ""), default_group, wiki)
                ref = {"kind": "page", "page": key}
            if not label:
                label = spaced(re.sub(r"\(.*?\)", "", target).split(".")[0])
            out["tabs"].append({"ref": ref, "label": label})
    return out
