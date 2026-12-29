<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;
use Stripe\Checkout\Session;

/**
 * Mandatory online payment for the explicit collection pilot only.
 * An unpaid request is an appointment capacity hold, never an accepted booking.
 * The verified provider session, not browser-supplied status or amount, releases
 * the request to the usual staff inbox. One session per idempotent request.
 */
final class RaCollectionOnlinePay
{
    public function __construct(private RaStripePaymentService $stripe, private RaPaymentMethods $methods) {}

    public static function required(int $shop): bool
    {
        $host = (string) StorefrontTenant::domain();
        if ($shop !== (int) config('ra_postcode.collection_payment_shop') ||
            $host === '' || $host !== (string) config('ra_postcode.collection_payment_host')) return false;
        return DB::table('ra_frontend_sites')->where('host',$host)->where('ra_shop_id',$shop)
            ->where('status','active')->where('storefront_enabled',true)->where('preview_only',false)->exists();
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
            if (!$this->stripe->creationAvailable($shop)) return false;
            // The signed return and five-minute scheduled provider reconciliation verify payment independently of webhooks.
            return in_array('card',$this->types($shop),true);
        } catch (\Throwable) { return false; }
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
        $q=StorefrontRequests::table()->where('ra_shop_id',$shop)->where('reference',$ref)->where('kind','repair');
        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    private static function details(object $row): array { return json_decode($row->details,true,512,JSON_THROW_ON_ERROR); }

    public static function owns(object $row): bool
    {
        $d=self::details($row);
        return ($d['method']??null)==='collect' && isset($d['collection_payment']['amount_pence']);
    }

    private function trustedUrl(mixed $url): bool
    {
        $u=is_string($url)?parse_url($url):false;
        return $u && ($u['scheme']??'')==='https' && ($u['host']??'')==='checkout.stripe.com' &&
            !isset($u['user']) && !isset($u['pass']) && !isset($u['port']);
    }

