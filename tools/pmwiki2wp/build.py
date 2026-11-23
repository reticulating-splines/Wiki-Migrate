#!/usr/bin/env python3
"""
PmWiki -> WordPress migration driver.

  python3 -I build.py export  <site_dir>   # parse, write export/site.json + export/media.json
  python3 -I build.py content <site_dir>   # needs export/media_map.json + export/page_map.json

<site_dir> holds site-config.json (see README). The WordPress side runs in
between and after (see wp/import.php and the site's migrate.sh).
"""
from __future__ import annotations

import json
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import pmwiki  # noqa: E402
import gutenberg  # noqa: E402


# --------------------------------------------------------------------------
# Config
# --------------------------------------------------------------------------
def load_config(site_dir: str) -> dict:
    cfg = json.load(open(os.path.join(site_dir, "site-config.json")))
    cfg["_site_dir"] = site_dir
    cfg["_source"] = os.path.join(site_dir, cfg["source"])
    wikis = cfg.get("wikis") or [{"prefix": "", "dir": "wiki"}]
    for w in wikis:
        w.setdefault("prefix", "")
        w["_dir"] = os.path.join(cfg["_source"], w["dir"])
        if not w.get("default_group"):
            w["default_group"] = read_default_group(w["_dir"]) or "Main"
    cfg["wikis"] = wikis
    # InterMap shortcuts ("Gardens-Uploads:x.jpg") come from files named in the
    # config, relative to the source folder (farmmap.txt, Site.InterMap pages).
    intermap = pmwiki.read_intermap([os.path.join(cfg["_source"], f) for f in cfg.get("intermap_files", [])])
    pmwiki.configure(cfg.get("hosts", []), {w["prefix"]: {"default_group": w["default_group"]} for w in wikis},
                     intermap=intermap, static_root=cfg["_source"] if cfg.get("static_files") else None)
    if not cfg.get("home"):
        w0 = wikis[0]
        cfg["home"] = pmwiki.pkey(w0["prefix"], f"{w0['default_group']}.FrontPage")
    return cfg


def read_default_group(wiki_dir: str) -> str | None:
    p = os.path.join(wiki_dir, "local", "config.php")
    if os.path.exists(p):
        m = re.search(r"""^\s*\$DefaultGroup\s*=\s*['"]([^'"]+)['"]""", open(p, encoding="latin-1").read(), re.M)
        if m:
            return m.group(1)
    return None


# --------------------------------------------------------------------------
# Export
# --------------------------------------------------------------------------
def load(cfg):
    pages, gtitles, folders, header = {}, {}, [], None
    for w in cfg["wikis"]:
        wikid = os.path.join(w["_dir"], "wiki.d")
        pmwiki.set_wiki(w["prefix"])
        ps = pmwiki.load_pages(wikid, w["prefix"])
        for p in ps.values():
            try:
                p.blocks = pmwiki.BlockParser(p).parse()
            except Exception as e:  # never lose a page: fall back to its raw text
                print(f"  ! parse failed for {p.name}: {e!r}", file=sys.stderr)
                p.blocks = [{"t": "pre", "text": p.text}]
        pages.update(ps)
        for g, t in pmwiki.group_titles(wikid).items():
            gtitles[pmwiki.pkey(w["prefix"], g)] = t
        if not folders:
            folders = pmwiki.folder_list(wikid, w["default_group"], w["prefix"])
        if header is None:
            hb = pmwiki.header_block(wikid, w["default_group"], w["prefix"])
            if hb["tabs"] or hb["logo"]:
                header = hb
    return pages, gtitles, folders, header or {"tabs": [], "logo": None, "header_art": None}


def first_text(nodes):
    return gutenberg.plain(nodes, gutenberg.Resolver({}, {}, {}, {}))


FRONT_NAMES = ("FrontPage", "HomePage")


