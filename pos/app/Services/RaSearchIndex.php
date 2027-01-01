<?php

namespace App\Services;

use App\Support\{RaDedicatedStorefront, RaIntegrationsDirectory, RaPlugins, RaPortalHosts, RaRetailFeatureMap, RaShopFeatures};
use Illuminate\Support\Facades\Route;

/**
 * Everything "Find a page" can find for one person. Owner, 19 Dec call: pages that are not in the menu too. Owner, 22 Dec
 * call: typing "Google" must show everything to do with Google, in the menu or not, including the plugins.
 *  1. every page of the full sidebar, after the role and feature rules;
 *  2. pages under those pages (PAGES), only while they open for this person;
 *  3. for shop owners, every feature switch and app on the Plugins page, on or off;
 *  4. published help guides;  5. for Super Admin, every Super Admin page.
 * Related words are in config/ra_search.php. The menu asks for this list the first time someone uses the search.
 */
final class RaSearchIndex
{
    /** Super Admin labels and extra words; any other Super Admin page is named from its address. */
    private const ADMIN = [
        'ra.admin' => ['Super Admin home', 'dashboard shops create shop'],
        'ra.admin.platform-accounts' => ['Accounts and resell', 'google sign-in client id secret picker api keys drive sheets stripe accounts platform gemini openai claude video makers omni flash xai grok higgsfield'],
        'ra.admin.google-drive' => ['Google Drive reports', 'google sheets drive reports'],
        'ra.admin.mailbox-settings' => ['Mailbox settings', 'email pos mailbox imap smtp'],
        'ra.admin.email-designs' => ['Email designs', 'templates customer emails'],
        'ra.admin.commercial' => ['Commercial settings', 'prices plans'],
        'ra.admin.privacy_locks' => ['Privacy locks', ''],
        'ra.admin.direct-debit' => ['Direct Debit', 'gocardless mandate'],
        'ra.admin.image-storage' => ['Image storage', 'imagekit photos'],
        'ra.admin.research' => ['Research', 'competitors meta'],
        'ra.admin.live_support' => ['Live support', 'chat'],
        'ra.admin.ai-staff' => ['Staff helper job status', 'ai vps deepseek token repair status'],
        'ra.admin.browser_assist' => ['Browser assist', 'chrome extension'],
        'ra.admin.moves' => ['Shops moving over', 'switch migration other pos'],
        'ra.admin.website_renewals' => ['Website renewals', 'domains'],
        'ra.admin.mfa_windows' => ['Authenticator setup window', 'two-step mfa 2fa'],
        'ra.admin.hosting' => ['Hosting setup', 'whm cpanel'],
        'ra.admin.enom' => ['Domains (eNom)', 'domain registrar'],
        'ra.admin.billing' => ['Billing', 'invoices subscriptions'],
        'ra.admin.pos-releases' => ['POS releases', 'update pos version'],
        'ra.admin.verifications' => ['Shop verifications', 'approve'],
        'ra.admin.sms' => ['SMS', 'text messages'],
        'ra.admin.wallet' => ['Wallet', 'credit'],
        'ra.admin.store' => ['Online platforms', 'marketplaces'],
        'ra.admin.theme-catalogue' => ['Theme catalogue', 'themes designs store free mode licence'],
        'ra.admin.customer_app' => ['Customer app', 'mobile'],
        'ra.admin.company' => ['Company details', ''],
        'ra.admin.ai-agents' => ['AI agents', ''],
        'ra.admin.ai-guide' => ['AI guide for shops', 'how it works wording models gemini claude openai grok'],
        'ra.admin.all-pages' => ['All pages', 'list every page menu'],
        'ra.admin.activity' => ['Activity log', 'audit who changed what history'],
        'ra.admin.agent-pro' => ['Repair Agent Pro', 'app subscriptions'],
        'ra.admin.grow' => ['Shop growth: website addresses, shared videos, SEO work', 'domain choices video store check seo levels'],
        'ra.admin.computers' => ["Shops' computers: stop Eva and screen help", 'desktop app remote support stop all version'],
        'ra.admin.academy' => ['Academy lessons for all shops', 'central training eva teach'],
        'ra.admin.shop_jobs' => ['Repair Agent jobs in each plan', 'collection reminders low stock daily summary late repairs reviews'],
        'ra.admin.keep-free' => ['Keep it free', 'free mode charges'],
        'ra.admin.frontend' => ['Shop POS addresses', 'domains'],
        'ra.admin.growth' => ['Growth Centre offers', ''],
        'ra.admin.watch' => ['Shops to watch', 'research social instagram top phone shops'],
        'ra.admin.marketing' => ['Marketing Studio prices', ''],
        'ra.admin.marketing.plans' => ['Marketing plans', 'prices packages'],
        'ra.admin.page_help' => ['Social page help requests', 'facebook instagram google tiktok'],
        'ra.admin.stock-preview' => ['Stock preview', ''],
        'ra.admin.financial_test' => ['Money test applications', 'financial'],
        'ra.admin.billing.bank' => ['Bank payments', 'bank transfer received waiting reference top up eva plan'],
        'ra.admin.billing.bank.setup' => ['Our bank details and Eva top-ups', 'sort code account number top up price minutes'],
        'ra.admin.billing.offline' => ['Paid offline', 'bank transfer cash billing'],
        'ra.admin.clear-test-data' => ['Clear test data', 'empty reset delete trial orders stock prices before delivery'],
        'ra.admin.billing.delivery' => ['Billing email delivery', 'invoices sent'],
        'ra.support_chat.index' => ['Website support chats', 'messages'],
        'ra.help.admin' => ['Help guides', 'articles write'],
        'ra.trade-invite-terms.index' => ['Invited shop pricing', 'trade'],
        'ra.reference-prices' => ['Reference prices', 'catalogue guide price'],
        'ra.admin.device-prices' => ['Buy and sell prices', 'device used phone condition words grade brand new faulty'],
        'ra.price-drafts' => ['Price drafts', 'catalogue price review'],
        'ra.stock-drafts' => ['Stock drafts', 'catalogue stock review'],
        'ra.trade.admin' => ['Trade provider approvals', ''],
        'ra.trade.admin.jobs' => ['Trade job oversight', ''],
        'ra.trade.finance.ledger' => ['Trade payment ledger', 'finance'],
        'ra.trade.finance.rates' => ['Trade commission settings', 'finance percent'],
        'ra.trade.finance.preview' => ['Trade invoice previews', 'finance'],
        'ra.trade.finance.drafts' => ['Trade invoice drafts', 'finance'],
        'ra.trade.finance.issuers' => ['Trade invoice issuer details', 'finance company vat'],
        'ra.wholesale.admin' => ['Wholesale applications', 'marketplace approve'],
        'ra.wholesale.images.review' => ['Wholesale image review', 'marketplace photos approve'],
        'ra.wholesale.catalogue.review' => ['Wholesale product review', 'marketplace approve'],
        'ra.wholesale.tiers.review' => ['Wholesale price reviews', 'marketplace tiers'],
        'ra.wholesale.orders.admin' => ['Wholesale orders', 'marketplace'],
        'ra.wholesale.disputes.admin' => ['Wholesale disputes', 'marketplace'],
        'ra.features.admin' => ['Manage features (all shops)', 'switches modules'],
        'ra.w128.apis.index' => ['Website APIs', 'api keys'],
        'ra.master.manage' => ['Master catalogue & gallery', 'devices models brands'],
    ];

