# Deploying to Hostinger

Only after your approval. Never paste a password into a chat or ticket.

**The short way.** One script does steps 1, 2, 4, 5 and 6, stops at the first problem and says what state the shop is in. Over SSH, once the release is on `main`:

```
cd ~/domains/cleannorganics.com/cleann_organics && git fetch origin main && git show FETCH_HEAD:tools/deploy-hostinger.sh > ~/deploy.sh && bash ~/deploy.sh
```

The live version is `ca065f2` since 1 January 2027; the script refuses to start on any other or when files were changed on the server. **The unpaid-orders release adds four empty columns to `orders`** and changes no existing row; the script runs that migration. Step 3 and the table in step 4 belong to the December release. It makes the backups, compares orders, payments, stock and accounts before and after, and never touches `.env` or `APP_KEY`. Then continue with step 8.

**The long way.** Run the blocks below one at a time. Stop when a line fails.

| | |
|---|---|
| Expected production commit | `016dbd3`. The live pages match it; step 1 confirms it |
| New release | `release/2026-12-final`, after it has been merged into `main` with your approval |
| New `.env` values | None required. Keep `APP_KEY`: saved passwords depend on it |
| New packages | Security updates in `composer.lock`, two small new packages ([dependencies.md](dependencies.md)). The live site already runs PHP 8.3; leave it. `php -v` in SSH must also say 8.2 or newer |

## 1. Look

```
APP=~/domains/cleannorganics.com/cleann_organics
WEB=~/domains/cleannorganics.com/public_html
cd $APP
git rev-parse --short HEAD          # expect 016dbd3. Write it down: this is the way back
git status --short                  # expect nothing
php -v | head -1
php -r 'var_dump(function_exists("imagewebp"));'      # expect true
php artisan db:show | head -12                         # MariaDB version, expect 10.6 or newer
php artisan migrate:status --pending                  # expect none
crontab -l                                            # may be empty: the job is kept in hPanel, see step 7
grep -c '^APP_KEY=base64:' .env                       # expect 1. Never create a new key
```

## 2. Back up and check the backup

```
STAMP=$(date +%F-%H%M); mkdir -p ~/backups && chmod 700 ~/backups
cp .env ~/backups/env-$STAMP && chmod 600 ~/backups/env-$STAMP
mysqldump --single-transaction --routines -u DB_USER -p DB_NAME | gzip > ~/backups/db-$STAMP.sql.gz
tar -czf ~/backups/web-$STAMP.tar.gz -C $WEB css js assets images
tar -czf ~/backups/uploads-$STAMP.tar.gz -C $APP/storage app
gzip -t ~/backups/db-$STAMP.sql.gz && zcat ~/backups/db-$STAMP.sql.gz | tail -1    # expect "Dump completed"
tar -tzf ~/backups/web-$STAMP.tar.gz | wc -l
ls -lh ~/backups; echo $STAMP
```

Download the four files as well.

## 3. Try the database step on a copy

Recommended, because the update has only been tried with invented data. In hPanel create an empty second database, load the dump into it, and run the migrations against **that** name:

```
zcat ~/backups/db-$STAMP.sql.gz | mysql -u COPY_USER -p COPY_DB
```

The new code is needed for this, so use a second folder, not `$APP`: `git clone` the repository there, `composer install --no-dev`, and a `.env` with the copy's name, user and password, `MAIL_MAILER=log`, and **no** Razorpay or NimbusPost keys. Then `php artisan migrate --force` there, and compare in both databases:

```
SELECT COUNT(*), SUM(grand_total) FROM orders;
SELECT status, COUNT(*), SUM(amount) FROM payments GROUP BY status;
SELECT COUNT(*), SUM(stock_quantity) FROM product_variants;
SELECT role, status, COUNT(*) FROM users GROUP BY role, status;
```

All four must be equal. Delete the copy afterwards; it holds customer data.

## 4. Code and database

```
cd $APP
php artisan down --retry=60
git pull --ff-only origin main
composer install --no-dev --optimize-autoloader
composer check-platform-reqs --no-dev         # every line "success"
composer audit --locked --no-dev              # expect no advisories
php artisan migrate:status --pending          # expect exactly the nine below
php artisan migrate --force
```