def decide_titles(pages, gtitles, cfg):
    """Pick a display title for each page; strip a leading heading used as the title."""
    titles = {}
    for name, p in pages.items():
        gkey = pmwiki.pkey(p.wiki, p.group)
        if p.pname in FRONT_NAMES and name != cfg["home"]:
            t = gtitles.get(gkey) or re.sub(r"(?i)\s*\b(main|cover|home)\s+page$", "", p.title or "").strip() \
                or pmwiki.spaced(p.group)
            if gkey not in gtitles and pmwiki.spaced(p.group).split()[0].lower() not in t.lower():
                t = pmwiki.spaced(p.group)  # a stray (:title:) that names an event, not the section
            b = p.blocks
            if b and b[0]["t"] == "heading" and first_text(b[0]["c"]).lower() == t.lower():
                p.lead_level = b[0]["level"]
                p.blocks = b[1:]
            titles[name] = t
            continue
        title = None
        b = p.blocks
        if b and b[0]["t"] == "heading" and b[0]["level"] <= 2:
            title = first_text(b[0]["c"])
            if title and len(title) <= 140:
                p.lead_level = b[0]["level"]
                p.blocks = b[1:]
            else:
                title = None
        if not title:
            title = p.title
        if not title:
            title = pmwiki.spaced(p.pname)
        titles[name] = re.sub(r"\s+", " ", title).strip()[:200]
        if name == cfg["home"] and titles[name].lower() in ("front page", "home page", "home", "main page"):
            titles[name] = cfg.get("home_title") or cfg.get("title") or titles[name]
    for w in cfg["wikis"]:
        root = section_root(pages, w)
        if root and root in titles and w.get("title") and root != cfg["home"]:
            titles[root] = w["title"]
    return titles


def section_root(pages, w) -> str | None:
    for n in FRONT_NAMES + (w["default_group"],):
        k = pmwiki.pkey(w["prefix"], f"{w['default_group']}.{n}")
        if k in pages:
            return k
    return None


def front_of(pages, wiki, group):
    for n in FRONT_NAMES:
        k = pmwiki.pkey(wiki, f"{group}.{n}")
        if k in pages:
            return k
    return None


def structure(pages, titles, cfg, folders):
    """Slug/parent/menu order for every page."""
    model = {}
    order, i = {}, 0

    def walk(items):
        nonlocal i
        for it in items:
            if it["target"] and it["target"] not in order:
                order[it["target"]] = i
                i += 1
            walk(it["children"])
    walk(folders)
    home = cfg["home"]
    home_wiki = pmwiki.split_key(home)[0]
    roots = {w["prefix"]: section_root(pages, w) for w in cfg["wikis"]}
    wcfg = {w["prefix"]: w for w in cfg["wikis"]}

    for name, p in pages.items():
        w = p.wiki
        dg = next(x["default_group"] for x in cfg["wikis"] if x["prefix"] == w)
        root = roots.get(w)
        gfront = front_of(pages, w, p.group)
        is_front = name == gfront
        top = w == home_wiki  # the wiki whose pages sit at the top level
        if name == home:
            slug, parent = "home", None
        elif not top and name == root:
            slug = wcfg[w].get("slug") or pmwiki.kebab(w.split("/")[-1]) or w
            parent = wcfg[w].get("parent")
        elif top:
            if is_front:
                slug, parent = pmwiki.kebab(p.group), None
            elif p.group == dg:
                slug, parent = pmwiki.kebab(p.pname), None
            elif gfront:
                slug, parent = pmwiki.kebab(p.pname), gfront
            else:
                slug, parent = pmwiki.kebab(p.group) + "-" + pmwiki.kebab(p.pname), None
        else:
            if p.group == dg:
                slug, parent = pmwiki.kebab(p.pname), root
            elif is_front:
                slug, parent = pmwiki.kebab(p.group), root
            elif gfront:
                slug, parent = pmwiki.kebab(p.pname), gfront
            else:
                slug, parent = pmwiki.kebab(p.group) + "-" + pmwiki.kebab(p.pname), root
        model[name] = {
            "name": name, "wiki": w, "group": p.group, "slug": (slug or "page")[:180], "parent": parent,
            "title": titles[name], "lead": getattr(p, "lead_level", None), "status": "private" if p.private else "publish",
            "menu_order": order.get(name, 1000), "ctime": p.ctime, "mtime": p.time,
        }
    # Layout "slots": wiki pages the old skin pulled into fixed places around a
    # page, found by naming convention. Defaults follow the FoldersCMS skin;
    # Dufferin's department skin sets its own in site-config.json ("slots").
    slots = cfg.get("slots")
    if slots is None:
        slots = {
            "folder_contents": ["{Group}.DocumentList"],
            "sidebar_right": ["{FullName}-Sidebar", "{Group}.DocumentSidebar"],
            "sidebar_left": ["{FullName}-SiteSidebar", "{Group}.SiteSidebar", "{FullName}-FolderSidebar", "{Group}.FolderSidebar"],
        }
        if cfg.get("page_sidebars"):
            slots["sidebar_right"] = ["{FullName}-Sidebar", "{Group}.Sidebar"]
            slots["sidebar_left"] = ["{DefaultGroup}.DepartmentSidebar"]
    dgs = {w["prefix"]: w["default_group"] for w in cfg["wikis"]}
    used = set()
    for name, m in model.items():
        wk, nm = pmwiki.split_key(name)
        vals = {"FullName": nm, "Group": m["group"], "DefaultGroup": dgs.get(wk, "Main")}
        m["slots"] = {}
        page_slots = dict(slots)
        if name == cfg["home"]:
            page_slots.update(cfg.get("front_slots", {}))  # the home page's own skin
        for slot, patterns in page_slots.items():
            for pat in patterns:
                k = pmwiki.pkey(wk, pat.format(**vals))
                if k in model and k != name:
                    m["slots"][slot] = k
                    used.add(k)
                    break
    for k in used:
        model[k]["is_sidebar"] = True
        model[k]["slots"] = {}
    return model


