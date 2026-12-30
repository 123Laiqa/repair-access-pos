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
        return $this->keyPrint($enc);
    }

    private function keyPrint(?string $encrypted):?string
    {
        try { return $encrypted ? hash_hmac('sha256', Crypt::decryptString($encrypted), (string) config('app.key')) : null; } catch (\Throwable) { return null; }
    }

    /** Provider wallet needs to stay on if an explicitly enabled card workflow needs it. */
    public function configuredWallets(int $shop):array
    {
        $methods=app(RaPaymentMethods::class);$flags=$methods->shopSwitches($shop,$this->mode());$flows=$methods->workflowMatrix($shop);
        $out=[];
        foreach(self::WALLETS as $method=>$label) $out[$method]=$flags['card'] && $flags[$method]
            && (($flows['repair']['card'] && $flows['repair'][$method]) || ($flows['buy']['card'] && $flows['buy'][$method]));
        return $out;
    }

    /** False for held merchants; no provider call. Repair-only card permission is sufficient. */
    public function canSync(int $shop):bool
    {
        if (!self::enabled()) return false;
        if (RaTestwebPaymentReview::ownerConfigScope($shop,$this->mode()))
            return RaTestwebPaymentReview::savedPin($shop)!==null && $this->stripe->creationAvailable($shop);
        return app(RaStorefrontOnlinePay::class)->available($shop);
    }

    /** The Stripe setting to use for a payment, or null for the shop's usual Stripe settings. */
    public function configFor(int $shop): ?string
    {
        $row = $this->row($shop);
        return $row && ($p = $this->print($shop)) !== null && hash_equals($row->key_print, $p) ? $row->config_id : null;
    }

    /** Stripe is asked first; if it says no, nothing is associated locally.
     * Enrolled live shops keep their explicit Repair/Buy matrix untouched.
     */
    public function save(int $shop, bool $apple, bool $google, ?int $actor = null): void
    {
        if (!self::enabled()) abort(404);
        $review=RaTestwebPaymentReview::ownerConfigScope($shop,$this->mode());
        if ($review && !RaTestwebPaymentReview::savedPin($shop)) {
            throw ValidationException::withMessages(['wallets'=>'Confirm the correct live Stripe merchant before changing wallet settings.']);
        }
        if (!$this->canSync($shop)) throw ValidationException::withMessages(['wallets'=>'Switch on card payments for your website first.']);
        if ($review) {
            $want=$this->configuredWallets($shop);$apple=$want['apple_pay'];$google=$want['google_pay'];
        }
        $config=$this->push($shop,$apple,$google,$review);
        DB::transaction(function () use ($shop, $apple, $google, $actor, $config, $review) {
            $this->persist($shop,$config,$apple,$google);
            if (!$review) {
                foreach (['apple_pay' => $apple, 'google_pay' => $google] as $m => $on) {
                    if ($on) DB::table('ra_payment_method_settings')->updateOrInsert(['ra_shop_id' => $shop, 'mode' => $this->mode(), 'method' => $m], ['enabled' => true, 'updated_at' => now()]);
                    DB::table('ra_workflow_payment_methods')->updateOrInsert(['ra_shop_id' => $shop, 'workflow' => 'buy', 'method' => $m], ['allowed' => $on, 'updated_at' => now()]);
                }
            }
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'website.wallets_saved',
                'details' => json_encode(['mode' => $this->mode(), 'apple_pay' => $apple, 'google_pay' => $google]), 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /** Copies the shop's current Stripe settings again. Enrolled shops derive desired wallets from explicit workflows. */
    public function refresh(int $shop): bool
    {
        if (!$row = $this->row($shop)) return false;
        if ($this->configFor($shop) === null) return false;
        $review=RaTestwebPaymentReview::ownerConfigScope($shop,$this->mode());
        if ($review && !$this->canSync($shop)) return false;
        $want=$review?$this->configuredWallets($shop):['apple_pay'=>(bool)$row->apple_pay,'google_pay'=>(bool)$row->google_pay];
        $config=$this->push($shop,$want['apple_pay'],$want['google_pay'],$review);
        DB::transaction(fn()=>$this->persist($shop,$config,$want['apple_pay'],$want['google_pay']));
        return true;
    }

    /** Bind the result to the exact credential snapshot used for the provider call. */
    private function persist(int $shop,array $config,bool $apple,bool $google):void
    {
        $row=DB::table('ra_stripe_settings')->where('ra_shop_id',$shop)->where('mode',$this->mode())->lockForUpdate()->first();
        $print=$row?$this->keyPrint($row->secret_key_encrypted):null;
        if (!$print || !hash_equals($config['before'],$print) || $config['review']!==RaTestwebPaymentReview::ownerConfigScope($shop,$this->mode()) || ($config['review']
            && ($config['pin']!==RaTestwebPaymentReview::savedPin($shop)
                || $this->configuredWallets($shop)!==['apple_pay'=>$apple,'google_pay'=>$google])))
            throw ValidationException::withMessages(['wallets'=>'The Stripe keys, merchant review or wallet workflow settings changed. Review them again.']);
        DB::table('ra_website_wallets')->updateOrInsert(['ra_shop_id' => $shop, 'mode' => $this->mode()],
            ['config_id' => $config['id'], 'key_print' => $config['before'], 'apple_pay' => $apple, 'google_pay' => $google,
                'synced_at' => now(), 'updated_at' => now(), 'created_at' => now()]);
    }

    private function push(int $shop, bool $apple, bool $google,bool $review): array
    {
        $want = ['apple_pay' => $apple, 'google_pay' => $google];
        $pin=$review?RaTestwebPaymentReview::savedPin($shop):null;
        $before=$this->print($shop);
        if (!$before || ($review && !$pin)) throw ValidationException::withMessages(['wallets'=>'Confirm the correct live Stripe merchant before changing wallet settings.']);
        $id=$this->configFor($shop);
        try {
            $client = $this->stripe->clientForShop($shop, $this->mode());
            if ($review && (!RaTestwebPaymentReview::matchesReviewedCardAccount($pin,$client->accounts->retrieve())
                || $pin!==RaTestwebPaymentReview::savedPin($shop))) {
                throw ValidationException::withMessages(['wallets'=>'The saved Stripe account does not match the confirmed merchant. Review the keys before changing wallets.']);
            }
            $params = $this->copyOfUsual($client);
            foreach ($want as $m => $on) $params[$m] = ['display_preference' => ['preference' => $on ? 'on' : 'off']];
            if ($before!==$this->print($shop) || ($review && $pin!==RaTestwebPaymentReview::savedPin($shop)))
                throw ValidationException::withMessages(['wallets'=>'Your Stripe settings changed. Review the saved merchant again.']);
            $c = $id !== null ? $client->paymentMethodConfigurations->update($id, ['active' => true] + $params)
                : $client->paymentMethodConfigurations->create(['name' => 'Website (Repair Access)'] + $params);
        } catch (ApiErrorException $e) {
            report($e);
            throw ValidationException::withMessages(['wallets' => 'Stripe didn\'t accept the change, so nothing was changed. Try again in a few minutes.']);
        }
        foreach ($want as $m => $on) {
            if ((($c->{$m}->display_preference->value ?? 'off') === 'on') !== $on)
                throw ValidationException::withMessages(['wallets' => 'Stripe didn\'t switch '.self::WALLETS[$m].' '.($on ? 'on' : 'off').'. Check '.self::WALLETS[$m].' under Payment methods in your Stripe account.']);
        }
        if (!is_string($c->id) || !$c->active) throw ValidationException::withMessages(['wallets' => 'Stripe didn\'t accept the change, so nothing was changed.']);
        return ['id'=>$c->id,'before'=>$before,'review'=>$review,'pin'=>$pin];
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
