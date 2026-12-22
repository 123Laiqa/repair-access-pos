# Repair Access feature map

As of 22 Dec 2026, built from the Repair Access code (latest version on main). It lists every screen, menu, button, setting and on/off switch in the POS admin, Super Admin and Soft Access CRM, who sees each one, and how they connect.

## How to read this map

- **Products:** Repair Access POS (what shops use every day), Super Admin (Repair Access staff, runs every shop), Soft Access CRM (the office side: clients, tickets, tasks), and the phone apps.
- **Roles:** owner, manager, cashier, technician and staff in a shop; super admin for Repair Access staff; CRM staff in the CRM.
- **Route names in [brackets]** are the page's internal name, so the team can find it in the code.
- **Switches:** most pages show only when their switch is on. Super Admin decides which features each plan includes; the shop owner then turns them on in Manage Features. The values here are the code defaults; a live shop may differ.
- **Where things link:** the last part covers how POS, Super Admin, CRM, the phone apps and the AI helpers talk to each other.
- The web CRM's own code is not in this repository, so its screens are rebuilt from the CRM phone app, the CRM add-ons, the POS links and the docs. Each CRM item says where it was seen.


## POS admin and staff: every menu, screen and button

From the code on latest `main` (22 Dec 2026), not a live server: what a shop sees depends on its switches and role. Route names in [brackets]. Super Admin, switches, Manage Features, layouts and roles are in `super-admin-and-switches.md`.

**Who sees what.** A filter removes links a person may not open and switched-off features. Owners: everything (supplier wholesale pages only once approved). Managers: all but Staff, Wholesale, Trade, Counter Preferences. Cashiers: Overview, Checkout, Repairs, New Repair, Customers, Products, Repair Notifications, Repair Quotes, Repair Jobs Board, Hardware, Customer Services, Stock Requests, Damaged Stock. Technicians and staff: Overview, Repairs, Book Repair, New Repair Request, Online Repair Requests, Repair Jobs Board, Repair Notifications, Customers, Customer Services, Stock Requests, Damaged Stock. New shops get the short starter sidebar; owners can switch to the full one below.


### Starter menus (short sidebar)

Built from the full sidebar after the same role filter, so nobody gains or loses a page. Buttons: Overview [ra.pos]; Checkout and Repairs (retail/both shops); Trade Orders (trade/both; hidden when empty); Stock (Products, Inventory, Stock Controls, Stocktake, Damaged Stock, Stock Requests, stock files; catalogue buttons at the top); Website Management (owner); Marketing (Marketing Studio, Discounts, Review requests, Daily tips, Growth Centre, Newsletter, SEO, Google Business Profile); Mailbox; WhatsApp / WhatsApp offers (when on); Old dashboard (only for shops on a configured list); Price grid; Plugins or Manage features; Settings (every other page, searchable). Section pages are [ra.starter.section]. Settings has **Use the full sidebar / Use the starter sidebar** (owner) [ra.starter.style]. A POS layout can add more buttons. Sub-pages get a back link.


### Overview / Workspace

#### Overview [ra.pos]
The home page after signing in (everyone).

- **Stock In** (owner, manager): "Add parts and accessories", "Buy a device from a customer"; trade shops: "Bulk add stock", "Receive purchase orders".
- **Stock Out** (counter staff): "Start a sale"; trade shops: "Trade orders", "Bulk sale".
- **Book Repair** (counter staff): opens New Repair. Cards turn grey with a reason when not allowed.
- A "home" layout shows big menu buttons first. "View today's bookings and sales" lists today's activity (counter roles).
- Stat tiles (branches, staff, sales today, open repairs, customers); Daily shop actions buttons (checkout, new repair, repairs, customers, products, inventory, support); Online payments [ra.stripe.payments.index] and Payment settings (owner) [ra.stripe.settings]; Manage branches, Manage staff (owner).

#### Workspace links (shop sidebar top)
Each shows only when its feature is on and the role allows.

- Marketplace, Customer Services, Free Daily Marketing Tips — hubs, see "Hubs" [ra.hub.marketplace, ra.hub.customer_services, ra.hub.tips].
- Marketing Studio (owner, manager) [ra.marketing] and Discounts and promo codes (owner) [ra.discounts] — see "Marketing, offers and connections".
- Repair forms — counter waivers (data loss, water damage); editing makes a new version (owner) [ra.aftercare.templates].
- Review requests — one Google review request after collection, by email or text (owner) [ra.aftercare.reviews].
- Duplicate customers — Keep this one / Merge into; repairs, sales and points move across (owner, manager) [ra.customers.duplicates].
- Integrations — webhooks, API keys and a directory of services with "Set up" (owner) [ra.integrations].
- Website booking widget — booking and tracking code for another website (owner; only when Website Management is missing) [ra.website-widget].
- Appointment settings — branch hours, closed days, daily caps, reminder emails (owner, manager) [ra.appointments].
- IMEI checks — lost/stolen, blocked or finance check before buying (owner, manager, staff) [ra.device-checks].
- WooCommerce — stock sync with a WordPress shop by SKU (owner) [ra.woocommerce].
- Connect with Google (owner, manager) [ra.google-connect]; Google Calendar — bookings copied to a calendar per branch (owner) [ra.google-calendar].
- Print agent — a shop computer prints receipts and tickets straight to the printer (owner, manager) [ra.print-agent]; Print labels — product, shelf and repair-ticket labels [ra.labels].
- Email reports — daily takings, refunds, repairs and best sellers by email (owner, manager) [ra.email-reports].
- Business Growth Centre — Soft Access plans per service (owner) [ra.growth].

#### Bottom of the sidebar (owner)

- Manage Features / Plugins [ra.features.shop] — covered in the other file. Has **Open POS AI chat** for enrolled shops (see "POS AI feature chat").
- Update POS — see the installed version, what changes, and update with one button [ra.pos-update].
- Starter sidebar — opens the Settings page with the sidebar switch (full-sidebar owners) [ra.starter.section].


### Wholesale Marketplace (shop side)

Owner only (managers and below never see it). Everything here is **enquiries only**: no checkout, payment, VAT invoice, stock hold or shipping is connected. Supplier pages stay hidden until the shop's supplier application is approved.

- Supplier pages: Wholesale Supplier Application (apply; Super Admin reviews) [ra.wholesale.application]; Supplier Listings (add products for approval) [ra.wholesale.catalogue.supplier]; Supplier Stock Updates and Supplier CSV Imports (reported quantities, preview then confirm up to 100 SKUs) [ra.wholesale.stock.supplier, ra.wholesale.csv.index]; Supplier Availability Risk; Supplier Listing Visibility; Incoming Wholesale Enquiries (accept/reject, intent only) [ra.wholesale.orders.supplier]; plus Fee Estimates, Reconciliation, Payment Terms, Feedback, Handover, Disputes and Volume Pricing for suppliers.
- Buyer pages: Wholesale Marketplace (home, search suppliers) [ra.wholesale.marketplace.home]; Wholesale Catalogue (search listings) [ra.wholesale.catalogue.browse]; Wholesale Order Requests (send an enquiry) [ra.wholesale.orders.buyer]; Multi-Supplier Cart (one cart, split into enquiries per supplier) [ra.wholesale.cart.index]; Fee Estimates, Reconciliation, Payment Terms, Feedback, Handover, Disputes, Volume Pricing for buyers; Wholesale Intake Drafts and Buyer Inspections (note and inspect what arrived; no stock made); PO / GRN Handoff, Goods Receipt Readiness and PO Readiness (help make a draft Purchase Order; never posts stock).


### Store operations

Counter shortcuts at the top of this group (owner, manager, cashier, each when its switch is on): **Book Repair** [ra.fast_repair], **Checkout** [ra.checkout], **Buy Accessories** (checkout, accessories only), **Sell to Us – Device Trade-in** (owner, manager) [ra.catalog.index?tab=intakes].

#### Checkout — the till [ra.checkout]
Owner, manager, cashier. Top tabs: Sell, Sales & receipts, Returns, Till, Reports (owner/manager). Simple layout by default (a server switch brings the old one back).

- **More** menu: Website collections, Online payments, Stock levels, Gift cards, Credit accounts, Loyalty points, Staff commissions.
- Branch picker (hidden when only one branch).
- Work tabs (when the layout has them): Sell items, Book in a repair, Buy a device (owner/manager).
- **Search or scan a product** — type or scan; "Scanner mode", Find product, Clear search.
- Category buttons and product tiles (name, price, how many left; up to 24 shown). A number keypad lets you tap "3 ×" then a product.
- Offers running now — live multibuy offers, taken off automatically.
- **Paste a list or add by hand** — paste or scan up to 50 IMEIs (Check IMEIs → Add ready devices), or paste up to 300 rows of SKU and quantity (Check list → Add ready rows). "＋ Choose from a list" / Add product adds a row by hand. Tracked devices ask for "IMEI, or serial if it has none".
- **Basket** — Customer (optional, or walk-in), marketing opt-in tick (only if the customer says yes), total inc. VAT.
- Action buttons: Discount, Customer, Keep for later, Empty basket, Returns, Book in a repair, Past sales.
- **Go to payment** → Payment method: Cash, Card (recorded, no online charge), Bank transfer (recorded), Split payments / balance due, Gift card, Loyalty points (when on). Cash shows tendered and change.
- Gift card (code, Check balance) and Loyalty points (points to redeem) both ask how to pay any remainder.
- **Card terminal** (when terminals exist and Card is chosen): pick terminal → Send amount to terminal → Cancel; signature check buttons for terminals that ask.
- **Complete sale** — records the sale and updates stock. Take the money first.
- **Discount, prices and save for later**: Promo code, or % off the whole sale with a reason (limit per role); Price list for this sale (and "Save this list to the customer"); Sold by (for staff commission); Save this cart for later (Save cart / Update saved cart).
- **Secure online card payment** — "Continue to secure card" sends a full-price Stripe checkout (not with split, gift card or points) [ra.stripe.checkout.start].
- Saved carts list (reopen or Discard) [ra.checkout.drafts.discard]; Recent sales (receipt, branch, amount) → opens the receipt [ra.sales.show].

#### Receipt [ra.sales.show]
Opened from Recent sales or Sales & receipts. Buttons: Payments & credits, Current balance / record payment, Royal Mail postage, **Print A4**, **Print 80mm**, **Send to shop printer** (print agent), linked exchange / refund receipts.

#### Hardware & Printing [ra.hardware]
Owner, manager, cashier. Scan a product to test a barcode scanner (Find product); Preview A4 / 80mm sample receipts; Product labels (Prepare labels → Print labels, Code 39); Record a check you performed on a printer, scanner or drawer (Passed/Failed, model, connection) and see check history. The POS does not open cash drawers itself.

#### Universal Hardware Settings [ra.hardware.universal.index]
Per-branch preferences: receipt printer (paper size, print method, connection, model), Print sample, scanner type and suffix, label printer, cash drawer method, workstation OS, installation notes; Save branch hardware preferences; local scan test.

#### Returns & Refunds [ra.returns.index]
Owner, manager, cashier (cashiers start returns; owner/manager approve and refund). Records only; it sends no money.

- Receipt number → Find Receipt.
- **Start a return for this receipt** — choose items and Return Qty, reason (Faulty, Damaged, Unwanted, Wrong item, Other), details, tick "Customer receipt physically verified" → Submit Return Request. Out-of-period returns need a documented owner/manager exception.
- **Inspect and approve** — Save Inspection, Approve Return, Reject Return (with reason).
- **Record a stock decision** — Restock (adds back to stock), Quarantine or Discard → Save Product Action.
- **Request a money refund** — amount per item → Create Refund Request; then Record Completed Refund or Cancel Pending Refund.
- Replacement / exchange — after approval, review replacement options and start a linked replacement sale [ra.exchanges.start].
- Return policy — set the shop return period → Save Return Policy (owner/manager).

