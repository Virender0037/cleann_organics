# Release of December 2026: deployment, acceptance and privacy text

Covers sessions, guest-cart recovery, product sharing and SEO, Razorpay settings, Google Sign-In and account deletion, which deploy together.

Status: tested locally with a **mocked** Google. No real Google sign-in has been made yet.

## 1. Before deploying

1. These features build on each other, so they are deployed as one release.
2. `https://www.cleannorganics.com/` currently answers 200 instead of redirecting. A customer who starts on `www` would come back from Google to the non-www address without their session, and the sign-in would fail. `APP_CANONICAL_HOST=cleannorganics.com` fixes this (the redirect is part of this release).
3. Configure real email (section 2). With `MAIL_MAILER=log`, "Forget Password" sends nothing. Customers who registered with Google, or who forgot the password of an account they want to connect, depend on it. Values saved in Admin → Settings → Email are **not** used to send email; only `MAIL_*` in `.env` is.
4. PHP 8.2 or newer (the live site reports 8.3). Extensions: openssl, curl, mbstring, json, pdo_mysql. No Composer change: `laravel/socialite` 5.28 was already installed.

## 2. Email

Read-only check that works on the live site before this release (never run `config:show mail`: it prints the password):

```bash
cd ~/domains/cleannorganics.com/cleann_organics
php artisan config:show mail.default
php artisan config:show mail.mailers.smtp.host
php artisan config:show mail.mailers.smtp.port
php artisan config:show mail.from
php artisan tinker --execute='echo "username: ".(filled(config("mail.mailers.smtp.username"))?"set":"MISSING").", password: ".(filled(config("mail.mailers.smtp.password"))?"set":"MISSING").PHP_EOL;'
```

`log` or `array` as the default means nothing is delivered. `hello@example.com` means the sender is not configured. For a Hostinger mailbox the usual values are below; confirm them in hPanel → Emails, and type the password into `.env` yourself:

```
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=465
MAIL_USERNAME=the full mailbox address
MAIL_PASSWORD=the mailbox password
MAIL_FROM_ADDRESS=the same mailbox address
MAIL_FROM_NAME="Cleann Organics"
```

After the release: `php artisan mail:check` shows the same without secrets, and `php artisan mail:check --to=your@address` sends one real message. Then test a real password reset:

1. Use a customer account whose inbox you control, never the admin account.
2. Open `https://cleannorganics.com/forgot-password`, enter that address and submit once.
3. The email should arrive within a few minutes. Check the spam folder, the sender name and that the link starts with `https://cleannorganics.com/`.
4. Set a new password, sign in with it, and confirm the same link no longer works.
5. If nothing arrives: `tail -n 40 storage/logs/laravel.log`. Do not share the output without checking it for personal data.

Google Sign-In stays testers-only until this has passed: it is the only way back in for a customer without a password.

## 3. Deploy (Hostinger, one step at a time)

### 3a. Read-only migration check

Seven migrations were pending on the local database. Production may already have some of them, so check instead of assuming. Nothing here changes anything:

```bash
cd ~/domains/cleannorganics.com/cleann_organics
git log -1 --format='%H %ad %s'
git status --short
php artisan migrate:status | tail -n 25
php artisan migrate:status --pending
```

- [ ] The production commit is known. `b5c4d4b` is the commit before this release.
- [ ] `git status` shows no changed tracked files. If it does, stop and look at them first.
- [ ] Each of these is recorded as *Ran* or *Pending*:
  - `2026_10_07_100000_add_v2_tracking_fields_to_shipments_table`
  - `2026_10_18_100000_add_mrp_to_product_variants_table`
  - `2026_10_18_100100_widen_courier_id_on_shipments_table`
- [ ] The four December migrations are not listed yet; they arrive with the new code:
  - `2026_12_04_100000_create_guest_carts_table`
  - `2026_12_04_110000_create_payment_gateway_settings_tables`
  - `2026_12_19_100000_create_google_sign_in_tables`
  - `2026_12_19_110000_protect_financial_records_from_account_deletion`
- [ ] Any other pending migration: stop and review it first.
- [ ] The database backup below ends with "Dump completed" and a copy is stored off the server.
- [ ] The `RAZORPAY_*` lines are still in `.env`.

Record the counts, and run the same command again after the migration. They must match, apart from new orders or sign-ups:

