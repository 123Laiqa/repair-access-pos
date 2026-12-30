<?php

namespace App\Services;

use App\Support\TestCopy;
use Illuminate\Support\Facades\{Crypt, DB, Schema};

/** Owner confirmation for additional signed testwebs only. Never enables a provider or workflow. */
final class RaOwnerMerchant
{
    public const TABLE = 'ra_testweb_merchant_reviews';

    public static function available(int $shop): bool
    {
        // Top Mobile self-service remains held until support has recorded an
        // independently verified exclusion of its previously wrong merchant.
        return ($shop !== 26 || RaTestwebPaymentReview::topReplacementReviewReady()) && RaQuickModels::checkoutShop($shop) && RaTestwebPaymentReview::candidate($shop)
            && !isset(config('ra_postcode.reviewed_merchants', [])[$shop])
            && config('ra_stripe.mode') === 'live' && config('ra_stripe.live_enabled')
            && !TestCopy::is($shop) && Schema::hasTable(self::TABLE);
    }

    private static function binding(int $shop, object $row): string
    {
        return hash_hmac('sha256', implode("\0", [$shop, $row->id, $row->publishable_key,
            $row->secret_key_encrypted]), config('app.key'));
    }

    private static function settings(int $shop)
    {
        return DB::table('ra_stripe_settings')->where('ra_shop_id',$shop)->where('mode','live');
    }

