# Going back to the old version

**Go back with the code. Leave the database as it is.** I tried this on 26 December: the old code (`016dbd3`) ran on the updated demo database, all its pages opened, and an order was placed and packed.

```
APP=~/domains/cleannorganics.com/cleann_organics
WEB=~/domains/cleannorganics.com/public_html
cd $APP && php artisan down --retry=60
git switch --detach 016dbd3                     # the commit noted in step 1 of the deployment
composer install --no-dev --optimize-autoloader
tar -xzf ~/backups/web-STAMP.tar.gz -C $WEB      # STAMP from step 2 of the deployment
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```

Later, `git switch main` returns to the newer code.

## What changes while the old code runs

- Google, Razorpay and NimbusPost settings that were saved before the release keep working: neither the release nor going back changes them.
- Refunds, returns, cancellations and logs stay stored but are not shown. **Reports count refunded money as income again.**
- Mail and NimbusPost use `.env` again, not the values saved in the admin panel.
- Staff with a role other than superadmin cannot sign in to the admin panel.
- Stock changes are not written to the stock history. After returning to the new version, compare the stock once and correct it with Adjust stock.
- `refund.*` webhooks are ignored. After returning, open unfinished refunds and press Check with Razorpay.
- **An empty shipping charge means free shipping again.** Save ₹60 before going back.
- The older, unpatched packages run again ([dependencies.md](dependencies.md)).
- Packing slips are not available.
- If addresses were cleaned up, old links no longer redirect.

## Never

- **Do not run `migrate:rollback`.** The money, stock and log tables are deliberately not removed by it, and others are.
- **Do not load the old database backup over the live one** once an order or payment has come in. Those would be lost, while the customers have paid.

If data is really wrong: put the site in maintenance mode, make a new dump first, load the old backup into a **second** database, and copy back only the wrong rows after comparing them with Razorpay and the bank.
