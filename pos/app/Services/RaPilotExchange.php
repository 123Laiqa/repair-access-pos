<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The combined Buy and Sell checkout: one reservation, one signed balance. No sale, payment intent or payout before inspection.
 * Phone Labs (shop 3) keeps its own two switches and pinned payment account. Every other shop is named in RA_BUY_SELL_SHOPS
 * and gets it on its own signed test website only, with its own prices, stock, payment settings and branch.
 */
final class RaPilotExchange
{
    public const HOST = 'testweb.phonelabs.co.uk';

    /** Shops named in the switch. Phone Labs is never one of them: it has its own. */
    public static function shops(): array
    {
        $ids = array_filter(array_map('trim', explode(',', (string) config('ra_exchange.shops', '0'))), fn ($id) => preg_match('/^[1-9][0-9]{0,9}$/D', $id));
        return array_values(array_unique(array_diff(array_map('intval', $ids), [3])));
    }

    /** A customer on this shop's own live test website, never a main website, a preview or a copied address. */
    private static function testSite(int $shop): bool
    {
        $host = (string) StorefrontTenant::domain();
        $site = \App\Support\RaStaffPortalOrigin::site();
        return RaCollectionRollout::isTestweb($host) && StorefrontTenant::bound() && StorefrontTenant::shop() === $shop
            && $site && (string) $site->host === $host && (int) $site->ra_shop_id === $shop
            && request()->isSecure() && request()->getHost() === $host
            && request()->attributes->get(\App\Support\RaDedicatedStorefront::ORIGIN) === true
            && request()->attributes->get(\App\Support\RaDedicatedStorefront::CUSTOMER) === true
            && DB::table('ra_frontend_sites')->where('id', $site->id)->where('host', $host)->where('ra_shop_id', $shop)
                ->where('status', 'active')->where('storefront_enabled', true)->where('preview_only', false)->exists()
            && DB::table('ra_storefront_domains')->where('domain', $host)->where('ra_shop_id', $shop)->exists();
    }

    public static function mode(int $shop = 3): string
    {
        $mode = config('ra_stripe.mode');
        self::check($mode === 'live' || ($mode === 'test' && app()->environment(['testing','local','staging'])),'Invalid exchange mode.');
        if ($mode === 'live' && $shop === 3) {
            self::check(config('ra_stripe.live_enabled') && config('ra_stripe.website_checkout')
                && config('ra_postcode.collection_payment_enabled')
                && (int)config('ra_postcode.collection_payment_shop') === 3
                && config('ra_postcode.collection_payment_host') === self::HOST
                && preg_match('/^acct_[A-Za-z0-9]+$/D',(string)config('ra_postcode.phonelabs_live_elements_account'))
                && !\App\Support\TestCopy::is(3), 'Live PhoneLabs exchange is unavailable.');
        }
        return $mode;
    }

    public static function assertOrigin(object $row,array $d): void
    {
        $origin = $d['exchange_origin'] ?? [];
        $shop = (int)$row->ra_shop_id;
        if ($shop !== 3) {
            // The recorded website, not today's switch: staff can always finish an exchange a customer already made.
            $host = (string)($origin['host'] ?? '');
            self::check($row->kind === 'exchange' && ($origin['mode'] ?? null) === self::mode($shop)
                && RaCollectionRollout::recordedHost($shop,$host)
                && DB::table('ra_frontend_sites')->where('id',$origin['site'] ?? 0)->where('host',$host)->where('ra_shop_id',$shop)->exists()
                && DB::table('ra_branches')->where('id',$row->ra_branch_id)->where('ra_shop_id',$shop)->exists(),
                'The saved exchange does not belong to this shop and payment mode.');
            return;
        }
        self::check((int)$row->ra_shop_id === 3 && $row->kind === 'exchange'
            && ($origin['mode'] ?? null) === self::mode() && ($origin['host'] ?? null) === self::HOST
            && DB::table('ra_frontend_sites')->where('id',$origin['site'] ?? 0)->where('host',self::HOST)
                ->where('ra_shop_id',3)->where('status','active')->where('storefront_enabled',true)->where('preview_only',false)->exists()
            && DB::table('ra_storefront_domains')->where('domain',self::HOST)->where('ra_shop_id',3)->exists()
            && DB::table('ra_branches')->where('id',$row->ra_branch_id)->where('ra_shop_id',3)->exists(),
            'The saved exchange does not belong to this pilot and payment mode.');
    }

