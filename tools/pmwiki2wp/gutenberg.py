"""
Neutral content tree -> Gutenberg block markup (WordPress 7.x core blocks).

The markup mirrors what the block editor's own serializer produces, so blocks
open in the editor without "invalid block" warnings.
"""
from __future__ import annotations

import html
import json
import re

import pmwiki


def _attrs(d: dict) -> str:
    if not d:
        return ""
    s = json.dumps(d, ensure_ascii=False, separators=(",", ":"))
    s = (s.replace("--", "\\u002d\\u002d").replace("<", "\\u003c").replace(">", "\\u003e")
          .replace("&", "\\u0026").replace('\\"', "\\u0022"))
    return " " + s


def block(name: str, attrs: dict | None, inner: str | None) -> str:
    a = _attrs(attrs or {})
    if inner is None:
        return f"<!-- wp:{name}{a} /-->"
    return f"<!-- wp:{name}{a} -->\n{inner}\n<!-- /wp:{name} -->"


def esc(s: str) -> str:
    return html.escape(s, quote=False)


def attr(s: str) -> str:
    return html.escape(s, quote=True)


class Resolver:
    """Resolves Refs to URLs and media IDs. Supplied by the build step."""

    def __init__(self, pages: dict, media: dict, titles: dict, group_titles: dict, current: str = ""):
        self.pages = pages          # Group.Name -> {"id", "url"}
        self.media = media          # media key -> {"id", "url", "mime"}
        self.titles = titles        # Group.Name -> title
        self.group_titles = group_titles
        self.current = current
        self.missing_pages: set[str] = set()
        self.missing_media: set[str] = set()

    def media_key(self, ref: dict) -> str | None:
        if ref["kind"] == "upload":
            return pmwiki.upload_key(ref.get("wiki", ""), ref["path"])
        if ref["kind"] == "url":
            return "url:" + ref["url"]
        if ref["kind"] == "file":
            return "file:" + ref["path"].lower()
        return None

    def media_for(self, ref: dict) -> dict | None:
        k = self.media_key(ref)
        m = self.media.get(k) if k else None
        if k and not m and ref["kind"] in ("upload", "file"):
            self.missing_media.add(k)
        return m

    def href(self, ref: dict | None) -> str | None:
        if not ref:
            return None
        k = ref["kind"]
        if k == "url":
            return ref["url"]
        if k == "anchor":
            return "#" + ref["anchor"]
        if k == "home":
            return "/"
        if k in ("upload", "file"):
            m = self.media_for(ref)
            if not m:
                return None
            return m["url"] + ("#" + ref["anchor"] if ref.get("anchor") else "")
        if k == "page":
            p = self.pages.get(ref["page"])
            if not p:
                self.missing_pages.add(ref["page"] or "?")
                return None
            return p["url"] + ("#" + ref["anchor"] if ref.get("anchor") else "")
        return None

    def title(self, page: str | None, group: bool = False) -> str:
        if not page:
            return ""
        wiki, nm = pmwiki.split_key(page)
        g = nm.split(".")[0]
        if group:
            gk = pmwiki.pkey(wiki, g)
            return self.group_titles.get(gk) or self.titles.get(pmwiki.pkey(wiki, f"{g}.FrontPage")) or pmwiki.spaced(g)
        return self.titles.get(page) or pmwiki.spaced(nm.split(".")[-1])


# --------------------------------------------------------------------------
# Inline
# --------------------------------------------------------------------------
def inline(nodes: list, R: Resolver, *, in_link: bool = False, plain_small: bool = True) -> str:
    out = []
    for n in nodes:
        t = n["t"]
        if t == "text":
            out.append(esc(n["v"]))
        elif t == "strong":
            out.append(f"<strong>{inline(n['c'], R, in_link=in_link)}</strong>")
        elif t == "em":
            out.append(f"<em>{inline(n['c'], R, in_link=in_link)}</em>")
        elif t in ("small", "big"):
            out.append(inline(n["c"], R, in_link=in_link))
        elif t == "color":
            inner = inline(n["c"], R, in_link=in_link)
            if inner.strip():
                out.append(f'<mark style="background-color:rgba(0, 0, 0, 0)" class="has-inline-color has-{attr(n["color"])}-color">{inner}</mark>')
        elif t == "br":
            out.append("<br>")
        elif t == "anchor":
            pass
        elif t == "pagetitle":
            out.append(esc(R.title(n.get("page"), n.get("group", False))))
        elif t == "link":
            label = inline(n["c"], R, in_link=True)
            url = R.href(n["href"])
            if in_link or not url:
                out.append(label)
            else:
                out.append(f'<a href="{attr(url)}">{label}</a>')
        elif t == "img":
            m = R.media_for(n["src"])
            src = m["url"] if m else (n["src"].get("url") if n["src"]["kind"] == "url" else None)
            if not src:
                continue
            cls = f' class="wp-image-{m["id"]}"' if m else ""
            img = f'<img{cls} src="{attr(src)}" alt="{attr(alt_text(n["src"]))}">'
            url = R.href(n.get("href")) if n.get("href") else None
            out.append(f'<a href="{attr(url)}">{img}</a>' if url and not in_link else img)
    s = "".join(out)
    return s