    private const O = ['owner'];
    private const OM = ['owner', 'manager'];

    /**
     * Pages reached from another page, so the sidebar doesn't list them: route => [name, where it lives, extra words, who].
     * A page whose own switch is off is left out by open().
     */
    private const PAGES = [
        'ra.checkout' => ['Checkout', 'Sales', 'new sale sell till basket payment', ['owner', 'manager', 'cashier']],
        'ra.stripe.payments.index' => ['Online card payments', 'Sales', 'stripe website payments', self::OM],
        'ra.gift-cards.index' => ['Gift cards', 'Sales', 'issue reload balance', self::OM],
        'ra.loyalty.settings' => ['Loyalty points', 'Sales', 'reward points settings', self::OM],
        'ra.staff-commissions.report' => ['Staff commissions report', 'Staff', 'commission earnings pay period', self::OM],
        'ra.reports.all' => ['All reports', 'Sales', 'profit loss items payments transactions stock repairs parts trade in report', self::OM],
        'ra.expenses' => ['Expenses', 'Sales', 'bills rent costs spending overheads', self::OM],
        'ra.hours' => ['Clock in and out', 'Staff', 'hours shift break start finish work time', ['owner', 'manager', 'cashier', 'technician']],
        'ra.hours.team' => ['Timesheets', 'Staff', 'hours worked clock logs shifts', self::OM],
        'ra.hours.productivity' => ['Staff productivity', 'Staff', 'performance sales per hour repairs finished', self::OM],
        'ra.hours.pay' => ['Staff pay', 'Staff', 'payroll wages hourly rate pay run', self::O],
        'ra.hours.activity' => ['Staff activity log', 'Staff', 'audit who did what history', self::O],
        'ra.financial.void-readiness' => ['Sale void review', 'Sales', 'cancel sale void', self::OM],
        'ra.giveaways' => ['Giveaways', 'Marketing', 'prize competition win', self::O],

        'ra.customer-groups' => ['Customer groups', 'Customers', 'trade staff insurance discount terms', self::OM],
        'ra.payment-methods' => ['Payment methods', 'Sales', 'custom finance card machine till', self::OM],
        'ra.store-credit' => ['Store credit', 'Customers', 'wallet balance credit refund', ['owner', 'manager', 'cashier']],
        'ra.repeat-bills' => ['Repeat bills', 'Sales', 'recurring billing monthly subscription plan', ['owner', 'manager', 'cashier']],
        'ra.estimates' => ['Estimates', 'Sales', 'quote quotation price', ['owner', 'manager', 'cashier']],
        'ra.estimates.new' => ['New estimate', 'Sales', 'create quote quotation', ['owner', 'manager', 'cashier']],
        'ra.leads' => ['Leads', 'Sales', 'enquiry inquiry follow up call back prospects', ['owner', 'manager', 'cashier']],
        'ra.seller-id.settings' => ['Seller ID and photos', 'Settings', 'id passport licence buyback device seller keep delete how long', ['owner']],
        'ra.shop-rules' => ['Shop rules', 'Staff', 'two-step sign-in 2fa rule repair deposit bench fee', ['owner']],
        'ra.eva' => ['Talk to Eva', 'Your account', 'voice agent ai speak microphone gemini test', self::O],
        'ra.prices' => ['Prices', 'Sales', 'repair price buy sell grade condition used second hand phone trade in buyback memory colour quote suggested trade iphone samsung', self::OM],
        'ra.price-lists.trade' => ['Trade prices', 'Sales', 'trader price level list wholesale distribution vip web app shops parts phones accessories', self::OM],
        'ra.price-stock' => ['Phones and accessories in stock', 'Stock', 'add imei serial number count how many device phone accessory case charger quantity', self::OM],
        'ra.grid.devices' => ['Buy and sell prices', 'Devices', 'used second hand phone price trade in buyback sell to us condition colour memory iphone samsung', self::OM],
        'ra.grid.accessories' => ['Accessory prices', 'Stock', 'accessories price list charger cable case screen protector earphones speaker trade price', self::OM],
        'ra.grid.repairs.find' => ['Repair price for one device', 'Repairs', 'repair price one model brand part buy seller iphone samsung', self::OM],
        'ra.phones' => ['Phones by IMEI', 'Stock', 'imei stock list phone serial cost supplier days', self::OM],
        'ra.phones.sale' => ['Bulk sale', 'Stock', 'wholesale many phones imei scan typed price back market', self::OM],
        'ra.phones.add' => ['Stock in by IMEI', 'Stock', 'delivery excel import phones add supplier cost', self::OM],
        'ra.phones.costs' => ['Extra costs on phones', 'Stock', 'screen battery repair cost imei bulk', self::OM],
        'ra.phones.find' => ['IMEI history', 'Stock', 'imei search where phone came from sold supplier moves', self::OM],
        'ra.phones.deliveries' => ['Phone deliveries', 'Stock', 'supplier delivery imei list', self::OM],
        'ra.phones.move' => ['Move phones', 'Stock', 'qc technician hold reserve unprocessed grade colour place imei', self::OM],
        'ra.phones.home' => ['Phone dashboard', 'Stock', 'sales chart top selling phones by place today repairs', self::OM],
        'ra.phones.rates' => ['Phone prices', 'Stock', 'set one price kind of phone rate list', self::OM],
        'ra.phones.names' => ['Makes, models and grades', 'Stock', 'names manufacturers gradings', self::OM],
        'ra.accounts.pay' => ['Receive or make a payment', 'Money', 'journal customer supplier bank paid', self::OM],
        'ra.phones.moves' => ['Phone move log', 'Stock', 'who moved phones history qc technician', self::OM],
        'ra.phones.returns' => ['Phone returns', 'Stock', 'bulk return customer supplier credit imei', self::OM],
        'ra.phones.tree' => ['Phone stock list', 'Stock', 'stock tree model grade colour capacity ready to sell price list excel buyers wholesale', self::OM],
        'ra.phones.reorder' => ['Reorder phones', 'Stock', 'purchase order sold low stock buy again', self::OM],
        'ra.phones.activity' => ['Phone activity report', 'Reports', 'imeis sold bought by model day by day month profit sale type', self::OM],
        'ra.phones.tradeins' => ['Finished trade-ins', 'Stock', 'bought from customers part exchange list seller', self::OM],
        'ra.accounts.dashboard' => ['Money in and out', 'Money', 'accounts dashboard month income expense bank', self::OM],
        'ra.phones.tradein' => ['Trade-in', 'Stock', 'part exchange buy devices from customer swap take in', self::OM],
        'ra.phones.trade-website' => ['B2B website', 'Stock', 'b2b trade website sign ups approve shops orders b2b wholesale online', self::OM],
        'ra.phones.orders' => ['Customer orders', 'Stock', 'sale order to send unprocessed processed pick phones', self::OM],
        'ra.phones.repairs.new' => ['Book in many repairs', 'Repairs', 'several devices one booking bag of phones', self::OM],
        'ra.phones.repairs.handover' => ['Hand over repairs', 'Repairs', 'scan collect many one payment refund charge', self::OM],
        'ra.phones.repairs.scan' => ['Scan a repair', 'Repairs', 'label barcode open ticket', self::OM],
        'ra.phones.drafts' => ['Draft sales', 'Stock', 'unfinished bulk sale saved', self::OM],
        'ra.phones.ask' => ['Ask about sales', 'Reports', 'question chart profit by customer best seller pdf excel report', self::OM],
        'ra.phones.checks' => ['Stock checks', 'Stock', 'wrong count lost stock missing imei totals fix', self::OM],
        'ra.phones.settings' => ['Phone settings', 'Settings', 'what managers can do edit delete rules note needed usual place', self::O],
        'ra.accounts.monthly' => ['Monthly costs', 'Money', 'rent wages bills every month still owed', self::OM],
        'ra.accounts.visits' => ['Customers to visit', 'Customers', 'not bought lately chase visit again', self::OM],
        'ra.accounts.sent' => ['Invoices sent', 'Money', 'whatsapp email log', self::OM],
        'ra.accounts' => ['Accounts', 'Money', 'balance owed customers suppliers statement creditors debtors payment', self::OM],
        'ra.accounts.sales' => ['Sales list', 'Money', 'invoice email whatsapp pdf excel sales history', self::OM],
        'ra.accounts.trial' => ['Trial balance', 'Money', 'accountant debit credit', ['owner']],
        'ra.accounts.wording' => ['Invoice wording', 'Settings', 'bank details terms payment note receipt', self::OM],
        'ra.academy' => ['Academy', 'Marketing', 'lessons training learn course marketing google seo prices towns', self::OM],
        'ra.domain' => ['Your website address', 'Marketing', 'domain name own address choose website', self::OM],
        'ra.trade-signups' => ['Trade sign-ups', 'Marketing', 'trade customers wholesale website button join apply', self::OM],
        'ra.seo.work' => ['SEO work done for you', 'Marketing', 'automatic search ranking google titles', self::OM],
        'ra.videos' => ['Make a video', 'Marketing', 'video maker film clip tiktok instagram facebook reel promo advert', self::OM],
        'ra.ai-usage' => ['AI use and limits', 'Your account', 'how much ai left text voice video messages minutes package allowance', self::OM],
        'ra.all-pages' => ['All pages', 'Settings', 'list every page menu site map', ['owner', 'manager', 'cashier', 'technician']],
        'ra.customer-sources' => ['How customers find you', 'Customers', 'source found us heard referral advert walk-in list', self::OM],
        'ra.credit-accounts.index' => ['Credit accounts', 'Customers', 'pay later on account trade credit terms limit', ['owner', 'manager', 'cashier']],
        'ra.credit-accounts.aged' => ['Aged debt', 'Customers', 'who owes money overdue credit accounts report', self::OM],
        'ra.credit-accounts.ledger' => ['Credit ledger', 'Customers', 'credit accounts history report', self::OM],
        'ra.staff-roles' => ['Staff roles', 'Staff', 'permissions custom role access limit staff', ['owner']],
        'ra.my.profile' => ['My profile', 'Your account', 'change my name phone', ['owner', 'manager', 'cashier', 'technician']],
        'ra.my.commission' => ['My commission', 'Your account', 'earnings commission pay', ['owner', 'manager', 'cashier', 'technician']],
        'ra.stock-tools.adjust' => ['Adjust stock', 'Stock', 'correct quantity write off add stock review', self::OM],
        'ra.stock-tools.changes' => ['Product changes', 'Stock', 'history who changed price edit log', self::OM],
        'ra.stock-tools.places' => ['Places', 'Stock', 'box row shelf location bin where stock is kept', self::OM],
        'ra.stock-tools.batches' => ['Refurb batches', 'Stock', 'refurbish many devices imei list', ['owner', 'manager', 'technician']],
        'ra.buying.low' => ['Low stock to order', 'Stock', 'reorder level purchase order running out', self::OM],
        'ra.buying.suppliers' => ['Suppliers', 'Stock', 'vendors who we buy from', self::OM],
        'ra.buying.returns' => ['Supplier returns', 'Stock', 'rma send back faulty', self::OM],
        'ra.dashboard' => ['Dashboard', 'Sales', 'kpi figures profit owed charts takings', self::OM],
        'ra.dashboard.targets' => ['Targets', 'Sales', 'goals monthly target branch', self::OM],
        'ra.dashboard.business' => ['Business figures', 'Sales', 'kpi average sale margin returning customers', self::OM],
        'ra.till.jobs' => ['Till jobs', 'Sales', 'bill payment unlock unlocking special order to do', ['owner', 'manager', 'cashier']],
        'ra.till-care' => ['Till setup', 'Sales', 'screen lock timeout upsell suggestions restocking fee register name note coin', self::OM],
        'ra.till-care.warranty' => ['Warranty claim', 'Sales', 'guarantee bring back repair', ['owner', 'manager', 'cashier', 'technician']],
        'ra.till-care.pin' => ['My PIN', 'Your account', 'unlock screen change person', ['owner', 'manager', 'cashier', 'technician', 'staff']],
        'ra.till.quick' => ['Quick items', 'Sales', 'miscellaneous misc till buttons service charge', self::OM],
        'ra.tickets.calendar' => ['Repair calendar', 'Repairs', 'due dates jobs month overdue', ['owner', 'manager', 'cashier', 'technician']],
        'ra.tickets.statuses' => ['Ticket statuses', 'Repairs', 'order status setup colours names stages', self::OM],
        'ra.tickets.calculator' => ['Repair price calculator', 'Repairs', 'labour part cost markup work out price', self::OM],
        'ra.diagnostics.index' => ['Device diagnostics import', 'Repairs', 'phonecheck test report', self::OM],
        'ra.packaging.index' => ['Postal packaging', 'Repairs', 'post in repair box label', self::OM],
        'ra.repair_email.index' => ['Repair status emails', 'Repairs', 'customer updates ready to collect message', self::OM],
        'ra.repair.settings' => ['Repair booking methods', 'Repairs', 'collection postal on-site settings', self::OM],
        'ra.shop-quotes.manage' => ['Repair catalogue', 'Repairs', 'repair quotations services', self::OM],
        'ra.repair-grid' => ['Repair prices', 'Repairs', 'price grid change repair price', self::OM],
        'ra.displays.index' => ['Customer displays', 'Hardware', 'second screen signature', self::OM],
        'ra.refurb.index' => ['Refurbishing', 'Stock', 'refurb grade devices', ['owner', 'manager', 'technician']],

        'ra.scan-stock.in' => ['Stock In', 'Stock', 'scan imei phone add camera barcode', self::OM],
        'ra.scan-stock.out' => ['Stock Out', 'Stock', 'scan imei phone sell faulty lost take out', ['owner', 'manager', 'cashier']],
        'ra.stock-wizard' => ['Add stock', 'Stock', 'new product item step by step', self::OM],
        'ra.stock.bulk-add' => ['Bulk stock add', 'Stock', 'add many items list', self::OM],
        'ra.stock-files.index' => ['Stock spreadsheets', 'Stock', 'excel csv import export upload download', self::OM],
        'ra.inventory.grid' => ['Inventory grid', 'Stock', 'bulk edit quantity', self::OM],
        'ra.products.bulk' => ['Products bulk edit', 'Stock', 'change many products', self::OM],
        'ra.stocktake.index' => ['Stocktake', 'Stock', 'count audit', ['owner', 'manager', 'cashier']],
        'ra.supplier-files.index' => ['Import new products', 'Stock', 'supplier csv excel file', self::OM],
        'ra.supplier-catalogue.index' => ['Supplier catalogue', 'Stock', 'parts suppliers order', self::OM],
        'ra.buyback.review' => ['Pending buyback review', 'Stock', 'devices bought approve', self::O],
        'ra.catalog2.category.images' => ['Category images', 'Catalogue', 'pictures photos', self::OM],
        'ra.sell.conditions.index' => ['Trade-in conditions', 'Catalogue', 'buyback grades questions', self::O],
        'ra.device-pricing' => ['Device buying and selling prices', 'Catalogue', 'buyback price rules', self::OM],

        'ra.google-drive' => ['Google Drive and Sheets', 'Google', 'spreadsheet backup prices stock reports export', self::OM],
        'ra.seo.google' => ['Google listing for each branch', 'Google', 'business profile maps opening hours gbp', self::OM],
        'ra.seo.kit' => ['Google setup guide', 'Google', 'business profile kit', self::OM],
        'ra.seo.insights' => ['Google visitors and searches', 'Google', 'analytics search console traffic', self::OM],
        'ra.seo.index' => ['Website search ranking (SEO)', 'Marketing', 'google search engine seo keywords', self::OM],
        'ra.seo.speed' => ['Website speed', 'Marketing', 'slow fast pagespeed google bing indexnow search engines', self::OM],
        'ra.seo.report' => ['SEO report', 'Marketing', 'google ranking', self::OM],
        'ra.seo.listings' => ['Business listings', 'Marketing', 'google bing directories', self::OM],
        'ra.seo.posts' => ['Google posts', 'Marketing', 'business profile post offer', self::OM],
        'ra.seo.media' => ['SEO photos and media', 'Marketing', 'google images', self::OM],
        'ra.seo.photos' => ['Catalogue photos', 'Marketing', 'product pictures', self::OM],

        'ra.marketing.campaigns' => ['Google Ads campaigns', 'Marketing', 'pay per click ppc adverts', self::O],
        'ra.marketing.ads-sample' => ['Google Ads calls', 'Marketing', 'pay per click ppc adverts', self::OM],
        'ra.social.week' => ['Week plan', 'Marketing', 'eva posts facebook instagram schedule', self::OM],
        'ra.social.sell' => ['Sell on Facebook', 'Marketing', 'marketplace listing phone page eva', self::OM],
        'ra.social.ideas' => ['Post ideas', 'Marketing', 'eva social facebook instagram tiktok', self::OM],
        'ra.social.watch' => ['Shops you watch', 'Marketing', 'competitors followers likes', self::OM],
        'ra.social.buyers' => ['Buyer messages', 'Marketing', 'whatsapp facebook replies book', self::OM],
        'ra.marketing.posts' => ['Social media posts', 'Marketing', 'facebook instagram tiktok google schedule', self::OM],
        'ra.marketing.designs' => ['Marketing designs', 'Marketing', 'poster banner artwork', self::OM],
        'ra.marketing.listings' => ['Marketing listings', 'Marketing', 'product adverts', self::OM],
        'ra.marketing.page_help' => ['Help with my social pages', 'Marketing', 'facebook instagram tiktok google page access', self::OM],
        'ra.marketing.plans' => ['Marketing plans', 'Marketing', 'subscription', self::OM],
        'ra.billing.bank' => ['Top up Eva or pay for a plan', 'Your account', 'bank transfer reference minutes repair agent billing', self::O],
        'ra.shop_jobs' => ['Repair Agent jobs', 'Settings', 'collection reminders low stock alerts daily summary late repairs review requests', self::OM],
        'ra.newsletter.index' => ['Newsletter subscribers', 'Marketing', 'email list mailchimp klaviyo', self::O],
        'ra.newsletter.compose' => ['Write a marketing email', 'Marketing', 'newsletter send', self::O],
        'ra.research' => ['Competitor research', 'Marketing', 'meta tiktok ads', self::OM],
        'ra.whatsapp' => ['WhatsApp', 'Messages', 'chat number', ['owner', 'manager', 'cashier']],
        'ra.whatsapp.promos' => ['WhatsApp offers', 'Messages', 'promotion broadcast', self::OM],

        'ra.sms' => ['Text messages (SMS)', 'Messages', 'twilio credits', self::O],
        'ra.email.index' => ['Mailbox', 'Email', 'inbox pos email', ['owner', 'manager', 'cashier', 'technician', 'staff']],
        'ra.email.new-address' => ['Create email address', 'Email', 'new mailbox', self::O],
        'ra.email.templates' => ['Email templates', 'Email', 'saved replies wording', self::OM],
        'ra.email.signature' => ['Email signature', 'Email', 'mailbox', self::OM],
        'ra.email.auto-replies' => ['Email auto-replies', 'Email', 'out of office automatic', self::OM],
        'ra.email-designs.index' => ['Customer email designs', 'Email', 'receipt template branding', self::O],
        'ra.live_chat.settings' => ['Website chat settings', 'Messages', 'live chat', self::O],
        'ra.customer-support.staff' => ['Website customer tickets', 'Messages', 'support help', self::OM],

        'ra.stripe.settings' => ['Stripe', 'Payments', 'online card payments keys', self::O],
        'ra.paypal' => ['PayPal', 'Payments', 'online payments', self::O],
        'ra.wallet' => ['Wallet', 'Payments', 'balance credit', self::O],
        'ra.plan.index' => ['Plan and billing', 'Your account', 'subscription cancel upgrade price', self::O],
        'ra.subscriptions.index' => ['Manage subscriptions', 'Your account', 'cancel renew add-ons', self::O],
        'ra.direct-debit' => ['How you pay (Direct Debit)', 'Your account', 'bank gocardless billing', self::O],
        'ra.invite' => ['Invite shops', 'Your account', 'refer a friend reward', self::OM],
        'ra.services' => ['Buy services from us', 'Your account', 'sms whatsapp ai image storage', self::OM],

        'ra.price-lists.index' => ['Price lists', 'Trade', 'trade prices who can see prices website public', self::OM],
        'ra.trade-website.accounts' => ['Website trade accounts', 'Trade', 'trade buyers approve', self::OM],
        'ra.trade-notify.index' => ['Alerts to invited shops', 'Trade', 'price stock notify', self::OM],
        'ra.trade-buying.sent' => ['Trade orders sent', 'Trade', 'orders to suppliers', self::OM],
        'ra.trade-buying.received' => ['Trade orders received', 'Trade', 'orders from shops', self::OM],

        'ra.royal-mail.settings' => ['Royal Mail', 'Delivery', 'postage label shipping click drop', self::O],
        'ra.dispatch-cutoffs.index' => ['Dispatch cut-off times', 'Delivery', 'same day next day deadline', self::OM],
        'ra.parcel2go' => ['Parcel2Go', 'Delivery', 'courier compare', self::OM],
        'ra.shipstation' => ['ShipStation', 'Delivery', 'tracking', self::O],

        'ra.website.hub' => ['Website management', 'Website', 'site online shop build', self::O],
        'ra.website.themes' => ['Website themes', 'Website', 'design template look change theme', self::O],
        'ra.website.settings.site' => ['Website settings', 'Website', 'site name logo', self::O],
        'ra.website.settings.branches' => ['Website branches', 'Website', 'shop address opening hours', self::O],
        'ra.website.settings.payments' => ['Website payments', 'Website', 'card checkout', self::O],
        'ra.website.settings.services' => ['Collection, on-site and postal charges', 'Website', 'services delivery fee', self::O],
        'ra.website.domains' => ['Website domains', 'Website', 'web address url dns', self::O],
        'ra.website.main_domain' => ['Use my own domain', 'Website', 'main domain web address', self::O],
        'ra.website.fulfilment' => ['Website collection and UK delivery', 'Website', 'dispatch shipping', self::O],
        'ra.website.branch_repairs' => ['Branch repair settings', 'Website', 'website booking', self::O],
        'ra.website.repair-offers' => ['Repair booking offers', 'Website', 'discount', self::O],
        'ra.website.home-sections' => ['Website buy homepage', 'Website', 'featured products', self::O],
        'ra.website.home-content' => ['Website homepage content', 'Website', 'banner text', self::O],
        'ra.website.sections' => ['Website sections', 'Website', 'show hide parts of the site', self::O],
        'ra.website.page-copy' => ['Website page wording', 'Website', 'about text copy', self::O],
        'ra.website.public-contact' => ['Website contact details', 'Website', 'phone email address', self::O],
        'ra.website.customer-emails' => ['Website confirmation emails', 'Website', 'order receipt', self::O],
        'ra.spt.part-views' => ['Part views (SPT)', 'Website', 'how many times viewed most looked at parts website', self::OM],
        'ra.spt.website' => ['Website designs (SPT)', 'Website', 'testweb designs sections', self::OM],

        'ra.features.shop' => ['Plugins', 'Settings', 'manage features settings switches modules turn on off connect apps', self::O],
        'ra.layouts' => ['POS layout', 'Settings', 'menu screen style look', self::O],
        'ra.appearance.index' => ['Appearance', 'Settings', 'logo colours dark mode', self::OM],
        'ra.counter.settings' => ['Counter preferences', 'Settings', 'till checkout settings', self::O],
        'ra.terminals' => ['Card terminals', 'Settings', 'card reader sumup worldpay stripe dojo square', self::O],
        'ra.tax.settings' => ['VAT settings', 'Settings', 'tax rate registration', self::O],
        'ra.tax.branch.index' => ['Branch VAT settings', 'Settings', 'tax', self::O],
        'ra.accounting.index' => ['Accounting', 'Settings', 'xero quickbooks sage bookkeeping', self::O],
        'ra.notifications.settings' => ['Notification settings', 'Settings', 'alerts bell', self::OM],
        'ra.sounds.shop' => ['Shop sounds', 'Settings', 'alert noise', self::O],
        'ra.sounds.mine' => ['My sound settings', 'Your account', 'alert noise', ['owner', 'manager', 'cashier', 'technician', 'staff']],
        'ra.privacy_lock' => ['Privacy Lock', 'Your account', 'hide support access', self::O],
        'ra.eva.alerts' => ['Reminders and alerts', 'Your account', 'eva reminder remind me notifications sound bell', ['owner', 'manager', 'cashier', 'technician', 'staff']],
        'ra.my_email' => ['My emails', 'Email', 'hotmail outlook gmail inbox eva reply', ['owner', 'manager']],
        'ra.connector' => ['Connected apps', 'Your account', 'connect claude chatgpt ai assistant connector disconnect yes card', ['owner', 'manager', 'cashier', 'technician', 'staff']],
        'ra.eva.notes' => ['What Eva remembers', 'Your account', 'eva memory learned notes training teach forget', ['owner', 'manager']],
        'ra.logins' => ['Logins', 'Your account', 'passwords websites username accounts saved sign-ins vault', self::O],
        'ra.shutdown' => ['Shut down my POS', 'Your account', 'shutdown lock close deactivate passcode backup code reopen', self::O],
        'ra.account.emails' => ['Sign-in and security', 'Your account', 'password login email two-step authenticator', ['owner', 'manager', 'cashier', 'technician', 'staff']],
        'ra.account.devices' => ['Signed-in devices', 'Your account', 'sign out everywhere computers', ['owner', 'manager', 'cashier', 'technician', 'staff']],
        'ra.mobile_sessions.index' => ['Signed-in phones', 'Your account', 'staff app mobile', ['owner', 'manager', 'cashier', 'technician', 'staff']],
        'ra.till_pin.edit' => ['Till PIN', 'Your account', 'desktop till code', ['owner', 'manager', 'cashier', 'technician', 'staff']],
        'ra.desktop.index' => ['Desktop app', 'Settings', 'windows mac download install', ['owner', 'manager', 'cashier', 'technician', 'staff']],
        'ra.customer_app.index' => ['Customer app', 'Settings', 'mobile app', self::O],
        'ra.w118.access.index' => ['Customer service access', 'Staff', 'permissions', self::O],
        'ra.move' => ['Move from another POS', 'Settings', 'import switch transfer data repairdesk epos now shopify square', self::O],
        'ra.switch.index' => ['Import customers and tickets', 'Settings', 'move switch csv old pos', self::O],
    ];