def collect_media(pages, cfg, extra_refs=()):
    """Every upload / sibling-site image the content references."""
    index = {}
    for w in cfg["wikis"]:
        updir = os.path.join(w["_dir"], "uploads")
        for root, _, files in os.walk(updir):
            for f in files:
                rel = os.path.relpath(os.path.join(root, f), updir)
                index[(w["prefix"], rel.lower())] = (w, rel)
    refs = {}

    def visit(o):
        if isinstance(o, dict):
            if o.get("t") == "gallery":
                pre = (o.get("group") or "").lower() + os.sep
                for (wp, rel), _ in index.items():
                    if wp == o.get("wiki", "") and rel.startswith(pre) and rel.endswith(pmwiki.IMG_EXT):
                        refs[pmwiki.upload_key(wp, rel)] = {"kind": "upload", "wiki": wp, "path": rel}
            for k in ("src", "href", "ref"):
                r = o.get(k)
                if isinstance(r, dict) and r.get("kind") in ("upload", "url", "file"):
                    if r["kind"] == "upload":
                        refs[pmwiki.upload_key(r.get("wiki", ""), r["path"])] = r
                    elif r["kind"] == "file":
                        refs["file:" + r["path"].lower()] = r
                    elif pmwiki.is_image_ref(r):
                        refs["url:" + r["url"]] = r
            for v in o.values():
                visit(v)
        elif isinstance(o, list):
            for v in o:
                visit(v)

    for p in pages.values():
        visit(p.blocks)
    visit(list(extra_refs))
    media, missing = [], []
    for key, r in sorted(refs.items()):
        if r["kind"] == "upload":
            hit = index.get((r.get("wiki", ""), r["path"].lower()))
            if not hit:
                missing.append(pmwiki.upload_key(r.get("wiki", ""), r["path"])[7:])
                continue
            w, rel = hit
            file = os.path.relpath(os.path.join(w["_dir"], "uploads", rel), cfg["_source"])
            grp = rel.split(os.sep)[0] if os.sep in rel else ""
            sub = ("/" + w["prefix"] if w["prefix"] else "") + "/wiki" + ("/" + grp if grp else "")
            media.append({"key": key, "file": file, "subdir": sub})
        elif r["kind"] == "file":
            d = os.path.dirname(r["path"])
            media.append({"key": key, "file": r["path"], "subdir": "/" + d if d else "/site"})
        else:
            sib = cfg.get("sibling_hosts", ["dufferinpark.ca", "celos.ca", "cityrinks.ca", "cayley.ca",
                                             "publicbakeovens.ca", "publiccommons.ca"])
            if any(re.search(rf"//(www\.)?{re.escape(h)}/", r["url"], re.I) for h in sib):
                media.append({"key": key, "url": r["url"], "subdir": "/wiki/external"})
    return media, missing


