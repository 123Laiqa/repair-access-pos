<?php

namespace App\Http\Controllers;

use App\Services\Connections\{RaDeviceChecks as Checks, RaWooCommerce as Woo};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Batch 8: IMEI device checks and WooCommerce stock sync. */
class RaConnectionsController extends Controller
{
    private function shopUser(Request $r, array $roles): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, $roles, true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    private function branchIds(object $u): array
    {
        $ids = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->pluck('id')->all();
        if ($u->ra_role !== 'owner') $ids = DB::table('ra_branch_user')->where('user_id', $u->id)->whereIn('ra_branch_id', $ids)->pluck('ra_branch_id')->all();
        return array_map('intval', $ids);
    }

    public function checks(Request $r)
    {
        abort_unless(Checks::available(), 403);
        $u = $this->shopUser($r, ['owner', 'manager', 'staff']);
        $branches = DB::table('ra_branches')->whereIn('id', $this->branchIds($u))->orderBy('name')->get(['id', 'name']);
        $recent = DB::table('ra_device_checks as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->where('c.ra_shop_id', $u->ra_shop_id)
            ->when($u->ra_role === 'staff', fn ($q) => $q->whereIn('c.ra_branch_id', $this->branchIds($u)))
            ->orderByDesc('c.id')->limit(30)->get(['c.*', 'u.name as by']);
        return view('ra.connections.checks', ['branches' => $branches, 'recent' => $recent, 'used' => Checks::usedToday((int) $u->ra_shop_id),
            'limit' => (int) config('ra_connections.imei_daily_limit'), 'price' => (int) config('ra_connections.imei_price_pence'),
            'testMode' => config('ra_connections.imei_provider') === 'fake', 'result' => session('check_id') ? DB::table('ra_device_checks')->where('id', session('check_id'))->where('ra_shop_id', $u->ra_shop_id)->first() : null]);
    }

    public function runCheck(Request $r)
    {
        abort_unless(Checks::available(), 403);
        $u = $this->shopUser($r, ['owner', 'manager', 'staff']);
        $d = $r->validate(['imei' => 'required|string|max:30', 'reason' => 'required|in:'.implode(',', array_keys(Checks::REASONS)),
            'branch_id' => 'required|integer', 'repair' => 'nullable|string|max:20']);
        abort_unless(in_array((int) $d['branch_id'], $this->branchIds($u), true), 403);
        $repairId = null;
        if (!empty($d['repair']) && preg_match('/^(?:RA-?R)?(\d{1,10})$/i', trim($d['repair']), $m)) {
            $repairId = (int) $m[1];
            abort_unless(DB::table('ra_repairs')->where('id', $repairId)->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_branch_id', $this->branchIds($u))->exists(), 404);
        }
        $check = Checks::run((int) $u->ra_shop_id, (int) $d['branch_id'], (int) $u->id, $d['imei'], $d['reason'], $repairId);
        return redirect()->route('ra.device-checks')->with('check_id', $check->id);
    }

    /**
     * Free format check (brief 17 Dec, item 14): 15 digits and a valid check digit, worked out here. Nothing is sent to a provider,
     * saved or counted towards the daily limit, and it says nothing about lost, stolen, blocked or finance status.
     */
    public function formatCheck(Request $r)
    {
        abort_unless(Checks::available(), 403);
        $this->shopUser($r, ['owner', 'manager', 'staff']);
        $d = $r->validate(['format_imei' => 'required|string|max:30']);
        $digits = preg_replace('/[\s-]+/', '', $d['format_imei']);
        $ok = Checks::normalise($d['format_imei']) !== null;
        $why = $ok ? null : (preg_match('/^\d{15}$/', $digits) ? 'The last digit (check digit) does not match, so it was probably typed or read wrongly.'
            : 'An IMEI has exactly 15 digits. This one has '.strlen(preg_replace('/\D/', '', $digits)).(preg_match('/\D/', $digits) ? ' digits and other characters.' : ' digits.'));
        return redirect()->route('ra.device-checks')->with('format_check', ['ok' => $ok, 'why' => $why])->withInput(['format_imei' => $d['format_imei']]);
    }

    public function woo(Request $r)
    {
        abort_unless(Woo::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $c = Woo::connection((int) $u->ra_shop_id);
        $states = $c ? DB::table('ra_woocommerce_product_links')->where('ra_shop_id', $u->ra_shop_id)->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state') : collect();
        $problems = $c ? DB::table('ra_woocommerce_product_links as l')->join('ra_products as p', 'p.id', '=', 'l.ra_product_id')->where('l.ra_shop_id', $u->ra_shop_id)
            ->whereIn('l.state', ['not_found', 'failed'])->orderBy('p.name')->limit(50)->get(['p.name', 'p.sku', 'l.state', 'l.last_error']) : collect();
        $branches = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->orderBy('name')->get(['id', 'name']);
        $ordersOn = Woo::ordersOn();
        $orders = $c && $ordersOn ? Woo::orders((int) $u->ra_shop_id) : collect();
        return view('ra.connections.woocommerce', compact('c', 'states', 'problems', 'branches', 'ordersOn', 'orders'));
    }

    public function saveWoo(Request $r)
    {
        abort_unless(Woo::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['store_url' => 'required|string|max:255', 'consumer_key' => 'nullable|string|max:60', 'consumer_secret' => 'nullable|string|max:60',
            'branch_id' => 'nullable|integer', 'push_prices' => 'nullable|boolean', 'import_orders' => 'nullable|boolean']);
        Woo::save((int) $u->ra_shop_id, $d, (int) $u->id);
        return redirect()->route('ra.woocommerce')->with('status', 'Saved. Use Test connection, then Start syncing when you are ready.');
    }

    public function wooAction(Request $r, string $action)
    {
        abort_unless(Woo::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $shop = (int) $u->ra_shop_id;
        $msg = match ($action) {
            'test' => Woo::test($shop),
            'start' => (Woo::setActive($shop, true, (int) $u->id) ?? 'Syncing started. Stock levels go to your store every few minutes.'),
            'pause' => (Woo::setActive($shop, false, (int) $u->id) ?? 'Syncing paused. Your store keeps the last numbers it was sent.'),
            'sync' => (function () use ($shop) { $c = Woo::sync($shop); $n = Woo::ordersOn() ? ' New web orders: '.Woo::importOrders($shop).'.' : ''; return "Updated {$c['updated']}, no change {$c['unchanged']}, not in the store {$c['not_found']}, failed {$c['failed']}.".$n; })(),
            'disconnect' => (Woo::disconnect($shop, (int) $u->id) ?? 'Disconnected. The key is deleted from Repair Access; you can also revoke it in WooCommerce.'),
            default => abort(404),
        };
        return redirect()->route('ra.woocommerce')->with('status', $msg);
    }

    public function wooOrder(Request $r, int $id, string $action)
    {
        abort_unless(Woo::ordersOn(), 403);
        $u = $this->shopUser($r, ['owner']);
        $shop = (int) $u->ra_shop_id;
        $msg = match ($action) {
            'accept' => (Woo::acceptOrder($shop, (int) $u->id, $id) ?? 'Order accepted. The items were taken out of POS stock.'),
            'complete' => (function () use ($r, $shop, $u, $id) {
                $d = $r->validate(['tracking' => 'nullable|string|max:64', 'carrier' => 'nullable|string|max:60']);
                Woo::completeOrder($shop, (int) $u->id, $id, $d['tracking'] ?? null, $d['carrier'] ?? null);
                return 'Order marked completed in your store.';
            })(),
            'ignore' => (Woo::ignoreOrder($shop, (int) $u->id, $id) ?? 'Order left out of the POS. Stock was not changed.'),
            default => abort(404),
        };
        return redirect()->route('ra.woocommerce')->with('status', $msg);
    }

    public function klaviyo(Request $r)
    {
        abort_unless(\App\Services\Connections\RaKlaviyo::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $c = \App\Services\Connections\RaKlaviyo::connection((int) $u->ra_shop_id);
        $counts = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $u->ra_shop_id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $waiting = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $u->ra_shop_id)->where(fn ($q) => $q->whereNull('klaviyo_status')->orWhereColumn('klaviyo_status', '!=', 'status'))->count();
        return view('ra.connections.klaviyo', compact('c', 'counts', 'waiting'));
    }

    public function klaviyoSave(Request $r)
    {
        abort_unless(\App\Services\Connections\RaKlaviyo::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['api_key' => 'nullable|string|max:80', 'list_id' => 'required|string|max:20']);
        \App\Services\Connections\RaKlaviyo::save((int) $u->ra_shop_id, (int) $u->id, $d['api_key'] ?? null, $d['list_id']);
        return redirect()->route('ra.klaviyo')->with('status', 'Saved. Use Start syncing when you are ready.');
    }

    public function klaviyoAction(Request $r, string $action)
    {
        abort_unless(\App\Services\Connections\RaKlaviyo::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $shop = (int) $u->ra_shop_id;
        $msg = match ($action) {
            'start' => (\App\Services\Connections\RaKlaviyo::setActive($shop, (int) $u->id, true) ?? 'Syncing started.'),
            'pause' => (\App\Services\Connections\RaKlaviyo::setActive($shop, (int) $u->id, false) ?? 'Syncing paused.'),
            'sync' => (function () use ($shop) { $c = \App\Services\Connections\RaKlaviyo::sync($shop);
                return "Added {$c['added']}, unsubscribed in Klaviyo {$c['unsubscribed_there']}, unsubscribed here from Klaviyo {$c['unsubscribed_here']}, failed {$c['failed']}."; })(),
            'disconnect' => (\App\Services\Connections\RaKlaviyo::disconnect($shop, (int) $u->id) ?? 'Disconnected. The key is deleted from Repair Access.'),
            default => abort(404),
        };
        return redirect()->route('ra.klaviyo')->with('status', $msg);
    }

    public function mailchimp(Request $r)
    {
        abort_unless(\App\Services\Connections\RaMailchimp::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $c = \App\Services\Connections\RaMailchimp::connection((int) $u->ra_shop_id);
        $counts = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $u->ra_shop_id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $waiting = DB::table('ra_newsletter_subscribers')->where('ra_shop_id', $u->ra_shop_id)->where(fn ($q) => $q->whereNull('mailchimp_status')->orWhereColumn('mailchimp_status', '!=', 'status'))->count();
        return view('ra.connections.mailchimp', compact('c', 'counts', 'waiting'));
    }

    public function mailchimpSave(Request $r)
    {
        abort_unless(\App\Services\Connections\RaMailchimp::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['api_key' => 'nullable|string|max:60', 'list_id' => 'required|string|max:20']);
        \App\Services\Connections\RaMailchimp::save((int) $u->ra_shop_id, (int) $u->id, $d['api_key'] ?? null, $d['list_id']);
        return redirect()->route('ra.mailchimp')->with('status', 'Saved. Use Start syncing when you are ready.');
    }

    public function mailchimpAction(Request $r, string $action)
    {
        abort_unless(\App\Services\Connections\RaMailchimp::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $shop = (int) $u->ra_shop_id;
        $msg = match ($action) {
            'start' => (\App\Services\Connections\RaMailchimp::setActive($shop, (int) $u->id, true) ?? 'Syncing started.'),
            'pause' => (\App\Services\Connections\RaMailchimp::setActive($shop, (int) $u->id, false) ?? 'Syncing paused.'),
            'sync' => (function () use ($shop) { $c = \App\Services\Connections\RaMailchimp::sync($shop);
                return "Added {$c['added']}, unsubscribed in Mailchimp {$c['unsubscribed_there']}, unsubscribed here from Mailchimp {$c['unsubscribed_here']}, failed {$c['failed']}."; })(),
            'disconnect' => (\App\Services\Connections\RaMailchimp::disconnect($shop, (int) $u->id) ?? 'Disconnected. The key is deleted from Repair Access.'),
            default => abort(404),
        };
        return redirect()->route('ra.mailchimp')->with('status', $msg);
    }

    public function shipstation(Request $r)
    {
        abort_unless(\App\Services\Connections\RaShipStation::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $c = \App\Services\Connections\RaShipStation::connection((int) $u->ra_shop_id);
        $open = DB::table('ra_marketplace_orders')->where('ra_shop_id', $u->ra_shop_id)->whereIn('status', ['new', 'accepted'])->whereNull('tracking_number')->count();
        return view('ra.connections.shipstation', compact('c', 'open'));
    }

    public function shipstationSave(Request $r)
    {
        abort_unless(\App\Services\Connections\RaShipStation::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['api_key' => 'nullable|string|max:80', 'api_secret' => 'nullable|string|max:80']);
        \App\Services\Connections\RaShipStation::save((int) $u->ra_shop_id, (int) $u->id, $d['api_key'] ?? null, $d['api_secret'] ?? null);
        return redirect()->route('ra.shipstation')->with('status', 'Saved. Use Start importing when you are ready.');
    }

    public function shipstationAction(Request $r, string $action)
    {
        abort_unless(\App\Services\Connections\RaShipStation::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $shop = (int) $u->ra_shop_id;
        $msg = match ($action) {
            'start' => (\App\Services\Connections\RaShipStation::setActive($shop, (int) $u->id, true) ?? 'Tracking import started.'),
            'pause' => (\App\Services\Connections\RaShipStation::setActive($shop, (int) $u->id, false) ?? 'Tracking import paused.'),
            'sync' => (function () use ($shop) { $c = \App\Services\Connections\RaShipStation::sync($shop);
                return "Tracking added to {$c['tracked']} orders ({$c['shipped']} marked shipped). Shipments not matched: {$c['unmatched']}."; })(),
            'disconnect' => (\App\Services\Connections\RaShipStation::disconnect($shop, (int) $u->id) ?? 'Disconnected. The key and secret are deleted from Repair Access.'),
            default => abort(404),
        };
        return redirect()->route('ra.shipstation')->with('status', $msg);
    }

    public function paypal(Request $r)
    {
        abort_unless(config('ra_paypal.enabled'), 403);
        $u = $this->shopUser($r, ['owner']);
        $s = DB::table('ra_paypal_settings')->where('ra_shop_id', $u->ra_shop_id)->first();
        return view('ra.connections.paypal', compact('s'));
    }

    public function paypalSave(Request $r)
    {
        abort_unless(config('ra_paypal.enabled'), 403);
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['client_id' => 'required|string|max:120|regex:/^[A-Za-z0-9_-]{20,120}$/', 'secret' => 'nullable|string|max:120|regex:/^[A-Za-z0-9_-]{20,120}$/',
            'sandbox' => 'nullable|boolean', 'enabled' => 'nullable|boolean']);
        $old = DB::table('ra_paypal_settings')->where('ra_shop_id', $u->ra_shop_id)->first();
        if (empty($d['secret']) && !$old) return back()->withErrors(['secret' => 'Paste the secret from your PayPal app.']);
        $row = ['client_id' => $d['client_id'], 'sandbox' => $r->boolean('sandbox'), 'enabled' => $r->boolean('enabled'), 'updated_by' => $u->id, 'updated_at' => now()]
            + (!empty($d['secret']) ? ['secret_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString($d['secret'])] : []);
        // Check the app before saving: a wrong key would otherwise only show up when a customer tries to pay.
        \App\Services\RepairPay\PayPalRepairPayGateway::token((object) ($row + ['secret_encrypted' => $row['secret_encrypted'] ?? $old->secret_encrypted]));
        DB::table('ra_paypal_settings')->updateOrInsert(['ra_shop_id' => $u->ra_shop_id], $row + ['checked_at' => now()] + ($old ? [] : ['created_at' => now()]));
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => 'paypal.saved',
            'details' => json_encode(['sandbox' => $row['sandbox'], 'enabled' => $row['enabled']]), 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.paypal')->with('status', $row['enabled'] ? 'Saved. Customers now see "Pay with PayPal" on payment links.' : 'Saved. PayPal is not offered to customers until you tick "Offer PayPal".');
    }

    public function payLater(Request $r, string $provider)
    {
        abort_unless(\App\Services\RepairPay\PayLaterSettings::on($provider), 403);
        $u = $this->shopUser($r, ['owner']);
        $s = \App\Services\RepairPay\PayLaterSettings::row((int) $u->ra_shop_id, $provider);
        $name = \App\Services\RepairPay\PayLaterSettings::PROVIDERS[$provider];
        return view('ra.connections.pay_later', compact('s', 'provider', 'name'));
    }

    public function payLaterSave(Request $r, string $provider)
    {
        abort_unless(\App\Services\RepairPay\PayLaterSettings::on($provider), 403);
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['account_id' => 'required|string|max:120|regex:/^[A-Za-z0-9_.:-]{3,120}$/', 'secret' => 'nullable|string|max:200|regex:/^[\x21-\x7E]{8,200}$/',
            'sandbox' => 'nullable|boolean', 'enabled' => 'nullable|boolean']);
        $old = \App\Services\RepairPay\PayLaterSettings::row((int) $u->ra_shop_id, $provider);
        if (empty($d['secret']) && !$old) return back()->withErrors(['secret' => 'Paste the secret from your '.\App\Services\RepairPay\PayLaterSettings::PROVIDERS[$provider].' account.']);
        $row = ['account_id' => $d['account_id'], 'sandbox' => $r->boolean('sandbox'), 'enabled' => $r->boolean('enabled'), 'updated_by' => $u->id, 'updated_at' => now()]
            + (!empty($d['secret']) ? ['secret_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString($d['secret'])] : []);
        // Check the account before saving, so a wrong key never reaches a customer.
        \App\Services\RepairPay\PayLaterSettings::check($provider, (object) ($row + ['secret_encrypted' => $row['secret_encrypted'] ?? $old->secret_encrypted]));
        DB::table('ra_pay_later_settings')->updateOrInsert(['ra_shop_id' => $u->ra_shop_id, 'provider' => $provider], $row + ['checked_at' => now()] + ($old ? [] : ['created_at' => now()]));
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => $provider.'.saved',
            'details' => json_encode(['sandbox' => $row['sandbox'], 'enabled' => $row['enabled']]), 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.pay-later', $provider)->with('status', $row['enabled'] ? 'Saved. Customers now see this option on payment links.' : 'Saved. Customers don\'t see it until you tick "Offer on payment links".');
    }

    public function aircall(Request $r)
    {
        abort_unless(\App\Services\Connections\RaAircall::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $c = \App\Services\Connections\RaAircall::connection((int) $u->ra_shop_id);
        $hook = $c ? \App\Services\Connections\RaAircall::hookUrl($c) : null;
        return view('ra.connections.aircall', compact('c', 'hook'));
    }

    public function aircallSave(Request $r)
    {
        abort_unless(\App\Services\Connections\RaAircall::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['api_id' => 'required|string|max:80', 'api_token' => 'nullable|string|max:80', 'webhook_token' => 'nullable|string|max:120']);
        \App\Services\Connections\RaAircall::save((int) $u->ra_shop_id, (int) $u->id, $d['api_id'], $d['api_token'] ?? null, $d['webhook_token'] ?? null);
        return redirect()->route('ra.aircall')->with('status', 'Saved. Add the webhook address below in Aircall, then use Start.');
    }

    public function aircallAction(Request $r, string $action)
    {
        abort_unless(\App\Services\Connections\RaAircall::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $shop = (int) $u->ra_shop_id;
        $msg = match ($action) {
            'start' => (\App\Services\Connections\RaAircall::setActive($shop, (int) $u->id, true) ?? 'Caller look-up started.'),
            'pause' => (\App\Services\Connections\RaAircall::setActive($shop, (int) $u->id, false) ?? 'Caller look-up paused.'),
            'disconnect' => (\App\Services\Connections\RaAircall::disconnect($shop, (int) $u->id) ?? 'Disconnected. The token is deleted from Repair Access. Remove the webhook in Aircall too.'),
            default => abort(404),
        };
        return redirect()->route('ra.aircall')->with('status', $msg);
    }

    /** Aircall posts call events here. Always answers 200 so Aircall doesn't retry ignored events. */
    public function aircallHook(Request $r, string $token)
    {
        return response()->json(['result' => \App\Services\Connections\RaAircall::handle($token, (array) $r->json()->all())]);
    }

    public function parcel2go(Request $r)
    {
        abort_unless(\App\Services\Connections\RaParcel2Go::available(), 403);
        $u = $this->shopUser($r, ['owner', 'manager']);
        $s = \App\Services\Connections\RaParcel2Go::settings((int) $u->ra_shop_id);
        $quotes = null;
        if ($r->isMethod('post') && $r->has('to_postcode')) {
            abort_unless($s, 404);
            $d = $r->validate(['from_postcode' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z]{1,2}[0-9][A-Za-z0-9]? ?[0-9][A-Za-z]{2}$/'],
                'to_postcode' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z]{1,2}[0-9][A-Za-z0-9]? ?[0-9][A-Za-z]{2}$/'],
                'weight_g' => 'required|integer|min:1|max:30000', 'length' => 'required|integer|min:1|max:200', 'width' => 'required|integer|min:1|max:200',
                'height' => 'required|integer|min:1|max:200', 'value' => 'required|numeric|min:0|max:10000']);
            $quotes = \App\Services\Connections\RaParcel2Go::quotes($s, strtoupper($d['from_postcode']), strtoupper($d['to_postcode']), (int) $d['weight_g'],
                [(int) $d['length'], (int) $d['width'], (int) $d['height']], (int) round($d['value'] * 100));
        }
        return view('ra.connections.parcel2go', ['s' => $s, 'quotes' => $quotes, 'owner' => $u->ra_role === 'owner']);
    }

    public function parcel2goSave(Request $r)
    {
        abort_unless(\App\Services\Connections\RaParcel2Go::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['client_id' => 'required|string|max:120', 'secret' => 'nullable|string|max:200', 'sandbox' => 'nullable|boolean']);
        \App\Services\Connections\RaParcel2Go::save((int) $u->ra_shop_id, (int) $u->id, $d['client_id'], $d['secret'] ?? null, $r->boolean('sandbox'));
        return redirect()->route('ra.parcel2go')->with('status', 'Saved. You can compare courier prices below.');
    }
}
