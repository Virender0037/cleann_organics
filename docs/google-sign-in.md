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

After the release: `php artisan mail:check` shows the same without secrets, and `php artisan mail:check --to=your@address` sends one real message. Then test "Forget Password" with a real customer account.

## 3. Deploy (Hostinger, one step at a time)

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
composer install --no-dev --optimize-autoloader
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

1. Admin → Settings → Google Sign-In: enter the Client ID, Client Secret, your password, and `cleannindia20@gmail.com` (plus a second test address) as testers. Save.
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

## 6. Proposed privacy policy text (for review, not published)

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
> For help, contact us on WhatsApp at +91 9999667014.

To confirm before publishing:

- **The retention period.** None is assumed. Once decided, set `ORDER_PERSONAL_DATA_RETENTION_MONTHS` in `.env`. `php artisan orders:purge-personal-data` then lists, and with `--force` removes, names, phones, street addresses and notes on older orders of deleted accounts. Amounts, taxes and payments stay. It never runs by itself.
- **Data this does not cover.** Messages sent through the contact form, uploaded UPI payment screenshots and the courier's own records are not removed with the account. Handle requests about them by hand.
- Whether a support email should be added.
