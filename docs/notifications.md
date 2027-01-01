# Emails the shop sends

Settings → Email → Notifications. Each can be switched, reworded and previewed. Password reset and address confirmation are always on.

| Group | Emails |
|---|---|
| Account | Welcome and registration · Password changed · Account security change (address changed: sent to the old one, Google connected or disconnected, account deleted) |
| Order | Received · Confirmed · Packed · Shipped · Out for delivery · Delivered · Cancelled |
| Payment | Received · Failed · Bank transfer not found |
| Cancellation, return, refund | Keep off until the policies are approved |
| Admin | New order · Payment received · Payment failed · Bank transfer to check · Shipment booking failed · Courier cancellation failed · Low stock · Out of stock · Integration problem · requests, approvals and failures of cancellations, returns and refunds |

## Rules

- **Online orders are announced when they are paid**, not when the payment page opens. A Test Mode payment is never announced.
- "Shipped" and "delivered" come from the courier's tracking (hourly) or from an admin, whichever is first, and only once.
- A failed payment is announced at most once a day per order. A repeated webhook announces nothing.
- "Cancelled" stays silent when "Cancellation approved" is on, which says the same.
- Sold out replaces "low stock" when both happen at once.
- The message is recorded with the change itself. If the change is rolled back, nothing is sent. Failed messages are tried again every 30 minutes, three times within two days.
- Nothing is sent for events from before a notification was switched on.

Not built, because the shop has no such step: "processing" (an order is confirmed, then packed), a separate COD confirmation (the order email names the payment method), "payment pending".
