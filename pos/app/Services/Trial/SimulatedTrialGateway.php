<?php

namespace App\Services\Trial;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Built-in test card for staging when no Stripe TEST key is configured. Nothing leaves
 * the server. Only the documented test number 4242 4242 4242 4242 is accepted.
 */
final class SimulatedTrialGateway implements TrialPaymentGateway
{
    public const TEST_CARD = '4242424242424242';

    public function name(): string { return 'simulated'; }

    public function start(object $signup, string $returnUrl, string $cancelUrl): array
    {
        $ref = 'sim_'.Str::random(24);
        return ['ref' => $ref, 'url' => route('ra.trial.simulated', ['signup' => $signup->public_id, 'ref' => $ref])];
    }

    /** The simulated card form records completion as a trial event keyed by the ref. */
    public function confirm(object $signup, string $ref): ?array
    {
        if (!str_starts_with($ref, 'sim_') || $signup->payment_ref !== $ref) return null;
        $done = DB::table('ra_trial_events')->where('ra_trial_signup_id', $signup->id)->where('event_key', 'simcard:'.$ref)->exists();
        return $done ? ['event' => 'simulated:'.$ref, 'method' => 'pm_sim_'.substr(hash('sha256', $ref), 0, 16), 'label' => 'Test card ending 4242'] : null;
    }
}
