<?php

namespace App\Services\Accounting;

interface AccountingProvider
{
    /** Organisations the authorised user can choose from: [['id' => ..., 'name' => ...]]. */
    public function organisations(): array;

    /**
     * Posts one daily summary. The idempotency key is stable for the same day, branch and content, so a retry
     * after a timeout returns the original reference instead of posting twice. Returns the provider reference.
     */
    public function post(string $organisationId, array $payload, string $idempotencyKey): string;
}
