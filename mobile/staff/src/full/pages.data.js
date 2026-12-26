// Every page of the web POS (288) as the phone app shows it, the sections of its Old dashboard (ra.spt.*), and Part prices (ra.grid.parts), which the web POS does not have yet. The words here are what people read; the shop is made up.
// pages.js turns this text into blocks and Page.js draws them.
//
//   @route name|Page name|group|state      state: t in the app today, o in the app but switched off, p partly, n new, w computer only
//   s figures      Label=value~hint;...
//   f form         Title>Button>Message|Field=value...        #number  *long text  a^b^c choice
//   a form behind a "+ Title" button; adds a line to the list below it
//   l list         Title::Action=result,...|Name~details~label~tone     tone: o good, w waiting, b bad, i plain
//                  result: words = new label (! bad, * waiting), - removes the line, > opens its details, @page goes there
//   w switches     Title|Name~1 or 0~hint        k facts   Title|Name=value        h bars   Title|Name=percent~words
//   g table        Title|Column;...|cell;...     e the same, but every cell can be typed in
//   b buttons      Text>message or @page or !scan !photo !pin !file !call !web
//   n note         c one of the screens in ./screens
export default `@ra.checkout|Buy: take a sale|sales|o
c till
@ra.stripe.payments.index|Online card payments|sales|n
s This week=£1,284.50~17 payments;Waiting=£65.00~1 link sent
l Payments::Send receipt=Receipt sent,Refund=Refund asked!|RA-010471 · Hannah~Today 10:12 · £89.99~Paid~o|RA-010466 · Omar~Yesterday · £139.99~Paid~o|Link for ticket 2047~Daniel · £65.00~Waiting~w|RA-010452 · Megan~24 Dec · £55.00~Refunded~b
b Send a payment link>Payment link sent by text
@ra.gift-cards.index|Gift cards|sales|n
s Cards in use=14;Money on cards=£410.00
a Sell a new card>Sell card>Gift card sold. The code shows once.|Amount £=#25.00|Paid by=Cash^Card^Bank transfer|Expiry=12 months^24 months^No expiry|Customer=Chloe Marsh
f Check or top up a card>Check balance>Balance: £18.50|Card code=GC-4471-SAMPLE
l Recent cards::Add money=Topped up,Cancel card=Cancelled!|GC-4471~£18.50 left · sold 12 Dec~Active~o|GC-4460~£50.00 left · sold 9 Dec~Active~o|GC-4398~£0.00 left~Used~i
@ra.loyalty.settings|Loyalty points|sales|n
f Rules>Save rules>Rules saved|Points for each £1=#1|Value of 1 point (p)=#1|Fewest points to spend=#100
l Customer points::Add 50 points=50 added,Take 50 away=50 removed*|Hannah Cole~320 points~£3.20~i|Omar Rashid~1,140 points~£11.40~i|Megan Price~85 points~£0.85~i
@ra.payment-methods|Payment methods|sales|n
w Shown at the till|Cash~1|Card machine~1|Bank transfer~1|Finance (own provider)~0|Insurance company~0
a Add a method>Add method>Method added|Name=Repair insurance|Who can use it=Everyone^Managers^Owner
@ra.store-credit|Store credit|sales|n
s Credit held=£136.00~5 customers
a Give credit>Add credit>Credit added|Customer=Lewis Grant|Amount £=#20.00|Why=Refund as credit^Goodwill^Trade-in
l Balances::Use at the till=Ready at the till,Correct balance=Corrected*|Lewis Grant~From a trade-in, 20 Dec~£60.00~o|Ruth Ellis~Refund as credit, 18 Dec~£24.00~o|Tom Baker~Goodwill, 2 Dec~£52.00~o
@ra.repeat-bills|Repeat bills|sales|n
s Each month=£145.00~4 customers;Next bill=1 Jan
a New repeat bill>Start repeat bill>Repeat bill started|Customer=Hill Lane School|What for=Tablet care plan|Amount £=#60.00|How often=Every month^Every 3 months^Every year|First bill=1 Jan 2027
l Repeat bills::Send now=Sent,Pause=Paused*,Stop=Stopped!|Hill Lane School~Tablet care plan · monthly~£60.00~o|Bright Cabs~Phone cover for 5 drivers · monthly~£45.00~o|Maria Lopez~Screen cover plan · monthly~£10.00~o|Corner Dental~Till support · monthly~Paused~w
@ra.estimates|Estimates|sales|n
s Open=3~£486.00;Accepted this month=7
b New estimate>@ra.estimates.new
l Estimates::Send again=Sent,Turn into a sale=Turned into a sale,Customer said no=Turned down!|E-118 · Hill Lane School~10 tablet screens · £420.00~Waiting~w|E-117 · Tom Baker~Laptop battery · £66.00~Waiting~w|E-115 · Ruth Ellis~iPhone 14 back glass · £129.00~Accepted~o
@ra.estimates.new|New estimate|sales|n
f New estimate>Save and send>Estimate sent by email|Customer=Hill Lane School|What you will do=*Replace 10 cracked tablet screens|Price £=#420.00|Good until=9 Jan 2027|Send by=Email^Text^Both
@ra.leads|Leads|sales|n
a Add a lead>Save lead>Lead saved|Name=Dan from Bright Cabs|Phone=07700 900112|What they want=5 phone screens|Call back=Tomorrow^In a week^No date
l Leads::Call=Called,Make an estimate=@ra.estimates.new,Close=Closed*|Dan, Bright Cabs~5 phone screens · call back today~Call today~w|Aisha~MacBook battery price~New~i|Corner Dental~3 tablets~Estimate sent~o
@ra.till.jobs|Till jobs|sales|n
l To do::Done=Done,Text the customer=Text sent|Unlock a phone~Samsung A54 · Kofi · £15.00~Waiting~w|Special order~iPad mini case, blue · Ruth~Ordered~i|Bill payment~Electric key top-up · £20.00~To do~w
a Add a job>Add job>Job added|What=Phone unlock^Bill payment^Special order|Details=Samsung S21, network A|Customer=Kofi|Price £=#15.00
@ra.till-care|Till setup|sales|n
w At the till|Lock the screen after 5 minutes~1|Suggest a case with a screen~1|Count notes and coins at close~1|Charge a restocking fee~0
f Names and fees>Save till setup>Till setup saved|Till name=Front counter|Restocking fee %=#0|Lock after=5 minutes^10 minutes^30 minutes
@ra.till-care.warranty|Warranty claim|sales|n
f Find the repair or sale>Start claim>Claim started. It is linked to the first repair.|Receipt or ticket=2043|What is wrong=Sound is quiet again|What to do=Repair again^Swap^Refund
l Open claims::Finish=Finished,Not covered=Not covered!|Ticket 2031 · Lewis~Ear speaker · 30 days left~Repair again~w
@ra.till.quick|Quick items|sales|n
l Buttons at the till::Hide=Hidden*,Remove=-|Fit a screen protector~£3.00|Data transfer~£15.00|Unlock check~£5.00|Bench fee~£20.00
a Add a button>Add button>Button added|Name=Clean charging port|Price £=#10.00
@ra.returns.index|Returns and refunds|sales|n
f Start a return>Find receipt>Receipt found. Choose the items below.|Receipt number=RA-010466|Item=iPhone 13 clear case|How many=#1|Reason=Faulty^Damaged^Unwanted^Wrong item^Other|What next=Refund^Swap^Store credit
l Returns::Approve=Approved,Put back in stock=Back in stock,Record refund=Refunded,Reject=Rejected!|RA-010458 · USB-C charger~Faulty · Tom · £14.99~To approve~w|RA-010441 · Case, black~Unwanted · Ruth · £12.99~Refund due~w|RA-010420 · Tempered glass~Wrong item~Refunded~o
@ra.invoices.index|Bills and receipts|sales|n
s Today=£687.45~14 sales;Still owed=£210.00~3 bills
f Find a bill>Search>1 bill found|Name, phone or receipt=Hannah|When=Today^This week^This month^Any time
l Latest::Send by email=Emailed,Print=Printed,Take payment=Paid,Refund=@ra.returns.index|RA-010482 · Walk-in~Today 14:20 · Cash~£12.99~i~|RA-010481 · Hannah Cole~Today 13:55 · Card~£89.99~i|RA-010479 · Hill Lane School~Today 11:30 · On account~Owes £120.00~w|RA-010471 · Omar Rashid~Today 10:12 · Paid online~£139.99~i
@ra.financial|Till: open, count, close|sales|n
k Front counter|Opened=Today 9:02 by Alex Reed|Opening cash=£100.00|Cash sales=£214.50|Cash out=£20.00|Should be in the till=£294.50
f Add or take cash>Record cash>Cash recorded|Which=Cash in^Cash out|Amount £=#20.00|Why=Window cleaner
f Count and close>Close till and save report>Till closed. The report is saved.|Counted cash £=#294.50|Closing notes=*
l Past days::See report=>,Send to Drive=In Google Drive|Thu 24 Dec~Expected £312.00 · counted £312.00~Matched~o|Wed 23 Dec~Expected £268.50 · counted £263.50~£5.00 short~b
@ra.financial.clean-void.index|Void a sale|sales|n
n Only the owner can void a sale. Check there is no refund or card payment linked first.
l Sales that can be voided::Void this sale=Voided!,Leave it=Left as it is|RA-010480 · Walk-in~Rung up twice · £9.99~Asked by Alex~w
@ra.financial.void-readiness|Sale void review|sales|n
l Checks before a void::Mark checked=Checked|No refund on this sale~RA-010480~Fine~o|No card payment on this sale~RA-010480~Fine~o|Stock can go back~1 × Tempered glass~Check~w
@ra.discounts|Discounts and promo codes|sales|n
f Highest discount by role>Save>Limits saved|Managers %=#20|Cashiers %=#10
a Add a promo code>Add code>Code added|Code=NEWYEAR10|Takes off=10%^15%^£5^£10|Lowest spend £=#20|Ends=31 Jan 2027
l Codes and offers::Pause=Paused*,Stop=Stopped!|XMAS15~15% off accessories · used 22 times~Ends 31 Dec~w|STUDENT5~5% off repairs · used 9 times~On~o|3 for 2 on cases~Offer at the till · used 14 times~On~o
@ra.giveaways|Giveaways|mkt|n
a New giveaway>Save giveaway>Giveaway saved. It starts when you switch it on.|Prize=Wireless earbuds|Ends=31 Jan 2027|How to enter=Buy anything^Follow the page^Leave an email
l Giveaways::Pick a winner=Winner picked,End now=Ended!|Win a £50 repair voucher~61 entries · ends 31 Dec~Open~o
@ra.expenses|Expenses|sales|n
s This month=£1,142.10~11 entries;VAT to claim=£96.40
a Add an expense>Save expense>Expense saved|What for=Till rolls|Amount £=#12.00|Type=Supplies^Rent^Bills^Travel^Other|Receipt photo=Take a photo^None
l Latest::Edit=Saved,Remove=-|Rent, High Street~Rent · 1 Dec~£850.00~i|Cleaning supplies~Supplies · 22 Dec~£14.50~i|Electricity~Bills · 18 Dec~£132.40~i|Parking for a home visit~Travel · 17 Dec~£6.20~i
@ra.credit-accounts.index|Credit accounts|cust|n
s Owed to you=£640.00~4 accounts;Late=£120.00
a Open an account>Open account>Account opened|Customer=Bright Cabs|Limit £=#300|Pay within=7 days^14 days^30 days
l Accounts::Take a payment=Paid,Send a reminder=Reminder sent,Stop credit=Stopped!|Hill Lane School~Limit £500 · 30 days~Owes £320.00~w|Bright Cabs~Limit £300 · 14 days~Owes £200.00~w|Corner Dental~Limit £200 · 30 days~Late £120.00~b
@ra.credit-accounts.aged|Who owes money|cust|n
g Aged debt|Customer;Not due;1 to 30 days;31 to 60 days;Over 60 days;Total|Hill Lane School;£320.00;£0.00;£0.00;£0.00;£320.00|Bright Cabs;£155.00;£45.00;£0.00;£0.00;£200.00|Corner Dental;£0.00;£0.00;£120.00;£0.00;£120.00|=Total;£475.00;£45.00;£120.00;£0.00;£640.00
b Send reminders to late ones>2 reminders sent
@ra.credit-accounts.ledger|Credit history|cust|n
g Credit history|When;Customer;What;Amount;Balance|22 Dec;Hill Lane School;Sale RA-010479;£120.00;£320.00|20 Dec;Bright Cabs;Payment;-£100.00;£200.00|15 Dec;Corner Dental;Sale RA-010377;£120.00;£120.00
@ra.reports|Reports|reports|n
c reports
@ra.reports.all|All reports|reports|n
c reports
@ra.dashboard|Dashboard|reports|n
c dash
@ra.dashboard.targets|Targets|reports|n
h This month|High Street=82~£16,400 of £20,000|Market Hall=64~£5,120 of £8,000
a Set a target>Save target>Target saved|Branch=High Street^Market Hall|Month=January 2027|Sales target £=#21000
@ra.dashboard.business|Business figures|reports|n
s Average sale=£49.10~up £3.20;Profit margin=41%~after parts;Customers who came back=38%;Repairs a day=9
h Where the money comes from|Repairs=58~58%|Phones=24~24%|Accessories=18~18%
@ra.email-reports|Email reports|reports|n
w Send me|Takings every evening~1|Repairs not collected, every Monday~1|Best sellers, every month~0|Low stock, every morning~1
f Where to>Save>Email reports saved|Send to=sam@example.co.uk|Time=7:00 PM^8:00 PM^9:00 PM
b Send a test now>Test report sent to sam@example.co.uk
@ra.staff-commissions.report|Staff commission|reports|n
g December so far|Person;Sales;Repairs;Commission|Alex Reed;£4,210.00;31;£63.15|Jamie Cole;£880.00;74;£111.00|Kit Lawson;£2,040.00;28;£52.40|=Total;£7,130.00;133;£226.55
b Open in Google Drive>@drive:commissions
@ra.tax.review|VAT review|reports|n
f Choose a period>Show VAT>VAT worked out for the period|From=1 Oct 2026|To=31 Dec 2026|Branch=All branches^High Street^Market Hall
k This quarter so far|Sales with VAT=£48,210.00|VAT on sales=£6,980.40|VAT on margin sales=£412.10|VAT to claim=£1,905.75|Left to pay=£5,486.75
n This helps you check. It is not a VAT return.
@ra.tax.margin.index|Margin evidence|reports|n
l Second-hand phones::Evidence complete=Complete,Ask the seller=Asked*|iPhone 12, 64GB~Bought 14 Dec · seller ID kept~Complete~o|Galaxy S21~Bought 16 Dec · receipt missing~Needs a receipt~w
@ra.tax.preflight|Margin check before selling|reports|n
f Check a phone>Check>Margin scheme can be used for this phone|IMEI or serial=350000000000136
@ra.repairs|Repairs|repairs|p
c repairs
@ra.fast_repair|Book a repair|repairs|n
c book
@ra.repair_board|Repair board|repairs|n
c board
@ra.tickets.calendar|Repair calendar|repairs|n
c cal
@ra.repair_quotes.index|Repair quotes|repairs|n
a New quote>Send quote>Quote sent by email and text|Ticket=2051|Price £=#89.99|What is included=*New OLED screen, fitted today, 12 months warranty|Good until=2 Jan 2027
l Quotes::Customer said yes=Approved,Customer said no=Turned down!,Send again=Sent|Ticket 2047 · Daniel~iPad charging port · £65.00~Waiting~w|Ticket 2050 · Omar~Galaxy S22 screen · £139.99~Approved~o
@ra.online_requests.index|Online repair requests|repairs|n
l From your website::Accept=Accepted,Call the customer=Called,Decline=Declined!|Isla · iPhone 14 Pro~Cracked back glass · wants Monday 11 AM~New~w|Ben · Galaxy S23~Battery · any time~New~w|Noor · iPad Air~Screen · drop off~Accepted~o
@ra.storefront.inbox|Website orders and requests|repairs|n
l Website::Mark ready=Ready to collect,Add tracking=Sent,Record payment=Paid|Order W-311 · Grace~2 × clear case · collect at High Street~To pack~w|Trade-in · Leo~iPhone 13, good condition~To check~w|Order W-309 · Sam P~USB-C charger · posted~Sent~o
@ra.pos_repair_requests.create|New repair request|repairs|n
f Take down a request>Save repair request>Saved to the inbox|Branch=High Street^Market Hall|Name=Isla Grant|Phone=07700 900145|Device=iPhone 14 Pro|Problem=*Back glass cracked
@ra.repair_notifications.index|Repair alerts|repairs|n
l Latest::Mark read=Read,Open the ticket=@ticket|Ticket 2048 is ready~Jamie Cole · 9:01~New~w|Ticket 2050 is waiting for parts~Jamie Cole · 9:05~New~w|Ticket 2051 was booked in~Alex Reed · 9:12~Read~i
@ra.w98.operations.index|Repair worklists|repairs|n
l Ten lists::Open the list=>|Due today~1 repair~1~w|Overdue~0 repairs~0~o|Waiting for parts~1 repair~1~w|Waiting for approval~1 repair~1~w|Ready, not collected~2 repairs~2~i|No technician~1 repair~1~w|No quote yet~0 repairs~0~o|Not updated for 3 days~0 repairs~0~o|Unpaid and ready~2 repairs~2~w|Finished this week~21 repairs~21~o
@ra.w91.repair_review.index|Repair review|repairs|n
f Find a repair>Open review>Review opened below|Ticket=2043
k Ticket 2043 · iPhone 11|Booked in=23 Dec 10:15|Repaired=24 Dec 12:00|Ready=25 Dec 17:10|Quote=£39.99|Paid=£0.00|Loan phone=None|Shelf=B2
@ra.tickets.statuses|Ticket statuses|repairs|n
l Your statuses::Rename=Renamed,Hide=Hidden*|Booked in~Starts here~Blue~i|Diagnosing~In the workshop~Blue~i|Awaiting approval~Waiting for the customer~Yellow~w|Waiting for parts~Waiting for a supplier~Yellow~w|In progress~In the workshop~Blue~i|Ready~Customer can collect~Green~o
a Add a status>Add status>Status added|Name=Sent to a specialist|Counts as=In the workshop^Waiting^Ready|Colour=Blue^Yellow^Green
@ra.tickets.calculator|Repair price calculator|repairs|n
c calc
@ra.diagnostics.index|Device test reports|repairs|n
b Add a report file>!file Report added to ticket 2045
l Reports::Open=>,Add to a ticket=Added|iPhone 13 · ends 0011~28 of 30 tests passed · speaker, Face ID failed~Issue found~w|Pixel 7 · ends 0045~30 of 30 passed~Pass~o
@ra.packaging.index|Postal repair packs|repairs|n
l To send::Mark sent=Sent,Print label=Printed|Pack for Grace · iPhone 12~Box, padding and return label~To send~w|Pack for Ravi · Galaxy S20~Sent 23 Dec~On its way~i
@ra.repair_email.index|Repair status messages|repairs|n
w Tell the customer when|The repair is booked in~1|We need their approval~1|We are waiting for a part~0|The repair is ready~1|They have not collected for 7 days~1
f Words for "ready">Save>Message saved|Message=*Good news, your {device} is ready to collect from {branch}. We close at 6 PM.
@ra.repair.settings|How customers hand it over|repairs|n
w High Street|Shop drop off~1~Free|Postal repair~1~£8.00|Collect my device~0|Fix at my address~1~£15.00
b Save for this branch>Saved for High Street
@ra.shop-quotes.manage|Repair catalogue|repairs|n
l Repairs you offer::Change price=@prices:repairs,Hide=Hidden*|Screen replacement~42 models~On~o|Battery~40 models~On~o|Back glass~18 models~On~o|Water damage~Ask for a quote~On~o
a Add a repair>Add repair>Repair added|Name=Face ID repair|For=All iPhones^One model|Price £=#79
@ra.aftercare.templates|Repair forms|repairs|n
l Forms customers sign::Read=>,Edit=New version saved,Send to sign=Sent to sign|Data loss waiver~Version 2~In use~o|Water damage waiver~Version 1~In use~o
a New form>Save form>Form saved|Name=Battery safety note|Words=*The customer understands the battery is swollen.
@ra.appointments|Appointment settings|repairs|n
f High Street>Save>Appointment settings saved|Open=9:00 AM|Close=6:00 PM|Bookings a day=#12|Closed days=1 Jan 2027|Remind by email=The day before^2 hours before^Off
@ra.displays.index|Customer displays|set|n
l Screens::Send a signature=Signature asked,Remove=-|Counter tablet~High Street · last seen now~On~o
a Add a screen>Get a code>Code 482 915. Type it on the other screen.|Name=Counter tablet 2|Branch=High Street^Market Hall
@ra.w101.devices.index|Customers' devices|repairs|n
f Find a device>Search>1 device found|IMEI or serial=350000000000011
l Devices::Book a repair=@ra.fast_repair,See history=>|iPhone 13 · Hannah~2 repairs here~Ends 0011~i|Galaxy S22 · Omar~1 repair here~Ends 0029~i
@ra.w105.assets.index|Loan phones|repairs|n
l Loan phones::Lend it=Out on loan*,Mark back=Back in the shop|iPhone SE, loan 1~Out to Omar until 28 Dec~On loan~w|Galaxy A14, loan 2~In the drawer~Here~o
a Add a loan phone>Add phone>Loan phone added|Name=iPhone 8, loan 3|IMEI=350000000000151
@ra.w106.storage.index|Repair shelves|repairs|n
l Shelves::Move a repair here=Moved|A1~Tickets 2051, 2045~2 devices~i|B2~Tickets 2048, 2043~2 devices~i|Parts tray~Ticket 2050~1 device~i
a Add a shelf>Add shelf>Shelf added|Name=C1|Branch=High Street^Market Hall
@ra.device-checks|IMEI checks|repairs|n
f Check before you buy>Check IMEI>Clear: not lost, stolen or blocked|IMEI=350000000000128|Check for=Lost or stolen^Lost, stolen and finance
l Last checks::Open=>|Ends 0128~Today 11:40~Clear~o|Ends 0102~Yesterday~Blocked~b
@ra.grid.repairs|Repair prices|prices|n
c prices repairs
@ra.repair-grid|Repair prices, list view|prices|n
c prices repairs
@ra.price-grid|Price grid|prices|n
c prices repairs
@ra.grid.devices|Buy and sell prices|prices|n
c prices buy
@ra.device-pricing|Device price rules|prices|n
f Work out prices for me>Save rules>Price rules saved|Pay customers=60% of the selling price^65% of the selling price^70% of the selling price|Round to=Nearest £1^Nearest £5^End in .99|Take off for a faulty phone=#40%
b See the prices>@prices:sell
@ra.grid.parts|Part prices|prices|n
c prices parts
@ra.grid.accessories|Accessory prices|prices|n
c prices acc
@ra.grid.repairs.find|Repair price for one device|prices|n
f Find a price>Show price>iPhone 16 battery: £79|Device=iPhone 16|Repair=Battery^OLED screen^Back glass^Charging port
b See every price>@prices:repairs
@ra.pricing.bulk|Change many prices|prices|n
f What to change>Preview>42 prices will change. iPhone 13 screen: £89.99 to £94.99|Which=Repairs^Phones^Accessories|Brand=Apple^Samsung^All brands|Change=Up 5%^Up 10%^Down 5%^Down 10%|Round=End in .99^Nearest £1^No rounding
b Change these 42 prices>42 prices changed
@ra.price-lists.index|Price lists|prices|n
a New price list>Create list>Price list created|Name=Trade|Start from=Shop prices^Cost prices|Change=Down 10%^Down 20%^Up 20%
l Your lists::Open=@prices:repairs,Use at the till=In use at the till|Shop prices~Used at the till~Main~o|Trade~20% under shop prices · 6 customers~On~o|Staff~Cost plus 10%~On~o
@ra.products|Products|stock|p
c products
@ra.stock-wizard|Add stock|stock|n
f Step by step>Add to stock>Added: 5 × iPhone 15 clear case|What is it=Accessory^Part^Phone|Name=iPhone 15 clear case|Barcode=5060000000116|How many=#5|Cost £=#2.10|Price £=#12.99|Branch=High Street^Market Hall
b Scan a barcode instead>!scan
@ra.stock.bulk-add|Add many items|stock|n
e Type or scan each line|Item;Quantity;Cost;Price;SKU|iPhone 15 clear case;10;£2.10;£12.99;CASE-IP15-CL|iPhone 15 tempered glass;20;£0.85;£9.99;GLASS-IP15|USB-C cable, 1m;25;£1.10;£7.99;CAB-C-1M
b Add another line>Line added|Add all to stock>55 items added to High Street
@ra.stock-files.index|Stock spreadsheets|stock|n
b Add a file from this phone>!file File checked: 48 rows are fine, 2 need a look|Send the stock list to Google Drive>@drive:stock
l Files::Load it=Loaded,Remove=-|supplier-december.xlsx~48 rows fine, 2 to check~To check~w|stock-november.csv~Loaded 2 Nov~Loaded~o
@ra.inventory|Stock by branch|stock|p
f Receive or change stock>Record change>Stock changed|Item=iPhone 13 battery|Branch=High Street^Market Hall^Stockroom|Change=#10|Why=Goods received^Stock correction^Damage^Opening stock|Box and row=Box 4, row 2
g On hand|Item;High Street;Market Hall;Stockroom;Held;Free|iPhone 13 screen, OLED;6;2;20;1;27|iPhone 13 battery;1;4;15;0;20|Galaxy S22 screen;0;1;5;1;5|iPhone 13 clear case;18;9;60;0;87|USB-C charger, 20W;11;5;80;0;96
@ra.inventory.grid|Stock grid|stock|n
e Tap a number to change it|Item;High Street;Market Hall;Stockroom;Cost;Price;SKU|iPhone 13 screen, OLED;6;2;20;£38.50;£89.99;SCR-IP13-OL|iPhone 13 battery;1;4;15;£14.20;£44.99;BAT-IP13|iPhone 13 clear case;18;9;60;£2.10;£12.99;CASE-IP13-CL|Galaxy S22 screen;0;1;5;£86.00;£139.99;SCR-S22|USB-C charger, 20W;11;5;80;£3.90;£14.99;CHG-20W
b Save changes>Stock grid saved
@ra.products.bulk|Edit many products|stock|n
e Products|Name;Price;Cost;Trade;On website;Category;SKU|iPhone 13 clear case;£12.99;£2.10;£6.00;Yes;Cases;CASE-IP13-CL|iPhone 13 tempered glass;£9.99;£0.85;£3.50;Yes;Protectors;GLASS-IP13|USB-C charger, 20W;£14.99;£3.90;£8.00;Yes;Chargers;CHG-20W|iPhone 13 battery;£44.99;£14.20;£19.00;No;Batteries;BAT-IP13
b Save changes>Products saved
@ra.stock.index|Stock controls|stock|n
a Low stock alert>Save alert>Alert saved|Item=iPhone 13 battery|Branch=High Street^Market Hall|Tell me at=#3
l Running low::Order more=@ra.buying.low,Move from another branch=@ra.stock-requests.index|iPhone 13 battery~High Street · 1 left~Low~w|Galaxy S22 screen~High Street · 0 left~None left~b|USB-C to Lightning cable~High Street · 2 left~Low~w
f Move stock to a branch>Send it>Transfer made. Market Hall confirms when it arrives.|Item=iPhone 13 screen, OLED|From=High Street^Stockroom|To=Market Hall^High Street|How many=#2
@ra.stocktake.index|Stocktake|stock|n
c count
@ra.stock-requests.index|Stock requests|stock|n
a New request>Send request>Request sent to Market Hall|Ask=Market Hall^Stockroom|Item=Galaxy S22 screen|How many=#1|Note=For ticket 2050
l Requests::Approve and hold=Approved,Mark as sent=Sent,It arrived=In stock,Reject=Rejected!|1 × Galaxy S22 screen~High Street asks Market Hall~Waiting~w|10 × clear cases~Market Hall asks Stockroom~Sent~i
@ra.damaged-stock.index|Damaged stock|stock|p
a Log an item>Save to damaged stock>Logged. It can't be sold.|Item=iPhone 13 screen, OLED|Problem=Faulty^Damaged^Expired|From=Customer brought it back^Our own stock|Supplier=ScreenWorks^City Parts^Not sure yet|How many=#1
l To sort out with suppliers::Sent to supplier=Sent to supplier*,They gave credit=Credit given,They replaced it=Replaced,Write off=Written off!|1 × iPhone 13 screen, OLED~ScreenWorks · lines on the display~With us~w|3 × iPhone 13 clear case~Casehouse · crushed in delivery~Sent~i
b Send the list to Google Drive>@drive:stock
@ra.stock-tools.adjust|Correct stock|stock|n
f Correct a number>Save correction>Corrected. The change is in the history.|Item=USB-C charger, 20W|Branch=High Street^Market Hall|Should be=#10|Why=Counted wrong^Lost^Found|
@ra.stock-tools.changes|Who changed what|stock|n
l Product changes::Undo=Undone|iPhone 13 screen price~£94.99 to £89.99 · Sam · 23 Dec~Price~i|USB-C charger~12 to 11 in stock · Alex · 24 Dec~Stock~i|Galaxy A54 case~New photo · Jamie · 24 Dec~Photo~i
@ra.stock-tools.places|Places in the shop|stock|n
l Places::See what is here=>,Rename=Renamed|Box 4, row 2~iPhone batteries~16 items~i|Drawer 1~Screens~8 items~i|Wall hooks~Cases~45 items~i
a Add a place>Add place>Place added|Name=Box 5, row 1
@ra.stock-tools.batches|Refurb batches|stock|n
l Batches::Mark tested=Tested,Put in stock=In stock|December batch~8 iPhones · 5 done~In progress~w|November batch~6 phones~Finished~o
a New batch>Start batch>Batch started|Name=January batch|IMEIs=*350000000000136
@ra.refurb.index|Refurbishing|stock|n
l To finish::Add a part=Part added,Set grade A=Grade A,Set grade B=Grade B,Ready to sell=Ready to sell|iPhone 12, 64GB~Bought £120 · parts £22.00~Needs a battery~w|Galaxy S21~Bought £95~To test~w|iPhone 11~Bought £70 · parts £18.00~Grade B~o
@ra.buying.low|Low stock to order|stock|n
l Order these::Add to an order=Added to the order,Skip=Skipped*|Galaxy S22 screen~ScreenWorks · £86.00~Order 3~w|iPhone 13 battery~City Parts · £14.20~Order 10~w|USB-C to Lightning cable~Volt Accessories · £1.60~Order 20~w
b Make purchase orders>3 purchase orders made
@ra.buying.suppliers|Suppliers|stock|n
a Add a supplier>Add supplier>Supplier added|Name=Peak Components|Phone=01632 960118|Email=orders@example.co.uk
l Suppliers::Call=Calling,New order=@ra.po.index|ScreenWorks~Screens · 4 orders this year~On~o|City Parts~Batteries and parts~On~o|Casehouse~Cases~On~o|Volt Accessories~Chargers and cables~On~o
@ra.buying.returns|Supplier returns|stock|n
l Going back::Mark sent=Sent,Credit received=Credit received|1 × iPhone 13 screen~ScreenWorks · faulty~To send~w|3 × clear case~Casehouse · crushed~Sent 21 Dec~i
@ra.po.index|Purchase orders|stock|n
a New order>Send order>Order sent to the supplier|Supplier=City Parts^ScreenWorks^Casehouse|Item=iPhone 13 battery|How many=#10|Cost each £=#14.20
l Orders::Goods arrived=Arrived and in stock,Email again=Emailed,Cancel=Cancelled!|PO-208 · ScreenWorks~3 × Galaxy S22 screen · £258.00~On its way~i|PO-207 · City Parts~20 × batteries · £284.00~Arrived~o
@ra.procurement.overview|Buying overview|stock|n
s Open orders=2~£542.00;Arriving this week=1;Suppliers=5
b See purchase orders>@ra.po.index|See suppliers>@ra.buying.suppliers
@ra.supplier-catalogue.index|Supplier catalogue|stock|n
f Search suppliers' parts>Search>3 prices found|Part=iPhone 13 OLED screen
l Prices::Add to an order=Added to the order|ScreenWorks~In stock · arrives tomorrow~£38.50~o|City Parts~In stock~£39.90~i|Fix Supply Co~Out of stock~£37.00~w
@ra.supplier-files.index|Import new products|stock|n
b Add a supplier's file>!file File checked: 120 new products
l Waiting::Add to my products=Added,Remove=-|casehouse-spring.csv~120 new products~To check~w
@ra.buyback.review|Phones bought, to check|stock|n
l Check these::Approve=Approved,Ask about it=Asked*,Reject=Rejected!|iPhone 13, 128GB~Bought by Alex · £210.00 · ID photo kept~To check~w|Galaxy S21~Bought by Kit · £95.00 · no ID photo~To check~w
@ra.catalog2.home|Catalogue|cat|n
s Brands=14;Models=310;Repairs=1,240 prices;Accessories=286
b Brands and models>@ra.catalog2.library|Categories>@ra.category.manager|Repair services>@ra.catalog2.repairs|Accessories>@ra.accessory.manage
@ra.category.manager|Categories|cat|n
l Categories::Rename=Renamed,Move up=Moved up,Junk=-|Cases and covers~62 items · 5 inside~On~o|Screen protectors~40 items~On~o|Chargers~22 items · 3 inside~On~o|Audio~18 items~On~o
a Add a category>Add category>Category added|Name=Car holders|Goes inside=Nothing^Cases and covers^Chargers
@ra.catalog2.library|Brands and models|cat|n
l Apple::Move to top=Moved to top,Hide=Hidden*|iPhone 17 Pro Max~Newest first~On~o|iPhone 17~Newest first~On~o|iPhone 16~4 memory sizes~On~o|iPhone 15~3 memory sizes~On~o
a Add a model>Add model>Model added at the top|Brand=Apple^Samsung^Google|Name=iPhone 17e|Memory=128 GB^256 GB^512 GB
@ra.catalog2.repairs|Repair services|cat|n
l iPhone 16::Change price=@prices:repairs,Hide=Hidden*|OLED screen~1 hour~£199~i|Battery~40 minutes~£79~i|Charging port~1 hour~£85~i
@ra.catalog2.category.images|Category pictures|cat|n
l Pictures::Take a photo=New photo added,Choose from this phone=New photo added|Cases and covers~Has a picture~Fine~o|Audio~No picture yet~Add one~w
@ra.retail.index|Buy From Us: what you sell|cat|n
l Set up::Open=>|Categories~8 on~Done~o|Devices and models~24 for sale~Done~o|Accessories~286 for sale~Done~o
b Buy prices>@prices:buy
@ra.sell.index|Sell To Us: what you pay|cat|n
l Set up::Open=>|Models you buy in~46 on~Done~o|Conditions~Excellent, Good, Fair, Faulty~Done~o
b Sell prices>@prices:sell
@ra.sell.conditions.index|Trade-in conditions|cat|n
l Words customers read::Edit words=Words saved,Rename=Renamed|Excellent~Hardly used, no marks. Everything works.~On~o|Good~Light marks. Everything works.~On~o|Fair~Scratches you can see, no cracks.~On~o|Faulty~Cracked or something does not work.~On~o
a Add a condition>Add condition>Condition added|Name=Locked|Words=*Phone is locked to an account
@ra.accessory.manage|Accessories|cat|n
a Add an accessory>Add accessory>Accessory added|Name=Magnetic car holder|Category=Car holders^Cases and covers^Chargers|Fits=Any phone^iPhone 16^iPhone 15|Cost £=#4.20|Price £=#16.99
l Accessories::Take a photo=Photo added,Change price=@prices:acc,Hide=Hidden*|Clear case~iPhone 13 to 17~£12.99~i|Tempered glass~iPhone 13 to 17~£9.99~i|USB-C charger, 20W~Any phone~£14.99~i
@ra.junk.index|Junk|cat|n
l Removed items::Put back=Put back,Delete for good=-|Old brand: Nokia 3310 case~Removed 3 Dec~In junk~w|iPhone 5 battery~Removed 28 Nov~In junk~w
@ra.customers|Customers|cust|n
c customers
@ra.customers.duplicates|Same customer twice|cust|n
l Looks the same::Merge into one=Merged,They are different=Kept apart*|Hannah Cole and H. Cole~Same phone number~Check~w|Tom Baker and Thomas Baker~Same email~Check~w
@ra.customer-groups|Customer groups|cust|n
l Groups::Open=>,Change discount=Saved|Trade~6 customers~20% off~i|Staff~5 people~Cost + 10%~i|Insurance~2 companies~Own terms~i
a Add a group>Add group>Group added|Name=Students|Discount=5%^10%^15%
@ra.customer-sources|How customers find you|cust|n
h This month|Google=44~44%|Walked past=27~27%|A friend=18~18%|Facebook=11~11%
a Add a way>Add>Added|Name=TikTok
@ra.support|Support|acc|n
a Ask Repair Access for help>Send>Sent. We reply in the app and by email.|Subject=Printer is slow|How urgent=Normal^Urgent|Message=*It prints after a minute.
l Your requests::Reply=Reply sent,Close=Closed|Add a second till~We replied yesterday~Answered~o
@ra.hub.customer_services|Help centre|acc|n
b Ask for help>@ra.support|Help guides>@ra.help|Live help>@ra.live_support|Complaints>@ra.w111.complaints.index
l My tickets::Open=>|Add a second till~Answered yesterday~Answered~o
@ra.w111.complaints.index|Customer complaints|cust|n
a Write down a complaint>Save complaint>Complaint saved|Customer=Ruth Ellis|What happened=*Screen lifted after a week|How to put it right=Repair again^Refund^Not sure yet
l Complaints::Reply=Reply saved,Put right=Sorted,Pass to Repair Access=Passed on*|Ruth Ellis~Screen lifted after a week~Open~w|Leo Hart~Late by a day~Sorted~o
@ra.w116.notifications.index|Complaint alerts|cust|n
l Latest::Mark read=Read|New complaint from Ruth Ellis~Today 9:40~New~w|Leo Hart's complaint was sorted~22 Dec~Read~i
@ra.aftercare.reviews|Review requests|mkt|n
w Ask for a Google review|After each collection~1|Only when the repair is paid~1|Trustpilot too~0
f When and how>Save>Review requests saved|Send=1 day after^3 days after|By=Email^Text
s Asked this month=61;Reviews left=19~4.8 out of 5
@ra.customer-support.staff|Website customer tickets|msg|n
l Tickets::Reply=Reply sent,Close=Closed|Grace: where is my order?~Order W-311 · 20 minutes ago~New~w|Ravi: post-in repair~Yesterday~Answered~o
@ra.integrations|Connectors|conn|n
c connectors
@ra.google-connect|Connect with Google|conn|n
c google
@ra.google-drive|Google Drive and Sheets|conn|n
c drive
@ra.google-calendar|Google Calendar|conn|n
w Copy bookings to a calendar|High Street~1~sam@example.co.uk|Market Hall~0
b Choose a calendar>Calendar chosen
@ra.woocommerce|WooCommerce|conn|n
f Connect your WordPress shop>Test and connect>Connected. Stock now matches by SKU.|Shop address=https://shop.example.co.uk|Match items by=SKU^Barcode
w When connected|Send stock both ways~1|Bring orders into the POS~1
@ra.marketplaces|Marketplaces|conn|n
l Your seller accounts::Connect=Connected,Tell me when ready=We will tell you|Shopify~Stock, prices and orders~Ready~o|eBay~On hold for now~On hold~w|Back Market~On hold for now~On hold~w|OnBuy~Coming soon~Soon~i
@ra.stripe.settings|Stripe|conn|n
k Online card payments|Account=Northside Repairs (sample)|Mode=Test|Payouts=Every weekday
w Take payments for|Website orders~1|Payment links for repairs~0
b Check the connection>Stripe is connected
@ra.paypal|PayPal|conn|n
f Connect PayPal>Save and check>PayPal connected|Business email=sam@example.co.uk|Use it for=Repair payment links
@ra.accounting.index|Accounting|conn|n
l Send daily sales to::Connect=Connected,Stop=Stopped!|Xero~A summary each night~Not connected~i|QuickBooks~A summary each night~Not connected~i|Sage~A summary each night~Not connected~i
@ra.royal-mail.settings|Royal Mail|conn|n
f Click and Drop>Save and check>Royal Mail connected|Send from=High Street^Market Hall|Usual service=Tracked 24^Tracked 48^Special Delivery
l To post::Make a label=Label ready,Mark posted=Posted|Order W-309 · Sam P~USB-C charger · 80 g~To post~w
@ra.parcel2go|Parcel2Go|conn|n
f Compare couriers>Get prices>3 prices found|To postcode=AB1 2CD|Weight kg=#0.5|Size cm=20 × 15 × 5
l Prices::Book this one=Booked|Next day, by 6 PM~Signed for~£5.49~i|2 days~Tracked~£3.99~i|Drop at a shop~3 days~£2.89~i
@ra.shipstation|ShipStation|conn|n
f Connect ShipStation>Save and check>ShipStation connected|Use it for=Website orders
w When connected|Put tracking numbers on orders~1
@ra.terminals|Card machines|conn|n
c terminals
@ra.sms|Text messages|conn|n
s Texts left=212;Sent this month=88
b Buy 100 more on the website>!web
l Sent::Send again=Sent|Hannah~Your iPhone 13 is booked in~Delivered~o|Chloe~Your iPhone 12 is ready~Delivered~o
@ra.whatsapp|WhatsApp|msg|n
l Chats::Reply=Reply sent,Book a repair=@ra.fast_repair,Close=Closed|Isla~How much for an iPhone 14 Pro back glass?~2 min~w|Ben~Thanks, see you Monday~1 hour~i|Noor~Is my iPad ready?~3 hours~w
@ra.whatsapp.promos|WhatsApp offers|msg|n
f New offer>Save offer>Offer saved. It goes only to customers who said yes.|Words=*20% off cases this weekend at Northside Repairs|Send to=Customers who said yes (184)^Trade customers|When=Now^Tomorrow 10 AM
@ra.email.index|Mailbox|msg|n
l Inbox · hello@example.co.uk::Reply=Reply sent,Archive=Archived|Hill Lane School~Re: estimate E-118~10:20~w|ScreenWorks~Your order PO-208 has left~9:05~i|Grace~Where is my order?~Yesterday~i
a Write an email>Send>Email sent|To=grace@example.co.uk|Subject=Your order W-311|Message=*Your cases are ready to collect.
@ra.email.new-address|New email address|msg|n
f Create an address>Create address>Address created|Name=repairs|Ends with=@example.co.uk|Who can read it=Everyone^Managers^Owner
@ra.email.templates|Email templates|msg|n
l Templates::Edit words=Saved,Make a copy=Copied,Send me a test=Test sent|Repair is ready~Used for ticket updates~On~o|Receipt~Used after each sale~On~o|Quote~Used for repair quotes~On~o
@ra.email.signature|Email signature|msg|n
f Signature>Save signature>Signature saved|For=hello@example.co.uk|Words=*Northside Repairs, High Street. Open 9 to 6.
@ra.email.auto-replies|Automatic replies|msg|n
w Replies|Closed for the holidays~0|"What time do you open?"~1|"How much is a screen?"~0
a Add a reply>Save reply>Reply saved in test mode|When they write=opening times|We answer=*We are open 9 to 6, Monday to Saturday.
@ra.email-designs.index|Customer email designs|msg|n
l Designs::Use this one=In use,Send me a test=Test sent|Clean blue~Logo at the top~In use~o|Bold~Big heading~Try it~i|Simple~Words only~Try it~i
@ra.live_chat.index|Website chat|msg|n
l Chats::Reply=Reply sent,Give to Alex=Given to Alex,Close=Closed|Visitor from Leeds~Do you fix laptops?~Waiting~w|Ravi~Asked about posting a phone~Answered~o
@ra.live_chat.settings|Website chat settings|msg|n
w Chat|Show the chat button~1|Repair Agent answers first~1|Ask for a phone number~0
f Words>Save>Chat settings saved|When open=Hi, how can we help?|When closed=We are back at 9 AM.
@ra.marketing|Marketing Studio|mkt|n
s Google Ads this month=£84.20~31 calls;Posts=9;Reviews=19
b Make a banner>@ra.marketing.designs|Make a video>@ra.videos|Write a post>@ra.marketing.posts|Google Ads>@ra.marketing.campaigns
f Control my budget>Save budget>Budget saved. 0 stops the ads.|Most to spend a month £=#150
@ra.marketing.campaigns|Google Ads campaigns|mkt|n
l Campaigns::Approve and start=Running,Pause=Paused*|iPhone repair near me~£4 a day · 18 calls~Running~o|Laptop repair~£3 a day~To approve~w
n Nothing is spent until you approve a campaign.
@ra.marketing.ads-sample|Google Ads calls|mkt|n
l Calls from ads::Call back=Called,Book a repair=@ra.fast_repair|07700 900177~Today 10:40 · 2 min 10 s~iPhone repair~i|07700 900121~Yesterday · missed~Call back~w
@ra.marketing.posts|Social media posts|mkt|n
a Write a post>Save for approval>Post saved. Approve it below.|Words=*Same day iPhone screens at High Street|Picture=Screen offer banner^Take a photo|Where=Facebook and Instagram^Everywhere^Google only|When=Now^Tomorrow 10 AM
l Posts::Approve=Goes out tomorrow,Turn down=Turned down!|New year opening times~Facebook, Google~To approve~w|Before and after: iPad~Instagram~Posted~o
@ra.marketing.designs|Banners and designs|mkt|n
f Ask for a banner>Make it>Your banner is ready below|What is it for=20% off cases this weekend|Size=Facebook post^Instagram story^Shop window A4
l Ready::Post it=@ra.marketing.posts,Save to this phone=Saved,Send to the printer=Sent|Screen offer banner~Made 22 Dec~Ready~o|Christmas hours~Made 14 Dec~Used~i
@ra.marketing.listings|Listing details|mkt|n
l Directories::Copy my details=Copied,Mark as listed=Listed|Bing Places~Name, address, phone~To do~w|Apple Maps~Name, address, phone~Listed~o|Yell~Name, address, phone~To do~w
@ra.marketing.page_help|Help with your pages|mkt|o
l Waiting for your yes::Yes=You said yes,Always allow=Always allowed,No=You said no!|Facebook: put up a post~Same day iPhone screens~To answer~w|Google: change page details~Saturday 10 to 4~To answer~w
w Always allow|Facebook~0|Instagram~1|Google Business Profile~0
@ra.marketing.plans|Marketing plans|mkt|n
l Plans::Ask about this=We will call you|AI plan~You approve, Eva does the work~See price~i|Human plan~Our team does it~See price~i|AI and human~Both~See price~i
@ra.videos|Make a video|mkt|n
f Make a video>Make it>We tell you when the video is ready|What is it about=Same day screen repair|Length=10 seconds^20 seconds^30 seconds|Shape=Tall, for TikTok^Square^Wide
l Videos::Post it=@ra.marketing.posts,Save to this phone=Saved|Shop tour~20 seconds~Ready~o
@ra.newsletter.index|Newsletter list|mkt|n
s People=412;Joined this month=18
b Write an email>@ra.newsletter.compose
l Latest::Remove=-|grace@example.co.uk~Joined 22 Dec · website~On~o|ravi@example.co.uk~Joined 20 Dec · till~On~o
@ra.newsletter.compose|Write a marketing email|mkt|n
f Marketing email>Send me a test>Test sent to sam@example.co.uk|Subject=New year, new screen|Words=*10% off all screen repairs until 10 January.|Send to=Everyone who said yes (412)^Trade customers
@ra.research|Competitor research|mkt|n
l Shops you watch::Open=>,Stop watching=-|Fixwell Mobile (sample)~2 new ads this week~New~w|Hillside Tech (sample)~Posted 4 times~Seen~i
a Watch a shop>Add shop>Added|Name or page=Riverside Repair Hub (sample)
@ra.hub.tips|Daily marketing tips|mkt|n
l Tips::Copy the words=Copied,Mark as done=Done|Today: show a before and after photo~Facebook, Instagram~New~w|Reply to every review~Google~Seen~i|Put your prices on the window~In the shop~Seen~i
@ra.growth|Business Growth Centre|mkt|n
l Services::See the price=>,Ask for it=Asked|Google Ads by our team~Monthly~See~i|Website by our team~One-off~See~i|Social posts by our team~Monthly~See~i
@ra.seo.index|Google search ranking|mkt|n
s Search place=4th~"phone repair" near you;Clicks=186~this month
b What to do next>@ra.seo.kit|See the report>@ra.seo.report
@ra.seo.google|Google listing for each branch|mkt|n
l Listings::Change hours=Hours saved,Add a photo=Photo added|High Street~4.8 stars · 212 reviews~Connected~o|Market Hall~4.6 stars · 64 reviews~Connected~o
@ra.seo.kit|Google setup guide|mkt|n
w Steps|Claim your listing~1|Add opening hours~1|Add 10 photos~0|Reply to your last 5 reviews~0
@ra.seo.insights|Website visitors|mkt|n
s Visitors=1,204~this month;From Google=61%
h Where they came from|Google=61~61%|Facebook=17~17%|Typed the address=14~14%|Other=8~8%
@ra.seo.report|Search report|mkt|n
g Words people search|Search;Place;Seen;Clicks|phone repair near me;4;2,140;96|iphone screen repair;6;1,310;41|laptop repair;11;820;12
@ra.seo.listings|Business listings|mkt|n
l Where you are listed::Fix it=Fixed|Google~Details match~Fine~o|Bing~Old phone number~To fix~w|Facebook~Details match~Fine~o
@ra.seo.posts|Google posts|mkt|n
a New Google post>Post it>Posted to Google|Words=*Open until 8 PM this Thursday|Branch=High Street^Market Hall
l Posts::Remove=-|New year hours~High Street · 23 Dec~Showing~o
@ra.seo.media|Photos for Google|mkt|n
b Take a photo>!photo
l Photos::Use on Google=On Google,Remove=-|Shop front~High Street~On Google~o|Repair bench~High Street~Not used~i
@ra.seo.photos|Catalogue photos|mkt|n
l No photo yet::Take a photo=Photo added,Search for one=Photo found|USB-C to Lightning cable~On your website~Missing~w|iPhone 15 Pro back glass~On your website~Missing~w
@ra.website.hub|Website|web|n
s Setup=9 of 11 steps;Visitors today=48
l Steps::Open=>,Mark as done=Done|Choose your theme~~Done~o|Shop details and logo~~Done~o|Your web address~~Done~o|Customer emails~Optional~To do~w|Go live~~Live~o
@ra.website.themes|Website themes|web|n
l Themes::See it with my shop=>,Use this theme=Chosen|Phone Lab blue~In use now~Live~o|Bright counter~Free~Try it~i|Night market~Free~Try it~i
@ra.website.settings.site|Website details|web|n
f Site settings>Save>Website details saved|Name=Northside Repairs|Phone=01632 960141|Repair time=Most repairs the same day|Warranty=12 months
b Change the logo>!photo
@ra.website.settings.branches|Website branches|web|n
l Branches::Change hours=Hours saved,Make main=Main branch|High Street~9 to 6, closed Sunday~Main~o|Market Hall~10 to 5, closed Sunday~On~o
@ra.website.settings.payments|Website payments|web|n
w Customers can pay by|Card online~1|Pay in the shop~1|PayPal~0|Klarna~0
@ra.website.settings.services|Delivery and visit charges|web|n
f Charges>Save charges>Charges saved|Post a phone to us £=#8.00|Collect from home £=#10.00|Fix at my address £=#15.00|Free over £=#100
@ra.website.domains|Web addresses|web|n
l Addresses::Check it=Working,Make main=Main address|northside.example.co.uk~High Street~Main~o
a Add an address>Save address>Saved. We check it now.|Address=repairs.example.co.uk
@ra.website.main_domain|Use my own address|web|n
w Checks before going live|We proved the address is yours~1|The site is ready~1|Email keeps working~1
b Go live>Your website is live on your own address|Go back to the old site>Old site is back
@ra.website.fulfilment|Website delivery|web|n
w Customers can choose|Collect in the shop~1|Royal Mail~1~£3.50|Same day courier~0
@ra.website.branch_repairs|Repairs at each branch|web|n
w Market Hall offers|Screens~1|Batteries~1|Water damage~0|Laptops~0
b Same as High Street>Copied from High Street
@ra.website.repair-offers|Repair booking offers|web|n
a New offer>Save offer>Offer saved|Offer=£10 off if you book online|For=All repairs^Screens only|Ends=31 Jan 2027
l Offers::Stop=Stopped!|Free tempered glass with a screen~Ends 31 Dec~On~o
@ra.website.home-sections|Shop homepage|web|n
w Show on the homepage|Phones for sale~1|Best selling cases~1|Special offers~0|Sell your phone~1
@ra.website.home-content|Homepage words|web|n
f Homepage>Save>Homepage saved|Heading=Phone broken? We fix it today.|Button=Book a repair|Terms=*Pay when you collect
@ra.website.sections|Website sections|web|n
w Show|Repairs~1|Buy~1|Sell your phone~1|Trade parts~0|Reviews~1
@ra.website.page-copy|Page wording|web|n
l Pages::Edit words=Saved|About us~Changed 2 Dec~On~o|Warranty~Changed 1 Dec~On~o|Privacy~Our standard words~On~i
@ra.website.public-contact|Website contact details|web|n
f Contact>Save>Contact details saved|Phone=01632 960141|Email=hello@example.co.uk|WhatsApp=07700 900150
@ra.website.customer-emails|Website order emails|web|n
w Email the customer when|They order~1|The order is ready~1|It is posted~1
b Send me a test>Test sent
@ra.website-widget|Booking box for another website|web|n
n Copy the code and send it to whoever looks after your other website.
b Copy the code>Code copied|Email it to someone>Code emailed
@ra.accessories-theme|Accessories website|web|n
w Accessories website|Show prices to everyone~1|Trade customers must be approved~1
@ra.trade-website.accounts|Website trade accounts|trade|n
l Asked to join::Approve=Approved,Say no=Said no!|Pier View Phones (sample)~Wants trade prices~New~w|Lantern Phones (sample)~Joined 3 Dec~Approved~o
@ra.spt.website|Website designs|web|n
l Designs::Open the test site=>|Design 1~Test site~Ready~i|Design 2~Test site~Ready~i
@ra.hub.delivery|Delivery methods|web|n
w Delivery|Website collection and delivery~1|Royal Mail~1|Postal repair packs~1|Repair pickup codes~0
@ra.dispatch-cutoffs.index|Order cut-off times|web|n
f High Street>Save times>Times saved|Same day until=1:00 PM|Next day until=4:00 PM|Closed days=1 Jan 2027
@ra.hub.marketplace|Marketplace|trade|n
b Buy parts and accessories>@ra.wholesale.catalogue.browse|Buy phones>@ra.wholesale.marketplace.home|Book a trade repair>@ra.trade.directory|Website and marketing help>@ra.growth
@ra.trade.jobs|Trade repair jobs|trade|n
a New trade job>Send job>Job sent|Send to=Hillside Tech (sample)|Device=MacBook Air M1|Problem=*No power|Price up to £=#120
l Jobs::Accept=Accepted,Send a price=Price sent,Decline=Declined!|MacBook Air · to Hillside Tech~Sent 22 Dec~Being fixed~i|iPhone 12 board repair · from Pier View~Asked today~New~w
@ra.trade.directory|Find a trade repairer|trade|n
f Search>Search>2 repairers near you|Postcode=AB1 2CD|What for=Board repair^Screens^Data recovery
l Repairers::Send a job=@ra.trade.jobs|Hillside Tech (sample)~Board repair · 3 miles~4.9~o|Maple Parts Trade (sample)~Screens · 6 miles~4.7~o
@ra.trade.notifications.index|Trade alerts|trade|n
l Latest::Mark read=Read|Hillside Tech has your MacBook~Today 9:15~New~w|Pier View sent a job~Today 9:50~New~w
@ra.trade.mine|Offer trade repairs|trade|n
w Shops can send me|Board repairs~1|Screens~1|Data recovery~0
f Terms>Save>Trade terms saved|Cover (miles)=#15|Ready in=2 days^3 days^5 days
@ra.trade.tracking|Buying and selling tracker|trade|n
g Trade orders and jobs|What;With;Direction;Stage;Value|MacBook Air repair;Hillside Tech;Sent;Being fixed;£120.00|10 × OLED screens;Maple Parts Trade;Bought;On its way;£385.00|iPhone 12 board;Pier View Phones;Received;New;£65.00
@ra.trade-buying.index|Buy from your trader|trade|n
l Maple Parts Trade (sample)::Add to order=Added|iPhone 13 OLED screen~In stock~£36.00~o|iPhone 13 battery~In stock~£13.10~o|Galaxy S22 screen~2 left~£84.00~w
b Send the order>Order sent to Maple Parts Trade
@ra.trade-buying.sent|Trade orders sent|trade|n
l Orders::It arrived=Arrived|T-61 · Maple Parts Trade~10 × OLED screens · £385.00~On its way~i|T-58 · Maple Parts Trade~20 × batteries · £262.00~Arrived~o
@ra.trade-buying.received|Trade orders received|trade|n
l Orders::Pack it=Packed,Mark sent=Sent|T-64 · Pier View Phones~5 × tempered glass · £17.50~New~w
@ra.trade-notify.index|Tell invited shops|trade|n
f Send an alert>Send>Alert sent to 4 shops|About=New stock^Price change^Offer|Words=*OLED screens are back in stock
@ra.trade-notify.inbox|Alerts from your trader|trade|n
l Latest::Mark read=Read,Order it=@ra.trade-buying.index|OLED screens are back~Maple Parts Trade · today~New~w
@ra.trade-supplier.show|Your trader|trade|n
k Maple Parts Trade (sample)|Joined=11 Aug 2026|Your price list=Trade|Credit=£500.00
b Call them>!call Maple Parts Trade
@ra.trade-invites.index|Shops you invited|trade|n
a Invite a shop>Send invite>Invite sent|Shop=Bluebell Phones (sample)|Email=owner@example.co.uk
l Shops::Pause=Paused*,Set prices=Saved|Pier View Phones (sample)~Joined 20 Oct~On~o|Bluebell Phones (sample)~Invite sent~Waiting~w
@ra.wholesale.marketplace.home|Wholesale marketplace|whole|n
f Find a supplier>Search>2 suppliers found|What=Used iPhones
l Suppliers::See what they sell=@ra.wholesale.catalogue.browse|Maple Parts Trade (sample)~Parts and screens~4.7~o|Canal Wholesale (sample)~Used phones~4.5~o
@ra.wholesale.catalogue.browse|Wholesale catalogue|whole|n
l Items::Add to the cart=In the cart|50 × clear case, iPhone 16~Canal Wholesale~£95.00~i|10 × iPhone 12, grade B~Canal Wholesale~£1,450.00~i
b See the cart>@ra.wholesale.cart.index
@ra.wholesale.cart.index|Wholesale cart|whole|n
l In the cart::Remove=-|50 × clear case, iPhone 16~Canal Wholesale~£95.00~i|10 × OLED screen~Maple Parts Trade~£385.00~i
b Send to each supplier>2 enquiries sent. No money is taken.
@ra.wholesale.orders.buyer|Wholesale enquiries sent|whole|n
l Enquiries::Send again=Sent,Cancel=Cancelled!|WQ-31 · Canal Wholesale~50 cases~Waiting~w|WQ-28 · Maple Parts Trade~10 screens~Accepted~o
@ra.wholesale.fees.buyer|Fee estimates, buying|whole|n
k WQ-28|Goods=£385.00|Our fee (estimate)=£7.70|Delivery=£9.00|About=£401.70
@ra.wholesale.reconcile.buyer|Match what you bought|whole|n
l To match::Matches=Matched,Something is wrong=Reported!|WQ-28~10 ordered · 10 arrived~Check~w
@ra.wholesale.terms.buyer|Payment terms, buying|whole|n
l Terms::Accept=Accepted,Ask for more time=Asked*|Maple Parts Trade~Pay in 14 days~To accept~w
@ra.wholesale.reviews.buyer|Rate a supplier|whole|n
f Feedback>Send>Thank you, feedback sent|Supplier=Maple Parts Trade|Stars=5^4^3^2^1|Words=*Fast and well packed
@ra.wholesale.handoffs.buyer|Handover, buying|whole|n
l Handovers::Got it=Received|WQ-28~By courier · due tomorrow~On its way~i
@ra.wholesale.intake.buyer|Wholesale goods arriving|whole|n
l Notes::Add a note=Saved|WQ-28~10 × OLED screen~Draft~w
@ra.wholesale.inspection.buyer|Check wholesale goods|whole|n
w WQ-28|The number is right~1|Nothing is broken~1|Take photos~0
b Finish the check>Check saved
@ra.wholesale.grnlink.buyer|Link to a purchase order|whole|n
l Link::Link it=Linked|WQ-28~To PO-209~Not linked~w
@ra.wholesale.grnreadiness.buyer|Ready to receive|whole|n
l Checks::Mark ready=Ready|WQ-28~Order linked · space on the shelf~Almost~w
@ra.wholesale.po.readiness|Ready to order|whole|n
l Checks::Mark ready=Ready|WQ-31~Waiting for the supplier~Not yet~w
@ra.wholesale.disputes.buyer|Problems, buying|whole|n
a Report a problem>Send>Problem sent to the supplier|Enquiry=WQ-28|What happened=*2 screens were cracked
@ra.wholesale.tiers.buyer|Prices for bigger orders|whole|n
g OLED screen, iPhone 13|How many;Each|1 to 9;£38.50|10 to 49;£36.00|50 or more;£33.50
@ra.wholesale.application|Become a supplier|whole|n
f Apply>Send application>Application sent. We reply by email.|What you sell=Parts and screens|Orders a week=#20|Postcode=AB1 2CD
@ra.wholesale.catalogue.supplier|What you sell wholesale|whole|n
a Add an item>Send for approval>Sent for approval|Item=iPhone 13 OLED screen|Price each £=#36|Smallest order=#10
l Items::Pause=Paused*|iPhone 13 OLED screen~£36.00 each · from 10~On~o
@ra.wholesale.stock.supplier|Wholesale stock numbers|whole|n
f Change stock>Save>Stock number saved|Item=iPhone 13 OLED screen|In stock=#140
@ra.wholesale.exposure.supplier|Running low, wholesale|whole|n
l Watch::Add stock=@ra.wholesale.stock.supplier|iPhone 13 battery~Asked for 60, you have 40~Short~b
@ra.wholesale.csv.index|Wholesale stock file|whole|n
b Add a file>!file File checked: 98 of 100 lines are fine|Use these numbers>98 stock numbers changed
@ra.wholesale.visibility.index|Who sees your items|whole|n
w Show to|All shops~1|Only shops I invited~0
@ra.wholesale.orders.supplier|Wholesale enquiries in|whole|n
l Enquiries::Accept=Accepted,Say no=Said no!|WQ-33 · Bluebell Phones~20 × batteries~New~w
@ra.wholesale.fees.supplier|Fee estimates, selling|whole|n
k WQ-33|Goods=£262.00|Our fee (estimate)=£5.24|You get about=£256.76
@ra.wholesale.reconcile.supplier|Match what you sold|whole|n
l To match::Matches=Matched|WQ-30~20 sent · 20 confirmed~Check~w
@ra.wholesale.terms.supplier|Payment terms, selling|whole|n
f Your terms>Save terms>Terms saved|Shops pay in=7 days^14 days^30 days|Most credit £=#500
@ra.wholesale.reviews.supplier|What shops say|whole|n
l Feedback::Reply=Reply sent|Pier View Phones~Fast and well packed~5 stars~o
@ra.wholesale.handoffs.supplier|Handover, selling|whole|n
l To send::Mark sent=Sent|WQ-30 · Pier View Phones~20 × batteries~To send~w
@ra.wholesale.disputes.supplier|Problems, selling|whole|n
l Problems::Offer a refund=Offered,Reply=Reply sent|WQ-27~2 screens cracked~Open~b
@ra.wholesale.tiers.supplier|Set prices for bigger orders|whole|n
f OLED screen, iPhone 13>Save prices>Prices saved|1 to 9 £=#38.50|10 to 49 £=#36.00|50 or more £=#33.50
@ra.corporate.index|Company accounts|corp|n
a Add a company>Save company>Company added|Name=Hill Lane School|Contact=Maria Lopez
l Companies::Add devices=Batch started,Call=Called|Hill Lane School~Batch of 24 tablets~14 done~i|Bright Cabs~5 phones~Finished~o
@ra.corporate.finance.register|Company bills ready|corp|n
g Ready to bill|Company;Batch;Devices;Amount|Hill Lane School;C-12;14;£588.00|Bright Cabs;C-11;5;£225.00|=Total;;19;£813.00
@ra.corporate.workload|Company workload|corp|n
h Devices|To do=30~10|Being fixed=42~14|Finished=57~19
@ra.corporate.ageing|Company jobs taking long|corp|n
l Watch::Tell the company=Message saved|Hill Lane School · tablet 9~12 days~Late~b|Hill Lane School · tablet 14~8 days~Watch~w
@ra.corporate.followups|Company follow-ups|corp|n
l To do::Done=Done|Call Maria about the last 10 tablets~Today~To do~w
a Add one>Save>Follow-up saved|What=Send the bill|When=Tomorrow^In a week
@ra.corporate.reminders|Company reminders|corp|n
l Ready to send::Mark sent=Sent,Skip=Skipped*|Hill Lane School: 14 tablets ready~By email~To send~w
@ra.corporate.operations.report|Company report|corp|n
g This month|Company;Received;Finished;Days each|Hill Lane School;24;14;4.2|Bright Cabs;5;5;2.0
@ra.staff|Staff and access|staff|n
c staff
@ra.staff-roles|Staff roles|staff|n
c roles
@ra.w118.access.index|Who can open what|staff|n
c grants
@ra.hours|Clock in and out|staff|n
c clock
@ra.hours.team|Timesheets|staff|n
g This week|Person;Mon;Tue;Wed;Thu;Fri;Sat;Total|Alex Reed;8;8;8;5;0;4;33 h|Jamie Cole;8;8;8;5;0;4;33 h|Kit Lawson;0;8;8;5;0;8;29 h
b Approve the week>Week approved
@ra.hours.productivity|Staff productivity|staff|n
h Repairs finished this month|Jamie Cole=100~74|Alex Reed=42~31|Kit Lawson=38~28
@ra.hours.pay|Staff pay|staff|n
g December|Person;Hours;Rate;Commission;Pay|Alex Reed;142;£12.50;£63.15;£1,838.15|Jamie Cole;150;£13.50;£111.00;£2,136.00|Kit Lawson;121;£12.21;£52.40;£1,529.81
b Mark as paid>Marked as paid. This does not send money.
@ra.hours.activity|Staff activity|staff|n
l Today::Open=>|Alex sold RA-010481~13:55~Sale~i|Jamie moved ticket 2048 to Ready~9:01~Repair~i|Kit changed a price~Yesterday~Price~w
@ra.my.commission|My commission|staff|n
s This month=£63.15;Last month=£71.80
l Earned from::Open=>|RA-010481 · screen~Today~£1.35~i|RA-010471 · screen~Today~£2.10~i
@ra.shop-rules|Shop rules|staff|n
w Rules|Two-step sign-in for everyone~1|Take a deposit for parts over £100~1|Charge a bench fee~0|Managers approve refunds~1
@ra.branches|Branches|set|p
l Branches::Work here=You work here now,Change hours=Hours saved,Call=Called|High Street~9 to 6 · 01632 960141~You are here~o|Market Hall~10 to 5 · 01632 960142~Open~i|Stockroom~Warehouse, not on the website~Warehouse~i
a Add a branch>Create branch>Branch created|Name=Station Road|Address=12 Station Road|Phone=01632 960143
@ra.features.shop|Plugins|set|n
c plugins
@ra.layouts|POS layout|set|n
c layouts
@ra.appearance.index|Appearance|set|n
w Look|Dark at night~0|Bigger letters~0
b Change the colours and buttons>@ra.layouts|Change the logo>!photo
@ra.starter.section|Menu size|set|n
w Menu|Short menu~1|Show every page in the menu~0
@ra.counter.settings|Counter preferences|set|n
w When booking a repair, ask for|Technician~1|IMEI or serial number~1|Quick notes~1
f Usual branch>Save>Saved|Branch=High Street^Market Hall
@ra.hardware|Printers and scanners|set|o
c printers
@ra.hardware.universal.index|Hardware for each branch|set|n
l Hardware::Test it=Test sent,Change=Saved|Receipt printer~High Street · 80 mm~Working~o|Label printer~High Street · Zebra~Working~o|Cash drawer~Opens after cash sales~Working~o|Barcode scanner~This phone's camera~Working~o
@ra.labels|Print labels|set|o
f Labels>Print labels>12 labels sent to the printer|Which=iPhone 13 clear case^New stock today^Repair ticket 2051|How many=#12|Size=50 × 25 mm^40 × 30 mm
@ra.print-agent|Print agent|set|w|It is a small program that runs on a computer in the shop, so it has to be set up there. A phone prints straight to a Bluetooth printer instead.
@ra.desktop.index|Desktop app|set|w|It is the till program for a Windows or Mac computer, so it can only be installed on a computer.
@ra.devices.index|Computer tills|set|n
f Let a new till in>Approve till>Till approved|Code on the till=K7PM-42QX|Branch=High Street^Market Hall
l Tills::Remove=-|Front counter PC~High Street · used today~On~o|Market Hall laptop~Used yesterday~On~o
@ra.tax.settings|VAT settings|set|n
f VAT>Save>VAT settings saved|VAT registered=Yes^No|VAT number=SAMPLE ONLY|Usual rate=20%^5%^0%
@ra.tax.branch.index|VAT for each branch|set|n
w Charge VAT at|High Street~1|Market Hall~1
@ra.notifications.settings|Alerts on this phone|set|o
w Tell me about|New repairs~1|Low stock~1|Trade orders~1|Eva needs a yes~1|New website orders~1
b Show me an alert>New repair: Apple iPhone 13
@ra.sounds.shop|Shop sounds|set|n
w Play a sound for|New repair~1|New website order~1|Website chat~0
@ra.sounds.mine|My sounds|acc|n
w On this phone|Sounds~1|Vibrate~1
@ra.seller-id.settings|Seller ID and photos|set|n
w When you buy a phone from a customer|Ask for photo ID~1|Take a photo of the seller~1
f Keep them for>Save>Saved. They are deleted by themselves after that.|How long=2 years^1 year^3 years
@ra.customer_app.index|Customer app|set|n
f Your shop in the customer app>Send for approval>Sent for approval|Name shown=Northside Repairs|Main branch=High Street^Market Hall
w Show in the app|Repairs~1|Accessories~1
@ra.move|Move from another POS|set|n
s Copied so far=3 of 4 lists
l Lists::Check and save=Saved|Customers~1,204 rows~Saved~o|Tickets~3,310 rows~Saved~o|Products~286 rows~To check~w
n Signing in to the old system and copying from it is done on a computer. You follow it and approve it here.
@ra.migration.index|Check moved records|set|n
e Products, first lines|Line;Name;Price;Check|1;Clear case, iPhone 13;£12.99;Fine|2;USB-C cable;£7.99;Fine|3;Screen S22;£0.00;Price is zero
b Save the good ones>284 products saved
@ra.privacy_lock|Privacy lock|acc|n
w Privacy|Repair Access can't open my shop without my yes~1
@ra.support_access|Let support in|acc|n
l Asked to open your shop::Allow for 1 hour=Allowed for 1 hour,Say no=Said no!|Repair Access support~To fix a printer setting~Waiting~w
@ra.live_support|Live help|acc|n
b Get a code>Code 294 118. Read it to our team.|Stop sharing>Sharing stopped
n Our team can look at the app with you. They can't tap anything.
@ra.help|Help guides|acc|n
l Guides::Read=>|How to take a payment~2 minutes~Guide~i|How to book a repair~3 minutes~Guide~i|How to connect Google Drive~4 minutes~Guide~i
@ra.eva|Eva|acc|n
c eva
@ra.ai-usage|AI use and limits|acc|n
h Used this month|Text chats=34~68 of 200|Talking to Eva=20~6 of 30 minutes|Banners=40~4 of 10
@ra.my.profile|My profile|acc|n
f My details>Save>Profile saved|Name=Sam Taylor|Phone=07700 900150
@ra.account.emails|Sign-in and security|acc|n
k Sign-in|Email=sam@example.co.uk|Two-step sign-in=On|Password changed=3 weeks ago
b Change my password>We emailed you a link|New backup codes>New codes shown once
@ra.account.devices|Signed-in computers|acc|n
l Computers::Sign out=-|Front counter PC~High Street · now~On~o|Home laptop~2 days ago~On~i
@ra.mobile_sessions.index|Signed-in phones|acc|t
l Signed in::Sign out=-|Sam's iPhone~This phone~On~o|Counter phone~Android~On~i
@ra.till-care.pin|My screen PIN|acc|n
n The PIN unlocks the till screen when you change person.
b Change my PIN>!pin
@ra.till_pin.edit|Till PIN|acc|n
n Your PIN for the counter till.
b Change my till PIN>!pin
@ra.plan.index|Plan and billing|acc|n
k Your plan (sample)|Plan=Repair Agent Pro|Next bill=1 January
b Change plan on the website>!web
@ra.subscriptions.index|Subscriptions|acc|n
l Add-ons::Stop next month=Stops next month*|Text messages~Monthly~On~o|Image storage~Monthly~On~o
@ra.direct-debit|How you pay us|acc|n
k Payment|Way=Direct Debit|Bank account=Set up on the website
b Change it on the website>!web
@ra.billing|Bills from Repair Access|acc|n
l Bills::Open=>,Pay on the website=!web|December~Sample~Paid~o|November~Sample~Paid~o
@ra.wallet|Wallet|acc|n
s Balance=£25.00
l Latest::Open=>|Thank you for inviting a shop~12 Dec~£25.00~o
@ra.invite|Invite a shop|acc|n
f Invite>Send invite>Invite sent|Shop=Riverside Repair Hub (sample)|Email=owner@example.co.uk
b Copy my link>Link copied
@ra.services|Services from us|acc|n
l Services::Ask about this=We will call you|Text messages~Pay as you go~See~i|Image storage~Monthly~See~i|Website by our team~One-off~See~i
@ra.store|Websites and apps to buy|acc|n
l For sale::See details=>,Ask about this=We will call you|Shop website~Setup and yearly fee~See~i|Your own branded app~Setup and yearly fee~See~i
@ra.business|Work we do for you|acc|n
l Work::Approve=Approved,Ask for a change=Asked*|New year banner~Ready for you to check~To check~w|Google Ads December~Finished~Done~o
@ra.all-pages|Every page|acc|n
c allpages
@ra.pos|Home|home|p
c home
@ra.spt|Dashboard figures|reports|n
c dashfig
@ra.spt.orders|Orders|desk|n
c desk orders
@ra.spt.app-customers|App customers|desk|n
c desk people
@ra.spt.support-tickets|Support tickets|desk|n
c desk tickets
@ra.spt.delivery-types|Delivery types|desk|n
a Add a delivery type>Add>Added. Customers see it at checkout.|Name=Saturday delivery|Price £=#9.00|How long=By Saturday noon
l Shown at checkout::Edit=Saved,Move up=Moved,Switch off=Off*,Delete=-|Standard delivery~1 to 2 working days~£7.00~o|Express delivery~Same day~£12.00~o
@ra.spt.referrals|Referral program|desk|n
s Friends invited=3;Rewarded=1;Vouchers in use=1;Saved by customers=£8.40
f Reward>Save>Program saved|Status=On^Off|Reward %=#10|Runs out after (days)=#90
l Referrals::Give the reward=Rewarded,Reject=Rejected!|Harbour Phones~Invited by Quayside Phones · code QUAY10~Pending~w|Pier View Phones~Invited by Dock Road Mobiles · code DOCK10~Rewarded~o
@ra.spt.business-verification|New shops to approve|appr|n
c desk verify
@ra.spt.device-logins|New devices to let in|appr|n
c desk logins
@ra.spt.price-lists|Your price lists|prices|n
a New price list>Add>Price list added|Name=Gold|Who it is for=Shops that order every week
l Price lists::See prices=@prices:parts,Rename=Saved,Switch off=Off*,Delete=-|Wholesale~Most approved shops~On~o|Distribution~Larger orders~On~o|VIP~Best customers~On~o|Website~Only for the public website~On~o
@ra.spt.website-pricing|Website prices|prices|n
f Prices the public sees>Save>Saved. The website shows these prices now.|Take them from=Wholesale^Website^Distribution^VIP
b See website prices>@prices:parts:s
@ra.spt.brands|Brands|cat|n
a Add a brand>Add brand>Brand added|Name=Nokia|Shown under=Displays and parts^Displays^Parts
l Brands::Rename=Saved,Move up=Moved,Hide=Hidden*,Delete=-|Apple~Displays and parts~On~o|Samsung~Displays and parts~On~o|Google~Displays and parts~On~o|Huawei~Displays~On~o
@ra.spt.devices|Device families|cat|n
a Add a family>Add>Added|Name=Galaxy Z|Brand=Samsung^Apple^Google^Huawei|Shown under=Displays and parts^Displays^Parts
l Families::Rename=Saved,Move up=Moved,Hide=Hidden*,Delete=-|iPhone~Apple~On~o|iPad~Apple~On~o|Galaxy S~Samsung~On~o|Galaxy A~Samsung~On~o|Pixel~Google~On~o
@ra.spt.models|Models|cat|n
a Add a model>Add model>Model added|Name=iPhone 17e|Family=iPhone^iPad^Galaxy S^Galaxy A^Pixel|Release year=#2026
l Models::Rename=Saved,Change the picture=!photo,Move up=Moved,Hide=Hidden*,Delete=-|iPhone 17~iPhone · 2025~On~o|iPhone 16~iPhone · 2024~On~o|Galaxy S24~Galaxy S · 2024~On~o|Galaxy S22~Galaxy S · 2022~On~o|Pixel 7~Pixel · 2022~On~o
@ra.spt.accessory-categories|Accessory categories|cat|n
a Add a category>Add>Category added|Name=Cables|Words=USB-C and Lightning
l Categories::Rename=Saved,Change the picture=!photo,Hide=Hidden*,Delete=-|Cases~Clear, silicone and tough~On~o|Screen protectors~Tempered glass~On~o|Chargers~Plugs and cables~On~o
@ra.spt.push-notifications|Push notifications|app|n
n Goes to every approved customer who has your app.
a New notification>Send to all customers>Sent to 5 customers|Title=New stock|Message=*iPhone 14 screens are back in stock.
l Sent before::Send again=Sent again|Christmas hours~We are back on Monday 28 December. · 23 Dec~5 people~o|Prices updated~New prices on iPhone 14 screens. · 18 Dec~5 people~o
@ra.spt.app-content|App pages|app|n
l In your app's menu::Edit words=Saved,Hide=Hidden*|Help and support~Contact and questions~On~o|Questions and answers~12 answers~On~o|About us~Your shop~On~o|Terms~Changed 2 Dec~On~o|Privacy~Changed 2 Dec~On~o|Data rules~Changed 2 Dec~On~o|Refunds~Changed 2 Dec~On~o|Returns~Changed 2 Dec~On~o|Cancelling an order~Changed 2 Dec~On~o
@ra.spt.ads|Banner in the app|app|n
n One banner shows at a time.
a Add a banner>Add banner>Banner added|Title=January offer|Opens=iPhone 13 screens^iPhone 14 screens^All accessories
l Banners::Show this one=Showing,Change the picture=!photo,Edit=Saved,Delete=-|New arrivals~Opens iPhone 14 screens~Showing~o|Winter offer~Opens all accessories~Off~i
@ra.spt.users|Dashboard users|staff|n
a Add a user>Send invite>Invite sent|Name=Robin Shaw|Email=robin@example.co.uk|Role=Order manager^Catalogue manager^Viewer
l Users::Change role=Role changed,Switch off=Off*,Remove=-|Sam Taylor~Owner · here now~On~o|Alex Reed~Order manager · today~On~o|Kit Lawson~Catalogue manager · 24 Dec~On~o
@ra.spt.roles|Dashboard roles|staff|n
a New role>Save role>Role saved|Name=Packing|Can use=Orders^Orders and approvals^Prices
l Roles::Edit=Saved,Delete=-|Catalogue manager~29 things allowed~On~o|Order manager~13 things allowed~On~o|Viewer~Can look, not change~On~o
`;
