<?php

namespace App\Services\Connections\Imei;

interface ImeiProvider
{
    public function name(): string;

    /** @return array{result: string, reference: ?string, details: array} result is clear, blacklisted, finance_owed, unknown or error */
    public function check(string $imei): array;
}
