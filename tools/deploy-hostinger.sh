#!/usr/bin/env bash
# One-step update of the live shop. Guide: docs/deployment-hostinger.md
# Stops at the first problem. Never touches .env or APP_KEY, never deletes data.
set -Eeuo pipefail

APP="${APP:-$HOME/domains/cleannorganics.com/cleann_organics}"
WEB="${WEB:-$HOME/domains/cleannorganics.com/public_html}"
URL="${URL:-https://cleannorganics.com}"
BRANCH="${BRANCH:-main}"
EXPECTED_LIVE="${EXPECTED_LIVE:-ca53b68}"   # the version this release was tested on top of
BACKUPS="${BACKUPS:-$HOME/backups}"
PHP="${PHP:-php}"
COMPOSER_CMD="${COMPOSER_CMD:-composer}"

STEP="checks"; OLD=""; DOWN=0; CNF=""
say()  { STEP="$1"; printf '\n== %s\n' "$1"; }
stop() { echo "STOPPED: $*" >&2; exit 1; }
finish() {
  code=$?
  [ -n "$CNF" ] && rm -f "$CNF"
  if [ "$code" -ne 0 ]; then
    echo; echo "STOPPED during: $STEP"
    [ "$DOWN" = 1 ] && echo "The shop is in maintenance mode. Do not improvise; see docs/rollback.md."
    [ "$DOWN" = 0 ] && echo "Nothing on the live shop was changed."
    [ -n "$OLD" ] && echo "Version before the update: $OLD"
  fi
}
trap finish EXIT

say "Checks"
cd "$APP"
[ -d "$WEB" ] || stop "public folder not found: $WEB"
[ "$(grep -c '^APP_KEY=base64:' .env)" = 1 ] || stop "APP_KEY is not set as expected"
KEY_BEFORE=$(grep '^APP_KEY=' .env | sha256sum)
OLD=$(git rev-parse HEAD)
case "$OLD" in "$EXPECTED_LIVE"*) ;; *) stop "live version is $OLD, expected $EXPECTED_LIVE" ;; esac
[ -z "$(git status --porcelain --untracked-files=no)" ] || { git status --short; stop "files were changed on the server by hand"; }
$PHP -r 'exit(PHP_VERSION_ID >= 80200 && function_exists("imagewebp") ? 0 : 1);' || stop "PHP 8.2 or newer with WebP support is needed"
command -v "${COMPOSER_CMD%% *}" >/dev/null || stop "composer not found"
command -v mysqldump >/dev/null || stop "mysqldump not found"
git fetch --quiet origin "$BRANCH"
NEW=$(git rev-parse FETCH_HEAD)
git merge-base --is-ancestor "$OLD" "$NEW" || stop "the new version does not build on the live one"
[ "$OLD" != "$NEW" ] || stop "$BRANCH holds no newer version yet"
echo "from ${OLD:0:7} to ${NEW:0:7}, PHP $($PHP -r 'echo PHP_VERSION;')"

