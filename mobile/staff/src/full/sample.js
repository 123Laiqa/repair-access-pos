import { K, fitText, fits } from './kind';
import { DESK, LISTS } from './desk.data';

// A made-up shop. Nobody here is a real customer, and no number works. Used until the screens are connected to the POS.
const PR = (id, n, sku, code, cat, price, cost, q, imei) => ({ id, n, sku, code, cat, price, cost, q, imei });

export const PRODUCTS = [PR(1, 'iPhone 13, 128GB, Midnight, Grade A', 'PH-IP13-128', '', 'Phones', 26900, 19500, [3, 1], 1),
  PR(2, 'iPhone 13 screen, OLED', 'SCR-IP13-OL', '5060000000024', 'Parts', 8999, 3850, [6, 2]),
  PR(3, 'iPhone 13 battery', 'BAT-IP13', '5060000000031', 'Parts', 4499, 1420, [1, 4]),
  PR(4, 'iPhone 13 clear case', 'CASE-IP13-CL', '5060000000048', 'Cases', 1299, 210, [18, 9]),
  PR(5, 'iPhone 13 tempered glass', 'GLASS-IP13', '5060000000055', 'Protectors', 999, 85, [24, 12]),
  PR(6, 'Galaxy S22 screen', 'SCR-S22', '5060000000062', 'Parts', 13999, 8600, [0, 1]),
  PR(7, 'Galaxy A54 case, black', 'CASE-A54-BK', '5060000000079', 'Cases', 1299, 190, [7, 3]),
  PR(8, 'USB-C charger, 20W', 'CHG-20W', '5060000000086', 'Chargers', 1499, 390, [11, 5]),
  PR(9, 'USB-C to Lightning cable', 'CAB-CL-1M', '5060000000093', 'Chargers', 999, 160, [2, 14]),
  PR(10, 'Galaxy S21, 128GB, Grade B', 'PH-S21-128', '', 'Phones', 18900, 9500, [1, 0], 1),
  PR(11, 'iPhone 14 screen, OLED', 'SCR-IP14-OL', '5060000000109', 'Parts', 9999, 4400, [8, 3]), PR(12, 'iPhone 14 battery', 'BAT-IP14', '5060000000123', 'Parts', 4699, 1560, [12, 5]), PR(13, 'iPhone 13 charging port', 'PORT-IP13', '5060000000130', 'Parts', 2199, 640, [9, 2]),
  PR(14, 'iPhone 13 back glass, black', 'GLASSB-IP13-BK', '5060000000147', 'Parts', 1899, 520, [7, 4]), PR(15, 'iPhone 13 rear camera', 'CAM-IP13', '5060000000154', 'Parts', 5499, 2380, [4, 1]), PR(16, 'Silicone case, iPhone 15', 'CASE-IP15-SI', '5060000000161', 'Cases', 1799, 290, [15, 6])];
const MORE_PARTS = [11, 12, 13, 14, 15, 16]; // only in a shop that sells parts

export const CUSTOMERS = [['Hannah Cole', '07700 900111', 2, '£184.98'],
  ['Omar Rashid', '07700 900122', 3, '£512.00'],
  ['Chloe Marsh', '07700 900133', 1, '£44.99'],
  ['Daniel West', '07700 900144', 1, '£0.00'],
  ['Megan Price', '07700 900155', 2, '£97.50'],
  ['Hill Lane School', '01632 960155', 24, '£1,940.00']].map((c, id) => ({ id, n: c[0], ph: c[1], v: c[2], sp: c[3] }));

export const STATUS = ['Booked in', 'Diagnosing', 'Awaiting approval', 'Waiting for parts', 'In progress', 'Ready', 'Completed', 'Cancelled'];

