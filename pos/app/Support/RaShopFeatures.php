<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RaShopFeatures
{
    public const DEFAULT_PLAN = 1;
    public const DEFINITIONS = [
        'retail-repairs' => ['name' => 'Retail repairs', 'description' => 'Repair tickets, booking, diagnostics and technician workflows.'],
        'retail-buyback' => ['name' => 'Device In / customer buyback', 'description' => 'Record devices purchased from customers and review their intake history.'],
        'retail-checkout' => ['name' => 'Device Out / checkout', 'description' => 'Sell stock, record a tender and issue receipts.'],
        'retail-accessories' => ['name' => 'Sell accessories shortcut', 'description' => 'Show the dedicated accessories checkout entry point.'],
        'retail-returns' => ['name' => 'Returns and refunds', 'description' => 'Return inspections, refunds, credit notes and exchanges.'],
        'retail-till' => ['name' => 'Till and financial reports', 'description' => 'Cash sessions, closing, financial review and Z reports.'],
        'retail-stock' => ['name' => 'Stock and inventory', 'description' => 'Inventory, branch counts, transfers, adjustments and stock reports.'],
        'retail-procurement' => ['name' => 'Suppliers and purchase orders', 'description' => 'Purchase orders, goods receiving and supplier returns.'],
        'retail-catalogue' => ['name' => 'Catalogue management', 'description' => 'Categories, models, repair services and product setup.'],
        'retail-customers' => ['name' => 'Customer directory', 'description' => 'Customer records and shop customer devices.'],
        'retail-support' => ['name' => 'Retail support', 'description' => 'Shop support and customer support inboxes.'],
        'retail-trade' => ['name' => 'Trade repair services', 'description' => 'Trade repair marketplace and provider workflows.'],
        'retail-corporate' => ['name' => 'Corporate repairs', 'description' => 'Corporate accounts, contracts and work batches.'],
        'retail-wholesale' => ['name' => 'Wholesale marketplace', 'description' => 'Wholesale product/order and supplier tools.'],
        'retail-website' => ['name' => 'Website management', 'description' => 'Shop website, content, domains and merchandising settings.'],
        'retail-hardware' => ['name' => 'Hardware integrations', 'description' => 'Counter scanner, printer and hardware settings.'],
        'growth-centre' => ['name' => 'Business Growth Centre', 'description' => 'Choose Soft Access services (AI Plan, Human Plan or AI + Human Plan), see prices and agreements, and request work. Available when your plan includes it.'],
        'retail-vat' => ['name' => 'VAT controls', 'description' => 'VAT review, VAT settings and branch VAT screens. Switching off hides and locks these controls only: your saved tax settings keep applying to sales, and past invoices keep their tax.'],
        'royal-mail' => [
            'name' => 'Royal Mail Click & Drop',
            'description' => 'Connect your shipping account to see its postal services. Switching this off pauses access and keeps your connection.',
        ],
        'repair-packaging' => [
            'name' => 'Postal repair packaging',
            'description' => 'Record customer requests for a box or envelope and confirm when the branch posts it. Switching off pauses packaging work and keeps its history.',
        ],
        'website-order-alerts' => [
            'name' => 'Website order alerts',
            'description' => 'Show staff their unread collection orders from Buy and Accessories. Each staff member can turn on sound for their browser. Pausing alerts keeps orders and read history.',
        ],
        'website-customer-receipts' => [
            'name' => 'Website customer confirmations',
            'description' => 'Email customers after a collection order, trade-in request or repair booking. Switching off keeps the website open and preserves your email settings.',
        ],
        'website-merchandising' => [
            'name' => 'Buy homepage selections',
            'description' => 'Choose which Buy products appear in the two homepage collections. Turning this off restores automatic collections and keeps your saved selections.',
        ],
        'shared-catalogue' => [
            'name' => 'Shared device catalogue',
            'description' => 'Let staff browse published models and let owners and managers add them to the shop. Existing shop models and photos stay available in the device library.',
        ],
        'retail-customer-app' => [
            'name' => 'Retail customer app (5G Connect pilot)',
            'description' => 'Give customers app access to this pilot shop’s catalogue, pay-at-store orders, trade-ins, repair bookings and account history. Switching off preserves customer records and website access.',
        ],
        'damaged-stock' => ['name' => 'Damaged and expired stock', 'description' => 'Log broken, faulty or expired items against the supplier they came from. They stay on record and never go back into stock you can sell. Switching off hides the list and keeps every record.'],
        'stock-requests' => [
            'name' => 'Stock requests',
            'description' => 'Branches ask the main branch for stock. The main branch approves and sends it, and it shows as in transit until the receiving branch confirms it arrived. Switching off stops new requests; stock already on the way can still be received.',
        ],
        'stock-warehouses' => [
            'name' => 'Warehouse branches',
            'description' => 'Mark a branch as a warehouse so other branches can request stock from it. A warehouse cannot be the main branch.',
        ],
        'stock-requests-peer' => [
            'name' => 'Requests between branches',
            'description' => 'Let branches request stock from any other branch, not only the main branch or a warehouse. The branch that holds the stock approves.',
        ],
        'sound-alerts' => [
            'name' => 'Sound alerts',
            'description' => 'Play a short sound for new website orders and repair bookings, stock requests, repair updates, complaints and trade jobs. You set defaults for the shop and each branch; each person can mute or change their own. On-screen alerts work the same either way.',
        ],
        'gift-cards' => [
            'name' => 'Gift cards',
            'description' => 'Sell and reload gift cards at the till and take them as payment. Any amount left stays on the card, and refunds for a gift card sale can go back to the card. Switching off stops new cards and redemptions; balances are kept.',
        ],
        'trade-credit' => [
            'name' => 'Trade credit',
            'description' => 'Sell on account to customers you approve: set payment terms and a credit limit, see what each customer owes and when it is due, print statements and take part payments. Switching off stops new sales on account; balances and payments are kept.',
        ],
        'loyalty-points' => [
            'name' => 'Loyalty points',
            'description' => 'Customers earn points on till sales and can use them to pay. Refunds take back the points earned and give back points that were used. Switching off stops earning and using points; balances are kept.',
        ],
        'ai-usage' => [
            'name' => 'AI use and limits',
            'description' => 'A page for owners and managers showing how much of the AI package is used and left for text, voice and videos, with a short explanation of how the AI works. It does not buy or switch on any AI.',
        ],
        'all-pages' => [
            'name' => 'All pages list and customer sources',
            'description' => 'One screen listing every page the signed-in person can open, with a search box, and your own answers for how customers found you. If you switch this off, the standard answers come back and customers keep the source they have.',
        ],
        'account-tools' => [
            'name' => 'Account menu and shop rules',
            'description' => 'Till money, your own profile and commission in the account menu, a grid of apps and setup progress in the top bar, commission rates by type of sale, a suggested repair deposit, and a rule asking cashiers and technicians to use two-step sign-in. If you switch this off, a sign-in rule you set stays in force until you switch it back on and change it.',
        ],
        'staff-roles' => [
            'name' => 'Named staff roles',
            'description' => 'Make roles of your own, such as Saturday staff, by starting from Manager, Cashier or Technician and leaving out what those people should not open. If you switch this off, people keep the limits of the role they have.',
        ],
        'staff-commissions' => [
            'name' => 'Staff sales commissions',
            'description' => 'Pay staff a percentage of what they sell. The rate at the time of sale is kept, returns take back the commission on the refunded share, and totals are reported per employee and pay period.',
        ],
        'till-extras' => [
            'name' => 'Till extras',
            'description' => 'Quick items, bill payments, phone unlocking, special orders and repair tickets as buttons on the till, with a list of what is still to do. The till only records these: you pay the bill, order the part or send the unlock yourself. Take bill payments only if you are allowed to, for example as a provider\'s agent.',
        ],
        'till-care' => [
            'name' => 'Till setup and screen lock',
            'description' => 'Count the drawer by notes and coins, name your tills, lock the screen when nobody is using it, let staff take over a till with their own PIN, suggest add-on products, find a warranty from the till and keep back a restocking fee. Owners and managers always sign in with their password and code. Switching off keeps past counts and agreed fees.',
        ],
        'stock-tools' => [
            'name' => 'Stock tools',
            'description' => 'See what your stock is worth, choose the columns on your products list, check stock changes before they are saved, keep a history of product and price changes, set up the boxes and rows where stock is kept, and refurbish devices in batches.',
        ],
        'ticket-sections' => [
            'name' => 'Ticket sections',
            'description' => 'More on each repair ticket: what the customer left with the device, one check before and after the repair, money and parts, a move to another branch and links to the other ticket pages. Staff can drag, open and close the sections.',
        ],
        'ticket-tools' => [
            'name' => 'Ticket extras',
            'description' => 'Your own ticket statuses and colours, rush jobs, a due-date calendar, a repair timer, private staff comments, pinned tickets and changes to many tickets at once. Customers still see the usual stage names.',
        ],
        'repair-calculator' => [
            'name' => 'Repair price calculator',
            'description' => 'Works out a repair price from the part cost, the time and your own hourly rate and markup, then puts it in your price list if you want.',
        ],
        'expenses' => [
            'name' => 'Expenses',
            'description' => 'Record what the shop spends, such as rent, supplies and bills, in your own categories. Turn a till cash out into an expense in one tap. It is a record only: nothing is paid from here.',
        ],
        'simpler-screens' => [
            'name' => 'Simpler screens',
            'description' => 'Puts the everyday job first on each screen of the standard layout: start a sale or a repair in one press, search before adding a customer, find a receipt before a return, and smaller page buttons on long lists. Everything else stays under More.',
        ],
        'buying-tools' => [
            'name' => 'Buying tools',
            'description' => 'Put low stock on a purchase order in one go, add a new product while ordering, keep courier, charges and payments beside each order, and see all suppliers and supplier returns in one place.',
        ],
        'customer-groups' => [
            'name' => 'Customer groups',
            'description' => 'Put customers in groups, such as trade, staff or insurance, with their own discounts, payment terms and who pays the bill. Filter your customer list, move many people at once and download the list.',
        ],
        'invoice-tools' => [
            'name' => 'Invoice tools',
            'description' => 'Cards that show what is paid, owed and refunded, your sales as a spreadsheet, and your own payment methods at the till, such as a finance company.',
        ],
        'store-credit' => [
            'name' => 'Store credit',
            'description' => 'Give a customer credit to spend later, refund a return to it and use it to pay at the till. Every change is kept with who made it and why.',
        ],
        'repeat-bills' => [
            'name' => 'Repeat bills',
            'description' => 'Bill a customer every week, month or year. When a bill is due it waits at the till, ready to take the payment. Nobody is charged by itself.',
        ],
        'estimates' => [
            'name' => 'Estimates and leads',
            'description' => 'Give a priced estimate before booking a repair, print or copy it, and book it in with one press. Keep a list of people who asked, when to call them back and where they came from.',
        ],
        'shop-dashboard' => [
            'name' => 'Dashboard and targets',
            'description' => 'A dashboard with quick dates, sales, profit, refunds and money owed, charts you can move and hide, monthly targets for each branch, and business figures compared with the time before. For the owner and managers.',
        ],
        'shop-reports' => [
            'name' => 'Detailed reports',
            'description' => 'Profit and loss, sales by item and type, money by payment type, parts used, repair items, stock changes, devices bought in and more. Star the ones you use, print them or download a spreadsheet.',
        ],
        'staff-hours' => [
            'name' => 'Staff hours and pay',
            'description' => 'Staff clock in and out, with breaks, on their own sign-in or with a PIN at the till. You see timesheets, correct missed clock-outs, compare productivity and work out pay from hours and commission. It keeps a record of what you paid; it does not send money or work out tax.',
        ],
        'repair-pickup-codes' => [
            'name' => 'Repair pickup codes',
            'description' => 'Give the customer a code when a repair is ready. Collection then needs the code and the named collector. Codes expire, work once, lock after five wrong tries, and a new code cancels the old one.',
        ],
        'repair-diagnostics' => [
            'name' => 'Device diagnostics import',
            'description' => 'Import a diagnostics report, match it to the repair by IMEI or serial number, check the results, then attach it. Unmatched and repeated reports are flagged before anything is attached.',
        ],
        'customer-display-signatures' => [
            'name' => 'Signatures on a customer display',
            'description' => 'Pair a tablet as a customer display and ask the customer to sign a repair quote on it. The signature is saved against that exact ticket and quote version; expired or cancelled requests cannot be signed.',
        ],
        'accounting-sync' => [
            'name' => 'Accounting export (Xero / QuickBooks)',
            'description' => 'Send daily sales summaries per branch and VAT rate, payments and refund credit notes to your own accounting organisation. You review a preview first; each day is sent once. Not included in any plan yet.',
        ],
        'sell-parts' => [
            'name' => 'Parts sales',
            'description' => 'Sell parts at the counter and in bulk sales, and add parts stock in bulk. Switching off stops new parts sales only: stock, prices, past invoices and repairs that use parts are kept.',
        ],
        'sell-accessories' => [
            'name' => 'Accessories sales',
            'description' => 'Sell accessories at the counter and in bulk sales, and add accessories stock in bulk. Switching off stops new accessories sales only; stock and past invoices are kept.',
        ],
        'device-pricing' => [
            'name' => 'Device buying & selling prices',
            'description' => 'Set buyback offers and selling prices for devices by hand or from approved reference prices, with a preview, a log and undo. Saving a price never lists a device: stock and publishing stay separate. Switching off keeps your prices.',
        ],
        'sell-devices' => [
            'name' => 'Device sales',
            'description' => 'Sell phones and other tracked devices (one IMEI or serial each) at the counter and in bulk sales, and add devices in bulk. Switching off stops new device sales only; devices in stock and past invoices are kept.',
        ],
        'catalogue-api' => [
            'name' => 'Catalogue API access',
            'description' => 'Allow a connected website or app to read this shop’s catalogue with its approved catalogue key. Turning this off pauses new reads by those clients. API keys and existing records are kept.',
        ],
    ];

    /** POS-01 groups, in display order. Every definition belongs to exactly one group. */
    /** Item 9: where each feature is set up, shown as a Settings link on its card (only when the route exists and the feature is on). */
    public const SETTINGS = [
        'royal-mail' => 'ra.royal-mail.settings', 'accounting-sync' => 'ra.accounting.index', 'retail-website' => 'ra.website.hub',
        'retail-hardware' => 'ra.hardware', 'gift-cards' => 'ra.gift-cards.index', 'loyalty-points' => 'ra.loyalty.settings', 'trade-credit' => 'ra.credit-accounts.index',
        'staff-commissions' => 'ra.staff-commissions.rules', 'staff-hours' => 'ra.hours', 'ai-usage' => 'ra.ai-usage', 'all-pages' => 'ra.all-pages', 'account-tools' => 'ra.shop-rules', 'staff-roles' => 'ra.staff-roles', 'till-extras' => 'ra.till.quick', 'till-care' => 'ra.till-care', 'stock-tools' => 'ra.stock-tools.adjust', 'ticket-sections' => 'ra.repairs', 'ticket-tools' => 'ra.tickets.statuses', 'repair-calculator' => 'ra.tickets.calculator', 'expenses' => 'ra.expenses', 'shop-reports' => 'ra.reports.all', 'shop-dashboard' => 'ra.dashboard', 'estimates' => 'ra.estimates', 'customer-groups' => 'ra.customer-groups', 'invoice-tools' => 'ra.payment-methods', 'store-credit' => 'ra.store-credit', 'repeat-bills' => 'ra.repeat-bills', 'buying-tools' => 'ra.buying.low', 'sound-alerts' => 'ra.sounds.mine', 'retail-customer-app' => 'ra.customer_app.index',
        'growth-centre' => 'ra.growth', 'website-customer-receipts' => 'ra.website.customer-emails', 'website-merchandising' => 'ra.website.home-sections',
        'retail-trade' => 'ra.trade.directory', 'retail-corporate' => 'ra.corporate.index', 'retail-wholesale' => 'ra.wholesale.marketplace.home',
        'damaged-stock' => 'ra.damaged-stock.index', 'stock-requests' => 'ra.stock-requests.index', 'device-pricing' => 'ra.device-pricing', 'repair-diagnostics' => 'ra.diagnostics.index',
    ];

    public const GROUPS = [
        'Repairs' => ['retail-repairs', 'estimates', 'ticket-tools', 'ticket-sections', 'repair-calculator', 'repair-packaging', 'repair-pickup-codes', 'repair-diagnostics', 'customer-display-signatures', 'retail-trade', 'retail-corporate'],
        'Sales & Stock' => ['retail-checkout', 'simpler-screens', 'stock-tools', 'buying-tools', 'shop-dashboard', 'till-extras', 'till-care', 'invoice-tools', 'store-credit', 'repeat-bills', 'sell-parts', 'sell-accessories', 'sell-devices', 'retail-accessories', 'retail-buyback', 'retail-returns', 'retail-till', 'retail-vat', 'gift-cards', 'loyalty-points', 'trade-credit', 'staff-commissions', 'expenses', 'shop-reports', 'retail-stock', 'damaged-stock', 'stock-requests', 'stock-warehouses', 'stock-requests-peer', 'retail-procurement', 'retail-catalogue', 'shared-catalogue', 'device-pricing', 'retail-hardware', 'accounting-sync'],
        'Storefront' => ['retail-website', 'website-order-alerts', 'website-customer-receipts', 'website-merchandising', 'retail-customer-app', 'catalogue-api'],
        'Delivery' => ['royal-mail'],
        'Marketplace' => ['retail-wholesale', 'growth-centre'],
        'Staff' => ['all-pages', 'ai-usage', 'staff-hours', 'account-tools', 'staff-roles'],
        'Customer Services' => ['retail-customers', 'customer-groups', 'retail-support', 'sound-alerts'],
    ];

    /** A feature only works while what it depends on is on. */
    public const DEPENDS = [
        'sell-parts' => ['retail-checkout'], 'sell-accessories' => ['retail-checkout'], 'sell-devices' => ['retail-checkout'],
        'retail-accessories' => ['retail-checkout'], 'retail-returns' => ['retail-checkout'], 'retail-till' => ['retail-checkout'], 'retail-vat' => ['retail-checkout'], 'gift-cards' => ['retail-checkout'], 'invoice-tools' => ['retail-checkout'], 'store-credit' => ['gift-cards'], 'repeat-bills' => ['till-extras'], 'customer-groups' => ['retail-customers'], 'shop-reports' => ['retail-checkout'], 'shop-dashboard' => ['retail-checkout'], 'estimates' => ['retail-repairs'], 'buying-tools' => ['retail-procurement'], 'till-extras' => ['retail-checkout'], 'till-care' => ['retail-checkout'], 'ticket-tools' => ['retail-repairs'], 'ticket-sections' => ['retail-repairs'], 'repair-calculator' => ['retail-repairs'], 'loyalty-points' => ['retail-checkout', 'retail-customers'], 'trade-credit' => ['retail-checkout', 'retail-customers'], 'staff-commissions' => ['retail-checkout'], 'accounting-sync' => ['retail-checkout'],
        'repair-packaging' => ['retail-repairs'], 'repair-pickup-codes' => ['retail-repairs'], 'repair-diagnostics' => ['retail-repairs'], 'customer-display-signatures' => ['retail-repairs'], 'shared-catalogue' => ['retail-catalogue'], 'device-pricing' => ['retail-catalogue'],
        'stock-tools' => ['retail-stock'], 'damaged-stock' => ['retail-stock'], 'stock-requests' => ['retail-stock'], 'stock-warehouses' => ['stock-requests'], 'stock-requests-peer' => ['stock-requests'],
        'website-order-alerts' => ['retail-website'], 'website-customer-receipts' => ['retail-website'], 'website-merchandising' => ['retail-website'],
    ];

    /** Optional features that stay off until the shop owner switches them on. */
    public const DEFAULT_OFF = ['simpler-screens', 'ai-usage', 'all-pages', 'account-tools', 'staff-roles', 'stock-tools', 'ticket-sections', 'customer-groups', 'invoice-tools', 'store-credit', 'repeat-bills', 'staff-hours', 'till-extras', 'till-care', 'ticket-tools', 'repair-calculator', 'expenses', 'shop-reports', 'shop-dashboard', 'estimates', 'buying-tools', 'damaged-stock', 'stock-requests', 'stock-warehouses', 'stock-requests-peer', 'gift-cards', 'loyalty-points', 'trade-credit', 'staff-commissions', 'repair-pickup-codes', 'repair-diagnostics', 'customer-display-signatures', 'sound-alerts', 'accounting-sync', 'device-pricing'];

    /**
     * Sub-features that stay available when the feature they sit under is switched off, because they cover
     * accounting or finishing existing work (refunds of past sales, VAT, till close and Z reports).
     * Their own switch still turns them off.
     */
    public const KEEP_WHEN_PARENT_OFF = ['retail-returns', 'retail-vat', 'retail-till'];

    /** Features whose switch-off keeps existing work running (wind-down) rather than blocking every page. */
    public const WIND_DOWN = ['retail-trade', 'retail-corporate'];

    public static function groupOf(string $feature): string
    {
        foreach (self::GROUPS as $g => $keys) if (in_array($feature, $keys, true)) return $g;
        return 'Other';
    }

    public static function states(int $shop): array
    {
        // Legacy isolated controller tests create only the tables under test.
        // They do not build the new optional feature-plan schema. Retain their
        // pre-feature-gate behaviour ONLY in the testing environment.
        // A missing entitlement schema in production must never grant access.
        foreach (['ra_feature_shop_plans', 'ra_feature_entitlements', 'ra_feature_preferences'] as $table) {
            if (!Schema::hasTable($table)) {
                if (!app()->environment('testing')) {
                    abort(503, 'Feature entitlement storage unavailable.');
                }
                return self::legacyTestingStates();
            }
        }
        $plan = DB::table('ra_feature_shop_plans')->where('ra_shop_id', $shop)->value('plan_id') ?? self::DEFAULT_PLAN;
        $included = DB::table('ra_feature_entitlements')->where('plan_id', $plan)->pluck('feature')->flip();
        $preferences = DB::table('ra_feature_preferences')->where('ra_shop_id', $shop)->pluck('enabled', 'feature');
        $states = [];
        foreach (self::DEFINITIONS as $key => $info) {
            $entitled = $included->has($key);
            $preference = (bool) $preferences->get($key, !in_array($key, self::DEFAULT_OFF, true));
            $states[$key] = $info + ['entitled' => $entitled, 'preferred' => $preference, 'enabled' => $entitled && $preference, 'paused_by' => []];
        }
        return self::applyParents($states);
    }

    public static function previewPreferences(array $states, array $changes): array
    {
        foreach ($states as $key => &$state) {
            $state['preferred'] = $changes[$key] ?? $state['preferred'];
            $state['enabled'] = $state['entitled'] && $state['preferred'];
            $state['paused_by'] = [];
        }
        unset($state);
        return self::applyParents($states);
    }

    /**
     * A sub-feature is paused while a feature it needs is off. Its own saved choice is untouched, so switching the
     * parent back on restores it. Repeats until stable so chains (warehouses -> stock requests -> stock) resolve.
     */
    private static function applyParents(array $states): array
    {
        do {
            $changed = false;
            foreach (self::DEPENDS as $key => $deps) {
                if (!isset($states[$key]) || !$states[$key]['enabled'] || in_array($key, self::KEEP_WHEN_PARENT_OFF, true)) continue;
                $off = array_values(array_filter($deps, fn ($d) => !($states[$d]['enabled'] ?? false)));
                if ($off) {
                    $states[$key]['enabled'] = false;
                    $states[$key]['paused_by'] = array_map(fn ($d) => self::DEFINITIONS[$d]['name'] ?? $d, $off);
                    $changed = true;
                }
            }
        } while ($changed);
        return $states;
    }

    /** Compatibility with focused, schema-minimal, isolated legacy tests only. */
    private static function legacyTestingStates(): array
    {
        $states = [];
        foreach (self::DEFINITIONS as $key => $info) {
            $states[$key] = $info + ['entitled' => true, 'preferred' => true, 'enabled' => true, 'paused_by' => []];
        }
        return $states;
    }

    public static function allows(int $shop, string $feature): bool
    {
        return self::states($shop)[$feature]['enabled'] ?? false;
    }
}
