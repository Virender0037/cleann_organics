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

## Editing

Subject and text can be changed. Placeholders such as `{customer_name}` or `{order_number}` are offered per message; anything else in braces is refused. The text is plain text: HTML and code are shown as text, never run. Preview for desktop and phone, send an example to yourself, or go back to the original wording.

## Delivery

| Status | Meaning |
|---|---|
| Queued | Recorded, not sent yet |
| Sending | In progress |
| Accepted by SMTP | Your mail server took it. **This does not prove that it reached the inbox** |
| Retrying | Failed, will be tried again: at most 3 times within 2 days |
| Failed | Given up. Staff with the right can press Retry |

- An email is sent only after the change is really saved, and once per event, also when Razorpay repeats a webhook.
- The history keeps the address and the placeholders, not the message, and never a password-reset link.
- "Integration problem" is sent at most once per service and day: at once when a key is refused, after three missing answers in 30 minutes otherwise. A mail server that does not work cannot report itself; look at the delivery history.
