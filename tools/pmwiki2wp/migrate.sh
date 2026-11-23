#!/usr/bin/env bash
# Convert one PmWiki site into its local wp-env WordPress. Safe to re-run:
# pages and media are matched to what earlier runs created.
#   migrate.sh <site_dir>
set -euo pipefail
SITE="$(cd "$1" && pwd)"
TOOLS="$(cd "$(dirname "$0")" && pwd)"
C=/var/www/html/wp-content
wp() { (cd "$SITE/wordpress" && npx --yes @wordpress/env run cli wp "$@" 2>&1 | grep -v '^ℹ\|^✔\|exif_read_data'); }
run() { wp eval-file "$C/pmwiki2wp/wp/import.php" "$1" "$C/migration" "$C/pmwiki-src" "$C/migration/site-config.json"; }

mkdir -p "$SITE/export"
python3 -I -c 'import json,sys
c=json.load(open(sys.argv[1]))
c.pop("_comment", None)
json.dump(c, open(sys.argv[2],"w"), indent=1)' "$SITE/site-config.json" "$SITE/export/site-config.json"
python3 -I "$TOOLS/build.py" export "$SITE"
run setup
run media
run pages
python3 -I "$TOOLS/build.py" content "$SITE"
run content
run site
PORT=$(python3 -I -c 'import json,sys;print(json.load(open(sys.argv[1]))["port"])' "$SITE/wordpress/.wp-env.json")
echo "Done: http://localhost:$PORT/"