say "Backup"
STAMP=$(date +%F-%H%M%S)
umask 077; mkdir -p "$BACKUPS"; chmod 700 "$BACKUPS"
cp .env "$BACKUPS/env-$STAMP"
CNF=$(mktemp)
# Database access is read through the shop itself and never printed.
DB=$($PHP -r '
  require "vendor/autoload.php"; $app = require "bootstrap/app.php";
  $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  $c = config("database.connections.".config("database.default"));
  if (! in_array($c["driver"], ["mysql", "mariadb"], true)) { exit(1); }
  $q = fn ($v) => "\"".addcslashes((string) $v, "\"\\")."\"";
  $o = "[client]\nuser=".$q($c["username"])."\npassword=".$q($c["password"])."\n";
  $o .= empty($c["unix_socket"]) ? "host=".$q($c["host"])."\nport=".$c["port"]."\n" : "socket=".$q($c["unix_socket"])."\n";
  file_put_contents($argv[1], $o); echo $c["database"];' "$CNF") || stop "could not read the database settings"
dump() { mysqldump --defaults-extra-file="$CNF" --single-transaction --no-tablespaces "$DB" | gzip > "$1"; }
dump "$BACKUPS/db-before-$STAMP.sql.gz"
zcat "$BACKUPS/db-before-$STAMP.sql.gz" | tail -1 | grep -q 'Dump completed' || stop "the database backup is not complete"
tar -czf "$BACKUPS/web-$STAMP.tar.gz" -C "$WEB" $(cd "$WEB" && ls -d css js assets images 2>/dev/null)
tar -czf "$BACKUPS/uploads-$STAMP.tar.gz" -C storage app
tar -tzf "$BACKUPS/web-$STAMP.tar.gz" >/dev/null
tar -tzf "$BACKUPS/uploads-$STAMP.tar.gz" >/dev/null
ls -lh "$BACKUPS" | grep "$STAMP"
umask 022

figures() { $PHP -r '
  require "vendor/autoload.php"; $app = require "bootstrap/app.php";
  $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
  foreach (["orders" => "SELECT COUNT(*) n, SUM(grand_total) s FROM orders",
            "payments" => "SELECT status, COUNT(*) n, SUM(amount) s FROM payments GROUP BY status ORDER BY CAST(status AS CHAR)",
            "stock" => "SELECT COUNT(*) n, SUM(stock_quantity) s FROM product_variants",
            "users" => "SELECT role, status, COUNT(*) n FROM users GROUP BY role, status ORDER BY CAST(role AS CHAR), CAST(status AS CHAR)"] as $k => $q) {
    echo $k, " ", json_encode(Illuminate\Support\Facades\DB::select($q)), "\n"; }'; }

say "Maintenance mode"
DOWN=1
$PHP artisan down --retry=60
BEFORE=$(figures)
# Second copy: anything that arrived while the first one was being made.
( umask 077; dump "$BACKUPS/db-$STAMP.sql.gz" )
zcat "$BACKUPS/db-$STAMP.sql.gz" | tail -1 | grep -q 'Dump completed' || stop "the final database backup is not complete"

say "New version"
git merge --ff-only --quiet "$NEW"
$COMPOSER_CMD install --no-dev --optimize-autoloader --no-interaction --no-progress
$COMPOSER_CMD check-platform-reqs --no-dev >/dev/null || stop "the server lacks something a package needs"

say "Database"
$PHP artisan optimize:clear >/dev/null
$PHP artisan migrate --force
AFTER=$(figures)
echo "$AFTER"
[ "$BEFORE" = "$AFTER" ] || { echo "before:"; echo "$BEFORE"; stop "orders, payments, stock or accounts differ after the update"; }
echo "orders, payments, stock and accounts are unchanged"

say "Public files"
# What this release changed under public/. index.php and .htaccess differ on purpose: the site lives in its own folder.
CHANGED=$(git diff --name-only --diff-filter=AM "$OLD" "$NEW" -- public | sed 's#^public/##' | grep -vxE 'index\.php|\.htaccess|robots\.txt' || true)
[ -n "$CHANGED" ] || echo "none changed"
while IFS= read -r f; do
  [ -n "$f" ] || continue
  # Folders made here must be readable by the web server.
  (umask 022; mkdir -p "$WEB/$(dirname "$f")"); chmod 755 "$WEB/$(dirname "$f")"
  cp "$APP/public/$f" "$WEB/$f"; chmod 644 "$WEB/$f"; cmp "$APP/public/$f" "$WEB/$f"; echo "ok $f"
done <<< "$CHANGED"

say "Caches and pictures"
$PHP artisan config:cache; $PHP artisan route:cache; $PHP artisan view:cache
$PHP artisan images:sizes
[ "$(grep '^APP_KEY=' .env | sha256sum)" = "$KEY_BEFORE" ] || stop "APP_KEY changed"

say "Open the shop"
$PHP artisan up
DOWN=0
bad=0
for u in / /shop /sitemap.xml /css/storefront.css /js/share.js /images/placeholders/product.svg; do
  c=$(curl -s -o /dev/null -w '%{http_code}' "$URL$u?check=$STAMP" || true)
  echo "$c $u"; [ "$c" = 200 ] || bad=1
done
echo; echo "Updated ${OLD:0:7} to $(git rev-parse --short HEAD). Backups: $BACKUPS (*-$STAMP*)"
[ "$bad" = 0 ] || echo "ATTENTION: a page above did not answer 200. Send this output before doing anything else."
$PHP artisan schedule:list
