<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Apple Pay and Google Pay switches for a shop's retail website (owner, 22 Dec 2026).
 *
 * The website sends customers to Stripe's own payment page on the shop's Stripe account. That page follows a "payment method
 * configuration" in the account, so the switch is kept as one: a copy of the shop's usual Stripe settings with the two wallets
 * set as the shop chose. The shop's usual Stripe settings are only read, never changed. Shops that have not saved a choice
 * keep today's behaviour (Stripe Dashboard decides).
 *
 * No domain check is needed: the wallet buttons are on checkout.stripe.com, not on the shop's website. Registering a domain is
 * for payment buttons placed on the shop's own pages (Stripe Elements), which we don't use.
 */
class RaWebsiteWallets
{
    public const WALLETS = ['apple_pay' => 'Apple Pay', 'google_pay' => 'Google Pay'];

    public function __construct(private RaStripePaymentService $stripe) {}

    public static function enabled(): bool
    {
        return (bool) config('ra_stripe.website_wallets') && Schema::hasTable('ra_website_wallets');
    }

    private function mode(): string
    {
        return (string) config('ra_stripe.mode', 'test');
    }

    public function row(int $shop): ?object
    {
        return self::enabled() ? DB::table('ra_website_wallets')->where('ra_shop_id', $shop)->where('mode', $this->mode())->first() : null;
    }

    /** Changes when the shop saves a different Stripe key, because the setting lives in the old account. */
    private function print(int $shop): ?string
    {
        $enc = DB::table('ra_stripe_settings')->where('ra_shop_id', $shop)->where('mode', $this->mode())->value('secret_key_encrypted');
        try { return $enc ? hash_hmac('sha256', Crypt::decryptString($enc), (string) config('app.key')) : null; } catch (\Throwable) { return null; }
    }

    /** The Stripe setting to use for a payment, or null for the shop's usual Stripe settings. */
    public function configFor(int $shop): ?string
    {
        $row = $this->row($shop);
        return $row && ($p = $this->print($shop)) !== null && hash_equals($row->key_print, $p) ? $row->config_id : null;
    }

    /** Stripe is asked first; if it says no, nothing is saved here. */
    public function save(int $shop, bool $apple, bool $google, ?int $actor = null): void
    {
        if (!self::enabled()) abort(404);
        if (RaTestwebPaymentReview::ownerConfigScope($shop,$this->mode()) && !RaTestwebPaymentReview::savedPin($shop)) {
            throw ValidationException::withMessages(['wallets'=>'Confirm the correct live Stripe merchant before changing wallet settings.']);
        }
        if (!app(RaStorefrontOnlinePay::class)->available($shop)) {
            throw ValidationException::withMessages(['wallets' => 'Switch on card payments for your website first.']);
        }
        $this->push($shop, $apple, $google);
        DB::transaction(function () use ($shop, $apple, $google, $actor) {
            foreach (['apple_pay' => $apple, 'google_pay' => $google] as $m => $on) {
                if ($on) DB::table('ra_payment_method_settings')->updateOrInsert(['ra_shop_id' => $shop, 'mode' => $this->mode(), 'method' => $m], ['enabled' => true, 'updated_at' => now()]);
                DB::table('ra_workflow_payment_methods')->updateOrInsert(['ra_shop_id' => $shop, 'workflow' => 'buy', 'method' => $m], ['allowed' => $on, 'updated_at' => now()]);
            }
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'website.wallets_saved',
                'details' => json_encode(['mode' => $this->mode(), 'apple_pay' => $apple, 'google_pay' => $google]), 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** Copies the shop's current Stripe settings again, so a method switched on or off in Stripe is followed. Keeps the shop's choice. */
    public function refresh(int $shop): bool
    {
        if (!$row = $this->row($shop)) return false;
        if (RaTestwebPaymentReview::ownerConfigScope($shop,$this->mode()) && !RaTestwebPaymentReview::savedPin($shop)) return false;
        if ($this->configFor($shop) === null) return false; // another Stripe account now: the shop has to choose again
        $this->push($shop, (bool) $row->apple_pay, (bool) $row->google_pay);
        return true;
    }

    private function push(int $shop, bool $apple, bool $google): void
    {
        $want = ['apple_pay' => $apple, 'google_pay' => $google];
        $review=RaTestwebPaymentReview::ownerConfigScope($shop,$this->mode());
        $pin=$review?RaTestwebPaymentReview::savedPin($shop):null;
        $before=$review?$this->print($shop):null;
        if ($review && (!$pin||!$before)) throw ValidationException::withMessages(['wallets'=>'Confirm the correct live Stripe merchant before changing wallet settings.']);
        try {
            $client = $this->stripe->clientForShop($shop, $this->mode());
            if ($review && (!RaTestwebPaymentReview::matchesReviewedCardAccount($pin,$client->accounts->retrieve())
                || $pin!==RaTestwebPaymentReview::savedPin($shop) || $before!==$this->print($shop))) {
                throw ValidationException::withMessages(['wallets'=>'The saved Stripe account does not match the confirmed merchant. Review the keys before changing wallets.']);
            }
            $params = $this->copyOfUsual($client);
            foreach ($want as $m => $on) $params[$m] = ['display_preference' => ['preference' => $on ? 'on' : 'off']];
            $id = $this->configFor($shop);
            $c = $id !== null ? $client->paymentMethodConfigurations->update($id, ['active' => true] + $params)
                : $client->paymentMethodConfigurations->create(['name' => 'Website (Repair Access)'] + $params);
        } catch (ApiErrorException $e) {
            report($e);
            throw ValidationException::withMessages(['wallets' => 'Stripe didn\'t accept the change, so nothing was changed. Try again in a few minutes.']);
        }
        // Believe Stripe's answer, not our request.
        foreach ($want as $m => $on) {
            if ((($c->{$m}->display_preference->value ?? 'off') === 'on') !== $on)
                throw ValidationException::withMessages(['wallets' => 'Stripe didn\'t switch '.self::WALLETS[$m].' '.($on ? 'on' : 'off').'. Check '.self::WALLETS[$m].' under Payment methods in your Stripe account.']);
        }
        if (!is_string($c->id) || !$c->active) throw ValidationException::withMessages(['wallets' => 'Stripe didn\'t accept the change, so nothing was changed.']);
        DB::table('ra_website_wallets')->updateOrInsert(['ra_shop_id' => $shop, 'mode' => $this->mode()],
            ['config_id' => $c->id, 'key_print' => (string) $this->print($shop), 'apple_pay' => $apple, 'google_pay' => $google, 'synced_at' => now(), 'updated_at' => now(), 'created_at' => now()]);
    }

    /** Every method of the shop's usual Stripe settings with its on or off. */
    private function copyOfUsual(StripeClient $client): array
    {
        $usual = null;
        foreach ($client->paymentMethodConfigurations->all(['limit' => 100])->data as $c) if ($c->is_default && !($c->application ?? null)) { $usual = $c; break; }
        if (!$usual) throw ValidationException::withMessages(['wallets' => 'Open Payment methods in your Stripe account once, then try again here.']);
        $out = [];
        foreach ($usual->toArray() as $m => $v) {
            $p = is_array($v) ? ($v['display_preference']['value'] ?? null) : null;
            if (in_array($p, ['on', 'off'], true)) $out[$m] = ['display_preference' => ['preference' => $p]];
        }
        return $out;
    }
}
