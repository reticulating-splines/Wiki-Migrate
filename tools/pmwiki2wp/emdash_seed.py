#!/usr/bin/env python3
"""
Neutral content tree (export/site.json) -> EmDash seed files (Portable Text).

EmDash stores rich text as Portable Text and can load a whole site from a JSON
"seed" (collections, content, menus, widgets, redirects). Images in a seed can
point at local files with {"$media": {"file": ...}}, which `emdash seed` uploads
into the media library. Link hrefs can't use $media, so files that are *linked*
(PDFs, full-size photos) go in first through a small "attachments" seed, and the
URLs EmDash gave them are read back from the database for the main seed.

  python3 -I emdash_seed.py attachments <site_dir> <emdash_dir>
  python3 -I emdash_seed.py site        <site_dir> <emdash_dir>   # after attachments are applied
  python3 -I emdash_seed.py dates       <site_dir> <emdash_dir>   # after the site seed: wiki ctime/mtime

<site_dir> holds export/, site-config.json and publicbakeovens.ca/wiki.
Writes <emdash_dir>/seed/{attachments.json,seed.json}, copies the referenced
uploads to <emdash_dir>/seed/assets/, and writes <emdash_dir>/src/data/*.json
(PmWiki redirect map, import report).
"""
from __future__ import annotations

import json
import os
import re
import shutil
import sqlite3
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import pmwiki  # noqa: E402
from build import extract_between  # noqa: E402
from gutenberg import is_all_small  # noqa: E402

IMG_EXT = pmwiki.IMG_EXT
SIBLING_HOSTS = re.compile(r"(dufferinpark|celos|cityrinks|cayley|publiccommons)\.ca/", re.I)


# --------------------------------------------------------------------------
# Site model
# --------------------------------------------------------------------------
class Site:
    def __init__(self, site_dir: str, emdash_dir: str):
        self.site_dir = site_dir
        self.emdash_dir = emdash_dir
        exp = os.path.join(site_dir, "export")
        self.data = json.load(open(os.path.join(exp, "site.json")))
        self.config = json.load(open(os.path.join(site_dir, "site-config.json")))
        self.wiki = os.path.join(site_dir, "publicbakeovens.ca", "wiki")
        self.uploads = os.path.join(self.wiki, "uploads")
        self.pages = self.data["pages"]
        self.home = self.data["home"]
        self.raw = None  # PmWiki sources, loaded lazily for partial includes
        idx = {}
        for root, _, files in os.walk(self.uploads):
            for f in files:
                rel = os.path.relpath(os.path.join(root, f), self.uploads)
                idx[rel.lower()] = rel
        self.upload_index = idx
        self._slugs()

    def _slugs(self):
        """EmDash slugs are flat and unique; keep WP's URL shape (/parent/child/) on top."""
        seen: dict[str, int] = {}
        for p in self.pages.values():
            seen[p["slug"]] = seen.get(p["slug"], 0) + 1
        self.slug, self.url = {}, {}
        for name, p in self.pages.items():
            parent = self.pages.get(p["parent"]) if p["parent"] else None
            s = p["slug"]
            if seen[s] > 1 and parent:
                s = f"{parent['slug']}-{s}"   # e.g. five "gallery" pages
            self.slug[name] = s
        for name, p in self.pages.items():
            if name == self.home:
                self.url[name] = "/"
            elif p["parent"]:
                ps = self.slug[p["parent"]]
                leaf = self.slug[name]
                if leaf.startswith(ps + "-"):
                    leaf = leaf[len(ps) + 1:]
                self.url[name] = f"/{ps}/{leaf}/"
            else:
                self.url[name] = f"/{self.slug[name]}/"

    def upload_file(self, path: str) -> str | None:
        return self.upload_index.get(path.lower())

    def raw_pages(self):
        if self.raw is None:
            self.raw = pmwiki.load_pages(os.path.join(self.wiki, "wiki.d"))
        return self.raw

    def linked_uploads(self) -> list[str]:
        """Uploads used as link targets anywhere (incl. the sidebar)."""
        out = set()

        def visit(o):
            if isinstance(o, dict):
                r = o.get("href")
                if isinstance(r, dict) and r.get("kind") == "upload":
                    f = self.upload_file(r["path"])
                    if f:
                        out.add(f)
                for v in o.values():
                    visit(v)
            elif isinstance(o, list):
                for v in o:
                    visit(v)

        visit(self.data["ast"])
        for f in self.config.get("extra_media", []):
            g = self.upload_file(f)
            if g:
                out.add(g)
        return sorted(out)

    def copy_asset(self, rel: str) -> str:
        """Copy an upload under seed/assets (seed media must live beside the seed)."""
        dst = os.path.join(self.emdash_dir, "seed", "assets", rel)
        src = os.path.join(self.uploads, rel)
        if not os.path.exists(dst) or os.path.getsize(dst) != os.path.getsize(src):
            os.makedirs(os.path.dirname(dst), exist_ok=True)
            shutil.copyfile(src, dst)
        return "assets/" + rel.replace(os.sep, "/")


