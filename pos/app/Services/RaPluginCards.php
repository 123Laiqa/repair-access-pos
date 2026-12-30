<?php

namespace App\Services;

use App\Models\User;
use App\Services\AgentPro\EvaVoice;
use App\Support\{RaIntegrationsDirectory, RaShopFeatures};
use Illuminate\Support\Facades\{DB, Route, Schema};
use Illuminate\Validation\ValidationException;

/**
 * The Plugins page as cards (owner, 30 Dec 2026): what each plugin does and connects to in a few points, Free or its price, and the
 * marketing and AI plans among them. The owner switches on and buys; managers may too if the owner allows it; everyone else can ask,
 * and the owner answers. Every price comes from Super Admin: one that isn't saved is never made up. Not in the phone app.
 */
final class RaPluginCards
{
    /** Where each feature works, in the shop's own words. */
    private const WHERE = [
        'retail-repairs' => 'your repair tickets, customers and stock', 'retail-buyback' => 'your stock, price lists and customer records', 'retail-checkout' => 'your stock, customers and receipts',
        'retail-accessories' => 'the till', 'retail-returns' => 'past sales and stock', 'retail-till' => 'the till', 'retail-stock' => 'the till, repairs and your branches', 'retail-procurement' => 'your suppliers and stock',
        'retail-catalogue' => 'the till, repairs and your website', 'retail-customers' => 'sales, repairs and your website', 'retail-support' => 'your customers and our support team', 'retail-trade' => 'other shops on the trade marketplace',
        'retail-corporate' => 'your business customers and repairs', 'retail-wholesale' => 'other shops and suppliers', 'retail-website' => 'your shop website and domain', 'retail-hardware' => 'your scanner, printer and cash drawer',
        'growth-centre' => 'your shop and our own team', 'retail-vat' => 'your sales and invoices', 'royal-mail' => 'your own Royal Mail Click & Drop account', 'repair-packaging' => 'postal repairs', 'website-order-alerts' => 'your website orders',
        'website-customer-receipts' => 'your website and shop email', 'website-merchandising' => 'the Buy page of your website', 'shared-catalogue' => 'our shared list of phone models', 'retail-customer-app' => 'your customers’ phones',
        'damaged-stock' => 'your stock and suppliers', 'stock-requests' => 'your branches', 'stock-warehouses' => 'your branches', 'stock-requests-peer' => 'your branches', 'sound-alerts' => 'each person’s own browser', 'gift-cards' => 'the till and refunds',
        'trade-credit' => 'the till and customer accounts', 'loyalty-points' => 'the till and customer records', 'ai-usage' => 'your AI chat, voice and videos', 'all-pages' => 'every page you can open', 'account-tools' => 'the top bar and your staff logins',
        'staff-roles' => 'your staff list', 'staff-commissions' => 'the till and your staff list', 'till-extras' => 'the till', 'till-care' => 'the till and your staff', 'stock-tools' => 'your products and stock', 'ticket-sections' => 'your repair tickets',
        'ticket-tools' => 'your repair tickets', 'repair-calculator' => 'your repair price list', 'expenses' => 'your till money and reports', 'simpler-screens' => 'the till, repairs, customers and stock pages', 'buying-tools' => 'your suppliers and stock',
        'customer-groups' => 'your customers, discounts and bills', 'invoice-tools' => 'your invoices and the till', 'store-credit' => 'the till, returns and customers', 'repeat-bills' => 'the till and customers', 'estimates' => 'your repairs and customers',
        'shop-dashboard' => 'your sales, repairs and branches', 'shop-reports' => 'your sales, repairs and stock', 'staff-hours' => 'your staff list and commission', 'repair-pickup-codes' => 'repairs that are ready to collect',
        'repair-diagnostics' => 'reports from your phone testing software', 'customer-display-signatures' => 'a tablet on your counter', 'accounting-sync' => 'your own Xero or QuickBooks', 'sell-parts' => 'the till and stock', 'sell-accessories' => 'the till and stock',
        'device-pricing' => 'Buy and Sell prices on the till and website', 'sell-devices' => 'the till and stock', 'catalogue-api' => 'your own website or app',
    ];
    /** What each group of apps joins up with in the POS. */
    private const APP_WHERE = ['Accounting' => 'your daily sales', 'Card readers and payments' => 'the till and payment links', 'Messages and phone' => 'your customers and repairs', 'Shipping' => 'your online orders', 'Device checks' => 'repairs and phones you buy',
        'Parts suppliers' => 'your purchase orders', 'Marketing and reviews' => 'your marketing pages', 'Sales channels' => 'your stock and orders', 'Staff and calendars' => 'your repair bookings and staff', 'Automation' => 'your POS records'];
    /** Features whose outside company charges for its own service. */
    private const OWN_FEES = ['royal-mail' => 'Royal Mail charges you for the postage.', 'accounting-sync' => 'Your accounting company may charge for its own plan.'];
    /** Ours, with nothing of an outside company in them. */
    private const OUR_APPS = ['Webhooks (Zapier, Make)', 'Public REST API'];

