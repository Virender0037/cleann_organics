# From local tests to real use

> The state of each service today and the exact plan for the first payment, parcel and email: [integration-acceptance.md](integration-acceptance.md).

Each step uses a real service, so each needs your go-ahead and is done by you or with you. Write date, person and order number behind it; only then is it proven.

| Step | What to do | Passed when |
|---|---|---|
| 1. Email | [email-settings.md](email-settings.md) | A test, and a password reset, arrive in your own inbox and in a Gmail inbox |
| 2. Notifications | Settings → Email notifications: switch on "New order" to yourself, then "Order received" | A real order produces exactly one of each |
| 3. Razorpay Test Mode | Enter Test keys and your own account as test customer. Pay, let one payment fail, close one window | Paid once; the failed one stays unpaid; the order is marked TEST and cannot be shipped |
| 4. Webhook, Live | Address `https://cleannorganics.com/api/webhooks/razorpay`; events `payment.captured`, `payment.failed`, `order.paid`, `refund.processed`, `refund.failed`; its own long secret | Razorpay shows 200 for a delivery |
| 5. Razorpay Live | Settings → Payment gateway: Live key, secret and webhook secret, test the connection, switch | One small real order by yourself is Paid; amount and payment number match Razorpay |
| 6. Refund | Refund that order **in the Razorpay Dashboard** first | It appears by itself in Refunds, and the report falls by the amount |
| 7. Refund from the shop | Only after decisions 7 and 9 in [business-approval.md](business-approval.md) | One refund: requested, approved by the second person, sent once, processed |
| 8. NimbusPost | [nimbuspost-settings.md](nimbuspost-settings.md). Then book one real small parcel to yourself | One waybill, one charge in the wallet; tracking appears; the customer sees it |
| 9. Courier cancellation | Book one and cancel before pickup | NimbusPost shows cancelled; stock is back once |
| 10. Cash on Delivery | Deliver one, record the cash | Counted as collected only after recording |
| 11. Staff | Create one person per role you need; let them sign in | They see only their pages; the log shows the sign-in |
| 12. Scheduler | [deployment-hostinger.md](deployment-hostinger.md), step 7 | An hour later tracking shows a new check time |
| 13. Figures | Reports → Reconciliation and one full month | Equal to Razorpay, bank and cash book |
| 14. Phones | A real Android phone and a real iPhone: browse, cart, checkout, sign in | No blocked button, no sideways scrolling |
| 15. Sharing | Paste a product link into an Instagram bio or story sticker and a normal YouTube video description | It opens the product. Links in Instagram captions and YouTube Shorts are not clickable; that is a rule of those apps |
| 16. Google Sign-In | [google-sign-in.md](google-sign-in.md): brand verification, published privacy text, step 1 proven | Your decision; until then testers only |
| 17. Addresses | `php artisan products:normalize-slugs --report=storage/app/slugs.csv` changes nothing. Read the list, then repeat with `--force` | Old links answer 301 to the new ones |
| 18. HTTPS only | hPanel → SSL → Force HTTPS. Header `Strict-Transport-Security: max-age=86400` first, longer after a quiet week | Every address of the domain works with HTTPS |

Stop at a step that fails. The switches for steps 2, 5, 7, 8 and 16 can each be turned off alone, without a deployment.

Order matters in three places: email before Google Sign-In, the webhook before Live payments, and a dashboard refund before refunds from the shop.