export const PRICES = {
  repairs: { cols: ['OLED', 'LCD screen', 'Battery', 'Back glass', 'Charging port', 'Rear camera', 'Front camera', 'Speaker', 'Water damage'], rows: [['iPhone 17 Pro Max', 320, '', 99, 169, 109, 179, 109, 85, 'q'],
  ['iPhone 17 Pro', 299, '', 95, 159, 105, 169, 105, 85, 'q'],
  ['iPhone 17', 249, 159, 85, 129, 89, 139, 95, 75, 'q'],
  ['iPhone 16 Pro', 259, 169, 85, 135, 95, 139, 89, 75, 'q'],
  ['iPhone 16', 199, 129, 79, 119, 85, 109, 79, 65, 'q'],
  ['iPhone 15', 179, 115, 75, 99, 79, 99, 75, 65, 'q'],
  ['iPhone 14', 159, 99, 69, 95, 75, 95, 69, 59, 'q'],
  ['iPhone 13', 149, 90, 45, 89, 69, 89, 65, 55, 'q']] },
  buy: { cols: ['Grade A', 'Grade B', 'Grade C'], rows: [['iPhone 17, 256 GB', 669, 629, 569],
  ['iPhone 17, 512 GB', 779, 729, 659],
  ['iPhone 16, 128 GB', 509, 479, 429],
  ['iPhone 16, 256 GB', 559, 519, 469],
  ['iPhone 15, 128 GB', 399, 375, 349],
  ['iPhone 14, 128 GB', 329, 299, 269],
  ['iPhone 13, 128 GB', 269, 245, 215]] },
  sell: { cols: ['Excellent', 'Good', 'Fair', 'Faulty'], rows: [['iPhone 17, 256 GB', 430, 395, 345, 'q'],
  ['iPhone 17, 512 GB', 500, 455, 395, 'q'],
  ['iPhone 16, 128 GB', 380, 350, 295, 'q'],
  ['iPhone 16, 256 GB', 425, 390, 335, 'q'],
  ['iPhone 15, 128 GB', 300, 275, 230, 120],
  ['iPhone 14, 128 GB', 215, 195, 160, 85],
  ['iPhone 13, 128 GB', 170, 150, 120, 60]] },
  parts: { cols: ['OLED screen', 'LCD screen', 'Battery', 'Back glass', 'Charging port', 'Rear camera', 'Front camera', 'Speaker'], rows: [['iPhone 17', 189.99, '', 59.99, 34.99, 29.99, 89.99, 44.99, 19.99],
  ['iPhone 16', 159.99, 69.99, 54.99, 29.99, 27.99, 79.99, 39.99, 17.99],
  ['iPhone 15', 119.99, 54.99, 49.99, 24.99, 24.99, 69.99, 34.99, 15.99],
  ['iPhone 14', 99.99, 44.99, 46.99, 21.99, 22.99, 59.99, 29.99, 14.99],
  ['iPhone 13', 89.99, 39.99, 44.99, 18.99, 21.99, 54.99, 27.99, 13.99],
  ['Galaxy S24', 169.99, '', 34.99, 19.99, 17.99, 64.99, 24.99, 12.99],
  ['Galaxy S22', 139.99, '', 29.99, 16.99, 14.99, 49.99, 19.99, 11.99],
  ['Pixel 7', 109.99, '', 27.99, 'q', 16.99, 'q', 21.99, 11.99]] },
  acc: { cols: ['Clear case', 'Silicone case', 'Tough case', 'Wallet case', 'Tempered glass'], rows: [['iPhone 17', 15, 20, 25, 25, 12],
  ['iPhone 16', 12, 18, 22, 22, 10],
  ['iPhone 15', 12, 18, 20, 20, 10],
  ['iPhone 14', 12, 15, 20, 18, 10],
  ['iPhone 13', 13, 15, 18, 18, 10]] },
};

