<?php

namespace App\Services\Trial;

/** Refunds one plan payment. $key is an idempotency key: the same key never refunds twice at the provider. */
interface PlanRefundGateway
{
    /** @return array{status:'succeeded'|'failed',ref:?string,error:?string} */
    public function refund(object $plan, string $paymentRef, int $pence, string $key): array;
}
