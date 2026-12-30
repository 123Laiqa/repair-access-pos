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
        // The unresolved merchant discrepancy requires independent review.
        return $shop !== 26 && RaTestwebPaymentReview::candidate($shop)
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
                || !hash_equals($review->pk_hash,$proof['pk_sha256'])) return null;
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
    public static function inspect(int $shop): array
    {
        if (!self::available($shop)) throw new \RuntimeException;
        $stripe = app(RaStripePaymentService::class);
        $row = self::settings($shop)->sole();
        $pk = (string)$row->publishable_key;
        if ($stripe->apiKeyMode($pk,'pk') !== 'live') throw new \RuntimeException;
        $binding = self::binding($shop,$row);
        $account = $stripe->clientForShop($shop,'live')->accounts->retrieve();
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
        $allowed = $gb && $charges && ($card || $klarna) && preg_match('/^acct_[a-zA-Z0-9]+$/D',$reserved)
            && $id !== $reserved && !DB::table('ra_stripe_settings')->where('mode','live')
                ->where('ra_shop_id','<>',$shop)->where('publishable_key',$pk)->exists();
        foreach (config('ra_postcode.reviewed_merchants',[]) as $other) {
            if (($other['account']??null)===$id || ($other['pk_sha256']??null)===$pin['pk_sha256']) $allowed=false;
        }
        if (DB::table(self::TABLE)->where('ra_shop_id','<>',$shop)
            ->where(fn($q)=>$q->where('account_hash',hash('sha256',$id))->orWhere('pk_hash',$pin['pk_sha256']))->exists()) $allowed=false;
        $display = compact('name','gb','charges','card','klarna','allowed') + ['suffix'=>substr($id,-4),'pkSuffix'=>substr($pk,-4)];
        return [$display,$pin];
    }

    public static function confirm(int $shop,int $owner,array $pin): void
    {
        DB::transaction(function () use ($shop,$owner,$pin) {
            $row = self::settings($shop)->lockForUpdate()->sole();
            if (!hash_equals($pin['binding'],self::binding($shop,$row))) throw new \RuntimeException;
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
