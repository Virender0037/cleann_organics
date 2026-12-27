# Packages and hosting: security and compatibility

27 December 2026.

## What was wrong

`composer.lock` from `016dbd3` holds versions from June and July 2026. Security fixes have been published since then for Laravel, Symfony, Guzzle, CommonMark, PhpSpreadsheet, phpseclib and Carbon. **The live shop runs these old versions until the release is deployed.**

| Package | Was | Now | Why it matters here |
|---|---|---|---|
| `laravel/framework` | 12.62.0 | 12.78.0 | A crafted JSON request can exhaust the server (GHSA-8h64-cpq2-9h2g, high, fixed in 12.74.0). Every public address is affected |
| `phpoffice/phpspreadsheet` | 5.9.0 | 5.13.0 | Crafted spreadsheets (CVE-2026-108357 and -108359, high, fixed in 5.10.0). Only staff can upload spreadsheets |
| `symfony/*` 7.4 | up to 7.4.13 | up to 7.4.27 | Mail, routing and request handling fixes from November and December |
| `guzzlehttp/guzzle`, `psr7`, `promises` | 7.12.1 | 7.19.2 | Used for Razorpay and NimbusPost |
| `league/commonmark`, `phpseclib/phpseclib`, `firebase/php-jwt`, `nesbot/carbon`, `vlucas/phpdotenv` | | newest within the same major version | Used by Laravel and Google Sign-In |

The one **critical** Laravel advisory of 2026 (CVE-2026-114509, token guard) does not apply: the shop has only session sign-in. Forwarded-header advisories do not apply either: no proxy is trusted.

## What was changed

Only `composer.lock`, in its own commit. `composer.json` is untouched, no package moved to another major version, none was removed. New: `phpoffice/wmf` and `symfony/polyfill-time`, which PhpSpreadsheet and Carbon now need. Laravel, Symfony and the others come from their official GitHub tags.

All tests passed on both databases with the old and with the new packages. To leave the update out, revert that one commit and run `composer install`.

## Still to do: the official audit

Packagist's advisory service is blocked in the work environment, so this list comes from published advisories, **not from `composer audit`**. It can be incomplete. Run it yourself; it changes nothing:

```
composer validate
composer audit --locked --no-dev
composer audit --locked
```

The first audit covers what runs live, the second also the test tools. Send me anything it lists. Do not run `composer update` without a package name: that would move about 50 further packages.

`npm audit` lists 12 findings (3 critical) in the old build tools (Vite, Tailwind, concurrently). The shop does not use them: no page of the shop or admin panel is built with Vite, and nothing of it is copied to the server. Do not run `npm run dev` on a public network.

## Compatibility

| | Required | Checked |
|---|---|---|
| PHP | 8.2 or newer | Tests ran on 8.3.6. For 8.2 only the package versions and the syntax were checked. PHP 8.2 gets no more security fixes after 31 December 2026: use 8.3 or 8.4 |
| Laravel | 12 | Security fixes end on **24 February 2027**. Plan the move to Laravel 13 (PHP 8.3 or newer) as its own project |
| MariaDB | 10.6 or newer | Tests ran on 10.11.14. XAMPP often has 10.4: the MariaDB tests in [local-xampp.md](local-xampp.md) show whether it works there |
| Extensions | ctype, curl, dom, fileinfo, filter, gd (with WebP), hash, iconv, json, libxml, mbstring, openssl, pdo_mysql, session, simplexml, tokenizer, xml, xmlreader, xmlwriter, zip, zlib | `composer check-platform-reqs --no-dev` lists missing ones |
| Hostinger | PHP version per site, SSH, cron, MariaDB | Not looked at on your account. Step 1 of [deployment-hostinger.md](deployment-hostinger.md) reads the real values |
