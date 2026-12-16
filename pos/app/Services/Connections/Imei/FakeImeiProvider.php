<?php

namespace App\Services\Connections\Imei;

/** Test double: never calls anyone. The 14th digit decides the answer, so staff can try every outcome on staging. */
final class FakeImeiProvider implements ImeiProvider
{
    public function name(): string
    {
        return 'test';
    }

    public function check(string $imei): array
    {
        $result = match ($imei[13]) { '9' => 'blacklisted', '8' => 'finance_owed', '7' => 'unknown', '6' => 'error', default => 'clear' };
        return ['result' => $result, 'reference' => $result === 'error' ? null : 'TEST-'.substr(hash('sha256', $imei), 0, 10),
            'details' => ['note' => 'Test result, not a real check.', 'make_model' => 'Test device']];
    }
}
