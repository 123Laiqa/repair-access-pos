<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;
use Stripe\Checkout\Session;

/**
 * Verified hosted online payment for explicit repair pilots. Collection requires payment; store/postal may opt in.
 * An unpaid request is an appointment capacity hold, never an accepted booking.
 * The verified provider session, not browser-supplied status or amount, releases
 * the request to the usual staff inbox. One session per idempotent request.
 */
final class RaCollectionOnlinePay
{
    public function __construct(private RaStripePaymentService $stripe, private RaPaymentMethods $methods) {}

    public static function required(int $shop): bool
    {
        return RaCollectionRollout::eligible($shop) || RaQuickModels::eligible($shop);
    }

    public static function amount(int $total, string $choice): int
    {
        return match ($choice) {
            'deposit' => intdiv($total + 5, 10), // 10%, nearest penny, half-up; no float
            'full' => $total,
            default => throw new \InvalidArgumentException('Invalid collection payment choice.'),
        };
    }

    public function available(int $shop): bool
    {
        if (!config('ra_postcode.collection_payment_enabled') || !self::required($shop) || !RaLocalPostcodeLookup::enabledFor($shop) || !config('ra_stripe.website_checkout')) return false;
        try {
            if (config('ra_stripe.mode')==='live' && $shop!==3 && RaQuickModels::checkoutShop($shop)) return RaTestwebPaymentReview::signed($shop) && $this->preferredMethods($shop)!==[];
            if (!$this->stripe->creationAvailable($shop)) return false;
            // The signed return and five-minute scheduled provider reconciliation verify payment independently of webhooks.
            return in_array('card',$this->types($shop),true);
        } catch (\Throwable) { return false; }
    }

    public static function normalEnabled(int $shop): bool
    {
        $live=config('ra_stripe.mode')==='live';
        if ($live && $shop!==3) return RaTestwebPaymentReview::signed($shop);
        if ($live) {
            if ($shop!==3 || !config('ra_stripe.live_enabled') || !config('ra_stripe.website_checkout')
                || !config('ra_postcode.collection_payment_enabled')
                || config('ra_postcode.collection_payment_host')!=='testweb.phonelabs.co.uk'
                || !preg_match('/^acct_[A-Za-z0-9]+$/D',(string)config('ra_postcode.phonelabs_live_elements_account'))
                || \App\Support\TestCopy::is($shop)) return false;
        } elseif (config('ra_stripe.mode')!=='test' || !app()->environment(['local','testing','staging'])
            || !config('ra_postcode.repair_website_payment_enabled')) return false;
        return $shop === (int) config('ra_postcode.collection_payment_shop')
            && StorefrontTenant::domain() === 'testweb.phonelabs.co.uk'
            && self::required($shop) && RaLocalPostcodeLookup::enabledFor($shop);
    }

    public function normalAvailable(int $shop): bool
    {
        if (!self::normalEnabled($shop) || !config('ra_stripe.website_checkout')) return false;
        if (config('ra_stripe.mode')==='live') return app(RaInlineRepairCheckout::class)->canOffer($shop);
        try { return $this->stripe->creationAvailable($shop) && $this->preferredMethods($shop)!==[]; }
        catch (\Throwable) { return false; }
    }

    /** Preferences offered by POS; Stripe's hosted page makes final eligibility decisions. */
    public function preferredMethods(int $shop): array
    {
        return array_values(array_intersect(['card','apple_pay','google_pay','klarna'],$this->methods->eligible($shop,'repair')));
    }

    private function legacyCounter(int $shop,string $workflow): bool
    {
        return RaTestwebPaymentReview::signed($shop)
            && !DB::table('ra_payment_method_settings')->where('ra_shop_id',$shop)->where('mode','live')->exists()
            && !DB::table('ra_workflow_payment_methods')->where('ra_shop_id',$shop)->where('workflow',$workflow)->exists();
    }

    public function retailOptions(int $shop): array
    {
        return [
            'payAtStore'=>$this->legacyCounter($shop,'buy') || in_array('pay_at_store',$this->methods->eligible($shop,'buy'),true),
            'online'=>app(RaInlineRepairCheckout::class)->canOffer($shop,'buy'),
            'methods'=>array_values(array_intersect(['card','klarna'],$this->methods->eligible($shop,'buy'))),
        ];
    }

