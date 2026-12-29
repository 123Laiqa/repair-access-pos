<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use App\Support\TestCopy;
use Illuminate\Support\Facades\DB;

/**
 * Read-only preflight for additional merchants. Never called by checkout.
 * Only trusted, independently reviewed server configuration can supply pins.
 * No request input, session creation, settings writes or credential fallback.
 */
final class RaTestwebPaymentReview
{
    public function __construct(private RaStripePaymentService $stripe, private RaPaymentMethods $methods) {}

    public function methods(int $shop, string $workflow): array
    {
        try {
            $pins = config('ra_postcode.reviewed_merchants', []);
            if (!is_array($pins) || !isset($pins[$shop]) || !in_array($workflow, ['repair', 'buy'], true)) return [];
            $reserved = config('ra_postcode.phonelabs_live_elements_account');
            if (!is_string($reserved) || !preg_match('/^acct_[A-Za-z0-9]+$/D', $reserved)) return [];
            $accounts = [$reserved];
            $hashes = [];
            foreach ($pins as $id => $pin) {
                if (!in_array($id, [20, 26, 39], true) || !is_array($pin)
                    || !is_string($pin['account'] ?? null) || !preg_match('/^acct_[A-Za-z0-9]+$/D', $pin['account'])
                    || !is_string($pin['pk_sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $pin['pk_sha256'])
                    || in_array($pin['account'], $accounts, true) || in_array($pin['pk_sha256'], $hashes, true)) return [];
                $accounts[] = $pin['account'];
                $hashes[] = $pin['pk_sha256'];
            }
            $pin = $pins[$shop];
            $host = StorefrontTenant::domain();
            if (config('ra_stripe.mode') !== 'live' || !config('ra_stripe.website_checkout')
                || !config('ra_postcode.collection_payment_enabled') || TestCopy::is($shop)
                || !RaLocalPostcodeLookup::enabledFor($shop) || !RaCollectionRollout::eligible($shop)
                || !$this->stripe->creationAvailable($shop)) return [];
            $eligible = $this->methods->eligible($shop, $workflow);
            if (!in_array('card', $eligible, true)) return [];
            $pk = DB::table('ra_stripe_settings')->where('ra_shop_id', $shop)->where('mode', 'live')
                ->where('enabled', true)->sole(['publishable_key'])->publishable_key;
            if (!hash_equals($pin['pk_sha256'], hash('sha256', $pk))
                || DB::table('ra_stripe_settings')->where('mode', 'live')->where('ra_shop_id', '<>', $shop)
                    ->where('publishable_key', $pk)->exists()) return [];
            $client = $this->stripe->clientForShop($shop, 'live');
            $account = $client->accounts->retrieve();
            if ($account->id !== $pin['account'] || $account->country !== 'GB' || $account->charges_enabled !== true
                || ($account->capabilities->card_payments ?? null) !== 'active') return [];
            $out = ['card'];
            if (!array_intersect($eligible, ['apple_pay', 'google_pay'])) return $out;
            try {
                $wallets = app(RaWebsiteWallets::class);
                $row = $wallets->row($shop);
                if (!$row || !$wallets->configFor($shop)) return $out;
                $domains = $client->paymentMethodDomains->all(['domain_name'=>$host, 'enabled'=>true, 'limit'=>10],
                    ['stripe_version'=>RaInlineRepairCheckout::API]);
                $active = RaInlineRepairCheckout::activeWallets($domains->data, $host, $eligible, true);
                if ($row->apple_pay && $active['applePay']) $out[] = 'apple_pay';
                if ($row->google_pay && $active['googlePay']) $out[] = 'google_pay';
            } catch (\Throwable) { return ['card']; }
            return $out;
        } catch (\Throwable) { return []; }
    }
}
