# Outside services: state today, and how to prove them

Checked on **27 December 2026** in the live admin panel (`016dbd3`) and in your own Razorpay, NimbusPost and Hostinger accounts. Only read, with one exception: "Test connection" for Razorpay was pressed and a Neem Comb was put in the test customer's cart and taken out again.

| Service | Configured | Enabled | Actual API checked | Real operation checked | Missing |
|---|---|---|---|---|---|
| Google Sign-In | Yes | Testers only | **VERIFIED** | **VERIFIED**, two real sign-ins | Decision to open it; working email first |
| Razorpay | Test keys only | On, Test Mode. Not offered to customers | **VERIFIED** for Test. Live: **NOT CONFIGURED** | **NOT TESTED**: no real payment exists | Live key, secret and webhook in the shop |
| NimbusPost | **NOT CONFIGURED** in the shop | No | **NOT TESTED**. The one attempt, on 6 October, was refused | **NOT TESTED**: no parcel exists | Warehouse, wallet, key and secret |
| Email | **NOT CONFIGURED** | No. Messages go to a log file | **NOT TESTED** | **NOT TESTED** | Mailbox password in the settings |

## What was seen

**Google.** Button hidden for ordinary visitors, visible through the tester link. cleannindia20@gmail.com came back to its existing account (customer 20), no second account appeared, a guest's cart item stayed, checkout opened, a second page was signed in too, signing out ended only the customer's session and not the administrator's, and a second sign-in worked. A made-up callback signed nobody in. Not tried live: pressing Cancel at Google, a suspended customer, an account with the same email. Automatic tests cover these.

**Razorpay.** The shop uses the Test keys from `.env`. Customers see Cash on Delivery and Bank Transfer only. Your Razorpay account itself is ready: website approved, cards and UPI activated, a Live key exists since 20 September 2026. It shows no webhook and no captured payment in 90 days. The only paid order, ORD-20260920-XDZWIS over ₹1,208, is a Test payment and marked as such.

**NimbusPost.** Identity check done, wallet ₹0.00, no pickup warehouse, no bank account for collected cash, no orders. An API key named "Cleann Organics" exists since 6 October and was never used.

**Email.** `MAIL_MAILER` is `log`. Password-reset emails reach nobody. One mailbox exists on the domain; its plan is a free trial until **1 February 2027**.

**Shipping charge.** ₹499 and ₹60 are saved. In the live cart ₹480 showed ₹60 shipping and ₹540 showed "Free". There are no zones or rates.

**Hostinger.** PHP 8.3 (8.2 to 8.5 offered), no automatic deployment from Git, **no cron job listed** on the morning of 27 December. One was created that evening and runs every minute.

## Before and after the deployment

Every "before" value is from today. Any difference afterwards stops the release: go back with [rollback.md](rollback.md).

| | Before | After, must be |
|---|---|---|
| Google page | On, testers only, Verified, 1 tester, Client ID ends in `c6mp` | The same. Then sign in once with cleannindia20@gmail.com |
| Customer 20 | One account, Google connected | The same number |
| Razorpay page | Test Mode, on, source `.env`, key ends in `Gfi8` | The same. "Test connection" says Connected |
| Payments | 11, one Paid with TEST | The same rows, amounts and payment numbers |
| Orders | 11 | The same |
| NimbusPost | Not configured | Not configured, no error page |
| Failed parcel of ORD-20261006-T3LPUE | Shown under Earlier attempts | The same |
| Email | Not sending | The same, until you save the mailbox |
| Shipping | 499 / 60 | 499 / 60, no reminder in the bell |
| Webhook address without signature | Refused (400) | Refused (400) |

`APP_KEY` in `.env` must not change. The Google secret is encrypted with it. Do not run `php artisan key:generate` on the server.

## Switching the services on

Do this **after** the deployment, in this order. Each step needs your yes.

### 1. Email

1. hPanel → Emails: open or reset the mailbox password. Decide whether you keep the plan after 1 February.
2. Settings → Email: `smtp.hostinger.com`, 465, the mailbox, its password. Test connection, then switch on.
3. One password reset for cleannindia20@gmail.com. "Accepted by SMTP" is not enough: it counts when the message is **in the inbox**, and the link works once.

### 2. Razorpay Live: one payment of ₹120

| | |
|---|---|
| Set up first | Settings → Razorpay: Live key, secret, own webhook secret, Test connection. Razorpay → Webhooks: `https://cleannorganics.com/api/webhooks/razorpay` with `payment.captured`, `payment.failed`, `order.paid`, `refund.processed`, `refund.failed` |
| Product | 1 × Neem Combs, ₹60 + ₹60 shipping = **₹120**, by UPI, ordered by one of you |
| Customers | Razorpay is visible to everyone as soon as Live Mode is on. Choose a quiet hour |
| Expected in the shop | Payment **Paid**, no TEST mark, payment number `pay_…`; order still Pending until you confirm it; one payment, one order |
| Expected at Razorpay | One captured payment of ₹120.00; webhook deliveries answered with 200 |
| No parcel by accident | NimbusPost is not connected yet, so nothing can be booked. Do not confirm the order |
| Afterwards | Refund it **in the Razorpay Dashboard**. It must appear by itself under Refunds and lower the revenue. Then cancel the order |
| If it fails | Switch back to Test Mode. Payments already started still settle |

### 3. NimbusPost: one parcel

| | |
|---|---|
| Set up first, at NimbusPost | Add the pickup warehouse, recharge the wallet, add the bank account for collected cash |
| Key | The secret is shown only when a key is made. If you did not keep it, press Rotate there. Nothing uses the key today, so rotating breaks nothing |
| In the shop | Settings → NimbusPost: key, secret, Test connection, choose the warehouse, pickup PIN code, then Serviceability for two of your customers' PIN codes, prepaid and cash, and one that cannot be served |
| Order | A new prepaid or cash order to **your own address**, one unbreakable product |
| Weight and size | Weigh and measure the packed parcel. "100% Organic Earbuds" and others have no sizes saved |
| Cost | Shown before booking. It is taken from the wallet; the customer's ₹60 does not change |
| Expected | One tracking number, one charge, a label, tracking on the customer's page. For cash: the amount to collect equals the order total |
| Automatic pickup | Leave it off for the first parcel |

### 4. Google for everyone

Only when email works, so that customers without a password can get back in. They can also set a password themselves under Account settings after confirming with Google.