def cmd_export(site_dir):
    cfg = load_config(site_dir)
    out_dir = os.path.join(site_dir, "export")
    pages, gtitles, folders, header = load(cfg)
    if cfg.get("folders"):
        folders = [{"target": f["page"], "label": f.get("label"), "children": [
            {"target": c["page"], "label": c.get("label"), "children": []} for c in f.get("children", [])]}
            for f in cfg["folders"]]
    titles = decide_titles(pages, gtitles, cfg)
    if not folders:  # no Site.FolderList: list the first wiki's folders (groups)
        w0 = cfg["wikis"][0]["prefix"]
        fronts = sorted({p.group for p in pages.values() if p.wiki == w0 and not p.private
                         and pmwiki.pkey(w0, f"{p.group}.FrontPage") in pages})
        dg = cfg["wikis"][0]["default_group"]
        fronts.sort(key=lambda g: (g != dg, g.lower()))
        folders = [{"target": pmwiki.pkey(w0, f"{g}.FrontPage"), "label": None, "children": []} for g in fronts]
    model = structure(pages, titles, cfg, folders)

    # Header: config wins, else what the wiki's Site.HeaderBlock says.
    tabs = cfg.get("tabs")
    if tabs is None:
        tabs = []
        for t in header["tabs"]:
            r = t["ref"]
            if r["kind"] == "page":
                tabs.append({"page": r["page"], "label": t["label"]})
            elif r["kind"] == "url":
                tabs.append({"url": r["url"], "label": t["label"]})
            elif r["kind"] == "home":
                tabs.append({"page": cfg["home"], "label": t["label"]})
    extra = []
    for k in ("logo", "header_art"):
        v = cfg.get(k) or header.get(k)
        if v and not v.startswith("{$"):
            pmwiki.set_wiki(cfg["wikis"][0]["prefix"])
            r = pmwiki.classify_url(v if re.match(r"https?:|/|\w+:", v) else "Path:" + v, cfg["wikis"][0]["default_group"])
            if r["kind"] == "upload":
                extra.append({"src": r})
                cfg[k + "_key"] = pmwiki.upload_key(r.get("wiki", ""), r["path"])
    # Wiki sidebar pages (Site.SiteSidebar etc.) become the theme's sidebars.
    sidebars = {}
    for slot in ("left", "right"):
        blocks = []
        for key in cfg.get(f"sidebar_{slot}_pages", []):
            wk, nm = pmwiki.split_key(key)
            w = next((x for x in cfg["wikis"] if x["prefix"] == wk), None)
            f = os.path.join(w["_dir"], "wiki.d", nm) if w else ""
            if not os.path.exists(f):
                print(f"  ! sidebar page {key} not found", file=sys.stderr)
                continue
            g, n = nm.split(".", 1)
            pg = pmwiki.Page(name=key, group=g, pname=n, text=pmwiki.read_pagefile(f).get("text", ""),
                             time=0, author="", wiki=wk)
            pmwiki.set_wiki(wk)
            blocks.append(pmwiki.BlockParser(pg).parse())
        sidebars[slot] = blocks
    extra.append(sidebars)
    media, missing = collect_media(pages, cfg, extra)

    os.makedirs(out_dir, exist_ok=True)
    site = {
        "home": cfg["home"],
        "group_titles": gtitles,
        "folders": folders,
        "tabs": tabs,
        "logo_key": cfg.get("logo_key"),
        "header_art_key": cfg.get("header_art_key"),
        "wikis": [{"prefix": w["prefix"], "default_group": w["default_group"], "root": section_root(pages, w),
                   "title": w.get("title")} for w in cfg["wikis"]],
        "pages": model,
        "ast": {n: p.blocks for n, p in pages.items()},
        "sidebars": sidebars,
    }
    json.dump(site, open(os.path.join(out_dir, "site.json"), "w"), indent=1, ensure_ascii=False)
    json.dump(media, open(os.path.join(out_dir, "media.json"), "w"), indent=1)
    json.dump(sorted(set(missing)), open(os.path.join(out_dir, "missing_uploads.json"), "w"), indent=1)
    print(f"{len(model)} pages, {len(media)} media files, {len(missing)} missing uploads")


