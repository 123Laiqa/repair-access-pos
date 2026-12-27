// What kind of shop this is. The web POS keeps the same choices under Manage features (retail-repairs, sell-parts, sell-accessories, sell-devices)
// and its "What you mainly sell" setups; the app shows only the pages, words, prices and buttons that match them.
// This file also turns the sample text, written for a shop that does everything, into the same text for the other kinds of shop.
export const TYPES = [
  { key: 'parts', n: 'Parts and accessories', s: 'Sells parts and accessories. No repairs.', mail: 'sam@parts.example.co.uk', dash: 1, rep: 0, phones: 0, parts: 1, acc: 1, to: 'both' },
  { key: 'repair', n: 'Repairs', s: 'Fixes phones for people or for other shops.', mail: 'sam@repairs.example.co.uk', rep: 1, phones: 0, parts: 0, acc: 1, to: 'public' },
  { key: 'phones', n: 'Phones and accessories', s: 'Buys and sells phones. No repairs.', mail: 'sam@phones.example.co.uk', rep: 0, phones: 1, parts: 0, acc: 1, to: 'public' },
  { key: 'mix', n: 'Repairs and sales', s: 'Repairs, phones and accessories.', mail: 'sam@mix.example.co.uk', rep: 1, phones: 1, parts: 0, acc: 1, to: 'public' }];
export const SELLS = [['rep', 'Repairs', 'Booking in, tickets and repair prices'], ['phones', 'Phones', 'Buying from customers and selling'], ['parts', 'Parts', 'Screens, batteries and other parts'], ['acc', 'Accessories', 'Cases, glass and chargers']];
export const SERVES = [['public', 'The public'], ['trade', 'Other shops'], ['both', 'Both']];
// dash: the shop has its own customer app and website, run from the "Old dashboard" of the web POS. Its app starts with only that and the
// everyday till and stock pages (BASE); more holds the other groups of pages it has switched on.
const pick = ({ rep, phones, parts, acc, to, dash = 0, more = {} }) => ({ rep, phones, parts, acc, to, dash, more });
export const K = pick(TYPES[0]);
export const setK = k => Object.assign(K, pick(k));
export const typeOf = () => TYPES.find(t => !t.dash === !K.dash && SELLS.every(([k]) => !t[k] === !K[k]));
export const shopName = () => 'Northside ' + (K.rep ? 'Repairs' : K.parts ? 'Parts' : K.phones ? 'Phones' : 'Accessories');
export const trade = () => K.to !== 'public';

// ---- which pages belong to which shop ---------------------------------------------------
const NEEDS = {
  rep: 'ticket ra.grid.repairs ra.repair-grid ra.price-grid ra.grid.repairs.find ra.catalog2.repairs ra.website.branch_repairs ra.website.repair-offers ra.website-widget ra.trade.jobs ra.trade.directory ra.trade.notifications.index ra.trade.mine',
  phones: 'sellin ra.grid.devices ra.device-pricing ra.sell.index ra.sell.conditions.index ra.buyback.review ra.refurb.index ra.stock-tools.batches ra.seller-id.settings ra.tax.margin.index ra.tax.preflight',
  parts: 'ra.grid.parts', acc: 'ra.grid.accessories ra.accessory.manage ra.accessories-theme',
};
const NEED = Object.fromEntries(Object.entries(NEEDS).flatMap(([k, ids]) => ids.split(' ').map(id => [id, k])));
const ANY = { 'ra.storefront.inbox': 1, 'ra.device-checks': 1 }; // listed under Repairs, but not only for repairs
export const MORE = [['sales', 'Till extras', 'Gift cards, loyalty, estimates, expenses'], ['stock', 'Stock extras', 'Stock grid, requests, supplier files'], ['cust', 'Counter customers', 'Credit accounts, groups, complaints'], ['reports', 'More reports', 'Targets, email reports, VAT review'],
  ['staff', 'Staff tools', 'Clock in, timesheets, pay'], ['web', 'Website tools', 'Pages, themes, delivery, web addresses'], ['msg', 'Messages', 'WhatsApp, email and website chat'], ['mkt', 'Marketing', 'Posts, newsletters, Google ranking'], ['conn', 'Connectors', 'Card machines, accounts, couriers'],
  ['trade', 'Trade tools', 'Invited shops and trade orders'], ['whole', 'Wholesale marketplace', 'Buy from and sell to other suppliers'], ['cat', 'POS catalogue', 'Categories and website listings'], ['set', 'More settings', 'Displays, sounds, moving from another POS, billing']];
