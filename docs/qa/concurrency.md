# Simultaneous requests on MariaDB

26 December 2026, MariaDB 10.11.14, PHP 8.3, 2 processor cores. Separate PHP processes started at the same moment against one database. Razorpay and NimbusPost were stand-ins that count how often they are called. **28 scenarios, 3 rounds each: all passed, no deadlocks.**

`php tests/Race/run.php 3` (its database name must end in `_race`; it is emptied).

| Scenario | Processes | Accepted per round | Checked afterwards |
|---|---|---|---|
| 8 customers buy the last 3 units | 8 | 3/3/3 | 3 orders, stock 0, history adds up |
| The same customer sends the same cart 6 times | 6 | 1/1/1 | 1 order, stock 48, 1 payment |
| 8 customers use a coupon that is valid 2 times | 8 | 2/2/2 | used 2 times, 2 orders with it, history adds up |
| 8 customers, two products in opposite order (deadlock test) | 8 | 8/8/8 | 8 orders, stock 92 and 92 |
| 4 checkouts of 2 while 4 adjustments remove 2 from 10 | 8 | 5/5/5 | 5 accepted, stock 0, history adds up |
| 4 checkouts while 4 people type a new total (seen: 20) | 8 | 5/5/5 | at most 1 new total, 4 sales, no sale lost, history adds up |
| 8 removals of 3 from a stock of 10 | 8 | 3/3/3 | 3 applied, stock 1 |
| 4 uploads of the same spreadsheet while 4 customers buy | 8 | 8/8/8 | 1 new variant, its stock recorded once, 4 sales kept, history adds up |
| 4 webhooks and 4 browser callbacks for the same payment | 8 | 8/8/8 | paid once, no duplicate recorded, captured by 1 |
| Two different payments for one order, each reported 4 times | 8 | 8/8/8 | 1 paid, 1 listed as extra |
| Payment arrives while the order is being cancelled | 6 | 4/4/4 | cancelled and paid, 1 refund request of ₹500, stock back once |
| Live capture while the shop is switched to other keys | 6 | 6/6/6 | paid once, still a live payment |
| 6 people verify the same bank transfer | 6 | 6/6/6 | paid, verified once |
| 6 people credit one bank reference to 6 different orders | 6 | 1/1/1 | credited once, one order paid |
| 8 refund requests of ₹300 on a ₹500 payment | 8 | 1/1/1 | 1 accepted, ₹300 held |
| The same refund request 8 times | 8 | 8/8/8 | all get the same refund |
| 6 approvals of one refund | 6 | 1/1/1 | 1 approval |
| 6 people send the same refund to Razorpay | 6 | 1/1/1 | Razorpay asked once, processed, order refunded |
| Refund sent while its webhook arrives 5 times and someone checks it | 7 | 6/6/6 | processed once, asked at most once, partly refunded |
| Razorpay makes the refund, the answer is lost, 6 people try again | 6 | 1/1/1 | asked once, waiting, not failed, then settled by asking |
| 6 approvals of one cancellation | 6 | 1/1/1 | 1 applied, stock back once, 1 refund request |
| 3 bookings of a courier against 3 approvals of a cancellation | 6 | 1/1/1 | never both cancelled and shipped, at most 1 booking, stock matches, one of the two happened |
| 6 bookings of the same order | 6 | 1/1/1 | 1 booking |
| The courier's answer is lost, 6 people check at once | 6 | 6/6/6 | cancelled, stock back once, 1 refund request, courier asked to cancel once |
| Tracking updates while the shipment is being cancelled | 6 | 6/6/6 | order cancelled, shipment stays cancelled, stock back once |
| 6 return requests for the last 2 units of a line | 6 | 2/2/2 | 2 accepted |
| 6 people save the same inspection | 6 | 1/1/1 | 1 inspection, stock back once |
| 4 Super Admins suspend each other in a circle | 4 | 2/3/3 | at least 1 stays |

"Accepted" counts requests that were answered without a refusal; a repeat of something already done is also accepted, without a second effect.

## Two defects found and fixed this way

- The same customer sending the same cart 6 times at once received **6 orders**. Now: one. The cart row is locked and emptied together with the order.
- 8 customers using a coupon valid twice: the count was right, but some saw a database error. The coupon is now checked and locked before the order is written.

Two cores run these processes interleaved rather than all at once. More cores would press harder; the locks do not depend on it.
