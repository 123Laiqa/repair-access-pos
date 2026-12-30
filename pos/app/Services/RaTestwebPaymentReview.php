<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use App\Support\TestCopy;
use Illuminate\Support\Facades\DB;

/**
 * Additional live merchants. No shared enrollment or PhoneLabs credential fallback.
 * Accept a protected merchant review or an authenticated owner confirmation bound to the saved live credentials.
 * No request input, session creation, settings writes or credential fallback.
 */
final class RaTestwebPaymentReview
{
    public function __construct(private RaStripePaymentService $stripe, private RaPaymentMethods $methods) {}

    public static function candidate(int $shop): bool
    {
        return $shop !== 3 && in_array($shop, array_column(RaQuickModels::VERIFIED, 0), true);
    }

    public static function signed(int $shop): bool
    {
        $host = (string)StorefrontTenant::domain();
        return self::candidate($shop) && config('ra_stripe.mode') === 'live'
            && StorefrontTenant::bound() && (RaQuickModels::VERIFIED[$host] ?? null) === [$shop, StorefrontTenant::branch()]
            && RaQuickModels::eligible($shop);
    }

    public static function scoped(int $shop): bool
    {
        return self::signed($shop) && ($shop!==26 || self::topReplacementReviewReady())
            && RaLocalPostcodeLookup::enabledFor($shop)
            && (isset(config('ra_postcode.reviewed_merchants', [])[$shop]) || RaOwnerMerchant::pin($shop) !== null);
    }

    // Settlement uses the recorded tuple even after enrollment has been revoked.
    public static function recorded(object $row, array $p): bool
    {
        $shop = (int)$row->ra_shop_id;
        if ($shop === 3) return ($p['host'] ?? '') === 'testweb.phonelabs.co.uk';
        return self::candidate($shop) && ($p['payment_types'] ?? []) === (!empty($p['hosted_klarna']) ? ['klarna'] : ['card'])
            && ($p['checkout_style'] ?? '') === (!empty($p['hosted_klarna']) ? 'hosted-klarna' : RaInlineRepairCheckout::STYLE)
            && ($p['signed_branch'] ?? null) === (int)$row->ra_branch_id
            && (RaQuickModels::VERIFIED[$p['host'] ?? ''] ?? null) === [$shop,(int)$row->ra_branch_id];
    }

    /** The previously mismatched merchant cannot be reused, even with rotated keys. */
    public static function topReplacementReviewReady(): bool
    {
        $rejected=config('ra_postcode.top_mobile_rejected_merchant',[]);
        foreach(['account_sha256','pk_sha256','business_sha256'] as $field)
            if(!is_string($rejected[$field]??null)||!preg_match('/^[a-f0-9]{64}$/D',$rejected[$field])) return false;
        return true;
    }

    public static function blockedTopMerchant(int $shop, array $pin): bool
    {
        if ($shop !== 26) return false;
        if (!self::topReplacementReviewReady()) return true;
        $blocked=config('ra_postcode.top_mobile_rejected_merchant');
        return (is_string($pin['account']??null) && hash_equals($blocked['account_sha256'],hash('sha256',$pin['account'])))
            || (is_string($pin['pk_sha256']??null) && hash_equals($blocked['pk_sha256'],$pin['pk_sha256']))
            || (is_string($pin['business_sha256']??null) && hash_equals($blocked['business_sha256'],$pin['business_sha256']));
    }

    /** Admin-side payment configuration must respect the same merchant review.
     * A previously reviewed merchant remains protected even after enrollment rollback.
     */
    public static function ownerConfigScope(int $shop,string $mode):bool
    {
        return $mode==='live' && self::candidate($shop)
            && ($shop===26 || RaQuickModels::checkoutShop($shop) || isset(config('ra_postcode.reviewed_merchants',[])[$shop])
                || (\Illuminate\Support\Facades\Schema::hasTable(RaOwnerMerchant::TABLE)
                    && DB::table(RaOwnerMerchant::TABLE)->where('ra_shop_id',$shop)->exists()));
    }

    /** Confirmed exclusive pin matching the saved public key; no provider read or mutation. */
    public static function savedPin(int $shop):?array
    {
        $pin=config('ra_postcode.reviewed_merchants',[])[$shop]??RaOwnerMerchant::pin($shop);
        if (!is_array($pin)||!self::uniquePin($shop,$pin)) return null;
        $pk=DB::table('ra_stripe_settings')->where('ra_shop_id',$shop)->where('mode','live')->value('publishable_key');
        if (!is_string($pk)||!hash_equals($pin['pk_sha256'],hash('sha256',$pk))
            || DB::table('ra_stripe_settings')->where('mode','live')->where('ra_shop_id','<>',$shop)->where('publishable_key',$pk)->exists()) return null;
        return $pin;
    }

    public static function matchesReviewedAccount(array $pin,object $account):bool
    {
        return ($account->id??null)===$pin['account'] && ($account->country??null)==='GB'
            && ($account->charges_enabled??null)===true
            && hash_equals($pin['business_sha256'],hash('sha256',trim((string)($account->business_profile->name??''))));
    }

    public static function matchesReviewedCardAccount(array $pin,object $account):bool
    {
        return self::matchesReviewedAccount($pin,$account) && ($account->capabilities->card_payments??null)==='active';
    }