const BASE = new Set(`ra.checkout ra.invoices.index ra.returns.index ra.financial ra.payment-methods ra.grid.repairs ra.grid.devices ra.grid.parts ra.grid.accessories ra.repair-grid ra.price-grid ra.device-pricing ra.grid.repairs.find ra.pricing.bulk
  ra.products ra.stock-wizard ra.stock.index ra.stocktake.index ra.damaged-stock.index ra.buying.low ra.buying.suppliers ra.po.index ra.reports ra.reports.all ra.google-drive ra.branches ra.features.shop ra.layouts ra.appearance.index ra.hardware ra.labels ra.tax.settings ra.notifications.settings
  ra.support ra.sounds.mine ra.privacy_lock ra.support_access ra.live_support ra.help ra.eva ra.my.profile ra.account.emails ra.account.devices ra.mobile_sessions.index ra.till-care.pin ra.till_pin.edit ra.plan.index ra.all-pages ra.pos`.split(/\s+/));
const OWN = g => g === 'repairs' || g === 'corp';
// Where a shop pays us stays on the website: Google wants its own billing for software sold inside an app.
const PAYS_US = /^ra\.(plan|subscriptions|billing|direct-debit|services|marketing\.plans|website\.themes)(\.|$)|^ra\.store(\.buy)?$/;
export const has = (id, group) => {
  if (PAYS_US.test(id)) return false;
  if (/^ra\.spt/.test(id)) return !!K.dash;
  if (K.dash && group && !BASE.has(id) && !(OWN(group) && !ANY[id]) && !(NEED[id] && !/trade|web/.test(group)) && !K.more[ANY[id] ? 'web' : group === 'acc' ? 'set' : group]) return false;
  if (id === 'ra.device-checks') return !!(K.rep || K.phones);
  if (NEED[id]) return !!K[NEED[id]];
  return !(group === 'repairs' || group === 'corp') || !!K.rep || !!ANY[id];
};