    /** The Manage features switch a page needs, where the page address doesn't say it. */
    private const NEEDS = [
        'ra.customer-groups' => 'customer-groups', 'ra.payment-methods' => 'invoice-tools', 'ra.store-credit' => 'store-credit', 'ra.repeat-bills' => 'repeat-bills',
        'ra.ai-usage' => 'ai-usage', 'ra.all-pages' => 'all-pages', 'ra.customer-sources' => 'all-pages', 'ra.credit-accounts.index' => 'trade-credit', 'ra.credit-accounts.aged' => 'trade-credit', 'ra.credit-accounts.ledger' => 'trade-credit',
        'ra.shop-rules' => 'account-tools', 'ra.staff-roles' => 'staff-roles', 'ra.my.profile' => 'account-tools', 'ra.my.commission' => 'staff-commissions',
        'ra.stock-tools.adjust' => 'stock-tools', 'ra.stock-tools.changes' => 'stock-tools', 'ra.stock-tools.places' => 'stock-tools', 'ra.stock-tools.batches' => 'stock-tools',
        'ra.till-care' => 'till-care', 'ra.till-care.warranty' => 'till-care', 'ra.till-care.pin' => 'till-care', 'ra.buying.low' => 'buying-tools', 'ra.buying.suppliers' => 'buying-tools', 'ra.buying.returns' => 'buying-tools', 'ra.estimates' => 'estimates', 'ra.estimates.new' => 'estimates', 'ra.leads' => 'estimates', 'ra.dashboard' => 'shop-dashboard', 'ra.dashboard.targets' => 'shop-dashboard', 'ra.dashboard.business' => 'shop-dashboard', 'ra.till.jobs' => 'till-extras', 'ra.till.quick' => 'till-extras', 'ra.tickets.calendar' => 'ticket-tools', 'ra.tickets.statuses' => 'ticket-tools', 'ra.tickets.calculator' => 'repair-calculator', 'ra.reports.all' => 'shop-reports', 'ra.expenses' => 'expenses', 'ra.hours' => 'staff-hours', 'ra.hours.team' => 'staff-hours', 'ra.hours.productivity' => 'staff-hours', 'ra.hours.pay' => 'staff-hours', 'ra.hours.activity' => 'staff-hours',
        'ra.gift-cards.index' => 'gift-cards', 'ra.loyalty.settings' => 'loyalty-points', 'ra.staff-commissions.report' => 'staff-commissions',
        'ra.staff-commissions.rules' => 'staff-commissions', 'ra.diagnostics.index' => 'repair-diagnostics', 'ra.displays.index' => 'customer-display-signatures',
        'ra.device-pricing' => 'device-pricing', 'ra.accounting.index' => 'accounting-sync',
    ];

