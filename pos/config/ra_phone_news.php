<?php

// What is new for phone traders, newest first: [heading, words, route, the tick a manager needs]. Add to the top when something is released.
return [
    'December 2026' => [
        ['Returns with accessories', 'Give back a price for each phone, take accessories back, and turn a return into a swap.', 'ra.phones.returns', null],
        ['Add stock faster', 'A known IMEI or barcode fills in the details. Accessories go in with the phones.', 'ra.phones.add', 'stock_in'],
        ['Favourites on the till', 'Star the products you sell most. They show above the others.', 'ra.checkout', null],
        ['Send it straight after a sale', 'Print, email or WhatsApp the invoice from the page that opens.', 'ra.accounts.sales', null],
        ['Receipts for payments', 'Print or send a receipt for a payment on an account.', 'ra.accounts.ledger', 'accounts'],
        ['Labels for accessories', 'Tick many items and print their labels together.', 'ra.phones.other', null],
        ['Rename makes, models and grades', 'Change a name once and every phone you have shows it.', 'ra.phones.names', 'prices'],
        ['Help guides', 'Short steps for each part of the phone menu.', 'ra.help', null],
        ['Stock against orders', 'See what is available, what is promised and what is left, and set the lowest number to keep of each model.', 'ra.phones.levels', null],
        ['Your own places', 'Name your own places, such as Upstairs, and move phones there by scanning.', 'ra.phones.names', null],
        ['Trade prices', 'Give each kind of phone a trade price. Bulk sales can start from it.', 'ra.phones.rates', 'prices'],
        ['Returns', 'Split the money, keep some back, and send the paper by email or WhatsApp.', 'ra.phones.returns', null],
        ['Profit by week, month and year', 'Sales, costs and running costs side by side.', 'ra.accounts.profit', 'owner'],
        ['Trade-ins', 'Accessories, a seller discount, split payment and ID pictures in one page.', 'ra.phones.tradein', 'stock_in'],
        ['Your logo', 'Put your logo, bank details and terms on your papers.', 'ra.accounts.wording', 'accounts'],
    ],
];
