#!/usr/bin/env python3
"""List uploads that WordPress renamed on import (spaces, capitals, "&" ...), as
tab-separated "old path <TAB> new path" under wp-content/uploads.

  python3 -I renamed.py <site_dir>/export
"""
import json
import os
import sys
import urllib.parse

d = sys.argv[1]
media = json.load(open(os.path.join(d, "media.json")))
urls = json.load(open(os.path.join(d, "media_map.json")))
for m in media:
    hit = urls.get(m["key"])
    if "file" not in m or not hit:
        continue
    new = urllib.parse.unquote(hit["url"].split("/wp-content/uploads/", 1)[1])
    old = m["subdir"].strip("/") + "/" + os.path.basename(m["file"])
    if old != new and "\t" not in old:
        print(old, new, sep="\t")
