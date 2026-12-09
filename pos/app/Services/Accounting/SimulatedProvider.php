<?php

namespace App\Services\Accounting;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Staging stand-in for Xero/QuickBooks. Stores postings locally and honours idempotency keys like the real APIs. */
class SimulatedProvider implements AccountingProvider
{
    /** Set to an error message to make the next posts fail (tests and staging demos). */
    public static ?string $failWith = null;

    public function organisations(): array
    {
        return config('ra_accounting.simulated_organisations', []);
    }

    public function post(string $organisationId, array $payload, string $idempotencyKey): string
    {
        if (! collect($this->organisations())->contains('id', $organisationId)) throw new RuntimeException('Organisation not found.');
        if (self::$failWith) throw new RuntimeException(self::$failWith);
        $existing = DB::table('ra_accounting_simulated_postings')->where('idempotency_key', $idempotencyKey)->value('reference');
        if ($existing) return $existing;
        $ref = 'SIM-' . strtoupper(substr(hash('sha256', $idempotencyKey), 0, 10));
        DB::table('ra_accounting_simulated_postings')->insert(['organisation_id' => $organisationId, 'idempotency_key' => $idempotencyKey, 'reference' => $ref,
            'payload' => json_encode($payload), 'created_at' => now(), 'updated_at' => now()]);

        return $ref;
    }
}
