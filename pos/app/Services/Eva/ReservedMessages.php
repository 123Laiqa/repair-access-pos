<?php

namespace App\Services\Eva;

/**
 * Test binding only. The shared guard must reserve from the CRM allowance and
 * shop cap before dispatch, reconcile usage once and retain uncertain holds.
 * No API key or model selection crosses this boundary.
 */
interface ReservedMessages
{
    public function messages(int $shop, string $requestId, array $payload): array;
}