CAMERA_NAME = re.compile(r"^(dsc|dscn|dscf|img|imgp|pict|p|mvc|cimg|sam|photo|image|pic|scan)[\s_-]*\d+", re.I)


def alt_text(ref: dict | None, caption: str = "") -> str:
    """Alternative text: the caption if there is one, else a readable file name
    (camera-style names like DSC_0123 say nothing, so those get none)."""
    if caption:
        return re.sub(r"[\u200b-\u200f\u2060\ufeff]", "", caption).strip()[:150]
    if not ref:
        return ""
    path = ref.get("path") or ref.get("url") or ""
    base = re.sub(r"\.[a-z0-9]+$", "", path.rsplit("/", 1)[-1].split("?")[0], flags=re.I)
    if not base or CAMERA_NAME.match(base) or re.fullmatch(r"[\d_ -]+", base):
        return ""
    base = re.sub(r"[_-]+(sm|small|med|lg|large|thumb|web|crop\w*|\d{2,4}px|\d+x\d+)$", "", base, flags=re.I)
    words = pmwiki.spaced(re.sub(r"[_-]+", " ", base))
    return re.sub(r"\s+", " ", words).strip()[:150]


def plain(nodes: list, R: Resolver) -> str:
    s = re.sub(r"<[^>]+>", "", inline(nodes, R))
    return html.unescape(s).strip()


def is_all_small(nodes: list) -> bool:
    sig = [n for n in nodes if not (n["t"] == "text" and not n["v"].strip())]
    if not sig:
        return False
    for n in sig:
        if n["t"] == "small":
            continue
        if n["t"] in ("em", "strong") and is_all_small(n["c"]):
            continue
        return False
    return True


