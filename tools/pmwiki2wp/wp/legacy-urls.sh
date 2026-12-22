#!/usr/bin/env bash
# Keep old PmWiki addresses working. Runs on the server; safe to re-run.
#   legacy-urls.sh <wordpress dir> <stub dir> <prefix>...      ("." = the wiki at /wiki/)
# <stub dir> holds wiki-stub.php, legacy-index.php and (optional) renamed.tsv, the
# files WordPress renamed on import (see renamed.py): each old name becomes a link
# to the new one. For each wiki this makes
#   /[prefix/]wiki/wiki.php      redirects to the page's new address
#   /[prefix/]wiki/uploads and /[prefix/]photos etc. -> the files under wp-content/uploads
# plus an index.php in each new folder, so it can't hide a WordPress page.
set -euo pipefail
cd -P "$1"; STUB="$2"; shift 2
PREFIXES=("$@")
HOME_URL="$(wp option get home)"
# Links are relative (ln -r): the site folder is renamed when the domain changes.

if [ -f "$STUB/renamed.tsv" ]; then
  while IFS=$'\t' read -r OLD NEW; do
    [ -f "wp-content/uploads/$NEW" ] && [ ! -e "wp-content/uploads/$OLD" ] || continue
    mkdir -p "wp-content/uploads/$(dirname "$OLD")"
    ln -sfnr "wp-content/uploads/$NEW" "wp-content/uploads/$OLD"
  done < "$STUB/renamed.tsv"
fi

shim() { # every folder from $1 up to the WordPress root
  local d="$1"
  while [ "$d" != "." ] && [ -n "$d" ]; do
    [ -L "$d" ] && return 0
    cp "$STUB/legacy-index.php" "$d/index.php"
    d="$(dirname "$d")"
  done
}
realdir() { # make $1 a real folder, replacing a symlink into uploads left by an earlier run
  local p="" part
  local IFS=/
  for part in $1; do
    p="${p:+$p/}$part"
    if [ -L "$p" ]; then
      case "$(readlink "$p")" in *wp-content/uploads*) rm "$p";; *) echo "unexpected link: $p" >&2; exit 1;; esac
    fi
    [ -d "$p" ] || mkdir "$p"
  done
}
is_prefix_part() { # is $1 a wiki prefix, or a parent folder of one?
  local q
  for q in "${PREFIXES[@]}"; do case "$q/" in "$1"/*) return 0;; esac; done
  return 1
}

link_folders() { # $1 = "" or "prefix/": plain folders the wiki linked to (photos/, pdf/ ...)
  local BASE="$1" UP="wp-content/uploads/$1" D N F
  [ -d "$UP" ] || return 0
  for D in "$UP"*/; do
    [ -d "$D" ] || continue
    N="$(basename "$D")"
    case "$N" in wiki|site|external|wp-*|koko-analytics|[0-9][0-9][0-9][0-9]) continue;; esac
    is_prefix_part "${BASE}$N" && continue
    if wp post list --post_type=page --post_status=publish,private --name="$N" --field=url | grep -qx "$HOME_URL/${BASE}$N/"; then
      # A WordPress page has this address too: a real folder of links, with an index.php.
      realdir "${BASE}$N"
      for F in "$D"*; do [ ! -e "$F" ] || ln -sfnr "$F" "${BASE}$N/$(basename "$F")"; done
      shim "${BASE}$N"
    elif [ -L "${BASE}$N" ] || [ ! -e "${BASE}$N" ]; then
      ln -sfnr "${D%/}" "${BASE}$N"
    fi
  done
  [ -n "$BASE" ] || return 0
  for F in "$UP"*; do # loose files beside them (sports/sportsarchive05.html)
    [ -f "$F" ] || continue
    N="$(basename "$F")"
    case "$N" in *.php) continue;; esac
    if [ -L "${BASE}$N" ] || [ ! -e "${BASE}$N" ]; then ln -sfnr "$F" "${BASE}$N"; fi
  done
}

for P in "${PREFIXES[@]}"; do
  [ "$P" = "." ] && P=""
  BASE="${P:+$P/}"
  realdir "${BASE}wiki"
  cp "$STUB/wiki-stub.php" "${BASE}wiki/wiki.php"
  if [ -d "wp-content/uploads/${BASE}wiki" ]; then ln -sfnr "wp-content/uploads/${BASE}wiki" "${BASE}wiki/uploads"; fi
  shim "${BASE}wiki"
  [ -z "$P" ] || link_folders "$BASE"
done
link_folders ""