#### Invoices & Payments ("Sales & receipts") [ra.invoices.index]
Find by customer name/phone/email or receipt number; filter by branch and dates; switch between All sales and Payment accounts (balances due, refunds). Each row: View receipt, Payments & balance. The invoice page [ra.invoices.show] shows totals, payments, refunds, credit notes and linked replacement sales, and "Open / print original document".

#### Financial ("Till") [ra.financial]

- **Open till** — branch and opening cash.
- **Add or take cash from an open till** — cash in / cash out, amount, reason, reference → Record cash in or out.
- **Count and close a till** — counted cash, closing notes → Close till and save report (Z report).
- Compare sales and payments for a period — branch and dates → View sales and payments.
- Till history & Z reports, cash movements list, summary, and "Open Sale Void Review".
- Owner/manager record cash and open/close; others view.

#### Clean Sale VOID Review [ra.financial.clean-void.index]
Owner. Pick a sale to review a void request and any linked returns or refunds before acting.

#### Reports [ra.reports]
Owner, manager. Choose dates and branch → View reports: sales before/after credits and recorded VAT, sales by branch, credit notes, top 30 customers, current inventory value. Download Sales CSV, Customers CSV, Full inventory CSV. A management view, not a VAT return.

#### VAT pages (owner, manager; when the VAT switch is on)
VAT Review (read-only VAT for a period) [ra.tax.review]; VAT Settings (registration, number, default rate; owner) [ra.tax.settings]; Branch VAT Settings [ra.tax.branch.index]; Margin Evidence (second-hand purchase evidence) [ra.tax.margin.index]; Margin Preflight (read-only check) [ra.tax.preflight].

#### Procurement Overview [ra.procurement.overview]
Owner, manager. Read-only counts of purchase orders, suppliers and goods receipts, with links.

#### Purchase Orders [ra.po.index]
Owner, manager. Add a supplier (name, email, phone); Create a purchase order (branch, supplier, notes, up to 50 product lines with quantity and unit cost); open an order to submit, email, print and record goods received. Supplier catalogue link.


### Repairs (inside Store operations)

#### New Repair / Book Repair [ra.fast_repair]
Owner, manager, cashier ("New Repair"); technicians see "Book Repair" when repairs are on. Three steps: **Repairs → Details → Confirm**.

- Repairs: search by device model or repair; tap results to add; a right panel lists chosen repairs, method charge and total. "Add new repair" opens a small form (device type, brand, model, repair type, shop price → Save & add repair). If the shop has no models yet: "Choose from the master catalogue", "Add devices yourself", "Set repair prices".
- Details: branch tiles, **Existing customer** or **Add new customer** (name, phone, email), Email booking confirmation, "Customer agrees to repair status emails", marketing opt-in. Warns if a matching customer exists. IMEI/serial, technician and notes show when switched on in Counter Preferences.
- Confirm: branch, customer, repair prices, **Repair method** (Shop Drop Off, Postal Repair, Collect My Device, Fix at My Address, as enabled for the branch) with "Manage methods", Technician, estimated total → **Confirm booking** [ra.fast_repair.create].

#### Repairs (repair tickets) [ra.repairs]
Everyone with repairs on.

- Header buttons: Repair spreadsheets [ra.record-files.index], Postal packaging (when on) [ra.packaging.index], **＋ New Repair**.
- Advanced repair ticket — full manual form (branch, customer, brand, model, IMEI, quote, technician, due date, fault, internal notes) → Create advanced ticket.
- All repair tickets: search, Status filter, stage buttons with counts, view as **Table / Cards / Board**, View.
- Statuses: pending, diagnosing, waiting approval, waiting parts, in progress, ready, completed, collected, cancelled.

#### Repair ticket page [ra.repairs.show]

- Top buttons: Lifecycle overview, Print ticket (print agent), Readiness, Diagnostic, Customer links and texts, Passcode/forms/review, Device photos, Diagnostics reports, Customer signature (send to a customer display), Protective packaging.
- Ticket details and booking summary (repairs, prices, method charge, total quote, technician, due date, notes).
- **Update status** — Next status + note → Save status and history [ra.repairs.status].
- **Technician assignment** — choose a technician or "Unassigned queue" → Save technician assignment [ra.repairs.technician].
- Activity history.

#### Repair Notifications [ra.repair_notifications.index]
Latest repair events for your branches; filters; **Mark read**. Sends nothing to customers.

#### Repair Operations (10) [ra.w98.operations.index]
Owner, manager. Ten read-only repair worklists with counts.

#### Repair Review Hub [ra.w91.repair_review.index]
Owner, manager. Find a repair and open its lifecycle, payment, settlement, invoice draft, loaner, storage and financial review pages. Read-only.

#### New Repair Request [ra.pos_repair_requests.create]
Owner, manager, staff. Staff-only intake form (branch, customer name/phone/email, brand, model, problem) → Save repair request. Goes to the inbox; creates no repair.

#### Website Requests [ra.storefront.inbox]
Owner, manager, staff. Website orders, repair bookings and trade-ins: Review in repair inbox, Mark order as read, enter IMEI, payment method and tracking → Record payment and complete.

#### Online Repair Requests [ra.online_requests.index]
Owner, manager, staff. Requests from the website and booking widget: **Accept for follow-up** or **Decline** → Save decision. Creates no repair or payment.

#### Repair Quotes [ra.repair_quotes.index]
Everyone with repairs. Find repairs by reference or latest decision → **View quotes**. On a repair's quote page [ra.repair_quotes.show]: New quote / revision (price, description, valid-through date) → **Issue quotation and email customer** or **Save revision**; quote history; Preview / send by email (owner); **Customer decision** (Approved/Rejected, how confirmed, note) → Record decision [ra.repair_quotes.decide].

#### Repair Jobs Board [ra.repair_board]
Everyone with repairs. Active repairs (up to 250) with branch, device, status, technician and a Diagnostics link; Branch filter; "Open workload". The diagnostics page [ra.repair_diag.show]: result (Not fully tested / Pass / Issue found), findings → Save diagnostic entry; history.


### App Management

Shown only to shops it applies to.

- Old dashboard — the linked mobile app's old admin inside the POS (owner, manager; only shops on a configured list) [ra.spt].
- Price grid — brand → device; models down the side, parts across; click a cell, type, Enter saves; till price / other price / stock views; "Only models with empty prices"; changes sync to the linked app admin and apps within 5 minutes [ra.price-grid].
- Repair prices grid — same style for repair prices; "Ask for quote" settings; Add a repair column [ra.grid.repairs].
- Device buy and sell prices — models down the side, memory and condition across; Buy and Sell prices [ra.grid.devices].

### Trade Repairs

Owner only.

- Trade jobs (history) — shown when Trade is switched off but history exists [ra.trade.jobs].
- Find Trade Providers — search approved workshops by postcode area and book trade work [ra.trade.directory].
- Trade Notifications — updates as sender or provider; filters; Open & mark read [ra.trade.notifications.index].
- My Trade Jobs — sent and received jobs, status filter; **+ New Trade Booking**; on a job: quote, accept/decline, status, notes [ra.trade.jobs].
- Offer Trade Repairs — apply to be a trade provider; then Manage Coverage & Trade Terms, Manage Services & Prices [ra.trade.mine].

### Trade Tracking

- Buying & Selling Tracker — every trade repair and parts/devices order sent or received, with its stage; filter by direction and open/finished (owner, manager) [ra.trade.tracking].

### Corporate Repairs

Owner, manager, when the Corporate switch is on. Internal pilot: no client access or billing.

- Corporate Accounts & Batches (company accounts, sites, device batches) [ra.corporate.index]; Prepared billing register (internal, CSV) [ra.corporate.finance.register]; Workload (devices by status, CSV) [ra.corporate.workload]; Ageing Watchlist [ra.corporate.ageing]; Follow-ups (internal tasks) [ra.corporate.followups]; Reminder Queue [ra.corporate.reminders]; Operations Report (CSV) [ra.corporate.operations.report].


### Stock & customers

#### Products [ra.products]
Everyone with the catalogue on; owner/manager edit, others "View only".

- **Bulk edit** — spreadsheet-style editing [ra.products.bulk].
- **＋ Add product** — name, SKU, category, barcode, retail price (inc. VAT), website price, trade price, app price, cost price, VAT rate (20/5/0%), "Track each unit by IMEI or serial", Available for sale, Include in website catalogue → Create product.
- Product list with Find; per product: Photos, **Edit** (same fields plus "Sold as" part/accessory/device) → Save changes.
- **Update stock by branch** — branch, quantity change (+/−), IMEI for tracked items, reason (Stock correction, Goods received, Opening stock, Damage / write-off, Return / re-entry) → Record stock adjustment.

#### Damaged Stock [ra.damaged-stock.index]
Everyone (branch staff). Broken, faulty or expired items kept for the supplier; never sellable.

- **Log an item** — from a customer return or own stock, product, IMEI, quantity, problem, supplier (or new), branch, receipt number, note → Save to damaged stock.
- "To sort out with suppliers" summary per supplier → View list.
- Filter by supplier and status; tick items → Mark ticked items as (status) / Set supplier → Update. **Download list** [ra.damaged-stock.export]. Updating never changes stock.

#### Stock Requests [ra.stock-requests.index]
When on. Ask another branch for stock.

