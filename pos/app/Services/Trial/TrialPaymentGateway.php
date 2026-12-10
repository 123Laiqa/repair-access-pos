<?php

namespace App\Services\Trial;

/**
 * Saves a payment method for a trial. Never charges: the first charge is a later,
 * separately approved billing run. Implementations: Stripe TEST mode, or simulated.
 */
interface TrialPaymentGateway
{
    public function name(): string;

    /** @return array{ref:string,url:string} where to send the owner to add a payment method */
    public function start(object $signup, string $returnUrl, string $cancelUrl): array;

    /**
     * Ask the provider whether the step finished. Returns null while it is not complete.
     * @return array{event:string,method:string,label:string}|null
     */
    public function confirm(object $signup, string $ref): ?array;
}