    /** Does this page open for this shop now? Only pages with their own switch are listed; the rest follow Manage features. */
    private static function open(string $route, $u): bool
    {
        $email = fn () => RaEmailManagement::enabled() && RaBusinessEmail::member($u) && app(RaBusinessEmail::class)->hasAny($u);
        $spt = fn () => in_array((int) $u->ra_shop_id, array_map('intval', (array) config('ra_spt.shop_ids', [])), true);
        $account = !RaPortalHosts::enabled() || RaPortalHosts::accountPagesOnPortalHosts();
        // These two only open on the address of the shop's own website.
        $site = function () use ($u) {
            try { return RaDedicatedStorefront::shopId(request()) === (int) $u->ra_shop_id; } catch (\Throwable) { return false; }
        };
        return (bool) match ($route) {
            'ra.repair-grid' => config('ra_pos_tools.repair_price_grid') && \Illuminate\Support\Facades\Schema::hasColumn('ra_repair_services', 'ask_quote'),
            'ra.stock-wizard' => config('ra_pos_tools.stock_wizard'),
            'ra.scan-stock.in' => RaScanStock::on((int) $u->ra_shop_id) && \App\Support\RaShopFeatures::allows((int) $u->ra_shop_id, 'retail-stock'),
            'ra.scan-stock.out' => RaScanStock::on((int) $u->ra_shop_id) && \App\Support\RaShopFeatures::allows((int) $u->ra_shop_id, 'retail-checkout'),
            'ra.eva' => AgentPro\EvaVoice::on((int) $u->ra_shop_id),
            'ra.prices' => Prices\RaPriceGrades::on((int) $u->ra_shop_id) && \App\Http\Controllers\RaDevicePriceGridController::allowed($u),
            'ra.price-lists.trade' => Prices\RaTradePrices::on($u),
            'ra.price-stock' => \App\Http\Controllers\RaPriceStockController::on($u),
            'ra.grid.devices' => !Prices\RaPriceGrades::on((int) $u->ra_shop_id) && DevicePrices\RaDevicePriceSheet::on((int) $u->ra_shop_id) && \App\Http\Controllers\RaDevicePriceGridController::allowed($u),
            'ra.grid.accessories' => AccessoryPrices\RaAccessoryPriceSheet::on((int) $u->ra_shop_id) && \App\Http\Controllers\RaDevicePriceGridController::allowed($u),
            'ra.grid.repairs.find' => !Prices\RaPriceGrades::on((int) $u->ra_shop_id) && RepairPrices\RaRepairPriceSheet::on((int) $u->ra_shop_id) && \App\Http\Controllers\RaDevicePriceGridController::allowed($u),
            'ra.seller-id.settings' => RaSellerIds::on((int) $u->ra_shop_id) && \App\Support\RaShopFeatures::allows((int) $u->ra_shop_id, 'retail-buyback'),
            'ra.videos' => Videos\RaVideos::on((int) $u->ra_shop_id),
            'ra.phones', 'ra.phones.sale', 'ra.phones.add', 'ra.phones.costs', 'ra.phones.find', 'ra.phones.deliveries', 'ra.phones.move', 'ra.phones.moves', 'ra.phones.returns', 'ra.phones.tree', 'ra.phones.home', 'ra.phones.rates', 'ra.phones.names', 'ra.phones.reorder', 'ra.phones.activity' => Phones\PhoneTrade::for($u),
            'ra.phones.trade-website' => Phones\PhoneTrade::for($u) && TradeSite\TradeSite::forStock((int) $u->ra_shop_id) !== null,
            'ra.phones.tradeins', 'ra.accounts.dashboard' => Phones\PhoneTrade::for($u) && Phones\PhoneRules::on() && Phones\Accounts::on((int) $u->ra_shop_id) && Phones\Accounts::more(),
            'ra.phones.tradein', 'ra.phones.orders', 'ra.phones.repairs.new', 'ra.phones.repairs.handover', 'ra.phones.repairs.scan', 'ra.phones.drafts', 'ra.phones.ask', 'ra.phones.checks', 'ra.phones.settings', 'ra.accounts.monthly', 'ra.accounts.visits', 'ra.accounts.sent' => Phones\PhoneTrade::for($u) && Phones\PhoneRules::on() && Phones\Accounts::on((int) $u->ra_shop_id),
            'ra.accounts', 'ra.accounts.pay', 'ra.accounts.sales', 'ra.accounts.trial', 'ra.accounts.wording' => Phones\PhoneTrade::for($u) && Phones\Accounts::on((int) $u->ra_shop_id),
            'ra.academy' => Grow\Grow::for('academy', $u),
            'ra.domain' => Grow\Grow::for('domain', $u),
            'ra.trade-signups' => Grow\Grow::for('trade', $u),
            'ra.seo.work' => in_array($u->ra_role, ['owner', 'manager'], true) && Grow\SeoWork::level((int) $u->ra_shop_id) !== null,
            'ra.customer-sources' => RaCustomerRecords::sourcesAvailable(),
            'ra.credit-accounts.index', 'ra.credit-accounts.aged', 'ra.credit-accounts.ledger' => app(RaTradeCredit::class)->enabled((int) $u->ra_shop_id),
            'ra.my.commission' => \App\Services\Staff\RaAccountTools::on($u),
            'ra.refurb.index', 'ra.stock-tools.batches' => RaRefurb::available(),
            'ra.stocktake.index' => RaStocktake::available(),
            'ra.supplier-catalogue.index' => RaSupplierCatalogue::available(),
            'ra.giveaways' => RaGiveaways::available(),
            'ra.google-drive' => RaGoogleDrive::available(),
            'ra.seo.insights' => Insights\RaGoogleInsights::enabled(),
            'ra.seo.speed' => RaWebsiteChecks::on((int) $u->ra_shop_id),
            'ra.seo.photos' => RaCataloguePhotos::enabled(),
            'ra.marketing.campaigns' => Marketing\RaAdsCampaigns::on() && RaMarketing::enabled(),
            'ra.marketing.ads-sample' => RaMarketingPlans::adsSampleOn(),
            'ra.social.sell' => Marketing\Social\FacebookSell::for($u),
            'ra.social.week', 'ra.social.ideas', 'ra.social.watch', 'ra.social.buyers' => Marketing\Social\Social::for($u),
            'ra.marketing.posts', 'ra.marketing.designs' => RaMarketing::enabled(),
            'ra.marketing.listings' => RaMarketing::enabled() && RaBusinessListings::available(),
            'ra.marketing.page_help' => RaPageHelp::enabled(),
            'ra.marketing.plans' => RaMarketingPlans::plansOn(),
            'ra.billing.bank' => RaBankTransfer::open((int) $u->ra_shop_id),
            'ra.shop_jobs' => ShopJobs\ShopJobs::manages($u),
            'ra.research' => RaResearch::available() && RaResearch::canUse($u),
            'ra.whatsapp' => WhatsApp\RaWhatsAppNumbers::enabled(),
            'ra.whatsapp.promos' => WhatsApp\RaWhatsAppPromos::enabled(),
            'ra.sms' => RaSms::available(),
            'ra.email.index' => RaBusinessEmail::enabled() && RaBusinessEmail::member($u) && app(RaBusinessEmail::class)->hasAny($u),
            'ra.email.templates', 'ra.email.auto-replies' => $email() && RaEmailTemplates::canManage($u),
            'ra.email.signature' => $email(),
            'ra.email.new-address' => $email() && RaBusinessEmail::isOwner($u),
            'ra.email-designs.index' => Email\RaEmailDesigns::enabled(),
            'ra.live_chat.settings' => RaLiveChat::enabled() && RaLiveChat::staff($u),
            'ra.paypal' => config('ra_paypal.enabled'),
            'ra.wallet' => RaWallet::walletOn(),
            'ra.invite' => RaWallet::invitesOn(),
            'ra.plan.index' => RaTrialBilling::ownerHasPlan($u),
            'ra.subscriptions.index' => RaSubscriptions::available(),
            'ra.direct-debit' => RaDirectDebit::enabled(),
            'ra.services' => RaPlatformAccounts::available() && RaResell::shopFacing(),
            'ra.trade-website.accounts' => RaTradeWebsite::accountsEnabled(),
            'ra.trade-notify.index' => RaTradeNotify::enabled(),
            'ra.trade-buying.sent', 'ra.trade-buying.received' => RaTradeBuying::enabled(),
            'ra.parcel2go' => config('ra_parcel2go.enabled'),
            'ra.shipstation' => config('ra_shipstation.enabled'),
            'ra.website.themes' => RaStorefrontThemes::enabled(),
            'ra.website.main_domain' => RaExistingDomainSetup::installed() && \Illuminate\Support\Facades\DB::table('ra_hosting_setups')->where('ra_shop_id', $u->ra_shop_id)->whereNotNull('verification_status')->exists(),
            'ra.website.page-copy', 'ra.website.public-contact' => $site(),
            'ra.website.home-content' => RaWebsiteHome::installed() && (RaWebsiteHome::homeEnabled() || RaWebsiteHome::repairModesEnabled()),
            'ra.website.sections' => RaWebsiteSections::enabled(),
            'ra.spt.part-views' => Spt\RaSptPartViews::available() && Spt\RaSptDashboard::enabled() && $spt(),
            'ra.spt.website' => Spt\RaSptDashboard::enabled() && $spt(),
            'ra.layouts' => RaShopLayouts::canChoose($u),
            'ra.shutdown' => RaShutdown::for($u),
            'ra.eva.alerts' => AgentPro\EvaReminders::on($u),
            'ra.my_email' => MyEmail\MyEmail::on($u),
            'ra.connector' => Connector\Connector::offers($u) !== [],
            'ra.eva.notes' => AgentPro\EvaShopNotes::on($u),
            'ra.logins' => Logins\Logins::for($u),
            'ra.appearance.index' => RaAppearance::enabled() && RaAppearance::shopInPilot((int) $u->ra_shop_id) && RaAppearance::eligible($u),
            'ra.notifications.settings' => RaNotificationPanel::available($u),
            'ra.sounds.mine', 'ra.sounds.shop' => \App\Support\RaSoundAlerts::available($u),
            'ra.account.devices' => $account,
            'ra.mobile_sessions.index' => $account && config('ra_mobile_staff.enabled'),
            'ra.till_pin.edit' => $account && config('ra_desktop_devices.enabled') && in_array($u->ra_role, config('ra_desktop_devices.pin_roles', []), true),
            'ra.customer_app.index' => config('ra_customer_market.enabled'),
            'ra.move' => RaShopMove::enabled(),
            'ra.switch.index' => config('ra_switch_import.enabled'),
            default => true,
        };
    }

