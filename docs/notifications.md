# Email notifications

Settings → Email notifications. **All of them are off** until you switch them on one by one. Password-reset and verification emails are separate and always work once email works.

- **To customers:** Order received, Payment received, Order shipped, Order delivered, Cancellation request received, Cancellation approved, Cancellation not approved, Return request received, Return approved, Return not approved, Return pickup update, Returned items received, Return inspection result, Refund being reviewed, Refund started, Refund processed, Refund not completed.
- **To administrators:** New order, New cancellation request, New return request, Return ready for inspection, Refund needs approval, Refund failed, Courier cancellation failed, Low stock, Integration problem. The addresses are set on the same page.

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