    public static function ready(int $shop): bool
    {
        return EvaVoice::named((string) config('ra_starter_menus.plugin_cards_shops'), $shop) && Schema::hasTable('ra_plugin_requests') && Schema::hasColumn('ra_shops', 'plugins_managers_buy');
    }

    public static function on(?User $u): bool
    {
        // 'AI plan' is one of the words the phone app leaves out, so this is false in the app and while its page list is made.
        return $u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && $u->ra_role !== 'super_admin' && empty($u->ra_support_grant_id) && !RaAppWeb::webOnly('AI plan')
            && Route::has('ra.features.shop') && self::ready((int) $u->ra_shop_id) && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists();
    }

    public static function managersBuy(int $shop): bool
    {
        return (bool) DB::table('ra_shops')->where('id', $shop)->value('plugins_managers_buy');
    }

    public static function mayBuy(User $u): bool
    {
        return $u->ra_role === 'owner' || ($u->ra_role === 'manager' && self::managersBuy((int) $u->ra_shop_id));
    }

    // ---- the cards -------------------------------------------------------------------------------------------

    /** @return array<string, list<array>> cards by group */
    public static function cards(int $shop, array $connections): array
    {
        return self::plans($shop) + self::paid($shop) + self::features($shop, $connections) + self::apps($shop);
    }

    private static function features(int $shop, array $connections): array
    {
        $out = [];
        foreach (\App\Support\RaPlugins::features(RaShopFeatures::states($shop), $connections) as $group => $items) foreach ($items as $c) {
            $points = array_values(array_filter(array_map('trim', preg_split('/(?<=[.])\s+/', trim($c['short'].' '.$c['more'])))));
            $rest = implode(' ', array_splice($points, 3));
            if (isset(self::WHERE[$c['key']])) $points[] = 'Works with '.self::WHERE[$c['key']].'.';
            if (isset(self::OWN_FEES[$c['key']])) $points[] = self::OWN_FEES[$c['key']];
            $growth = $c['key'] === 'growth-centre';
            $out[$group][] = ['kind' => 'feature', 'item' => $c['key'], 'points' => $points, 'rest' => $rest, 'paid' => $growth || !$c['entitled'],
                'price' => !$c['entitled'] ? 'Not in your plan' : ($growth ? 'Prices inside' : 'Free')] + $c;
        }
        return $out;
    }

    private static function apps(int $shop): array
    {
        if (!config('ra_platform_tools.features_catalogue')) return [];
        $out = [];
        foreach (RaIntegrationsDirectory::groups($shop) as $group => $items) foreach (collect($items)->sortByDesc(fn ($i) => $i['url'] !== null) as $i) {
            $ours = in_array($i['name'], self::OUR_APPS, true);
            $points = [$i['note'], 'Works with '.(self::APP_WHERE[$group] ?? 'your POS').'.'];
            if ($i['url']) $points[] = $ours ? 'Press Connect to set it up.' : 'Press Connect and use your own '.$i['name'].' account.';
            if (!$ours && $i['state'] === 'ready') $points[] = 'Free from us. '.$i['name'].' may charge its own fees.';
            $out[$group][] = ['kind' => 'app', 'item' => $i['name'], 'name' => $i['name'], 'points' => $points, 'paid' => false, 'status' => $i['state'] === 'ready' ? 'ready' : 'soon',
                'price' => $i['state'] === 'ready' ? 'Free' : RaIntegrationsDirectory::LABELS[$i['state']], 'url' => $i['url']];
        }
        return $out;
    }