| Migration | Effect on existing data |
|---|---|
| `2026_12_26_100000` integration settings | New tables |
| `2026_12_26_110000` email deliveries | New table |
| `2026_12_26_120000` site name | "CleannOrganics" becomes "Cleann Organics", only if it is exactly the old text |
| `2026_12_26_130000` old addresses | New table |
| `2026_12_26_140000` staff, roles, activity log | `users.role` accepts more values; no account changes its rights |
| `2026_12_26_150000` order life cycle | New tables; two status columns accept more values; one opening stock line per variant |
| `2026_12_26_160000` second payments | New table; one new column on payments |
| `2026_12_26_170000` drafts, related products | New tables |
| `2026_12_26_180000` indexes | Speed only |

If a migration stops, leave the site in maintenance mode and send me the message. Do not run it with other options.

## 5. Public files

`git pull` does not change `public_html`. These eight files changed; `product.svg` and `share.js` are copied again because the live site answered 404 and 403 for them.

```
mkdir -p $WEB/images/placeholders
for f in css/storefront.css css/style.css js/main.js js/product.js js/storefront.js js/share.js \
  assets/css/admin-panel.css assets/css/admin-custom.css assets/js/admin-panel.js \
  images/placeholders/product.svg; do
  cp $APP/public/$f $WEB/$f && chmod 644 $WEB/$f && cmp $APP/public/$f $WEB/$f && echo "ok $f"
done
ls -ld $WEB/js $WEB/images $WEB/images/placeholders $WEB/storage     # folders drwxr-xr-x; storage is a link
```

Expect ten times "ok". Do not change permissions of whole folder trees.

## 6. Caches, pictures, open

```
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan images:sizes            # makes smaller copies; uploads stay as they are
php artisan up
for u in / /shop /sitemap.xml /css/storefront.css /js/share.js /images/placeholders/product.svg; do
  curl -s -o /dev/null -w "%{http_code} $u\n" "https://cleannorganics.com$u?check=$STAMP"; done      # expect 200
```

If an old style or picture remains, clear the cache in hPanel → CDN.

## 7. Scheduler

Set up on 27 December 2026 in hPanel → Advanced → Cron Jobs, type "Custom", every minute, and seen running:

```
/usr/bin/php /home/u184704256/domains/cleannorganics.com/cleann_organics/artisan schedule:run
```

Hostinger never ran the usual form with `cd … && …`: it does not accept special characters such as `&&` or `>` in the command.

Check with `php artisan schedule:list`.

| Task | How often | Without the cron |
|---|---|---|
| `orders:reconcile` | 15 minutes | Unclear refunds and courier cancellations wait until someone presses the check button |
| `notifications:retry` | 30 minutes | Failed emails are not tried again by themselves |
| `nimbuspost:sync-tracking` | 1 hour | Tracking is updated only from the order page |
| `orders:expire-unpaid` | Every 5 minutes | Stock of unpaid online orders stays reserved until someone opens the order or uses Sales → Unpaid online orders |
| `carts:prune-guest` | Daily | Old rows stay; expired carts are ignored anyway |
| `images:sizes` | Daily | Only pictures copied in by hand lack small copies |

Planned publishing of texts works by the clock and needs no cron. **No queue worker is needed.** Set `MAIL_NOTIFICATIONS_QUEUE=true` only if `php artisan queue:work` really runs all the time; otherwise no notification leaves.

## 8. First settings, on the same day

1. **Settings → Homepage & offers: flat shipping charge 60, free from 499.** If a value is missing or unusable, the shop now charges ₹60 below ₹499 instead of shipping for free, and the bell asks you to confirm.
2. `grep SESSION_LIFETIME .env` must say 1440. The live cookie showed 2 hours.
3. Leave Settings → Order policies as it is.
4. Fill in the "after" column of [integration-acceptance.md](integration-acceptance.md). A difference means: go back.
5. Then switch the services on in the order given there.

## 9. Check

- Home, shop, a product, cart and sign-in, on a computer and a real phone.
- A cart of ₹499 ships free, one below shows ₹60. Stop before placing the order.
- Admin: dashboard, one old order, one old payment, Inventory → Stock movements, Reports → Reconciliation.
- An order from before the update shows the same amounts and dates as before.
- `tail -50 $APP/storage/logs/laravel.log` shows no new errors.

Going back: [rollback.md](rollback.md).
