<?php

namespace App\Services;

use App\Http\Controllers\RaOperationsController;
use App\Services\Customers\RaStoreCredit;
use App\Services\Phones\Accounts;
use App\Services\Phones\PhoneStock;
use App\Services\Phones\PhoneTrade;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Only reached from the branch-scoped POS inbox, inside the locked exchange transaction. */
final class RaExchangePosting
{
    public static function require(bool $condition, string $message): void
    {
        if (!$condition) throw ValidationException::withMessages(['exchange'=>$message]);
    }

    /** Where the old device, the payout record and the customer's account are written. */
    public static function tables(): bool
    {
        foreach (['ra_trade_accounts','ra_account_money','ra_phone_batches','ra_unit_details'] as $table) if (!Schema::hasTable($table)) return false;
        return true;
    }

    public static function assertPostingAllowed(int $shop): void
    {
        if ($shop !== 3) {
            // A shop does not need the phone trade pages for this: they only decide what is on its menu.
            self::require($shop > 0 && config('ra_financial.actions_enabled') && self::tables(), 'Recording an exchange needs financial actions switched on.');
            RaPilotExchange::mode($shop);
            return;
        }
        self::require($shop === 3 && config('ra_financial.actions_enabled')
            && Accounts::on($shop), 'Exchange posting needs the PhoneLabs pilot with phone stock and financial actions enabled.');
        app(RaStripePaymentService::class)->assertMode(RaPilotExchange::mode($shop));
    }

    public static function incoming(array $d, string $serial): array
    {
        $t = $d['trade'];
        return ['type'=>$t['cat'], 'make'=>$t['brand'], 'model'=>$t['name'], 'imei'=>$serial,
            'capacity'=>$t['storage'], 'grade'=>$t['condition'], 'colour'=>$t['colour'] ?? '',
            'ram'=>$t['memory'], 'purchase'=>PhoneTrade::money($d['trade_pence']), 'tax'=>'standard'];
    }

    public static function balance(object $row, array $d): int
    {
        $gross = 0;
        foreach ($d['items'] as $x) {
            self::require($x['qty'] > 0 && $x['unit_pence'] > 0, 'Invalid stored exchange line.');
            $gross += $x['qty'] * $x['unit_pence'];
        }
        $net = $gross - $d['trade_pence'];
        self::require($gross === $d['purchase_pence'] + $d['accessories_pence']
            && $d['trade_pence'] === (int)round($d['trade']['price'] * 100)
            && $net === $d['net_pence'] && (int)$row->total_pence === max(0,$net),
            'Stored exchange totals do not reconcile.');
        return $net;
    }

