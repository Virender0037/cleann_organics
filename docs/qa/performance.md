# Speed with a larger shop

26 December 2026. 2 processor cores, PHP 8.3 without opcode cache, MariaDB 10.11.14 on the same machine, invented data in a separate database. Server time in milliseconds for one request on an otherwise idle machine, without network.

| | Small | Medium | Large |
|---|---|---|---|
| Products / variants | 100 / 300 | 1,000 / 3,000 | 10,000 / 30,000 |
| Orders / customers | 500 / 166 | 5,000 / 1,666 | 30,000 / 10,000 |
| Stock movements / activity entries | 1,000 / 1,500 | 10,000 / 15,000 | 60,000 / 90,000 |

| Page | Small | Medium | Large | Queries, small → large | Memory large, MB |
|---|---|---|---|---|---|
| Home | 76 | 129 | 407 | 36 → 36 | 32 |
| Shop | 35 | 67 | 178 | 15 → 15 | 30 |
| Search | 36 | 54 | 185 | 15 → 15 | 30 |
| Category | 25 | 47 | 156 | 16 → 16 | 30 |
| Product page | 24 | 29 | 40 | 16 → 16 | 30 |
| Search suggestions | 8 | 11 | 27 | 6 → 6 | 28 |
| Order history | 11 | 13 | 20 | 7 → 7 | 28 |
| Dashboard, 30 days | 52 | 104 | 393 | 38 → 38 | 30 |
| Dashboard, one year | 67 | 285 | 1676 | 38 → 38 | 30 |
| Admin products | 27 | 23 | 44 | 16 → 16 | 29 |
| Stock movements | 16 | 19 | 44 | 13 → 13 | 29 |
| Customers | 16 | 18 | 29 | 11 → 11 | 28 |
| Orders | 19 | 20 | 35 | 14 → 14 | 28 |
| Refunds | 16 | 24 | 31 | 14 → 14 | 29 |
| Activity logs | 14 | 16 | 33 | 10 → 10 | 29 |
| Sales report, one year | 39 | 164 | 1148 | 13 → 13 | 29 |
| Money in and out, one year | 19 | 95 | 424 | 12 → 12 | 29 |
| Reconciliation, one year | 56 | 212 | 854 | 11 → 11 | 29 |
| Product report | 28 | 118 | 1083 | 18 → 42 | 90 |
| Customer CSV | 14 | 98 | 514 | 2 → 22 | 31 |
| Payments CSV | 65 | 733 | 4054 | 6 → 242 | 45 |
| Stock movement CSV | 44 | 413 | 2153 | 4 → 122 | 32 |

Most pages use the same number of queries whatever the size. CSV files read in blocks, so their query count grows with the rows while their memory does not.

## Fixed after measuring

| | Before | After |
|---|---|---|
| Dashboard, 30 days (large) | 1143 ms | 393 ms |
| Payments CSV, 30,000 rows | 8079 ms | 4054 ms |
| CSV files sorted by a value that repeats | Could skip or repeat rows at block borders | Every row once |

New indexes on orders, payments, customers, shipments and returns. The web fonts no longer block the first paint of the shop.

## Pictures

Uploads stay as they are; smaller WebP copies are made next to them. In the demo shop a phone now loads a 320 or 480 pixel copy in the product grid instead of the full upload. Your live photos are 0.9 to 1.9 MB PNG files, so this is where customers will notice the change most. Run `php artisan images:sizes` once after the update.

## Not tested

Many visitors at once, the Hostinger server itself, and slow mobile networks. These numbers do not say how many visitors the live site can serve. The variant and stock pages list all products in one drop-down, which becomes unwieldy above a few thousand.

`tests/Performance/run.php` repeats the measurement (database name must contain `_perf`).