export const CONN = [['Google', [['Google Drive and Sheets', 'Reports, prices and stock as sheets', 'ra.google-drive', 1],
  ['Google Calendar', 'Repair bookings in your calendar', 'ra.google-calendar', 0],
  ['Google Business Profile', 'Your listing and posts', 'ra.seo.google', 1],
  ['Google Ads', 'Clicks and spend', 'ra.marketing.campaigns', 0],
  ['Analytics and Search Console', 'Website visitors', 'ra.seo.insights', 0]]],
  ['Social media', [['Facebook', 'Posts and messages', '', 1],
  ['Instagram', 'Posts', '', 1],
  ['TikTok', 'Posts', '', 0]]],
  ['Payments and card machines', [['SumUp', 'Card machine at the till', 'ra.terminals', 1],
  ['Worldpay', 'Card machine at the till', 'ra.terminals', 0],
  ['Stripe', 'Online cards and Tap to Pay', 'ra.stripe.settings', 0],
  ['Dojo', 'Card machine at the till', 'ra.terminals', 0],
  ['Square', 'Card machine at the till', 'ra.terminals', 0],
  ['PayPal', 'Repair payment links', 'ra.paypal', 0],
  ['Klarna', 'Pay later links', '', 0],
  ['Clearpay', 'Pay in 4 links', '', 0]]],
  ['Messages and calls', [['WhatsApp Business', 'Chats and repair updates', 'ra.whatsapp', 0],
  ['Text messages', 'Repair updates by text', 'ra.sms', 1],
  ['Aircall', 'Who is calling', '', 0],
  ['Mailchimp', 'Newsletter list', '', 0],
  ['Klaviyo', 'Newsletter list', '', 0]]],
  ['Accounts', [['Xero', 'Daily sales summary', 'ra.accounting.index', 0],
  ['QuickBooks', 'Daily sales summary', 'ra.accounting.index', 0],
  ['Sage', 'Daily sales summary', 'ra.accounting.index', 0]]],
  ['Delivery', [['Royal Mail', 'Postage labels', 'ra.royal-mail.settings', 0],
  ['Parcel2Go', 'Compare couriers', 'ra.parcel2go', 0],
  ['ShipStation', 'Tracking numbers', 'ra.shipstation', 0]]],
  ['Shops and checks', [['WooCommerce', 'Stock and orders', 'ra.woocommerce', 0],
  ['Shopify', 'Stock, prices and orders', 'ra.marketplaces', 0],
  ['IMEI checks', 'Lost, stolen or blocked', 'ra.device-checks', 0],
  ['Zapier and Make', 'Send events to other apps', '', 0]]]];

export const STAFF = [{ id: 1, n: 'Alex Reed', r: 'Manager', on: false }, { id: 2, n: 'Kit Lawson', r: 'Cashier', on: false }, { id: 3, n: 'Jamie Cole', r: 'Technician', on: false }];

export const TICKETS = [[2051, 'iPhone 13', 'Hannah', 'Booked in', '', 'Cracked screen', 8999, 1],
  [2050, 'Galaxy S22', 'Omar', 'Waiting for parts', 'Jamie Cole', 'Black screen', 13999, 2],
  [2048, 'iPhone 12', 'Chloe', 'Ready', 'Jamie Cole', 'Battery drains fast', 4499, 0],
  [2047, 'iPad 9th Gen', 'Daniel', 'Awaiting approval', 'Jamie Cole', 'Not charging', 6500, 0],
  [2045, 'Pixel 7', 'Megan', 'In progress', 'Jamie Cole', 'Rear camera glass', 5500, 1],
  [2043, 'iPhone 11', 'Lewis', 'Ready', 'Jamie Cole', 'No sound on calls', 3999, -1]].map(t => ({ id: t[0], d: t[1], c: t[2], s: t[3], a: t[4], f: t[5], q: t[6], due: t[7], ev: [[t[3], 'Today', t[4] || 'Alex Reed']] }));