    /** @return list<array{label:string,url:string,where:string,words:string,state:?string}> */
    public static function for($user): array
    {
        if (!$user) return [];
        $out = $user->ra_role === 'super_admin' ? self::admin() : self::shop($user);
        // The same page under the same name once; its words are kept together.
        $seen = [];
        foreach ($out as $i) {
            $k = mb_strtolower($i['label']).'|'.strtok($i['url'], '?');
            if (isset($seen[$k])) { $seen[$k]['words'] = trim($seen[$k]['words'].' '.$i['words']); $seen[$k]['state'] ??= $i['state']; } else $seen[$k] = $i;
        }
        $app = RaAppWeb::inside(); // the phone app has no pages where a shop pays us, nor Eva's while she is off there
        if (RaAppWeb::noEva()) foreach ($seen as &$i) $i['words'] = trim(preg_replace('/\b(eva|ai|gemini)\b\s*/i', '', $i['words']));
        unset($i);
        return array_values(array_filter($seen, fn ($i) => !($app && RaAppWeb::leftOut((string) parse_url($i['url'], PHP_URL_PATH))) && !RaAppWeb::webOnly($i['label'].' '.$i['words']) && !\App\Services\Staff\RaStaffRoles::blocks($user, (string) parse_url($i['url'], PHP_URL_PATH))));
    }

