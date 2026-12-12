#!/usr/bin/env bash
# Builds the clean V1 release archive from a committed revision (docs/V1_OPERATIONS.md §1).
#
#   tools/v1/build_release.sh [revision] [out_dir]       defaults: HEAD, storage/app/private/release
#
# Contents come from `git archive <revision>` (tracked files only), so the host .env, logs, uploaded
# documents, caches, database dumps and node_modules can never be included. Then:
#   - development-only files are removed (tests, phpunit configs, agent/IDE tooling, browser test scripts,
#     the dump sanitiser, unused Tabler icon formats: eps/pdf/png/webfont; the SVG sources stay);
#   - production dependencies are installed: composer install --no-dev --optimize-autoloader --no-scripts;
#   - bootstrap/cache is emptied (no package/config/route caches are shipped);
#   - REVISION records the commit;
#   - the tree is scanned for forbidden content and the build stops if anything is found.
# Output: msp-<version>.zip (for cPanel File Manager), msp-<version>.tar.gz, SHA256SUMS and MANIFEST.txt.
set -euo pipefail
cd "$(dirname "$0")/../.."
REV=${1:-HEAD}
OUT=${2:-storage/app/private/release}
SHA=$(git rev-parse --verify "$REV^{commit}")
VERSION=$(git show "$SHA:VERSION" | tr -d '[:space:]')
NAME="msp-$VERSION"
if [ "$REV" = "HEAD" ] && [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "REFUSED: uncommitted changes. Commit first; the archive is built from the committed revision only."; exit 1
fi
STAGE=$(mktemp -d)
trap 'rm -rf "$STAGE"' EXIT
APP="$STAGE/$NAME"
mkdir -p "$APP" "$OUT"
OUT=$(cd "$OUT" && pwd)

echo "== 1. export $SHA ($VERSION)"
git archive --format=tar "$SHA" | tar -x -C "$APP"

echo "== 2. remove development-only files"
( cd "$APP"
  rm -rf tests phpunit.xml phpunit.mariadb.xml AGENTS.md CLAUDE.md DEV_DOC_READ.txt boost.json .mcp.json .npmrc \
         .editorconfig tools/v1/ui tools/v1/sanitise_dump.sql tools/v1/sanitise_dump.sh tools/v1/concurrent_*.php \
         tools/v1/probe_users.json tools/v1/probe_cross_tenant.json \
         public/assets/tabler/dist/icons/eps public/assets/tabler/dist/icons/pdf \
         public/assets/tabler/dist/icons/png public/assets/tabler/dist/icons/webfont )

echo "== 3. production dependencies"
( cd "$APP" && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --prefer-dist \
      --optimize-autoloader --no-scripts --quiet )
# A package Composer had to clone (dist download refused, e.g. no GitHub token) is replaced by `git archive` of the
# locked commit: the same tree a dist zipball holds, honouring the package's export-ignore (tests, fixtures, .git).
SOURCE_PKGS=$(cd "$APP" && find vendor -mindepth 3 -maxdepth 3 -name .git -type d | sed 's#/.git$##')
if [ -n "$SOURCE_PKGS" ]; then
    echo "   $(echo "$SOURCE_PKGS" | wc -l) package(s) were cloned from source; normalising to dist form"
    for PKG in $SOURCE_PKGS; do
        TMP=$(mktemp -d)
        git -C "$APP/$PKG" archive --format=tar HEAD | tar -x -C "$TMP"
        rm -rf "${APP:?}/$PKG" && mv "$TMP" "$APP/$PKG"
    done
    ( cd "$APP" && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --optimize --no-scripts --quiet )
fi
rm -f "$APP"/bootstrap/cache/*.php
echo "$SHA" > "$APP/REVISION"

echo "== 4. scan for forbidden content"
BAD=$( cd "$APP" && {
    find . -name '.env' -o -name '.env.*' ! -name '.env.example' -o -name '*.log' -o -name '*.sql' -o -name '*.sql.gz' \
         -o -name '*.dump' -o -name '*.zip' -o -name 'node_modules' -o -name '.git' -o -name '.phpunit.result.cache' \
         -o -name '*.pem' -o -name '*.key' -o -name 'auth.json' | grep -v '^./vendor/.*/tests\?/' || true
    find storage bootstrap/cache -type f ! -name '.gitignore' || true
    grep -rlE 'APP_KEY=base64:[A-Za-z0-9+/=]{20,}|BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY' --exclude-dir=vendor . || true
} | sort -u )
if [ -n "$BAD" ]; then echo "REFUSED: forbidden content:"; echo "$BAD"; exit 1; fi
echo "clean"

echo "== 5. smoke check: the archive boots with production dependencies"
( cd "$APP" && cp .env.example .env && php artisan key:generate --no-interaction >/dev/null \
  && php artisan package:discover >/dev/null && php artisan route:list --no-ansi >/dev/null \
  && php artisan list v1 --no-ansi | grep -q 'v1:install' && php -r 'exit(class_exists("Pest\\TestSuite") ? 1 : 0);' \
  && rm -f .env bootstrap/cache/*.php && find storage -type f ! -name .gitignore -delete ) \
  || { echo "REFUSED: the archive does not boot"; exit 1; }

echo "== 6. package"
rm -f "$OUT/$NAME.zip" "$OUT/$NAME.tar.gz"
( cd "$STAGE" && tar -czf "$OUT/$NAME.tar.gz" "$NAME" && zip -qr -X "$OUT/$NAME.zip" "$NAME" )
FILES=$(find "$APP" -type f | wc -l)
{
    echo "name=$NAME"
    echo "version=$VERSION"
    echo "commit=$SHA"
    echo "built_utc=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    echo "files=$FILES"
    echo "unpacked_bytes=$(du -sb "$APP" | cut -f1)"
    echo "vendor_packages=$(cd "$APP" && COMPOSER_ALLOW_SUPERUSER=1 composer show --no-dev --format=json 2>/dev/null | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo count($j["installed"]??[]);')"
    echo "php_required=$(php -r '$j=json_decode(file_get_contents($argv[1]),true); echo $j["require"]["php"];' "$APP/composer.json")"
    echo "migrations=$(ls "$APP"/database/migrations/*.php | wc -l)"
} > "$OUT/MANIFEST.txt"
( cd "$OUT" && sha256sum "$NAME.zip" "$NAME.tar.gz" MANIFEST.txt > SHA256SUMS )
ls -la "$OUT"
echo "RELEASE OK: $OUT/$NAME.zip"
