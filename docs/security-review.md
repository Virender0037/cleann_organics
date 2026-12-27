# Security review

27 December 2026. I read the code myself and added tests; it is not an independent audit or a penetration test.

| Area | Result |
|---|---|
| Admin access | Every admin address needs a permission, unknown ones are refused. Each role was tried on every page |
| Other people's data | Orders, addresses, invoices, return photos and payment proofs checked with a foreign account: refused |
| Payments | The price always comes from the server. Signature, order, amount, currency and test or live mode are checked. A repeated webhook has no second effect |
| Refunds | Never above the payment, second person by default, password again, an unclear answer is never sent twice |
| Injection | No raw input in SQL. No script tags from stored text on the pages tested. CSV cells cannot start a formula |
| Uploads | Real content is checked, names are made by the server, return photos are re-created and private |
| Email templates | Text with fixed placeholders. PHP, Blade and HTML are not executed |
| Saved keys | Encrypted, never shown again, never logged |
| Outside addresses | The mail server and marketplace addresses cannot point into the private network |
| Sign-in | Separate customer and staff sign-in, locks after wrong passwords, no "remember me" for staff |

## Found and fixed

| Defect | Was in 016dbd3 |
|---|---|
| Other sites could show the shop or the admin panel in a frame | Yes |
| No limit on trying many accounts, registrations, reset emails, coupons and orders from one address | Partly |
| One cart sent several times became several orders | Yes |
| Private files could get a temporary public address through a framework route | Yes; now off |
| A canonical address could contain something else than a web address | Yes |
| Browsers could fill saved sign-ins into the key and secret fields of the settings pages | Yes |
| Running the tests with a cached configuration would have emptied the real database | Yes |

Response headers now sent: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, and a content policy against framing.

## Open

- The PHP packages were brought up to date ([dependencies.md](dependencies.md)). `composer audit` itself could not reach its server from the work environment. Run it on your computer.
- The content policy does not limit scripts, because the pages use inline scripts.
- HTTPS-only header: your decision (step 18 in [production-readiness.md](production-readiness.md)).
- Staff have no second sign-in factor. Worth adding before many people get access.
- Server settings, folder permissions and the database account on Hostinger were not looked at.