- **＋ New request** — receiving branch, sending branch, up to 50 products and quantities, note → Send request.
- Request page: **Approve and hold stock** (with a reason if fewer), **Mark as sent** (pick serials), **Everything arrived — add to stock** or **Something's wrong with the delivery** → Settle (return or write off the rest); Reject request, Cancel request; history.
- Warehouse branches — mark a branch as a warehouse (never on the website, can't be main) (owner).
- A badge in the sidebar counts requests waiting.

#### Stock Controls [ra.stock.index]
Owner, manager.

- **Low stock alerts** — branch, product, minimum quantity → Save alert; low-stock list.
- **Cycle count** — branch, product, counted quantity, reason → Save count draft → **Post count** (blocked if stock changed meanwhile).
- **Branch transfer** — from, to, product, quantity, serials → Create transfer draft → **Dispatch** → **Confirm receipt** at the other branch.

#### Inventory [ra.inventory]
Owner, manager.

- Buttons: Grid view / Bulk edit, Manage products, Stocktake, Refurbishment, Bulk stock add, Import or export stock.
- **Receive or adjust stock** — branch, product, quantity change, IMEI/serial, sale price, box and row number, reason → Record stock movement.
- Stock by branch (on hand, held for online payment, available, box/row with Save); recent stock movements.

#### Customer Devices, Loaner Assets, Repair Storage Bins
Owner, manager. Register customers' devices and see repair history by serial [ra.w101.devices.index]; courtesy loan phones [ra.w105.assets.index]; shelf/bin locations for repair devices [ra.w106.storage.index].

#### Customers [ra.customers]
Everyone with customers on.

- **Find duplicates** (owner, manager). **Add customer** — name, phone, email, address, notes, how they found you → Save customer (warns about matching contacts).
- Customer directory with Search; per customer: Edit, Review contacts & choices, Price list (Save price list), storefront requests.
- Customer record [ra.customer-records.show]: **Start a sale for this customer**, **Erase personal data**, details (mobile for texts, WhatsApp), customer source, matching records, marketing choices (record the customer's stated choice, how received, evidence → Record customer choice), history, link to repair-status email choices.

#### Support [ra.support]
Owner, manager (when Customer Services isn't the single entry point). Raise a support request to Soft Access (subject, Normal/Urgent, message) and see tickets.

### Customer Service

Owner, manager, cashier (when Customer Services isn't the single entry point).

- Customer Complaints — register a customer complaint, respond, escalate to the platform [ra.w111.complaints.index].
- Complaint Notifications — in-app activity on complaints; unread list [ra.w116.notifications.index].


### Catalogue Management

Everyone can open; owner/manager edit.

- Catalogue Overview — cards to every catalogue page [ra.catalog2.home].
- Categories — shared categories/subcategories for Buy, Sell, Repairs, Accessories; Junk and Restore [ra.category.manager].
- Device Types, Brands & Models — one device library (optional Series), reorder, images [ra.catalog2.library].
- Repair Services — per model repair services and prices; "Open the repair price grid" [ra.catalog2.repairs].
- Buy From Us / Sell To Us — quick setup tabs: Categories, Devices & Models, Repair Types, Buy Products, Accessories, Customer Buyback, Manage Catalogue [ra.retail.index, ra.sell.index].
- Accessories — add accessories with cost, price, image and compatible models [ra.accessory.manage].
- All Junk — restore or safely delete removed items [ra.junk.index].


### Management

Owner and manager unless noted.

#### Repair Methods [ra.repair.settings]
Per branch, switch on Shop Drop Off, Postal Repair, Collect My Device, Fix at My Address and set an extra charge (0.00 = free) → Save methods for this branch.

#### Trade Buying [ra.trade-buying.index]
For shops invited by a trader: buy from that trader (when on).

#### Move from another POS [ra.move] (owner, when on)

- Pick the old system and what to bring; type your full name → Start.
- **1. Bring your records over** — add exported files, preview, then save ("Start with customers"). **Or let us copy it for you** — Give my okay, Get a code to share my browser; you sign in to the old system yourself; copied lists wait for "Check and save".
- **2. Buttons where you expect them** — suggests the closest POS layout; Use this layout, Undo.
- Finish: "I've got everything" or Stop the move.

#### Migration review [ra.migration.index]
Check a POS export before importing: rows passed, rows needing attention, totals. Link to "Move customers and tickets".

#### Counter Preferences [ra.counter.settings] (owner)
Preferred branch for bookings; switch the optional booking fields on or off: Technician assignment, IMEI / serial number, Quick notes → Save counter preferences.

#### Delivery Methods [ra.hub.delivery]
See the hub below.

#### Website Management [ra.website.hub] (owner)
See the hub below.

#### Bulk Pricing [ra.pricing.bulk]
Change many prices by a percentage: filter by device type, brand, model, category; choose price to change and start-from price, % change, rounding (none, nearest £1, end in .99), active only → Preview → Apply.

#### Price Lists [ra.price-lists.index]
Counter default list; your price lists (name, start from, % change, rounding) → Create list; open a list to edit prices and see its customers. A customer's list is used automatically at the till.

#### Website Trade [ra.trade-website.accounts]
Choose which sections the customer website shows (trade parts and others).

#### Accessories Website [ra.accessories-theme]
Settings for the Accessories theme: public prices or trade-only prices with trade account approval.

#### Supplier Alerts, Trade Supplier, Invited Shops
Supplier Alerts (messages from your inviting trader) [ra.trade-notify.inbox]; Trade Supplier [ra.trade-supplier.show]; Invited Shops (traders invite retailers, send setup links, pause/restore, set trade repair prices) [ra.trade-invites.index].

#### Card Terminals [ra.terminals] (owner)

- **Add a terminal** — provider (SumUp, Dojo, Stripe reader, Square, Worldpay), name, branch, the provider's account details, test (sandbox) mode → Add terminal.
- Each terminal: edit, Switched on, Save, **Test connection**, Pair reader (SumUp), list readers/terminals, Register this till with Worldpay.
- At the till, Card → Send amount to terminal.

#### Marketplaces [ra.marketplaces] and Online Platforms [ra.store]
Connect your own seller accounts (orders in, stock out; mostly "Coming soon"). Online Platforms (owner): buy a website or app, setup fee plus yearly fee, by card.

#### Billing [ra.billing] (owner)
Monthly Repair Access statements (amount, VAT, total) and **Pay … by card** when card payment is open.

#### My Business Services [ra.business]
Owner, manager, when the Soft Access portal is connected. Your Soft Access services, work for you to check, and "Ask Soft Access for something".

#### Email Management / Business Email [ra.email.index]
Anyone with a mailbox shared with them. Tabs: Mailboxes, Templates, Auto-replies, Signature, Customer emails.

- Mailboxes: + Create email address, Connect a mailbox; Open inbox (Inbox, Sent, Drafts, Settings).
- Mailbox settings (owner): share with staff (Can send), Run checks (MX, SPF, DKIM, DMARC), Use for marketing emails, Change password, display name.
- Templates: pick a design for all templates, View, Edit, Make a copy, set Default for.
- Auto-replies: rules (mailbox, trigger words, template) start off and in dry run → Start sending / Back to dry run.
- Signature: per mailbox → Save signature.

#### Live Chat [ra.live_chat.index]
Staff allowed by the owner. Website chats inbox; open one to reply, assign, close, take over from or return to the assistant; "Allow Repair Agent replies / Not now". **Chat settings** (owner): chat button, online/offline messages, AI Chat Replies → Save settings. Badge counts unread.

#### Branches [ra.branches]
Everyone sees; owner edits. **＋ Add branch** (name, address, city, postcode, phone, email, opening hours) → Create branch; Edit details → Save branch; Archive, Restore; permanently delete an unused archived branch (type DELETE BRANCH to confirm).

#### Support Access, Live help, Help guides
Approve/decline a Soft Access request to open your POS, End access now [ra.support_access]; share your screen with support (look only, one-time code) [ra.live_support]; search guides [ra.help].

#### Desktop tills [ra.devices.index]
Approve a new till app with its 8-character code and branch; set the offline window; remove a till.

#### Staff & Access [ra.staff] (owner)

- **＋ Add employee** — name, email, role (manager, cashier, technician, staff), first password (12+), branches → Create staff account.
- Team directory: Edit employee / branches (new password optional) → Save employee; Archive; Restore; Permanent Delete.
- Customer Service module permissions → Manage Customer Service Access (complaints, notifications, support for managers/cashiers).


### Hubs

#### Marketplace hub [ra.hub.marketplace] (owner, manager)
Cards: **Buy Parts & Accessories** (Wholesale Catalogue), **Buy Phones** (Wholesale Marketplace), **Book Trade Repair** (Find Trade Providers; owner), **Website Services** and **Marketing Services** (Growth Centre tabs, owner) or **Website & Marketing Services** (My Business Services). A card says why it's off when its switch is off.

#### Customer Services hub [ra.hub.customer_services] (everyone)
Chat with AI (coming soon), **Raise a Ticket**, **My Tickets**. With the "one entry point" setting on it also holds Support, My Business Services, Customer Complaints, Complaint Notifications, Support Access, Live help, Help guides and Browser assist.

#### Website Management hub [ra.website.hub] (owner)
If the owner hasn't chosen a theme yet, it opens the theme gallery first. Otherwise a **step-by-step setup** with "… of … steps finished"; each step has Open, **Mark as done**, **Skip for now** (optional steps only) and Reopen [ra.website.setup.step]. "All settings" shows the card view instead.

Steps (and the pages they open):

1. **Choose your theme** [ra.website.themes] — Preview with my shop, Choose this theme, Publish chosen theme, Back to standard design; the "Use …" page shows the price [ra.website.themes.use].
2. **Shop details and logo** — Site settings [ra.website.settings.site]: name, logo, favicon, social links, WhatsApp, repair time, warranty, reviews banner, booking copy emails → Save site settings.
3. **Branches and opening hours** [ra.website.settings.branches] — Create branch, Edit, **Make main**; weekly hours.
4. **Your website address** — Website domains [ra.website.domains]: domain, name shown, main branch → Save domain; Remove.
5. **Repairs and prices** — Branch repair settings [ra.website.branch_repairs]: pick branches and items, switch off at branches or set a branch price, reset to shop defaults.
6. **How customers pay** — Payments [ra.website.settings.payments]: methods for Buy and Repair, Stripe readiness, Klarna key → Save payment settings.
7. **Collection and delivery** (optional) — Collection and UK delivery [ra.website.fulfilment] (collect / Royal Mail, who pays, dispatch branch); Services & charges [ra.website.settings.services] (service options, charges, return postage, distance and postcode charges).
8. **Homepage** (optional) — Buy homepage [ra.website.home-sections]; Homepage and repair options [ra.website.home-content] (slides per page, repair option wording, repair payment terms).
9. **Customer emails** (optional) [ra.website.customer-emails].
10. **Extras** (optional) — Newsletter subscribers, Offers & Giveaways, Repair booking offers, Website booking widget.
11. **Go live** / **Pay and go live** — check and pay for the theme if a price is owed (or free with a website licence); when live, "Use my own domain" opens Go live on my main domain [ra.website.themes.golive]: prove the domain with a TXT record, Run the checks, **Go live**, **Roll back**.

"All settings" shows the same pages as cards.

#### Delivery Methods hub [ra.hub.delivery] (owner, manager; when on)
Cards with Open, a "?" guide [ra.hub.delivery.guide] and an owner on/off switch where the plan allows: Website collection and UK delivery, Repair options and charges (both owner, need the website), Royal Mail Click & Drop [ra.royal-mail.settings], Postal repair packaging [ra.packaging.index], Repair pickup codes.

#### Free Daily Marketing Tips [ra.hub.tips] (owner, manager)
Today's tip and past tips from the Soft Access team; filter by topic, sales channel and branch (only your branches). Needs the Soft Access portal connected.


### Marketing, offers and connections

#### Marketing Studio [ra.marketing] (owner, manager; when on)
Tabs: Overview, Google Ads campaigns, Google Ads calls, Studio chat, Banners and videos, Posts, Help with your pages, Business listings, Plans.

- Overview: Google Ads results (sample figures until connected), **Connect Google Ads**, **Control my budget** (0 stops ads) → Save budget.
- Campaigns: prepare and approve each campaign; nothing spent until Start.
- Studio chat: ask for banners, videos and posts in plain words (needs a marketing plan).
- Banners and videos: Order design from your balance; Download, Post it.
- Posts: one post to Facebook, Instagram, TikTok and Google Business Profile; owner **Approve** / **Turn down**.
- Business listings: details to copy into directories, track each one. Plans: choose AI, Human or AI + Human per service (no charge on choosing).

#### Discounts and promo codes [ra.discounts] (owner)

- Highest manual discount by role (managers %, cashiers %) → Save.
- **Promo codes** — code, percent off or £ off each item, amount, category, minimum spend, start/end, use limit, staff note → Add code; list with uses.
- Discount log (sale, staff, discount, reason or code).
- **Multibuy offers** — buy X get Y free, or a set number for a set price; SKU or category; dates; allow promo codes on top → Add offer; offer savings log.
- Giveaways link → Manage giveaways [ra.giveaways].

#### Gift cards [ra.gift-cards.index]
From Checkout > More. **Sell a new card** (branch, amount, paid by, expiry, customer, code or scan) → Sell card (code shown once); **Check or top up a card** (Check balance → Add money); Cancel card with reason; recent cards (owner/manager).

#### Loyalty points [ra.loyalty.settings]
From Checkout > More. Rules (owner): points per £1, value of 1 point, fewest points to spend → Save rules. Customer points: choose a customer to see points and history; Correct points (+/−, reason) → Save correction.

#### Connect with Google [ra.google-connect] (owner, manager)
One page to connect Google services with your Google account: Drive and Sheets, Analytics/Search Console ("insights"), Business Profile, Google Ads. Each shows Connected, Last problem, Manage, Change account, or "Coming soon". Choose your Google Ads account → Use this account. In the till app, "Open in my browser" does the sign-in in your normal browser. Only the owner connects.

#### Google Drive and Sheets [ra.google-drive]
Connect Google Drive → Repair Prices and Stock sheets, a Stock Images folder and a Reports shortcut. Buttons: Open folder, **Sync now**, **Rewrite sheets from the POS**, **Disconnect**, **Import photos from Drive**. Risky sheet edits (£0, big jumps, deleted rows) wait for approval or Dismiss.


### POS AI feature chat and AI staff status

#### POS AI chat [ra.ai-feature-chat.index]
Owner only, approved shops on the server's enrolled list. Opened by **Open POS AI chat** on Manage Features / Plugins.

- Type a question or change about features ("Ask about features or request a change", up to 600 characters) → Send. At most 3 requests wait at once; each expires after about 6 minutes.
- The message is stored encrypted and picked up by the Paperclip worker on the VPS (it signs in with its own token). The worker answers with one of: inspect (shows current on/off states), change, clarify, unsupported or offline. The message text is wiped once answered.
- For a change, the chat shows a preview: each feature's new state, plus "Also pauses …" and "Also resumes …" for features that depend on it.
- **Apply step:** the owner presses **Apply these changes** within 10 minutes [ra.ai-feature-chat.apply]. It goes through the same feature-switch code as Manage Features and is logged as coming from the POS AI chat with the request and Paperclip run IDs. After 10 minutes it says "Request a new preview". Nothing changes until Apply is pressed.

#### AI staff status [ra.admin.ai-staff] and job-status lookup
Super Admin page (in the other file): save the VPS token fingerprint, switch job status on/off. Then the VPS staff helper can look up one configured shop's repair by RA-R number and get a plain status ("Booked in", "Waiting for parts", "Ready to collect" …), when it last changed, the due date, the device and repair names (emails and long numbers dropped). Read-only, **no Apply step**; Apply belongs to the POS AI chat.


### Daily tasks

1. **Make a sale** — Store operations > Checkout > scan or tap a product > Go to payment > choose Payment method > Complete sale.
2. **Sell several phones by IMEI** — Checkout > Paste a list or add by hand > paste IMEIs > Check IMEIs > Add ready devices > Go to payment > Complete sale.
3. **Give a discount or use a promo code** — Checkout > Discount > enter Promo code, or a % with a Reason > Complete sale.
4. **Park a sale and finish it later** — Checkout > Keep for later (or Save this cart for later > Save cart); later Checkout > Saved carts > open it.
5. **Take a card payment on the card machine** — Checkout > Go to payment > Card > Card terminal: choose terminal > Send amount to terminal > when approved, Complete sale.
6. **Reprint a receipt** — Checkout > Recent sales > receipt number > Print A4 / Print 80mm / Send to shop printer. Or Store operations > Invoices & Payments > find the sale > View receipt.
7. **Refund a sale** — Store operations > Returns & Refunds > Receipt number > Find Receipt > Start a return for this receipt > Return Qty and reason > tick receipt verified > Submit Return Request; then (owner/manager) Approve Return > Record a stock decision (Restock, Quarantine or Discard) > Save Product Action > Request a money refund > Create Refund Request > Record Completed Refund.
8. **Book a repair** — Store operations > New Repair (or Overview > Book Repair) > search the model or repair and tap to add > Next > Existing customer or Add new customer > Next > choose Repair method > Confirm booking.
9. **Add a repair price while booking** — New Repair > Add new repair > device type, brand, model, repair type, price > Save & add repair.
10. **Change a repair's status** — Repairs > search > View > Update status > Next status > Save status and history.
11. **Give a repair to a technician** — Repairs > View > Technician assignment > Assign technician > Save technician assignment.
12. **See what the workshop is doing** — Repair Jobs Board > Branch > Filter > Open.
13. **Send the customer a quote** — Repair Quotes > Find repairs > View quotes > New quote / revision > price and description > Issue quotation and email customer.
14. **Record that the customer approved a quote** — Repair Quotes > View quotes > Customer decision: Approved, how confirmed > Record decision.
15. **Add a new product** — Stock & customers > Products > ＋ Add product > fill in > Create product.
16. **Add stock that arrived** — Stock & customers > Inventory > Receive or adjust stock > branch, product, quantity, reason "Goods received" > Record stock movement.
17. **Set a low-stock warning** — Stock Controls > Low stock alerts > branch, product, minimum quantity > Save alert.
18. **Ask another branch for stock** — Stock Requests > ＋ New request > products and quantities > Send request; the other branch: Approve and hold stock > Mark as sent; you: Everything arrived — add to stock.
19. **Count stock** — Stock Controls > Cycle count > counted quantity > Save count draft > Post count.
20. **Log a faulty item for the supplier** — Stock & customers > Damaged Stock > Log an item > Save to damaged stock.
21. **Add a customer** — Stock & customers > Customers > Add customer > Save customer.
22. **Open and close the till** — Store operations > Financial > Open till (opening cash); at close: Count and close a till > counted cash > Close till and save report.
23. **Take cash out for an expense** — Financial > Add or take cash from an open till > Cash out, amount, reason > Record cash in or out.
24. **See today's or this month's sales** — Store operations > Reports > dates and branch > View reports (Sales CSV to download).
25. **Sell a gift card** — Checkout > More > Gift cards > Sell a new card > amount, paid by > Sell card.


### Gaps and notes

- Pages marked "W…", "C…" or "P…" in their titles (repair review worklists, loaners, storage bins, corporate, wholesale) are early, mostly read-only pilot pages; several show "migration pending" until their database tables exist.
- Wholesale pages, Trade Buying, Supplier Alerts and Marketplaces were mapped from page headings only, not every button.
- Live switch values, which shops are on the POS AI chat list, and which Google services are ready were not checked on a server.


## Super Admin, feature switches, layouts and roles

From the code on latest `main` (22 Dec 2026). Nothing was checked on a live server, so **live on/off values may differ from the code defaults**. Route names are in [brackets]. Many pages only show when their server switch is on; that is noted as "Shows when …".


### Super Admin pages

Super Admin is any user whose role is `super_admin`. Signing in sends them to Overview [ra.admin]. Their sidebar (first branch of `full_nav.blade.php`) has the groups Workspace, Wholesale Marketplace, Platform modules, Trade Finance, Customer Service and the pages after it. At the bottom there are three more links: Manage Features, POS versions and Support chats (from `features/nav.blade.php`). Some pages have no sidebar link and are opened from buttons on other pages; the "Other Super Admin pages" section covers those.

#### Overview & Shops [ra.admin]

- Stat tiles: total shops, applications awaiting review, approved shops, branches and active users.
- Find a business: search by shop name or contact email, with a status filter (pending, approved, rejected, suspended).
- Review status: set a shop to pending, approved, rejected or suspended, with an optional review note. The change goes in the audit log [ra.review].
- Edit shop profile: change the business name, contact email and phone [ra.admin.shops.update].
- Create a shop account: shop name, owner name, owner email, phone, a temporary owner password (12+ characters) and the starting status (pending or approved) [ra.admin.shops.create].
- Financial Test Applications: opens a separate review list of test shops kept in an isolated test database. Each has a decision and a note [ra.admin.financial_test].
- Recent platform activity: the latest audit-log entries.
- Shortcut buttons at the top: Master catalogue & gallery, Privacy locks, Commercial settings, Google Drive reports, Accounts and resell, Direct Debit, Image storage, Research, Live support, Browser assist, Shops moving over, Website renewals, Authenticator setup window and Create shop. Each one shows only when its feature is installed or switched on.

#### Catalogue [ra.master.manage]

- Master catalogue & gallery has tabs for each level (device type, brand, model and so on), plus Device Type and Brand filters and a search.
- Add entry: pick the level and parent, then the name and display order. It saves as a draft [ra.master.save].
- Edit entry or image: name, order, image, photo credit and reuse permission, source link.
- Publish: makes an entry visible to shops. Shops then add it from "Shared device catalogue" [ra.master.publish].
- Buttons along the top open Price drafts, Stock preview, Stock drafts and Device details & reference prices (see "Other Super Admin pages").

#### Keep it free [ra.admin.keep-free]

- One platform switch, and the sidebar shows whether it is ON or off. While it is on, nothing Repair Access sells charges anything: subscription collections are skipped, signup needs no card, statements can't be paid, and store products, themes and marketing cost nothing.
- Switch on: one button.
- Switch off: you have to type START CHARGING. Normal prices apply from then on. Shops that signed up while it was on are asked for a card.
- The page also shows what was given free: shops without a card, store products, themes and marketing items. The setting is kept in the `ra_platform_flags` table and every change is logged.

#### Commissions & billing [ra.admin.billing]

- 1. Your Stripe account: mode, publishable key, secret key, webhook secret, and "Let shops pay their statements by card". Save, then Check connection [ra.admin.billing.stripe / .check].
- Soft Access VAT: an "add VAT to new statements" switch, the VAT number and the registration date [ra.admin.billing.vat].
- 2. Fees and commissions: set a rate (percentage and/or fixed £) for all shops or for one shop, with a start time and a reason. New rates are never backdated. Rate history is kept [ra.admin.billing.rules].
- 3. Charges for a month: Show, then "Work out charges and statements". This is safe to press more than once [ra.admin.billing.accrue]. Waive cancels an unpaid charge [ra.admin.billing.waive].
- Statements list.
- Links to Paid offline customers and Shop delivery and trial start.

#### Invites & wallet [ra.admin.wallet]

- Shows when invites or the wallet are on.
- Invite credit per shop: the £ credit an inviting shop gets after the invited shop's first month. Leave it empty for "to be confirmed" [ra.admin.wallet.credit].
- Lists Referrals, and Trade payments taken through Stripe Connect.

#### Company & legal details [ra.admin.company]

- Company legal name, registered address, company number and ICO number.
- Public contact email and phone, shown on the legal pages.
- Sales website address: where the Features, Pricing and Demo links on the sign-up pages go.
- Save details [ra.admin.company.update].

#### Help guides [ra.help.admin]

- Search guides and handover notes.
- Guides list, with edit, approve and restore-version actions. Each guide has a customer guide that staff read in the POS after approval, plus frontend and backend handover notes that only Super Admin can see.
- "Features with no guide yet" list, and a New guide form.
- Shows when help guides are on.

#### Online platform prices [ra.admin.store]

- For each website or app product: name, who it is for, description, setup fee £, yearly fee £, and "On sale". Only products that are on sale appear in shops' POS under Online Platforms [ra.admin.store.update].
- A list of purchases.

#### Customer app listings [ra.admin.customer_app]

- Shops that asked to be listed in the shared customer app.
- Publish, Pause, or Ask for changes. A listing is visible only while it is live.
- Shows when the customer marketplace is on.

#### Shop POS addresses [ra.admin.frontend]

- Add an address: give a shop its POS on its own address (for example pos.theirshop.co.uk). Pick the shop and an optional main branch, add notes, and tick "show customer website on home page".
- For each address:
  - Download package: the small forwarding file for the shop's cPanel.
  - Release for website.
  - Storefront on/off.
  - Preview on/off.
  - Refresh look: pulls in colours and logo again.
  - New key.
  - Add first branch: name, town, postcode, phone.
- The page includes "How to install on a shop's cPanel".

#### Signup auto-setup [ra.admin.hosting]

- Setups list: when a trial shop gives its domain, its POS is queued at pos.<domain>. Through the WHM connection, the page checks that the shop owns the domain before creating the site.
- Domains in the reseller account: add a domain (with a note), "Read domains from the reseller account" [ra.admin.hosting.sync], and Remove.
- Shows when hosting auto-setup is installed.

#### Invited shop pricing [ra.trade-invite-terms.index]

- Traders: tick "Can invite", "Sponsored transfers" and "Shops can switch to direct", and set the core POS monthly price that the trader's invitations offer. A trader can't change that price. A new price applies to new invites only.
- Open invites: Set price on one invite before it is accepted. The owner is asked to accept again.
- Linked shops and category access: tick a category to make it exclusive to one supplier for that shop.
- Shows when trade invites are on.

#### Wholesale Marketplace (Super Admin group)

| Page | What it does |
|---|---|
| Wholesale Applications [ra.wholesale.admin] | Approve or reject supplier applications. A decision note is required. |
| Wholesale Product Reviews [ra.wholesale.catalogue.review] | Approve or reject supplier listings. |
| Quantity Change Audit [ra.wholesale.stock.admin] | Read-only log of stock quantities that suppliers reported. |
| Wholesale Order Oversight [ra.wholesale.orders.admin] | See all wholesale enquiries and orders. |
| Wholesale Availability Risk [ra.wholesale.exposure.admin] | Reported availability against enquiries. |
| Wholesale Launch Readiness [ra.wholesale.launch.admin] | Operations and launch checklist. |
| Fee Estimate Review [ra.wholesale.fees.admin] | Create a fee estimate draft, mark it reviewed (not paid), or void it. |
| Reconciliation Oversight [ra.wholesale.reconcile.admin] | Open a case, record unverified evidence, flag a discrepancy, close the review (not "settled"). |
| Payment Terms Oversight [ra.wholesale.terms.admin] | Read-only view of payment terms. |
| Feedback Moderation [ra.wholesale.reviews.admin] | Record a decision on supplier feedback. |
| Handover / Intake / Inspection / PO Handoff / GRN Readiness Oversight | Read-only views of each step from order to goods received. |
| Wholesale Dispute Oversight [ra.wholesale.disputes.admin] | Record a decision on a dispute. |
| Wholesale Pricing Reviews [ra.wholesale.tiers.review] | Approve or reject volume price tiers. |

There is also an image review page with no sidebar link [ra.wholesale.images.review].

#### Theme Catalogue [ra.admin.theme-catalogue]

- Each theme:
  - "Published in the gallery" switch.
  - Version to show.
  - Run preview check.
  - Section: Standard (included) or Premium (paid).
  - Price £.
  - Save.
- Website licences: grant the included standard design free to a shop that already pays for its website. Needs the shop and a reason.
- Recent theme orders: Refund £.
- Gallery roles: give an account email the Publisher role, or the "Drafts and checks" role used by the CRM agent. Save role or Remove.
- Publication history.
- Shows when themes are on.

#### Shop Verification [ra.admin.verifications]

- Business checks for new shops. Retail shops that pass are approved automatically. Trade applicants, and shops that fail, stay pending for review.
- "Run again" per shop.
- The page notes that no live verification service has been chosen yet.

#### Trade Provider Approvals [ra.trade.admin]

- Filter applications, then "Verify and review this workshop": a decision plus the reason and evidence checked (required). Approving publishes a basic directory card straight away. Freelancers can't apply.

#### Trade Finance

- Payment Ledger [ra.trade.finance.ledger]: read-only invoice records with a status filter.
- Commission Settings [ra.trade.finance.rates]: add a commission % for all providers or one approved provider, with an effective-from time and a reason. Replacing a rate closes the old one. Existing jobs are not recalculated.
- Invoice Previews [ra.trade.finance.preview]: read-only calculation for each trade job.
- Trade Job Oversight [ra.trade.admin.jobs]: inspect every trade job, with a link to the operations report.
- Pages with no sidebar link: invoice drafts [ra.trade.finance.drafts] and invoice issuer settings [ra.trade.finance.issuers].

#### Support centre [ra.support]

- Support tickets. Super Admin sees them across shops.
- Raise a request: subject, priority, message.
- Filter tickets, open a ticket and reply.

#### Customer Complaints [ra.w111.complaints.index] and Complaint Notifications [ra.w116.notifications.index]

- Register a genuine customer complaint: branch, reference, customer name, subject, category, priority and details, plus a tick to confirm it is genuine. The service-level targets are shown: first response within 2 working days, resolution within 5.
- Notifications: in-app case activity only, with "Mark read" and All/Unread tabs.

#### Marketing Studio prices [ra.admin.marketing]

- Design prices: for each AI design type, what it costs Repair Access, what shops pay, and "On sale" [ra.admin.marketing.product].
- Top up a shop's marketing balance [ra.admin.marketing.credit].
- The page shows designs made, amount paid to providers, amount charged to shops, and the margin.
- Marketing plans [ra.admin.marketing.plans]:
  - Each plan: name, service, delivery (AI, Human or AI + Human), monthly price, summary, what's included, order, and "Shown to shops".
  - "Shops asking for a plan" list: Mark subscribed or Cancel. Choosing a plan never charges a shop.
- Page help [ra.admin.page_help] (when on): choose a shop, then ask the owner's yes for a job on its Facebook, Instagram, TikTok or Google profile. Then Take back, or Done with a note of what you changed.
- Shows when marketing is on.

#### Mailbox settings [ra.admin.mailbox-settings]

- Price per mailbox a month, and free trial days, ready for when mailbox charging is switched on.

#### Growth Centre offers [ra.admin.growth]

- For each service: "Available to shops", and which plan types it offers (AI, Human, AI + Human).
- Save new version: monthly price, VAT, a private offer for one shop, effective date, what's included, how often, limits, turnaround, and what needs shop approval. A new price is a new version, and accepted agreements keep the version they signed.
- Agreements list.

#### Website APIs [ra.w128.apis.index]

- Create website API keys: pick an approved shop, a client name and the permissions. Each permission gets its own key, shown once [ra.w128.apis.issue].
- Existing API clients, with a shop filter and Revoke.

#### Bottom of the sidebar

- Manage Features [ra.features.admin]: see "Feature switches".
- POS versions [ra.admin.pos-releases]:
  - Add a version: version, server revision, downtime in minutes, summary, and "What changes (owners see this)". It saves as a draft.
  - Publish: owners then see it on their Update POS page.
  - Withdraw: stops new updates to that version.
  - Shows when POS updates are on.
- Support chats [ra.support_chat.index]: messages that staff send from the chat icon in the POS, with Open/Closed tabs, reply and close. Shows a count of new chats.
- "Marketplace · Upcoming" is shown greyed out.

#### Other Super Admin pages (opened by button or by address)

| Page | Main buttons and settings |
|---|---|
| Commercial settings [ra.admin.commercial] | Every figure in one form, "Save all", and a change log. Groups: Marketplace (commission, pickup deposit, voucher pool, referral credits), Plans (notice period, annual marketing discount, image storage add-on), POS sign-up perks, Direct Debit perks, Website (price, instalments and the free extras for each instalment option), Trade (per-job charge, trader minimum price, white-label fee, commission collection). An empty box means "not decided yet". |
| Privacy locks [ra.admin.privacy_locks] | Shops whose owner locked the POS. Open one, email a code, verify the owner's code by calling back, then Restore. A second staff member approves. |
| Google Drive reports [ra.admin.google-drive] | Connect or Disconnect the Repair Access Google account that holds shops' report sheets. Lists the shops that are connected. |
| Accounts and resell [ra.admin.platform-accounts] | Keys for Repair Access's own provider accounts: Windows signing, Meta/WhatsApp, OpenAI, Anthropic, Google Play, Apple, ImageKit, Google sign-in, Expo, Twilio, email sending, video and image AI, IMEI checks, address lookup, courier labels. Save or Remove keys for each. Resell to shops needs a tick confirming "I have the provider's written OK to resell". Also shows usage this month and who connects what. |
| Direct Debit [ra.admin.direct-debit] | Read-only: mandates, trade commission owed, collections. |
| Image storage [ra.admin.image-storage] | ImageKit keys (public, private, URL endpoint), the add-on, and usage per shop. |
| Research [ra.admin.research] | Connect Facebook, save Meta and TikTok app keys, and search the Meta Ad Library, Instagram hashtags or accounts, or the TikTok ad library. Official tools only. Results are not stored. |
| Live support [ra.admin.live_support] | Enter the shop's 8-digit code to view their POS page (view only). Open sessions, recent sessions, End. Five wrong codes pause joining for 10 minutes. |
| Browser assist [ra.admin.browser_assist] | "Get a code" for a customer's Chrome extension, with a reason and who helps (me or the Repair Agent AI). Settings: let shop owners and managers start sessions; let the AI run sessions; internal Ollama browser (on hold). |
| Shops moving over [ra.admin.moves] | Who is switching from another POS, and what didn't come across. |
| Website renewals [ra.admin.website_renewals] | Record a renewal for a shop, and see the history. After a failed renewal and the grace days, the public site shows "Temporarily unavailable". |
| Authenticator setup window [ra.admin.mfa_windows] | "Allow setup later" lets a new owner or manager set up their authenticator later, within a fixed number of days. "End now" ends that window. |
| Paid offline customers [ra.admin.billing.offline] | List a customer before signup (main domain + owner email + note) so their signup skips the card step. "Turn on Paid offline" for an existing shop. A shop with Paid offline on is never charged automatically. |
| Shop delivery and trial start [ra.admin.billing.delivery] | For each shop: "Delivered on" date with "Mark delivered" (day 1 of the free trial) and "Hold until delivered". Nothing is charged until a delivery date is set. |
| eNom domains [ra.admin.enom] | Environment, reseller ID and API token, Save, Verify connection. Then tick to authorise real registrations, or turn them off. Domain orders list. No sidebar link. |
| AI Agents [ra.admin.ai-agents] | Catalogue pricing research agent: name and approved research websites. Prepare a task (find a model, price type, service) and "Download Paperclip task". No sidebar link. |
| Staff helper job status [ra.admin.ai-staff] | Save a token fingerprint, then switch on the read-only job lookup that the VPS staff helper uses for one shop. No sidebar link. |
| Email designs [ra.admin.email-designs] | Which customer email designs shops have picked, with block/unblock for each design. No sidebar link. |
| SMS bundles and credits [ra.admin.sms] | Add bundles that shops can buy (name, texts, price, active), switch each on or off, and add credits to a shop. No sidebar link. |
| Price drafts [ra.price-drafts] | Agent or test drafts of repair, sale and buyback prices. Open one, pick a shop, check old → new, Apply. |
| Stock drafts [ra.stock-drafts] | Upload a count file (CSV, XLS or XLSX) as a draft. Pick the shop and branches, check current → new, Apply. Each draft has a receipt CSV. |
| Stock preview [ra.admin.stock-preview] | Pick a shop to see stock for each branch, then check a stock file. Changes nothing. |
| Device details & reference prices [ra.reference-prices] | Add price sources, with how their licence allows this use and the uses allowed. Approve sources. Reference rows help shops set buyback and selling prices. |
| Manage Features (admin) | See the next section. |


### Feature switches

#### How they work

- Each shop is on a **feature plan**. A new shop gets plan 1, "Existing access". Super Admin decides which switches each plan includes, and which plan each shop is on (Manage Features [ra.features.admin]).
- If a switch is in the shop's plan, the **shop owner** turns it on or off in Manage Features (or Plugins) [ra.features.shop]. Only the owner can do this, and only when the shop is approved.
- A switch is "working" only if (in the plan) AND (owner has it on) AND (every switch it depends on is working). A child that is paused because its parent is off keeps its own setting and comes back when the parent comes back on.
- When a switch is off, its menu items are hidden **and** its pages refuse direct links. This is done by the retail feature gate, using the path list in `RaRetailFeatureMap`. Saved records are always kept.
- Exceptions: Returns, VAT controls and Till stay available when Checkout is off, so past sales can still be refunded and the day closed. Trade and Corporate "wind down": existing jobs keep running.
- "Default" in the table below means: if the switch is in plan 1, is it on or off until the owner changes it?

| Switch | What it controls in the POS | Default | Who changes it |
|---|---|---|---|
| Retail repairs | Repair tickets, booking, repair board, technician screens (/pos/repairs, repair board, technician pages) | On | Owner (in plan 1) |
| Postal repair packaging | Recording box or envelope requests and posting them. Needs Repairs | On | Owner (plan 1) |
| Repair pickup codes | A collection code plus the named collector at pickup. Needs Repairs | Off | Owner (plan 1) |
| Device diagnostics import | Import a diagnostics report and match it to a repair by IMEI or serial. Needs Repairs | Off | Owner (plan 1) |
| Signatures on a customer display | A paired tablet where the customer signs a repair quote. Needs Repairs | Off | Owner (plan 1) |
| Trade repair services | Trade Repairs menu (trade jobs marketplace). Winds down when off | On | Owner (plan 1) |
| Corporate repairs | Corporate Repairs menu (accounts, contracts, batches). Winds down when off | On | Owner (plan 1) |
| Device Out / checkout | Checkout, sales, invoices, price lists. Parent of most sales switches | On | Owner (plan 1) |
| Parts sales | Selling parts at the counter and in bulk sales, and bulk-adding parts stock. Needs Checkout | On | Owner (plan 1). The "What you mainly sell" preset sets it |
| Accessories sales | Same, for accessories. Needs Checkout | On | Owner (plan 1). Preset |
| Device sales | Same, for IMEI or serial devices. Needs Checkout | On | Owner (plan 1). Preset |
| Sell accessories shortcut | The dedicated accessories checkout button. Needs Checkout | On | Owner (plan 1) |
| Device In / customer buyback | Buying devices from customers (buyback, buy intakes) | On | Owner (plan 1) |
| Returns and refunds | Returns, refunds, credit notes, exchanges. Stays on when Checkout is off | On | Owner (plan 1) |
| Till and financial reports | Cash sessions, closing, Z reports, finance and reports pages. Stays on when Checkout is off | On | Owner (plan 1) |
| VAT controls | Tax settings, branch tax, VAT review. Turning it off asks for confirmation first, and only hides the screens; tax still applies | On | Owner (plan 1) |
| Gift cards | Selling, reloading and taking gift cards at the till. Needs Checkout | Off | Owner (plan 1) |
| Loyalty points | Earning and spending points on till sales. Needs Checkout and Customers | Off | Owner (plan 1) |
| Trade credit | Selling on account with terms, limits and statements. Needs Checkout and Customers | Off | Owner (plan 1) |
| Staff sales commissions | A % of sales for staff, with reports per pay period. Needs Checkout | Off | Owner (plan 1) |
| Stock and inventory | Inventory, counts, transfers, adjustments, stock reports | On | Owner (plan 1) |
| Damaged and expired stock | Damaged-stock list against suppliers. Needs Stock | Off (switched on for one pilot shop) | Owner (all plans) |
| Stock requests | Branches ask the main branch for stock, with in-transit tracking. Needs Stock | Off | Owner (plan 1) |
| Warehouse branches | Mark a branch as a warehouse. Needs Stock requests | Off | Owner (plan 1) |
| Requests between branches | Any branch can request from any other. Needs Stock requests | Off | Owner (plan 1) |
| Suppliers and purchase orders | Purchase orders, goods received, supplier returns | On | Owner (plan 1) |
| Catalogue management | Categories, models, repair services (Stock → Catalogue management) | On | Owner (plan 1) |
| Shared device catalogue | Browse Super Admin's published models and add them to the shop. Needs Catalogue | On | Owner (plan 1) |
| Device buying & selling prices | Buyback offers and selling prices, using reference prices. Needs Catalogue | Off | Owner (plan 1) |
| Hardware integrations | Counter scanner, printer and hardware settings | On | Owner (plan 1) |
| Accounting export (Xero / QuickBooks) | Daily sales summaries sent to the shop's accounting software. Needs Checkout | Off | **Not in any plan yet.** Super Admin must add it to a plan first |
| Website management | Website Management hub, content, domains | On | Owner (plan 1) |
| Website order alerts | Staff alerts for unread collection orders from Buy and Accessories. Needs Website | Off (not in plan 1) | Super Admin adds it to a plan, then the owner |
| Website customer confirmations | Emails to customers after website orders, trade-ins and bookings. Needs Website | On | Owner (all plans) |
| Buy homepage selections | Picking the two homepage product collections. Needs Website | On | Owner (plan 1) |
| Retail customer app (pilot) | The customer app for one pilot shop | Not in plan 1 | Super Admin adds it to a plan, then the owner |
| Catalogue API access | A connected website or app reads the shop's catalogue with its key. Keys are issued in Website APIs | On | Owner (plan 1) |
| Royal Mail Click & Drop | Connecting a Royal Mail account and its postal services | On | Owner (plan 1) |
| Wholesale marketplace | The shop's Wholesale Marketplace menu (supplier and buyer pages) | On | Owner (plan 1) |
| Business Growth Centre | Business Growth Centre menu item (owner only) | Not in plan 1 | Super Admin adds it to a plan, then the owner |
| Customer directory | Customers and customer devices | On | Owner (plan 1) |
| Retail support | Shop support and customer support inboxes | On | Owner (plan 1) |
| Sound alerts | Sounds for new orders, bookings, requests, complaints and trade jobs | Off | Owner (plan 1) |

#### Other switches Super Admin sets for a shop (not on the Manage Features list)

| Switch | Where | Effect |
|---|---|---|
| Shop status | Overview → Review status | Only approved shops can use the POS. Suspended or rejected shops can't. |
| Feature plan | Manage Features (admin) → Shop assignments | Decides which of the switches above the owner may turn on. |
| Paid offline | Paid offline customers | The shop is never charged automatically, and its signup skips the card step. |
| Delivered on / Hold | Shop delivery and trial start | The free trial starts on the delivery date. No charges until then. |
| Website licence | Theme Catalogue → Website licences | Gives the shop the included standard design at no charge. |
| Trader invite rights | Invited shop pricing | Whether a trader may invite shops, and at what price. Sponsored transfers. Switching an invited shop to direct. |
| Category exclusivity | Invited shop pricing → Linked shops | Hides other suppliers' products in that category from the shop. |
| Customer app listing | Customer app listings | Publish or pause the shop in the shared customer app. |
| Own POS address | Shop POS addresses | Storefront on/off and preview on/off for each address. |
| Marketing balance / SMS credits | Marketing Studio / SMS bundles | Credit the shop's balance. |
| Authenticator window | Authenticator setup window | Lets one account postpone authenticator setup. |
| Privacy lock restore | Privacy locks | Unlocks a POS that the owner locked. |
| Resold services | Accounts and resell | Which provider services shops may switch on at Repair Access services [ra.services]. |

#### Platform-wide switches (server settings, not per shop)
These are set on the server, not on a page. The defaults below are from the code; the live server may differ. Most are **off by default** and hide their menu items and pages (often answering 404) while off.

- **Keep it free**: database flag, default off. Super Admin page.
- **Starter menus (short sidebar)**: default off. Edit menu default on. **Plugins page** default on. Auto-assign default on.
- **POS layout themes**: default on. Simple checkout default on.
- **On by default**: price grids, website setup steps.
- **Off by default**:
  - Sales and stock: accessories theme website, till discounts, stocktake, stock drafts, price drafts, reference prices, refurb.
  - Payments and billing: Stripe Terminal, Dojo, PayPal, Klarna (pay later), Direct Debit, trade credit, trade invites, trade tracking, trade website.
  - Customer comms and marketing: Business email, customer notifications, newsletter, marketing, page help, live chat, live support, support chat, WhatsApp, Aircall, Mailchimp, Klaviyo.
  - Website, themes and hosting: themes, website home, SEO pages, eNom, hosting auto-setup.
  - Signup and onboarding: trial signup, shop verification, shop move ("Move from another POS"), switch import, migration.
  - Google connections: Google Connect, Calendar, Drive, Insights.
  - Accounting: Xero, QuickBooks, Sage.
  - Shipping and delivery: delivery methods hub, Parcel2Go, ShipStation.
  - Devices and apps: desktop tills (offline till PIN), print agent, camera scan, repair photos, mobile admin app API, mobile staff app API.
  - Platform tools: image storage, help guides, browser assist, research, platform accounts, POS updates, portal separation, notification panel, appearance.
  - Pilots: SPT dashboard (only for the shop IDs listed in its config).


### Manage Features (shop owner)

- **Who**: the owner of an approved shop only. Managers and staff can't see it. During a support-access session, the Plugins version is hidden.
- **Two versions**:
  - *Plugins* [ra.features.shop, when the Plugins page is on]:
    - One searchable page: feature cards with "More about…" and Connect buttons for outside accounts (Royal Mail, accounting, API key).
    - Settings links for each feature.
    - "Set up for what you sell" preset.
    - "Menu buttons you switched off" with Show in menu.
    - Sidebar size (short starter menu or the full menu).
    - "Change POS layout".
    - "Open POS AI chat" (only for enrolled shops).
  - *Manage Features* (classic):
    - Same switches in groups: Repairs, Sales & Stock, Storefront, Delivery, Marketplace, Customer Services.
    - Search and a group filter.
    - Integrations directory (on/soon/hold).
    - Optional services, read-only: collection, on-site, postal and courier (set in Website settings → Services & charges).
- **"What you mainly sell" preset** [ra.features.trade_preset]: "Parts and accessories first" (parts and accessories on, devices off) or "Devices and accessories first" (devices and accessories on, parts off). Each switch can still be changed afterwards.
- **Saving a switch** [ra.features.preference] tells the owner which other features paused or came back because of it. Turning VAT off shows a confirmation page first.
- **Super Admin side** [ra.features.admin]: create or rename plans and tick the features each includes [ra.features.plan], and assign each shop a plan [ra.features.assign]. Owners' own choices are kept when a plan changes.
- **Edit menu**: on the starter sidebar the owner can reorder buttons and switch them off. Hidden buttons show under "Menu buttons you switched off".


### POS layouts

- **Page**: POS layout [ra.layouts], from Plugins → "Change POS layout". Owner only. Needs the layout themes switch, starter menus, the menu editor and the Plugins page.
- **What a layout changes**:
  - Menu button order, plus extra buttons such as Book Repair, Repair board, Customers, Returns, Sales & invoices, Purchase Orders and Reports.
  - Where things sit: menu (side, top, bottom or a home page of big buttons), start page, products (tiles, list or search), categories, search box, number pad, sale buttons, repair list (table, cards or board), repair filters, summary side, basket side, pay step.
  - It can **switch on** the features it uses (only ones in the plan), and the owner can untick them first.
- **What it never changes**: it never switches a feature off, and never touches stock, prices or sales. Each layout remembers the shop's own menu changes, so switching back restores them. Every change is logged ("layout.changed").
- **Layouts in the code (37 including the default)**:
  - Default: **Simple** (most shops, short menu).
  - First three: **Till Express** (checkout first, big buttons), **Repair Station** (booking and repair board first, basket left), **Chequer** (small shops and stalls, bottom menu, Keep for later beside Pay).
  - Counter-sales layouts: Tot Up, High Street Till, Long Counter, Tillslip, Hayfield, Loyal Till, Ramble, Brass Till, Kitbox, Suite Till, Corner Shelf, Dawn Till, Jubilee Till, Classic Web Till.
  - Repair-shop layouts: Canvas Apron, Job Order, Bright Cell, Brass Hook, Handset Shop, Mobile Counter, Peg Rail, Smooth Handset, Night Counter, Fix Ledger, Button Tin, Fix Current, Fix Diary, Side Shelf, Tin Drawer, Fix Plaza, Pencil Shelf, Long Shelf, Bit Stage.
  - The config notes that the names were chosen by the owner and that the trademark check is still to do.
- **Starter menus** (separate from layouts):
  - Retail shops get Overview, Checkout, Repairs, Stock, Website Management, Marketing and Settings.
  - Trade shops get Overview, Trade Orders, Stock, Website Management, Marketing and Settings.
  - The owner's last button is Plugins. The owner can choose the full menu instead.


### Roles and access

| Role | Who | What they see |
|---|---|---|
| super_admin | Repair Access / Soft Access staff | All /admin pages; all shops. No shop menu. |
| owner | One per shop. Created by signup or by Super Admin | Everything in their shop: Staff, Billing, Website Management, Manage Features or Plugins, layouts, Wholesale, Trade, Discounts, Integrations, card terminals and so on. |
| manager | Created by the owner | Most of the shop. Can't open Staff, Wholesale, Trade, counter settings, permanent branch delete or owner finance. |
| cashier | Created by the owner | Overview, Checkout, Repairs (incl. fast booking, quotes, board, notifications), Customers, Products, Hardware, Customer Services, Stock requests, Damaged stock. |
| technician | Created by the owner | Like staff: repairs, repair requests, repair board, customers, customer services, stock requests, damaged stock. Sees the Repairs menu when Retail repairs is on. |
| staff | Older or general role | Same list as technician. The owner's staff page creates only manager, cashier or technician. |

- **Staff & Access** [Staff management page]: the owner adds an employee (name, email, role, branches, initial password of 12+ characters). They can also edit role, branches and password, archive, restore or permanently delete. Owners can't be edited there. Every change goes in the audit log.
- **Branch access**: each employee is tied to the branches ticked for them, and branch limits apply on top of role limits.
- **Customer Service access** [ra.w118.access.index, "staff module access"]:
  - The owner ticks Complaints, Notifications and Support for each manager or cashier.
  - By default, managers keep access and cashiers have none until it is granted.
  - Cashiers with complaint access can only take in and reply. They can't assign, resolve, escalate or reopen.
  - Direct links are blocked on the server too.
- **How hiding works**: the sidebar hides links by role (`RaRoleSidebarFilter`) and by feature switch, and the pages themselves also check role. `/admin` pages are only for Super Admin.
- **Two-step sign-in (authenticator)**:
  - Required for super_admin, owner and manager (on by default).
  - New admins enrol at their first login, existing admins at their next login. 8 recovery codes.
  - Super Admin can give a new owner or manager a fixed window to set it up later (Authenticator setup window).
  - "Keep me signed in" and "Trust this device" are off by default.
- **Till PIN** [ra.till_pin.edit]:
  - Account → Till PIN, for owner, manager and cashier.
  - A 6-digit PIN for signing in on desktop tills while offline. Setting it needs the person's password.
  - The offline window is 4, 12 or 24 hours (12 by default).
  - Only works when desktop tills are on (off by default).
- **Support access**:
  - Owners and managers approve or revoke time-limited access (7 days at most) for Repair Access support staff [ra.support_access].
  - Live support (code, view only) and Browser assist need the customer's own code or consent.
- **Privacy lock**: the owner can lock the POS. Only Super Admin can restore it, after a call-back code check and approval by a second staff member.


#### Gaps and notes

- Live values of the server switches and of each shop's plan could not be read (no live access), so "Default" means the code default.
- eNom, AI Agents, Staff helper, Email designs and SMS bundles have **no sidebar or button link** in Super Admin. They can only be opened by typing their address.
- Accounting export, Website order alerts, Business Growth Centre and the Retail customer app are **not included in plan 1**. Until Super Admin adds them to a plan, owners can't switch them on.


## Soft Access CRM, mobile apps and how everything connects

Read from the code on GitHub main (22 Dec 2026). Read-only: nothing was run against any server.
"Switch" means the server setting or permission that turns the item on or off. Settings named here are names only, never values.

**Important:** the web CRM's own code is **not** in this repository. What is listed below for the web CRM comes from (a) the two add-ons that are installed into it, (b) the CRM phone app, which mirrors many web pages and links to others, (c) the POS code that talks to the CRM, and (d) the docs. Each CRM item says how we know about it.


### Soft Access CRM

The CRM is Soft Access's own office system (the agency side). Its "clients" are the phone shops you look after. Staff use it for tasks, support tickets, leads, renewals and planning their day. Shops never sign in to the CRM; they see their part of it inside the POS ("My Business Services").

Key: **[app]** = the phone app has its own screen for it, so the web page and its rules are known from code. **[link]** = only known because the phone app links to the web page. **[POS]** = known from the POS side. **[docs]** = only known from docs. **[add-on]** = the code is in this repo.

#### Menus and screens known from code

- **Sign-in with two-step code** — email, password, then authenticator code; staff must set up two-step on the web CRM first (all staff; web CRM; phone app refuses anyone without it) [app]
- **My tasks** — a person's own work tasks: Start, Pause, Blocked (with reason), Finish (with "what you did" note and, for some tasks, a published link as proof) (all staff; web CRM "work" pages) [app]
- **Tasks to review** — tasks waiting for sign-off: Approve or Return (with a note) (the task's reviewer, or anyone with team workload permission) [app]
- **Done tasks** — your tasks finished in the last 14 days (all staff) [app]
- **Follow-ups / callbacks** — leads with a callback date that are not won or lost; phone number shown only if the lead allows calls and is not on do-not-call (lead owner) [app]
- **Support tickets** — tickets raised by shops or office staff, each with reference (T-123), subject, status, priority, client, assignee and a reply-by time; views: Assigned to me, All open, Unassigned, Closed (last 30 days) (all staff can read what they are allowed to see) [app]
- **Ticket conversation** — reply as "Update to shop" (the shop sees it) or "Internal note" (staff only; needs internal-notes permission); move the ticket to its next status (assignee or support staff) [app]
- **Assign ticket** — pick an active staff member (needs ticket-assign permission) [app]
- **New ticket** — choose client, category, priority, subject and details; a double tap never makes two tickets (all staff) [app]
- **Clients** — search shops by legal or trading name; client page shows status, open tickets, open tasks and the latest 30 activity entries (staff who can see that client) [app]
- **Add note / schedule follow-up on a client** — internal note, optionally with a follow-up date (today or later) (staff who can see the client) [app]
- **My day (day planner)** — today's planned time blocks; for a work block that has started: Done, More time (5–240 minutes) or Blocked, with a note and an optional link (each staff member, own plan only) [app]
- **Leads** — Mine, Callbacks, All I can see; search by company or contact; read-only on the phone; adding, importing and logging calls are web-only (staff with lead permissions) [app + link]
- **Renewals** — client services renewing in the next 30/60/90 days (active or paused services) [app]
- **Sound alerts** — banner/sound alerts for new ticket messages, ticket or task assigned, task reminders and day-plan check-ins; per-alert On/Off/Default and Mute all; "Sound settings" is a personal page and "Admin › Sound alerts" is the company switch (each staff member; admin switches it on) [app]
- **Free chat / CRM assistant** (`/chat`) — finds records and drafts actions; the Ask AI menu item is placed next to it (staff; only shown when switched on) [link + add-on]
- **Onboarding** (`/onboarding`) — new client set-up checklists [link]
- **Deliverables** (`/delivery`) — files and versions for clients to approve (the shop approves them in the POS) [link + POS]
- **Ads, SEO and social** (`/growth`) — monthly results and ad-spend requests [link]
- **Add or import leads** (`/leads`) — new leads, imports, call logging (lead permissions) [link]
- **Releases** (`/releases`) — product changes, QA and approval (release/backlog permissions) [link]
- **Reports** (`/reports`) — reports and exports (reports permission) [link]
- **Daily tips** (`/tips`) — tips sent to shops; shops read them in the POS "Daily Marketing Tips" page (tips permission) [link + POS]
- **Users / admin** — user accounts and roles; "Ask AI settings" sits under it (admin users permission) [add-on]
- **Finance, payroll, people and leave, admin** — web only; the phone app deliberately leaves them out [app note]
- **CRM Accounts** — invoices, payments, month close (only finance-authorise can close a month), currencies kept separate [docs: decisions register]
- **Payroll module** — gross estimates from approved attendance, HR prepares, a different person approves; live payroll off [docs]
- **Marketing retention task** — a shop giving 30 days' notice creates one CRM retention task [docs]
- **Support access request** — from a CRM case, a named staff member asks a shop for POS access (see Connections) [POS]
- **Shop invoices from Soft Access** — CRM holds the invoices the POS shows to shop owners [POS]

#### Not visible here
The web CRM's dashboard, menu layout, page designs, finance/payroll/HR screens, settings pages, client edit forms, the separate **CRM HR pilot**, and the CRM side of the shop portal (`/api/v1/portal/*`) are not in this repo. Their existence is known only from the references above; their buttons and settings are not.

#### Staff permissions seen in code
team workload (review anyone's work), tickets internal (internal notes), tickets work (update any ticket), tickets assign, leads create/work/view-all, reports view, tips manage, releases work/QA/approve, product backlog, admin users.


### CRM add-ons

Both are installed into the live CRM by the release tool and add their own files plus one line to existing CRM files. Neither touches the HR pilot.

#### Ask AI (`crm/ask-ai/`)

- **Ask AI page** (`/ask-ai`) — office staff chat with the AI on our own VPS; each person sees only their own chats; "Your chats" list; Delete this chat (all office staff; menu item "Ask AI"; switch: tick box in Ask AI settings)
- **Daily limit** — 60 questions per person per day; an answer gives up after 15 minutes if the VPS does not reply
- **Ask AI settings** (`/admin/ask-ai`) — "Show Ask AI to office staff" tick box, "What the AI should know" notes, token fingerprint box (admin users permission)
- **What the AI can see** — only the chat and the admin's notes; it cannot see CRM records or change anything
- **VPS worker** — a small program on the VPS fetches waiting questions from the CRM, asks the local model (DeepSeek small model by default) and posts the answer back; the VPS only calls out, no port is opened
- Release / undo: release tool actions `crmaskaicheck` (read-only) and `crmaskai` (backs up first, undoes itself on failure)

#### CRM staff phone app server part (`crm/mobile-staff/`)

- **Staff API** (`/api/v1/staff/*` on the CRM) — everything the CRM phone app uses: sign-in, tasks, follow-ups, tickets, clients, new ticket, assign, My day, leads, renewals, Ask AI, alerts (switch: `CRM_MOBILE_API_ENABLED`; off = every address answers "not found")
- **Phone sessions** — 30 days, stored as a scrambled token; sign out removes it
- **Same rules as the web** — uses the CRM's own task, ticket, client-activity and day-planner logic and its visibility checks; every phone action is written to the audit log
- **Not included** — finance, payroll, HR, admin
- Release / undo: `crmmobilecheck` (read-only), `crmmobile` (backs up code and database, undoes itself on failure)


### Mobile apps

All five are React Native (Expo) apps, one code base for Android and iPhone. Test builds are made on GitHub (Actions › App builds); nothing is sent to the app stores from here.

#### Repair Access Staff — `mobile/staff` (Android/iPhone id `uk.co.repairaccess.staff`)
Who: shop owners, managers, cashiers and technicians. One shop per account.
Talks to: the shop's POS, `/api/v1/staff/*` (routes `ra_mobile_staff.php`). Master switch `RA_MOBILE_STAFF_API_ENABLED` (off by default).

- **Sign in** — POS address (or "Use a different POS address"), email, password, then authenticator code; two-step is required for every role on the phone (all)
- **Where are you working?** — choose from your assigned branches only (all)
- **Header** — shop name, branch, your name, your role
- **Home tab** — Sales today (money only for owners/managers, hidden until tapped), Ready to collect, Waiting for parts, Low stock lines; "Help with your pages" card for the owner (switch for card: `RA_PAGE_HELP`)
- **Repairs tab** — search; filters Active, In the workshop, Ready, All; technicians see only their own jobs (shown when the shop has the repairs module on)
- **Repair detail** — history; Change status with optional note (same rules and audit as the web POS); collection stays at the counter
- **Sell tab** — find item, basket, "Cash handed over", Take cash; offline cash sales wait on the phone and send later (refused after 72 hours); list of sales waiting with Send now / Remove (owners, managers, cashiers; switch: `RA_MOBILE_OFFLINE_SALES`)
- **Take card** — Tap to Pay on this phone or Bluetooth card reader (Stripe M2, WisePad 3), on the shop's own Stripe account; the server confirms payment before the sale is recorded (switches: `RA_MOBILE_CARD_PAYMENTS` and `RA_STRIPE_TERMINAL`, both off; needs Apple Tap to Pay approval)
- **Stock tab** — search by name, SKU or barcode, or Scan barcode; branch quantity; cost only for owners/managers (all)
- **Take photo** on an item — goes to the shop's image storage (owners/managers; needs image storage set up)
- **Print label** — barcode label to a Zebra (ZPL) or TSC/Xprinter (TSPL) printer (switch: `RA_MOBILE_PRINTING`)
- **Damaged stock** — Log damaged (from customer or own stock, problem, IMEI/serial or quantity, supplier, receipt number, note) and Damaged stock list by supplier (shop feature "damaged stock")
- **Help with your pages** — owner answers our team's requests to work on the shop's Facebook, Instagram, TikTok or Google profile: Yes, Always allow (routine jobs), No; "Your pages" list with Ask me every time / Always allow; "What we've done" (shop owner only; switch: `RA_PAGE_HELP`, off)
- **Account tab** — your details and POS address, Branch switch, Signed-in phones with Sign out for each, Sign out of this phone
- **Printers** (inside Account) — Find Bluetooth printers, Use for receipts / Use for labels, paper width 58/80 mm, label language ZPL/TSPL, "Open the cash drawer after cash sales" switch, Test receipt, Open drawer (switch: `RA_MOBILE_PRINTING`)
- **Push notifications** — new repairs, low stock and trade orders to owners/managers (switch: `RA_MOBILE_PUSH`; needs the Expo project id saved in Super Admin › Accounts › Expo)
- **Phone sign-in limits** — sign in again after 14 days unused, and always after 60 days
- **POS web page "Phones"** (`/account/phones`) — see and sign out your phones from the web POS

#### RA Super Admin — `mobile/admin` (id `uk.co.repairaccess.superadmin`)
Who: Super Admins only; shop accounts are refused. Read-only.
Talks to: POS `/api/v1/admin-app/*` (routes `ra_mobile_admin.php`). Switch `RA_MOBILE_ADMIN_API_ENABLED` (off).

- **Sign in** — POS address, email, password, authenticator code (or recovery code)
- **Shops** — search; filter tiles All / Approved / Pending / Suspended with counts; each shop shows mode, branches and staff count; Sign out
- **Shop detail** — status, mode, plan, branches, staff accounts, modules on (x of y), joined date, last reviewed, list of modules
- **Cannot** — change shops, permissions or payments, or sign in as a shop (all changes stay on the Super Admin website)

#### Soft Access CRM — `mobile/crm-staff` (id `uk.co.softaccess.crm.staff`)
Who: Soft Access office staff. Talks to: the CRM `/api/v1/staff/*` (CRM add-on above), never to the POS. Switch `CRM_MOBILE_API_ENABLED`. Session kept in the phone's secure storage.

- **Sign in** — CRM address, email, password, then two-step code; Back
- **Alert banner** — while the app is open it checks every 30 seconds and shows the newest alert (tap to go to Tickets, Tasks or My day; buzz unless muted); never replays old alerts
- **Home tab** — tiles: My open tasks (with overdue count), Waiting for my review, Follow-ups due today, My open tickets
- **My day tab** — previous/next day arrows, plan times, blocks with Open task; check-in Done / More time / Blocked with note and optional link
- **Tasks tab** — Mine, To review, Done (14 days); task detail with Start, Pause, Blocked…, Finish…, Approve, Return… (buttons appear only when allowed)
- **Tickets tab** — Assigned to me, All open, Unassigned, Closed; "+ New ticket"; detail with conversation, Reply (Update to shop / Internal note), Move to (next statuses), Choose who (assign)
- **Clients tab** — search; client page with "+ New ticket for this client", open tickets, open tasks, activity, Internal note with follow-up No / Tomorrow / In a week / own date
- **More tab** — Leads, Follow-ups (with Call button), Renewals (30/60/90 days), Ask AI, Alerts, Account
- **Leads** — Mine / Callbacks / All I can see; lead detail with Call and "Log the call on the website"; "Add or import leads on the website"
- **Ask AI** — chat list, + New chat, send question, shows questions left today; hidden message if Ask AI is off or the VPS is not connected
- **Alerts** — Mute all switch; per alert On / Off / Default; same settings as the website's Sound settings (shown only if an admin switched sound alerts on)
- **Account** — your details and roles; Sign out
- **"On the CRM website" links** — Onboarding, Deliverables, Ads SEO and social, CRM assistant, and (by permission) Add or import leads, Releases, Reports, Daily tips; they open in the phone's browser
- **Not in the app** — finance, payroll, people and leave, admin

#### Repair Access customer app — `mobile/customer`
Two builds from one code base:

- **Repair Access Market** (id `uk.co.repairaccess.market`) — shared app listing every shop in the marketplace
- **Shop-branded app** (pilot "Northside Repairs", a sample shop) — locked to one shop, never shows other shops

Who: the public (shop customers). Talks to: POS `/api/v1/market/*` (routes `ra_customer_market.php`). Switch `RA_CUSTOMER_MARKET_ENABLED` (off). Server address set at build time; test builds may ask for a "Test server".

- **Tabs (shared app)** — Shops, Search, Basket, Account
- **Tabs (branded app)** — Shop, Repairs, Basket, Account
- **Find a shop** — list of local repair shops (shared app)
- **Search every shop** — search items across shops (shared app)
- **Shop page** — shop details, items with Add (only if in stock), repairs by model
- **Basket** — − / + (max 5 each), Continue to collection; one shop per basket ("Keep basket" or "Start new basket")
- **Collect in store** — name, phone, collection branch (shows stock), accept terms, Place order (no online payment)
- **Book a repair** — choose repair, branch, drop-off time, notes, Request repair (price "from")
- **Receipt** — reference and See my orders
- **Account** — sign in with emailed code (one account for every shop, each shop sees only its own orders), My orders, Sign out
- **Shop QR code / link** (`/s/{shop}`) — opens the shop in the app or a web page
- **POS page "Customer app"** (`/pos/customer-app`) — shop sets name shown, link name, main branch, chooses items to show, preview, Send for approval, gets QR code and link (shop owner)
- **Super Admin "Customer app listings"** — Publish, Pause, Ask for changes (Super Admin)

Also in the POS (not used by any app in this repo): an older single-shop customer API `/api/v1/retail/*` (routes `retail-mobile.php`) with catalogue, requests, emailed-code account, order history and customer support tickets; switch: shop feature "retail customer app".

#### SPT — `mobile/spt-trade` (id `com.spt.app`, replaces SPT Manchester's current app)
Who: SPT Manchester's trade customers. Talks to: **SPT's own server only** (same addresses as sptmanchester.co.uk); it does **not** talk to Repair Access.

- **Tabs** — Home, Orders, Basket, More
- **Home / browse** — Displays, Parts, Accessories (empty sections hidden) › brand › model › parts; search jumps to a model; keeps a saved copy for speed
- **Product** — pictures, price (shown to everyone), stock, quantity, Add to basket / Sign in to order
- **Basket** — price and stock checked again before paying, changes shown; Go to checkout / Sign in to check out
- **Checkout** — delivery address and type, Pay by card (Stripe's own card screen; SPT's server sets the amount); only store builds can take payments
- **Orders** — your past orders (signed in)
- **Sign in / create account** — email and password, emailed code on a new phone, Forgot your password, verify email, Send the code again
- **More** — business name, email, price list; Contact SPT; Privacy policy; Delete my account (sends a request); Sign out
- **Price alerts** — price changes, new products, adverts pushed by SPT's server (built, off until the Expo project, Firebase and Apple push key are set)
- Related POS page: SPT "App dashboard" / "Old dashboard" in the POS for SPT's own shop (switches `RA_SPT_DASHBOARD_ENABLED`, `RA_SPT_WRITES_ENABLED`, both off)


### Connections

#### CRM ⇄ POS: "My Business Services" portal

- **How it signs in** — no second login: when a shop owner or manager opens the page, the POS makes a fresh one-use pass (valid 2 minutes) signed with a shared secret, carrying the shop id, user id, name, role and the branches they may see (owners: all branches) (switch: CRM address, installation id and secret in the POS settings; blank = page hidden, till unaffected)
- **Shop ↔ client link** — the CRM matches the POS shop id to a CRM client; if not linked the page says "This shop is not linked to a Soft Access account yet"
- **What the shop sees** (`/pos/business-services`, menu "My Business Services", owners and managers) — Your services, Work for you to check, Ask Soft Access for something (category, branch, summary, details, Send request), Your requests, Results (monthly figures), Soft Access invoices (owners with all branches only)
- **Request categories** — Website/storefront change, Website problem, POS help, App, Social media & marketing, SEO, Google Ads, Marketplace/integration, Billing question, Something else
- **Requests become CRM tickets** — the shop's request creates a ticket (T-123); the shop can open it and reply; CRM staff's "Update to shop" replies show there; internal notes do not
- **Approvals** — deliverables uploaded in the CRM show as "Work for you to check"; the shop picks Approve or Request changes (comment required); a newer version blocks an old decision
- **If the CRM is down** — reads show the last saved copy (up to a day old); sending says nothing was sent; access refusals are never served from the saved copy
- **Hub cards** — "Website & Marketing Services", "Raise a Ticket", "My Tickets" and "My Business Services" cards point to this page when the portal is set up, otherwise to the POS's own support page
- **Daily Marketing Tips** (`/pos/daily-tips`) — tips written in the CRM "Daily tips" are read through the same portal
- **Business Growth Centre** (`/pos/growth`) — when a shop accepts a marketing agreement, one record is sent to the CRM (retries never duplicate); Super Admin › Growth shows the CRM status and reference per agreement

#### CRM → POS: support access

- **Request** — a named Soft Access staff member asks, from a CRM case, for access to a shop's POS (signed server-to-server call)
- **Shop decides** (`/pos/support-access`) — owner or manager approves up to 7 days and which branches, or revokes at any time
- **Enter** — the CRM's "open POS for support" link hands the staff member into the POS under their own support identity (link valid 2 minutes); expiry and revocation are checked on every page; support identities use the CRM's two-step sign-in
- With the portal split switched on (`RA_PORTAL_SEPARATION`), this link must use the staff POS address, and every address the CRM calls must be listed as a service address

#### Other CRM ⇄ POS links

- **Reference prices** — CRM staff or Paperclip can send device price rows to the POS; every row waits for review in Super Admin (switch: agent token setting; off when blank)
- **Theme gallery "drafter"** — the CRM agent's POS account may prepare and check theme drafts but never publish
- **No shared database** — the CRM and POS have separate users and sign-ins; the only links are the signed portal calls, the support-access calls and the price hand-off above
- **Not yet linked** — POS subscription charges to CRM billing (deferred, decision Q-ACC-5)

#### CRM ⇄ VPS

- **Ask AI** — the VPS worker calls the CRM (`/api/v1/ask-ai/claim` and `/answer`) with its own token; the CRM keeps only its fingerprint

#### Apps → servers

- **Repair Access Staff** → shop's POS, `/api/v1/staff/*`, own 2FA sign-in, branch-scoped, switches as listed
- **RA Super Admin** → POS, `/api/v1/admin-app/*`, read-only, Super Admin accounts only
- **Soft Access CRM app** → CRM, `/api/v1/staff/*` (a different server from the POS one with the same path)
- **Customer app** → POS, `/api/v1/market/*` (marketplace) with emailed-code customer sign-in
- **SPT** → SPT Manchester's own server; no Repair Access link
- **Sign-in tokens** — all apps keep their token in the phone's Keychain/Keystore; staff/admin phones can be signed out remotely from the web
