<?php

namespace App\Services\Trial;

/** Staging only: plans saved with the built-in test card. Nothing leaves the server. */
final class SimulatedPlanCharger implements PlanChargeGateway
{
    public function charge(object $plan, int $pence, string $key): array
    {
        return ['status' => 'succeeded', 'ref' => 'sim_pi_'.substr(hash('sha256', $key), 0, 20), 'error' => null];
    }
}
