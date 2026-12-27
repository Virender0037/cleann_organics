# Stock and its history

Every change of stock is one line in Inventory → Stock movements: product, variant, stock before, change, stock after, type, reason, source, order or return, person and time. Lines cannot be changed or deleted.

| Type | Written by |
|---|---|
| Opening balance | The update, once per variant: the stock at that moment. Nothing is invented about earlier sales |
| New variant | Creating a variant by hand or by spreadsheet |
| Edited on the variant page | Typing another number |
| Spreadsheet import | Variant import. An import only adds variants; it never overwrites stock |
| Manual adjustment | Add or remove, with a reason |
| Order placed | Checkout |
| Order cancelled | An approved cancellation, once |
| Returned item back in stock | A return inspection, once per item |
| Changed outside the stock screens | Any other code that changes stock. Still recorded |

- All changes go through `App\Services\Inventory\StockService`, which locks the variant. Stock can never go below zero.
- "Out of stock" is also a switch on the variant. Adding units does not turn it off; the message then says that customers still cannot buy it.
- Two people typing a new number: the second is told that the stock changed meanwhile.
- A change made directly in the database is not recorded. The next line then shows a gap between "after" and "before".

Checked with real parallel processes: [qa/concurrency.md](qa/concurrency.md).
