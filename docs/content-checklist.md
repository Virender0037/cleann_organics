# Content checklist (needs your approval)

Nothing here was invented or filled in. The local copy of the shop was read for the texts; the live site was read on 2026-12-20.

## 1. Product photos

All 20 live products have a main photo that loads. What is still missing:

| ID | Product | Needed |
|---|---|---|
| 20 | Copper Travel Bottle | More photos (only the main one was found): in use, inside, size |
| 21 | Bamboo Insulated Bottle with Tea Infuser | Larger main photo (now 679 px, use 1080 px or more); more photos |
| 22 | Stainless Steel Water Bottle 1000 ml | Larger main photo (now 679 px); more photos |
| 24 | Bamboo Diary & Eco Journal | More photos: inside pages, size |
| 5–20, 23, 24 | Most products | Photos are 0.9 to 1.9 MB PNG files. Upload WebP or JPEG under 300 KB; pages will open much faster on phones |

## 2. Text marked as placeholder, visible to customers today

| Page | Problem |
|---|---|
| Our Story, Our Mission | Shows "[PLACEHOLDER CONTENT – REPLACE BEFORE PRODUCTION]" and general text |
| Shipping Policy | Same marker; gives no amounts. Suggested sentence: "Orders of ₹{free_shipping_threshold} and above ship free. Below that, the shipping charge is shown before you pay." |
| Refund & Return Policy | Same marker; gives no number of days |
| Privacy, Terms, Disclaimer | No marker in the local copy, but the wording has not been legally reviewed. The new privacy text is still unpublished |

## 3. Please confirm or correct

| Where | Claim | Why |
|---|---|---|
| About Us | "Founded in 2022 by Himanshu Garg" | I can't verify it |
| About Us, team | Himanshu Garg, Sanjeev Garg, Virender Singh, Deepak Kharwal shown with the same stock photo | Upload real photos or hide the section |
| Testimonials | 16 entries, including health statements (dentist, nutritionist) | Keep only those from real customers who agreed. The homepage section can be switched off in Homepage & offers |
| Homepage banner | "365 DAYS LOWEST PRICE" | A lowest-price claim must be provable. Also: "Lowes Price" is misspelt on the second banner |
| FAQ | "100% natural", "never use artificial fragrances", "safe for aquatic life", "all floor types" | Product claims need proof |
| FAQ, returns | Liquid cleaners are non-returnable | Lavender Floor Cleaner (ID 5) is set as returnable for 7 days |
| FAQ, returns | "Replacement or full refund, no questions asked"; pickup arranged | Only true if staff do this by hand |
| FAQ, delivery | 2–3 days for metro cities, 5–7 days elsewhere, every location in India | Confirm with the courier |
| FAQ, payments | Cards, UPI, net banking | Not available to customers until Razorpay is Live. Bank Transfer is missing from the answer |

## 4. Corrected in this release

Five FAQ answers promised things that do not exist. A migration replaces only that exact wording, so answers you have rewritten stay as they are.

| FAQ | Before | After |
|---|---|---|
| How do I place an order? | "You will receive an order confirmation" | The order number is shown on screen and saved in Order History |
| Will I receive an order confirmation? | A message with delivery date, "check your spam folder" | Says openly that no email or SMS is sent |
| How can I track my order? | "You will receive a tracking number" | Tracking appears on the order page once a parcel is booked |
| Offers (two FAQs) | "Subscribe to our newsletter" | Removed; there is no newsletter |

The free-shipping FAQ still says ₹300 on the live site. The migration `2026_12_19_120000` replaces it with the real setting.
