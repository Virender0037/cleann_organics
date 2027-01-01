# Unpaid online orders

Code: `App\Services\Orders\UnpaidOrders`. Settings: Settings → Order policies. Work list: Sales → Unpaid online orders.

1. Placing a Razorpay order takes its items out of stock and sets `payment_expires_at` (30 minutes unless changed, 10 to 1440). Cash on Delivery, bank transfer and orders from before this release have no time limit.
2. The customer sees the time on the payment page and the order page. Razorpay's window closes by itself when it is over.
3. `orders:expire-unpaid` runs every five minutes. It asks Razorpay about each overdue order **before** anything is locked or changed.

| Razorpay says | What happens |
|---|---|
| No attempt, or only failed ones | The order closes (`cancelled` + `expired_at`), stock goes back once, a voucher can be used again |
| Captured, right amount | The order is marked paid and goes on |
| Captured, wrong amount | Kept for a person. It cannot be released by hand |
| Created, authorised, refunded, unknown, or no answer | Kept, listed under "To check", asked again every ten minutes |

A payment that arrives after the order closed reopens it if every item is still in stock. Otherwise the order stays closed and a refund waits for approval; nothing is sent automatically. Closed orders are asked about again every hour for two days, in case a webhook was lost.

A closed order is never paid again. The customer can put its items back in the cart, where today's stock and prices count.

"Release by hand" needs a note and is only for payments that stay unclear. Look at the order in the Razorpay Dashboard first.

Once only: the stock movement carries the key `expiry:{order}:{line}`. Lock order: payment, order, coupon, variants. Races: `php tests/Race/run.php 15 expire_capture` (also `expire`, `expire_cancel`, `late_last_unit`, `expire_many`).