export const WEEK = [['Mon', 57, '£842'], ['Tue', 74, '£1,105'], ['Wed', 88, '£1,310'], ['Thu', 100, '£1,489'], ['Sat', 46, '£687']];
const money = p => '£' + (p / 100).toFixed(2);
export const REPORTS = [['profit', 'Profit and loss', 'Money', 0, 'Line;Amount', ['Sales after VAT;£17,410.20', 'Cost of parts and stock;-£8,120.40', 'Gross profit;£9,289.80', 'Rent and bills;-£1,142.10', 'Staff pay;-£5,503.96', '=Left;£2,643.74']],
  ['revenue', 'Revenue by day', 'Money', 1, 'Day;Sales;Taken;Credits;After credits;VAT included', ['Mon 21 Dec;19;£842.10;£0.00;£842.10;£121.40', 'Tue 22 Dec;23;£1,104.55;£12.99;£1,091.56;£160.80', 'Wed 23 Dec;27;£1,310.00;£0.00;£1,310.00;£190.20', 'Thu 24 Dec;31;£1,488.75;£44.99;£1,443.76;£208.30', 'Sat 26 Dec;14;£687.45;£0.00;£687.45;£99.70', '=Total;114;£5,432.85;£57.98;£5,374.87;£780.40']],
  ['payments', 'Money by payment type', 'Money', 0, 'Paid by;Payments;Taken;Refunded;Left', ['Cash;38;£904.20;£12.99;£891.21', 'Card;61;£3,820.15;£44.99;£3,775.16', 'Online card;11;£588.50;£0.00;£588.50', 'Bank transfer;4;£120.00;£0.00;£120.00', '=Total;114;£5,432.85;£57.98;£5,374.87']],
  ['transactions', 'Every sale and refund', 'Money', 0, 'When;What;Reference;How;Branch;By;Amount', ['26 Dec 13:55;Sale;RA-010481;Card;High Street;Alex;£89.99', '26 Dec 12:31;Sale;RA-010480;Cash;High Street;Alex;£9.99', '26 Dec 11:30;Sale;RA-010479;On account;High Street;Sam;£120.00', '24 Dec 16:02;Refund;RA-010441;Cash;High Street;Alex;-£12.99']],
  ['tills', 'Till sessions', 'Money', 0, 'Opened;Branch;By;Closed;Start cash;Expected;Counted;Difference', ['24 Dec 9:01;High Street;Alex;18:05;£100.00;£312.00;£312.00;£0.00', '23 Dec 9:03;High Street;Kit;18:02;£100.00;£268.50;£263.50;-£5.00']],
  ['expenses', 'Expenses', 'Money', 0, 'Category;Entries;Spent;VAT to claim;Before VAT', ['Rent;1;£850.00;£0.00;£850.00', 'Bills;3;£214.30;£35.70;£178.60', 'Supplies;5;£64.20;£10.70;£53.50', '=Total;9;£1,128.50;£46.40;£1,082.10']],
  ['items', 'Sales by item', 'Sales', 0, 'Item;SKU;Sold;Returned;Sales;Cost;Profit;Margin', ['iPhone 13 clear case;CASE-IP13-CL;41;1;£433.00;£84.00;£349.00;81%', 'iPhone 13 tempered glass;GLASS-IP13;38;0;£316.35;£32.30;£284.05;90%', 'USB-C charger, 20W;CHG-20W;22;0;£274.80;£85.80;£189.00;69%']],
  ['types', 'Sales by type', 'Sales', 0, 'Type;Sold;Sales;Cost;Profit;Margin', ['Repairs;133;£10,098.00;£3,904.00;£6,194.00;61%', 'Phones;16;£4,178.00;£3,210.00;£968.00;23%', 'Accessories;142;£1,690.00;£402.00;£1,288.00;76%']],
  ['sources', 'How customers found you', 'Sales', 0, 'Heard from;New customers;Bought;Their sales', ['Google;44;39;£4,120.00', 'Walked past;27;25;£1,310.00', 'A friend;18;17;£1,980.00']],
  ['repairs', 'Repairs', 'Repairs', 1, 'Ticket;Booked in;Device;Work;Status;Technician;Price;Parts cost', TICKETS.map(t => `#${t.id};${t.id > 2047 ? '26' : '24'} Dec;${t.d};${t.f};${t.s};${t.a || 'Nobody yet'};${money(t.q)};${money(Math.round(t.q * .4))}`)],
  ['parts', 'Parts used', 'Repairs', 0, 'Part;SKU;Repairs;Used;Cost', ['iPhone 13 screen, OLED;SCR-IP13-OL;18;18;£693.00', 'iPhone 13 battery;BAT-IP13;21;21;£298.20']],
  ['stock', 'Stock value', 'Stock', 1, 'Category;Products;Units;Value at cost;Value at selling price', ['Phones;12;19;£3,410.00;£4,905.00', 'Parts;148;612;£9,240.00;£21,800.00', 'Cases;62;540;£1,080.00;£6,900.00', '=Total;222;1171;£13,730.00;£33,605.00']],
  ['adjustments', 'Stock changes', 'Stock', 0, 'When;Product;Change;Why;By;Branch', ['24 Dec 15:10;USB-C charger, 20W;-1;Counted wrong;Alex;High Street', '22 Dec 10:20;iPhone 13 battery;+20;Goods received;Sam;High Street']],
  ['tradeins', 'Phones bought in', 'Stock', 0, 'Bought;Device;Branch;Paid by;Paid;Sold for;Profit', ['14 Dec;iPhone 12, 64GB;High Street;Cash;£120.00;;', '9 Dec;iPhone 11, 64GB;High Street;Bank;£85.00;£149.00;£53.33']],
  ['commissions', 'Staff commission', 'Staff', 1, 'Person;Sales;Repairs;Commission', ['Alex Reed;£4,210.00;31;£63.15', 'Jamie Cole;£880.00;74;£111.00', 'Kit Lawson;£2,040.00;28;£52.40']]].map(r => ({ id: r[0], n: r[1], g: r[2], drive: !!r[3], cols: r[4].split(';'), rows: r[5].map(x => x.split(';')) }));

