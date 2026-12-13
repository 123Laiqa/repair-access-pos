<?php

namespace App\Services\Trial;

/** Takes one monthly plan payment from a saved card, off-session. */
interface PlanChargeGateway
{
    /**
     * $key is an idempotency key: the same key never charges twice at the provider.
     * @return array{status:'succeeded'|'failed'|'requires_action',ref:?string,error:?string}
     */
    public function charge(object $plan, int $pence, string $key): array;
}
