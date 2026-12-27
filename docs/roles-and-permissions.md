# Staff roles and permissions

Every admin address needs a permission. An address that is not mapped to one is refused, so a new page can never be open by accident (`App\Support\AdminAccess`). Buttons, menu entries, search results and dashboard cards that a person may not use are not shown; the server checks again anyway.

## Ten roles

| Role | For |
|---|---|
| Super Admin | The owner. Everything, also staff, roles, payment keys and integrations |
| Administrator | Runs the shop day to day. No staff, role, credential or activity-log-export access. |
| Order Manager | Processes orders, cancellations and returns. |
| Product Manager | Maintains the catalogue and prices. |
| Inventory Manager | Keeps stock correct and inspects returned items. |
| Finance Manager | Verifies payments, approves and pays refunds, reads financial reports. |
| Shipping Manager | Books and tracks couriers. |
| Customer Support | Answers customers and opens cancellation and return requests for them. Decides none. |
| Marketing Manager | Offers, homepage and content. |
| Read-only Analyst | Reads figures and reports. Changes and exports nothing. |

**Why older notes say nine:** nine roles are stored with the permission package and can be edited. Super Admin is the tenth. It is a flag on the account itself, not an editable role, so nobody can remove its rights by editing a role.

The nine defaults are proposals. **You have not approved them yet** ([business-approval.md](business-approval.md)). Nobody receives a role by the update: existing superadmins stay superadmins, everybody else stays as they are.

## Default matrix

"all" means every action the module has. A dash means no access; the module does not appear in the menu.

| Permission | Super Admin | Administrator | Order Manager | Product Manager | Inventory Manager | Finance Manager | Shipping Manager | Customer Support | Marketing Manager | Read-only Analyst |
|---|---|---|---|---|---|---|---|---|---|---|
| **Dashboard figures** (`dashboard`) | all | all | all | all | all | all | all | – | all | all |
| **Products** (`products`) | all | all | – | all | view | – | – | view | view | view |
| **Product variants and prices** (`variants`) | all | all | – | all | view | – | – | – | – | view |
| **Categories** (`categories`) | all | all | – | all | – | – | – | – | view | view |
| **Product tags** (`tags`) | all | all | – | all | – | – | – | – | – | – |
| **Product reviews** (`reviews`) | all | all | – | all | – | – | – | view | view, update | – |
| **Tax rates** (`tax_rates`) | all | all | – | view | – | view | – | – | – | – |
| **Inventory** (`inventory`) | all | all | view | view | all | – | – | view | – | view |
| **Orders** (`orders`) | all | all | all | – | view | view, export | view, update | view | – | view |
| **Courier shipments** (`shipments`) | all | all | all | – | – | – | all | – | – | – |
| **Payments** (`payments`) | all | view | view | – | – | all | – | view | – | – |
| **Cancellation requests** (`cancellations`) | all | all | all | – | – | view | – | view, create | – | – |
| **Returns** (`returns`) | all | view, create, update, approve, export | view, create, update, approve, export | – | view, update | view | view | view, create | – | – |
| **Refunds** (`refunds`) | all | view, create | view, create | – | – | all | – | view | – | – |
| **Coupons** (`coupons`) | all | all | – | – | – | view | – | – | all | – |
| **Customers** (`customers`) | all | view, update | view | – | – | view | – | view | – | – |
| **Shipping zones, rates and methods** (`shipping`) | all | all | – | – | – | – | all | – | – | – |
| **Homepage, banners, reels, testimonials** (`website`) | all | all | – | – | – | – | – | – | all | – |
| **Pages, blog, FAQs, team** (`content`) | all | all | – | – | – | – | – | – | all | – |
| **Contact messages** (`messages`) | all | all | – | – | – | – | – | all | – | – |
| **Operational reports** (`reports`) | all | all | view | view | all | all | view | – | view | view |
| **Financial reports and revenue figures** (`financial_reports`) | all | view | – | – | – | all | – | – | – | view |
| **Store details, offers and SEO settings** (`site_settings`) | all | all | – | – | – | – | – | – | view | – |
| **Email settings and notifications** (`email_settings`) | all | view | – | – | – | – | – | – | – | – |
| **Payment settings, Razorpay and order policies** (`payment_settings`) | all | view | – | – | – | view | – | – | – | – |
| **Integrations (NimbusPost, Google Sign-In)** (`integrations`) | all | view | – | – | – | – | view | – | – | – |
| **Staff accounts** (`staff`) | all | view | – | – | – | – | – | – | – | – |
| **Roles and permissions** (`roles`) | all | view | – | – | – | – | – | – | – | – |
| **Activity logs** (`activity_logs`) | all | view | – | – | – | – | – | – | – | – |

## Rules that no role can change

- Only a Super Admin manages staff and roles, and only after typing their own password again.
- The last active Super Admin cannot be suspended or changed to a lower role, also not by two people at the same moment.
- Nobody can change their own role or suspend themselves.
- A suspended person is signed out on their next click. A new password ends their other sessions.
- A refund needs a second person by default: whoever asked for it cannot approve it.

Tests: `tests/Feature/Admin/Staff/`, `tests/Feature/Security/SecurityReviewTest.php`. The first opens every admin page as every role and follows every link it shows.