# --------------------------------------------------------------------------
# Portable Text
# --------------------------------------------------------------------------
class PT:
    def __init__(self, site: Site, files: dict, current: str):
        self.site = site
        self.files = files        # upload rel path -> {"id", "url"} from the attachments step
        self.current = current
        self.n = 0
        self.missing_pages: set[str] = set()
        self.missing_media: set[str] = set()
        self.include_depth = 0

    def key(self) -> str:
        self.n += 1
        return f"k{self.n:x}"

    # ---- refs ------------------------------------------------------------
    def href(self, ref: dict | None) -> str | None:
        if not ref:
            return None
        k = ref["kind"]
        if k == "url":
            return ref["url"]
        if k == "anchor":
            return "#" + ref["anchor"]
        if k == "upload":
            f = self.site.upload_file(ref["path"])
            m = self.files.get(f) if f else None
            if not m:
                self.missing_media.add(ref["path"])
                return None
            return m["url"] + ("#" + ref["anchor"] if ref.get("anchor") else "")
        if k == "page":
            u = self.site.url.get(ref["page"])
            if not u:
                self.missing_pages.add(ref["page"] or "?")
                return None
            return u + ("#" + ref["anchor"] if ref.get("anchor") else "")
        return None

    def image_asset(self, src: dict) -> dict | None:
        if src["kind"] == "upload":
            f = self.site.upload_file(src["path"])
            if not f:
                self.missing_media.add(src["path"])
                return None
            return {"$media": {"file": self.site.copy_asset(f), "alt": ""}}
        if src["kind"] == "url" and SIBLING_HOSTS.search(src["url"]):
            return {"$media": {"url": src["url"], "alt": ""}}
        return None

    def title(self, page: str | None, group: bool = False) -> str:
        if not page:
            return ""
        g = page.split(".")[0]
        if group:
            gt = self.site.data["group_titles"].get(g)
            fp = self.site.pages.get(f"{g}.FrontPage")
            return gt or (fp["title"] if fp else g)
        p = self.site.pages.get(page)
        return p["title"] if p else page.split(".")[-1]

    # ---- inline ----------------------------------------------------------
    def inline(self, nodes: list, marks: tuple = (), defs: list | None = None, out: list | None = None,
               in_link: bool = False) -> list:
        """Flatten inline nodes to a list of items: ("span", text, marks) | ("img", node, href)."""
        out = [] if out is None else out
        for n in nodes:
            t = n["t"]
            if t == "text":
                out.append(("span", n["v"], marks))
            elif t == "strong":
                self.inline(n["c"], marks + ("strong",), defs, out, in_link)
            elif t == "em":
                self.inline(n["c"], marks + ("em",), defs, out, in_link)
            elif t in ("small", "big", "color"):
                self.inline(n["c"], marks, defs, out, in_link)
            elif t == "br":
                out.append(("span", "\n", marks))
            elif t == "pagetitle":
                out.append(("span", self.title(n.get("page"), n.get("group", False)), marks))
            elif t == "link":
                url = None if in_link else self.href(n["href"])
                if url and defs is not None:
                    k = self.key()
                    defs.append({"_type": "link", "_key": k, "href": url})
                    self.inline(n["c"], marks + (k,), defs, out, True)
                else:
                    self.inline(n["c"], marks, defs, out, in_link)
            elif t == "img":
                href = self.href(n.get("href")) if n.get("href") else None
                if href is None and in_link:
                    # image inside a link: take the link target from the enclosing mark
                    href = next((d["href"] for d in (defs or []) if d["_key"] in marks), None)
                out.append(("img", n, href))
        return out

    def text_block(self, items: list, defs: list, **extra) -> dict | None:
        children, last = [], None
        for kind, v, marks in items:
            if kind != "span" or v == "":
                continue
            m = list(dict.fromkeys(marks))
            if last is not None and last["marks"] == m:
                last["text"] += v
                continue
            last = {"_type": "span", "_key": self.key(), "text": v, "marks": m}
            children.append(last)
        # trim leading/trailing whitespace and line breaks
        while children and not children[0]["text"].strip():
            children.pop(0)
        while children and not children[-1]["text"].strip():
            children.pop()
        if not children:
            return None
        children[0]["text"] = children[0]["text"].lstrip()
        children[-1]["text"] = children[-1]["text"].rstrip()
        used = {m for c in children for m in c["marks"]}
        b = {"_type": "block", "_key": self.key(), "style": "normal", "children": children,
             "markDefs": [d for d in defs if d["_key"] in used]}
        b.update({k: v for k, v in extra.items() if v is not None})
        return b

    def image_block(self, node: dict, href: str | None, caption: str | None = None, align=None) -> dict | None:
        asset = self.image_asset(node["src"])
        if not asset:
            return None
        b = {"_type": "image", "_key": self.key(), "asset": asset}
        if caption:
            b["caption"] = caption
            asset["$media"]["alt"] = caption[:200]
        if align in ("left", "right", "center"):
            b["alignment"] = align
        if href:
            b["link"] = {"href": href}
        return b

    # ---- blocks ----------------------------------------------------------
    def blocks(self, nodes: list, quote: bool = False) -> list:
        out = []
        for n in nodes:
            out.extend(self.one(n, quote))
        return out

    def one(self, n: dict, quote: bool = False) -> list:
        t = n["t"]
        if t == "para":
            return self.para(n["c"], align=n.get("align"), quote=quote)
        if t == "heading":
            defs: list = []
            items = [i for i in self.inline(n["c"], (), defs) if i[0] == "span"]
            level = max(2, n["level"])
            b = self.text_block(items, defs, style=f"h{level}")
            return [b] if b else []
        if t == "sep":
            return [{"_type": "break", "_key": self.key(), "style": "line"}]
        if t == "list":
            return self.list_(n, 1)
        if t == "image":
            cap = None
            if n.get("caption"):
                items = self.inline(n["caption"])
                cap = re.sub(r"\s+", " ", "".join(v for k, v, _ in items if k == "span")).strip() or None
            href = self.href(n.get("href")) if n.get("href") else None
            b = self.image_block(n, href, cap, n.get("align"))
            return [b] if b else []
        if t == "group":
            # Layout is written as marker blocks from plugins/celos-blocks (Box/Tab/Column ... End);
            # the text between them stays ordinary editable rich text.
            style = n.get("style")
            if style == "tabs":
                out = []
                panes = [c for c in n["children"] if c.get("style") == "pane"]
                for i, pane in enumerate(panes):
                    out.append(self.marker("celosTab", label=pane.get("title") or f"Tab {i + 1}"))
                    out.extend(self.blocks(pane.get("children", [])))
                if out:
                    out.append(self.marker("celosEnd", closes="tabs"))
                return out
            inner = self.blocks(n["children"], quote)
            if style == "pane" or not inner:
                return inner
            if style not in ("letter", "announce", "document"):
                return inner
            return [self.marker("celosBox", style=style), *inner, self.marker("celosEnd", closes="box")]
        if t == "columns":
            out = []
            for row in n["rows"]:
                cells = [self.blocks(cell, quote) for cell in row]
                if not any(cells):
                    continue
                if len(cells) == 1:
                    out.extend(cells[0])
                    continue
                for cell in cells:
                    out.append(self.marker("celosColumn", width="auto"))
                    out.extend(cell)
                out.append(self.marker("celosEnd", closes="columns"))
            return out
        if t == "include":
            return self.include(n)
        if t == "pre":
            return [{"_type": "code", "_key": self.key(), "code": n["text"], "language": "text"}]
        return []

    def para(self, nodes: list, align=None, quote=False) -> list:
        defs: list = []
        items = self.inline(nodes, (), defs)
        imgs = [i for i in items if i[0] == "img"]
        text = "".join(v for k, v, _ in items if k == "span").strip()
        extra = {"textAlign": align if align in ("center", "right") else None, "style": "normal",
                 # all-small paragraphs (PmWiki [-...-]); rendered smaller by ContentBody, like WP's fontSize
                 "size": "small" if is_all_small(nodes) else None}
        if not imgs:
            b = self.text_block(items, defs, **extra)
            return [b] if b else []
        if not text and len(imgs) > 1 and not any(h for _, _, h in imgs):
            images = []
            for _, node, _h in imgs:
                a = self.image_asset(node["src"])
                if a:
                    images.append({"_type": "image", "_key": self.key(), "asset": a})
            if images:
                return [{"_type": "gallery", "_key": self.key(), "images": images,
                         "columns": min(len(images), 3)}]
            return []
        # split the paragraph around its images
        out, run = [], []
        for it in items:
            if it[0] == "img":
                b = self.text_block(run, defs, **extra)
                if b:
                    out.append(b)
                run = []
                ib = self.image_block(it[1], it[2], align=align)
                if ib:
                    out.append(ib)
            else:
                run.append(it)
        b = self.text_block(run, defs, **extra)
        if b:
            out.append(b)
        return out

    def list_(self, n: dict, level: int) -> list:
        out = []
        for it in n["items"]:
            defs: list = []
            items = [i for i in self.inline(it["c"], (), defs) if i[0] == "span"]
            b = self.text_block(items, defs, listItem="number" if n["ordered"] else "bullet", level=level)
            if b:
                out.append(b)
            if it.get("sub"):
                out.extend(self.list_(it["sub"], level + 1))
        return out

    def marker(self, kind: str, **fields) -> dict:
        return {"_type": kind, "_key": self.key(), **fields}

    def include(self, n: dict) -> list:
        """(:include Page:) -> a live "Include page" block; partial includes (#start..#end) are copied."""
        target = n["page"]
        if not (n.get("start") or n.get("end")):
            if target not in self.site.slug:
                self.missing_pages.add(target)
                return []
            # "lead": the target's first heading became its title, so show the title as a heading here
            tp = self.site.pages[target]
            extra = {"title": tp["title"]} if tp.get("lead") else {}
            return [self.marker("celosInclude", page=self.site.slug[target], **extra)]
        if self.include_depth > 2:
            return []
        self.include_depth += 1
        try:
            src = self.site.raw_pages().get(target)
            if not src:
                self.missing_pages.add(target)
                return []
            sub = pmwiki.Page(name=target, group=src.group, pname=src.pname,
                              text=extract_between(src.text, n.get("start"), n.get("end")),
                              time=src.time, author=src.author)
            return self.blocks(pmwiki.BlockParser(sub).parse())
        finally:
            self.include_depth -= 1


