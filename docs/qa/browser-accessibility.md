# Browser and accessibility check

26 and 27 December 2026, invented demo data.

| | Tested | How |
|---|---|---|
| Chrome 159 | Yes | Every page at 11 widths, 29 click-through checks, printing |
| WebKit 2.52.6 (WebKitGTK on Linux) | Yes | Every page at 1440 px, the shop at 390 and 320, the admin panel at 375, 31 click-through checks. It is the engine family of Safari, **not Safari itself** |
| Gecko 162 (Zen browser on Linux) | Yes | The shop at 1440, 1024, 768, 390 and 320 px, the admin panel at 1440, 768 and 375, 32 click-through checks. It is the engine of Firefox 162, **not Firefox itself** |
| Real phones and tablets | **No** | Changing the window size is not a phone |

## Every page

| Area | Pages | Widths | Result |
|---|---|---|---|
| Admin | 131 | 1920, 1440, 1280, 1024, 768, 430, 414, 390, 375, 360, 320 px; dark at 1440 and 375 | No sideways scrolling, no script errors, no broken pictures |
| Shop as a visitor | 25 | the same | the same |
| Shop signed in | 13 | the same | the same |

Accessibility rules WCAG 2.0 to 2.2 A and AA were checked by axe-core on each page at 1440 px (light and dark) and 375 px. The last run found one contrast of 4.48 instead of 4.5, which has been corrected. An automatic check finds only part of all barriers; nobody has tried the shop with a screen reader yet.

## Firefox engine 32 of 32, WebKit 31 of 31

586 page views in the Firefox engine, 548 in WebKit: no sideways scrolling, no script errors, no broken pictures. The checks were first shown to notice such faults. Below 447 px WebKit showed the page in a frame of the exact width. One WebKit step failed once on a busy machine because the test waited too short; it passed in the next three runs.

Clicked through: add to cart, cart, checkout by double click (one order), account, asking to cancel, asking for a return, dashboard, approving a cancellation, refunds, adding stock, email and NimbusPost settings, refusing an empty shipping charge, dark mode, five reports, packing slip, and three staff roles that open only their own pages. Printing from WebKit could not be automated.

## Packing slip on paper

Chrome, A4: a small order fits one page; an order with 36 lines takes two, with the table heading repeated and no line cut.

## Chrome click-through, 29 of 29 passed

- Phone: add to cart updates the count
- Double click places one order
- Customer sees that the request is being checked
- Modal: focus is inside
- Modal: Escape closes it
- Modal: focus returns
- Approved: order cancelled and stock back
- Customer sees the order cancelled
- Return: empty reason is refused in the form
- Return with a photo is recorded
- The photo opens for its owner
- And not for another customer
- Theme: system follows a dark computer
- Theme: dark before the first paint
- Theme: changes with the computer
- Theme: saved for this person
- Picture: a smaller copy is loaded
- Picture: the next one replaces it
- Full screen: opens
- Full screen: Escape closes
- Choosing 5 litre changes price and picture
- Missing pictures show a drawing, not a broken icon
- First Tab reaches “Skip to content”
- Every focused control is visibly marked (40 stops)
- Phone menu opens with the focus in it
- Phone menu: Escape closes and returns the focus
- Admin: every focused control is visibly marked (40 stops)
- Banner form: the matching link field appears
- No script errors in any flow

## Defects found and fixed

| Defect | Was in 016dbd3 |
|---|---|
| Banner and reel forms: the link and size fields never adapted to the choice, because two ids were on one field | Yes |
| About page: only one of four benefit cards visible on a computer | Yes |
| Homepage showed "[PLACEHOLDER CONTENT – REPLACE BEFORE PRODUCTION]" from Our Story | Yes |
| Blog posts had no description, canonical address or main heading | Yes |
| Missing pictures in admin lists | Yes |
| Return inspection report failed as soon as a return existed | No, new code |
| "Cancel this order?" offered the buttons "Cancel" and "Continue" | Yes, wording |
| Opening the phone menu left the keyboard behind it | Yes |
| Chrome filled an email address into the Razorpay key field on the live site. Saving could have replaced a key or secret | Yes |
| Several colour contrasts, unnamed fields and small touch targets | Partly |
