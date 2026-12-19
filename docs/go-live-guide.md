# Go-live guide (19 December 2026)

Commands run on the Hostinger server over SSH. Never paste credentials into chat, tickets or Git.

```
APP=~/domains/cleannorganics.com/cleann_organics
WEB=~/domains/cleannorganics.com/public_html
```

## 1. Deploy

```
cd $APP && git rev-parse --short HEAD          # note it: this is the rollback commit
mkdir -p ~/backups && cp .env ~/backups/env-$(date +%F-%H%M)
mysqldump -u DB_USER -p DB_NAME | gzip > ~/backups/db-$(date +%F-%H%M).sql.gz
gzip -t ~/backups/db-*.sql.gz && ls -lh ~/backups   # the dump must not be near 0 bytes

php artisan down
git pull --ff-only origin main
composer install --no-dev --optimize-autoloader
php artisan migrate:status --pending           # expect one: ..._use_live_free_shipping_amount_in_faq
php artisan migrate --force
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

The migration changes the text of one FAQ ("Do you offer free shipping?") from a typed amount to the live setting.
No public CSS or JS changed in this release, so there are no assets to copy.

Rollback: `git checkout <noted commit>`, restore `.env` if it was changed, then run the cache line again. Do not run
`migrate:rollback`; restore the database backup only if data is wrong.

## 2. Share button (share.js returns 403)

The file exists on the server but the web server may not read it. Look first:

```
cd $WEB/js && ls -ld . && ls -l share.js cart.js && cmp share.js $APP/public/js/share.js && echo same
```

Fix only that file:

```
cp $APP/public/js/share.js $WEB/js/share.js && chmod 644 $WEB/js/share.js
curl -sI "https://cleannorganics.com/js/share.js?check=$(date +%s)" | head -3     # expect 200
```

If it is still 403, `ls -ld` must show `drwxr-xr-x` on `js`; if not, `chmod 755 $WEB/js`. Then clear the cache for that
file in hPanel → CDN. Do not change permissions recursively.

## 3. Sessions (24 h customers, 2 h / 12 h admins)

The code already does this; the live cookie lasting 2 hours means `.env` overrides it.

```
cd $APP
grep -nE '^(SESSION_LIFETIME|SESSION_EXPIRE_ON_CLOSE|AUTH_REMEMBER_MINUTES|ADMIN_SESSION_)' .env   # duplicates? the last one wins
php artisan tinker --execute="dump(config('session.lifetime'), config('auth.guards.web.remember'), config('auth.admin_session'))"
```

Keep one `SESSION_LIFETIME=1440`, delete `ADMIN_SESSION_*` lines unless they say 120 and 720, then
`php artisan config:cache`. Expected: 1440, 43200, idle 120, absolute 720. Old cookies keep 2 hours until the next page
view. Check with `curl -sI https://cleannorganics.com | grep -i max-age` (86400).

## 4. Email (nothing is delivered today: `MAIL_MAILER=log`)

1. hPanel → Emails: use an existing mailbox on the domain, or create one such as `orders@cleannorganics.com`.
2. In `.env`:

```
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=
MAIL_FROM_NAME="CleannOrganics"
```

`MAIL_FROM_ADDRESS` must be the mailbox itself. Put the password in quotes.

3. `php artisan config:cache && php artisan mail:check --to=YOUR_OWN_ADDRESS`. Never run `config:show mail`; it prints the password.
4. Confirm the test email, then a password-reset email, then a reset for a Google-only account, all really arrive.

The only email the shop sends is the password reset. There is no registration or order-confirmation email yet.

## 5. Razorpay Live

Until then, customers on the live site are offered Cash on Delivery and Bank Transfer only. To test in Test Mode, put
the test customer's email in `.env` as `RAZORPAY_TEST_CUSTOMERS=` and run `php artisan config:cache`.

1. Razorpay dashboard, **Live** mode → Settings → API Keys: get the key id and secret.
2. Live mode → Webhooks → Add: URL `https://cleannorganics.com/api/webhooks/razorpay`, events `payment.captured`,
   `payment.failed`, `order.paid`, and a new long random secret.
3. Site admin → Settings → Payment Gateway: save the three Live values (asks for your admin password), then **Test connection**.
4. Switch to Live Mode and confirm.
5. Pay for one small real order, check it shows Paid and the webhook shows 200 in Razorpay, then refund it there.

Leave the existing `RAZORPAY_*` values in `.env`: they identify older test payments.

## 6. NimbusPost

In `.env` (key from NimbusPost → Settings → API Keys, role **admin**):

```
NIMBUSPOST_ENABLED=true
NIMBUSPOST_API_KEY=
NIMBUSPOST_API_SECRET=
NIMBUSPOST_WAREHOUSE_ID=
NIMBUSPOST_PICKUP_PINCODE=
```

Then `php artisan config:cache && php artisan nimbuspost:check`. It only reads: it shows which values are set and
confirms the warehouse. It never books, schedules a pickup or spends wallet balance. If the key has an IP allowlist,
add the server's IP. What customers pay for shipping never depends on NimbusPost's price.

## 7. Opening Google Sign-In to everyone

Keep "testers only" until all of these are true: the reset email really arrives (section 4); a Google-only customer has
set a password by email; a Google account that is not a tester is refused on the live site; the privacy policy wording
is approved and published; Google has verified the brand. Details: `docs/google-sign-in.md`.
