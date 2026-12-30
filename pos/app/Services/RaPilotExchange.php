<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** One reservation, one signed balance. No sale, payment intent or payout before inspection. */
final class RaPilotExchange
{
    public const HOST = 'testweb.phonelabs.co.uk';

    public static function mode(): string
    {
        $mode = config('ra_stripe.mode');
        self::check($mode === 'live' || ($mode === 'test' && app()->environment(['testing','local','staging'])),'Invalid exchange mode.');
        if ($mode === 'live') {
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
        self::check((int)$row->ra_shop_id === 3 && $row->kind === 'exchange'
            && (self::mode() !== 'live' || (int)$row->ra_branch_id === RaExchangeReadiness::BRANCH)
            && ($origin['mode'] ?? null) === self::mode() && ($origin['host'] ?? null) === self::HOST
            && DB::table('ra_frontend_sites')->where('id',$origin['site'] ?? 0)->where('host',self::HOST)
                ->where('ra_shop_id',3)->where('status','active')->where('storefront_enabled',true)->where('preview_only',false)->exists()
            && DB::table('ra_storefront_domains')->where('domain',self::HOST)->where('ra_shop_id',3)->exists()
            && DB::table('ra_branches')->where('id',$row->ra_branch_id)->where('ra_shop_id',3)->exists(),
            'The saved exchange does not belong to this pilot and payment mode.');
    }

    public static function enabled(int $shop): bool
    {
        if (config('ra_exchange.enabled') !== true || $shop !== 3 || StorefrontTenant::domain() !== self::HOST
            || !RaCollectionRollout::eligible($shop)) return false;
        try {
            return self::mode() === 'test' || (config('ra_exchange.reconcile') === true
                && config('ra_financial.actions_enabled') && config('ra_stripe.checkout_enabled')
                && StorefrontTenant::branch() === RaExchangeReadiness::BRANCH
                && RaExchangeReadiness::authorized($shop) && method_exists(RaCollectionOnlinePay::class,'retailOptions')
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
        if (!$online) {
            $allowed = array_intersect($allowed, ['pay_at_store']);
        }
        return [
            'pay' => array_intersect_key(RaPaymentMethods::METHODS, array_flip($allowed)),
            'receive' => ['cash' => 'Cash at store', 'bank' => 'Bank transfer']
                + (\App\Services\Customers\RaStoreCredit::enabled($shop) ? ['credit'=>'Store credit'] : []),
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
        $script = str_replace('__EXCHANGE_BRANCH__', (string)RaExchangeReadiness::BRANCH, $script);
        $script = str_replace('__EXCHANGE_METHODS__', json_encode(self::methods($shop), JSON_THROW_ON_ERROR), $script);
        // Suppress general merchant badges on inspection reservations and exchange lookups only.
        $css = 'body:has([data-exchange-review]) footer :is(.raq-marks,.payments){display:none!important}';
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

    public static function submit(array $input): array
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
        $branch = (int) $data['branch'];
        self::check(self::mode() !== 'live' || $branch === RaExchangeReadiness::BRANCH, 'Invalid exchange branch.');
        $data['email'] = strtolower(trim($data['email']));
        usort($data['items'], fn($a,$b) => strcmp($a['id'], $b['id']));
        $origin = ['host'=>self::HOST,'site'=>(int)\App\Support\RaStaffPortalOrigin::site()->id,'mode'=>self::mode()];
        $data['exchange_origin'] = $origin;
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($shop, $branch, $data, $fingerprint) {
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
            if (!$new) return self::receipt($row);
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
                if ($p['serialized']) {
                    self::check((bool)DB::table('ra_serial_units')->where('ra_shop_id',$shop)
                        ->where('ra_branch_id',$branch)->where('ra_product_id',(int)substr($line['id'],6))
                        ->where('status','in_stock')->where('serial','<>','')->lockForUpdate()->first(['id']),
                        'No serial is available for this item at the exchange branch.');
                }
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
            self::check($credit > 0, 'A priced trade-in is required.');
            $net = $purchase + $extras - $credit;
            self::check($credit > 0 && $net === (int)$data['net_pence'], 'Review the updated exchange balance.');
            $direction = $net > 0 ? 'pay' : ($net < 0 ? 'receive' : 'even');
            self::check($net === 0 ? $data['choice'] === null : isset(self::methods($shop)[$direction][$data['choice']]),
                'Choose an available method for this balance.');
            self::check($net <= 0 || $net >= 30 || $data['choice'] === 'pay_at_store', 'Choose pay at store for a balance under 30p.');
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

    /** Called with the staff-scoped row locked inside the inbox transaction. */
    public static function inspect(object $row, int $actor, string $serial): void
    {
        if ($row->status !== 'pending_inspection') return;
        $details = json_decode($row->details,true,512,JSON_THROW_ON_ERROR);
        RaExchangePosting::assertPostingAllowed((int)$row->ra_shop_id);
        self::assertOrigin($row,$details);
        $net = RaExchangePosting::balance($row,$details);
        $checked = \App\Services\Phones\PhoneStock::check((int)$row->ra_shop_id,[RaExchangePosting::incoming($details,$serial)])['rows'][0];
        self::check($checked['why'] === '', $checked['why']);
        $serial = $checked['imei'];
        if ($net > 0) {
            self::check(in_array($details['choice'],app(RaPaymentMethods::class)->eligible((int)$row->ra_shop_id,'buy'),true),
                'The selected payment method is disabled. Cancel and rebook with an available method.');
        }
        $details['inspection'] = ['serial'=>$serial,'confirmed_by'=>$actor,'confirmed_at'=>now()->toIso8601String()];
        StorefrontRequests::table()->where('id',$row->id)->update([
            'details'=>json_encode($details,JSON_THROW_ON_ERROR),'reviewed_by'=>$actor,'updated_at'=>now(),
            'status'=>$net > 0 ? 'payment_due' : ($net < 0 ? 'payout_due' : 'even_ready'),
        ]);
    }

    public static function cancel(object $row, int $actor): void
    {
        if (!in_array($row->status,['pending_inspection','payment_due','payout_due','even_ready','checkout_expired'],true)) return;
        foreach (json_decode($row->details,true,512,JSON_THROW_ON_ERROR)['items'] as $line) {
            self::check(StorefrontRequests::stock($line['product_id'],$row->ra_shop_id,$row->ra_branch_id)
                ->increment('quantity',$line['qty'],['updated_at'=>now()]) === 1, 'Cannot restore stock. Check the branch stock record.');
        }
        StorefrontRequests::table()->where('id',$row->id)->update(['status'=>'cancelled','reviewed_by'=>$actor,'updated_at'=>now()]);
    }
}
