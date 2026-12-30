<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;

/**
 * One "Switch on card payments" button for the shop's own website (owner, 23 Dec 2026). Only the shop's owner presses it.
 *
 * It does in one step what took two pages: switches on online checkout for the saved Stripe keys, and Card for Buy.
 * Stripe is asked first (read-only) if the account can take payments. No payment is taken and no price is changed.
 * Switching off stops new website card payments only; payments already taken, and links from the POS, are untouched.
 */
class RaCardPaymentsSwitch
{
    public function __construct(private RaStripePaymentService $stripe, private RaPaymentMethods $methods, private RaStorefrontOnlinePay $online) {}

    /** @return array{state:string,mode:string,problems:array<int,string>} state: on, ready, review, keys (connect Stripe first) or unavailable */
    public function state(int $shop): array
    {
        $mode = $this->methods->mode($shop);
        $out = fn (string $s, array $p = []) => ['state' => $s, 'mode' => $mode, 'problems' => $p];
        if (!config('ra_stripe.website_checkout') || !config('ra_stripe.checkout_enabled') || !config('ra_financial.actions_enabled')) return $out('unavailable');
        $r = $this->stripe->localReadiness($shop, $mode);
        if (RaTestwebPaymentReview::ownerConfigScope($shop,$mode) && $r['credentials']['publishable_key']==='saved'
            && $r['credentials']['secret_key']==='saved' && !RaTestwebPaymentReview::savedPin($shop)) return $out('review');
        if (RaTestwebPaymentReview::ownerConfigScope($shop,$mode)) {
            $flags=$this->methods->shopSwitches($shop,$mode);
            $matrix=$this->methods->workflowMatrix($shop);
            if ($r['available'] && $flags['card'] && $matrix['buy']['card']) return $out('on');
        } elseif ($this->online->available($shop)) return $out('on');
        if ($r['can_enable']) return $out('ready');
        $c = $r['credentials'];
        if ($c['publishable_key'] === 'missing' || $c['secret_key'] === 'missing') return $out('keys');
        // Keys are fine, so what blocks it is on our side: nothing the shop can fix.
        if ($c['publishable_key'] === 'saved' && $c['secret_key'] === 'saved' && in_array($c['webhook_secret'], ['saved', 'missing'], true)) return $out('unavailable');
        return $out('keys', array_values(array_filter($r['activation_blockers'], fn ($b) => preg_match('/^(Publishable key|Secret key|Webhook signing secret) /', $b))));
    }

    public function on(int $shop, int $actor): void
    {
        $s = $this->state($shop);
        if ($s['state'] === 'on') return;
        if ($s['state'] === 'review') self::stop('Confirm your correct live merchant in Stripe Settings before switching on website card payments.');
        if ($s['state'] !== 'ready') self::stop($s['state'] === 'keys' ? 'Connect your Stripe account first.' : 'Card payments aren\'t available yet.');
        $review=RaTestwebPaymentReview::ownerConfigScope($shop,$s['mode']);
        $pin=$review?RaTestwebPaymentReview::savedPin($shop):null;
        $before=$review?DB::table('ra_stripe_settings')->where('ra_shop_id',$shop)->where('mode',$s['mode'])->first():null;
        if ($review && (!$pin || !$before)) self::stop('Confirm your live merchant before switching on card payments.');
        try {
            $account = $this->stripe->clientForShop($shop, $s['mode'])->accounts->retrieve();
        } catch (ApiErrorException $e) {
            report($e);
            self::stop('Stripe didn\'t accept your saved keys, so nothing was switched on. Check the keys on the Stripe settings page, then try again.');
        }
        if ($review && !RaTestwebPaymentReview::matchesReviewedCardAccount($pin,$account))
            self::stop('Your Stripe account does not match the confirmed merchant or card capability. Review the saved live keys again.');
        if (!$account->charges_enabled) self::stop('Your Stripe account can\'t take payments yet, so nothing was switched on. Sign in to Stripe and finish the steps it asks for, then try again.');
        DB::transaction(function () use ($shop, $actor, $s, $review, $pin, $before) {
            $row = DB::table('ra_stripe_settings')->where('ra_shop_id', $shop)->where('mode', $s['mode'])->lockForUpdate()->first();
            if (!$row || !$this->stripe->localReadiness($shop, $s['mode'], $row)['can_enable']
                || ($review && ($before->publishable_key!==$row->publishable_key || $before->secret_key_encrypted!==$row->secret_key_encrypted
                    || $pin!==RaTestwebPaymentReview::savedPin($shop)))) self::stop('Your Stripe settings just changed. Please try again.');
            DB::table('ra_stripe_settings')->where('id', $row->id)->update(['enabled' => true, 'updated_at' => now()]);
            DB::table('ra_payment_method_settings')->updateOrInsert(['ra_shop_id' => $shop, 'mode' => $s['mode'], 'method' => 'card'], ['enabled' => true, 'updated_at' => now()]);
            DB::table('ra_workflow_payment_methods')->updateOrInsert(['ra_shop_id' => $shop, 'workflow' => 'buy', 'method' => 'card'], ['allowed' => true, 'updated_at' => now()]);
            self::log($shop, $actor, $s['mode'], true);
        }, 3);
    }

    public function off(int $shop, int $actor): void
    {
        DB::transaction(function () use ($shop, $actor) {
            DB::table('ra_workflow_payment_methods')->where('ra_shop_id', $shop)->where('workflow', 'buy')
                ->whereIn('method', RaPaymentMethods::STRIPE_METHODS)->update(['allowed' => false, 'updated_at' => now()]);
            self::log($shop, $actor, $this->methods->mode($shop), false);
        }, 3);
    }

    private static function log(int $shop, int $actor, string $mode, bool $on): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'website.card_payments_switched',
            'details' => json_encode(['mode' => $mode, 'on' => $on]), 'created_at' => now(), 'updated_at' => now()]);
    }

    private static function stop(string $why): never
    {
        throw ValidationException::withMessages(['card_payments' => $why]);
    }
}
