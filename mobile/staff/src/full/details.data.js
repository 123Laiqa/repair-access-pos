// What opens when someone taps Open, Read or See on a line. Same format as pages.data.js.
// "@page" is used for every line of that page; "@page#Start of the name" for one line.
export default `
@ra.financial
k Till report|Opened=9:02 by Alex Reed|Closed=18:05 by Alex Reed|Opening cash=£100.00|Cash sales=£232.00|Cash out=£20.00|Should be in the till=£312.00|Counted=£312.00|Difference=£0.00
@ra.financial#Wed
k Till report|Opened=9:03 by Kit Lawson|Closed=18:02 by Kit Lawson|Opening cash=£100.00|Cash sales=£188.50|Cash out=£20.00|Should be in the till=£268.50|Counted=£263.50|Difference=£5.00 short
f Say what happened>Save note>Note saved with this report|Note=*£5 change given twice at lunch
@ra.w98.operations.index
c worklist
@ra.diagnostics.index
k Failed|Speaker=No sound from the bottom speaker|Face ID=Not working
k Passed (28)|Screen and touch=Pass|Battery health=86%|Cameras=Pass|Microphone=Pass|Wi-Fi and Bluetooth=Pass|Charging=Pass
b Book a repair>@ra.fast_repair
@ra.diagnostics.index#Pixel
k Passed (30)|Screen and touch=Pass|Battery health=91%|Cameras=Pass|Speakers=Pass|Microphone=Pass|Fingerprint=Pass|Charging=Pass
@ra.aftercare.templates
k What the customer reads|1=We repair your device with care, but data can be lost during a repair.|2=Please back up your device before you leave it with us.|3=We are not responsible for data that is lost.
b Send to sign>Sent to the customer display
@ra.aftercare.templates#Water
k What the customer reads|1=Water damage can get worse over time, even after a repair.|2=We clean and test the device, but we cannot promise it will keep working.|3=There is no warranty on water damage repairs.
b Send to sign>Sent to the customer display
@ra.w101.devices.index
l Repairs on this device::See the bill=@ra.invoices.index|Screen replacement~12 Dec 2026 · Jamie Cole · £89.99~Collected~o|Battery~3 May 2026 · Jamie Cole · £44.99~Collected~o
b Book a repair>@ra.fast_repair
@ra.device-checks
k Check report|Lost or stolen=No|Blocked by a network=No|Money still owed=No|Checked=Today 11:40 by Alex Reed
b Buy this phone>@sellin
@ra.device-checks#Ends 0102
k Check report|Lost or stolen=Reported stolen, 4 Nov 2026|Blocked by a network=Yes, all UK networks|Checked=Yesterday by Kit Lawson
n Do not buy this phone. Keep the report in case the police ask for it.
@ra.stock-tools.places
g Kept here|Item;SKU;How many|iPhone 13 battery;BAT-IP13;1|iPhone 12 battery;BAT-IP12;6|iPhone 11 battery;BAT-IP11;9
b Count this place>@ra.stocktake.index
@ra.stock-tools.places#Drawer
g Kept here|Item;SKU;How many|iPhone 13 screen, OLED;SCR-IP13-OL;6|iPhone 12 screen, OLED;SCR-IP12-OL;2
b Count this place>@ra.stocktake.index
@ra.stock-tools.places#Wall
g Kept here|Item;SKU;How many|iPhone 13 clear case;CASE-IP13-CL;18|Galaxy A54 case, black;CASE-A54-BK;7|Silicone case, mixed;CASE-SIL;20
b Count this place>@ra.stocktake.index
@ra.retail.index
b Categories>@ra.category.manager|Brands and models>@ra.catalog2.library|Accessories>@ra.accessory.manage|Buy prices>@prices:buy
@ra.sell.index
w We buy these|iPhone 17~1|iPhone 16~1|iPhone 15~1|iPhone 14~1|iPhone 13~1|Galaxy S22~0
b Change what you pay>@prices:sell|Trade-in conditions>@ra.sell.conditions.index
@ra.customer-groups
l Customers in this group::Take out of the group=-|Bright Cabs~5 phones~~i|Corner Dental~3 tablets~~i
a Add a customer>Add>Added to the group|Customer=Hill Lane School
@ra.hub.customer_services
k Conversation|You, Thursday=Can I add a second till at Market Hall?|Repair Access, yesterday=Yes. Open Computer tills, type the code on the new till and choose the branch.
f Reply>Send>Reply sent|Message=*Thank you, that worked.
@ra.research
k This week|New ads=2|Posts=3|Screen repair, iPhone 13=£95|Google stars=4.6
l Latest ads::Save the idea=Saved|Free glass with every screen~Facebook · Tuesday~New~w|Same day repair~Facebook · Monday~New~w
@ra.growth
k Price (sample)|Setup=£99.00|Each month=£149.00|Shortest time=3 months
b Ask for it>Asked. We will call you.
@ra.website.themes
c themepreview
@ra.website.hub
n This step is already filled in with your shop's details.
b Website details>@ra.website.settings.site|Themes>@ra.website.themes|Web addresses>@ra.website.domains|Customer emails>@ra.website.customer-emails
@ra.spt.website
c themepreview
@ra.corporate.index
g Devices|Device;Problem;Stage|Tablet 1;Cracked screen;Finished|Tablet 2;Cracked screen;Being fixed|Tablet 3;Not charging;To do
@ra.hours.activity
k What happened|Who=Alex Reed|When=Today 13:55|Where=High Street, front counter|Before=iPhone 13 screen, £94.99|After=iPhone 13 screen, £89.99
@ra.hours.activity#Jamie
k What happened|Who=Jamie Cole|When=Today 9:01|Where=High Street|Before=In progress|After=Ready
@ra.hours.activity#Alex
k What happened|Who=Alex Reed|When=Today 13:55|Where=High Street, front counter|Sale=RA-010481, Hannah Cole|Total=£89.99, card
@ra.my.commission
k How it was worked out|Sale=£89.99|Your rate=1.5%|You earned=£1.35|Paid with=December pay
@ra.my.commission#RA-010471
k How it was worked out|Sale=£139.99|Your rate=1.5%|You earned=£2.10|Paid with=December pay
@ra.help
k Take a payment|1=Tap Buy and sell, then Buy.|2=Tap the items, or scan them.|3=Tap Take payment and choose how they pay.|4=Print, email or text the receipt.
b Try it>@ra.checkout
@ra.help#How to book
k Book a repair|1=Tap Book a repair on Home.|2=Choose the device and what needs fixing.|3=Choose the customer.|4=Check it and tap Confirm booking.
b Try it>@ra.fast_repair
@ra.help#How to connect
k Connect Google Drive|1=Open Connectors.|2=Tap Google Drive and Sheets.|3=Sign in to Google and say yes.|4=Your reports open in your own Drive.
b Try it>@ra.google-drive
@ra.billing
k Bill (sample)|Plan=Repair Agent Pro|Paid by=Direct Debit|Paid on=1st of the month
b Email me a copy>Emailed to sam@example.co.uk
@ra.wallet
k Wallet entry|What=Thank you for inviting a shop|When=12 Dec 2026|Amount=£25.00|Use it for=Your next bill
@ra.store
k What you get (sample)|Setup=We build it with your logo and prices|Time=About 2 weeks|Setup price=£299.00|Each year=£120.00
b Ask about this>We will call you
`;
