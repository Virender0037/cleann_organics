# Pending requirements

As of 2026-12-19. An item is closed only with evidence: a date, who checked it, and an order number, screenshot or command output. Automated tests alone do not close the "to verify" items.

## Not built

| # | Requirement | Today | Done when |
|---|---|---|---|
| 1 | Order cancellation | Admin can move an order forward only; no cancel button anywhere and no stock return | An order can be cancelled with a reason and its stock is returned |
| 2 | Refund processing | Refunds are made in the Razorpay Dashboard; the shop does not record them | A refund is made or recorded in admin and matches Razorpay |
| 3 | Customer return requests | Admin can approve or reject, but customers cannot create a request; nothing is refunded or restocked | A customer can request a return and follow it to the end |
| 4 | Admin roles and permissions | Screens are placeholders; access is "superadmin or nothing" | Limited roles work and are enforced on the server |
| 5 | Admin activity logs | Placeholder screen; only Razorpay and Google settings changes are recorded | Important admin actions are recorded and can be viewed |
| 6 | Working admin Email settings | Values are saved but not used; email uses `MAIL_*` in `.env` (the page says so) | Saved settings send a real email, with the password encrypted |

## Built, to verify for real

| # | Requirement | Evidence so far | Done when |
|---|---|---|---|
| 7 | Instagram and YouTube link acceptance | Fixed and covered by automated tests of the page URLs and share previews; never pasted into either app | A live product link is accepted and opens correctly in both |
| 8 | Google authentication | Tested with a stand-in Google only | A real sign-in succeeds on the live site (testers only) |
| 9 | Razorpay payments | Automated tests only | A Test Mode payment and its webhook are confirmed, then one approved live payment |
| 10 | NimbusPost shipping | Automated tests only | `nimbuspost:check` passes live, then one approved real booking is tracked |
| 11 | Real mobile devices | Emulated screen sizes only | Checked on a real Android phone and a real iPhone |
| 12 | Email delivery | Simulated only | `mail:check --to=` and a real password reset arrive |

## Decisions needed

- How long to keep order details and UPI screenshots of deleted accounts (business and tax/legal adviser).
- Final wording of the privacy policy (`docs/google-sign-in.md`, section 6).
