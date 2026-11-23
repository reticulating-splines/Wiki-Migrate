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
# Visitor counts: Koko Analytics, cookie-free, editors not counted, history kept.
wp plugin is-installed koko-analytics >/dev/null 2>&1 || wp plugin install koko-analytics >/dev/null
wp plugin activate koko-analytics >/dev/null
wp option update koko_analytics_settings '{"tracking_method":"fingerprint","exclude_user_roles":["administrator","editor"],"exclude_ip_addresses":[],"prune_data_after_months":0,"default_view":"last_28_days","is_dashboard_public":0,"component_order":[]}' --format=json >/dev/null
run media
# Shrink oversized PDFs and photos, then store identical files once.
PORT=$(python3 -I -c 'import json,sys;print(json.load(open(sys.argv[1]))["port"])' "$SITE/wordpress/.wp-env.json")
UPLOADS="$(dirname "$(grep -l "WP_ENV_PORT:-$PORT}:80" ~/.wp-env/*/docker-compose.yml | head -1)")/WordPress/wp-content/uploads"
python3 -I "$TOOLS/shrink.py" pdfs "$UPLOADS" "$SITE/export/pdf-optimized.json"
run optimize
python3 -I "$TOOLS/shrink.py" dedupe "$UPLOADS"
run pages
python3 -I "$TOOLS/build.py" content "$SITE"
run content
run site
echo "Done: http://localhost:$PORT/"
