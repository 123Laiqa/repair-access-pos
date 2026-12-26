// The sample shop's own customer app and website: orders, approvals, app customers, price lists and tickets.
// The same sections as the "Old dashboard" in the web POS (pos/app/Services/Spt/RaSptDashboard.php). Every name here is made up.
export const LISTS = [['w', 'Wholesale', 0.8], ['d', 'Distribution', 0.75], ['v', 'VIP', 0.72], ['s', 'Website', 1]];
export const listName = k => LISTS.find(l => l[0] === k)[1];
export const ORDER_ST = ['Pending', 'Processing', 'Shipped', 'Delivered', 'Cancelled'], TICKET_ST = ['Open', 'In progress', 'Resolved', 'Closed'];
export const DESK = {
  orders: [
    { id: 'A-1048', n: 'Dock Road Mobiles', when: 'Today 1:42 PM', st: 'Pending', pay: 'Paid', how: 'Apple Pay', send: 'Express, same day', fee: 12, items: [['iPhone 13 screen, OLED', 5, 71.99], ['iPhone 13 battery', 10, 35.99]] },
    { id: 'A-1047', n: 'Quayside Phones', when: 'Today 12:15 PM', st: 'Pending', pay: 'Paid', how: 'Card', send: 'Standard, 1 to 2 days', fee: 7, items: [['iPhone 14 screen, OLED', 2, 79.99], ['iPhone 13 tempered glass', 20, 7.99]] },
    { id: 'A-1046', n: 'Station Mobiles', when: 'Today 10:03 AM', st: 'Pending', pay: 'Pending', how: 'Not paid yet', send: 'Standard, 1 to 2 days', fee: 7, items: [['iPhone 13 charging port', 6, 17.59]] },
    { id: 'A-1045', n: 'Pier View Phones', when: '24 Dec 4:40 PM', st: 'Processing', pay: 'Paid', how: 'Google Pay', send: 'Standard, 1 to 2 days', fee: 7, items: [['Galaxy S22 screen', 1, 111.99], ['USB-C charger, 20W', 12, 11.99]] },
    { id: 'A-1044', n: 'Bluebell Phones', when: '24 Dec 11:20 AM', st: 'Shipped', pay: 'Paid', how: 'Card', send: 'Standard, 1 to 2 days', fee: 7, items: [['iPhone 13 back glass, black', 8, 15.19]] },
    { id: 'A-1043', n: 'Dock Road Mobiles', when: '23 Dec 3:05 PM', st: 'Delivered', pay: 'Paid', how: 'Card', send: 'Express, same day', fee: 12, items: [['iPhone 13 screen, OLED', 10, 71.99]] },
    { id: 'A-1042', n: 'Station Mobiles', when: '22 Dec 9:30 AM', st: 'Cancelled', pay: 'Failed', how: 'Card', send: 'Standard, 1 to 2 days', fee: 7, items: [['iPhone 14 battery', 3, 37.59]] }],
  verify: [
    { n: 'Lantern Phones', own: 'Ana Lind, director', mail: 'ana@lantern.example.co.uk', ph: '07700 900161', ad: '4 Canal Street, Sampletown', type: 'Phone shop', when: 'Today 11:08 AM', st: 'Pending' },
    { n: 'Corner Mobile Store', own: 'Theo Banks, manager', mail: 'theo@corner.example.co.uk', ph: '07700 900162', ad: '18 Mill Lane, Sampletown', type: 'Retail store', when: 'Today 9:21 AM', st: 'Pending' },
    { n: 'Bluebell Phones', own: 'Ivy Hart, admin', mail: 'ivy@bluebell.example.co.uk', ph: '07700 900163', ad: '2 Hill Road, Sampletown', type: 'Retail store', when: '18 Dec', st: 'Accepted', list: 'w' },
    { n: 'Pier View Phones', own: 'Cal Moss, director', mail: 'cal@pierview.example.co.uk', ph: '07700 900164', ad: '9 Pier Road, Sampletown', type: 'Phone shop', when: '11 Dec', st: 'Accepted', list: 'd' }],
  logins: [
    { n: 'Quayside Phones', mail: 'hello@quayside.example.co.uk', dev: 'iPhone', when: 'Today 1:20 PM', exp: '28 Dec 1:20 PM', st: 'Pending' },
    { n: 'Station Mobiles', mail: 'shop@station.example.co.uk', dev: 'Android phone', when: 'Today 8:55 AM', exp: '28 Dec 8:55 AM', st: 'Pending' },
    { n: 'Dock Road Mobiles', mail: 'office@dockroad.example.co.uk', dev: 'iPad', when: '21 Dec', exp: '23 Dec', st: 'Approved' },
    { n: 'Pier View Phones', mail: 'cal@pierview.example.co.uk', dev: 'Android phone', when: '14 Dec', exp: '16 Dec', st: 'Expired' }],
  people: [
    { n: 'Dock Road Mobiles', mail: 'office@dockroad.example.co.uk', ph: '07700 900122', ver: 'Approved', list: 'v', off: '5% off', on: 1 },
    { n: 'Quayside Phones', mail: 'hello@quayside.example.co.uk', ph: '07700 900111', ver: 'Approved', list: 'w', off: '', on: 1 },
    { n: 'Station Mobiles', mail: 'shop@station.example.co.uk', ph: '07700 900155', ver: 'Approved', list: 'w', off: '', on: 1 },
    { n: 'Pier View Phones', mail: 'cal@pierview.example.co.uk', ph: '07700 900164', ver: 'Approved', list: 'd', off: '£10 off', on: 1 },
    { n: 'Bluebell Phones', mail: 'ivy@bluebell.example.co.uk', ph: '07700 900163', ver: 'Approved', list: 'w', off: '', on: 0 },
    { n: 'Lantern Phones', mail: 'ana@lantern.example.co.uk', ph: '07700 900161', ver: 'Pending', list: '', off: '', on: 1 },
    { n: 'Corner Mobile Store', mail: 'theo@corner.example.co.uk', ph: '07700 900162', ver: 'Pending', list: '', off: '', on: 1 },
    { n: 'Harbour Phones', mail: 'team@harbour.example.co.uk', ph: '07700 900165', ver: 'Not submitted', list: '', off: '', on: 1 }],
  tickets: [
    { id: 'T-0009', n: 'Quayside Phones', subj: 'One screen has a line on it', st: 'Open', when: '25 minutes ago', wait: 1, talk: [['them', 'One of the iPhone 14 screens has a green line. Can you swap it?']] },
    { id: 'T-0008', n: 'Station Mobiles', subj: 'Can I add to my order?', st: 'In progress', when: 'Today 9:40 AM', talk: [['them', 'Can I add 5 batteries to A-1046?'], ['you', 'Yes. Please pay for the order first and we will add them.']] },
    { id: 'T-0007', n: 'Pier View Phones', subj: 'Copy of my invoice', st: 'Closed', when: '19 Dec', talk: [['them', 'Please send the invoice for A-1031.'], ['you', 'Sent to your email.'], ['them', 'Thank you.']] }],
  changes: [{ n: 'iPhone 14, OLED screen', s: 'Wholesale, App', was: '£82.99', now: '£78.39', when: 'Today 9:12 AM' }, { n: 'iPhone 13, Battery', s: 'Distribution, Web', was: '£34.99', now: '£33.74', when: '24 Dec' }, { n: 'iPhone 16, Clear case', s: 'Website, Web', was: '£14', now: '£12', when: '23 Dec' }],
  figures: { Week: ['£5,433', 'up 6%', '7', '114', '24', [['Mon', 57, '£842'], ['Tue', 74, '£1,105'], ['Wed', 88, '£1,310'], ['Thu', 100, '£1,489'], ['Sat', 46, '£687']]], Month: ['£17,410', 'up 8%', '21', '402', '96', [['1 to 7 Dec', 70, '£3,980'], ['8 to 14 Dec', 82, '£4,620'], ['15 to 21 Dec', 100, '£5,610'], ['22 to 26 Dec', 57, '£3,200']]], Year: ['£186,200', 'up 14%', '140', '4,310', '1,020', [['Jan to Mar', 74, '£40,100'], ['Apr to Jun', 80, '£43,300'], ['Jul to Sep', 90, '£48,900'], ['Oct to Dec', 100, '£53,900']]] },
  best: [['iPhone 13 screen, OLED', 100, '64 sold'], ['iPhone 13 battery', 80, '51 sold'], ['iPhone 13 tempered glass', 59, '38 sold'], ['iPhone 14 screen, OLED', 45, '29 sold']],
};
