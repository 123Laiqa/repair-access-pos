<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;

/**
 * Signed PhoneLabs checkout. A timeout never switches payment style or idempotency key.
 * Settlement uses RaCollectionOnlinePay::confirm via signed return or scheduled reconciliation.
 */
final class RaInlineRepairCheckout
{
    public const STYLE = 'elements-endive';
    private const KLARNA = 'hosted-klarna';
    private const FALLBACK = 'elements-rejected-hosted';

    // A Klarna page can only be used once: opening it again after leaving can end in a 404 at Klarna.
    private const KLARNA_RENEWALS = 3;
    private const KLARNA_RENEW_SECONDS = 300;
    private const KLARNA_SAME_PAGE_SECONDS = 10; // a double press gets the page just made, not another one

    public static function pinned(array $p): bool
    {
        return in_array($p['checkout_style']??null,[self::STYLE,self::FALLBACK,self::KLARNA],true);
    }

    public const API = '2026-12-16.endive';
    public const SDK = 'https://js.stripe.com/endive/stripe.js';

    public function __construct(private RaStripePaymentService $stripe, private RaPaymentMethods $methods) {}

    /** The live account pin and sandbox switches are mutually exclusive. */
    public function canOffer(int $shop,string $workflow='repair'): bool
    {
        if (!RaCollectionOnlinePay::normalEnabled($shop) || !config('ra_stripe.website_checkout')) return false;
        if ($shop!==3 && config('ra_stripe.mode')==='live') return app(RaTestwebPaymentReview::class)->methods($shop,$workflow)!==[];
        if (config('ra_stripe.mode')==='test' && (!config('ra_postcode.inline_elements_enabled')
            || !in_array(StorefrontTenant::domain().'='.$shop,array_map('trim',explode(',',(string)config('ra_postcode.inline_elements_pairs'))),true))) return false;
        try {
            return $this->merchant($shop)!==null && $this->stripe->creationAvailable($shop)
                && in_array('card',$this->methods->eligible($shop,$workflow),true);
        } catch (\Throwable) { return false; }
    }

    public function canOfferKlarna(int $shop,string $workflow): bool
    {
        if ($shop!==3) return in_array('klarna',app(RaTestwebPaymentReview::class)->methods($shop,$workflow),true);
        return config('ra_stripe.mode')==='live' && $shop===3 && in_array($workflow,['repair','buy'],true)
            && $this->canOffer($shop,$workflow) && in_array('klarna',$this->methods->eligible($shop,$workflow),true);
    }

    public static function matchesTender(object $session,array $p): bool
    {
        if (isset($p['signed_branch']) && (($session->metadata->ra_branch_id??null)!==(string)$p['signed_branch']
            || ($session->payment_method_types??null)!==($p['payment_types']??[]))) return false;
        if (empty($p['hosted_klarna'])) return ($p['checkout_style']??null)!==self::KLARNA;
        return ($p['checkout_style']??null)===self::KLARNA && !empty($p['stripe_account'])
            && in_array($session->ui_mode??null,['hosted','hosted_page'],true)
            && ($session->payment_method_types??null)===['klarna']
            && ($session->metadata->ra_tender??null)==='klarna';
    }

    /** Publishable key must be from this merchant's own enabled row for this mode. Persist only account fingerprint. */
    private function merchant(int $shop): ?array
    {
        $mode=config('ra_stripe.mode');
        $r=DB::table('ra_stripe_settings')->where('ra_shop_id',$shop)->where('mode',$mode)->where('enabled',true)
            ->first(['publishable_key','secret_key_encrypted']);
        if (!$r || !$r->secret_key_encrypted || $this->stripe->apiKeyMode((string)$r->publishable_key,'pk')!==$mode) return null;
        return ['pk'=>(string)$r->publishable_key,'fingerprint'=>hash_hmac('sha256',(string)$r->publishable_key."\0".(string)$r->secret_key_encrypted,(string)config('app.key'))];
    }