# --------------------------------------------------------------------------
# Blocks
# --------------------------------------------------------------------------
class Serializer:
    def __init__(self, R: Resolver, include_cb=None, pagelist_cb=None, gallery_cb=None):
        self.R = R
        self.include_cb = include_cb   # fn(include_node) -> markup | None
        self.pagelist_cb = pagelist_cb  # fn(pagelist_node) -> [(title, url)]
        self.gallery_cb = gallery_cb    # fn(gallery_node) -> [media dict]

    def blocks(self, nodes: list) -> str:
        parts = []
        pending_anchor = None
        for n in nodes:
            if n["t"] == "para":
                anchors = [c for c in n["c"] if c["t"] == "anchor"]
                rest = [c for c in n["c"] if c["t"] != "anchor" and not (c["t"] == "text" and not c["v"].strip())]
                if anchors and not rest:
                    pending_anchor = anchors[0]["name"]
                    continue
                if anchors and not pending_anchor and n["c"] and n["c"][0]["t"] == "anchor":
                    pending_anchor = anchors[0]["name"]
            s = self.one(n, pending_anchor)
            if s:
                if n["t"] == "clear" and (not parts or parts[-1].startswith(("<!-- wp:spacer", "<!-- wp:separator"))):
                    continue  # nothing above to clear, or already cleared
                if n["t"] == "sep" and parts and parts[-1].startswith("<!-- wp:spacer"):
                    parts.pop()  # a separator clears on its own
                parts.append(s)
                pending_anchor = None
        while parts and parts[-1].startswith("<!-- wp:spacer"):
            parts.pop()  # nothing below to push down
        return "\n\n".join(parts)

    def one(self, n: dict, anchor: str | None = None) -> str | None:
        t = n["t"]
        R = self.R
        if t == "para":
            body = inline(n["c"], R).strip()
            body = re.sub(r"^(<br>\s*)+|(\s*<br>)+$", "", body)
            if not body:
                return None
            a, cls = {}, []
            if anchor:
                a["anchor"] = anchor
            if n.get("align") in ("center", "right"):
                a["style"] = {"typography": {"textAlign": n["align"]}}
                cls.append(f"has-text-align-{n['align']}")
            if is_all_small(n["c"]):
                a["fontSize"] = "small"
                cls.append("has-small-font-size")
            idp = f' id="{attr(anchor)}"' if anchor else ""
            c = f' class="{" ".join(cls)}"' if cls else ""
            return block("paragraph", a, f"<p{idp}{c}>{body}</p>")
        if t == "heading":
            body = inline(n["c"], R).strip()
            if not body:
                return None
            level = {1: 2, 2: 2, 3: 3, 4: 4, 5: 5, 6: 6}[n["level"]]
            a = {}
            if level != 2:
                a["level"] = level
            if anchor:
                a["anchor"] = anchor
            cls = "wp-block-heading"
            if n.get("divider"):  # the wiki's %block section-divider-...% heading bars
                a["className"] = f"is-divider-{n['divider']}"
                cls += f" is-divider-{n['divider']}"
            idp = f' id="{attr(anchor)}"' if anchor else ""
            return block("heading", a, f'<h{level}{idp} class="{cls}">{body}</h{level}>')
        if t == "sep":
            return block("separator", None, '<hr class="wp-block-separator has-alpha-channel-opacity"/>')
        if t == "clear":  # the wiki's (:block-spacer:): start what follows below any floated photos
            return block("spacer", {"height": "8px", "className": "celos-clear"},
                         '<div style="height:8px" aria-hidden="true" class="wp-block-spacer celos-clear"></div>')
        if t == "list":
            return self.list_(n)
        if t == "image":
            return self.image(n)
        if t == "group":
            return self.group(n, anchor)
        if t == "columns":
            return self.columns(n)
        if t == "include":
            return self.include_cb(n) if self.include_cb else None
        if t == "search":
            return block("search", {"label": "Search", "showLabel": False, "placeholder": "Search this site",
                                    "buttonText": "Search", "buttonUseIcon": True}, None)
        if t == "html":
            return block("html", None, n["html"])
        if t == "table":
            return self.table(n)
        if t == "pagelist":
            items = self.pagelist_cb(n) if self.pagelist_cb else []
            if not items:
                return None
            lis = [block("list-item", None, f'<li><a href="{attr(u)}">{esc(ti)}</a></li>') for ti, u in items]
            return block("list", None, '<ul class="wp-block-list">' + "\n\n".join(lis) + "</ul>")
        if t == "gallery":
            return self.gallery(n)
        if t == "pre":
            return block("preformatted", None, f'<pre class="wp-block-preformatted">{esc(n["text"])}</pre>')
        return None

    def list_(self, n: dict) -> str:
        items = []
        for it in n["items"]:
            body = inline(it["c"], R := self.R).strip()
            sub = ("" if not it.get("sub") else self.list_(it["sub"]))
            items.append(block("list-item", None, f"<li>{body}{sub}</li>"))
        tag = "ol" if n["ordered"] else "ul"
        a = {"ordered": True} if n["ordered"] else None
        return block("list", a, f'<{tag} class="wp-block-list">' + "\n\n".join(items) + f"</{tag}>")

    def image(self, n: dict) -> str | None:
        R = self.R
        m = R.media_for(n["src"])
        if m:
            src, mid = m["url"], m["id"]
        elif n["src"]["kind"] == "url":
            src, mid = n["src"]["url"], None
        else:
            return None
        a: dict = {}
        if mid:
            a["id"] = mid
        a["sizeSlug"] = "full"
        href = R.href(n.get("href")) if n.get("href") else None
        a["linkDestination"] = "custom" if href else "none"
        cls = ["wp-block-image"]
        if n.get("align") in ("left", "right", "center"):
            a["align"] = n["align"]
            cls.append(f"align{n['align']}")
        cls.append("size-full")
        imgcls = f' class="wp-image-{mid}"' if mid else ""
        captxt = plain(n["caption"], R) if n.get("caption") else ""
        img = f'<img src="{attr(src)}" alt="{attr(alt_text(n["src"], captxt))}"{imgcls}/>'
        if href:
            img = f'<a href="{attr(href)}">{img}</a>'
        cap = ""
        if n.get("caption"):
            c = inline(n["caption"], R).strip()
            c = re.sub(r"^(<br>\s*)+|(\s*<br>)+$", "", c)
            if c:
                cap = f'<figcaption class="wp-element-caption">{c}</figcaption>'
        return block("image", a, f'<figure class="{" ".join(cls)}">{img}{cap}</figure>')

    def group(self, n: dict, anchor: str | None = None) -> str | None:
        style = n.get("style")
        if style == "tabs":
            panes = [c for c in n["children"] if c.get("style") == "pane"]
            labels = [p.get("title") or f"Tab {i + 1}" for i, p in enumerate(panes)]
            buttons = "".join(f'<button type="button" role="tab">{esc(l)}</button>' for l in labels)
            tablist = block("tab-list", None, f'<div role="tablist" class="wp-block-tab-list">{buttons}</div>')
            ps = []
            for l, p in zip(labels, panes):
                inner = self.blocks(p["children"])
                ps.append(block("tab-panel", {"label": l},
                                f'<section role="tabpanel" tabindex="0" class="wp-block-tab-panel">{inner}</section>'))
            panels = block("tab-panels", None, '<div class="wp-block-tab-panels">' + "\n\n".join(ps) + "</div>")
            return block("tabs", None, f'<div class="wp-block-tabs">{tablist}\n\n{panels}</div>')
        if style == "skip":
            return None
        inner = self.blocks(n["children"])
        if not inner.strip():
            return None
        if style in ("pane", "slideshow", "slide"):
            return inner
        cls = f"is-style-{style}"
        if n.get("variant"):
            cls += f" is-{n['variant']}"
        a = {"className": cls, "layout": {"type": "constrained"}}
        if anchor:
            a["anchor"] = anchor
        idp = f' id="{attr(anchor)}"' if anchor else ""
        return block("group", a, f'<div{idp} class="wp-block-group {cls}">{inner}</div>')

    def columns(self, n: dict) -> str | None:
        out = []
        for row in n["rows"]:
            cols = []
            for cell in row:
                inner = self.blocks(cell)
                cols.append(block("column", None, f'<div class="wp-block-column">{inner}</div>'))
            if not any(re.search(r"<!-- wp:(?!column)", c) for c in cols):
                continue
            if len(cols) == 1:
                out.append(re.sub(r'^<!-- wp:column -->\n<div class="wp-block-column">|</div>\n<!-- /wp:column -->$', "", cols[0]))
                continue
            out.append(block("columns", None, '<div class="wp-block-columns">' + "\n\n".join(cols) + "</div>"))
        return "\n\n".join(out) if out else None

    def table(self, n: dict) -> str | None:
        rows = n["rows"]
        if not rows:
            return None
        def cell(c):
            tag = "th" if c.get("head") else "td"
            at = ""
            if c.get("span", 1) > 1:
                at += f' colspan="{c["span"]}"'
            if c.get("align") in ("center", "right"):
                at += f' class="has-text-align-{c["align"]}" data-align="{c["align"]}"'
            return f"<{tag}{at}>{inline(c['c'], self.R).strip()}</{tag}>"
        head = ""
        body_rows = rows
        if all(c.get("head") for c in rows[0]):
            head = "<thead><tr>" + "".join(cell(c) for c in rows[0]) + "</tr></thead>"
            body_rows = rows[1:]
        body = "<tbody>" + "".join("<tr>" + "".join(cell(c) for c in r) + "</tr>" for r in body_rows) + "</tbody>"
        return block("table", None, f'<figure class="wp-block-table"><table class="has-fixed-layout">{head}{body}</table></figure>')

    def gallery(self, n: dict) -> str | None:
        items = self.gallery_cb(n) if self.gallery_cb else []
        if not items:
            return None
        imgs = []
        for m in items:
            a = {"id": m["id"], "sizeSlug": "full", "linkDestination": "media"}
            imgs.append(block("image", a,
                              f'<figure class="wp-block-image size-full"><a href="{attr(m["url"])}"><img src="{attr(m["url"])}" alt="{attr(alt_text({"path": m["url"]}))}" class="wp-image-{m["id"]}"/></a></figure>'))
        return block("gallery", {"linkTo": "media"},
                     '<figure class="wp-block-gallery has-nested-images columns-default is-cropped">' + "\n\n".join(imgs) + "</figure>")
