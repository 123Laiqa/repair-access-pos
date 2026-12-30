# Phone trader screens matched to the shop's old POS: words and order (31 Dec 2026)

Owner, on a call, 31 Dec: "screen by screen matching, word by word matching, and the sequence should also match."
The customer likes the design, so the look stays. Only the words and the order change.

**State: first part built on branch `claude/dreamy-thompson-xxlnp2`, not released. The switch is off for every shop.**

## Where the old words come from

- Nobody here can open the old POS. The owner's list "exact words and order" was not in the shared Drive when this was built.
- What was there: the owner's own capture of the old screens from 24 Nov 2026 (private, not in this repository). It holds the
  menu groups, the names of 40 lists and every column heading of those lists, in their order, spelt as on the old screen
  (`sale price` in small letters, `Vat Number`, `User.name`).
- It does not hold: the dashboard, any form (field labels, buttons, choices), the reports, page titles, or the order of the
  list of sales. Those rows below say **waiting**. No word was made up for them.
- Only words went into the code. No customer name, IMEI or record.

## The switch

- `RA_PHONE_MATCH_SHOPS` (`config/ra_phone_layout.php`, key `match`): shop numbers with commas, `all`, or `0`. Default `0`.
- It only reaches a shop that has the phone trader screens (`RA_PHONE_TRADE_SHOPS` or a test copy), owners and managers.
- A test copy is not switched on by itself. `ra-release.sh` has to be told about the new name before it can set it.
- Every word is in one file, `pos/app/Services/Phones/OldWords.php`. A list's values, search, sorting, Excel and print are untouched;
  the Excel file gets the old headings too.
- The staff app's phone trader menu is read from the same list, so it gets the old menu names too. Its own screens keep our words.
- Order rule: the old columns come first, in the old order. A column of ours that the old POS doesn't have stays, after them.
  A column the old POS has and we don't is not added (it would be an empty column).

## Reported by the customer

| Report | Result |
|---|---|
| "All other pages" shows no stock and no price grid | **Fixed, for every phone trader shop, no switch.** Price grid, Prices > Buy and Buy and sell prices are filled from the shop's list of models. A trader whose phones only came in by IMEI has no such list, so the page said "No brands yet". Those pages now show "Your phones in stock" below their own grid: a row for each model and size, a column for each grade, the phones' own price and how many. The person's own branches only, never a cost. Inventory and Stock Controls already showed the phones as counts. |
| The IMEI sale page | **Waiting.** The capture has the finished invoice's item table only (`#`, `IMEI/Barcode`, `Item Detail`, `Grade`, `Rate`), not the sale form's labels, buttons or their order. |
| Detailed reports: order and view; Simple and Detailed forms missing | **Waiting.** The capture has no report screen. `PhoneReports::FORMS` is unchanged. Needed from the owner: for each old report, its name, its place in the menu, the choices on its form, and the column headings of the Simple and the Detailed form. |

## Page by page, in the old menu's order

Matched = the old words, in the old order, with the switch on. "Ours too" = our columns that stay after the old ones.

