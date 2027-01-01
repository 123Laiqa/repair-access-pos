<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;

/** Merchant-bound hosted checkout for the inspected residual only. Never creates a sale or payout. */
final class RaExchangeCheckout
{
    public function __construct(private RaStripePaymentService $stripe) {}

    private function row(int $shop, string $ref, bool $lock = false): object
    {
        $row = StorefrontRequests::table()->where('ra_shop_id',$shop)->where('kind','exchange')
            ->where('reference',$ref)->when($lock,fn($q)=>$q->lockForUpdate())->first();
        RaExchangePosting::require($row !== null, 'Exchange not found.');
        return $row;
    }

    /** The live account this shop's money goes to: Phone Labs' pin, or the shop's own reviewed account. Never another shop's. */
    public static function accountPin(int $shop = 3): ?string
    {
        if (RaPilotExchange::mode($shop) !== 'live') return null;
        return $shop === 3 ? config('ra_postcode.phonelabs_live_elements_account') : (RaTestwebPaymentReview::savedPin($shop)['account'] ?? null);
    }

    private function client(int $shop,string $mode,?string $account): \Stripe\StripeClient
    {
        RaExchangePosting::require($mode === RaPilotExchange::mode($shop) && $account === self::accountPin($shop) && ($mode !== 'live' || $account !== null),
            'Exchange merchant configuration changed.');
        $client = $this->stripe->clientForShop($shop,$mode);
        if ($mode === 'live') {
            RaExchangePosting::require($client->accounts->retrieve()->id === $account,'Stripe account mismatch.');
        }
        return $client;
    }

    /** Reuse the POS Stripe verifier without registering a separate till payment attempt. */
    private function verificationContext(object $r): object
    {
        $d = json_decode($r->details,true,512,JSON_THROW_ON_ERROR);
        return (object)[
            'id'=>$r->reference, 'ra_shop_id'=>$r->ra_shop_id, 'ra_branch_id'=>$r->ra_branch_id,
            'mode'=>RaPilotExchange::mode((int)$r->ra_shop_id), 'amount_pence'=>(int)$r->total_pence,
            'checkout_token'=>'exchange-'.$r->reference, 'snapshot_sha256'=>$r->fingerprint,
            'stripe_checkout_session_id'=>$d['provider']['session'] ?? null,
            'stripe_payment_intent_id'=>$d['provider']['intent'] ?? null,
        ];
    }

    /** The website the customer used, saved with the request and checked by assertOrigin. */
    private static function host(object $r): string
    {
        return (int)$r->ra_shop_id === 3 ? RaPilotExchange::HOST : (string)json_decode($r->details,true,512,JSON_THROW_ON_ERROR)['exchange_origin']['host'];
    }

    private function metadata(object $r): array
    {
        $shop = (int)$r->ra_shop_id;
        return $this->stripe->metadata($this->verificationContext($r)) + ['host'=>self::host($r),'account'=>self::accountPin($shop) ?? 'test','mode'=>RaPilotExchange::mode($shop),
            'exchange'=>$r->reference,'shop'=>(string)$r->ra_shop_id,'branch'=>(string)$r->ra_branch_id,
            'request'=>(string)$r->id,'fingerprint'=>$r->fingerprint];
    }

    private function canPay(int $shop, object $row, array $d, int $net): bool
    {
        return RaPilotExchange::amountAllowed($d['choice'] ?? '', $net) && in_array($row->status,['payment_due','checkout_open','checkout_starting'],true)
            && isset($d['inspection']['serial']) && !empty($d['inspection']['confirmed_by'])
            && in_array($d['choice'],RaPaymentMethods::STRIPE_METHODS,true)
            && isset(RaPilotExchange::methods($shop)['pay'][$d['choice']]);
    }

    public function customer(array $data): array
    {
        $shop = StorefrontTenant::shop();
        RaExchangePosting::require(RaPilotExchange::enabled($shop), 'Exchange unavailable.');
        $v = validator($data,['ref'=>'required|string|max:32','email'=>'required|email:rfc|max:200'])->validate();
        $ref = strtoupper(trim($v['ref']));
        $row = $this->row($shop,$ref);
        RaExchangePosting::require(hash_equals($row->customer_email,strtolower(trim($v['email']))),'Exchange not found.');
        $d = json_decode($row->details,true,512,JSON_THROW_ON_ERROR);
        RaPilotExchange::assertOrigin($row,$d);
        $net = RaExchangePosting::balance($row,$d);
        $url = null;
        if ($data['action'] === 'exchange_pay') {
            RaExchangePosting::require($this->canPay($shop,$row,$d,$net),'There is no online balance ready for payment.');
            RaExchangePosting::assertPostingAllowed($shop);
            if ($row->status !== 'checkout_open') $this->start($shop,$ref);
        }
        $row = $this->row($shop,$ref);
        if ($row->status === 'checkout_open') {
            $url = $this->reconcile($shop,$ref);
            $row = $this->row($shop,$ref);
        }
        $canPay = $this->canPay($shop,$row,$d,$net);
        return ['canPay'=>$canPay,'ref'=>$ref,'status'=>$row->status,'net_pence'=>$net,'choice'=>$d['choice'],
            'trade_pence'=>$d['trade_pence'],'quoted_pence'=>$d['quoted_pence'] ?? $d['trade_pence'],
            'payUrl'=>$canPay && $data['action']==='exchange_pay' && $row->status==='checkout_open' ? $url : null];
    }