    public static function enabled(int $shop): bool
    {
        if ($shop !== 3) {
            return in_array($shop, self::shops(), true) && config('ra_financial.actions_enabled') && RaExchangePosting::tables()
                && (config('ra_stripe.mode') === 'live' || app()->environment(['testing','local','staging'])) && self::testSite($shop);
        }
        if (config('ra_exchange.enabled') !== true || StorefrontTenant::domain() !== self::HOST
            || !RaCollectionRollout::eligible($shop)) return false;
        try {
            return self::mode() === 'test' || (config('ra_exchange.reconcile') === true
                && config('ra_financial.actions_enabled') && config('ra_stripe.checkout_enabled')
                && Phones\Accounts::on(3) && method_exists(RaCollectionOnlinePay::class,'retailOptions')
                && RaCollectionOnlinePay::normalEnabled($shop));
        } catch (ValidationException) {
            return false;
        }
    }

    public static function methods(int $shop): array
    {
        $allowed = app(RaPaymentMethods::class)->eligible($shop, 'buy');
        $online = app(RaStorefrontOnlinePay::class)->available($shop);
        // The separate Elements pilot exposes retailOptions on signed storefront requests.
        if (method_exists(RaCollectionOnlinePay::class, 'retailOptions') && RaCollectionOnlinePay::normalEnabled($shop)) {
            $online = app(RaCollectionOnlinePay::class)->retailOptions($shop)['online'];
        }
        // Live money only ever goes to the shop's own reviewed account, so without one nothing online is offered.
        if ($shop !== 3 && config('ra_stripe.mode') === 'live' && RaExchangeCheckout::accountPin($shop) === null) $online = false;
        if (!$online) {
            $allowed = array_intersect($allowed, ['pay_at_store']);
            if (self::legacyCounter($shop)) $allowed = ['pay_at_store'];
        }
        return [
            'pay' => array_intersect_key(RaPaymentMethods::METHODS, array_flip($allowed)),
            'receive' => ['cash' => 'Cash at store', 'bank' => 'Bank transfer']
                + (\App\Services\Customers\RaStoreCredit::enabled($shop) ? ['credit'=>'Store credit'] : []),
            'bankDetails' => RaExchangePayouts::ready(),
        ];
    }

    public static function page(string $html, int $shop): string
    {
        if (!self::enabled($shop)) return $html;
        $anchor = "\nloadCatalogue();\n</script>";
        foreach ([$anchor, 'function sellOptions()', 'function basket()', 'function pickupAllowed('] as $token) {
            if (substr_count($html, $token) !== 1) return $html;
        }
        $script = file_get_contents(resource_path('views/ra/website/phonelabs-exchange.js'));
        if (!$script) return $html;
        $script = str_replace('__EXCHANGE_METHODS__', json_encode(self::methods($shop), JSON_THROW_ON_ERROR), $script);
        // Suppress general merchant badges on inspection reservations and exchange lookups only.
        $css = 'body:has([data-exchange-review]) footer :is(.raq-marks,.payments),[data-exchange-review] [hidden]{display:none!important}';
        $html = preg_replace('~</style>~', $css.'</style>', $html, 1);
        $html = str_replace("const labels={pending:", "const labels={pending_inspection:'Awaiting device inspection',payment_due:'Inspected · customer balance due',payout_due:'Inspected · shop balance due',even_ready:'Inspected · even exchange',pending:", $html);
        $html = str_replace("if(!response.ok)throw Error(data.error||'Please try again.');",
            "if(!response.ok)throw Object.assign(Error(data.error||'Please try again.'),{exchangeRejected:response.status===422});", $html);
        return str_replace($anchor, "\n".$script.$anchor, $html);
    }

    private static function check(bool $ok, string $message): void
    {
        if (!$ok) throw ValidationException::withMessages(['exchange' => $message]);
    }

    /** The last step for the page: the test website designs say a purchase and a sale are separate, which is no longer true here. */
    public static function wording(string $html, int $shop): string
    {
        if (!str_contains($html,'data-exchange-review') || !self::enabled($shop)) return $html;
        return strtr($html, [
            '// Native signed storefronts currently post purchases and Sell requests separately.' => '// Purchases and Sell requests can share one exchange request.',
            'Sell your device separately.' => 'Sell your old device too.',
            'Check available estimated Sell prices. A purchase and a sale are separate requests.' => 'Take its value off what you buy, in one checkout.',
            'Explore Sell prices' => 'Sell my old device',
            'Browse available devices in a separate purchase.' => 'Buy a device too and take the value of your old one off the price, in one checkout.',
        ]);
    }