    /** Validate this shop alone. Only collisions with this specific identity can block it. */
    public static function uniquePin(int $shop, array $pin): bool
    {
        $reserved = config('ra_postcode.phonelabs_live_elements_account');
        if (!self::candidate($shop) || self::blockedTopMerchant($shop,$pin) || !is_string($reserved) || !preg_match('/^acct_[A-Za-z0-9]+$/D',$reserved)
            || !is_string($pin['account'] ?? null) || !preg_match('/^acct_[A-Za-z0-9]+$/D',$pin['account'])
            || $pin['account'] === $reserved
            || !is_string($pin['pk_sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$pin['pk_sha256'])
            || !is_string($pin['business_sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$pin['business_sha256'])) return false;
        foreach (config('ra_postcode.reviewed_merchants',[]) as $id=>$other) {
            if ($id === $shop || !is_array($other)) continue;
            if (($other['account']??null) === $pin['account'] || ($other['pk_sha256']??null) === $pin['pk_sha256']) return false;
        }
        return !\Illuminate\Support\Facades\Schema::hasTable(RaOwnerMerchant::TABLE)
            || !DB::table(RaOwnerMerchant::TABLE)->where('ra_shop_id','<>',$shop)
                ->where(fn($q)=>$q->where('account_hash',hash('sha256',$pin['account']))
                    ->orWhere('pk_hash',$pin['pk_sha256']))->exists();
    }

    public function methods(int $shop, string $workflow, ?\Stripe\StripeClient $verifiedClient = null): array
    {
        try {
            if (!in_array($workflow,['repair','buy'],true) || !self::scoped($shop)) return [];
            $pin = config('ra_postcode.reviewed_merchants',[])[$shop] ?? RaOwnerMerchant::pin($shop);
            if (!$pin || !self::uniquePin($shop,$pin)) return [];
            $host = StorefrontTenant::domain();
            if (config('ra_stripe.mode') !== 'live' || !config('ra_stripe.website_checkout')
                || !config('ra_postcode.collection_payment_enabled') || TestCopy::is($shop)
                || !$this->stripe->creationAvailable($shop)) return [];
            // Use switches directly. eligible() delegates signed traffic here.
            $switches = $this->methods->shopSwitches($shop, 'live');
            $allowed = $this->methods->workflowMatrix($shop)[$workflow];
            $eligible = array_keys(array_filter(array_intersect_key($switches, array_filter($allowed))));
            if (!array_intersect(['card','klarna'],$eligible)) return [];
            $pk = DB::table('ra_stripe_settings')->where('ra_shop_id', $shop)->where('mode', 'live')
                ->where('enabled', true)->sole(['publishable_key'])->publishable_key;
            if (!hash_equals($pin['pk_sha256'], hash('sha256', $pk))
                || DB::table('ra_stripe_settings')->where('mode', 'live')->where('ra_shop_id', '<>', $shop)
                    ->where('publishable_key', $pk)->exists()) return [];
            $client = $verifiedClient ?? $this->stripe->clientForShop($shop, 'live');
            // Reuse provider reads only during rendering. Session creation supplies its own client and always refreshes.
            $cache = 'ra.merchant.'.$shop.'.'.$host.'.'.$pin['pk_sha256'];
            $account = $verifiedClient ? null : request()->attributes->get($cache);
            if (!$account) {
                $account = $client->accounts->retrieve();
                if (!$verifiedClient) request()->attributes->set($cache, $account);
            }
            $name = trim((string)($account->business_profile->name ?? ''));
            if ($name === '' || !hash_equals($pin['business_sha256'], hash('sha256', $name))) return [];
            if ($account->id !== $pin['account'] || $account->country !== 'GB' || $account->charges_enabled !== true) return [];
            $out = in_array('card',$eligible,true) && ($account->capabilities->card_payments ?? null) === 'active' ? ['card'] : [];
            if (in_array('klarna', $eligible, true) && ($account->capabilities->klarna_payments ?? null) === 'active'
                && $this->methods->klarnaSource($shop,'live') === 'inherited') $out[] = 'klarna';
            if (!in_array('card',$out,true) || !array_intersect($eligible, ['apple_pay', 'google_pay'])) return $out;
            try {
                $wallets = app(RaWebsiteWallets::class);
                $row = $wallets->row($shop);
                if (!$row || !$wallets->configFor($shop)) return $out;
                $domains = $verifiedClient ? null : request()->attributes->get($cache.'.wallets');
                if (!$domains) {
                    $domains = $client->paymentMethodDomains->all(['domain_name'=>$host, 'enabled'=>true, 'limit'=>10],
                        ['stripe_version'=>RaInlineRepairCheckout::API]);
                    if (!$verifiedClient) request()->attributes->set($cache.'.wallets', $domains);
                }
                $active = RaInlineRepairCheckout::activeWallets($domains->data, $host, $eligible, true);
                if ($row->apple_pay && $active['applePay']) $out[] = 'apple_pay';
                if ($row->google_pay && $active['googlePay']) $out[] = 'google_pay';
            } catch (\Throwable) { return $out; }
            return $out;
        } catch (\Throwable) { return []; }
    }
}