// ---- words ------------------------------------------------------------------------------
// [when, find, put], used in this order, so a longer text goes before a shorter one inside it.
const noRep = () => !K.rep, noParts = () => !K.parts && !K.rep, noPhones = () => !K.phones;
const WORDS = [
  [() => K.dash, 'Trade orders~1|', 'New app orders~1|New shops to approve~1|New devices to let in~1|Support tickets~1|'],
  [trade, 'Hannah Cole and H. Cole', 'Quayside Phones and Quayside Phones Ltd'], [trade, 'Hannah', 'Quayside'], [trade, 'Quayside Cole', 'Quayside Phones'], [trade, 'Omar Rashid', 'Dock Road Mobiles'], [trade, 'Omar', 'Dock'], [trade, 'Megan Price', 'Station Mobiles'], [trade, 'Megan', 'Station'],
  [trade, 'Hill Lane School', 'Bluebell Phones'], [trade, 'Bright Cabs', 'Pier View Phones'], [trade, 'Corner Dental', 'Lantern Phones'],

  [noRep, '|Website orders and requests|repairs|', '|Website orders|web|'], [noRep, '|IMEI checks|repairs|', '|IMEI checks|stock|'], [noRep, 'Website customer tickets', 'Website customer messages'], [noRep, /My tickets|\bTickets::Reply/g, m => (m[0] === 'M' ? 'My requests' : 'Messages::Reply')],
  [noRep, 'Link for ticket 2047', 'Link for order W-309'], [noRep, 'For ticket 2050', 'For a customer'], [noRep, 'Repair insurance', 'Shop voucher'], [noRep, 'Tablet care plan', 'Monthly stock order'], [noRep, 'Phone cover for 5 drivers', '5 cases and chargers'], [noRep, 'Screen cover plan', '10 screen protectors'], [noRep, 'Till support', 'Charger restock'],
  [noRep, '10 tablet screens · £420.00', '10 iPhone 13 screens · £420.00'], [noRep, 'Laptop battery · £66.00', '2 iPhone 13 batteries · £66.00'], [noRep, 'iPhone 14 back glass · £129.00', '10 clear cases · £129.00'], [noRep, 'What you will do=*Replace 10 cracked tablet screens', 'What they want=*10 iPhone 13 screens'],
  [noRep, 'What they want=5 phone screens', 'What they want=5 iPhone 13 screens'], [noRep, '5 phone screens · call back today', '5 iPhone 13 screens · call back today'], [noRep, 'MacBook battery price', 'Galaxy S22 screen price'], [noRep, '3 tablets~Estimate sent', '20 cases~Estimate sent'],
  [noRep, 'l To do::Done=Done,Text the customer=Text sent|Unlock a phone~Samsung A54 · Kofi · £15.00~Waiting~w|', 'l To do::Done=Done,Text the customer=Text sent|'], [noRep, 'What=Phone unlock^Bill payment^Special order|Details=Samsung S21, network A', 'What=Special order^Bill payment|Details=Galaxy S21 back glass, black'],
  [noRep, 'Find the repair or sale>Start claim>Claim started. It is linked to the first repair.|Receipt or ticket=2043|What is wrong=Sound is quiet again|What to do=Repair again^Swap^Refund', 'Find the sale>Start claim>Claim started. It is linked to the first sale.|Receipt=RA-010466|What is wrong=Lines on the display|What to do=Swap^Refund'],
  [noRep, 'Ticket 2031 · Lewis~Ear speaker · 30 days left~Repair again~w', 'RA-010402 · Lewis~iPhone 13 battery · 30 days left~Swap~w'], [noRep, 'Suggest a case with a screen', 'Suggest a protector with a case'],
  [noRep, 'Fit a screen protector~£3.00|Data transfer~£15.00|Unlock check~£5.00|Bench fee~£20.00', 'Next day delivery~£6.50|Gift wrap~£2.00|Carrier bag~£0.10'], [noRep, 'Name=Clean charging port|Price £=#10.00', 'Name=Same day courier|Price £=#10.00'],
  [noRep, '5% off repairs', '5% off cases'], [noRep, 'Win a £50 repair voucher', 'Win a £50 shop voucher'], [noRep, 'Parking for a home visit', 'Parking for a delivery'], [noRep, 'after parts;', 'after stock;'], [noRep, 'Repairs a day=9', 'Sales a day=23'],
  [noRep, 'Repairs=58~58%|Phones=24~24%|Accessories=18~18%', () => (K.parts ? 'Parts=71~71%|Accessories=29~29%' : 'Phones=62~62%|Accessories=38~38%')], [noRep, 'Repairs not collected, every Monday', 'Orders not collected, every Monday'],
  [noRep, 'Which=Repairs^Phones^Accessories', 'Which=Parts^Phones^Accessories'], [noRep, 'iPhone 13 screen: £89.99 to £94.99', 'iPhone 13 clear case: £12.99 to £13.99'], [noRep, '=@prices:repairs,Use at', () => (K.parts ? '=@prices:parts,Use at' : '=@prices:acc,Use at')], [noRep, ';Repairs=1,240 prices', ''],
  [noRep, 'Screen lifted after a week', 'Wrong case in the parcel'], [noRep, 'Repair again^Refund^Not sure yet', 'Swap^Refund^Not sure yet'], [noRep, 'After each collection', 'After each sale'], [noRep, 'Only when the repair is paid', 'Only when the bill is paid'], [noRep, 'Ravi: post-in repair', 'Ravi: do you post today?'],
  [noRep, 'Copy bookings to a calendar', 'Copy deliveries to a calendar'], [noRep, 'Repair bookings in your calendar', 'Deliveries in your calendar'], [noRep, 'Payment links for repairs', 'Payment links by text'], [noRep, 'Repair payment links', 'Payment links'], [noRep, 'Chats and repair updates', 'Chats and order updates'], [noRep, 'Repair updates by text', 'Order updates by text'],
  [noRep, 'Your iPhone 13 is booked in', 'Your order W-311 is packed'], [noRep, 'Your iPhone 12 is ready', 'Your order W-309 is ready'], [noRep, 'How much for an iPhone 14 Pro back glass?', () => (K.parts ? 'How much for 10 iPhone 13 screens?' : 'Do you have an iPhone 15 clear case?')], [noRep, 'Is my iPad ready?', 'Is my order ready?'],
  [noRep, 'Name=repairs|Ends', 'Name=orders|Ends'], [noRep, 'Repair is ready~Used for ticket updates', 'Order is ready~Used for website orders'], [noRep, 'Used for repair quotes', 'Used for estimates'], [noRep, 'Do you fix laptops?', 'Do you have Pixel 7 cases?'], [noRep, 'Asked about posting a phone', 'Asked about delivery'],
  [noRep, 'iPhone repair near me', () => (K.parts ? 'iPhone parts near me' : 'iPhone cases near me')], [noRep, 'Laptop repair~', 'Phone chargers~'], [noRep, '~iPhone repair~', '~iPhone cases~'], [noRep, 'Same day iPhone screens at High Street', 'New cases are in at High Street'], [noRep, 'Same day iPhone screens', 'New cases are in'], [noRep, 'Screen offer banner', 'Case offer banner'], [noRep, 'Before and after: iPad', 'New chargers'],
  [noRep, 'Same day screen repair', 'New cases this week'], [noRep, 'New year, new screen', 'New year offer'], [noRep, '10% off all screen repairs until', '10% off all cases until'], [noRep, 'Screen repair, iPhone 13=£95', 'Clear case, iPhone 13=£14'], [noRep, 'Free glass with every screen', 'Free glass with every case'], [noRep, 'Same day repair~Facebook', 'Next day delivery~Facebook'],
  [noRep, 'Riverside Repair Hub', 'Riverside Mobiles'], [noRep, 'Fixwell Mobile', 'Partwell Mobile'], [noRep, 'show a before and after photo', 'show what is new this week'], [noRep, '"phone repair" near you', () => (K.parts ? '"phone parts" near you' : '"phone shop" near you')], [noRep, 'phone repair near me;4;2,140;96|iphone screen repair;6;1,310;41|laptop repair;11;820;12', () => (K.parts ? 'phone parts near me;4;2,140;96|iphone 13 screen;6;1,310;41|phone chargers;11;820;12' : 'phone shop near me;4;2,140;96|iphone 13 case;6;1,310;41|phone chargers;11;820;12')],
  [noRep, 'Repair bench~High Street', 'Counter~High Street'], [noRep, 'Repair time=Most repairs the same day', 'Delivery=Next day before 6 PM'], [noRep, 'Post a phone to us £=#8.00|Collect from home £=#10.00|Fix at my address £=#15.00', 'Next day £=#6.50|Same day courier £=#12.00'], [noRep, 'Delivery and visit charges', 'Delivery charges'],
  [noRep, 'Address=repairs.example.co.uk', 'Address=shop.example.co.uk'], [noRep, 'Heading=Phone broken? We fix it today.|Button=Book a repair|Terms=*Pay when you collect', () => (K.parts ? 'Heading=Phone parts, next day.|Button=Shop now|Terms=*Order before 4 PM' : 'Heading=Cases and chargers for every phone.|Button=Shop now|Terms=*Order before 4 PM')],
  [noRep, 'Repairs~1|Buy~1|Sell your phone~1|Trade parts~0', () => 'Buy~1|Sell your phone~1|Trade parts~' + (K.parts ? 1 : 0)], [noRep, 'MacBook Air repair;Hillside Tech;Sent;Being fixed;£120.00|', ''], [noRep, 'iPhone 12 board;', '5 × tempered glass;'],
  [noRep, '|Person;Sales;Repairs;Commission|', '|Person;Sales;Bills;Commission|'], [noRep, 'h Repairs finished this month', 'h Bills made this month'], [noRep, 'Jamie moved ticket 2048 to Ready~9:01~Repair~i', 'Jamie packed order W-309~9:01~Order~i'], [noRep, 'Before=In progress|After=Ready', 'Before=To pack|After=Packed'], [noRep, 'RA-010481 · screen', 'RA-010481 · 2 items'], [noRep, 'RA-010471 · screen', 'RA-010471 · 3 items'],
  [noRep, 'Take a deposit for parts over £100~1|Charge a bench fee~0', 'Take a deposit for orders over £100~1'], [noRep, 'When booking a repair, ask for|Technician~1|IMEI or serial number~1|Quick notes~1', 'At checkout, ask for|Customer~0|Quick notes~1'], [noRep, 'New repair: Apple iPhone 13', 'New website order W-311'], [noRep, '^Repair ticket 2051', ''],
  [noRep, 'Tickets~3,310 rows', 'Bills~3,310 rows'], [noRep, 'How to book a repair', 'How to add stock'], [noRep, 'k Book a repair|1=Tap Book a repair on Home.|2=Choose the device and what needs fixing.|3=Choose the customer.|4=Check it and tap Confirm booking.\nb Try it>@ra.fast_repair', 'k Add stock|1=Open Stock, then + Add stock.|2=Scan the barcode or type the name.|3=Type how many and the price.|4=Tap Add to stock.\nb Try it>@ra.stock-wizard'], [noRep, '@ra.help#How to book', '@ra.help#How to add'],
  [noRep, 'Pay when you collect', 'Order before 4 PM'], [noRep, 'New repairs~1', 'New orders~1'], [noRep, 'New repair~1|New website order~1', 'New website order~1'], [noRep, 'k Take a payment|1=Tap Buy and sell, then Buy.', 'k Take a payment|1=Tap New sale.'], [noRep, 'Repairs~1|Accessories~1', () => (K.parts ? 'Parts~1|Accessories~1' : 'Phones~1|Accessories~1')],
  [noRep, '"r":"Technician"', '"r":"Cashier"'], [noRep, 'Person;Sales;Repairs;Commission', 'Person;Sales;Bills;Commission'],
  [noRep, 'How much is a screen?', () => (K.parts ? 'How much is a screen?' : 'How much is a case?')],
  [noRep, /Northside Repairs/g, () => shopName()],

  [noPhones, 'What is it=Accessory^Part^Phone', () => (K.parts ? 'What is it=Accessory^Part' : 'What is it=Accessory')], [noPhones, 'Which=Parts^Phones^Accessories', 'Which=Parts^Accessories'], [noPhones, 'Which=Repairs^Phones^Accessories', 'Which=Repairs^Accessories'], [noPhones, 'Repairs=58~58%|Phones=24~24%|Accessories=18~18%', 'Repairs=76~76%|Accessories=24~24%'],
  [noPhones, '|Buy: take a sale|', '|New sale|'], [noPhones, 'Refund as credit^Goodwill^Trade-in', 'Refund as credit^Goodwill'], [noPhones, 'From a trade-in, 20 Dec', 'Goodwill, 20 Dec'], [noPhones, 'VAT on margin sales=£412.10|', ''], [noPhones, 'Phones for sale~1|', ''], [noPhones, 'Sell your phone~1|', ''], [noPhones, '|Sell your phone~1', ''], [noPhones, 'Buy phones>@ra.wholesale.marketplace.home|', ''],
  [noPhones, 'Devices and models~24 for sale~Done~o|', ''], [noPhones, 'Buy prices>@prices:buy', () => (K.parts ? 'Part prices>@prices:parts' : 'Accessory prices>@prices:acc')], [noPhones, 'What=Used iPhones', () => (K.parts ? 'What=OLED screens' : 'What=Clear cases')], [noPhones, '~Used phones~', '~Cases and chargers~'], [noPhones, '|10 × iPhone 12, grade B~Canal Wholesale~£1,450.00~i', '|20 × USB-C charger~Canal Wholesale~£78.00~i'],
  [noPhones, 'k Take a payment|1=Tap Buy and sell, then Buy.', 'k Take a payment|1=Tap New sale.'],
  [noParts, /iPhone 1[35] screen, OLED|iPhone 13 OLED screen|OLED screen, iPhone 13|iPhone 13 screens?(?=[|~·:\s£])/g, 'Smart watch, 40 mm'], [noParts, /iPhone 13 batter(y|ies)/g, 'Power bank, 10,000 mAh'], [noParts, 'Galaxy S22 screen', 'Tablet stand'], [noParts, 'SCR-IP13-OL', 'WATCH-40'], [noParts, 'BAT-IP13', 'POWER-10K'], [noParts, 'SCR-S22', 'STAND-TAB'], [noParts, 'BAT-IP12', 'POWER-5K'], [noParts, 'BAT-IP11', 'POWER-20K'], [noParts, 'SCR-IP12-OL', 'WATCH-44'],
  [noParts, 'iPhone 12 battery', 'Power bank, 5,000 mAh'], [noParts, 'iPhone 11 battery', 'Power bank, 20,000 mAh'], [noParts, 'iPhone 12 screen, OLED', 'Smart watch, 44 mm'], [noParts, 'iPhone batteries', 'Power banks'], [noParts, 'Drawer 1~Screens', 'Drawer 1~Smart watches'], [noParts, 'iPhone 5 battery', 'iPhone 5 case'],
  [noParts, 'ScreenWorks~Screens', 'ScreenWorks~Watches'], [noParts, 'ScreenWorks', 'Watchworks'], [noParts, 'City Parts~Batteries and parts', 'City Supplies~Power banks'], [noParts, 'City Parts', 'City Supplies'], [noParts, /(\d+) × batteries/g, '$1 × power banks'], [noParts, /OLED screens?/g, m => (m.endsWith('s') ? 'Smart watches' : 'Smart watch')], [noParts, ';Batteries;', ';Power;'], [noParts, "Search suppliers' parts", 'Search supplier items'], [noParts, 'Part=Smart', 'Item=Smart'], [noParts, 'Lines on the display', 'It does not charge'], [noParts, 'lines on the display', 'does not charge'],
  [noParts, 'What is it=Accessory^Part^Phone', 'What is it=Accessory^Phone'], [noParts, 'What is it=Accessory^Part', 'What is it=Accessory'], [noParts, 'Which=Parts^', 'Which='], [noParts, 'Buy parts and accessories', 'Buy accessories'], [noParts, 'Maple Parts Trade', 'Maple Mobile Trade'], [noParts, 'Parts and screens~', 'Cases and chargers~'], [noParts, 'iPhone 15 Pro back glass', 'iPhone 15 Pro clear case'], [noParts, 'Cost of parts and stock', 'Cost of stock'], [noParts, 'back glass, black', 'case, black'],
  [noParts, 'WQ-28 · Maple Mobile Trade~10 screens', 'WQ-28 · Maple Mobile Trade~10 smart watches'], [noParts, '2 screens were cracked', '2 watches do not charge'], [noParts, '2 screens cracked', '2 watches do not charge'], [noParts, 'What you sell=Parts and screens', 'What you sell=Cases and chargers'], [noParts, 'Screen S22', 'Tablet stand'],
  [noParts, '"cat":"Parts"', '"cat":"Power and watches"'],
];
export const fitText = s => WORDS.reduce((t, [when, a, b]) => (when() ? (typeof a === 'string' ? t.split(a).join(typeof b === 'function' ? b() : b) : t.replace(a, b)) : t), s);

// Lines about work this shop does not do. Anything matching is left out.
const REP = /repair(?!\s?(access|agent))|(?<!support )\btickets?\b|technician|\bbench\b|diagnos/i;
const PHONE = /trade-in|second-hand|\bIMEI|phones bought|iPhone \d+( Pro)?( Max)?, \d+ ?GB|^Galaxy S21|^Phones\b|^Buying a phone/i;
const PART = /^Parts\b/;
export const fits = s => !((!K.rep && REP.test(s)) || (!K.phones && PHONE.test(s)) || (!K.parts && !K.rep && PART.test(s)));
