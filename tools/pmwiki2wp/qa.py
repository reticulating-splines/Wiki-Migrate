#!/usr/bin/env python3
"""Flag PmWiki markup that survived conversion.  qa.py <site_dir> [n_examples]"""
import collections, json, os, re, sys

site = sys.argv[1]
n = int(sys.argv[2]) if len(sys.argv) > 2 else 3
content = json.load(open(os.path.join(site, "export", "content.json")))
PATTERNS = {
    "directive (:...:)": r"\(:[\w/-]+[^)]*?:\)",
    "style %...%": r"%(?:[a-z][\w-]*(?:\s[^%<]{0,40})?)%",
    "link [[...]]": r"\[\[[^\]]{0,80}\]\]",
    "bold/italic quotes": r"'''?[^']{1,40}'''?",
    "heading !!": r"<p>\s*!{1,6}\S",
    "wikistyle >>...<<": r"&gt;&gt;[^<&]*&lt;&lt;",
    "Uploads:/Attach:": r"\b(?:Uploads|Attach):\S",
    "table ||": r"<p>\|\|",
    "escape [= =]": r"\[=|=\]",
    "small [- -]": r"\[-|-\]",
}
hits = collections.Counter()
examples = collections.defaultdict(list)
for page, html in content.items():
    text = re.sub(r"<!--.*?-->", "", html, flags=re.S)
    for name, pat in PATTERNS.items():
        for m in re.finditer(pat, text):
            hits[name] += 1
            if len(examples[name]) < n:
                s = text[max(0, m.start() - 40): m.end() + 40].replace("\n", " ")
                examples[name].append(f"{page}: …{s}…")
print(f"{len(content)} pages")
for name, c in hits.most_common():
    print(f"{c:6d}  {name}")
    for e in examples[name]:
        print("        " + e[:220])
