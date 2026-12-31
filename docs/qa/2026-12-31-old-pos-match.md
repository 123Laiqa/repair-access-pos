# Phone trader screens matched to the shop's old POS: words and order (31 Dec 2026)

Owner, on a call, 31 Dec: "screen by screen matching, word by word matching, and the sequence should also match."
The customer likes the design, so the look stays. Only the words and the order change.

**State: the menu, the lists and part 1 of the owner's list are built on branch `claude/dreamy-thompson-xxlnp2`, not released. The switch is off for every shop. Part 2 of the owner's list (all other pages) was not written yet.**

## Where the old words come from

- Nobody here can open the old POS. Two private files of the owner were read, and neither is in this repository:
  1. **The owner's list "exact words and order"** (31 Dec 2026): the whole left menu, and part 1 with the sale page, the Activity Report,
     the stock, price and stock alert pages. Its part 2, "all other pages", was still being read when this was built.
  2. **The owner's capture of the old lists** (24 Nov 2026): the column headings of 40 lists, in their order.
- Where both hold a page they agree, letter for letter (`sale price` in small letters, `Vat Number`, `User.name`, `Differnce`).
- A word that is in neither file was not made up: that row below says **waiting**.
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
| The IMEI sale page | **Matched, with the switch on.** "Create New Bulk Sales": Date, Account, drafts, Or Create New, Note, Sale Type (SHOP, BACK MARKET, WHOLESALE), Currency (£ GBP, $ USD, € EUR, ₹ INR, Rs PKR, AED AED), XR; "Search sale items or", Quick Create Product, Sell Bulk IMEIs, IMEI/Barcode; table SNO, Model, Qty, Rate, Total with Grand Total; Bank Details, Terms And Conditions; **Confirm Amount at the left**; "Sale Items - Total Qty:"; table IMEI, Item Details, Location, Qty. Pop-up "Confirm Entry Type": Total Amount, Discount (£, %), Additional Payment, Amount Due, Cash, Card, Credit, Bank, Split, the amount boxes, Draft Print, Close, Create Sales. Details below. |
| Detailed reports: order and view; Simple and Detailed forms missing | **Matched, with the switch on.** "Activity Report": Date Range, Report Type with Simple (first, chosen), Detailed, Sale, Sale & Purchase, Purchase, IMEIs Sold, each with its line of small text, and Show Activity. Each report has the old cards, headings and rows in the old order. Details below. |

## The sale page, line by line

- **Ours too** (kept after the old ones): Extra info, Cost, VAT and Price in the list of items; the name of an extra charge; VAT number for reverse charge; "for this sale only" beside Bank Details and Terms; Phone, Email, Mobile, address and VAT number on a new account; Supplier, invoice number and "Who sold them" on a new product.
- **Not possible yet**: the "draft" link beside Account (ours can keep several drafts for one account); "Quantity" beside the search box (ours sets it in the list); on Quick Create Product the five label choices (ours is on or off), Single or Multi IMEI Entry (ours is one box for both), Tech Id, "Existing models only", the types Computer, Earbuds, Gadget and Misc with the computer fields, Sub Total, Vat %, Vat Total and Total, tax "Reverse"; "Account Type" on a new account (one made from a sale is a customer).
- **Different on purpose**: a customer and a contact name are not forced, so a sale needs what it needed before; the shop's own first sale type and way to pay stay chosen; every check before saving, the expected total, the margin and reverse-charge rules and who sees cost are as before; what the page sends when it saves is unchanged. Buttons that are only a picture on the old screen have their name as words here.
- **To confirm with the owner**: "Additional Payment" is taken as an amount added to what is due (our extra charge); "Credit" as our On account; which way the "XR" rate runs (ours is how many for £1).

## The Activity Report, line by line