    public static function submit(#[\SensitiveParameter] array $input): array
    {
        $shop = StorefrontTenant::shop();
        self::check(self::enabled($shop), 'Exchange is unavailable on this website.');
        RaExchangePosting::assertPostingAllowed($shop);
        RaAccessoriesTheme::assertRetailOrdersOpen($shop, request()->getHost());
        self::check(($input['type'] ?? null) === 'exchange', 'Invalid exchange request.');
        $data = Validator::make($input, [
            'key'=>'required|uuid', 'method'=>'required|in:store', 'branch'=>'required|integer|min:1',
            'name'=>'required|string|min:2|max:160', 'phone'=>['required','string','regex:/^[+0-9() .-]{7,32}$/D'],
            'email'=>'required|email:rfc|max:190', 'terms'=>'accepted', 'ownership'=>'accepted',
            'items'=>'required|array|list|min:1|max:30', 'items.*'=>'array:id,qty,price',
            'items.*.id'=>['required','string','distinct','regex:/^stock-[1-9][0-9]{0,15}$/D'],
            'items.*.qty'=>'required|integer|min:1|max:5', 'items.*.price'=>'required|integer|min:1|max:100000000',
            'model'=>['required','string','regex:/^sell-[1-9][0-9]{0,15}$/D'],
            'condition_id'=>'required|integer|min:1', 'offer_version'=>'required|string|size:64',
            'net_pence'=>'required|integer', 'choice'=>'present|nullable|string|max:32',
        ])->validate();
        // Only when the shop would owe them by bank transfer. Kept apart from the order from here on.
        $bank = $data['net_pence'] < 0 && $data['choice'] === 'bank' && RaExchangePayouts::ready()
            && (isset($input['bank']) || $shop !== 3) ? RaExchangePayouts::clean($input['bank'] ?? null) : null;
        $branch = (int) $data['branch'];
        $data['email'] = strtolower(trim($data['email']));
        usort($data['items'], fn($a,$b) => strcmp($a['id'], $b['id']));
        $origin = ['host'=>$shop === 3 ? self::HOST : StorefrontTenant::domain(),'site'=>(int)\App\Support\RaStaffPortalOrigin::site()->id,'mode'=>self::mode($shop)];
        $data['exchange_origin'] = $origin;
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($shop, $branch, $data, $fingerprint, $bank) {
            $new = StorefrontRequests::table()->insertOrIgnore([
                'ra_shop_id'=>$shop, 'ra_branch_id'=>$branch, 'request_key'=>$data['key'],
                'fingerprint'=>$fingerprint, 'reference'=>'EX-'.strtoupper(bin2hex(random_bytes(8))),
                'kind'=>'exchange', 'status'=>'pending_inspection', 'email_state'=>'not_sent',
                'customer_name'=>$data['name'], 'customer_email'=>$data['email'], 'customer_phone'=>$data['phone'],
                'details'=>'{}', 'created_at'=>now(), 'updated_at'=>now(),
            ]);
            $row = StorefrontRequests::table()->where('ra_shop_id',$shop)->where('request_key',$data['key'])->lockForUpdate()->first();
            self::check($row && $row->kind === 'exchange' && hash_equals($row->fingerprint,$fingerprint),
                'This request was already used. Check the existing reference before starting again.');
            if (!$new) {
                // The same request sent again: the details typed last are the ones to pay, until the shop has checked the device.
                if ($bank && $row->status === 'pending_inspection') RaExchangePayouts::keep($row,$bank);
                return self::receipt($row);
            }
            $ids = array_map(fn($line) => (int) substr($line['id'],6), $data['items']);
            sort($ids, SORT_NUMERIC);
            $available = [];
            foreach ($ids as $id) {
                DB::table('ra_products')->where('ra_shop_id',$shop)->where('id',$id)->lockForUpdate()->first();
                $stock = StorefrontRequests::stock($id,$shop,$branch)->lockForUpdate()->first();
                $held = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)
                    ->where('ra_product_id',$id)->where('status','reserved')->lockForUpdate()->get(['quantity'])->sum('quantity')
                    + \App\Support\RaStockRequestHolds::held($shop,$branch,$id,null,true);
                $available[$id] = (int)($stock->quantity ?? 0) - $held;
                DB::table('ra_accessory_model_links')->where('ra_shop_id',$shop)->where('product_id',$id)->lockForUpdate()->get();
            }
            $trade = StorefrontCatalogue::selectedTradeOffer($data['model']);
            self::check($trade && $trade['conditionId'] === (int)$data['condition_id']
                && hash_equals($trade['offerVersion'],$data['offer_version']), 'Choose the current trade-in condition and price.');
            self::check(StorefrontTenant::branches()->contains('id',$branch)
                && !in_array($branch, WebsiteFulfilment::profile($shop)['tradeDisabled'], true), 'Choose a branch accepting trade-ins.');
            $rules = WebsiteFulfilment::channels(WebsiteFulfilment::settings($shop));
            // Branch catalogue subtracts Stripe reservations and stock request holds.
            $catalogue = collect(StorefrontCatalogue::items(false,$branch))->keyBy('id');
            self::check($catalogue->has($trade['id']), 'Trade-in no longer published.');
            $items = $models = $accessories = [];
            $purchase = $extras = 0;
            foreach ($data['items'] as $line) {
                $p = $catalogue->get($line['id']);
                $qty = (int)$line['qty'];
                self::check($p && in_array($p['channel'], ['buy','accessories'], true)
                    && !empty($rules[$p['channel']]['collection']) && $qty <= $p['stock']
                    && $qty <= $available[(int)substr($line['id'],6)]
                    && (!$p['serialized'] || $qty === 1), 'Update your basket. Stock or collection availability changed.');
                $price = (int)round($p['price'] * 100);
                self::check($price === (int)$line['price'], 'A price changed. Reload and review the basket.');
                if ($p['channel'] === 'buy') {
                    $purchase += $price * $qty;
                    if ($p['modelId']) $models[] = $p['modelId'];
                } else {
                    $extras += $price * $qty;
                    $accessories[] = $p;
                }
                $items[] = ['product_id'=>(int)substr($p['id'],6), 'name'=>$p['name'], 'channel'=>$p['channel'],
                    'qty'=>$qty, 'unit_pence'=>$price, 'model_id'=>$p['modelId'],'serialized'=>(bool)$p['serialized']];
            }
            self::check($purchase > 0, 'Add a device to exchange.');
            foreach ($accessories as $p) {
                self::check((bool)array_intersect($models, collect($p['compatibleDevices'])->pluck('id')->all()),
                    'Remove accessories without a confirmed model match.');
            }
            $credit = (int)round($trade['price'] * 100);
            $net = $purchase + $extras - $credit;
            self::check($credit > 0 && $net === (int)$data['net_pence'], 'Review the updated exchange balance.');
            $direction = $net > 0 ? 'pay' : ($net < 0 ? 'receive' : 'even');
            self::check($net === 0 ? $data['choice'] === null : isset(self::methods($shop)[$direction][$data['choice']])
                && ($net < 0 || self::amountAllowed($data['choice'], $net)),
                'Choose an available method for this balance.');
            foreach ($items as $item) {
                self::check(StorefrontRequests::stock($item['product_id'],$shop,$branch)->where('quantity','>=',$item['qty'])
                    ->decrement('quantity',$item['qty'],['updated_at'=>now()]) === 1, 'Stock changed. Review your basket.');
            }
            $details = ['exchange_origin'=>$data['exchange_origin'],'method'=>'store','notes'=>'','terms_accepted'=>true,'ownership_declared'=>true,
                'branch'=>StorefrontTenant::branches()->firstWhere('id',$branch)->name,
                'items'=>$items,'trade'=>$trade,'purchase_pence'=>$purchase,'accessories_pence'=>$extras,
                'trade_pence'=>$credit,'net_pence'=>$net,'direction'=>$direction,'choice'=>$data['choice']];
            // The legacy total column is unsigned. Only the customer's outstanding amount belongs there.
            $row->details = json_encode($details,JSON_THROW_ON_ERROR);
            StorefrontRequests::table()->where('id',$row->id)->update(['details'=>$row->details,'total_pence'=>max(0,$net)]);
            if ($bank) RaExchangePayouts::keep($row,$bank);
            return self::receipt($row);
        }, 3);
    }

    private static function receipt(object $row): array
    {
        $data = json_decode($row->details,true,512,JSON_THROW_ON_ERROR);
        unset($data['exchange_origin'],$data['inspection'],$data['provider'],$data['money_id'],$data['settlement']);
        return ['ref'=>$row->reference,'status'=>$row->status,'type'=>'exchange']
            + $data;
    }

    // Preserve counter booking for legacy shops without a payment policy, even while Stripe is pending.
    private static function legacyCounter(int $shop): bool
    {
        return $shop !== 3
            && !DB::table('ra_payment_method_settings')->where('ra_shop_id', $shop)->where('mode', config('ra_stripe.mode'))->exists()
            && !DB::table('ra_workflow_payment_methods')->where('ra_shop_id', $shop)->where('workflow', 'buy')->exists();
    }

    public static function amountAllowed(string $choice, int $net): bool
    {
        return match ($choice) {
            'pay_at_store' => $net > 0,
            'klarna' => $net >= 100 && $net <= 800000,
            'card', 'apple_pay', 'google_pay' => $net >= 30,
            default => false,
        };
    }

    /** A choice the shop can still take. A shop with no payment settings of its own is paid at the counter. */
    public static function takes(int $shop, string $choice): bool
    {
        return ($choice === 'pay_at_store' && self::legacyCounter($shop)) || in_array($choice,app(RaPaymentMethods::class)->eligible($shop,'buy'),true);
    }

    /** The shop's price for the old device after checking it, agreed with the customer who is there. */
    private static function agree(object $row, array $d, int $pence, ?string $receive): array
    {
        self::check($pence > 0 && $pence <= 100000000, 'Enter the agreed price for the old device, or cancel the exchange.');
        $old = $d['direction'];
        $d += ['quoted_pence'=>$d['trade_pence']];
        $d['trade_pence'] = $pence;
        $d['trade']['price'] = $pence / 100;
        $d['net_pence'] = $net = $d['purchase_pence'] + $d['accessories_pence'] - $pence;
        $d['direction'] = $net > 0 ? 'pay' : ($net < 0 ? 'receive' : 'even');
        if ($net === 0) $d['choice'] = null;
        elseif ($net > 0 && ($old !== 'pay' || $net < 30)) $d['choice'] = 'pay_at_store';
        elseif ($net < 0 && $old !== 'receive') {
            self::check(in_array($receive,['cash','bank'],true) || ($receive === 'credit' && \App\Services\Customers\RaStoreCredit::enabled((int)$row->ra_shop_id)),
                'The shop now owes the customer. Choose how they want to be paid.');
            $d['choice'] = $receive;
        }
        $row->total_pence = max(0,$net);
        return $d;
    }

    /** Called with the staff-scoped row locked inside the inbox transaction. */
    public static function inspect(object $row, int $actor, string $serial, ?int $agreed = null, ?string $receive = null): void
    {
        if ($row->status !== 'pending_inspection') return;
        $details = json_decode($row->details,true,512,JSON_THROW_ON_ERROR);
        RaExchangePosting::assertPostingAllowed((int)$row->ra_shop_id);
        self::assertOrigin($row,$details);
        $net = RaExchangePosting::balance($row,$details);
        if ($agreed !== null && $agreed !== (int)$details['trade_pence']) {
            $details = self::agree($row,$details,$agreed,$receive);
            $net = RaExchangePosting::balance($row,$details);
        }
        $checked = \App\Services\Phones\PhoneStock::check((int)$row->ra_shop_id,[RaExchangePosting::incoming($details,$serial)])['rows'][0];
        self::check($checked['why'] === '', $checked['why']);
        $serial = $checked['imei'];
        if ($net > 0) {
            self::check(self::amountAllowed($details['choice'], $net) && self::takes((int)$row->ra_shop_id,$details['choice']),
                'The selected payment method is disabled. Cancel and rebook with an available method.');
        }
        $details['inspection'] = ['serial'=>$serial,'confirmed_by'=>$actor,'confirmed_at'=>now()->toIso8601String()];
        StorefrontRequests::table()->where('id',$row->id)->update([
            'details'=>json_encode($details,JSON_THROW_ON_ERROR),'reviewed_by'=>$actor,'updated_at'=>now(),'total_pence'=>max(0,$net),
            'status'=>$net > 0 ? 'payment_due' : ($net < 0 ? 'payout_due' : 'even_ready'),
        ]);
        if ($net >= 0) RaExchangePayouts::forget($row,$actor); // the shop owes nothing now
    }

    public static function cancel(object $row, int $actor): void
    {
        if (!in_array($row->status,['pending_inspection','payment_due','payout_due','even_ready','checkout_expired'],true)) return;
        foreach (json_decode($row->details,true,512,JSON_THROW_ON_ERROR)['items'] as $line) {
            self::check(StorefrontRequests::stock($line['product_id'],$row->ra_shop_id,$row->ra_branch_id)
                ->increment('quantity',$line['qty'],['updated_at'=>now()]) === 1, 'Cannot restore stock. Check the branch stock record.');
        }
        StorefrontRequests::table()->where('id',$row->id)->update(['status'=>'cancelled','reviewed_by'=>$actor,'updated_at'=>now()]);
        RaExchangePayouts::forget($row,$actor);
    }
}
