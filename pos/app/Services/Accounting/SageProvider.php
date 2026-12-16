<?php

namespace App\Services\Accounting;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Sage Accounting (UK) provider. A day is posted as one sales invoice to a "Repair Access POS sales" customer,
 * with a customer receipt per payment method allocated to it; refunds as a sales credit note and customer refunds.
 * Sage has no idempotency keys, so each document carries a fixed reference and the posting key in its notes:
 * a retry finds what was already created that day and only adds what is missing.
 */
class SageProvider implements AccountingProvider
{
    private ?string $contactId = null;
    private array $creds = [];

    public function __construct(private ?object $conn = null)
    {
        if ($conn && $conn->credentials) $this->creds = json_decode(Crypt::decryptString($conn->credentials), true) ?: [];
    }

    public static function available(): bool
    {
        return (bool) config('ra_sage.enabled') && filled(config('ra_sage.client_id')) && filled(config('ra_sage.client_secret'));
    }

    public static function authUrl(string $state, string $redirect): string
    {
        return config('ra_sage.auth_url') . '&' . http_build_query(['response_type' => 'code', 'client_id' => config('ra_sage.client_id'),
            'redirect_uri' => $redirect, 'scope' => 'full_access', 'state' => $state]);
    }

    /** Exchanges a sign-in code for tokens. */
    public static function exchange(string $code, string $redirect): array
    {
        return self::tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect]);
    }

    /** Businesses this Sage login can use: [['id' => ..., 'name' => ...]]. */
    public static function businessesFor(string $accessToken): array
    {
        $r = Http::withToken($accessToken)->acceptJson()->timeout(20)->withoutRedirecting()->get(config('ra_sage.api') . '/businesses');
        if (! $r->successful()) throw new RuntimeException('Sage did not return your businesses (HTTP ' . $r->status() . ').');
        $list = $r->json('$items') ?? $r->json();

        return collect(is_array($list) ? $list : [])->filter(fn ($b) => is_array($b) && filled($b['id'] ?? null))
            ->map(fn ($b) => ['id' => (string) $b['id'], 'name' => (string) ($b['name'] ?? $b['displayed_as'] ?? $b['id'])])->values()->all();
    }

    public static function revoke(array $creds): void
    {
        if (empty($creds['refresh_token'])) return;
        try {
            Http::asForm()->timeout(10)->withoutRedirecting()->post(config('ra_sage.revoke_url'), ['client_id' => config('ra_sage.client_id'),
                'client_secret' => config('ra_sage.client_secret'), 'token' => $creds['refresh_token']]);
        } catch (\Throwable) {
            // Best effort: the tokens are deleted here either way.
        }
    }

    private static function tokenRequest(array $form): array
    {
        $r = Http::asForm()->acceptJson()->timeout(20)->withoutRedirecting()->post(config('ra_sage.token_url'), $form + [
            'client_id' => config('ra_sage.client_id'), 'client_secret' => config('ra_sage.client_secret')]);
        if (! $r->successful() || ! $r->json('access_token')) {
            throw new RuntimeException($r->json('error') === 'invalid_grant' ? 'invalid_grant' : 'Sage sign-in failed (HTTP ' . $r->status() . ').');
        }

        return ['access_token' => $r->json('access_token'), 'refresh_token' => $r->json('refresh_token'),
            'expires_at' => now()->addSeconds(max(60, (int) $r->json('expires_in', 300)))->getTimestamp()];
    }

    public function organisations(): array
    {
        return self::businessesFor($this->token());
    }

    /** Ledger accounts, tax rates and bank accounts with the IDs the mapping needs. */
    public function codes(string $business): array
    {
        $get = fn (string $path, array $q) => collect($this->request('GET', $path, $business, $q)->json('$items') ?? [])
            ->map(fn ($i) => ['id' => (string) ($i['id'] ?? ''), 'name' => (string) ($i['displayed_as'] ?? '')])->filter(fn ($i) => $i['id'] !== '')->values()->all();

        return ['ledger' => $get('/ledger_accounts', ['visible_in_sales' => 'true', 'items_per_page' => 200]),
            'tax' => $get('/tax_rates', ['items_per_page' => 200]), 'bank' => $get('/bank_accounts', ['items_per_page' => 200])];
    }

    public function post(string $organisationId, array $payload, string $idempotencyKey): string
    {
        $contact = $this->contact($organisationId);
        $date = $payload['date'];
        $note = 'Repair Access POS daily summary. Key ' . $idempotencyKey;
        $reference = null;

        $invoiceId = null;
        if ($payload['sales']) {
            $inv = $this->findOrCreate($organisationId, 'sales_invoices', 'sales_invoice', $contact, $date, $payload['sales']['reference'], $note,
                ['invoice_lines' => $this->lines($payload['sales']['lines'])]);
            $invoiceId = $inv['id'];
            $reference = $inv['invoice_number'] ?? $inv['displayed_as'] ?? $inv['id'];
        }
        foreach ($payload['payments'] as $p) {
            $this->payment($organisationId, 'CUSTOMER_RECEIPT', $contact, $date, $payload['reference'] . '-P-' . $p['method'], $p, $invoiceId);
        }
        $creditId = null;
        if ($payload['credit_note']) {
            $cn = $this->findOrCreate($organisationId, 'sales_credit_notes', 'sales_credit_note', $contact, $date, $payload['credit_note']['reference'], $note,
                ['credit_note_lines' => $this->lines($payload['credit_note']['lines'])]);
            $creditId = $cn['id'];
            $reference ??= $cn['credit_note_number'] ?? $cn['displayed_as'] ?? $cn['id'];
        }
        foreach ($payload['refunds'] as $p) {
            $this->payment($organisationId, 'CUSTOMER_REFUND', $contact, $date, $payload['reference'] . '-R-' . $p['method'], $p, $creditId);
        }

        return mb_substr('Sage ' . ($reference ?? $payload['reference']), 0, 120);
    }

    private function lines(array $lines): array
    {
        return array_map(fn ($l) => ['description' => $l['description'], 'ledger_account_id' => $l['account'], 'quantity' => 1,
            'unit_price' => self::money($l['net_pence']), 'net_amount' => self::money($l['net_pence']), 'tax_rate_id' => $l['tax_code'],
            'tax_amount' => self::money($l['vat_pence'])], $lines);
    }

    private static function money(int $pence): float
    {
        return round($pence / 100, 2);
    }

    /** The POS sales customer in this Sage business, created once. */
    private function contact(string $business): string
    {
        if ($this->contactId) return $this->contactId;
        $ref = config('ra_sage.contact_reference');
        $found = collect($this->request('GET', '/contacts', $business, ['contact_type_id' => 'CUSTOMER', 'search' => $ref, 'attributes' => 'reference'])->json('$items') ?? [])
            ->first(fn ($c) => ($c['reference'] ?? null) === $ref);
        $id = $found['id'] ?? $this->request('POST', '/contacts', $business, [], ['contact' => ['name' => config('ra_sage.contact_name'),
            'contact_type_ids' => ['CUSTOMER'], 'reference' => $ref]])->json('id');
        if (! $id) throw new RuntimeException('Sage did not create the POS sales customer.');

        return $this->contactId = (string) $id;
    }

    /** Documents of one kind for the POS customer on one day. */
    private function existing(string $business, string $endpoint, string $contact, string $date): array
    {
        return $this->request('GET', '/' . $endpoint, $business, ['contact_id' => $contact, 'from_date' => $date, 'to_date' => $date,
            'attributes' => 'all', 'items_per_page' => 200])->json('$items') ?? [];
    }

    private function findOrCreate(string $business, string $endpoint, string $wrapper, string $contact, string $date, string $reference, string $note, array $body): array
    {
        $match = collect($this->existing($business, $endpoint, $contact, $date))->first(fn ($d) => ($d['reference'] ?? null) === $reference);
        if ($match) {
            if (! str_contains((string) ($match['notes'] ?? ''), $note)) {
                throw new RuntimeException("Sage already has {$reference} with different figures. Check it in Sage; nothing more was sent for this day.");
            }

            return $match;
        }
        $doc = $this->request('POST', '/' . $endpoint, $business, [], [$wrapper => ['contact_id' => $contact, 'date' => $date, 'reference' => $reference, 'notes' => $note] + $body])->json();
        if (empty($doc['id'])) throw new RuntimeException("Sage did not create {$reference}.");

        return $doc;
    }

    private function payment(string $business, string $type, string $contact, string $date, string $reference, array $p, ?string $allocateTo): void
    {
        $done = collect($this->existing($business, 'contact_payments', $contact, $date))->contains(fn ($d) => ($d['reference'] ?? null) === $reference);
        if ($done) return;
        $body = ['transaction_type_id' => $type, 'contact_id' => $contact, 'bank_account_id' => $p['account'], 'date' => $date,
            'total_amount' => self::money($p['amount_pence']), 'reference' => $reference];
        if ($allocateTo) $body['allocated_artefacts'] = [['artefact_id' => $allocateTo, 'amount' => self::money($p['amount_pence'])]];
        $this->request('POST', '/contact_payments', $business, [], ['contact_payment' => $body]);
    }

    private function token(bool $force = false): string
    {
        if (! $force && ! empty($this->creds['access_token']) && ($this->creds['expires_at'] ?? 0) > now()->addMinute()->getTimestamp()) return $this->creds['access_token'];
        if (empty($this->creds['refresh_token'])) $this->expired();
        try {
            $this->creds = self::tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $this->creds['refresh_token']]);
        } catch (RuntimeException $e) {
            if ($e->getMessage() === 'invalid_grant') $this->expired();
            throw $e;
        }
        if ($this->conn) {
            DB::table('ra_accounting_connections')->where('id', $this->conn->id)->update(['credentials' => Crypt::encryptString(json_encode($this->creds)), 'updated_at' => now()]);
        }

        return $this->creds['access_token'];
    }

    private function expired(): never
    {
        if ($this->conn) {
            DB::table('ra_accounting_connections')->where('id', $this->conn->id)->update(['status' => 'paused', 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $this->conn->ra_shop_id, 'action' => 'accounting.sage_sign_in_expired',
                'details' => json_encode(['connection' => $this->conn->id]), 'created_at' => now(), 'updated_at' => now()]);
        }
        throw new RuntimeException('The Sage sign-in has expired, so export is paused. Sign in to Sage again on this page to carry on.');
    }

    private function request(string $method, string $path, string $business, array $query = [], ?array $json = null): Response
    {
        $send = fn (string $token) => Http::withToken($token)->withHeaders(['X-Business' => $business])->acceptJson()->timeout(30)->withoutRedirecting()
            ->send($method, config('ra_sage.api') . $path . ($query ? '?' . http_build_query($query) : ''), $json !== null ? ['json' => $json] : []);
        $r = $send($this->token());
        if ($r->status() === 401) $r = $send($this->token(true));
        if (! $r->successful()) {
            $msg = collect($r->json() ?? [])->pluck('$message')->filter()->first() ?? $r->json('$message');
            throw new RuntimeException('Sage refused ' . $method . ' ' . $path . ' (HTTP ' . $r->status() . ')' . ($msg ? ': ' . mb_substr((string) $msg, 0, 200) : '.'));
        }

        return $r;
    }
}
