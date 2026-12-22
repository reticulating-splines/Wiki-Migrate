#!/usr/bin/env bash
# Push a site's local wp-env build to a server over SSH (tested with xCloud/nginx).
#   deploy.sh <site_dir> <ssh user@host> <wordpress dir on server> <https://site.url>
#
# Replaces the remote database, uploads, the celos theme and the celos-admin
# plugin, and installs Koko Analytics (its local test visits are cleared); keeps the remote
# wp-config.php and the server's administrator logins. Imported (local test) users
# get random passwords. Search engines are told to stay away (blog_public 0): turn that
# on by hand at go-live. Old PmWiki URLs keep working: each wiki gets a small
# wiki.php that redirects, and old upload/photo folders are symlinked to their
# new place under wp-content/uploads.
set -euo pipefail
SITE="$(cd "$1" && pwd)"; SSH="$2"; DIR="$3"; URL="${4%/}"
TOOLS="$(cd "$(dirname "$0")" && pwd)"
THEME="$(cd "$TOOLS/../../shared/celos" && pwd)"
ADMIN_PLUGIN="$(cd "$TOOLS/../../shared/celos-admin" && pwd)"
PORT=$(python3 -I -c 'import json,sys;print(json.load(open(sys.argv[1]))["port"])' "$SITE/wordpress/.wp-env.json")
LOCAL_URL="http://localhost:$PORT"
# Wiki URL prefixes ("" for /wiki/, "oven" for /oven/wiki/ ...).
PREFIXES=$(python3 -I -c 'import json,sys
c=json.load(open(sys.argv[1]))
print(" ".join((w.get("prefix") or ".") for w in (c.get("wikis") or [{"prefix":""}])))' "$SITE/site-config.json")

echo "Exporting the local database and uploads..."
(cd "$SITE/wordpress" && npx --yes @wordpress/env run cli bash -c \
  'wp db export wp-content/migration/deploy-db.sql && cd wp-content && tar czf migration/deploy-uploads.tgz uploads' >/dev/null 2>&1)

python3 -I "$TOOLS/renamed.py" "$SITE/export" > "$SITE/export/renamed.tsv"

echo "Copying to $SSH..."
ssh "$SSH" 'mkdir -p tmp/celos-deploy'
rsync -az --delete "$THEME/" "$SSH:$DIR/wp-content/themes/celos/"
rsync -az --delete --exclude tools "$ADMIN_PLUGIN/" "$SSH:$DIR/wp-content/plugins/celos-admin/"
rsync -az --progress "$SITE/export/deploy-db.sql" "$SITE/export/deploy-uploads.tgz" "$TOOLS/wp/wiki-stub.php" \
  "$TOOLS/wp/legacy-index.php" "$TOOLS/wp/legacy-urls.sh" "$SITE/export/renamed.tsv" "$SSH:tmp/celos-deploy/"

# ssh joins its arguments and the far shell splits them again, so quote the list.
ssh "$SSH" bash -s -- "$DIR" "$URL" "$LOCAL_URL" "$(printf %q "$PREFIXES")" <<'REMOTE'
set -euo pipefail
DIR="$1"; URL="$2"; LOCAL_URL="$3"; PREFIXES="$4"; STAGE="$HOME/tmp/celos-deploy"
cd "$DIR"
tar xzf "$STAGE/deploy-uploads.tgz" -C wp-content
OLD_PREFIX=$(wp config get table_prefix)
# The server's own admin logins (xCloud's magic login uses them) survive the import.
ADMINS=$(wp user list --role=administrator --fields=user_login,user_email --format=csv 2>/dev/null | tail -n +2 || true)
wp db import "$STAGE/deploy-db.sql" --quiet
wp config set table_prefix wp_ --quiet
if [ "$OLD_PREFIX" != "wp_" ]; then
  for t in $(wp db query "SHOW TABLES LIKE '${OLD_PREFIX}%'" --skip-column-names); do wp db query "DROP TABLE \`$t\`"; done
fi
wp search-replace "$LOCAL_URL" "$URL" --all-tables --skip-columns=guid --quiet
wp search-replace "${LOCAL_URL#http:}" "${URL#https:}" --all-tables --skip-columns=guid --quiet
wp option update blog_public 0 --quiet
# Local test logins (admin/password ...) must not work here: give every imported
# user a random password, then put the server's admins back.
for ID in $(wp user list --field=ID); do
  wp user update "$ID" --user_pass="$(openssl rand -base64 30)" --skip-email --quiet
done
while IFS=, read -r LOGIN EMAIL; do
  [ -n "$LOGIN" ] || continue
  if wp user get "$LOGIN" --field=ID >/dev/null 2>&1; then
    wp user set-role "$LOGIN" administrator --quiet
  else
    wp user create "$LOGIN" "$EMAIL" --role=administrator --user_pass="$(openssl rand -base64 30)" --quiet
  fi
done <<<"$ADMINS"
wp plugin is-installed koko-analytics || wp plugin install koko-analytics --quiet
wp plugin activate celos-admin koko-analytics --quiet
# Start the visitor counts at zero (drop local test visits).
for t in $(wp db query "SHOW TABLES LIKE 'wp\_koko\_analytics%'" --skip-column-names); do wp db query "TRUNCATE TABLE \`$t\`"; done

# Old PmWiki addresses (pages, uploads, photo folders) keep working.
# shellcheck disable=SC2086  # one argument per wiki
bash "$STAGE/legacy-urls.sh" "$DIR" "$STAGE" $PREFIXES
wp rewrite flush --quiet
wp transient delete celos_llms_txt --quiet || true; wp transient delete celos_llms_full_txt --quiet || true
wp cache flush --quiet || true
rm -f "$STAGE/deploy-db.sql" "$STAGE/deploy-uploads.tgz"
echo "Deployed to $URL"
REMOTE
rm -f "$SITE/export/deploy-db.sql" "$SITE/export/deploy-uploads.tgz"
