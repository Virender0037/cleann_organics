# Trying the release branch on your computer

Windows, **Command Prompt** (not PowerShell). The release gets its own folder and its own databases. Your project in `C:\xampp\htdocs\cleann_organics` and its database are not changed. Run one line at a time and stop when one fails.

You need Git, Composer, and MySQL started in the XAMPP Control Panel. In `C:\xampp\php\php.ini` the lines `extension=gd`, `extension=zip`, `extension=fileinfo`, `extension=pdo_sqlite` and `extension=sqlite3` must have no `;` in front.

## 1. Look at your project

```
cd C:\xampp\htdocs\cleann_organics
git status
git log -1 --oneline
```

Changes listed here stay where they are; the steps below do not touch them.

## 2. Fetch the release

```
git fetch origin
git branch -r
```

This only downloads. No file changes. If `origin/release/2026-12-final` is listed, go to step 3.

**If it is not listed**, the branch still has to be pushed. Put `cleann-organics-release.bundle` in `C:\cleann-backup` and run:

```
git bundle verify C:\cleann-backup\cleann-organics-release.bundle
git fetch C:\cleann-backup\cleann-organics-release.bundle release/2026-12-final:release/2026-12-final
git log -1 --format="%H %an" release/2026-12-final
git push -u origin release/2026-12-final
```

The first line must end with "is okay". The second adds the branch without touching your files. The last sends only this branch to GitHub; `main` stays as it is and nothing is deployed.

## 3. Check the commit

```
git log -1 --format="%H %an <%ae>" origin/release/2026-12-final
git log --oneline origin/main..origin/release/2026-12-final
git log -1 --oneline origin/main
```

Compare the first line with the commit in my report. `origin/main` must still be `016dbd3`.

## 4. A separate folder

```
git worktree add C:\xampp\htdocs\cleann_organics_release release/2026-12-final
cd C:\xampp\htdocs\cleann_organics_release
git status
```

Expect "On branch release/2026-12-final" and "nothing to commit".

## 4b. The security and QA fixes of 27 December

These are **not committed yet**. Put `cleann-organics-security-qa-fixes.patch` in `C:\cleann-backup`, stay in the release folder:

```
git log -1 --format=%H
git apply --check C:\cleann-backup\cleann-organics-security-qa-fixes.patch
git apply C:\cleann-backup\cleann-organics-security-qa-fixes.patch
```

The first line must show `c5867e95e1a101b783ee4e714c2987c8499b8b2d`. `--check` prints nothing when the patch fits.

## 5. Packages

```
php -v
composer install
composer check-platform-reqs
```

PHP must be 8.2 or newer.

## 6. Security audit

```
composer audit --locked --no-dev
composer audit --locked
```

Both should say "No security vulnerability advisories found". If not, send me the text. Do not run `composer update`.

## 7. Two empty databases, only for tests

```
C:\xampp\mysql\bin\mysql -u root -e "CREATE DATABASE IF NOT EXISTS cleann_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
C:\xampp\mysql\bin\mysql -u root -e "CREATE DATABASE IF NOT EXISTS cleann_race CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

If root has a password, add `-p`. **The tests empty these two databases every time.** Never put anything else in them.

## 8. Settings of the preview

Do **not** copy your old `.env`: it can hold real keys.

```
copy .env.example .env
php artisan key:generate
notepad .env
```

Set these and leave every Razorpay, NimbusPost and Google value empty:

```
APP_URL=http://127.0.0.1:8000
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=cleann_preview
DB_USERNAME=root
DB_PASSWORD=
MAIL_MAILER=log
SESSION_LIFETIME=1440
```

Make the preview database a **copy** of your local shop: phpMyAdmin → your shop database → Operations → "Copy database to" → `cleann_preview`, "Structure and data". Then copy the pictures and check the name:

```
xcopy C:\xampp\htdocs\cleann_organics\storage\app\public storage\app\public /E /I /Q
php artisan config:clear
php artisan tinker --execute="echo DB::connection()->getDatabaseName();"
```

**Go on only if it prints `cleann_preview`.** Saved gateway keys cannot be read in the copy, because the preview has its own `APP_KEY`. That is intended: the preview cannot reach your real accounts.

## 9. Update the copy

```
php artisan migrate:status --pending
php artisan migrate
php artisan storage:link
php artisan images:sizes
```

The first line must list nine migrations, all starting with `2026_12_26`. If `storage:link` says "privilege", open the Command Prompt as administrator for that one line.

## 10. Tests in memory (SQLite)

```
php artisan config:clear
vendor\bin\phpunit
```

Expected: see [qa/tests.md](qa/tests.md). If it says "Stopped: the tests would empty the database", nothing was deleted: run `php artisan config:clear` and repeat.

## 11. Tests on MariaDB

```
vendor\bin\phpunit -c phpunit.mariadb.xml
```

It uses `cleann_test`, user `root` without a password. With a password, first type `set DB_PASSWORD=...` in this window only, and close the window afterwards.

## 12. Simultaneous requests

```
php tests\Race\run.php 1
```

It uses `cleann_race` and refuses any database whose name does not end in `_race`. Expect 28 lines beginning with PASS; it takes a few minutes. Razorpay and NimbusPost are imitated. With a root password: `set RACE_PASSWORD=...` first.

## 13. Start it

```
php artisan serve
```

Leave the window open. Use `http://127.0.0.1:8000`, not `localhost/cleann_organics_release/public`.

## 14. Shop

- Home, shop, a product, search, on a wide and a narrow window.
- Cart of ₹498: ₹60 shipping. ₹499 and ₹500: free. The same at checkout.
- A coupon that brings ₹520 below ₹499: ₹60 comes back.
- Place one cash order. It appears in Order history.
- No button for cancelling or returning, because both are off.

## 15. Admin panel

`http://127.0.0.1:8000/admin`, with your usual local administrator.

- Dashboard, an old order, an old payment: same amounts and dates as before.
- Settings → Homepage & offers: clear the shipping charge and save. It must be refused.
- Your picture, top right → Dark, then System.

## 16. New parts

| Open | Check |
|---|---|
| Sales → an order → Print Packing Slip | A4, no prices, right address |
| Administration → Staff | Create a test person with one role; sign in as that person in a private window; only their pages show |
| Administration → Activity logs | Your steps are listed |
| Inventory → Stock movements | One opening line per variant; add 3 units with a reason |
| Sales → Refunds | Request one for a cash order. You cannot approve your own request |
| Settings → Order policies | Switch cancellations and returns on **here only**; ask as a customer, decide as administrator, inspect a return |
| Settings → Email, Email notifications | Preview a message. Mail goes to `storage\logs\laravel.log`, not out |
| Settings → NimbusPost | Page opens; without keys it cannot book |
| Reports → Money in and out, Refunds, Reconciliation | Figures match what you did |
| Content → Content review | Lists placeholder texts |

## When you are done

Stop the server with Ctrl+C. Your old project still works as before. You can leave the folder and the databases.

To remove the folder later: `git worktree remove C:\xampp\htdocs\cleann_organics_release`, from the old project. **This deletes that folder** with its `.env` and copied pictures; it refuses if you changed files there. The branch stays.

Without internet access to GitHub, the same code is in `cleann-organics-final-cumulative-source.zip`: unpack it into `C:\xampp\htdocs\cleann_organics_release` and start at step 5.