# --------------------------------------------------------------------------
# Seeds
# --------------------------------------------------------------------------
def cmd_attachments(site: Site):
    files = site.linked_uploads()
    entries = []
    for i, rel in enumerate(files):
        entries.append({
            "id": f"att-{i:04d}",
            "status": "published",
            "data": {"title": rel.replace(os.sep, "/"),
                     "file": {"$media": {"file": site.copy_asset(rel), "alt": ""}}},
        })
    seed = {
        "$schema": "https://emdashcms.com/seed.schema.json",
        "version": "1",
        "collections": [{
            "slug": "attachments", "label": "Imported files", "labelSingular": "Imported file",
            "description": "Files that pages link to (PDFs, full-size photos), imported from PmWiki.",
            "routable": False, "hidden": True, "icon": "paperclip",
            "fields": [
                {"slug": "title", "label": "Original path", "type": "string", "required": True},
                {"slug": "file", "label": "File", "type": "file"},
            ],
        }],
        "content": {"attachments": entries},
    }
    out = os.path.join(site.emdash_dir, "seed", "attachments.json")
    json.dump(seed, open(out, "w"), indent=1, ensure_ascii=False)
    print(f"attachments seed: {len(entries)} linked files -> {out}")


def read_attachments(db: str) -> dict:
    """upload rel path -> {"id", "url"} for the files the attachments seed stored."""
    con = sqlite3.connect(db)
    out = {}
    for title, val in con.execute("SELECT title, file FROM ec_attachments WHERE deleted_at IS NULL"):
        if not val:
            continue
        v = json.loads(val)
        url = v.get("src") or v.get("url")
        if not url:
            meta = v.get("meta") or {}
            key = meta.get("storageKey")
            url = f"/_emdash/api/media/file/{key}" if key else None
        if url:
            dims = con.execute("SELECT width, height FROM media WHERE id = ?", (v.get("id"),)).fetchone() or (None, None)
            out[title.replace("/", os.sep)] = {"id": v.get("id"), "url": url, "value": v,
                                                "width": dims[0], "height": dims[1]}
    return out


