# Phone trader screens matched to the shop's old POS: words and order (31 Dec 2026)

Owner, on a call, 31 Dec: "screen by screen matching, word by word matching, and the sequence should also match."
The customer likes the design, so the look stays. Only the words and the order change.

**State, 31 Dec:** part 1 (menu, lists, sale page, Activity Report, price pages) is in `main` and on for the three test copies. Part 2 (every other
page of the menu, and the Dashboard) is built on branch `claude/dreamy-thompson-xxlnp2`, not released.

## Where the old words come from

- Nobody here can open the old POS. Two private files of the owner were read, and neither is in this repository:
  1. **The owner's list "exact words and order"** (31 Dec 2026, the complete one): the whole left menu, part 1 (sale page, Activity Report,
     stock, price and stock alert pages), part 2 (every other page in menu order, C1 to C78) and four detail pages.
     Still open in the list itself: Settings and Profile hints, the row buttons of lists that were empty in the old POS, the Monthly Sales
     Spreadsheet's headings, and receipts, invoices, labels and done messages.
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
- **Confirmed by the owner, 31 Dec**: "Additional Payment" is an amount added to what is due (our extra charge); "Credit" is our On account; "XR" is how many of the other currency for £1.

## The Activity Report, line by line

- **IMEIs Sold**: "Sold IMEIs Report (dates)", the fifteen old columns in order (#, Created At, Company, Sale Type, IMEI, Manufacturer, Model, Grade, Capacity, Colour, Purchase Price, Extra Costs, Sale Price, Profit/Loss, User) and "Page Total".
- **Simple**: "Sales & Shop Repairs" (twelve rows), "Shop Repairs Only", "Money Paid Out" (seven rows), "Item Breakdown — IMEI". "Print Receipt" is our 80 mm slip.
- **Detailed**: Sales, Item Sales (by "Category:", and NON IMEI with Cost, Profit and GRAND TOTAL), Shop Repairs, "Stock with Value at"; Purchases, Item Purchases. Sale, Sale & Purchase and Purchase are its parts, as in the old POS.
- **Rule for every figure: right or left out.** A row our records can't give for certain on the chosen dates is not shown, with one line under the card saying so. That happens to: Cash, Card, Bank and Credit when a return falls in the dates or something was paid by gift card, store credit or points; the repair cash and card rows when one receipt mixes repairs and goods paid in more than one way; Amount and Discount for each kind of phone when a sale in the dates has a discount; Purchases when goods from a purchase order arrived in the dates.
- **Not possible yet**: "Monthly Sales Spreadsheet" (the owner's list says its headings are still to be read, so the choice is not shown); "Cash Account Balance" (as of when is not said, and ours is for the whole shop); "Account Activity" (ours can't be cut to a person's branches, and the full list of group names isn't known); "IMEI Items Sold Profit/Loss (Returns Adjusted)" (before or after VAT, with or without extra costs: one old example with figures would settle it); Purchase Discount and Purchase Return Discount (ours has none of its own); "Download PDF" and "Export to PDF" (our Print stays); the shop's address over the Simple title; the links on the three repair rows; the search row under IMEIs Sold.
- **Confirmed by the owner, 31 Dec**: "Sales Return Discount" is the amount kept back on a return; "Expenses - Bank" and "Suppliers & others - Bank" are everything not paid in cash; "Sales Total" is Sales Amount, less Sales Discount, less Sales Return, plus Sales Return Discount, and on Simple plus the two repair rows.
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
| Purchases > Import Parcel | Matched: opens the Add New Parcel page with the file part first, under the title "Import Parcel" |
| Purchases > Create Return | Not possible: ours takes many at once, which is "Create Bulk Return" |
| Sales > Create Sale | Opens our till. The old line opens the one-by-one sale page, which we don't have as a phone page |
| Shop Repairs > Repairs Summary Report, Scan to Add Repair | Matched: our "Day by day" report and our "Open a repair" page. Our "Technicians" report is under More |
| Shop Repairs > How-To Guide | Not possible: it is a guide text, which the list leaves out |
| Stock Alert > IMEI | Matched: opens on every model ("Show All"), with the choice of low ones on the page, as there. Our short cut to the low ones stays under More, named as that choice: "Show Items Below Stock Minimum Level Only" |
| Item Movement > View pending repairs, View completed repairs | Not possible yet: the old pages list each batch sent to a repairer; ours has one list by technician ("Repair Summary") |
| Item Movement > Movement Summary | Not possible yet: the list gives its form but not its table, so it can't be told which of our lists it is |
| Help Questions | Not possible: a log of questions people asked the help. We have no such page |
| The lines between blocks, "Video tutorials", "What's New", bell, "Downloads", "EN", "Profile", "Log Off" in the top bar | Not done: the top bar is shared by every shop |
| Ours that the old menu doesn't have | Stay in their group after the old lines, under "More": Stock list, Everything here, Stock against orders, Till, Shop reports, Branches, Draft sales, B2B website, Buy from a person, Book from price list, Repair board, IMEI history, Stock checks, What is new, Invoice wording |

Page titles matched where the owner's list gives one and the page is the same kind: "All IMEI Items", "Items Set Rate (IMEI)",
"IMEI Set Minimum Stock Quantity Stock". Not matched: "Stock List" and its three sisters are a grouped page there; our menu lines open the
list of single phones, which the old POS reaches by "View IMEI List" (its columns were not read yet).

## Part 2: the other pages

Each page with the switch on. "Ours too" stays after the old words. Nothing that is saved changes, and every check stays.

### Dashboard
| Old page | State |
|---|---|
| Dashboard | Matched: the shop's name as the heading; cards "Sales Over Time" (with "Today's activity"), "Top Selling Items", "Shop Repairs — today" (seven boxes, "Summary report"), "IMEI stock pipeline"; then "IMEI ITEMS" (four boxes) and "NON IMEI ITEMS". Every number is one the page already worked out. Not possible yet: the chart lines Returns, Repairs, Repair refunds and Total; the chart's zoom and download tools; the amount beside each top item; "Broken/Returned Non Imei". To confirm: whether "Non IMEI Items" counts pieces in stock, as our "Other items in stock" does. Added: "Collapse / expand" folds a card on the screen |

### Stock, Rate & Costs, Stock Alert, Locations, Items
| Old page | State |
|---|---|
| "Stock List" (our grouped list) | Matched: title, "Excel", "View IMEI List", "Grouping" in the order Manufacturer, Model, Grade, Capacity, Colour, "AvailableStock". Not possible yet: CommittedStock and FinalStock for each group, the type buttons, a grouped page for each place |
| "ITEMS IN STOCK" (the list of single phones) | Matched: title, "Print Selected Labels", "Choose label size", an "Actions" column with View Details, Print Barcode, Update Sale Price, Extra Costs; search by date and by category. Not possible yet: "Barcode PDF (Dymo)" with its two sizes; columns #, From, By, Note |
| "All IMEI Items" | Matched: the same buttons, "Actions" with View Details. Not possible yet: Id, Active, Disable |
| "ITEMS IN NON-IMEI STOCK" | Matched: title and the label buttons. Not possible yet: "Print Barcodes A4 Sheet", "Recalculate cost", columns #, Date, Extra Info |
| "Items Set Rate (IMEI)" | Matched, with the type list under Type |
| "B2B Items Set Rate (IMEI)" | Different page: ours is the grouped list with prices. A Set-Rate list for trade prices would be a small build |
| "Add Bulk Extra Cost/Info" | Matched: both boxes with their small texts, IMEI/Barcode, the count line, Save at the left. Not possible yet: a row for each scan (ours puts one cost and info on every phone in the list) |
| "Items with Extra Costs" | Matched, with the three row buttons |
| "IMEI Set Minimum Stock Quantity Stock" | Matched: the text at the right, "Show All" and "Show Items Below Stock Minimum Level Only", "Differnce Stock-MinQty", "Set Qty". Not possible yet: Show In Stock Only, Show Out of Stock Only, #, Type, Grade, Colour |
| "Sold vs Stock" | Matched: "Date range" with Last 7 days, Last 2 weeks, Last 1 month, and "Show Report". Not possible yet: Type, Location, the two ticks |
| "Locations List" | Matched: title, "Create New Location", Name, Location Type, "Create!", "Update Location", "Update!". Not possible yet: the types Technician, Quality Control and UnProcessed as choices; the bin |
| "Manufacturers", "Item Models", "Item Gradings" | Matched: titles and row buttons (View Models, View IMEI Items, Disable). Not possible yet: the bin, Part No and the other columns ours doesn't keep |

### Accounts
| Old page | State |
|---|---|
| "Create New Account" | Matched: all fifteen boxes in the old order, "View existing", "Create!". "Should Visit Again" is the old list of five (see the answers below). Ours too: Note, WhatsApp group link, Days to pay, Paperwork in |
| "Accounts List" | Matched: title, "New Account", the headings. Not possible yet: City; "Export accounts for another shop" |
| "Import Accounts" | Matched: title, "Download sample", "Preview", the preview's columns, "Import accounts". Not possible yet: "Download template", "Other side of the balances" |
| "Receive Payment", "Make a Payment" | Matched: titles, the buttons at the top, Date, Account, Note, Currency, XR, Amount, Cash, Bank, Bank Account, "Create!". Both open on Cash (owner, 31 Dec). Ours too: Card, Branch |
| "Journal Voucher" | Title, Date, Account, Note, Amount and "Create!" matched. Different page: theirs has many lines with Debit and Credit; ours moves one amount between two accounts |
| "Accounts Dashboard" | Matched: title, "Period", "Show", the five quick periods, Account type, Month, Total. Not the same figures, so left: Debit, Credit and Net movement, the five cards, "Is the business growing?" |
| "Monthly Expenses" | Title and a month box. The rest of the old page can't be told from the list, so it is ours |
| "Customers past their visit again activity date" | Matched: title, the nine old columns in order, "Actions" with Edit and Ledger. Ours too: Days ago, Sales, Spent, Call, WhatsApp, New sale |
| "End of day" | Matched: the four numbered parts, coins from 1p up, "Counted in the drawer", "Into the envelope", "Float left in the drawer", who worked with its eight columns, "Save the cash-up". Not possible yet: the "New staff member" pop-up, "Held in the envelope account" |
| "Account Ledger" | Matched: Account, "Date Range", "Leave empty to get all.", "View Ledger" |
| "Profit & Loss Report" | Matched: title, Monthly, Weekly, Yearly with their small texts, "Show Profit & Loss". Not possible yet: a date range and its four quick buttons |
| "Trial Balance" | Matched: title, "Date Range", "Generate Trial Balance". Not possible yet: Sort By, Online View / PDF |
| "Merge Accounts", "Debtors & Creditors" | Not built as pages: ours merges from an account's own page, and has two lists for who owes |

### Purchases and Sales
| Old page | State |
|---|---|
| "Create New Purchase Order", one-by-one sale and returns | Different on purpose: those are pages every shop shares (purchase orders, the till, Returns & Refunds) |
| "Purchase Orders" | Headings matched. Not possible yet: Balance, Processed |
| "Add New Parcel", "Import Parcel" | Matched: Date, Account, Note, IMEI Quantity, Other Quantity, Currency, XR; "Import Parcel", "Download Sample", "Show Imports!", "Send To". Different on purpose: ours makes the delivery together with its phones after a check, so "Check these" and "Save" keep our words. Not possible yet: Tech Id, the Type list |
| "Parcels View" (In-Process, Processed) | Matched: titles, headings, row buttons Add Items, A4, View/Edit, Mark as processed. Different on purpose: Delete stays inside the delivery with its checks. Not possible yet: Get CSV, Location, PO |
| A parcel | Matched: the order of its parts, the items table (Item, Qty, Rate, Amount, Extra Costs, Avg Cost), the sums, the phones table. Not possible yet: Type and Grade columns, the two small count tables |
| "Create New Bulk Purchase Return" | Matched: title, Account, Note, "Add items", IMEI/Barcode, Purchase Price, "Create!", "Create Purchase Return", Cash, Card, Credit, Bank. Not possible yet: Currency, Tax Category |
| "Sales" | Matched: title, headings, row buttons Receipt Printer, A4, Email PDF, View, Download Excel, Email Excel. Different on purpose: no Edit or Delete on a finished sale; "Correct this sale" and "Take it back" stand there. Not possible yet: "A4 Simple". To confirm: whether "Send Invoice" is the WhatsApp send |
| "Create New Sale Order" | Matched: title, Account, Order Type, Currency, XR, Discount, "Add item to the order", "Import Items from Excel", Bank Details, Terms And Conditions, "Create Sale Order!", the table's headings. Not possible yet: separate Category, Make, Model and Grade columns (ours is one Item) |
| "Sale Order Unprocessed", "Sale Order Processed" | Titles and headings matched. Row buttons were not seen in the old POS |
| "Create New Sales Return" | Matched: title, Date, Account, Or Create New, Send To, Note, Currency, IMEI/Barcode, "Confirm Amount", "Create Sales Return", Cash, Card, Credit, Bank, Split. Not possible yet: "Return Type" (its choices are not in the list), the models table |
| "Sale Returns", "Sale Return Details" | Matched: title, headings, A4 and View; the details page's table. Different on purpose: no Edit or Delete |
| "Purchase Returns", "Trade-ins" lists | Titles and headings matched. Row buttons were not seen in the old POS |
| Trade-in | Matched: the three parts, Name, IMEI, Manufacturer, Model, Buy price, Sell price, Location, both tables with "Bought total" and "Sold total", "Seller ID & declaration", "Bought from seller", "Sold to seller", "Net to settle", Confirm at the right. Different on purpose: our own wording on the declaration tick. Not possible yet: "Trade-in Account", "Auto print labels", the sell-side entry row |

### Shop Repairs, Item Movement, Users, AI Reporting, Settings
| Old page | State |
|---|---|
| "Create New Shop Repair" | Matched: title, Mobile Number, Note. Ours is one page where the old POS has two steps, so "Book in" and "Add another device" keep our words |
| "Shop Repairs Pending", "All Shop Repairs", "Shop Repairs Customers" | Titles and headings matched. Not possible yet: Add. Cost, Deposit |
| "Shop Handover Report", "Repairs Summary Report", "Shop Repairs by Client" | Matched: titles, "Date Range", "Run Report", "Print / PDF", "Count by" with its three choices. Different on purpose: the client report still opens on the booked date. Not possible yet: the Items and Cost buttons, the split into two tables |
| "Scan to Add Repair", "Scan to Hand Over" | Matched: titles, the heading over the box, "Hand Over (0)" at the right, the "Take Payment" pop-up with Cash, Card, Bank, Split and "Confirm Hand Over". Ours too: who collects and the tick that it was checked |
| "Move Items / Extra Cost & Info" | Matched: the five parts, Location with the four old places, New Grade, New Colour, Description, Amount, Extra Info Line, IMEI/Barcode, "Look up and add", "Move Items". Ours too: On hold, the shop's own places, "Leave them where they are" (still chosen at first, so nothing moves by accident). Not possible yet: the table of looked-up items |
| "Item Movement Logs", "Item Movement Summary Table", "Repair Items Summary" | Titles matched. Ours has a line for each phone |
| "Users Activity" | Title and three headings matched. Not possible yet: account, Ip, Action |
| "WhatsApp Log" | Title matched. To confirm: ours lists emails too |
| "AI Reporting" | Matched: title, "Ask a question about your data", "Ask", "Try asking:", Excel, PDF. Different on purpose: "Powered by AI" is not shown, and our line "It uses no AI." stays, because ours reads the question with word rules. Not possible yet: Chart, Recent searches |
| "Settings" | Matched: title, "Save Settings", and the nine settings both have, first and in the old order. On Invoice wording: "About", "Notes & Terms", "Bank Account Details", "Trade-ins" with twelve boxes in the old order. Not possible yet: the fifteen tabs and about a hundred settings we don't have |
| "Create New User", "Users List" | Different on purpose: the Staff page is shared by every shop |

### Answers to the six open points of part 2 (31 Dec, follow-up commit)

1. "Bought" on the trade-ins list is our "You gave", and a return's typed reason is the old "Note": checked against the old POS by the chat that reads it. No change.
2. **"Receive Payment" opens on Cash.** Owner, 31 Dec: "Yes, open on Cash". Built for matched shops only. **"Make a Payment" opens on Cash too** (owner, 31 Dec: "Yes, Cash there too"), in a later commit of its own that is not approved to go live yet.
3. "AI Reporting" and "WhatsApp Log" keep the old titles. Our line "It uses no AI." stays on the page.
4. The three settings keep the old names, and each has a line of ours under it saying where ours reaches further (every bulk sale; the accessory search on a bulk sale; the A4 repair booking paper).
5. On a parcel, "Rate" is now the one purchase price of a model, or each different price with a comma between ("£90.00 , £112.00"), as the old POS shows it. It was an average. "Grand total" was right.
6. **"Should Visit Again" is the old list** (owner, 31 Dec: "Yeah, the way you suggested it."), in a later commit of its own that is not approved to go live yet: "1 Week" (chosen on a new account), "2 Weeks", "3 Weeks", "4 Weeks", "1 Month", saved as 7, 14, 21, 28 and 30 days. The old page's own value for "1 Month" was 56, taken to be its mistake. No saved account changes by itself: one whose number is not on the list, or that has none, shows it as the chosen line ("45 days", "Not set") and keeps it when the page is saved for another reason.

## Different on purpose, everywhere

- Our safety steps stay: no delete button on a finished sale, the checks before a save, who may see costs.
- No logo, picture, icon, help text or code of the old POS.
- "All other pages", the "More" lines, Español and the short strip of tabs on a phone screen are ours.
- On the Spanish pages the old words stay in English.
- Eva's guide to this menu still uses our names. Keep `RA_EVA_PHONE_LAYOUT_SHOPS` off for a matched shop until her guide has both. It has both on `claude/happy-lamport-jph0qx` (31 Dec 2026), once that is released.

## Tests

- Part 1: `RaPhoneMatchTest` (5), `RaPhoneSaleMatchTest` (6), `RaPhoneActivityMatchTest` (8).
- Part 2: `RaPhoneDashboardMatchTest` (5), `RaPhoneStockPagesMatchTest` (7), `RaPhoneAccountPagesMatchTest` (6), `RaPhoneTradePagesMatchTest` (13),
  `RaPhoneRepairPagesMatchTest` (6). For each group: switch off, our words and none of the old; switch on, the old words in the old order; the forms
  post the same names and values; a save stores the same with and without the switch; another trader keeps our words; a cashier is refused.
- Browser, made-up records, 1440 and 390 px, every page named above: no page or console errors, no sideways scroll of the page.
- Full suite on the final code, four parts, SQLite: 3,909 tests, no failures, 2 skipped (the two browser journeys that need `RA_EXCHANGE_BROWSER`).
- Not tried: MariaDB, the Spanish pages with the switch on, a real printer, email or WhatsApp.

## Undo

- Words and order: `RA_PHONE_MATCH_SHOPS=0`. At once, nothing saved anywhere.
- The phones on the price pages: revert the commit. It reads only.
- No migration.