    public function normalOptions(int $shop): ?array
    {
        if (!self::normalEnabled($shop)) return null;
        $online=$this->normalAvailable($shop);
        $methods=$online?$this->preferredMethods($shop):[];
        // Pay at Store covers every repair except Collect My Device, which is always paid online.
        $counter=in_array('pay_at_store',$this->methods->eligible($shop,'repair'),true);
        $later=$counter || $this->legacyCounter($shop,'repair');
        $options=[
            'store'=>['payAtStore'=>$counter,'online'=>$online,'methods'=>$methods],
            'home'=>['payLater'=>$later,'online'=>$online,'methods'=>$methods],
            'postal'=>['payLater'=>$later,'online'=>$online,'methods'=>$methods],
        ];
        if (RaTestwebPaymentReview::signed($shop)) {
            if ($this->legacyCounter($shop,'repair')) {
                unset($options['store']); // Legacy store request only, no counter payment claim.
            }
            $options['signedPolicy']=true;
        }
        return $options;
    }

    /** Check NEW requests only; an identical committed replay retains its original settlement choice. */
    public function assertNormalChoice(int $shop,string $method,?string $choice,?string $preference): void
    {
        $methodOptions=$this->normalOptions($shop)[$method]??null;
        if ($method==='store' && !$methodOptions && $choice===null && $preference===null
            && RaTestwebPaymentReview::signed($shop)) return;
        $allowed=$methodOptions && match($choice) {
            'online'=>$methodOptions['online'] && (in_array($preference,$methodOptions['methods'],true)
                || ($preference===null && app(RaInlineRepairCheckout::class)->canOffer($shop))),
            'pay_at_store'=>$method==='store' && $methodOptions['payAtStore'] && $preference===null,
            'pay_later'=>in_array($method,['postal','home'],true) && $methodOptions['payLater'] && $preference===null,
            default=>false,
        };
        if (!$allowed) throw \Illuminate\Validation\ValidationException::withMessages(['repair_payment'=>'Choose an available payment option for this repair.']);
    }

    private function types(int $shop): array
    {
        $eligible = $this->methods->eligible($shop,'repair');
        $types = [];
        // Stripe hosted checkout determines wallet eligibility on the card rail.
        if (in_array('card',$eligible,true)) $types[] = 'card';
        if (in_array('klarna',$eligible,true)) $types[] = 'klarna';
        return $types;
    }

