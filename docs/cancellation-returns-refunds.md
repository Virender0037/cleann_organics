# Cancellations, returns and refunds

Settings → Order policies holds the switches. After the update they are:

| Switch | Default |
|---|---|
| Customers may ask to cancel | **Off** |
| Cancelling some items of an order | **Off** |
| Customers may ask for a return | **Off** |
| A refund needs a second person | **On** |
| Send refunds to Razorpay | **Off** |

With everything off, customers see nothing new. Staff with the right role can still open requests for them.

## Cancellation

Requested → (Waiting for the courier) → Approved or Rejected.

1. A customer or staff member asks, with a reason. An order has at most one open request.
2. Staff approve or reject. Rejecting needs a reason, which the customer sees.
3. If a courier is booked, the shop asks NimbusPost to cancel it first. The order is cancelled only when NimbusPost confirms. If the answer is lost, the request stays "Waiting for the courier" and staff or the scheduler ask again. Nothing is assumed.
4. The units go back into stock once. If money was received, a refund is opened for approval.

**Some items only:** the coupon is shared over the lines by value. Cancelling units one by one gives exactly the same amount as cancelling them together. Shipping is **not** refunded automatically, because that rule is not approved. The order keeps its original totals.

A parcel that has left cannot be cancelled. It becomes a return.

## Return

Requested → Under review → Approved → Pickup → Received → Inspected → Refund in progress → Refunded or Closed.

- The return period and "returnable" come from each product.
- Up to four photos, stored privately. The shop re-creates each picture, so hidden data and programs do not survive. Only the owner of the order and staff with the right see them.
- Staff can open a return for a customer under the same rules. Going past a rule needs an explicit override with a reason, which is logged.
- **The way back is recorded by hand** (courier, reference, date). NimbusPost reverse pickup is not connected: I found no public NimbusPost v2 document for it, and their documentation site could not be opened from the work environment. Ask your NimbusPost account manager whether your account supports it.
- Inspection decides, per item, how many units are accepted and how many go back into stock. These can differ.

## The way back, recorded by hand

| | Where in the return |
|---|---|
| Courier | Courier name |
| Return reference | The return's own number, for example on the parcel |
| Tracking reference | Courier reference |
| Pickup date | Pickup date |
| Status | Waiting for pickup, Picked up, On the way back, Received |
| Inspection | Per item: accepted, back in stock, remark; plus one note for the whole return, with name and time |

NimbusPost can replace the first four only when they confirm in writing that their v2 API offers reverse pickup for your account, with the document for it. Until then no such request exists in the code.

## Refund

Waiting for approval → Approved → In progress → Processed, or Failed or Rejected.

- **One administrator only:** Settings → Order policies → "A second person approves refunds". Off: one person with the right to approve may do both steps. Changing it needs the password; it is on by default.
- Payments are never changed. Refunds are separate records and can never add up to more than the payment, also with several people at once.
- **Razorpay:** sending needs the switch, the permission and your password. If the answer is lost, the refund stays "Waiting for Razorpay to confirm". Use **Check with Razorpay**; the shop never sends it again by itself. Each refund also carries Razorpay's own `X-Refund-Idempotency` key.
- **Cash on Delivery and bank transfer:** pay the customer yourself, then record how and the payout reference. Only then does it count.
- **Paid twice or paid after cancelling:** the shop opens or offers the refund of exactly that payment.
- A refund made in the Razorpay Dashboard is recorded automatically by the webhook.
- Test Mode refunds are marked and never counted.

The Razorpay webhook needs these five events: `payment.captured`, `payment.failed`, `order.paid`, `refund.processed`, `refund.failed`.

## If the scheduler does not run

`orders:reconcile` asks Razorpay and NimbusPost about unfinished steps every 15 minutes. Without the cron nothing is lost or repeated; the steps wait until someone presses the check button.