    public function start(int $shop,string $ref): ?string
    {
        if (!$this->available($shop)) return null;
        $row=$this->row($shop,$ref);
        if (!$row || $row->status!=='awaiting_payment' || !self::owns($row)) return null;
        $op=self::details($row)['collection_payment'];
        $mode=(string)($op['mode']??'');
        if ($mode!==config('ra_stripe.mode') || ($op['host']??'')!==StorefrontTenant::domain() ||
            (int)$op['amount_pence']!==self::amount((int)$row->total_pence,$op['choice']) ||
            $op['amount_pence']<30 || ($op['status']??'')!=='awaiting_payment') return null;
        try {
            // Preserve original checkout idempotency parameters across network retries.
            $op=DB::transaction(function()use($shop,$ref){
                $r=$this->row($shop,$ref,true);
                if (!$r || $r->status!=='awaiting_payment') return null;
                $d=self::details($r); $p=$d['collection_payment'];
                if (!isset($p['expires_at'])) {
                    $p['expires_at']=now()->addMinutes(45)->timestamp;
                    $p['payment_types']=$this->types($shop);
                    $p['checkout_style']='dynamic';
                    $p['payment_config']=app(RaWebsiteWallets::class)->configFor($shop);
                    $d['collection_payment']=$p;
                    StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR)]);
                }
                return $p;
            },3);
            if (!$op || empty($op['payment_types']) || ($op['checkout_style']??null)===RaInlineRepairCheckout::STYLE) return null;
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
            $meta=['ra_shop_id'=>(string)$shop,'ra_storefront_request_id'=>(string)$row->id,'ra_reference'=>$ref,'ra_collection_payment'=>'1','choice'=>$op['choice']];
            $back='https://'.$op['host'].'/shop-paid.php?ref='.rawurlencode($ref);
            $params=['mode'=>'payment',
                'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>'gbp','unit_amount'=>(int)$op['amount_pence'],
                    'product_data'=>['name'=>($op['choice']==='deposit'?'Collection repair deposit ':'Collection repair ').$ref]]]],
                'client_reference_id'=>'collection-'.$row->id,'customer_email'=>$row->customer_email,
                'metadata'=>$meta,'payment_intent_data'=>['metadata'=>$meta],
                'success_url'=>$back.'&session_id={CHECKOUT_SESSION_ID}','cancel_url'=>$back.'&cancelled=1',
                'expires_at'=>(int)$op['expires_at']];
            $key='ra-collect-'.$mode.'-'.$shop.'-'.$row->id;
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
                $op=DB::transaction(function() use($shop,$ref){
                    $r=$this->row($shop,$ref,true);
                    if (!$r || $r->status!=='awaiting_payment') return null;
                    $d=self::details($r);$p=$d['collection_payment'];
                    if (!empty($p['session_id'])) return null;
                    if (($p['checkout_style']??null)!=='dynamic') {
                        $p['checkout_style']='dynamic';
                        $p['payment_config']=app(RaWebsiteWallets::class)->configFor($shop);
                        $d['collection_payment']=$p;
                        StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR)]);
                    }
                    return $p;
                },3);
                if (!$op) return null;
                $s=$client->checkout->sessions->create($dynamicParams($op),['idempotency_key'=>$key.'-dynamic']);
            }
            if (!$this->trustedUrl($s->url) || !is_string($s->id) || !preg_match('/^cs_(test|live)_[A-Za-z0-9]+$/D',$s->id)) return null;
            $saved=DB::transaction(function()use($shop,$ref,$s){
                $r=$this->row($shop,$ref,true);
                if (!$r || $r->status!=='awaiting_payment') return false;
                $d=self::details($r);$p=$d['collection_payment'];
                if (isset($p['session_id']) && $p['session_id']!==$s->id) return false;
                $p['session_id']=$s->id; $d['collection_payment']=$p;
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
        if (!preg_match('/^cs_(test|live)_[A-Za-z0-9]+$/D',$sessionId) || !preg_match('/^REP-[A-F0-9]{12}$/D',$ref)) return 'unknown';
        $row=$this->row($shop,$ref);
        if (!$row || !self::owns($row)) return 'unknown';
        $op=self::details($row)['collection_payment'];
        $mode=(string)$op['mode'];
        if ($eventMode!==null && $eventMode!==$mode) return 'unknown';
        if (!in_array($mode,['test','live'],true) || !str_starts_with($sessionId,'cs_'.$mode.'_') ||
            (isset($op['session_id']) && $op['session_id']!==$sessionId)) return 'unknown';
        if ($op['status']==='paid') return 'paid';
        if ($op['status']==='expired') return 'expired';
        try { $s=$this->stripe->clientForShop($shop,$mode)->checkout->sessions->retrieve($sessionId); }
        catch (\Throwable) { return 'unknown'; }
        $meta=$s->metadata;
        $matches=$s->id===$sessionId && $s->mode==='payment' && $s->livemode===($mode==='live') &&
            $s->currency==='gbp' && $s->amount_total===(int)$op['amount_pence'] &&
            $s->client_reference_id==='collection-'.$row->id && ($meta->ra_shop_id??null)===(string)$shop &&
            ($meta->ra_storefront_request_id??null)===(string)$row->id && ($meta->ra_reference??null)===$ref &&
            ($meta->ra_collection_payment??null)==='1' && ($meta->choice??null)===$op['choice'];
        if (!$matches) return 'unknown';
        $paid=$s->status==='complete' && $s->payment_status==='paid';
        $expired=$s->status==='expired' && $s->payment_status==='unpaid';
        if (!$paid && !$expired) return 'pending';
        $intent=is_string($s->payment_intent)?$s->payment_intent:($s->payment_intent->id??null);
        if ($paid && (!is_string($intent)||!str_starts_with($intent,'pi_'))) return 'unknown';
        $changed=DB::transaction(function()use($shop,$ref,$sessionId,$paid,$intent){
            $r=$this->row($shop,$ref,true);
            if (!$r || $r->status!=='awaiting_payment') return false;
            $d=self::details($r);$p=$d['collection_payment'];
            if ($p['status']!=='awaiting_payment' || (isset($p['session_id'])&&$p['session_id']!==$sessionId)) return false;
            $request=DB::table('ra_public_repair_requests')->where('ra_shop_id',$shop)->where('ra_branch_id',$r->ra_branch_id)->where('reference',$ref)->lockForUpdate()->first();
            if (!$request || $request->status!=='awaiting_payment') return false;
            $p['session_id']=$sessionId; $p['status']=$paid?'paid':'expired';
            if ($paid) {$p['paid_pence']=(int)$p['amount_pence'];$p['payment_intent']=$intent;$p['paid_at']=now()->toIso8601String();}
            $d['collection_payment']=$p;
            $d['repair_fulfilment']['payment_status']=$p['status'];
            $new=$paid?'pending':'cancelled';
            StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR),'status'=>$new,'updated_at'=>now()]);
            $balance=(int)$r->total_pence-(int)($p['paid_pence']??0);
            $staffNote=$paid?'Online payment verified: £'.number_format($p['paid_pence']/100,2).'; estimated balance £'.number_format($balance/100,2).'. Collection time requested, not confirmed.':'Payment session expired without payment; no collection to arrange.';
            DB::table('ra_public_repair_requests')->where('id',$request->id)->update(['status'=>$new,
                'payment_state'=>$paid?($balance===0?'paid':'part_paid'):'expired',
                'staff_notes'=>$staffNote,
                // The standard pending repair inbox displays issue, not staff notes.
                'issue'=>$request->issue.' | '.$staffNote,'updated_at'=>now()]);
            DB::table('ra_audit_logs')->insert(['actor_id'=>null,'ra_shop_id'=>$shop,'action'=>$paid?'collection.payment_verified':'collection.payment_expired',
                'details'=>json_encode(['reference'=>$ref,'paid_pence'=>$paid?$p['paid_pence']:0]),'created_at'=>now(),'updated_at'=>now()]);
            return true;
        },3);
        if ($changed && $paid) StorefrontRequests::notifyAccepted($this->row($shop,$ref));
        $latest=$this->row($shop,$ref);
        return self::details($latest)['collection_payment']['status']==='paid'?'paid':(self::details($latest)['collection_payment']['status']==='expired'?'expired':'pending');
    }

    /**
     * Reclaim stale holds for this pilot after their payment links expire.
     * A persisted session must be reread and verified by Stripe; a request
     * whose link was never saved/returned cannot have been paid via our website.
     * Webhooks/return path still reconcile independently, even after new payments disabled.
     */
    public function reconcileExpired(): array
    {
        $shop=(int) config('ra_postcode.collection_payment_shop');
        if ($shop<1) return ['paid'=>0,'expired'=>0,'unknown'=>0];
        $rows=StorefrontRequests::table()->where('ra_shop_id',$shop)->where('kind','repair')
            ->where('status','awaiting_payment')->orderBy('id')->cursor();
        $counts=['paid'=>0,'expired'=>0,'unknown'=>0];
        foreach ($rows as $row) {
            if (!self::owns($row)) continue;
            $p=self::details($row)['collection_payment'];
            if (($p['host']??'')!==config('ra_postcode.collection_payment_host')) continue;
            if (!empty($p['session_id'])) {
                $state=$this->confirm($shop,$p['session_id'],$row->reference);
                if (isset($counts[$state])) $counts[$state]++;
                continue;
            }
            // No URL is released to the browser until session ID is saved.
            // Do not race on an active provider creation. Only reclaim old holds with no published URL.
            if (\Illuminate\Support\Carbon::parse($row->created_at)->gt(now()->subMinutes(50))) continue;
            if ((int)($p['expires_at']??0)>now()->subMinutes(5)->timestamp) continue;
            $changed=DB::transaction(function()use($shop,$row){
                $r=$this->row($shop,$row->reference,true);
                if (!$r || $r->status!=='awaiting_payment') return false;
                $d=self::details($r);$p=$d['collection_payment'];
                if (!empty($p['session_id']) || $p['status']!=='awaiting_payment' ||
                    (int)($p['expires_at']??0)>now()->subMinutes(5)->timestamp) return false;
                $request=DB::table('ra_public_repair_requests')->where('ra_shop_id',$shop)
                    ->where('ra_branch_id',$r->ra_branch_id)->where('reference',$r->reference)
                    ->where('status','awaiting_payment')->lockForUpdate()->first();
                if (!$request) return false;
                $p['status']='expired';$d['collection_payment']=$p;$d['repair_fulfilment']['payment_status']='expired';
                StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR),'status'=>'cancelled','updated_at'=>now()]);
                DB::table('ra_public_repair_requests')->where('id',$request->id)->update(['status'=>'cancelled','payment_state'=>'expired','staff_notes'=>'Unstarted online payment expired; no collection to arrange.','updated_at'=>now()]);
                return true;
            },3);
            if ($changed) $counts['expired']++;
        }
        return $counts;
    }
}