    private function row(int $shop,string $ref,bool $lock=false): ?object
    {
        $q=StorefrontRequests::table()->where('ra_shop_id',$shop)->where('reference',$ref)->whereIn('kind',['repair','buy']);
        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    private static function details(object $row): array { return json_decode($row->details,true,512,JSON_THROW_ON_ERROR); }

    public static function paymentKey(object $row): ?string
    {
        if ($row->kind==='buy') {
            $op=self::details($row)['online_payment']??[];
            return ($op['pilot']??false)===true && ($op['choice']??'')==='full' ? 'online_payment' : null;
        }
        if ($row->kind!=='repair') return null;
        $d=self::details($row);
        if (($d['method']??null)==='collect' && isset($d['collection_payment']['amount_pence'])) return 'collection_payment';
        if (in_array($d['method']??null,['store','postal','home'],true) && isset($d['repair_payment']['amount_pence'])
            && ($d['repair_payment']['choice']??null)==='full' && ($d['repair_payment']['method']??null)===$d['method']) return 'repair_payment';
        return null;
    }

    public static function owns(object $row): bool { return self::paymentKey($row)!==null; }
    public static function snapshot(object $row): ?array
    {
        $key=self::paymentKey($row);
        return $key===null?null:self::details($row)[$key];
    }

    private function trustedUrl(mixed $url): bool
    {
        $u=is_string($url)?parse_url($url):false;
        return $u && ($u['scheme']??'')==='https' && ($u['host']??'')==='checkout.stripe.com' &&
            !isset($u['user']) && !isset($u['pass']) && !isset($u['port']);
    }

    public function start(int $shop,string $ref): ?string
    {
        if (RaTestwebPaymentReview::signed($shop)) return null;
        $row=$this->row($shop,$ref);
        if (!$row || $row->status!=='awaiting_payment' || !self::owns($row)) return null;
        $paymentKey=self::paymentKey($row);
        $collection=$paymentKey==='collection_payment';
        if ($row->kind==='buy') return null; // Retail pilot uses Elements exclusively.
        if ($collection ? !$this->available($shop) : !$this->normalAvailable($shop)) return null;
        $op=self::details($row)[$paymentKey];
        $mode=(string)($op['mode']??'');
        if ((!$collection && !in_array($op['preferred_method']??null,$this->preferredMethods($shop),true)) || $mode!==config('ra_stripe.mode') || ($op['host']??'')!==StorefrontTenant::domain() ||
            (int)$op['amount_pence']!==self::amount((int)$row->total_pence,$op['choice']) ||
            $op['amount_pence']<30 || ($op['status']??'')!=='awaiting_payment') return null;
        try {
            // Preserve original checkout idempotency parameters across network retries.
            $op=DB::transaction(function()use($shop,$ref,$paymentKey,$collection){
                $r=$this->row($shop,$ref,true);
                if (!$r || $r->status!=='awaiting_payment') return null;
                $d=self::details($r); $p=$d[$paymentKey];
                if (!isset($p['expires_at'])) {
                    $p['expires_at']=now()->addMinutes(45)->timestamp;
                    $p['payment_types']=$collection?$this->types($shop):$this->preferredMethods($shop);
                    $p['checkout_style']='dynamic';
                    $p['payment_config']=app(RaWebsiteWallets::class)->configFor($shop);
                    $d[$paymentKey]=$p;
                    StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR)]);
                }
                return $p;
            },3);
            if (!$op || empty($op['payment_types']) || RaInlineRepairCheckout::pinned($op)) return null;
            $client=$this->stripe->clientForShop($shop,$mode);
            if (!empty($op['session_id'])) {
                $old=$client->checkout->sessions->retrieve($op['session_id']);
                if ($old->payment_status==='paid' || $old->status==='expired') {
                    $this->confirm($shop,$old->id,$ref,$mode); return null;
                }
                return $old->status==='open' && $old->payment_status==='unpaid' && $this->trustedUrl($old->url) ? $old->url : null;
            }
            // Near expiry: don't create a second provider session or promise capacity.
            if ($op['expires_at']<=now()->addMinutes(30)->timestamp) return null;
            $meta=['ra_shop_id'=>(string)$shop,'ra_storefront_request_id'=>(string)$row->id,'ra_reference'=>$ref,($collection?'ra_collection_payment':'ra_repair_payment')=>'1','choice'=>$op['choice']];
            $back='https://'.$op['host'].'/shop-paid.php?ref='.rawurlencode($ref);
            $params=['mode'=>'payment',
                'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>'gbp','unit_amount'=>(int)$op['amount_pence'],
                    'product_data'=>['name'=>($collection?($op['choice']==='deposit'?'Collection repair deposit ':'Collection repair '):'Repair payment ').$ref]]]],
                'client_reference_id'=>($collection?'collection-':'repair-').$row->id,'customer_email'=>$row->customer_email,
                'metadata'=>$meta,'payment_intent_data'=>['metadata'=>$meta],
                'success_url'=>$back.'&session_id={CHECKOUT_SESSION_ID}','cancel_url'=>$back.'&cancelled=1',
                'expires_at'=>(int)$op['expires_at']];
            $key=($collection?'ra-collect-':'ra-repair-').$mode.'-'.$shop.'-'.$row->id;
            $dynamic=($op['checkout_style']??null)==='dynamic';
            $dynamicParams=fn(array $p)=>$params+(!empty($p['payment_config'])?['payment_method_configuration'=>$p['payment_config']]:[]);
            try {
                $s=$client->checkout->sessions->create(
                    $dynamic?$dynamicParams($op):$params+['payment_method_types'=>$op['payment_types']],
                    ['idempotency_key'=>$key.($dynamic?'-dynamic':'')]
                );
            } catch (\Stripe\Exception\InvalidRequestException $e) {
                // Older pending requests were created before dynamic checkout. Only a definitive
                // provider rejection of the old payment_method_types allows a new parameter set/key.
                // Never change the key after a timeout or unknown result.
                if ($dynamic || $e->getStripeParam()!=='payment_method_types') throw $e;
                $op=DB::transaction(function() use($shop,$ref,$paymentKey){
                    $r=$this->row($shop,$ref,true);
                    if (!$r || $r->status!=='awaiting_payment') return null;
                    $d=self::details($r);$p=$d[$paymentKey];
                    if (!empty($p['session_id'])) return null;
                    if (($p['checkout_style']??null)!=='dynamic') {
                        $p['checkout_style']='dynamic';
                        $p['payment_config']=app(RaWebsiteWallets::class)->configFor($shop);
                        $d[$paymentKey]=$p;
                        StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR)]);
                    }
                    return $p;
                },3);
                if (!$op) return null;
                $s=$client->checkout->sessions->create($dynamicParams($op),['idempotency_key'=>$key.'-dynamic']);
            }
            if (!$this->trustedUrl($s->url) || !is_string($s->id) || !preg_match('/^cs_(test|live)_[A-Za-z0-9]+$/D',$s->id)) return null;
            $saved=DB::transaction(function()use($shop,$ref,$s,$paymentKey){
                $r=$this->row($shop,$ref,true);
                if (!$r || $r->status!=='awaiting_payment') return false;
                $d=self::details($r);$p=$d[$paymentKey];
                if (isset($p['session_id']) && $p['session_id']!==$s->id) return false;
                $p['session_id']=$s->id; $d[$paymentKey]=$p;
                StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
                return true;
            },3);
            return $saved?$s->url:null;
        } catch (\Throwable $e) {
            // Sanitized operational diagnostic, never provider messages, credentials or customer details.
            \Illuminate\Support\Facades\Log::warning('Collection checkout could not open', ['shop'=>$shop,'error_type'=>get_class($e)]);
            return null;
        }
    }

    /** Re-read provider state on the shop's saved mode. Called by signed webhook or existing return route. */
    public function confirm(int $shop,string $sessionId,string $ref,?string $eventMode=null): string
    {
        if (!preg_match('/^cs_(test|live)_[A-Za-z0-9]+$/D',$sessionId) || !preg_match('/^(?:REP|ORD)-[A-F0-9]{12}$/D',$ref)) return 'unknown';
        $row=$this->row($shop,$ref);
        if (!$row || !self::owns($row)) return 'unknown';
        $paymentKey=self::paymentKey($row);
        $collection=$paymentKey==='collection_payment';
        $op=self::details($row)[$paymentKey];
        $retail=$row->kind==='buy';
        if ($retail && empty($op['session_id'])) return 'unknown';
        if ((int)$op['amount_pence']!==self::amount((int)$row->total_pence,$op['choice'])) return 'unknown';
        $mode=(string)$op['mode'];
        if ($eventMode!==null && $eventMode!==$mode) return 'unknown';
        if (!in_array($mode,['test','live'],true) || !str_starts_with($sessionId,'cs_'.$mode.'_') ||
            (isset($op['session_id']) && $op['session_id']!==$sessionId)) return 'unknown';
        if ($op['status']==='paid') return 'paid';
        if ($op['status']==='expired') return 'expired';
        try {
            $client=$this->stripe->clientForShop($shop,$mode);
            if (isset($op['stripe_account'])) {
                if ($mode!=='live' || !RaTestwebPaymentReview::recorded($row,$op)
                    || ($op['session_id']??null)!==$sessionId || $client->accounts->retrieve()->id!==$op['stripe_account']) return 'unknown';
            }
            $s=isset($op['signed_branch'])
                ? $client->checkout->sessions->retrieve($sessionId,[],['stripe_version'=>RaInlineRepairCheckout::API])
                : $client->checkout->sessions->retrieve($sessionId);
        }
        catch (\Throwable) { return 'unknown'; }
        $meta=$s->metadata;
        $matches=RaInlineRepairCheckout::matchesTender($s,$op) && $s->id===$sessionId && $s->mode==='payment' && $s->livemode===($mode==='live') &&
            $s->currency==='gbp' && $s->amount_total===(int)$op['amount_pence'] &&
            $s->client_reference_id===($retail?'storefront-':($collection?'collection-':'repair-')).$row->id && ($meta->ra_shop_id??null)===(string)$shop &&
            ($meta->ra_storefront_request_id??null)===(string)$row->id && ($meta->ra_reference??null)===$ref &&
            ($meta->{'ra_'.$paymentKey}??null)==='1' && ($meta->choice??null)===$op['choice'];
        if (!$matches || (isset($op['stripe_account']) && ($meta->ra_account??null)!==$op['stripe_account'])) return 'unknown';
        if (isset($op['signed_branch']) && (($meta->ra_branch_id??null)!==(string)$row->ra_branch_id
            || !isset($op['stripe_account']) || ($s->payment_method_types??null)!==$op['payment_types'])) return 'unknown';
        $paid=$s->status==='complete' && $s->payment_status==='paid';
        $expired=$s->status==='expired' && $s->payment_status==='unpaid';
        if (!$paid && !$expired) return 'pending';
        $intent=is_string($s->payment_intent??null)?$s->payment_intent:($s->payment_intent->id??null);
        if ($paid && (!is_string($intent)||!str_starts_with($intent,'pi_'))) return 'unknown';
        $changed=DB::transaction(function()use($shop,$ref,$sessionId,$paid,$intent,$paymentKey,$collection){
            $r=$this->row($shop,$ref,true);
            if (!$r || $r->status!=='awaiting_payment') return false;
            $d=self::details($r);$p=$d[$paymentKey];
            if ($p['status']!=='awaiting_payment' || (isset($p['session_id'])&&$p['session_id']!==$sessionId)) return false;
            if ($r->kind==='buy') {
                $p['status']=$paid?'paid':'expired';
                if ($paid) {
                    $p['paid_pence']=$p['amount_pence'];
                    $p['payment_intent']=$intent;
                    $p['paid_at']=now()->toIso8601String();
                } else StorefrontRequests::releaseRetailStock($r);
                $d[$paymentKey]=$p;
                StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR),
                    'status'=>$paid?'pending':'cancelled','updated_at'=>now()]);
                DB::table('ra_audit_logs')->insert(['actor_id'=>null,'ra_shop_id'=>$shop,
                    'action'=>$paid?'storefront.paid_online':'storefront.payment_expired',
                    'details'=>json_encode(['reference'=>$ref,'amount_pence'=>$p['amount_pence']]),'created_at'=>now(),'updated_at'=>now()]);
                return true;
            }
            $request=DB::table('ra_public_repair_requests')->where('ra_shop_id',$shop)->where('ra_branch_id',$r->ra_branch_id)->where('reference',$ref)->lockForUpdate()->first();
            if (!$request || $request->status!=='awaiting_payment') return false;
            $p['session_id']=$sessionId; $p['status']=$paid?'paid':'expired';
            if ($paid) {$p['paid_pence']=(int)$p['amount_pence'];$p['payment_intent']=$intent;$p['paid_at']=now()->toIso8601String();}
            $d[$paymentKey]=$p;
            if (isset($d['repair_fulfilment'])) $d['repair_fulfilment']['payment_status']=$p['status'];
            $new=$paid?'pending':'cancelled';
            StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR),'status'=>$new,'updated_at'=>now()]);
            $balance=(int)$r->total_pence-(int)($p['paid_pence']??0);
            $staffNote=$paid?'Online payment verified: £'.number_format($p['paid_pence']/100,2).'; estimated balance £'.number_format($balance/100,2).'. '.($collection?'Collection time requested, not confirmed.':'Repair request received; arrangements not confirmed.'):'Payment session expired without payment; no repair arranged.';
            DB::table('ra_public_repair_requests')->where('id',$request->id)->update(['status'=>$new,
                'payment_state'=>$paid?($balance===0?'paid':'part_paid'):'expired',
                'staff_notes'=>$staffNote,
                // The standard pending repair inbox displays issue, not staff notes.
                'issue'=>$request->issue.' | '.$staffNote,'updated_at'=>now()]);
            DB::table('ra_audit_logs')->insert(['actor_id'=>null,'ra_shop_id'=>$shop,'action'=>($collection?'collection.':'repair.').($paid?'payment_verified':'payment_expired'),
                'details'=>json_encode(['reference'=>$ref,'paid_pence'=>$paid?$p['paid_pence']:0]),'created_at'=>now(),'updated_at'=>now()]);
            return true;
        },3);
        if ($changed && $paid) StorefrontRequests::notifyAccepted($this->row($shop,$ref));
        $latest=$this->row($shop,$ref);
        return self::details($latest)[$paymentKey]['status']==='paid'?'paid':(self::details($latest)[$paymentKey]['status']==='expired'?'expired':'pending');
    }

    /**
     * Close an unpaid hold the customer has replaced. Returns expired (released), paid, or pending/unknown (left alone).
     * Stripe refuses to expire a session that is complete, so a payment in progress is never dropped.
     */
    public function release(int $shop,string $ref): string
    {
        $row=$this->row($shop,$ref);
        if (!$row || !self::owns($row)) return 'unknown';
        $p=self::snapshot($row);
        if ($row->status!=='awaiting_payment') return in_array($p['status']??null,['paid','expired'],true)?$p['status']:'unknown';
        // No payment page reached the browser. A session still being created is not handed out once the hold is released.
        if (empty($p['session_id'])) return $this->releaseUnstarted($shop,$ref)?'expired':'unknown';
        try {
            $client=$this->stripe->clientForShop($shop,(string)$p['mode']);
            if (isset($p['stripe_account']) && $client->accounts->retrieve()->id!==$p['stripe_account']) return 'unknown';
            $client->checkout->sessions->expire($p['session_id']);
        } catch (\Throwable) { /* already paid or expired: confirm() reads Stripe's answer */ }
        return $this->confirm($shop,$p['session_id'],$ref);
    }

    /** Release a hold whose payment page was never opened. $spare keeps clear of one still being opened by a scheduler run. */
    private function releaseUnstarted(int $shop,string $ref,?int $spare=null): bool
    {
        return DB::transaction(function()use($shop,$ref,$spare){
            $r=$this->row($shop,$ref,true);
            if (!$r || $r->status!=='awaiting_payment') return false;
            $paymentKey=self::paymentKey($r);
            $d=self::details($r);$p=$d[$paymentKey];
            if (!empty($p['session_id']) || $p['status']!=='awaiting_payment' ||
                ($spare!==null && (int)($p['expires_at']??0)>now()->subMinutes($spare)->timestamp)) return false;
            if ($r->kind==='buy') {
                StorefrontRequests::releaseRetailStock($r);
                $d[$paymentKey]['status']='expired';
                StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR),'status'=>'cancelled','updated_at'=>now()]);
                return true;
            }
            $request=DB::table('ra_public_repair_requests')->where('ra_shop_id',$shop)
                ->where('ra_branch_id',$r->ra_branch_id)->where('reference',$r->reference)
                ->where('status','awaiting_payment')->lockForUpdate()->first();
            if (!$request) return false;
            $p['status']='expired';$d[$paymentKey]=$p;if (isset($d['repair_fulfilment'])) $d['repair_fulfilment']['payment_status']='expired';
            StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR),'status'=>'cancelled','updated_at'=>now()]);
            DB::table('ra_public_repair_requests')->where('id',$request->id)->update(['status'=>'cancelled','payment_state'=>'expired','staff_notes'=>'Unstarted online payment expired; no repair arranged.','updated_at'=>now()]);
            return true;
        },3);
    }

    /**
     * Reclaim stale holds for this pilot after their payment links expire.
     * A persisted session must be reread and verified by Stripe; a request
     * whose link was never saved/returned cannot have been paid via our website.
     * Webhooks/return path still reconcile independently, even after new payments disabled.
     */
    public function reconcileExpired(): array
    {
        $rows=StorefrontRequests::table()->whereIn('kind',['repair','buy'])
            ->where('status','awaiting_payment')->orderBy('id')->cursor();
        $counts=['paid'=>0,'expired'=>0,'unknown'=>0];
        foreach ($rows as $row) {
            if (!self::owns($row)) continue;
            $paymentKey=self::paymentKey($row);
            $p=self::details($row)[$paymentKey];
            $shop=(int) $row->ra_shop_id;
            // A previously signed, merchant-bound payment must survive deletion of the site row.
            // Unpinned legacy records still require their original registry entry.
            $recorded=($p['mode']??null)==='live' && !empty($p['stripe_account'])
                && !empty($p['session_id']) && RaInlineRepairCheckout::pinned($p)
                && RaTestwebPaymentReview::recorded($row,$p);
            if ($shop < 1 || (!$recorded && !RaCollectionRollout::recordedHost($shop, (string) ($p['host']??'')))) continue;
            if (!empty($p['session_id'])) {
                $state=$this->confirm($shop,$p['session_id'],$row->reference);
                if (isset($counts[$state])) $counts[$state]++;
                continue;
            }
            // No URL is released to the browser until session ID is saved.
            // Do not race on an active provider creation. Only reclaim old holds with no published URL.
            if (\Illuminate\Support\Carbon::parse($row->created_at)->gt(now()->subMinutes(50))) continue;
            if ((int)($p['expires_at']??0)>now()->subMinutes(5)->timestamp) continue;
            $changed=$this->releaseUnstarted($shop,$row->reference,5);
            if ($changed) $counts['expired']++;
        }
        return $counts;
    }
}