| Old menu | Old page | Our page | State |
|---|---|---|---|
| Dashboard | | Dashboard | Waiting: not in the capture |
| Stock | IMEI STOCK, IMEI UNPROCESSED, IMEI REPAIR, IMEI QUALITY CONTROL | Phones in stock (Ready to sell, Unprocessed, With a technician, In QC) | Headings matched: Date, At Location Days, IMEI, Category, Manufacturer, Model, Grade, Capacity, Colour, Extra Info, Purchase, sale price, Supplier. Not possible yet: `#`, From, By, Note (we don't keep them in this list). Ours too: Place, Extra costs, Branch. Menu words waiting: the capture has these four as page titles in capitals, not as menu lines |
| Stock | Non-IMEI Stock (list) | By supplier | Menu name matched (to confirm "(list)"). Headings matched: SKU, Category, Manufacturer, Model, Grade, Capacity, Colour, Quantity, sale price, Current Value. Ours too: Item, Supplier, Barcode, Branch, Cost each |
| Stock | Non-IMEI Broken Stock | Damaged stock | Menu name matched. The page is different on purpose: every shop uses it |
| Rate & Costs | IMEI | Phone prices | Matched: Set-Rate, Type, Manufacturer, Model, Grade, Capacity, Total. Ours too: Trade price, Average cost |
| Rate & Costs | Non-IMEI Items | Other prices | Menu name matched. The page is different on purpose: every shop uses it |
| Rate & Costs | Items with Extra Costs | Phones with extra costs | Matched, all eight: Added, IMEI, Item, Grade, Location, Description, Amount, Added By |
| Rate List B2B | B2B IMEI | Stock list with prices | Menu name matched. Page different: ours is a list by make and model, the old one a Set-Rate list. Can be built |
| Rate List B2B | B2B Non-IMEI Items | Trade price list | Menu name matched. The page is different on purpose: every shop uses it |
| Stock Alert | IMEI | Low stock, phones | Matched: Current Stock, Set-Min-Qty, Sold last 30 days, Return last 30 days, Manufacturer, Model, Capacity. Not possible yet: `#`, the difference column, Type, Grade, Colour (ours counts by model and size). Ours too: Set aside, Committed, Final, State |
| Stock Alert | Non-IMEI Items | Low stock, other items | Menu name matched. The page is different on purpose: every shop uses it |
| Accounts | View | All accounts | Matched: Cur., Created At, Company, Contact Name, Company Number, Visit Again Days, Last Ledger Entry, Vat Number, Mobile, Type, Account-Balance. Not possible yet: City (we keep the address in lines). Ours too: Phone, Email. Different on purpose: with dates chosen the last heading stays "Balance on (day)" |
| Accounts | Customers to chase | Customers to visit | Menu name matched (capital C of "chase" to confirm). Four headings matched in our page's order: Company, Last Activity, Visit Again Days, Account-Balance |
| Accounts | the other lines (new account, ledger, payments in and out, journal, reports) | same | Waiting. The capture has the headings of the three payment lists (id, Created At, Company, Contact, Note, Amount, Other Amount, Source; and ID, Date, Accounts, Total) but ours is one page for all three |
| Locations | View | Places | Menu matched, and the line now opens the places a phone can be in. It opened Branches before, which the old "Locations" are not. Heading matched: Name. Not the same thing, so left: Location Category, Is Active |
| Items | IMEI Items | All IMEIs | Matched: Created At, Imei, Manufacturer, Model, Capacity, Grade, Supplier, Current Location, Purchase Price, Extra Cost / Info. Not possible yet: Id, Active |
| Items | Non-IMEI Items | Products | Menu name matched. The page is different on purpose: every shop uses it |
| Items | Manufacturers | Makes | Matched: Manufacturer, Active. Not possible yet: ID, Item Models |
| Items | Item Models | Models | Matched: Manufacturer, Model Name, Active. Not possible yet: ID, Part No, Colour, Capacity, Type, IMEI Items, Non-IMEI Products |
| Items | Item Gradings | Grades | Matched: Grade Name, Active. Not possible yet: ID, IMEI Items, Non-IMEI Products |
| Purchases | List | Orders | Matched: PO #, Created At, Company, Contact, Qty, Total, Discount, Grand Total, Type, Note. Not possible yet: Balance, Processed |
| Purchases | View Inprocess, View Processed | Open deliveries, Finished deliveries | Matched: Id, Created At, Company, Contact, Expected Qty, Entered Qty, Note, User.name. Not possible yet: Location, PO |
| Purchases | View Returns | Returns sent | Matched: id, Created At, Company, Qty, Grand Total, User.name. Not possible yet: Contact, Amount Total, Discount, Note |
| Sales | the sale page and the list of sales | Bulk sale, Sales list | Sale page waiting (see above). List of sales: twelve headings matched (id, Created At, Company, Contact, Qty, Amount Total, Discount, Grand Total, Note, Type, User.name, Payment Type), each left in its place because the capture doesn't give this list's order |
| Sales | View Unprocessed, View Processed | To send, Finished | Matched, all twelve: SO #, Created At, Company, Contact, Qty, Total, Discount, Grand Total, Balance, Type, Note, User |
| Sales | View Returns | Returns taken | Matched: id, Created At, Account, Qty, Grand Total, Returned To, User.name. Not possible yet: Amount Total, Discount, Note, Type |
| Sales | View Trade-ins | Finished trade-ins | Matched: Id, Date, Seller, Mobile, Staff. Left as ours until the owner's list says which is which: Bought, Sold, Net, Method, Signed, Status |
| Shop Repairs | View Repairs Pending | Repairs pending | Matched, all eight: id, Created At, Customer Name, Contact, Item Details, Fault, ETA, Status. Ours too: Charge, Repairer |
| Shop Repairs | All Shop Repairs | All repairs | Matched, all eleven: id, Created At, Customer Name, Contact, Item Details, Fault, Cost, Repaired, Status, Repairer, Handed Over |
| Shop Repairs | Customer View | By customer | Matched: id, Created At, Customer Name, Customer Contact, Total Items, Status, Repair Cost, Balance, Outcome. Left as ours: Add. Cost, Deposit |
| Item Movement | View pending repairs, View completed repairs, Repair Summary | Moves by technician | One heading matched: User/Repairer. Ours is one list where the old POS has three |
| Item Movement | Item Move Logs | Move log | Menu name matched. Three headings matched (Created At, To Location, By) in our order: ours has a line for each phone, the old one a line for each move |
| Item Movement | Movement Summary Table | Move log, by model | New menu line. Matched: Date, Moved In Location, Item Name, Total |
| Users | View | Staff | Menu name matched. The page is different on purpose: every shop uses it |
| Users | View Activity | User activity | Matched: Created At, user, Description. Not possible yet: account |
| Users | View Whatsapp Activity | Invoices sent | Different on purpose: ours lists emails too, so it keeps its name |
| Settings | About, Notes & Terms, VAT, Language, Miscellaneous, Others, Price Editing, Receipt Printer & Till, Label Printer, Shop Repair, Trade-ins | Phone settings, Invoice wording | Waiting: the capture has the eleven panel names but not the words beside each setting |

Menu group names matched: Stock, Rate & Costs, Rate List B2B, Stock Alert, Accounts, Locations, Items, Purchases, Sales, Shop Repairs,
Item Movement, Users. The groups were already in the old order.

## Different on purpose, everywhere

- Our safety steps stay: no delete button on a finished sale, the checks before a save, who may see costs.
- No logo, picture, icon, help text or code of the old POS.
- Quick links, "All other pages", Ask, help and settings, and Español are ours.
- On the Spanish pages the old words stay in English.
- Eva's guide to this menu still uses our names. Keep `RA_EVA_PHONE_LAYOUT_SHOPS` off for a matched shop until her guide has both.

## Tests

- `RaPhoneMatchTest` (5): switch off, nothing changes; menu names and order for the matched shop, not for another trader, not for a cashier,
  not for a shop without the phone trader screens; twenty lists heading by heading; the Excel file; search and sort still work; every old word
  stands for a column and a page that exist; the phones on the price pages by shop, branch and role, never a cost.
- Full suite in four parts, SQLite: 3,812 tests, no failures, 1 skipped (`RaPilotExchangeTest`). `RaSalesSiteTest` needs `website/posweb/build.py` run first.
- Browser, made-up phones: menu and lists with the switch on at 1440 px; the price grid with phones at 1440 and 390 px (no sideways scroll of the page).
- Not tried: MariaDB, the Spanish pages with the switch on, the lists at 390 px with the switch on.

## Undo

- Words and order: `RA_PHONE_MATCH_SHOPS=0`. At once, nothing saved anywhere.
- The phones on the price pages: revert the commit. It reads only.
- No migration.
