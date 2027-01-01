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
| `laravel/serializable-closure` | 2.0.13 | 2.2.0 | GHSA-m597-c24f-qfh7, high. Needs an empty or leaked `APP_KEY` |
| `league/flysystem`, `flysystem-local` | 3.34.0, 3.31.0 | 3.36.0, 3.35.3 | GHSA-cxf4-7mrp-vvpr, low. File names with broken characters |
| `laravel/pint` | 1.29.3 | 1.30.7 | GHSA-x3fj-vxgr-g763, medium. Only on your computer. Versions from 1.31 need PHP 8.3, so 1.30.7 is the fixed one for your PHP 8.2 |
| `league/commonmark`, `phpseclib/phpseclib`, `firebase/php-jwt`, `nesbot/carbon`, `vlucas/phpdotenv` | | newest within the same major version | Used by Laravel and Google Sign-In |

The one **critical** Laravel advisory of 2026 (CVE-2026-114509, token guard) does not apply: the shop has only session sign-in. Forwarded-header advisories do not apply either: no proxy is trusted.

## What was changed

Only `composer.lock`. `composer.json` is untouched, no package moved to another major version, none was removed. New: `phpoffice/wmf` and `symfony/polyfill-time`, which PhpSpreadsheet and Carbon now need. Laravel, Symfony and the others come from their official GitHub tags.

All tests passed on both databases with the new packages.

## Still to do: the official audit

Your `composer audit` of 27 December named three packages. All three are now at fixed versions. Packagist's advisory service is blocked in the work environment, so **the clean result still has to be confirmed by you**; the command changes nothing:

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
| PHP | 8.2 or newer | **The live site runs 8.3; stay there.** Tests ran on 8.3.6. Your XAMPP has 8.2.12: the packages fit, and your test run there is the proof. PHP 8.2 gets no more security fixes after 31 December 2026. 8.4 fits by its package rules but was not run |
| Laravel | 12 | Security fixes end on **24 February 2027**. Plan the move to Laravel 13 (PHP 8.3 or newer) as its own project |
| MariaDB | 10.6 or newer | Tests ran on 10.11.14. XAMPP often has 10.4: the MariaDB tests in [local-xampp.md](local-xampp.md) show whether it works there |
| Extensions | ctype, curl, dom, fileinfo, filter, gd (with WebP), hash, iconv, json, libxml, mbstring, openssl, pdo_mysql, session, simplexml, tokenizer, xml, xmlreader, xmlwriter, zip, zlib | `composer check-platform-reqs --no-dev` lists missing ones |
| Hostinger | PHP 8.3 active, 8.2 to 8.5 offered | Seen in hPanel on 27 December. MariaDB version and the PHP of the command line are read in step 1 of [deployment-hostinger.md](deployment-hostinger.md) |

## 1 January 2027

| Package | From | To | Why |
|---|---|---|---|
| league/commonmark | 2.11.5 | 2.12.2 | GHSA-5gh6-chcf-gvwv, medium: unlimited fetching in the Embed extension. Fixed in 2.12.0 |
| nette/utils | 4.1.4 | 4.1.7 | GHSA-hccp-p4jh-xqp3, low: slow `Strings::toAscii()`. Fixed in 4.1.7 |

The shop uses neither function. `composer.json` is unchanged. The audit itself has to run on the server; the workspace cannot reach Packagist.
