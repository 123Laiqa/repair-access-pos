<?php

namespace App\Services;

use App\Support\RaDedicatedStorefront;
use App\Support\RaStaffPortalOrigin;
use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;

/**
 * Test-mode Elements pilot only. Existing hosted and inline styles are immutable once
 * selected, including a provider timeout. Never sends or receives raw payment details.
 * Settlement uses RaCollectionOnlinePay::confirm via signed return or scheduled reconciliation.
 */
final class RaInlineRepairCheckout
{
    public const STYLE = 'elements-endive';
    public const API = '2026-12-16.endive';
    public const SDK = 'https://js.stripe.com/endive/stripe.js';

    public function __construct(private RaStripePaymentService $stripe, private RaPaymentMethods $methods) {}

    /** Exact per-shop host opt-in, separate from hosted-payment rollout. No live mode or unbound origin. */
    public function canOffer(int $shop,string $workflow='repair'): bool
    {
        $host=(string) StorefrontTenant::domain();
        $site=RaStaffPortalOrigin::site();
        if (!config('ra_postcode.inline_elements_enabled', false)
            || config('ra_stripe.mode')!=='test' || !app()->environment(['testing','local','staging'])
            || !StorefrontTenant::bound() || StorefrontTenant::shop()!==$shop
            || !preg_match('/^testweb\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host)
            || !in_array($host.'='.$shop,array_map('trim',explode(',',(string) config('ra_postcode.inline_elements_pairs',''))),true)
            || !$site || (string)$site->host!==$host || (int)$site->ra_shop_id!==$shop
            || !request()->isSecure() || request()->getHost()!==$host
            || request()->attributes->get(RaDedicatedStorefront::ORIGIN)!==true
            || request()->attributes->get(RaDedicatedStorefront::CUSTOMER)!==true
            || !RaCollectionOnlinePay::normalEnabled($shop) || !config('ra_stripe.website_checkout')) return false;
        try {
            return $this->merchant($shop)!==null && $this->stripe->creationAvailable($shop)
                && in_array('card',$this->methods->eligible($shop,$workflow),true);
        } catch (\Throwable) { return false; }
    }

    /** Publishable key must be from this merchant's own test-mode row. Persist only account fingerprint. */
    private function merchant(int $shop): ?array
    {
        $r=DB::table('ra_stripe_settings')->where('ra_shop_id',$shop)->where('mode','test')->where('enabled',true)
            ->first(['publishable_key','secret_key_encrypted']);
        if (!$r || !$r->secret_key_encrypted || $this->stripe->apiKeyMode((string)$r->publishable_key,'pk')!=='test') return null;
        return ['pk'=>(string)$r->publishable_key,'fingerprint'=>hash_hmac('sha256',(string)$r->publishable_key."\0".(string)$r->secret_key_encrypted,(string)config('app.key'))];
    }

    private function row(int $shop,string $ref,bool $lock=false): ?object
    {
        $q=StorefrontRequests::table()->where('ra_shop_id',$shop)->whereIn('kind',['repair','buy'])->where('reference',$ref);
        return $lock ? $q->lockForUpdate()->first() : $q->first();
    }

    /** Only eligible wallet settings verified for precisely this merchant, test mode, signed public domain. */
    public static function activeWallets(iterable $domains,string $host,array $eligible): array
    {
        $wallets=['applePay'=>false,'googlePay'=>false];
        foreach ($domains as $d) {
            if (($d->domain_name??'')!==$host || ($d->enabled??false)!==true || ($d->livemode??null)!==false) continue;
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

    public static function browserEnvelope(object $s,object $row,array $p,string $pk): ?array
    {
        $meta=$s->metadata??null;
        if (!is_string($s->id??null)||!preg_match('/^cs_test_[A-Za-z0-9]+$/D',$s->id)
            || !is_string($s->client_secret??null)||!str_starts_with($s->client_secret,$s->id.'_secret_')
            || ($s->ui_mode??null)!=='elements'||($s->status??null)!=='open'||($s->payment_status??null)!=='unpaid'
            || ($s->livemode??null)!==false || ($s->mode??null)!=='payment'||($s->currency??null)!=='gbp'
            || (int)($s->amount_total??-1)!==(int)$p['amount_pence']
            || ($s->client_reference_id??null)!==self::prefix($row,$p).$row->id
            || ($meta->ra_shop_id??null)!==(string)$row->ra_shop_id
            || ($meta->ra_storefront_request_id??null)!==(string)$row->id
            || ($meta->ra_reference??null)!==$row->reference || ($meta->{'ra_'.self::key($row,$p)}??null)!=='1'
            || ($meta->choice??null)!==$p['choice']
            || !preg_match('/^pk_test_[A-Za-z0-9_]+$/D',$pk)) return null;
        return ['publishableKey'=>$pk,'clientSecret'=>$s->client_secret,'sessionId'=>$s->id,
            'ref'=>$row->reference,'duePence'=>(int)$p['amount_pence'],'wallets'=>$p['wallets']];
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
            if (isset($p['expires_at']) && ($p['checkout_style']??null)!==self::STYLE) return $hosted;
            $pinned=($p['checkout_style']??null)===self::STYLE;
            if ($preferred && !$this->canOffer($shop,$workflow)) return $blocked;
            if (!$preferred || !request()->hasSession()
                || ($key==='collection_payment' && !app(RaCollectionOnlinePay::class)->available($shop))) return $pinned?$blocked:$hosted;
            if (($p['host']??'')!==StorefrontTenant::domain() || ($p['mode']??'')!=='test' || ($p['status']??'')!=='awaiting_payment'
                || (int)$p['amount_pence']!==RaCollectionOnlinePay::amount((int)$row->total_pence,$p['choice']) || $p['amount_pence']<30) return $blocked;
            $merchant=$this->merchant($shop);
            if (!$merchant) return $blocked;
            $sessionHash=hash_hmac('sha256',request()->session()->getId(),(string)config('app.key'));
            $client=$this->stripe->clientForShop($shop,'test');
            $eligible=$this->methods->eligible($shop,$workflow);
            $types=array_values(array_intersect(['card','klarna'],$eligible));
            if (!in_array('card',$types,true)) return $blocked;
            $wallets=['applePay'=>false,'googlePay'=>false];
            // A failed domain lookup never prevents a verified card payment or advertises an unregistered wallet.
            if (!$pinned && array_intersect(['apple_pay','google_pay'],$eligible)) {
                try {
                    $domains=$client->paymentMethodDomains->all(['domain_name'=>$p['host'],'enabled'=>true,'limit'=>10],['stripe_version'=>self::API]);
                    $wallets=self::activeWallets($domains->data??[],$p['host'],$eligible);
                } catch (\Throwable) { /* card/Klarna remain available */ }
            }
            $p=DB::transaction(function()use($shop,$ref,$key,$merchant,$sessionHash,$types,$wallets){
                $r=$this->row($shop,$ref,true);
                if (!$r || $r->status!=='awaiting_payment') return null;
                $d=json_decode($r->details,true,512,JSON_THROW_ON_ERROR); $p=$d[$key];
                if (!isset($p['expires_at'])) {
                    $p['checkout_style']=self::STYLE;
                    $p['expires_at']=now()->addMinutes(45)->timestamp;
                    $p['payment_types']=$types;
                    $p['wallets']=$wallets;
                    $p['merchant_fingerprint']=$merchant['fingerprint'];
                    $p['guest_fingerprint']=$sessionHash;
                    $d[$key]=$p;
                    StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR)]);
                }
                return $p;
            },3);
            if (!$p) return $blocked;
            if (($p['checkout_style']??null)!==self::STYLE) return $hosted;
            if (!hash_equals((string)($p['merchant_fingerprint']??''),$merchant['fingerprint'])
                || !hash_equals((string)($p['guest_fingerprint']??''),$sessionHash)
                || ($p['host']??'')!==StorefrontTenant::domain()) return $blocked;
            // Check current credentials again before touching the provider; never use a new account to retry old parameters.
            if (($this->merchant($shop)['fingerprint']??null)!==$merchant['fingerprint']) return $blocked;
            if (!empty($p['session_id'])) {
                $s=$client->checkout->sessions->retrieve($p['session_id'],[],['stripe_version'=>self::API]);
                if ($s->payment_status==='paid' || $s->status==='expired') {
                    app(RaCollectionOnlinePay::class)->confirm($shop,$s->id,$ref,'test');
                    return $blocked;
                }
            } else {
                if ((int)$p['expires_at']<=now()->addMinutes(30)->timestamp) return $blocked;
                // One key/style/account/parameter snapshot. ANY provider failure after pinning is a retry of this same attempt.
                $s=$client->checkout->sessions->create(self::parameters($row,$p,$ref),
                    ['stripe_version'=>self::API,'idempotency_key'=>'ra-'.$key.'-test-'.$shop.'-'.$row->id.'-elements-endive']);
            }
            $envelope=self::browserEnvelope($s,$row,$p,$merchant['pk']);
            if (!$envelope) return $blocked;
            $saved=DB::transaction(function()use($shop,$ref,$key,$s,$sessionHash){
                $r=$this->row($shop,$ref,true);
                if (!$r || $r->status!=='awaiting_payment') return false;
                $d=json_decode($r->details,true,512,JSON_THROW_ON_ERROR);$p=$d[$key];
                if (($p['checkout_style']??null)!==self::STYLE || !hash_equals((string)($p['guest_fingerprint']??''),$sessionHash)
                    || (isset($p['session_id']) && $p['session_id']!==$s->id)) return false;
                $p['session_id']=$s->id; $d[$key]=$p;
                StorefrontRequests::table()->where('id',$r->id)->update(['details'=>json_encode($d,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
                return true;
            },3);
            // The client secret is returned only to the original guest, after durable session ID persistence. Never in the DB.
            return $saved?['kind'=>'elements','payment'=>$envelope]:$blocked;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Inline repair checkout could not open',['shop'=>$shop,'error_type'=>get_class($e)]);
            return $blocked; // never downgrade on unknown provider outcome
        }
    }
}