// ---- the same shop as another kind ----------------------------------------------------
// Everything above is written for a shop that does it all. This puts the matching sample into the same lists, fresh each time.
const LIVE = { DESK, PRODUCTS, CUSTOMERS, PRICES, CONN, STAFF, TICKETS, REPORTS }, RAW = JSON.stringify(LIVE);
export const priceTabs = () => [K.rep && ['repairs', 'Repairs'], K.phones && ['buy', 'Buy'], K.phones && ['sell', 'Sell'], K.parts && ['parts', 'Parts'], K.acc && ['acc', 'Accessories']].filter(Boolean);
export function loadSample() {
  const D = JSON.parse(fitText(RAW)), G = { Phones: K.phones, Parts: K.parts || K.rep, 'Power and watches': 1 };
  D.PRODUCTS = D.PRODUCTS.filter(p => (G[p.cat] ?? K.acc) && (K.parts || !MORE_PARTS.includes(p.id)));
  D.PRODUCTS.forEach(p => { p.trade = Math.round(p.price * 0.8); });
  if (!K.rep) D.TICKETS = [];
  D.REPORTS = D.REPORTS.filter(r => (K.rep || !['repairs', 'parts'].includes(r.id)) && (K.phones || r.id !== 'tradeins'));
  D.REPORTS.forEach(r => { r.rows = r.rows.filter(x => fits(x[0])); });
  const sum = r => { const T = r.rows.pop(); r.rows.push(T.map((v, i) => { if (!i) return v; const t = r.rows.reduce((a, x) => a + +String(x[i]).replace(/[£,]/g, ''), 0); return v[0] === '£' ? '£' + t.toLocaleString('en-GB', { minimumFractionDigits: 2 }) : String(t); })); };
  sum(D.REPORTS.find(r => r.id === 'stock'));
  if (!K.rep) D.REPORTS.find(r => r.id === 'commissions').cols[2] = 'Bills';
  if (!K.rep && !K.phones) D.CONN.forEach(g => { g[1] = g[1].filter(x => x[2] !== 'ra.device-checks'); });
  if (K.parts) D.REPORTS.find(r => r.id === 'items').rows.unshift(['iPhone 13 screen, OLED', 'SCR-IP13-OL', '64', '2', '£5,579.38', '£2,387.00', '£3,192.38', '57%'], ['iPhone 13 battery', 'BAT-IP13', '51', '0', '£2,294.49', '£724.20', '£1,570.29', '68%']);
  const types = D.REPORTS.find(r => r.id === 'types'); if (K.parts) types.rows.unshift(['Parts', '118', '£9,640.00', '£4,310.00', '£5,330.00', '55%']);
  ['repairs', 'parts', 'acc'].forEach(k => { D.PRICES[k + ':trade'] = { cols: D.PRICES[k].cols, rows: D.PRICES[k].rows.map(r => r.map((v, i) => (i && typeof v === 'number' ? Math.round(v * 80) / 100 : v))) }; }); // the "Trade" list: 20% under shop prices
  if (K.dash) ['repairs', 'parts', 'acc'].forEach(k => LISTS.forEach(([l, , f]) => ['web', 'app'].forEach(ch => { D.PRICES[`${k}:${l}:${ch}`] = { cols: D.PRICES[k].cols, rows: D.PRICES[k].rows.map(r => r.map((v, i) => (i && typeof v === 'number' ? Math.round(v * f * (ch === 'app' ? 98 : 100)) / 100 : v))) }; }))); // a web and an app price on each list
  Object.keys(LIVE).forEach(k => { if (Array.isArray(LIVE[k])) LIVE[k].splice(0, LIVE[k].length, ...D[k]); else Object.assign(LIVE[k], D[k]); });
}
loadSample();
