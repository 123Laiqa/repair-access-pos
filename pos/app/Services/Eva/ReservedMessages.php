<?php

namespace App\Services\Eva;

/** Synthetic transport only. ServiceDraft owns the shared reservation and settlement. */
interface ReservedMessages
{
    public function messages(int $shop, string $requestId, array $payload): array;
}