    public static function post(Request $request, object $row): int
    {
        $shop = (int)$row->ra_shop_id;
        $branch = (int)$row->ra_branch_id;
        $actor = (int)$request->user()->id;
        self::assertPostingAllowed($shop);
        $d = json_decode($row->details,true,512,JSON_THROW_ON_ERROR);
        if ($row->status === 'settled') return $d['collection_sale_id'];
        RaPilotExchange::assertOrigin($row,$d);
        $net = self::balance($row,$d);
        $online = $net > 0 && $d['choice'] !== 'pay_at_store';
        $required = $net > 0 ? ($online ? 'payment_verified' : 'payment_due') : ($net < 0 ? 'payout_due' : 'even_ready');
        self::require($row->status === $required && !empty($d['inspection']['serial']), 'Inspect the trade and verify the balance first.');
        $input = $request->validate(['confirmed'=>'accepted','serials'=>'sometimes|array','serials.*'=>'nullable|string|max:120',
            'counter_method'=>'nullable|in:cash,card_recorded,bank_transfer_recorded',
            'payout_reference'=>'nullable|string|max:100']);
        $method = null;
        if ($online) {
            self::require(($d['provider']['mode'] ?? null) === RaPilotExchange::mode($shop)
                && ($d['provider']['account'] ?? null) === RaExchangeCheckout::accountPin($shop)
                && !empty($d['provider']['intent']) && $d['provider']['verified_pence'] === $net, 'Payment has not been verified.');
            $method = 'card_recorded';
        } elseif ($net > 0) {
            $method = $input['counter_method'] ?? null;
            self::require($method && RaPilotExchange::takes($shop,'pay_at_store'),
                'Choose how the remaining balance was received at the counter.');
        } elseif ($net < 0 && $d['choice'] === 'bank') {
            self::require(trim($input['payout_reference'] ?? '') !== '', 'Record the completed bank transfer reference.');
        }

        DB::table('ra_shops')->where('id',$shop)->lockForUpdate()->first();
        $accountId = Accounts::save($actor,$shop,null,['kind'=>'both','name'=>$row->customer_name,
            'phone'=>$row->customer_phone,'email'=>$row->customer_email,'note'=>$row->reference]);
        $account = DB::table('ra_trade_accounts')->where('ra_shop_id',$shop)->find($accountId);
        $date = now('Europe/London')->format('Y-m-d');
        $batch = PhoneStock::save($shop,$branch,$actor,[self::incoming($d,$d['inspection']['serial'])],[
            'supplier_id'=>$account->ra_po_supplier_id,'reference'=>$row->reference,'received_on'=>$date,
            'supplier_type'=>'private_individual','request_key'=>(string)Str::uuid(),'note'=>'Inspected exchange',
            // Quality control is a phone trade page. A shop without those pages could never move the device out of it.
            'place'=>Accounts::on($shop) ? 'qc' : 'in_stock',
        ]);
        self::require((int)$batch->cost_pence === $d['trade_pence'], 'The trade acquisition value changed.');

        // Undo the website reservation only inside the same transaction that consumes it in the till.
        $items = $prices = [];
        foreach (collect($d['items'])->sortBy('product_id') as $line) {
            $id = $line['product_id'];
            self::require(StorefrontRequests::stock($id,$shop,$branch)->increment('quantity',$line['qty'],['updated_at'=>now()]) === 1,
                'Cannot verify the original reservation.');
            $prices[$id] = $line['unit_pence'];
            $items[] = ['product_id'=>$id,'quantity'=>$line['qty'],'serial'=>$input['serials'][$id] ?? ''];
        }
        $token = (string)Str::uuid();
        $native = Request::create($request->getPathInfo(),'POST',[
            'checkout_token'=>$token,'branch_id'=>$branch,'customer_id'=>$account->ra_customer_id,
            'items'=>$items,'payment_method'=>'trade_in',
        ]);
        $native->setUserResolver($request->getUserResolver());
        $applied = $d['trade_pence'] + min(0,$net);
        $sale = app(RaOperationsController::class)->completeExchangeSale($native,$prices,[
            'reference'=>$row->reference,'applied'=>$applied,'net'=>max(0,$net),'method'=>$method,
            'trade'=>$d['trade_pence'],'payout'=>max(0,-$net),'payout_method'=>$net < 0 ? $d['choice'] : null,
        ]);
        $gross = $applied + max(0,$net);
        self::require(DB::table('ra_sales')->where('id',$sale)->where('ra_shop_id',$shop)->where('ra_branch_id',$branch)
            ->where('total_pence',$gross)->where('paid_pence',$gross)->exists()
            && (int)DB::table('ra_payments')->where('ra_sale_id',$sale)->sum('amount_pence') === $gross, 'Sale reconciliation failed.');

        // The incoming batch credits the seller. Offset only the part applied to the sale.
        $entry = ['entry_on'=>$date,'reference'=>$row->reference,'note'=>'Trade applied to sale #'.$sale,'request_key'=>(string)Str::uuid()];
        Accounts::entry($actor,$shop,$accountId,'credit',$applied,$entry);
        if ($net < 0) {
            if ($d['choice'] === 'credit') {
                self::require(RaStoreCredit::enabled($shop),'Store credit is disabled.');
                RaStoreCredit::change($shop,$account->ra_customer_id,$branch,-$net,$row->reference,(string)Str::uuid(),$actor);
                Accounts::entry($actor,$shop,$accountId,'credit',-$net,array_replace($entry,[
                    'note'=>'Converted to store credit','request_key'=>(string)Str::uuid()]));
            } else {
                // Ledger entry only. No transfer, bank API or payout instruction is sent.
                $d['money_id'] = Accounts::money($request->user(),$shop,$branch,$accountId,'out',[
                    'amount'=>PhoneTrade::money(-$net),'method'=>$d['choice'],'paid_on'=>$date,
                    'note'=>$row->reference.' '.($input['payout_reference'] ?? ''),'request_key'=>(string)Str::uuid(),
                ]);
            }
        }
        self::require(Accounts::balance($shop,$account) === 0, 'The trade account did not reconcile.');
        $d['collection_sale_id'] = $sale;
        $d['settlement'] = ['posted_by'=>$actor,'posted_at'=>now()->toIso8601String(),'batch_id'=>$batch->id,
            'account_id'=>$accountId,'applied_pence'=>$applied,'net_method'=>$method ?? $d['choice']];
        StorefrontRequests::table()->where('id',$row->id)->update(['status'=>'settled','details'=>json_encode($d,JSON_THROW_ON_ERROR),
            'reviewed_by'=>$actor,'updated_at'=>now()]);
        RaExchangePayouts::forget($row,$actor);
        return $sale;
    }
}