- **IMEIs Sold**: "Sold IMEIs Report (dates)", the fifteen old columns in order (#, Created At, Company, Sale Type, IMEI, Manufacturer, Model, Grade, Capacity, Colour, Purchase Price, Extra Costs, Sale Price, Profit/Loss, User) and "Page Total".
- **Simple**: "Sales & Shop Repairs" (twelve rows), "Shop Repairs Only", "Money Paid Out" (seven rows), "Item Breakdown — IMEI". "Print Receipt" is our 80 mm slip.
- **Detailed**: Sales, Item Sales (by "Category:", and NON IMEI with Cost, Profit and GRAND TOTAL), Shop Repairs, "Stock with Value at"; Purchases, Item Purchases. Sale, Sale & Purchase and Purchase are its parts, as in the old POS.
- **Rule for every figure: right or left out.** A row our records can't give for certain on the chosen dates is not shown, with one line under the card saying so. That happens to: Cash, Card, Bank and Credit when a return falls in the dates or something was paid by gift card, store credit or points; the repair cash and card rows when one receipt mixes repairs and goods paid in more than one way; Amount and Discount for each kind of phone when a sale in the dates has a discount; Purchases when goods from a purchase order arrived in the dates.
- **Not possible yet**: "Monthly Sales Spreadsheet" (the owner's list says its headings are still to be read, so the choice is not shown); "Cash Account Balance" (as of when is not said, and ours is for the whole shop); "Account Activity" (ours can't be cut to a person's branches, and the full list of group names isn't known); "IMEI Items Sold Profit/Loss (Returns Adjusted)" (before or after VAT, with or without extra costs: one old example with figures would settle it); Purchase Discount and Purchase Return Discount (ours has none of its own); "Download PDF" and "Export to PDF" (our Print stays); the shop's address over the Simple title; the links on the three repair rows; the search row under IMEIs Sold.
- **To confirm with the owner**: "Sales Return Discount" is taken as the amount kept back on a return; "Expenses - Bank" and "Suppliers & others - Bank" as everything not paid in cash; "Sales Total" as Sales Amount, less Sales Discount, less Sales Return, plus Sales Return Discount, and on Simple plus the two repair rows.
- **Ours too**: Sales, Sold and bought by model, Day by day, Phones bought, Returns, By sale type and Best customers stay after the old choices, with our words.

## Page by page, in the old menu's order

Matched = the old words, in the old order, with the switch on. "Ours too" = our columns that stay after the old ones.

| Old menu | Old page | Our page | State |
|---|---|---|---|
| Dashboard | | Dashboard | Waiting for part 2 |
| Stock | IMEI STOCK, IMEI UNPROCESSED, IMEI REPAIR, IMEI QUALITY CONTROL | Phones in stock (Ready to sell, Unprocessed, With a technician, In QC) | Headings matched: Date, At Location Days, IMEI, Category, Manufacturer, Model, Grade, Capacity, Colour, Extra Info, Purchase, sale price, Supplier. Not possible yet: `#`, From, By, Note (we don't keep them in this list). Ours too: Place, Extra costs, Branch. Menu lines matched: IMEI Stock, IMEI QC Stock, IMEI Repair Stock, IMEI Unprocessed Stock |
| Stock | Non-IMEI Stock (list) | By supplier | Menu name matched. Headings matched: SKU, Category, Manufacturer, Model, Grade, Capacity, Colour, Quantity, sale price, Current Value. Ours too: Item, Supplier, Barcode, Branch, Cost each |
| Stock | Non-IMEI Broken Stock | Damaged stock | Menu name matched. The page is different on purpose: every shop uses it |
| Rate & Costs | IMEI | Phone prices | Title matched: "Items Set Rate (IMEI)". Matched: Set-Rate, Type, Manufacturer, Model, Grade, Capacity, Total. Ours too: Trade price, Average cost |
| Rate & Costs | Non-IMEI Items | Other prices | Menu name matched. The page is different on purpose: every shop uses it |
| Rate & Costs | Items with Extra Costs | Phones with extra costs | Matched, all eight: Added, IMEI, Item, Grade, Location, Description, Amount, Added By |
| Rate List B2B | B2B IMEI | Stock list with prices | Menu name matched. Page different: ours is a list by make and model, the old one a Set-Rate list. Can be built |
| Rate List B2B | B2B Non-IMEI Items | Trade price list | Menu name matched. The page is different on purpose: every shop uses it |
| Stock Alert | IMEI | Low stock, phones | Title matched: "IMEI Set Minimum Stock Quantity Stock". Matched: Current Stock, Set-Min-Qty, Sold last 30 days, Return last 30 days, Manufacturer, Model, Capacity. Not possible yet: `#`, the difference column, Type, Grade, Colour (ours counts by model and size). Ours too: Set aside, Committed, Final, State |
| Stock Alert | Non-IMEI Items | Low stock, other items | Menu name matched. The page is different on purpose: every shop uses it |
| Accounts | View | All accounts | Matched: Cur., Created At, Company, Contact Name, Company Number, Visit Again Days, Last Ledger Entry, Vat Number, Mobile, Type, Account-Balance. Not possible yet: City (we keep the address in lines). Ours too: Phone, Email. Different on purpose: with dates chosen the last heading stays "Balance on (day)" |
| Accounts | Customers to chase | Customers to visit | Menu name matched. Four headings matched in our page's order: Company, Last Activity, Visit Again Days, Account-Balance |
| Accounts | the other lines (new account, ledger, payments in and out, journal, reports) | same | Waiting. The capture has the headings of the three payment lists (id, Created At, Company, Contact, Note, Amount, Other Amount, Source; and ID, Date, Accounts, Total) but ours is one page for all three |
| Locations | View | Places | Menu matched, and the line now opens the places a phone can be in. It opened Branches before, which the old "Locations" are not. Heading matched: Name. Not the same thing, so left: Location Category, Is Active |
| Items | IMEI Items | All IMEIs | Title matched: "All IMEI Items". Matched: Created At, Imei, Manufacturer, Model, Capacity, Grade, Supplier, Current Location, Purchase Price, Extra Cost / Info. Not possible yet: Id, Active |
| Items | Non-IMEI Items | Products | Menu name matched. The page is different on purpose: every shop uses it |
| Items | Manufacturers | Makes | Matched: Manufacturer, Active. Not possible yet: ID, Item Models |
| Items | Item Models | Models | Matched: Manufacturer, Model Name, Active. Not possible yet: ID, Part No, Colour, Capacity, Type, IMEI Items, Non-IMEI Products |
| Items | Item Gradings | Grades | Matched: Grade Name, Active. Not possible yet: ID, IMEI Items, Non-IMEI Products |
| Purchases | List | Orders | Matched: PO #, Created At, Company, Contact, Qty, Total, Discount, Grand Total, Type, Note. Not possible yet: Balance, Processed |
| Purchases | View Inprocess, View Processed | Open deliveries, Finished deliveries | Matched: Id, Created At, Company, Contact, Expected Qty, Entered Qty, Note, User.name. Not possible yet: Location, PO |
| Purchases | View Returns | Returns sent | Matched: id, Created At, Company, Qty, Grand Total, User.name. Not possible yet: Contact, Amount Total, Discount, Note |
| Sales | the sale page and the list of sales | Bulk sale, Sales list | Sale page matched (see above). List of sales: twelve headings matched (id, Created At, Company, Contact, Qty, Amount Total, Discount, Grand Total, Note, Type, User.name, Payment Type), each left in its place because the capture doesn't give this list's order |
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
| Users | View Whatsapp Activity | Invoices sent | Menu name matched. Ours lists emails too |
| Settings | About, Notes & Terms, VAT, Language, Miscellaneous, Others, Price Editing, Receipt Printer & Till, Label Printer, Shop Repair, Trade-ins | Phone settings, Invoice wording | Waiting: the capture has the eleven panel names but not the words beside each setting |

## The left menu

With the switch on the menu is the old one, top to bottom, from the owner's list: "Quick Links" with its five links, Dashboard, then
Stock, Rate & Costs, Rate List B2B, Stock Alert, Accounts, Locations, Items, Purchases, Sales, Shop Repairs, Item Movement, Users,
AI Reporting, Settings and User Guide, with the small grey headings inside each group. Every line opens our page for that job, with the
same ticks and owner-only rules as before. The search box at the top says "Enter IMEI or barcode...".

| Old line | State |
|---|---|
| All lines not named below | **Matched**: old words, old order |
| Accounts > Merge | Not possible as a menu line: we merge from an account's own page |
| Accounts > Debtors & Creditors | Different on purpose: ours are two lists, "They owe you" and "You owe", standing in its place |
| Locations > Create, Users > Create | Not possible as menu lines: ours add from the list page itself |
| Purchases > Import Parcel | Not possible as a menu line: ours loads the file on the Add New Parcel page |
| Purchases > Create Return | Not possible: ours takes many at once, which is "Create Bulk Return" |
| Sales > Create Sale | Opens our till. The old line opens the one-by-one sale page, which we don't have as a phone page |
| Shop Repairs > Repairs Summary Report, Scan to Add Repair, How-To Guide | Waiting for part 2: it isn't known yet which of our pages each is. "Day by day", "Technicians" and "Open a repair" keep our names there |
| Item Movement > View pending repairs, View completed repairs, Movement Summary | Not possible yet: ours has one list by technician ("Repair Summary") and no page for the other three |
| Help Questions | Waiting for part 2 |
| The lines between blocks, "Video tutorials", "What's New", bell, "Downloads", "EN", "Profile", "Log Off" in the top bar | Not done: the top bar is shared by every shop |
| Ours that the old menu doesn't have | Stay in their group after the old lines, under "More": Stock list, Everything here, Stock against orders, Till, Shop reports, Branches, Draft sales, B2B website, Buy from a person, Book from price list, Repair board, IMEI history, Stock checks, What is new, Invoice wording |

Page titles matched where the owner's list gives one and the page is the same kind: "All IMEI Items", "Items Set Rate (IMEI)",
"IMEI Set Minimum Stock Quantity Stock". Not matched: "Stock List" and its three sisters are a grouped page there; our menu lines open the
list of single phones, which the old POS reaches by "View IMEI List" (its columns were not read yet).

## Different on purpose, everywhere

- Our safety steps stay: no delete button on a finished sale, the checks before a save, who may see costs.
- No logo, picture, icon, help text or code of the old POS.
- "All other pages", the "More" lines, Español and the short strip of tabs on a phone screen are ours.
- On the Spanish pages the old words stay in English.
- Eva's guide to this menu still uses our names. Keep `RA_EVA_PHONE_LAYOUT_SHOPS` off for a matched shop until her guide has both. It has both on `claude/happy-lamport-jph0qx` (31 Dec 2026), once that is released.

## Tests

- `RaPhoneMatchTest` (5): switch off, nothing changes; the whole menu in the old order for the matched shop, not for another trader, not for a
  cashier, not for a shop without the phone trader screens, and no page of ours lost; twenty lists heading by heading; titles; the Excel
  file; search and sort; the phones on the price pages by shop, branch and role, never a cost.
- `RaPhoneSaleMatchTest` (6): the sale page's words and order; the same sale saved with and without the switch gives the same records.
- `RaPhoneActivityMatchTest` (8): the form; IMEIs Sold; Simple and Detailed for a made-up day to the penny (cash, card and account sales, a repair
  handed over, an expense, a supplier payment, a return, a discount); another shop and another branch never show.
- Browser, made-up phones, 1440 and 390 px: the menu, the lists, the price grid, the sale page with its pop-ups, the reports. No page errors,
  no sideways scroll of the page.
- Full suite on the final code, four parts, SQLite: 3,865 tests, no failures, 2 skipped (the two browser journeys that need `RA_EXCHANGE_BROWSER`).
- Not tried: MariaDB, the Spanish pages with the switch on, a finished sale in the browser (tests cover it), a real printer.

## Undo

- Words and order: `RA_PHONE_MATCH_SHOPS=0`. At once, nothing saved anywhere.
- The phones on the price pages: revert the commit. It reads only.
- No migration.