    private function row(int $shop,string $ref,bool $lock=false): ?object
    {
        $q=StorefrontRequests::table()->where('ra_shop_id',$shop)->whereIn('kind',['repair','buy'])->where('reference',$ref);
        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    /** Only eligible wallet settings verified for precisely this merchant, session mode, signed public domain. */
    public static function activeWallets(iterable $domains,string $host,array $eligible,bool $live=false): array
    {
        $wallets=['applePay'=>false,'googlePay'=>false];
        foreach ($domains as $d) {
            if (($d->domain_name??'')!==$host || ($d->enabled??false)!==true || ($d->livemode??null)!==$live) continue;
            $wallets['applePay']=in_array('apple_pay',$eligible,true)&&($d->apple_pay->status??null)==='active';
            $wallets['googlePay']=in_array('google_pay',$eligible,true)&&($d->google_pay->status??null)==='active';
        }
        return $wallets;
    }

    /** Stripe's current Endive API retains all existing merchant-configured dynamic eligibility, narrowed to card/Klarna.
     * GBP pin is needed while existing settlement verifies exact GBP pence and does not reconcile currency conversion.
     */
    public static function parameters(object $row,array $p,string $ref): array
    {
        $key=self::key($row,$p);
        $meta=['ra_shop_id'=>(string)$row->ra_shop_id,'ra_storefront_request_id'=>(string)$row->id,'ra_reference'=>$ref,
            'ra_'.$key=>'1','choice'=>$p['choice']];
        if (isset($p['signed_branch'])) $meta['ra_branch_id']=(string)$p['signed_branch'];
        if (isset($p['stripe_account'])) $meta['ra_account']=$p['stripe_account'];
        if (!empty($p['hosted_klarna'])) $meta['ra_tender']='klarna';
        $back='https://'.$p['host'].'/shop-paid.php?ref='.rawurlencode($ref).'&session_id={CHECKOUT_SESSION_ID}';
        return ['mode'=>'payment','ui_mode'=>'elements','allowed_payment_method_types'=>$p['payment_types'],
            'adaptive_pricing'=>['enabled'=>false],'line_items'=>[['quantity'=>1,'price_data'=>['currency'=>'gbp','unit_amount'=>(int)$p['amount_pence'],
                'product_data'=>['name'=>($key==='online_payment'?'Order ':($p['choice']==='deposit'?'Repair deposit ':'Repair ')).$ref]]]],
            'client_reference_id'=>self::prefix($row,$p).$row->id,'customer_email'=>$row->customer_email,
            'metadata'=>$meta,'payment_intent_data'=>['metadata'=>$meta],'return_url'=>$back,'expires_at'=>(int)$p['expires_at']];
    }

    private static function key(object $row,array $p): string
    {
        return ($row->kind??'repair')==='buy'?'online_payment':(isset($p['method'])?'repair_payment':'collection_payment');
    }

    private static function prefix(object $row,array $p): string
    {
        return match(self::key($row,$p)) {
            'online_payment'=>'storefront-', 'repair_payment'=>'repair-', default=>'collection-',
        };
    }

    private static function verifiedOpen(object $s,object $row,array $p): bool
    {
        $mode=$p['mode']??'test';
        $meta=$s->metadata??null;
        return self::matchesTender($s,$p) && in_array($mode,['test','live'],true)
            && is_string($s->id??null) && preg_match('/^cs_'.$mode.'_[A-Za-z0-9]+$/D',$s->id)
            && (!isset($p['session_id']) || $s->id===$p['session_id'])
            && ($s->status??null)==='open' && ($s->payment_status??null)==='unpaid'
            && ($s->livemode??null)===($mode==='live') && ($s->mode??null)==='payment' && ($s->currency??null)==='gbp'
            && ($s->amount_total??null)===(int)$p['amount_pence']
            && ($s->client_reference_id??null)===self::prefix($row,$p).$row->id
            && ($meta->ra_shop_id??null)===(string)$row->ra_shop_id
            && ($meta->ra_storefront_request_id??null)===(string)$row->id
            && ($meta->ra_reference??null)===$row->reference && ($meta->{'ra_'.self::key($row,$p)}??null)==='1'
            && ($meta->choice??null)===$p['choice']
            && ($mode!=='live' || (RaTestwebPaymentReview::recorded($row,$p)
                && !empty($p['stripe_account']) && ($meta->ra_account??null)===$p['stripe_account']));
    }

    public static function browserEnvelope(object $s,object $row,array $p,string $pk): ?array
    {
        $mode=$p['mode']??'test';
        if (!self::verifiedOpen($s,$row,$p) || ($s->ui_mode??null)!=='elements'
            || !is_string($s->client_secret??null) || !str_starts_with($s->client_secret,$s->id.'_secret_')
            || !preg_match('/^pk_'.$mode.'_[A-Za-z0-9_]+$/D',$pk)) return null;
        return ['mode'=>$mode,'host'=>$p['host']??null,'publishableKey'=>$pk,'clientSecret'=>$s->client_secret,'sessionId'=>$s->id,
            'ref'=>$row->reference,'duePence'=>(int)$p['amount_pence'],'wallets'=>$p['wallets']];
    }

    /** Only an authenticated first-attempt parameter rejection can move this hold to hosted checkout. */
    private function fallback(object $row,string $key,array $p,\Stripe\Exception\InvalidRequestException $e): ?array
    {
        if ($e->getHttpStatus()!==400 || !$e->getRequestId()
            || !in_array($e->getStripeCode(),['parameter_unknown','parameter_invalid_enum'],true)
            || !in_array($e->getStripeParam(),['ui_mode','allowed_payment_method_types','adaptive_pricing','return_url'],true)) return null;
        return DB::transaction(function()use($row,$key,$p){
            $r=$this->row((int)$row->ra_shop_id,$row->reference,true);
            if (!$r || $r->status!=='awaiting_payment') return null;
            $d=json_decode($r->details,true,512,JSON_THROW_ON_ERROR);
            $op=$d[$key];
            if (($op['checkout_style']??null)!==self::STYLE || !empty($op['session_id'])
                || ($op['create_count']??0)!==1 || $op['guest_fingerprint']!==$p['guest_fingerprint']
                || $op['merchant_fingerprint']!==$p['merchant_fingerprint']) return null;
            $op['checkout_style']=self::FALLBACK;
            if (empty($op['card_only'])) $op['payment_config']=app(RaWebsiteWallets::class)->configFor((int)$row->ra_shop_id);
            $d[$key]=$op;
            StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR)]);
            return $op;
        },3);
    }

    /** While an unpaid Klarna page is being replaced, its expiry is ours and must not cancel the customer's booking. */
    public static function renewing(array $p,string $sessionId): bool
    {
        $r=$p['klarna_renew']??null;
        return is_array($r) && ($r['from']??null)===$sessionId && (int)($r['until']??0)>now()->timestamp;
    }

    /**
     * Swap a used, unpaid Klarna page for a fresh one. The old page is ended at Stripe and read back as ended and
     * unpaid BEFORE a new one is made, so two payable pages never exist. The number and expiry are saved first, so
     * a retry after a lost answer repeats the same request with the same idempotency key.
     * @return array{0:object,1:array}|null the session to use and its payment record, or null when nothing may be opened
     */
    private function renewKlarna(object $client,object $row,array $p,string $key,object $s): ?array
    {
        if ($s->status==='open') {
            if (!self::verifiedOpen($s,$row,$p)) return null;
            if ((int)($p['klarna_renewals']??0)>=self::KLARNA_RENEWALS
                || now()->timestamp-(int)($p['session_at']??0)<self::KLARNA_SAME_PAGE_SECONDS) return [$s,$p];
        }
        $p=DB::transaction(function()use($row,$key,$s){
            $r=$this->row((int)$row->ra_shop_id,$row->reference,true);
            if (!$r || $r->status!=='awaiting_payment') return null;
            $d=json_decode($r->details,true,512,JSON_THROW_ON_ERROR); $p=$d[$key];
            if (($p['status']??null)!=='awaiting_payment' || ($p['session_id']??null)!==$s->id) return null;
            if (!self::renewing($p,$s->id)) {
                if ($s->status!=='open') return null;
                $p['klarna_renew']=['from'=>$s->id,'number'=>(int)($p['klarna_renewals']??0)+1,
                    'expires_at'=>now()->addMinutes(45)->timestamp,'until'=>now()->timestamp+self::KLARNA_RENEW_SECONDS];
                $d[$key]=$p;
                StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR)]);
            }
            return $p;
        },3);
        if (!$p) return null;
        if ($s->status==='open') {
            try { $client->checkout->sessions->expire($s->id,[],['stripe_version'=>self::API]); }
            catch (\Stripe\Exception\InvalidRequestException) { /* Just paid or already ended: the read below decides. */ }
            $s=$client->checkout->sessions->retrieve($s->id,[],['stripe_version'=>self::API]);
        }
        if ($s->payment_status==='paid') {
            app(RaCollectionOnlinePay::class)->confirm((int)$row->ra_shop_id,$s->id,$row->reference,$p['mode']);
            return null;
        }
        if ($s->status==='open') return [$s,$p]; // Stripe kept it open, so it is still the only page.
        if ($s->status!=='expired' || $s->payment_status!=='unpaid') return null;
        $next=$p; unset($next['session_id']);
        $next['expires_at']=(int)$p['klarna_renew']['expires_at'];
        return [$this->create($client,$row,$next,$key),$next];
    }

    private function create(object $client,object $row,array $p,string $key): object
    {
        $params=self::parameters($row,$p,$row->reference);
        $id='ra-'.$key.'-'.$p['mode'].'-'.$row->ra_shop_id.'-'.$row->id;
        if (in_array($p['checkout_style'],[self::FALLBACK,self::KLARNA],true)) {
            $params['success_url']=$params['return_url'];
            $params['cancel_url']='https://'.$p['host'].'/shop-paid.php?ref='.rawurlencode($row->reference).'&cancelled=1';
            unset($params['ui_mode'],$params['return_url']);
            if ($p['checkout_style']===self::KLARNA) {
                // Endive requires allowed_payment_method_types on create. Keep adaptive pricing off for GBP.
                return $client->checkout->sessions->create($params,['stripe_version'=>self::API,'idempotency_key'=>$id.'-hosted-klarna'
                    .(isset($p['klarna_renew'])?'-r'.$p['klarna_renew']['number']:'')]);
            }
            if (!empty($p['card_only'])) {
                return $client->checkout->sessions->create($params,['stripe_version'=>self::API,'idempotency_key'=>$id.'-hosted-after-rejection']);
            }
            unset($params['allowed_payment_method_types'],$params['adaptive_pricing']);
            if (!empty($p['payment_config'])) $params['payment_method_configuration']=$p['payment_config'];
            return $client->checkout->sessions->create($params,['idempotency_key'=>$id.'-hosted-after-rejection']);
        }
        return $client->checkout->sessions->create($params,['stripe_version'=>self::API,'idempotency_key'=>$id.'-elements-endive']);
    }

    /** Return status hosted only BEFORE choosing an inline style or when already on original hosted style.
     * Called by the existing signed submit endpoint only AFTER it has validated details/terms and saved the idempotent hold.
     */
    public function attempt(int $shop,string $ref,bool $preferred): array
    {
        $hosted=['kind'=>'hosted']; $blocked=['kind'=>'blocked'];
        try {
            $row=$this->row($shop,$ref);
            if (!$row || $row->status!=='awaiting_payment' || !RaCollectionOnlinePay::owns($row)) return $blocked;
            $workflow=$row->kind;
            $key=RaCollectionOnlinePay::paymentKey($row);
            $p=json_decode($row->details,true,512,JSON_THROW_ON_ERROR)[$key];
            $extra=isset($p['signed_branch']);
            if ($extra && (!RaTestwebPaymentReview::scoped($shop) || !$preferred
                || $p['signed_branch']!==StorefrontTenant::branch() || (int)$row->ra_branch_id!==$p['signed_branch'])) return $blocked;
            if (!$extra && RaTestwebPaymentReview::scoped($shop) && !isset($p['expires_at'])) return $blocked;
            $pinned=self::pinned($p);
            if (isset($p['expires_at']) && !$pinned) return $hosted;
            $mode=config('ra_stripe.mode');
            if (!$preferred && $mode==='live' && RaCollectionOnlinePay::normalEnabled($shop)) return $blocked;
            if ($preferred && !$this->canOffer($shop,$workflow)) return $blocked;
            if (!$preferred) return $pinned?$blocked:$hosted;
            if (!request()->hasSession() || ($key==='collection_payment' && !app(RaCollectionOnlinePay::class)->available($shop))) return $blocked;
            if (($p['host']??'')!==StorefrontTenant::domain() || ($p['mode']??'')!==$mode || ($p['status']??'')!=='awaiting_payment'
                || (int)$p['amount_pence']!==RaCollectionOnlinePay::amount((int)$row->total_pence,$p['choice']) || $p['amount_pence']<30) return $blocked;
            $merchant=$this->merchant($shop);
            if (!$merchant) return $blocked;
            $sessionHash=hash_hmac('sha256',request()->session()->getId(),(string)config('app.key'));
            $client=$this->stripe->clientForShop($shop,$mode);
            $account=null;
            if ($extra) {
                $eligible=app(RaTestwebPaymentReview::class)->methods($shop,$workflow,$client);
                if (!in_array(!empty($p['hosted_klarna'])?'klarna':'card',$eligible,true)) return $blocked;
                $pin=config('ra_postcode.reviewed_merchants')[$shop] ?? RaOwnerMerchant::pin($shop);
                if (!$pin) return $blocked;
                if (!hash_equals($pin['pk_sha256'],hash('sha256',$merchant['pk']))) return $blocked;
                $account=$pin['account'];
            } elseif ($mode==='live') {
                $account=$client->accounts->retrieve()->id??null;
                if (!$account || $account!==config('ra_postcode.phonelabs_live_elements_account')
                    || ($pinned && ($p['stripe_account']??null)!==$account)) return $blocked;
            }
            if (!$extra) $eligible=$this->methods->eligible($shop,$workflow);
            $types=array_values(array_intersect(['card','klarna'],$eligible));
            if (!$extra && !in_array('card',$types,true)) return $blocked;
            $klarna=!empty($p['hosted_klarna']);
            if ($klarna && ($mode!=='live' || !in_array('klarna',$eligible,true)
                || $p['amount_pence']<100 || $p['amount_pence']>800000)) return $blocked;
            if ($mode==='live') $types=$klarna?['klarna']:['card'];
            if ($klarna) $eligible=['klarna']; // Dedicated hosted session, no wallet domain lookup.
            $wallets=['applePay'=>false,'googlePay'=>false];
            // A failed domain lookup never prevents a verified card payment or advertises an unregistered wallet.
            $refreshWallets=$pinned && $mode==='live' && ($extra || ($shop===3 && $p['host']==='testweb.phonelabs.co.uk'))
                && $p['checkout_style']===self::STYLE && (!empty($p['wallets']['applePay']) || !empty($p['wallets']['googlePay']));
            if ($extra) {
                $wallets=['applePay'=>in_array('apple_pay',$eligible,true),'googlePay'=>in_array('google_pay',$eligible,true)];
            } elseif ((!$pinned || $refreshWallets) && array_intersect(['apple_pay','google_pay'],$eligible)) {
                try {
                    $domains=$client->paymentMethodDomains->all(['domain_name'=>$p['host'],'enabled'=>true,'limit'=>10],['stripe_version'=>self::API]);
                    $wallets=self::activeWallets($domains->data??[],$p['host'],$eligible,$mode==='live');
                } catch (\Throwable) { /* card/Klarna remain available */ }
            }
            $p=DB::transaction(function()use($shop,$ref,$key,$merchant,$sessionHash,$types,$wallets,$account){
                $r=$this->row($shop,$ref,true);
                if (!$r || $r->status!=='awaiting_payment') return null;
                $d=json_decode($r->details,true,512,JSON_THROW_ON_ERROR); $p=$d[$key];
                if (!isset($p['expires_at'])) {
                    $p['checkout_style']=!empty($p['hosted_klarna'])?self::KLARNA:self::STYLE;
                    if ($account && $types===['card']) $p['card_only']=true;
                    if ($account) $p['stripe_account']=$account;
                    $p['create_count']=0;
                    $p['expires_at']=now()->addMinutes(45)->timestamp;
                    $p['payment_types']=$types;
                    $p['wallets']=$wallets;
                    $p['merchant_fingerprint']=$merchant['fingerprint'];
                    $p['guest_fingerprint']=$sessionHash;
                }
                if (in_array($p['checkout_style']??null,[self::STYLE,self::KLARNA],true) && empty($p['session_id']) && isset($p['create_count'])
                    && $p['guest_fingerprint']===$sessionHash && $p['merchant_fingerprint']===$merchant['fingerprint']) {
                    $p['create_count']++;
                    $d[$key]=$p;
                    StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR)]);
                }
                return $p;
            },3);
            if (!$p) return $blocked;
            if ($extra && (!RaTestwebPaymentReview::recorded($row,$p) || ($p['stripe_account']??null)!==$account)) return $blocked;
            if (!self::pinned($p)) return $hosted;
            if (!hash_equals((string)($p['merchant_fingerprint']??''),$merchant['fingerprint'])
                || !hash_equals((string)($p['guest_fingerprint']??''),$sessionHash)
                || ($p['host']??'')!==StorefrontTenant::domain()) return $blocked;
            // Check current credentials again before touching the provider; never use a new account to retry old parameters.
            if (($this->merchant($shop)['fingerprint']??null)!==$merchant['fingerprint']) return $blocked;
            if (!empty($p['session_id'])) {
                $s=$client->checkout->sessions->retrieve($p['session_id'],[],['stripe_version'=>self::API]);
                if ($s->payment_status==='paid' || ($s->status==='expired' && !($klarna && self::renewing($p,$s->id)))) {
                    app(RaCollectionOnlinePay::class)->confirm($shop,$s->id,$ref,$mode);
                    return $blocked;
                }
                if ($klarna) {
                    $renewed=$this->renewKlarna($client,$row,$p,$key,$s);
                    if (!$renewed) return $blocked;
                    [$s,$p]=$renewed;
                }
            } else {
                if ((int)$p['expires_at']<=now()->addMinutes(30)->timestamp) return $blocked;
                try {
                    $s=$this->create($client,$row,$p,$key);
                } catch (\Stripe\Exception\InvalidRequestException $e) {
                    if ($extra || $klarna) throw $e;
                    $p=$this->fallback($row,$key,$p,$e);
                    if (!$p) throw $e;
                    $s=$this->create($client,$row,$p,$key);
                }
            }
            $style=$p['checkout_style'];
            if (in_array($style,[self::FALLBACK,self::KLARNA],true)) {
                if (!self::verifiedOpen($s,$row,$p) || !is_string($s->url??null)
                    || !str_starts_with($s->url,'https://checkout.stripe.com/')) return $blocked;
                $result=['kind'=>($klarna?'klarna':'fallback'),'url'=>$s->url];
            } else {
                // A retry may narrow the original offer, never add a wallet or change the Stripe session.
                if ($refreshWallets) {
                    foreach ($wallets as $name=>$active) $p['wallets'][$name]=$active && !empty($p['wallets'][$name]);
                }
                $envelope=self::browserEnvelope($s,$row,$p,$merchant['pk']);
                if (!$envelope) return $blocked;
                $result=['kind'=>'elements','payment'=>$envelope];
            }
            $saved=DB::transaction(function()use($shop,$ref,$key,$s,$sessionHash,$style){
                $r=$this->row($shop,$ref,true);
                if (!$r || $r->status!=='awaiting_payment') return false;
                $d=json_decode($r->details,true,512,JSON_THROW_ON_ERROR);$p=$d[$key];
                if (($p['checkout_style']??null)!==$style || !hash_equals((string)($p['guest_fingerprint']??''),$sessionHash)) return false;
                if (isset($p['session_id']) && $p['session_id']!==$s->id) {
                    if ($style!==self::KLARNA || ($p['klarna_renew']['from']??null)!==$p['session_id']) return false;
                    $p['klarna_renewals']=(int)$p['klarna_renew']['number'];
                    $p['expires_at']=(int)$p['klarna_renew']['expires_at'];
                    unset($p['klarna_renew'],$p['session_at']);
                }
                $p['session_id']=$s->id;
                if ($style===self::KLARNA) $p['session_at']??=now()->timestamp;
                $d[$key]=$p;
                StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
                return true;
            },3);
            // The client secret is returned only to the original guest, after durable session ID persistence. Never in the DB.
            return $saved?$result:$blocked;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Inline repair checkout could not open',['shop'=>$shop,'error_type'=>get_class($e)]);
            return $blocked; // never downgrade on unknown provider outcome
        }
    }
}