    public static function pin(int $shop): ?array
    {
        try {
            if (!self::available($shop)) return null;
            $review = DB::table(self::TABLE)->where('ra_shop_id',$shop)->whereNotNull('confirmed_at')->first();
            if (!$review) return null;
            $proof = json_decode(Crypt::decryptString($review->proof),true,16,JSON_THROW_ON_ERROR);
            if (!hash_equals($proof['binding'],self::binding($shop,self::settings($shop)->sole()))
                || !hash_equals($review->account_hash,hash('sha256',$proof['account']))
                || !hash_equals($review->pk_hash,$proof['pk_sha256'])
                || !RaTestwebPaymentReview::uniquePin($shop,$proof)) return null;
            return $proof;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function invalidate(int $shop): void
    {
        if (RaTestwebPaymentReview::candidate($shop) && Schema::hasTable(self::TABLE)) {
            DB::table(self::TABLE)->where('ra_shop_id',$shop)->update(['confirmed_at'=>null]);
        }
    }

    /** Snapshot the exact saved pair around the provider GET. Never return credentials to the view. */
    public static function inspect(int $shop, bool $checkWallets=false): array
    {
        if (!self::available($shop)) throw new \RuntimeException;
        $stripe = app(RaStripePaymentService::class);
        $row = self::settings($shop)->sole();
        $pk = (string)$row->publishable_key;
        if ($stripe->apiKeyMode($pk,'pk') !== 'live') throw new \RuntimeException;
        $binding = self::binding($shop,$row);
        $client = $stripe->clientForShop($shop,'live');
        $account = $client->accounts->retrieve();
        $id = $account->id ?? '';
        $name = trim((string)($account->business_profile->name ?? ''));
        if (!preg_match('/^acct_[a-zA-Z0-9]{6,}$/D',$id) || $name === ''
            || !hash_equals($binding,self::binding($shop,self::settings($shop)->sole()))) throw new \RuntimeException;
        $pin = ['account'=>$id,'pk_sha256'=>hash('sha256',$pk),'business_sha256'=>hash('sha256',$name),'binding'=>$binding];
        $gb = ($account->country ?? '') === 'GB';
        $charges = ($account->charges_enabled ?? false) === true;
        $card = ($account->capabilities->card_payments ?? '') === 'active';
        $reserved = (string)config('ra_postcode.phonelabs_live_elements_account');
        $klarna = ($account->capabilities->klarna_payments ?? '') === 'active';
        $notes = [];
        $allowed = $gb && $charges && ($card || $klarna);
        $saved = DB::table(self::TABLE)->where('ra_shop_id',$shop)->first();
        if ($saved) {
            if (!hash_equals($saved->account_hash,hash('sha256',$id))) {
                $notes[] = 'The saved keys now point to a different merchant. Check the business and payout destination before confirming a change.';
                if ($saved->confirmed_at) $allowed = false;
            }
            $previous = self::pin($shop);
            if (!$previous) $notes[] = 'The saved keys changed or the previous approval is invalid. Review the current keys and confirm again.';
            elseif (!hash_equals($previous['business_sha256'],$pin['business_sha256'])) {
                $notes[] = 'The Stripe business name changed. Online checkout is paused until you verify the renamed business and confirm again.';
            }
        }
        if (!preg_match('/^acct_[a-zA-Z0-9]+$/D',$reserved)) {
            $notes[] = 'The installation merchant safeguard is unavailable. Contact support.';
            $allowed = false;
        } elseif (RaTestwebPaymentReview::blockedTopMerchant($shop,$pin)) {
            $notes[] = 'This is the previously incorrect merchant. Save the correct exclusive Top Mobile Stripe account before confirming.';
            $allowed = false;
        } elseif (!RaTestwebPaymentReview::uniquePin($shop,$pin)
            || DB::table('ra_stripe_settings')->where('mode','live')->where('ra_shop_id','<>',$shop)->where('publishable_key',$pk)->exists()) {
            $notes[] = 'This merchant account or publishable key is already reserved. Use the exclusive account for this shop or contact support.';
            $allowed = false;
        }
        if ($checkWallets && $allowed && $card) $notes = array_merge($notes,self::walletNotes($shop,$client));
        $display = compact('name','gb','charges','card','klarna','allowed','notes') + ['suffix'=>substr($id,-4),'pkSuffix'=>substr($pk,-4)];
        return [$display,$pin];
    }

    private static function walletNotes(int $shop, \Stripe\StripeClient $client): array
    {
        try {
            $methods = app(RaPaymentMethods::class);
            $flags = $methods->shopSwitches($shop,'live');
            $matrix = $methods->workflowMatrix($shop);
            $requested = [];
            foreach (['apple_pay'=>'Apple Pay','google_pay'=>'Google Pay'] as $method=>$name) {
                if ($flags[$method] && ($matrix['repair'][$method] || $matrix['buy'][$method])) $requested[$method]=$name;
            }
            if (!$requested) return [];
            $notes = [];
            $wallets = app(RaWebsiteWallets::class);
            if (!$wallets->configFor($shop)) $notes[] = 'Website wallet configuration is missing or out of date. Check your wallet settings.';
            $hosts = array_keys(array_filter(RaQuickModels::VERIFIED,fn($pair)=>$pair[0]===$shop));
            foreach (DB::table('ra_frontend_sites')->where('ra_shop_id',$shop)->whereIn('host',$hosts)
                ->where('status','active')->where('storefront_enabled',true)->where('preview_only',false)->pluck('host') as $host) {
                $domains=$client->paymentMethodDomains->all(['domain_name'=>$host,'enabled'=>true,'limit'=>10],
                    ['stripe_version'=>RaInlineRepairCheckout::API]);
                $active=RaInlineRepairCheckout::activeWallets($domains->data,$host,array_keys($requested),true);
                foreach ($requested as $method=>$name) {
                    if (!$active[$method==='apple_pay'?'applePay':'googlePay']) {
                        $notes[] = "$name is unavailable on $host. Register or activate this payment domain in Stripe. Card availability is checked separately.";
                    }
                }
            }
            return $notes;
        } catch (\Throwable) {
            return ['Wallet domain verification is unavailable. Retry later. Card availability is checked separately.'];
        }
    }

    public static function confirm(int $shop,int $owner,array $pin): void
    {
        DB::transaction(function () use ($shop,$owner,$pin) {
            $row = self::settings($shop)->lockForUpdate()->sole();
            if (!self::available($shop)||!RaTestwebPaymentReview::uniquePin($shop,$pin)
                || !hash_equals($pin['binding'],self::binding($shop,$row))) throw new \RuntimeException;
            // Unique indexes arbitrate competing owners. Never upsert against a secondary unique index.
            $query = DB::table(self::TABLE)->where('ra_shop_id',$shop);
            $values = ['confirmed_by'=>$owner,'account_hash'=>hash('sha256',$pin['account']),
                'pk_hash'=>$pin['pk_sha256'],'proof'=>Crypt::encryptString(json_encode($pin,JSON_THROW_ON_ERROR)),
                'confirmed_at'=>now()];
            if ($query->lockForUpdate()->first()) $query->update($values);
            else DB::table(self::TABLE)->insert(['ra_shop_id'=>$shop]+$values);
            DB::table('ra_audit_logs')->insert(['ra_shop_id'=>$shop,'actor_id'=>$owner,
                'action'=>'stripe.testweb_merchant_confirmed','details'=>'{"mode":"live"}','created_at'=>now(),'updated_at'=>now()]);
        });
    }
}
