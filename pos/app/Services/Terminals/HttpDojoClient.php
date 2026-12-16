<?php

namespace App\Services\Terminals;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Dojo Pay at Counter over HTTPS. The API key decides whether calls go to Dojo's sandbox or live. */
final class HttpDojoClient implements DojoClient
{
    private function http(array $s): PendingRequest
    {
        $sandbox = !empty($s['sandbox']);
        $house = $sandbox ? config('ra_dojo.sandbox_software_house_id') : config('ra_dojo.software_house_id');
        $reseller = $sandbox ? config('ra_dojo.sandbox_reseller_id') : config('ra_dojo.reseller_id');
        if (!$house || !$reseller) {
            throw ValidationException::withMessages(['terminal' => 'Dojo has not issued Repair Access its live software house ID yet. Use test mode for now.']);
        }
        return Http::withHeaders(['Authorization' => 'Basic '.$s['api_key'], 'version' => config('ra_dojo.version'),
            'software-house-id' => $house, 'reseller-id' => $reseller])
            ->acceptJson()->asJson()->timeout(20)->withoutRedirecting()->baseUrl(config('ra_dojo.api'));
    }

    public function terminals(array $s): array
    {
        $r = $this->http($s)->get('/terminals');
        if (!$r->successful()) throw ValidationException::withMessages(['terminal' => 'Dojo did not accept these details (HTTP '.$r->status().').']);
        $items = $r->json('terminals') ?? $r->json();
        return array_values(array_map(fn ($t) => ['id' => (string) ($t['id'] ?? ''), 'name' => (string) ($t['name'] ?? $t['tid'] ?? ''),
            'status' => (string) ($t['status'] ?? '')], is_array($items) ? array_filter($items, 'is_array') : []));
    }

    public function createIntent(array $s, int $amount, string $reference): string
    {
        $r = $this->http($s)->post('/payment-intents', ['amount' => ['value' => $amount, 'currencyCode' => 'GBP'],
            'reference' => $reference, 'description' => 'Repair Access sale '.$reference, 'captureMode' => 'Auto']);
        if (!$r->successful() || !is_string($r->json('id'))) {
            throw ValidationException::withMessages(['terminal' => 'Dojo did not accept the payment (HTTP '.$r->status().').']);
        }
        return $r->json('id');
    }

    public function createSession(array $s, string $intentId): string
    {
        $r = $this->http($s)->post('/terminal-sessions', ['terminalId' => $s['terminal_id'],
            'details' => ['sessionType' => 'Sale', 'sale' => ['paymentIntentId' => $intentId]]]);
        if (!$r->successful() || !is_string($r->json('id'))) {
            throw ValidationException::withMessages(['terminal' => 'The Dojo terminal did not accept the payment (HTTP '.$r->status().'). Check it is switched on and online.']);
        }
        return $r->json('id');
    }

    public function sessionStatus(array $s, string $sessionId): ?string
    {
        $r = $this->http($s)->get('/terminal-sessions/'.rawurlencode($sessionId));
        return $r->successful() && is_string($r->json('status')) ? $r->json('status') : null;
    }

    public function intent(array $s, string $intentId): ?array
    {
        $r = $this->http($s)->get('/payment-intents/'.rawurlencode($intentId));
        if (!$r->successful()) return null;
        return ['status' => (string) $r->json('status'), 'amount' => (int) $r->json('amount.value'),
            'currency' => strtoupper((string) $r->json('amount.currencyCode'))];
    }

    public function cancel(array $s, string $sessionId): bool
    {
        return $this->http($s)->put('/terminal-sessions/'.rawurlencode($sessionId).'/cancel')->successful();
    }

    public function signature(array $s, string $sessionId, bool $accepted): bool
    {
        return $this->http($s)->put('/terminal-sessions/'.rawurlencode($sessionId).'/signature', ['accepted' => $accepted])->successful();
    }
}
