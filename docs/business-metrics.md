# How the business figures are calculated

These rules hold for the dashboard, reports, CSV files and customer pages:

- **Test payments never count.** Orders paid in Razorpay Test Mode are left out of every money figure. They stay in the order and payment lists with a "Test" badge.
- **Days are India days.** An order placed at 00:10 in India belongs to that day.
- **The date is the day the order was placed**, not the day the money arrived. The payments report uses the day its payment record was created.

| Figure | Calculation | Code |
|---|---|---|
| Net revenue | Sum of `orders.grand_total` where `payment_status` is paid. Refunded orders are not in it | `DashboardMetrics::sales()`, `Order::revenue()` |
| Paid orders | Number of those orders | same |
| Average paid order | Net revenue ÷ paid orders | same |
| Cash on Delivery collected | Paid COD orders. A COD order becomes paid only when an admin records the cash | `cod_collected` |
| Cash on Delivery still to collect | COD orders that are pending payment and not cancelled | `cod_due` |
| Awaiting payment | Online and bank orders pending payment and not cancelled | `awaiting_payment` |
| Products sold, order value by category | Items in orders that are not cancelled, **paid or not**, at item price before coupons and shipping | `DashboardMetrics::items()` |
| Product and category **reports** | Items in **paid** orders only, at item price before coupons and shipping | `ProductsReportController`, `CategoriesReportController` |
| Customer total spent | Net revenue of that customer's orders | `CustomerController::show` |
| New customers | Customer accounts created in the period | `DashboardMetrics::customers()` |
| Returning customers | Customers with an order in the period that is not their first | same |
| Shipments by status | Shipments created in the period, by the status stored here | `byShipmentStatus()` |

So the category **report** can be lower than the dashboard's category chart (paid only), and both can differ from net revenue (coupons and shipping).

**Recording COD cash** (Sales → Payments): superadmin only; the order must be Delivered; the parcel must not be on its way back; the amount typed must equal the order total; once per order, enforced by a row lock and a unique key. Who, when and how much is kept in `payment_audits`, which the application cannot change or delete. Bank transfer and UPI decisions are kept there too.

**Checked on 2026-12-20** on a separate local database: 48 figures, including five CSV files and orders placed one second either side of midnight, matched independently written SQL. Eight simultaneous attempts to record the same cash produced one record.