    /** Marketing plans and AI plans: one card for each plan (AI, Human and AI + Human are choices on one card), with the price saved in Super Admin. */
    private static function plans(int $shop): array
    {
        if (!RaMarketingPlans::plansOn()) return [];
        $open = RaMarketingPlans::openRequests($shop)->keyBy('plan_id');
        $out = [];
        foreach (RaMarketingPlans::plans()->groupBy(fn ($p) => str_starts_with((string) $p->key, 'agent-') ? 'agent|'.$p->name : 'plan|'.($p->delivery ? RaMarketingPlans::serviceOf($p) : $p->name)) as $key => $plans) {
            [$type, $name] = explode('|', $key, 2);
            $first = $plans->first();
            $points = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $first->features))));
            if (!$points && $first->summary) $points = [$first->summary];
            $rest = implode('. ', array_map(fn ($p) => rtrim($p, '.'), array_splice($points, 4)));
            $points[] = 'Works with your POS, your website and the marketing pages you connect.';
            $options = $plans->map(fn ($p) => ['id' => (int) $p->id, 'label' => $p->delivery ?: $p->name, 'price' => self::monthly($p->price_pence), 'can' => $p->price_pence !== null,
                'state' => ($r = $open->get($p->id)) ? ($r->status === 'subscribed' ? 'on' : 'chosen') : 'off'])->values()->all();
            $prices = $plans->pluck('price_pence')->filter(fn ($p) => $p !== null);
            $tag = $prices->isEmpty() ? self::monthly(null) : ($prices->unique()->count() > 1 ? 'From ' : '').self::monthly((int) $prices->min());
            $out[$type === 'agent' ? 'AI plans' : 'Marketing plans'][] = ['kind' => 'plan', 'item' => $type.'-'.$first->id, 'name' => $name, 'points' => $points, 'rest' => $rest, 'paid' => true, 'price' => $tag, 'options' => $options,
                'status' => collect($options)->contains('state', 'on') ? 'on' : 'off',
                'words' => 'marketing plan plans '.($type === 'agent' || $plans->contains(fn ($p) => preg_match('/\bAI\b/', $p->delivery.' '.$p->name.' '.RaMarketingPlans::serviceOf($p)) === 1) ? 'ai plan plans' : '')];
        }
        return array_filter(['AI plans' => $out['AI plans'] ?? [], 'Marketing plans' => $out['Marketing plans'] ?? []]);
    }

    /** Websites, apps and pay-as-you-go services we sell. */
    private static function paid(int $shop): array
    {
        $out = [];
        if (Route::has('ra.store') && Schema::hasTable('ra_platform_products')) {
            $store = app(RaPlatformStore::class); $mine = $store->subscriptions($shop);
            $mode = Schema::hasColumn('ra_shops', 'business_mode') ? (DB::table('ra_shops')->where('id', $shop)->value('business_mode') ?: 'retail') : 'retail';
            foreach ($store->products() as $p) {
                if ($mode !== 'both' && $p->audience !== $mode) continue;
                $has = in_array($mine->get($p->id)?->status, ['active', 'past_due'], true); $can = $p->annual_fee_pence > 0 || $p->setup_fee_pence > 0;
                $out['Websites and apps'][] = ['kind' => 'product', 'item' => (string) $p->id, 'name' => $p->name, 'paid' => true, 'can' => $can, 'status' => $has ? 'on' : 'off',
                    'points' => array_merge(array_values(array_filter(array_map('trim', preg_split('/(?<=[.])\s+/', (string) $p->description)))), ['Works with your POS stock, prices and orders.', 'Press Buy to pay by card on our payment page.']),
                    'price' => !$can ? self::monthly(null) : implode(', then ', array_filter([$p->setup_fee_pence > 0 ? RaSalesSite::price((int) $p->setup_fee_pence).' set-up' : '', $p->annual_fee_pence > 0 ? RaSalesSite::price((int) $p->annual_fee_pence).' a year' : '']))];
            }
        }
        if (Route::has('ra.services') && RaResell::shopFacing()) foreach (RaResell::forShop($shop) as $k => $s) {
            $can = $s['price_pence'] > 0;
            $out['Pay as you go'][] = ['kind' => 'service', 'item' => $k, 'name' => $s['name'], 'paid' => true, 'can' => $can, 'status' => $s['on'] ? 'on' : 'off',
                'points' => [$s['note'], 'Runs through our account: you don’t sign up anywhere or add keys.', 'You pay for each '.$s['unit'].' used, up to '.number_format($s['cap']).' a month.'],
                'price' => $can ? RaSalesSite::price($s['price_pence']).' per '.$s['unit'] : self::monthly(null)];
        }
        return $out;
    }

    private static function monthly(?int $pence): string
    {
        return $pence === null ? 'Price to be confirmed' : ($pence === 0 ? 'Free' : RaSalesSite::price($pence).' a month');
    }

    /** One thing that can be asked for or bought, as it stands now. Null when this shop has no such card. */
    public static function find(int $shop, string $kind, string $item): ?array
    {
        if ($kind === 'plan') {
            foreach (self::plans($shop) as $cards) foreach ($cards as $c) foreach ($c['options'] as $o) if ((string) $o['id'] === $item)
                return ['name' => $o['label'] === $c['name'] ? $c['name'] : $c['name'].': '.$o['label'], 'price' => $o['price'], 'can' => $o['can'], 'on' => $o['state'] !== 'off'];
            return null;
        }
        $groups = match ($kind) { 'feature' => self::features($shop, []), 'app' => self::apps($shop), 'service', 'product' => self::paid($shop), default => [] };
        foreach ($groups as $cards) foreach ($cards as $c) if ($c['kind'] === $kind && $c['item'] === $item)
            return ['name' => $c['name'], 'price' => $c['price'], 'on' => $kind === 'feature' ? $c['preferred'] : $c['status'] === 'on', 'url' => $c['url'] ?? null,
                'can' => match ($kind) { 'feature' => $c['entitled'], 'app' => $c['url'] !== null, default => $c['can'] }];
        return null;
    }

    // ---- switching on, buying and asking ---------------------------------------------------------------------

    /** Switches on or chooses one thing. Returns [what to tell the person, an address to go to or null]. */
    public static function get(int $shop, string $kind, string $item, User $by): array
    {
        $c = self::find($shop, $kind, $item) ?? abort(404);
        if (!$c['can']) throw ValidationException::withMessages(['plugin' => $kind === 'feature' ? $c['name'].' is not in your plan.' : $c['name'].' can’t be chosen yet.']);
        if ($c['on']) return [$c['name'].' is already on or chosen.', null];
        if ($kind === 'app') return ['', $c['url']];
        if ($kind === 'product') return [$c['name'].' is on.', app(RaPlatformStore::class)->checkout($shop, (int) $by->id, (int) $item, route('ra.features.shop', ['bought' => 1]), route('ra.features.shop'))];
        if ($kind === 'feature') { app(RaFeaturePreferences::class)->apply($shop, (int) $by->id, [$item => true]); return [$c['name'].' is on.', null]; }
        if ($kind === 'service') {
            RaResell::setShop($shop, $item, true, (int) $by->id);
            self::audit($shop, (int) $by->id, 'resell.shop_toggle', ['service' => $item, 'enabled' => true]);
            return [$c['name'].' is on. You pay '.$c['price'].'.', null];
        }
        if ($by->ra_role === 'owner' && RaBankTransfer::plansOpen($shop) && str_starts_with((string) DB::table('ra_marketing_plans')->where('id', (int) $item)->value('key'), 'agent-'))
            return ['', route('ra.billing.bank.show', RaBankTransfer::plan($shop, (int) $item, (int) $by->id)->id)];
        RaMarketingPlans::choose($shop, DB::table('ra_marketing_plans')->where('id', (int) $item)->where('active', true)->first() ?? abort(404), (int) $by->id);
        return ['Your choice of '.$c['name'].' is saved. We’ll contact you to set up payment, and nothing is charged until then.', null];
    }

    public static function ask(User $u, string $kind, string $item, ?string $note): string
    {
        $shop = (int) $u->ra_shop_id;
        $c = self::find($shop, $kind, $item) ?? abort(404);
        if (!$c['can'] || $c['on']) throw ValidationException::withMessages(['plugin' => $c['name'].' can’t be asked for right now.']);
        $new = DB::transaction(function () use ($shop, $kind, $item, $c, $note, $u) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            if (self::waiting($shop)->contains(fn ($r) => $r->kind === $kind && $r->item === $item)) return false;
            return DB::table('ra_plugin_requests')->insertGetId(['ra_shop_id' => $shop, 'kind' => $kind, 'item' => $item, 'name' => $c['name'], 'price' => $c['price'], 'note' => $note ?: null,
                'requested_by' => $u->id, 'status' => 'waiting', 'created_at' => now(), 'updated_at' => now()]);
        });
        if (!$new) return $c['name'].' has already been asked for. The shop owner will answer.';
        self::audit($shop, (int) $u->id, 'plugin.asked', ['kind' => $kind, 'item' => $item]);
        foreach (DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->whereNull('deleted_at')->pluck('id') as $owner)
            self::tell($new, (int) $owner, 'Someone asked for a plugin', $u->name.' asked for something on the Plugins page.');
        return 'Sent. The shop owner will answer your request for '.$c['name'].'.';
    }

    public static function waiting(int $shop)
    {
        return DB::table('ra_plugin_requests as r')->leftJoin('users as u', 'u.id', '=', 'r.requested_by')->where('r.ra_shop_id', $shop)->where('r.status', 'waiting')->orderBy('r.id')->get(['r.*', 'u.name as who']);
    }

    /** The owner's answer. Yes does it now, at today's price; an app or a website goes on to its own page. */
    public static function answer(User $owner, int $id, bool $yes, string $shownPrice): array
    {
        $shop = (int) $owner->ra_shop_id;
        $out = DB::transaction(function () use ($owner, $shop, $id, $yes, $shownPrice) {
            $r = DB::table('ra_plugin_requests')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            if ($r->status !== 'waiting') return ['That request has already been answered.', null, null];
            $go = ['You said no to '.$r->name.'.', null];
            if ($yes) {
                $now = self::find($shop, $r->kind, $r->item);
                if (!$now) throw ValidationException::withMessages(['plugin' => $r->name.' is no longer offered.']);
                if ($now['price'] !== $shownPrice) throw ValidationException::withMessages(['plugin' => 'The price of '.$r->name.' has changed to '.$now['price'].'. Please check it and answer again.']);
                $go = self::get($shop, $r->kind, $r->item, $owner);
            }
            DB::table('ra_plugin_requests')->where('id', $id)->update(['status' => $yes ? 'approved' : 'declined', 'decided_by' => $owner->id, 'decided_at' => now(), 'updated_at' => now()]);
            return [...$go, (int) $r->requested_by];
        });
        if ($out[2]) {
            self::audit($shop, (int) $owner->id, $yes ? 'plugin.request_approved' : 'plugin.request_declined', ['request' => $id]);
            self::tell($id, $out[2], $yes ? 'The owner said yes to your plugin' : 'The owner said no to your plugin', 'Open Plugins to see it.');
        }
        return [$out[0], $out[1]];
    }

    public static function letManagers(User $owner, bool $on): void
    {
        DB::table('ra_shops')->where('id', $owner->ra_shop_id)->update(['plugins_managers_buy' => $on, 'updated_at' => now()]);
        self::audit((int) $owner->ra_shop_id, (int) $owner->id, 'plugin.managers_buy', ['on' => $on]);
    }

    private static function tell(int $request, int $user, string $title, string $body): void
    {
        if (Schema::hasTable('ra_user_notifications')) DB::table('ra_user_notifications')->insert(['user_id' => $user, 'kind' => 'plugin', 'dedupe_key' => "plugin-$request-".($title === 'Someone asked for a plugin' ? 'asked' : 'answered'), 'title' => $title, 'body' => $body, 'path' => '/pos/manage-features', 'created_at' => now(), 'updated_at' => now()]);
    }

    private static function audit(int $shop, int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
