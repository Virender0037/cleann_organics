# Activity log

Administration → Activity logs. Only Super Admins see it by default.

| Recorded | Detail |
|---|---|
| Admin sign-in | Successful, wrong password, suspended account, account without staff rights |
| Changes to products, variants, stock, categories, orders, payments, shipments, cancellations, returns, refunds, coupons, customers, content, settings | Who, when, which record, old and new values |
| Staff, roles and permissions | Every change, also refused ones |
| Integrations and payment keys | That something changed and who did it. **Never the value** |

- Passwords, keys, tokens and secrets are replaced before anything is written. A long text is shortened.
- Entries cannot be edited or deleted in the admin panel or through the application's models.
- Money has its own permanent records as well: `payment_audits`, `refund_events`, `stock_movements`.
- An entry is written together with the change. If the change is rolled back, no entry remains.

**Limits.** Someone with direct access to the database can change these tables, as with any application on shared hosting. Changes made by hand in the database are not recorded. Entries are kept without limit: the retention period is [your decision](business-approval.md).