def cmd_site(site: Site):
    db = os.path.join(site.emdash_dir, "data.db")
    files = read_attachments(db)
    cfg = site.config
    content, report_pages, report_media = [], set(), set()
    home_group = site.pages[site.home]["group"]

    def folder_parent(name, p):
        """Parent page as EmDash sees it. Pages of the home page's wiki group (PublicBakeovens.*) are
        filed under Home, so Home's "Folder contents" lists them; their URLs stay /{slug}/."""
        if p["parent"]:
            return p["parent"]
        if name != site.home and p["group"] == home_group:
            return site.home
        return None

    order = sorted(site.pages.items(),
                   key=lambda kv: (kv[0] != site.home, folder_parent(*kv) is not None, kv[1]["menu_order"], kv[0]))
    ids = {name: "page-" + site.slug[name] for name in site.pages}
    for name, p in order:
        conv = PT(site, files, name)
        body = conv.blocks(site.data["ast"][name])
        report_pages |= {f"{name} -> {m}" for m in conv.missing_pages}
        report_media |= conv.missing_media
        data = {"title": p["title"], "content": body, "menu_order": p["menu_order"]}
        parent = folder_parent(name, p)
        if parent:
            data["parent_page"] = "$ref:" + ids[parent]
        content.append({
            "id": ids[name], "slug": site.slug[name],
            "status": "published" if p["status"] == "publish" else "draft",
            "data": data,
        })

    # Menu items are plain links (custom URLs): page-type items lose their target when
    # EmDash re-applies the seed's structure (setup wizard / dev sign-in), which emptied the menus.
    def group_title(name):
        g = name.split(".")[0]
        fp = site.pages.get(f"{g}.FrontPage")
        return site.data["group_titles"].get(g) or (fp["title"] if fp else site.pages[name]["title"])

    def folder_items(items):
        out = []
        for it in items:
            tgt = it.get("target")
            if not tgt or tgt not in site.pages or site.pages[tgt]["status"] != "publish":
                continue
            label = it.get("label")
            if label == "!+":
                label = group_title(tgt)
            elif not label or label == "+":
                label = site.pages[tgt]["title"]
            item = {"type": "custom", "url": site.url[tgt], "label": label}
            kids = folder_items(it["children"])
            if kids:
                item["children"] = kids
            out.append(item)
        return out

    tabs = [{"type": "custom", "url": site.url[t["page"]], "label": t["label"]}
            for t in cfg.get("tabs", []) if t["page"] in site.url]

    def media_value(rel):
        f = site.upload_file(rel)
        m = files.get(f) if f else None
        return m

    # Right-hand boxes: contact, search, the booklet
    booklet_img = media_value("PublicBakeovens/cooking_fire_WEB_sm.jpg")
    booklet_pdf = media_value("PublicBakeovens/cooking_fire_WEB.pdf")
    contact = [{"_type": "block", "_key": "c1", "style": "normal", "markDefs": [
        {"_type": "link", "_key": "m1", "href": "mailto:mail@publicbakeovens.ca"}],
        "children": [{"_type": "span", "_key": "s1", "text": "mail@publicbakeovens.ca", "marks": ["m1"]}]}]
    booklet = []
    if booklet_img:
        v = booklet_img["value"]
        booklet.append({"_type": "image", "_key": "b1",
                        "asset": {"_type": "reference", "_ref": v.get("id"), "url": booklet_img["url"], "provider": "local"},
                        **{k: booklet_img[k] for k in ("width", "height") if booklet_img.get(k)},
                        "alt": "Cover of the booklet Cooking with Fire in Public Parks",
                        **({"link": {"href": booklet_pdf["url"]}} if booklet_pdf else {})})
    if booklet_pdf:
        booklet.append({"_type": "block", "_key": "b2", "style": "normal",
                        "markDefs": [{"_type": "link", "_key": "m2", "href": booklet_pdf["url"]}],
                        "children": [{"_type": "span", "_key": "s2", "text": "Cooking with Fire in Public Parks", "marks": ["m2"]},
                                     {"_type": "span", "_key": "s3", "text": " (PDF)", "marks": []}]})

    logo = media_value(cfg.get("logo", ""))
    settings = {"title": cfg["title"], "tagline": cfg["tagline"],
                "timezone": cfg.get("timezone", "America/Toronto"), "dateFormat": "MMMM d, yyyy"}
    if logo:
        settings["logo"] = {"mediaId": logo["id"], "alt": cfg["title"]}
    seed = {
        "$schema": "https://emdashcms.com/seed.schema.json",
        "version": "1",
        "defaultLocale": "en",
        "meta": {"name": cfg["title"], "description": "Imported from the PmWiki site publicbakeovens.ca"},
        "settings": settings,
        "collections": [{
            "slug": "pages", "label": "Pages", "labelSingular": "Page",
            "urlPattern": "/{slug}", "supports": ["drafts", "revisions", "preview", "search", "seo"],
            "titleField": "title", "dateField": "updatedAt",
            "admin": {"listColumns": ["menu_order"]},
            "fields": [
                {"slug": "title", "label": "Title", "type": "string", "required": True, "searchable": True},
                {"slug": "content", "label": "Content", "type": "portableText", "searchable": True},
                {"slug": "parent_page", "label": "Parent page", "type": "reference",
                 "validation": {"relation": "page_parent", "relationSide": "parent"}},
                {"slug": "subpages", "label": "Pages in this folder", "type": "reference",
                 "validation": {"relation": "page_parent", "relationSide": "child"}},
                {"slug": "menu_order", "label": "Order in folder", "type": "integer", "defaultValue": 1000},
            ],
        }],
        # A page (relation parent end) links to at most one folder page (child end).
        "relations": [{
            "slug": "page_parent", "parentCollection": "pages", "childCollection": "pages",
            "parentLabel": "Pages in this folder", "parentLabelSingular": "Page in this folder",
            "childLabel": "Parent page", "childLabelSingular": "Parent page",
            "maxChildrenPerParent": 1, "maxParentsPerChild": None,
        }],
        "menus": [
            {"name": "primary", "label": "Top tabs", "items": tabs},
            {"name": "folders", "label": "Folders (left column)", "items": folder_items(site.data["folders"])},
        ],
        "widgetAreas": [{
            "name": "sidebar", "label": "Right column", "description": "Boxes on the right of every page",
            "widgets": [
                {"type": "content", "title": "Contact", "content": contact},
                {"type": "component", "title": "Search", "componentId": "core:search"},
                *([{"type": "content", "title": "The booklet", "content": booklet}] if booklet else []),
            ],
        }],
        "content": {"pages": content},
    }
    os.makedirs(os.path.join(site.emdash_dir, "src", "data"), exist_ok=True)
    out = os.path.join(site.emdash_dir, "seed", "seed.json")
    json.dump(seed, open(out, "w"), indent=1, ensure_ascii=False)

    # Old PmWiki addresses (wiki/wiki.php?n=Group.Name) -> new paths, served by src/pages/wiki/[...rest].ts
    redirects = {name.lower(): site.url[name] for name in site.pages}
    json.dump(redirects, open(os.path.join(site.emdash_dir, "src", "data", "pmwiki-redirects.json"), "w"), indent=0)
    json.dump({"logo": logo["url"] if logo else None, "home": ids[site.home].removeprefix("page-"),
               "paths": {site.slug[n]: site.url[n] for n in site.pages}},
              open(os.path.join(site.emdash_dir, "src", "data", "site.json"), "w"), indent=0)
    rep = {"missing_pages": sorted(report_pages), "missing_media": sorted(report_media)}
    json.dump(rep, open(os.path.join(site.emdash_dir, "seed", "import-report.json"), "w"), indent=1)
    n_img = json.dumps(seed).count('"_type": "image"')
    print(f"site seed: {len(content)} pages, ~{n_img} images, {len(files)} linked files; "
          f"{len(report_pages)} dangling page links, {len(report_media)} missing uploads -> {out}")


