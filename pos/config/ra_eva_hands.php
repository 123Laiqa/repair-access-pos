<?php

// Eva works the POS during a call (owner, 25 Dec 2026). Blank means nobody. Address patterns are matched whole.
// The Claude and ChatGPT connectors follow the same lists (owner, 31 Dec 2026), read through App\Services\AgentPro\HandsRules. A change here changes all of them.
return [
    'shops' => (string) env('RA_EVA_HANDS_SHOPS', ''),

    // Saves that go ahead without a tap: checks, previews, unfinished sales, timers and marking things as read.
    // Everything that is not listed here or under 'spoken' or 'everyday' waits for the person's tap on Yes, including anything new.
    'routine' => [
        '/pos/eva/(alerts|reminders|remembers)', // the person's own reminders and alert switches, and what she remembers for the shop
        '/pos/checkout/(amount-due|imei-check|drafts)',
        '/pos/checkout/phone-prices', '/pos/phones/grid-prices/check', // these only look prices up
        '/pos/.*/(preview|columns)', '/pos/prices/search/[a-z]+/ask', '/pos/stock/add/check', '/pos/parcel2go/quote', '/pos/price-lists/quote',
        '/pos/repair-calculator', '/pos/repair-tools/[0-9]+/(timer|comments)',
        // One price at a time in the price sheets: she says it back and it saves (owner, 25 Dec 2026). Filling many at once still needs the tap.
        '/pos/grids/repairs/cell', '/pos/grids/devices/(price|cell)', '/pos/grids/accessories/price', '/pos/price-grid/cell', '/pos/prices/[a-z0-9]+/cell',
        '/pos/notifications/read-all', '/pos/repair-notifications/[^/]+/read', '/pos/customer-complaint-notifications/read',
        '/pos/reports/view/[^/]+/star', '/pos/dashboard/layout',
    ],

    // The addresses above that save one price. Eva hears the price said, so she saves it; an assistant that types (Claude, ChatGPT) asks for a yes first.
    'one_price' => ['/pos/grids/repairs/cell', '/pos/grids/devices/(price|cell)', '/pos/grids/accessories/price', '/pos/price-grid/cell', '/pos/prices/[a-z0-9]+/cell'],

    // Prices and products: she says what will be saved, and the person's spoken go-ahead is enough (owner, 26 Dec 2026). One go-ahead covers the
    // whole job. Deleting never counts. An old dashboard App price tells every app user, so she always asks once before it (owner, 26 Dec 2026, for SPT).
    'spoken' => [
        '/pos/prices/[a-z0-9]+/(live|fill|column)', '/pos/prices/accessories/(item/[0-9]+|find)',
        '/pos/grids/(repairs|devices)/fill', '/pos/price-grid/(fill|product)', '/pos/repair-prices', '/pos/price-lists/[0-9]+/items',
        '/pos/products(/[0-9]+)?', '/pos/catalog/products(/[0-9]+)?', '/pos/catalog-manager/(buy|sell)(/[0-9]+)?', '/pos/catalog-manager/accessories/manage(/[0-9]+)?',
        '/pos/app-management/spt/do/(product-edit|prices-set)/[^/]+',
    ],

    // Everyday records: the same, her question and a spoken yes (owner, 26 Dec 2026). Still a tap: payments, refunds, deleting and messages to
    // customers. A repair's status can email the customer, stock counts and expenses are money, so none of those are here. New addresses need the tap.
    'everyday' => [
        '/pos/repairs(/fast/new)?', '/pos/repairs/[0-9]+/technician', '/pos/repair-tools/[0-9]+/(details|due|pin)', '/pos/ticket-sections/[0-9]+/check',
        '/pos/customers(/[0-9]+)?', '/pos/customer-devices', '/pos/estimates(/[0-9]+(/book)?)?', '/pos/leads(/[0-9]+(/notes)?)?',
        '/pos/hours/clock', '/pos/stock-location', '/pos/purchase-orders/[0-9]+/expected-delivery',
    ],
    // Boxes that send the customer something, or say they agreed to it. With one of these ticked an everyday save needs the tap again.
    'tells_customer' => ['booking_email_receipt', 'repair_status_consent', 'marketing_opt_in'],

    // Never pressed by Eva, even with a tap: sign-in, staff security, what the shop pays us, and keys to other services.
    'person_only' => [
        '/pos/ai-feature-chat/service/(preview|[^/]+/(confirm|review))', // Only the owner may prepare or submit an Eva service ticket.
        '/(account|login|logout|admin|two-factor|password)(/.*)?', '/pos/(lock|unlock|change-person|my-pin)', '/pos/devices/.*',
        '/pos/staff/[^/]+/(reset-two-step|permanent)', '/pos/staff/rules/two-step', '/pos/customers/[^/]+/erase', '/pos/customer-service-access/.*',
        '/pos/settings/plan/.*', '/pos/subscriptions/.*', '/pos/billing/.*', '/pos/wallet/.*', '/pos/support-access/.*',
        '/pos/settings/(stripe|paypal|pay-later/.*|card-terminals.*)', '/pos/stripe-settings/.*', '/pos/integrations/.*',
        '/pos/connected-apps(/.*)?', // who is connected to Claude or ChatGPT, and the Yes cards for them: no assistant may answer its own card
        '/pos/shop-jobs/.*', '/pos/logins/.*', '/pos/(shutdown|settings/privacy-lock)(/.*)?', '/reopen', '/close-or-reopen', '/pos/browser-assist.*', '/pos/live-help.*', '/pos/(update|move|migration)(/.*)?', '/pos/eva(/(?!alerts$|reminders$|remembers$).*)?', '/pos/agent/.*', '/pos/my-emails/(eva|[0-9]+/send)', '/pos/marketing/sell/eva', '/pos/bought-devices/.*', '/pos/seller-photo/.*',
        // Old dashboard: these message every app user, turn someone away or can't be undone. Editing (with an id) needs the tap only.
        '/pos/app-management/spt/do/((brand|device|model|product|category)-delete/.*|product-save|broadcast|reorder|customer-status/.*|device-reject/.*)',
        '/pos/app-management/spt/(copy-to-pos|sync|website)/.*',
    ],
];
