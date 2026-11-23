#!/usr/bin/env bash
# Scaffold a local wp-env WordPress for one migrated site.
#   new-site.sh <site_dir> <port>
# <site_dir> must contain site-config.json ("source" = the PmWiki backup folder, relative).
set -euo pipefail
SITE="$(cd "$1" && pwd)"; PORT="$2"
TOOLS="$(cd "$(dirname "$0")" && pwd)"
THEME="$(cd "$TOOLS/../../shared/celos" 2>/dev/null && pwd || true)"
SOURCE=$(python3 -I -c 'import json,sys;print(json.load(open(sys.argv[1]))["source"])' "$SITE/site-config.json")
mkdir -p "$SITE/wordpress" "$SITE/export"
rel() { python3 -I -c 'import os,sys;print(os.path.relpath(sys.argv[1], sys.argv[2]))' "$1" "$SITE/wordpress"; }
cat > "$SITE/wordpress/.wp-env.json" <<JSON
{
  "core": null,
  "phpVersion": "8.3",
  "port": $PORT,
  "testsPort": $((PORT + 1)),
  "themes": ["$(rel "${THEME:-$TOOLS/theme}")"],$( [ -d "$TOOLS/../../shared/celos-admin" ] && printf '\n  "plugins": ["%s"],' "$(rel "$(cd "$TOOLS/../../shared/celos-admin" && pwd)")" )
  "mappings": {
    "wp-content/migration": "../export",
    "wp-content/pmwiki-src": "../$SOURCE",
    "wp-content/pmwiki2wp": "$(rel "$TOOLS")"
  },
  "config": { "WP_DEBUG": true, "WP_DEBUG_DISPLAY": false, "WP_DEBUG_LOG": true }
}
JSON
echo "wrote $SITE/wordpress/.wp-env.json (port $PORT)"
