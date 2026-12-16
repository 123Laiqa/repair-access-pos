<?php

namespace App\Services\Terminals;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Staging stand-in for Dojo (RA_DOJO_SIMULATE=true). Nothing leaves the server and no card is charged.
 * The second status check finishes the payment. Amounts ending in 13p are declined; amounts ending in 42p ask for a
 * signature check first.
 */
final class SimulatedDojoClient implements DojoClient
{
    private function key(string $id): string
    {
        return 'ra_dojo_sim:'.$id;
    }

    public function terminals(array $s): array
    {
        return [['id' => $s['terminal_id'] ?? 'tm_sim_1', 'name' => 'Simulated Dojo Go', 'status' => 'Available']];
    }

    public function createIntent(array $s, int $amount, string $reference): string
    {
        $id = 'pi_sim_'.Str::lower(Str::random(20));
        Cache::put($this->key($id), ['status' => 'Created', 'amount' => $amount, 'currency' => 'GBP'], 3600);
        return $id;
    }

    public function createSession(array $s, string $intentId): string
    {
        $id = 'ts_sim_'.Str::lower(Str::random(20));
        Cache::put($this->key($id), ['status' => 'InitiateRequested', 'intent' => $intentId, 'checks' => 0], 3600);
        return $id;
    }

    public function sessionStatus(array $s, string $sessionId): ?string
    {
        $session = Cache::get($this->key($sessionId));
        if (!$session) return null;
        $intent = Cache::get($this->key($session['intent']));
        if (in_array($session['status'], ['InitiateRequested', 'Initiated'], true)) {
            $session['checks']++;
            if ($session['checks'] >= 2) {
                $pence = $intent['amount'] % 100;
                $session['status'] = match ($pence) { 13 => 'Declined', 42 => 'SignatureVerificationRequired', default => 'Captured' };
            } else {
                $session['status'] = 'Initiated';
            }
        }
        if ($session['status'] === 'Captured' && $intent['status'] !== 'Captured') {
            $intent['status'] = 'Captured';
            Cache::put($this->key($session['intent']), $intent, 3600);
        }
        Cache::put($this->key($sessionId), $session, 3600);
        return $session['status'];
    }

    public function intent(array $s, string $intentId): ?array
    {
        return Cache::get($this->key($intentId));
    }

    public function cancel(array $s, string $sessionId): bool
    {
        $session = Cache::get($this->key($sessionId));
        if (!$session || !in_array($session['status'], ['InitiateRequested', 'Initiated'], true)) return false;
        $session['status'] = 'Canceled';
        Cache::put($this->key($sessionId), $session, 3600);
        return true;
    }

    public function signature(array $s, string $sessionId, bool $accepted): bool
    {
        $session = Cache::get($this->key($sessionId));
        if (!$session || $session['status'] !== 'SignatureVerificationRequired') return false;
        $session['status'] = $accepted ? 'Captured' : 'Canceled';
        Cache::put($this->key($sessionId), $session, 3600);
        if ($accepted) {
            $intent = Cache::get($this->key($session['intent']));
            $intent['status'] = 'Captured';
            Cache::put($this->key($session['intent']), $intent, 3600);
        }
        return true;
    }
}