# --------------------------------------------------------------------------
# Content
# --------------------------------------------------------------------------
def extract_between(text, start, end):
    s = text.find(f"[[#{start}]]") if start else 0
    s = 0 if s < 0 else s + (len(start) + 5 if start else 0)
    e = text.find(f"[[#{end}]]", s) if end else -1
    return text[s:e if e >= 0 else None]


def backlinks(asts: dict) -> dict:
    """page key -> set of page keys that link to it."""
    out: dict[str, set] = {}

    def visit(o, src):
        if isinstance(o, dict):
            h = o.get("href")
            if isinstance(h, dict) and h.get("kind") == "page" and h.get("page"):
                out.setdefault(h["page"], set()).add(src)
            for v in o.values():
                visit(v, src)
        elif isinstance(o, list):
            for v in o:
                visit(v, src)
    for name, ast in asts.items():
        visit(ast, name)
    return out


def _globs(spec: str, value: str) -> bool:
    """PmWiki pagelist patterns: 'A*,B' include; '-C' exclude."""
    import fnmatch
    pats = [x for x in spec.split(",") if x]
    inc = [x for x in pats if not x.startswith("-")]
    exc = [x[1:] for x in pats if x.startswith("-")]
    if inc and not any(fnmatch.fnmatch(value, x) for x in inc):
        return False
    return not any(fnmatch.fnmatch(value, x) for x in exc)


def pagelist(node, site, page_map, titles, links, seen) -> list:
    a, wiki, cur = node["args"], node.get("wiki", ""), node["current"]
    sig = (cur, a.get("group"), a.get("name"), a.get("link"), a.get("fmt") == "#group")
    if sig in seen:  # same list twice on a page (a second one with a custom format)
        return []
    seen.add(sig)
    _, cur_nm = pmwiki.split_key(cur)
    target = None
    if a.get("link"):
        t = a["link"].replace("{*$FullName}", cur_nm).replace("{$FullName}", cur_nm) \
            .replace("{$Name}", cur_nm.split(".")[-1]).replace("{$Group}", cur_nm.split(".")[0])
        target = pmwiki.normalize_pagename(t, cur_nm.split(".")[0], wiki)
    out = []
    groups_done = set()
    for key in page_map:
        wk, nm = pmwiki.split_key(key)
        if wk != wiki or key == cur:
            continue
        g, n = nm.split(".", 1)
        if a.get("group") and not _globs(a["group"], g):
            continue
        if a.get("name") and not _globs(a["name"], n):
            continue
        if target and key not in links.get(target, set()):
            continue
        if a.get("fmt") == "#group":
            if g in groups_done:
                continue
            groups_done.add(g)
            fk = pmwiki.pkey(wk, f"{g}.FrontPage")
            if fk in page_map:
                out.append((site["group_titles"].get(pmwiki.pkey(wk, g)) or titles.get(fk) or pmwiki.spaced(g),
                            page_map[fk]["url"]))
            continue
        out.append((titles.get(key) or pmwiki.spaced(n), page_map[key]["url"]))
    out.sort(key=lambda x: x[0].lower())
    return out[:400]