def cmd_dates(site: Site):
    """Give imported pages their wiki dates (created = ctime, updated = mtime), so the
    "Content last modified" line shows the wiki date until someone edits the page."""
    import datetime as dt
    db = sqlite3.connect(os.path.join(site.emdash_dir, "data.db"))
    iso = lambda t: dt.datetime.fromtimestamp(int(t), dt.timezone.utc).strftime("%Y-%m-%dT%H:%M:%S.000Z")
    n = 0
    for name, p in site.pages.items():
        if not p.get("mtime"):
            continue
        cur = db.execute("UPDATE ec_pages SET updated_at = ?, created_at = ?, published_at = COALESCE(?, published_at) "
                         "WHERE slug = ?", (iso(p["mtime"]), iso(p.get("ctime") or p["mtime"]),
                                            iso(p.get("ctime") or p["mtime"]) if p["status"] == "publish" else None,
                                            site.slug[name]))
        n += cur.rowcount
    db.commit()
    print(f"dates: {n} pages given their wiki created/modified dates")


if __name__ == "__main__":
    cmd, site_dir, emdash_dir = sys.argv[1], sys.argv[2], sys.argv[3]
    s = Site(site_dir, emdash_dir)
    {"attachments": cmd_attachments, "site": cmd_site, "dates": cmd_dates}[cmd](s)