```bash
php artisan tinker --execute='foreach (["users","products","product_variants","orders","order_items","payments","shipments","returns"] as $t) { echo $t.": ".DB::table($t)->count().PHP_EOL; }'
```

### 3b. Backup and deploy

```bash
cd ~/domains/cleannorganics.com/cleann_organics
git log -1 --format=%H                       # note this: the rollback commit
php artisan migrate:status | grep -i pending # note what is pending
mkdir -p ~/backups
mysqldump -u DB_USER -p DB_NAME | gzip > ~/backups/before-google.sql.gz
gunzip -c ~/backups/before-google.sql.gz | tail -1     # must say "Dump completed"
cp .env ~/backups/env-before-google                    # contains APP_KEY, which decrypts the saved secrets
tar czf ~/backups/public_html-before-google.tar.gz -C ~/domains/cleannorganics.com public_html
```

Add to `.env`, or change the line if it is already there. No Google or Razorpay credentials here; they go into the admin panel. Keep the existing `RAZORPAY_*` lines until the migration has run: it uses the key's prefix to record whether earlier payments were Test or Live.

```
APP_CANONICAL_HOST=cleannorganics.com
SESSION_LIFETIME=1440
GOOGLE_SIGN_IN_ENABLED=false
GOOGLE_REDIRECT_URI=https://cleannorganics.com/auth/google/callback
```

```bash
php artisan down
git pull --ff-only origin main
php artisan config:clear
composer install --no-dev --optimize-autoloader
php artisan migrate:status --pending   # only the migrations reviewed in 3a; otherwise stop
php artisan migrate --force
cp public/css/style.css ../public_html/css/style.css
cp public/js/cart.js public/js/wishlist.js public/js/share.js ../public_html/js/
cp public/robots.txt ../public_html/robots.txt
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan up
```

Google settings live in the database and apply at once: no cache clearing after changing them in the admin panel.

Check: `curl -sI https://www.cleannorganics.com/ | head -3` shows a 301 to the non-www address, `/sign-in` shows no Google button, and `/auth/google/redirect` leads back to `/sign-in`.

Sessions: customers stay signed in. The admin panel gets its own sign-in, so admins sign in once more.

Scheduler: one cron entry, if not there yet: `* * * * * cd ~/domains/cleannorganics.com/cleann_organics && php artisan schedule:run >> /dev/null 2>&1`.

Razorpay: register the Test and Live webhooks at `https://cleannorganics.com/api/webhooks/razorpay` (the non-www address), each with its own secret.

## 4. Rollback

- Fastest: Admin → Settings → Google Sign-In → **Disable**. No deployment needed.
- Code, using the commit noted in section 3:

  ```bash
  cd ~/domains/cleannorganics.com/cleann_organics
  php artisan down
  git checkout ROLLBACK_COMMIT
  cp ~/backups/env-before-google .env
  composer install --no-dev --optimize-autoloader
  tar xzf ~/backups/public_html-before-google.tar.gz -C ~/domains/cleannorganics.com
  php artisan optimize:clear
  php artisan config:cache
  php artisan up
  ```

  Leave the database as it is: the older code ignores the new tables and columns. With the older code, deleting an account that has orders fails with an error instead of deleting the orders, which is the safe outcome. Razorpay goes back to the keys in `.env`.
- Restore the database backup only if the data itself is damaged; it would lose orders placed since. Do not use `migrate:rollback`: it deletes the saved Google links.

## 5. Live acceptance

1. Admin → Settings → Google Sign-In: enter the Client ID, Client Secret, your password, and the approved test address (plus a second one) as testers. Save.
2. Check that the callback URL shown is exactly the one in Google Cloud.
3. **Verify configuration** and choose a Google account. Expect "Verified". This is the first real Google sign-in.
4. **Enable**. It starts as *testers only*: customers see nothing.
5. Open the **test link** in a private window and on a phone, then check:
   - [ ] a new test address gets an account and reaches the dashboard
   - [ ] a guest cart survives, and starting from checkout returns to checkout
   - [ ] an existing email/password customer is asked for the password, then connected
   - [ ] signing in again needs no password
   - [ ] cancelling at Google shows a friendly message
   - [ ] the admin's own email address is refused
   - [ ] a Google address that is not listed is refused
   - [ ] `/admin` still asks for the admin password
   - [ ] a COD order can be placed (there is no cancel button: do not confirm or ship it)
   - [ ] a Razorpay **Test Mode** order shows as paid, and the admin order page refuses to ship it. Test Mode applies to **every** customer while it is on, so do this at a quiet time, switch back straight after, and check for orders placed meanwhile
   - [ ] deleting a test account that has an order keeps the order in admin, shown as "Deleted customer"
   - [ ] "Forget Password" delivers an email