def cmd_content(site_dir):
    cfg = load_config(site_dir)
    out_dir = os.path.join(site_dir, "export")
    site = json.load(open(os.path.join(out_dir, "site.json")))
    media_map = json.load(open(os.path.join(out_dir, "media_map.json")))
    page_map = json.load(open(os.path.join(out_dir, "page_map.json")))
    pages_raw = {}
    for w in cfg["wikis"]:
        pages_raw.update(pmwiki.load_pages(os.path.join(w["_dir"], "wiki.d"), w["prefix"]))
    titles = {n: m["title"] for n, m in site["pages"].items()}
    gt = dict(site["group_titles"])
    for n, m in site["pages"].items():
        wk, nm = pmwiki.split_key(n)
        if nm.endswith((".FrontPage", ".HomePage")):
            gt.setdefault(pmwiki.pkey(wk, nm.split(".")[0]), m["title"])

    links = backlinks(site["ast"])
    home_img = None
    if cfg.get("home_image"):  # a banner image the old skin put above the home page text
        hi = cfg["home_image"]
        m = media_map.get("file:" + hi["file"].lower())
        if m:
            home_img = gutenberg.block("image", {"id": m["id"], "sizeSlug": "full", "linkDestination": "none", "align": "center"},
                                       f'<figure class="wp-block-image aligncenter size-full"><img src="{gutenberg.attr(m["url"])}" '
                                       f'alt="{gutenberg.attr(hi.get("alt", ""))}" class="wp-image-{m["id"]}"/></figure>')
    content, missing_pages, missing_media = {}, set(), set()
    for name, ast in site["ast"].items():
        R = gutenberg.Resolver(page_map, media_map, titles, gt, current=name)

        def include_cb(node, R=R, depth=[0]):
            target = node["page"]
            if node.get("start") or node.get("end"):
                src = pages_raw.get(target)
                if not src or depth[0] > 2:
                    return None
                sub = pmwiki.Page(name=target, group=src.group, pname=src.pname,
                                  text=extract_between(src.text, node.get("start"), node.get("end")),
                                  time=src.time, author=src.author, wiki=src.wiki)
                depth[0] += 1
                prev = pmwiki.CURRENT["wiki"]
                pmwiki.set_wiki(src.wiki)
                try:
                    return S.blocks(pmwiki.BlockParser(sub).parse())
                finally:
                    depth[0] -= 1
                    pmwiki.set_wiki(prev)
            pid = page_map.get(target, {}).get("id")
            if not pid:
                R.missing_pages.add(target)
                return None
            a = {"pageId": pid}
            if site["pages"].get(target, {}).get("lead"):
                a["showTitle"] = True  # the included page began with a heading we turned into its title
            return gutenberg.block("celos/include-page", a, None)

        def pagelist_cb(node, R=R, seen=set()):
            return pagelist(node, site, page_map, titles, links, seen)

        def gallery_cb(node):
            pre = pmwiki.upload_key(node.get("wiki", ""), (node.get("group") or "") + "/")
            return [m for k, m in sorted(media_map.items()) if k.startswith(pre)
                    and k.endswith(pmwiki.IMG_EXT) and "/" not in k[len(pre):]]

        S = gutenberg.Serializer(R, include_cb, pagelist_cb, gallery_cb)
        content[name] = S.blocks(ast)
        if home_img and name == cfg["home"]:
            content[name] = home_img + "\n\n" + content[name]
        missing_pages |= {f"{name} -> {m}" for m in R.missing_pages}
        missing_media |= R.missing_media
    # Sidebars: each wiki sidebar page becomes one boxed group.
    R = gutenberg.Resolver(page_map, media_map, titles, gt)
    S = gutenberg.Serializer(R)
    for slot, pages_blocks in site.get("sidebars", {}).items():
        boxes = []
        for b in pages_blocks:
            inner = S.blocks(b)
            if inner.strip():
                boxes.append(gutenberg.block("group", {"className": "celos-box celos-wiki-sidebar", "layout": {"type": "default"}},
                                             f'<div class="wp-block-group celos-box celos-wiki-sidebar">{inner}</div>'))
        path = os.path.join(out_dir, f"sidebar_{slot}.html")
        if boxes:
            open(path, "w").write("\n\n".join(boxes))
        elif os.path.exists(path):
            os.remove(path)
    json.dump(content, open(os.path.join(out_dir, "content.json"), "w"), indent=1, ensure_ascii=False)
    json.dump({"missing_pages": sorted(missing_pages), "missing_media": sorted(missing_media)},
              open(os.path.join(out_dir, "content_report.json"), "w"), indent=1)
    print(f"{len(content)} pages serialized; {len(missing_pages)} dangling page links; "
          f"{len(missing_media)} missing media")


if __name__ == "__main__":
    cmd, site_dir = sys.argv[1], sys.argv[2]
    {"export": cmd_export, "content": cmd_content}[cmd](os.path.abspath(site_dir))
