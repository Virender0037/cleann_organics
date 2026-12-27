# How the business figures are calculated

All sums are made in whole paise. Rupees appear only when a figure is shown or exported.

## Two views of the same money

| View | Question it answers | Date used | Where | Code |
|---|---|---|---|---|
| Orders | What are the orders of this period worth to the shop? | The day the order was **placed** | Dashboard, sales report, product and category reports, customer spending | `App\Services\Finance\OrderMoney` |
| Money moved | What came in and went out in this period? | The day the money was **received or paid back** | Reports → Money in and out | `App\Services\Finance\Ledger` |

A payment on 31 March that is refunded on 2 April lowers the March orders figure, and lowers the April figure in "Money in and out". Both are right. Days are India days (`Asia/Kolkata`): an order at 00:10 belongs to that day.

**Razorpay Test Mode never counts**, neither payments nor refunds. They stay in the lists with a "Test" mark.

## Figures

| Figure | Definition |
|---|---|
| Placed order value | Order totals of all orders that are not cancelled, paid or not |
| Collected (Total revenue) | Payments received for the orders of the period, before refunds. Cash on Delivery counts once staff record the cash, bank transfers once staff verify them |
| Refunded | Refunds of those payments with the status **Processed**. A manual refund is processed only when its payout reference is recorded |
| Net revenue | Collected − refunded |
| Refunds waiting | Requested, approved or sent, but not processed. Never taken off revenue |
| Refunds failed | Never taken off revenue |
| Paid orders | Orders whose payment was received and not refunded in full |
| Average paid order | Net revenue ÷ paid orders |
| Outstanding: Cash on Delivery | Not cancelled, cash not recorded |
| Outstanding: awaiting payment | Online and bank orders that are not cancelled and not paid |
| Cancelled unpaid | Cancelled orders for which no money was received |
| Gross collections | All money received in the period, **including** second payments for an order that was already paid |
| Net collections | Gross collections − all processed refunds, including refunds of second payments |
| Second payment | A different Razorpay payment for an order that was already paid. It is the customer's money: never revenue, listed under Reconciliation until it is refunded |
| Customer total spent | Net revenue of that customer's orders |
| Product and category sales | Item price × quantity in paid orders, before coupons and shipping |
| Product and category refunded | Item price of accepted returned units. A partial refund that names no item is spread over the lines of its order by value. Cancelled lines have already left the order |
| Products sold (dashboard) | Items in orders that are not cancelled, **paid or not** |

An order marked "refunded" before refunds had their own records counts as refunded in full, on the date stored with its payment.

## Reconciliation

Reports → Reconciliation compares the shop's own order, payment and refund records and lists ten kinds of difference. It changes nothing. It does **not** read the bank statement or Razorpay's settlements: compare those with "Money in and out".

## How this was checked

`tests/Feature/Admin/Reports/FinancialAccuracyTest.php` runs on SQLite and MariaDB. It covers the ten agreed examples, checks each result in seven places (dashboard, chart, report, breakdown, CSV, customer page, customer CSV), and compares 160 random orders with totals added up line by line without the shop's queries.