6. Publish the approved privacy text (below), then complete Google's publishing and brand verification.
7. **Open to all customers**.

Local testing with real Google: register `http://127.0.0.1:8000/auth/google/callback` in a separate development OAuth client, and browse with `http://127.0.0.1:8000` (not `localhost`, which is a different host to Google and to the session cookie).

### Razorpay

1. Admin → Settings → Payment Gateway: check which mode is active and that its status shows as configured.
2. In the Razorpay Dashboard, for Test and Live separately: webhook `https://cleannorganics.com/api/webhooks/razorpay`, events `payment.captured`, `payment.failed`, `order.paid`, with that mode's own secret.
3. Test Mode order at a quiet time: it shows as paid in admin, is marked Test, and cannot be shipped. Switch back to Live and check for orders placed meanwhile.
4. A live payment is a separate decision: a real, small order by the owner, compared with the Razorpay Dashboard. Refunds are made in the Razorpay Dashboard; the shop has no refund function.

### NimbusPost

1. `php artisan nimbuspost:check` is read-only: it should report "Authentication OK" and a matching warehouse.
2. Open a real, unshipped order in admin and check that the shipment form appears. Do not book yet.
3. A live booking is a separate decision: use one real order that is due to ship, then check the AWB, label and tracking link. `php artisan nimbuspost:sync-tracking` then refreshes its status.

## 6. Proposed privacy policy text (approved in principle, not published)

The live policy says "Last Updated: January 2025". Update that date when this is published. Add as a new section before "YOUR RIGHTS" and renumber:

> **SIGN IN WITH GOOGLE (OPTIONAL)**
>
> You can create an account or sign in with Google. This is optional: you can always use an email address and password instead.
>
> If you choose Google, Google sends us your name, your email address, whether that address is verified, and an identification number for your Google account. It may also send a link to your profile picture, which we do not store. We do not receive your Google password, and we do not ask for access to your Gmail, contacts, files or other Google data.
>
> We use this information only to create your account, sign you in, and prevent duplicate accounts. We store your name, your email address and the Google identification number with your account. We do not store Google access tokens.
>
> If you already have an account with the same email address, we ask for your existing password before connecting it to Google.
>
> You can disconnect Google under Account Settings → Google Account. If you have no password yet, you are asked to set one first, so that you can still sign in. Disconnecting deletes the Google identification number from our records. You can also remove our access in your Google Account settings.
>
> We keep this information for as long as you have an account with us.
>
> **DELETING YOUR ACCOUNT**
>
> You can delete your account under Account Settings. We then delete your profile details, password, Google connection, saved addresses, wishlist, cart and product reviews, and sign you out on all devices. This cannot be undone.
>
> We keep the records of orders you have placed, including items, amounts, taxes, payments, delivery details and returns, because we need them for tax, accounting and legal purposes. [RETENTION PERIOD: to be confirmed by the business and its tax/legal adviser.]
>
> **MESSAGES AND PAYMENT SCREENSHOTS**
>
> Messages you send through our contact form are kept separately from your account and are not removed with it. If you uploaded a screenshot of a UPI payment for an earlier order, we keep it with that order's payment record. You can ask us about either.
>
> For help, contact us on WhatsApp at +91 9999667014.

To confirm before publishing:

- **The retention period.** None is assumed. Once decided, set `ORDER_PERSONAL_DATA_RETENTION_MONTHS` in `.env`. `php artisan orders:purge-personal-data` then lists, and with `--force` removes, names, phones, street addresses and notes on older orders of deleted accounts. Amounts, taxes and payments stay. It never runs by itself.
- **Contact-form messages** stay in Admin → Contact Messages until an admin deletes them there, which is permanent. Deleting a customer account does not remove them. On request, search by the customer's email address and delete by hand.
- **UPI payment screenshots** belong to older orders; new orders cannot add any. They are stored privately on the server (`storage/app/private/manual-upi-proofs`), can be opened only by the customer and an admin, and stay with the payment record. There is no delete button, and `orders:purge-personal-data` does not touch them. They may show a name, UPI ID or bank details, so the adviser should decide how long to keep them.
- **The courier** keeps its own shipment records.
- Whether a support email should be added.
