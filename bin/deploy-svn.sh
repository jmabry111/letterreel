#!/usr/bin/env bash
# Deploys the plugin to WordPress.org SVN: trunk, tags/<Stable tag>, and assets (.wordpress-org/).
# Reads the SVN password from .env (SVN_PASS=...). Pass --dry-run to stage everything without committing.
set -euo pipefail
cd "$(dirname "$0")/.."

SLUG=jmabry111-letterreel
SVN_URL="https://plugins.svn.wordpress.org/$SLUG"
SVN_USER=jmabry111
SVN_DIR=dist/svn
DRY_RUN=${1:-}

command -v svn >/dev/null || { echo "svn not installed: sudo apt install subversion" >&2; exit 1; }

# Accept "SVN_PASS=..." or "$SVN_PASS=..." with optional quotes.
SVN_PASS=$(sed -nE 's/^\$?SVN_PASS=//p' .env | head -1 | sed -E 's/^["'\'']//; s/["'\'']$//')
[ -n "$SVN_PASS" ] || { echo "SVN_PASS not found in .env" >&2; exit 1; }

VERSION=$(sed -nE 's/^Stable tag:[[:space:]]*([^[:space:]]+).*/\1/p' readme.txt)
PHP_VERSION=$(sed -nE 's/^[[:space:]*]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' "$SLUG.php")
[ "$VERSION" = "$PHP_VERSION" ] || { echo "Stable tag ($VERSION) != plugin Version ($PHP_VERSION)" >&2; exit 1; }

# Always start from a fresh checkout so leftovers from a dry run can't leak in.
rm -rf "$SVN_DIR"
svn checkout -q --depth immediates "$SVN_URL" "$SVN_DIR"
svn update -q --set-depth infinity "$SVN_DIR/trunk" "$SVN_DIR/assets"

if svn ls "$SVN_URL/tags/$VERSION" >/dev/null 2>&1; then
	echo "tags/$VERSION already exists in SVN; bump the version first." >&2
	exit 1
fi

# Sync trunk and assets (delete removed files too).
rsync -a --delete --exclude=.svn --exclude-from=.distignore ./ "$SVN_DIR/trunk/"
rsync -a --delete --exclude=.svn .wordpress-org/ "$SVN_DIR/assets/"

# Safety: never ship secrets.
if find "$SVN_DIR/trunk" -name '.env*' | grep -q .; then echo ".env found in trunk, aborting" >&2; exit 1; fi

cd "$SVN_DIR"
svn add -q --force trunk assets
svn status | awk '/^!/ {print $2}' | xargs -r svn rm -q

# Correct MIME types so assets display instead of downloading.
for f in assets/*.png; do [ -e "$f" ] && svn propset -q svn:mime-type image/png "$f"; done
for f in assets/*.jpg; do [ -e "$f" ] && svn propset -q svn:mime-type image/jpeg "$f"; done
for f in assets/*.gif; do [ -e "$f" ] && svn propset -q svn:mime-type image/gif "$f"; done

svn copy -q trunk "tags/$VERSION"

svn status
if [ "$DRY_RUN" = "--dry-run" ]; then
	echo "Dry run: staged in $SVN_DIR, nothing committed."
	exit 0
fi

printf '%s' "$SVN_PASS" | svn commit -m "Release $VERSION" \
	--username "$SVN_USER" --password-from-stdin --no-auth-cache --non-interactive
echo "Released $VERSION: https://wordpress.org/plugins/$SLUG/"