    /** Pages only (no plugins, apps or guides), by area, for the All pages screen. */
    public static function pages($user, ?string $except = null): \Illuminate\Support\Collection
    {
        $seen = [];
        return collect(self::for($user))->filter(function ($i) use (&$seen, $except) {
            if ($i['state'] !== null || $i['where'] === 'Help guide' || str_starts_with($i['where'], 'Plugin,') || str_starts_with($i['where'], 'App,')) return false;
            $path = parse_url($i['url'], PHP_URL_PATH);
            if ($path === $except || isset($seen[$i['url']])) return false;
            return $seen[$i['url']] = true;
        })->sortBy(fn ($i) => mb_strtolower($i['label']))->groupBy(fn ($i) => $i['where'] === 'Catalogue' ? 'Catalogue Management' : $i['where'])->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);
    }

    private static function item(string $label, string $url, string $where, string $words = '', ?string $state = null): array
    {
        return compact('label', 'url', 'where', 'words', 'state');
    }

    /** Super Admin pages whose own switch is off answer "not found", so they are left out. */
    private static function adminOpen(string $route): bool
    {
        return (bool) match ($route) {
            'ra.admin.ai-guide' => AgentPro\AiGuide::ready(),
            'ra.admin.platform-accounts' => RaPlatformAccounts::available(),
            'ra.admin.clear-test-data' => RaTestDataClear::enabled(),
            'ra.admin.billing.bank', 'ra.admin.billing.bank.setup' => RaBankTransfer::live(),
            'ra.admin.billing.delivery' => RaShopDelivery::adminVisible(),
            'ra.admin.browser_assist' => RaBrowserAssist::available(),
            'ra.admin.customer_app' => RaCustomerMarket::enabled(),
            'ra.admin.direct-debit' => RaDirectDebit::enabled(),
            'ra.admin.email-designs' => Email\RaEmailDesigns::enabled(),
            'ra.admin.google-drive' => RaGoogleDrive::available(),
            'ra.help.admin' => RaHelpGuides::available(),
            'ra.admin.image-storage' => RaProductImages::available(),
            'ra.trade-invite-terms.index' => RaTradeInvites::enabled() && RaTradeInviteTerms::available(),
            'ra.admin.live_support' => RaLiveSupport::enabled(),
            'ra.admin.watch' => (bool) config('ra_social_screens.watch_admin'),
            'ra.admin.marketing' => RaMarketing::enabled(),
            'ra.admin.marketing.plans' => RaMarketingPlans::plansOn(),
            'ra.price-drafts', 'ra.admin.stock-preview' => RaPriceDrafts::enabled(),
            'ra.reference-prices' => DevicePricing\RaReferencePrices::enabled(),
            'ra.stock-drafts' => RaStockDrafts::enabled(),
            'ra.admin.pos-releases' => RaPosUpdates::available(),
            'ra.admin.agent-pro' => AgentPro\AgentProSettings::ready(),
            'ra.admin.computers' => \Illuminate\Support\Facades\Schema::hasTable('ra_computer_rules'),
            'ra.admin.grow', 'ra.admin.academy' => \Illuminate\Support\Facades\Schema::hasTable('ra_seo_work_log'),
            'ra.admin.shop_jobs' => \Illuminate\Support\Facades\Schema::hasTable('ra_shop_job_plans'),
            'ra.admin.research' => RaResearch::available(),
            'ra.admin.moves' => RaShopMove::enabled(),
            'ra.admin.sms' => RaSms::available(),
            'ra.admin.page_help' => RaPageHelp::enabled(),
            'ra.admin.theme-catalogue' => RaThemeShop::enabled(),
            'ra.admin.wallet' => RaWallet::invitesOn() || RaWallet::walletOn(),
            'ra.support_chat.index' => RaSupportChat::enabled(),
            'ra.admin.financial_test' => false, // needs the old money-test copy's own database
            default => true,
        };
    }

    private static function admin(): array
    {
        $out = [];
        $names = array_keys(self::ADMIN);
        foreach (Route::getRoutes()->getRoutesByName() as $name => $r) {
            if (str_starts_with($name, 'ra.admin.') && in_array('GET', $r->methods(), true) && !str_contains($r->uri(), '{')
                && !preg_match('/callback|connect|frame|token|download|export/', $name)) $names[] = $name;
        }
        foreach (array_unique($names) as $name) {
            if (!Route::has($name) || !self::adminOpen($name)) continue;
            [$label, $words] = self::ADMIN[$name] ?? [ucfirst(str_replace(['-', '_', '.'], ' ', substr($name, 9))), ''];
            $out[] = self::item($label, route($name), 'Super Admin', $words);
        }
        return $out;
    }

    /** Every page by name with who may open it, whether or not it is on: route => [name, roles]. */
    public static function named(): array
    {
        return array_map(fn ($p) => [$p[0], $p[3]], self::PAGES);
    }

    /** This person's shop has the page switched on and they may open it. */
    public static function may(string $name, $user, array $features): bool
    {
        if (!Route::has($name) || (isset(self::PAGES[$name]) && !in_array($user->ra_role, self::PAGES[$name][3], true))) return false;
        $feature = self::NEEDS[$name] ?? RaRetailFeatureMap::key(route($name, [], false));
        return ($feature === null || ($features[$feature]['enabled'] ?? true)) && (!isset(self::PAGES[$name]) || self::open($name, $user));
    }

    private static function shop($user): array
    {
        $out = [];
        $extra = (array) config('ra_search.pages', []);
        // The sidebar is drawn for the signed-in person.
        if (auth()->id() === $user->id) foreach (RaStarterMenus::links($user) as $l) $out[$l['path']] = self::item($l['text'], $l['href'], $l['group'], $extra[$l['path']] ?? '');
        $features = RaShopFeatures::states((int) $user->ra_shop_id);
        foreach (self::PAGES as $name => [$label, $where, $words, $roles]) {
            if (!in_array($user->ra_role, $roles, true) || !Route::has($name)) continue;
            $feature = self::NEEDS[$name] ?? RaRetailFeatureMap::key(route($name, [], false));
            if (($feature !== null && !($features[$feature]['enabled'] ?? true)) || !self::open($name, $user)) continue;
            // A page the menu already has keeps the menu's name and gains these words.
            $path = route($name, [], false);
            if (isset($out[$path])) $out[$path]['words'] = trim($out[$path]['words'].' '.$label.' '.$words);
            else $out[$path] = self::item($label, route($name), $where, $words);
        }
        if (\App\Support\RaSimpler::on($user)) {
            if (RaHelpGuides::available() && RaHelpGuides::canRead($user)) $out['help'] = self::item('Help', route('ra.help'), 'Help for staff', 'staff help guides how to');
            if (\App\Support\RaW118ModuleAccess::allows($user, 'support')) $out['support'] = self::item('Contact platform support', route('ra.support'), 'Help for staff', 'staff help ask repair access problem');
        }
        if (\App\Support\RaSimpler::on($user) && in_array($user->ra_role, self::OM, true) && ($features['retail-stock']['enabled'] ?? false))
            $out['transfer'] = self::item('Transfer stock', route('ra.stock.index').'#branch-transfer', 'Stock', 'branch transfer stock transfer move stock between branches');
        if (RaPluginCards::on($user)) {
            if (!RaPlugins::on($user)) $out[] = self::item('Plugins', route('ra.features.shop'), 'Workspace', 'plugins apps features ask request buy');
            if (RaMarketingPlans::plansOn()) foreach (['Marketing plans' => 'marketing plan prices seo ads', 'AI plans' => 'ai plan prices repair agent eva'] as $n => $words)
                $out[] = self::item($n, route('ra.features.shop', ['tab' => 'plans', 'find' => $n]), 'Plugins', $words);
        }
        if (RaPlugins::on($user)) {
            $find = fn (string $n) => route('ra.features.shop', ['find' => $n]);
            foreach (RaPlugins::features($features, []) as $group => $cards) foreach ($cards as $c)
                $out[] = self::item($c['name'], $find($c['name']), 'Plugin, '.$group, $c['short'], $c['entitled'] ? ucfirst($c['status']) : 'Not in your plan');
            if (config('ra_platform_tools.features_catalogue')) foreach (RaIntegrationsDirectory::groups((int) $user->ra_shop_id) as $group => $apps) foreach ($apps as $a)
                $out[] = self::item($a['name'], $a['url'] ?? $find($a['name']), 'App, '.$group, $a['note'], $a['url'] ? null : RaIntegrationsDirectory::LABELS[$a['state']]);
        }
        if (RaHelpGuides::available() && RaHelpGuides::canRead($user) && Route::has('ra.help.show'))
            foreach (RaHelpGuides::search('', false) as $g) $out[] = self::item($g->title, route('ra.help.show', $g->slug), 'Help guide');
        return $out;
    }
}