    private function start(int $shop, string $ref): void
    {
        $mode = RaPilotExchange::mode($shop);
        $account = self::accountPin($shop);
        $this->stripe->assertCreation($shop,$mode);
        $client = $this->client($shop,$mode,$account);
        // Fence cancellation before contacting Stripe. On a lost response reuse exactly the same key and parameters.
        [$row,$d] = DB::transaction(function () use ($shop,$ref,$mode,$account) {
            $row = $this->row($shop,$ref,true);
            $d = json_decode($row->details,true,512,JSON_THROW_ON_ERROR);
            RaPilotExchange::assertOrigin($row,$d);
            if ($row->status === 'payment_due') {
                $d['provider'] = ['started'=>now()->timestamp,'mode'=>$mode,'account'=>$account,'gbp_only'=>true];
                $this->save($row,$d,'checkout_starting');
            } else {
                RaExchangePosting::require($row->status==='checkout_starting' && $d['provider']['mode']===$mode
                    && ($d['provider']['account'] ?? null)===$account && $d['provider']['started'] > now()->subHours(22)->timestamp,
                    'Check the exchange status with the shop before retrying.');
            }
            return [$row,$d];
        });
        $meta = $this->metadata($row);
        $back = 'https://'.self::host($row).'/#/status?exchange='.$ref;
        $session = $client->checkout->sessions->create([
            'mode'=>'payment','client_reference_id'=>$ref,'customer_email'=>$row->customer_email,
            'metadata'=>$meta,'payment_intent_data'=>['metadata'=>$meta],
            // Keep pre-release retries byte-compatible with their original Stripe idempotency key.
            ...(!empty($d['provider']['gbp_only']) ? ['adaptive_pricing'=>['enabled'=>false]] : []),
            'payment_method_types'=>RaPaymentMethods::stripeTypes($d['choice']),
            'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>'gbp','unit_amount'=>$d['net_pence'],
                'product_data'=>['name'=>'Inspected exchange balance '.$ref]]]],
            'success_url'=>$back,'cancel_url'=>$back,
        ],['idempotency_key'=>'exchange-'.$mode.'-'.$shop.'-'.$ref]);
        RaExchangePosting::require(preg_match('/^cs_'.$mode.'_[a-zA-Z0-9]+$/D',(string)$session->id)===1 && $session->livemode===($mode==='live'),
            'Invalid checkout session.');
        DB::transaction(function () use ($shop,$ref,$session) {
            $row = $this->row($shop,$ref,true);
            $d = json_decode($row->details,true,512,JSON_THROW_ON_ERROR);
            if ($row->status !== 'checkout_starting') {
                RaExchangePosting::require(($d['provider']['session'] ?? null)===$session->id,'Checkout changed.');
                return;
            }
            $d['provider']['session'] = $session->id;
            $this->save($row,$d,'checkout_open');
        });
    }

    /** Shared by customer status, staff recovery and the read-only provider poll. */
    public function reconcile(int $shop, string $ref, bool $handover = false): ?string
    {
        RaExchangePosting::assertPostingAllowed($shop);
        $row = $this->row($shop,$ref);
        if ($handover) {
            RaExchangePosting::require($row->status==='payment_verified','Online settlement is not verified.');
        } elseif ($row->status !== 'checkout_open') return null;
        $d = json_decode($row->details,true,512,JSON_THROW_ON_ERROR);
        RaPilotExchange::assertOrigin($row,$d);
        $net = RaExchangePosting::balance($row,$d);
        $mode = RaPilotExchange::mode($shop);
        $id = $d['provider']['session'] ?? '';
        RaExchangePosting::require(($d['provider']['mode'] ?? null) === $mode
            && preg_match('/^cs_'.$mode.'_[a-zA-Z0-9]+$/D',$id) && $net >= 30 && !empty($d['inspection']['serial'])
            && !empty($d['inspection']['confirmed_by']) && in_array($d['choice'],RaPaymentMethods::STRIPE_METHODS,true),
            'Invalid exchange session or inspection.');
        $s = $this->client($shop,$mode,$d['provider']['account'] ?? null)->checkout->sessions->retrieve($id,['expand'=>['payment_intent.latest_charge']]);
        $outcome = $this->stripe->outcome($this->verificationContext($row),$s);
        foreach ($this->metadata($row) as $key=>$value) {
            RaExchangePosting::require(($s->metadata->{$key} ?? null)===$value
                && (!$s->payment_intent || ($s->payment_intent->metadata->{$key} ?? null)===$value),'Checkout identity mismatch.');
        }
        RaExchangePosting::require($outcome !== 'review_required','Provider payment needs review.');
        if ($handover) {
            RaExchangePosting::require($outcome==='paid' && $d['provider']['charge']===$s->payment_intent->latest_charge->id,
                'Payment no longer confirmed. Do not hand over the order.');
            return null;
        }
        if ($s->status==='open' && $s->payment_status==='unpaid') {
            RaExchangePosting::require(preg_match('~^https://checkout\.stripe\.com/[^\\\\\s]+$~D',(string)$s->url)===1,
                'Invalid Stripe checkout address.');
            return $s->url;
        }
        $paid = $outcome==='paid';
        if (!$paid && $outcome!=='expired_unpaid') return null;
        if ($paid) RaExchangePosting::require(preg_match('/^ch_[A-Za-z0-9]+$/D',(string)$s->payment_intent->latest_charge->id)===1,
            'Missing verified charge.');
        $snapshot = $row->details;
        DB::transaction(function () use ($shop,$ref,$id,$s,$paid,$net,$snapshot) {
            $row = $this->row($shop,$ref,true);
            if ($row->status !== 'checkout_open') return;
            $d = json_decode($row->details,true,512,JSON_THROW_ON_ERROR);
            RaPilotExchange::assertOrigin($row,$d);
            RaExchangePosting::require($row->details === $snapshot && $id===$d['provider']['session'] && RaExchangePosting::balance($row,$d)===$net,'Checkout changed.');
            if ($paid) $d['provider'] += ['intent'=>$s->payment_intent->id,'charge'=>$s->payment_intent->latest_charge->id,'verified_pence'=>$net,'verified_at'=>now()->toIso8601String()];
            $this->save($row,$d,$paid?'payment_verified':'checkout_expired');
        });
        return null;
    }

    /**
     * Bounded round-robin. Never create sessions, post sales, transfer funds or release stock here.
     * Phone Labs only with its own switch. The other shops' open payments are always followed up, also after their switch goes off.
     */
    public function sweep(): array
    {
        $stats = ['checked'=>0,'verified'=>0,'expired'=>0,'errors'=>0];
        if (config('ra_exchange.reconcile') === true) $this->lane($stats,'phonelabs-exchange:3:',fn($q)=>$q->where('ra_shop_id',3));
        $this->lane($stats,'shop-exchange:',fn($q)=>$q->where('ra_shop_id','<>',3));
        return $stats;
    }

    private function lane(array &$stats, string $name, \Closure $scope): void
    {
        $key = $name.config('ra_stripe.mode').':cursor';
        $cursor = (int)cache()->get($key,0);
        $query = StorefrontRequests::table()->where($scope)->where('kind','exchange')
            ->where('status','checkout_open')->where('total_pence','>',0)->orderBy('id');
        $rows = (clone $query)->where('id','>',$cursor)->limit(20)->get(['id','reference','ra_shop_id']);
        if ($rows->count() < 20 && $cursor) {
            $rows = $rows->concat((clone $query)->where('id','<=',$cursor)->limit(20-$rows->count())->get(['id','reference','ra_shop_id']));
        }
        foreach ($rows as $row) {
            $stats['checked']++;
            cache()->put($key,$row->id,now()->addDay());
            try {
                $this->reconcile((int)$row->ra_shop_id,$row->reference);
                $state = $this->row((int)$row->ra_shop_id,$row->reference)->status;
                if ($state==='payment_verified') $stats['verified']++;
                if ($state==='checkout_expired') $stats['expired']++;
            } catch (\Throwable $e) {
                $stats['errors']++;
                logger()->warning('Exchange reconciliation deferred',['request_id'=>$row->id,'error'=>get_class($e)]);
            }
        }
    }

    private function save(object $row,array $d,string $status): void
    {
        StorefrontRequests::table()->where('id',$row->id)->update(['status'=>$status,'details'=>json_encode($d,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
    }
}

