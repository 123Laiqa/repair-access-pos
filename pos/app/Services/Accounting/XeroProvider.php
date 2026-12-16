<?php

namespace App\Services\Accounting;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Xero provider. A day is posted as one authorised sales invoice (ACCREC) to a "Repair Access POS sales" contact,
 * with a payment per payment method applied to it; refunds as a sales credit note (ACCRECCREDIT) with refund
 * payments. Every create sends an Idempotency-Key, and each document has a fixed reference, so a retry finds what
 * was already created that day and only adds what is missing. A document found with a different total stops the day.
 */
class XeroProvider implements AccountingProvider
{
    private ?string $contactId = null;
    private array $creds = [];

    public function __construct(private ?object $conn = null)
    {
        if ($conn && $conn->credentials) $this->creds = json_decode(Crypt::decryptString($conn->credentials), true) ?: [];
    }

    public static function available(): bool
    {
        return (bool) config('ra_xero.enabled') && filled(config('ra_xero.client_id')) && filled(config('ra_xero.client_secret'));
    }

    public static function authUrl(string $state, string $redirect): string
    {
        return config('ra_xero.auth_url') . '?' . http_build_query(['response_type' => 'code', 'client_id' => config('ra_xero.client_id'),
            'redirect_uri' => $redirect, 'scope' => config('ra_xero.scopes'), 'state' => $state]);
    }

    public static function exchange(string $code, string $redirect): array
    {
        return self::tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect]);
    }

    /** Organisations this Xero login has connected to the app: [['id' => tenantId, 'name' => ...]]. */
    public static function businessesFor(string $accessToken): array
    {
        $r = Http::withToken($accessToken)->acceptJson()->timeout(20)->withoutRedirecting()->get(config('ra_xero.connections_url'));
        if (! $r->successful()) throw new RuntimeException('Xero did not return your organisations (HTTP ' . $r->status() . ').');

        return collect(is_array($r->json()) ? $r->json() : [])->filter(fn ($t) => is_array($t) && filled($t['tenantId'] ?? null)
            && strtoupper((string) ($t['tenantType'] ?? 'ORGANISATION')) === 'ORGANISATION')
            ->map(fn ($t) => ['id' => (string) $t['tenantId'], 'name' => (string) ($t['tenantName'] ?? $t['tenantId'])])->values()->all();
    }

    public static function revoke(array $creds): void
    {
        if (empty($creds['refresh_token'])) return;
        try {
            Http::asForm()->withBasicAuth(config('ra_xero.client_id'), config('ra_xero.client_secret'))->timeout(10)->withoutRedirecting()
                ->post(config('ra_xero.revoke_url'), ['token' => $creds['refresh_token']]);
        } catch (\Throwable) {
            // Best effort: the tokens are deleted here either way.
        }
    }

    private static function tokenRequest(array $form): array
    {
        $r = Http::asForm()->acceptJson()->withBasicAuth(config('ra_xero.client_id'), config('ra_xero.client_secret'))
            ->timeout(20)->withoutRedirecting()->post(config('ra_xero.token_url'), $form);
        if (! $r->successful() || ! $r->json('access_token')) {
            throw new RuntimeException($r->json('error') === 'invalid_grant' ? 'invalid_grant' : 'Xero sign-in failed (HTTP ' . $r->status() . ').');
        }

        return ['access_token' => $r->json('access_token'), 'refresh_token' => $r->json('refresh_token'),
            'expires_at' => now()->addSeconds(max(60, (int) $r->json('expires_in', 1800)))->getTimestamp()];
    }

    public function organisations(): array
    {
        return self::businessesFor($this->token());
    }

    /** Revenue account codes, tax types and bank account IDs the mapping needs. */
    public function codes(string $tenant): array
    {
        $accounts = collect($this->request('GET', '/Accounts', $tenant)->json('Accounts') ?? [])->filter(fn ($a) => ($a['Status'] ?? 'ACTIVE') === 'ACTIVE');
        $ledger = $accounts->filter(fn ($a) => ($a['Class'] ?? '') === 'REVENUE' && filled($a['Code'] ?? null))
            ->map(fn ($a) => ['id' => (string) $a['Code'], 'name' => (string) ($a['Name'] ?? '')])->values()->all();
        $bank = $accounts->filter(fn ($a) => ($a['Type'] ?? '') === 'BANK' && filled($a['AccountID'] ?? null))
            ->map(fn ($a) => ['id' => (string) $a['AccountID'], 'name' => (string) ($a['Name'] ?? '')])->values()->all();
        $tax = collect($this->request('GET', '/TaxRates', $tenant)->json('TaxRates') ?? [])->filter(fn ($t) => ($t['Status'] ?? 'ACTIVE') === 'ACTIVE' && filled($t['TaxType'] ?? null))
            ->map(fn ($t) => ['id' => (string) $t['TaxType'], 'name' => (string) ($t['Name'] ?? '')])->values()->all();

        return ['ledger' => $ledger, 'tax' => $tax, 'bank' => $bank];
    }

    public function post(string $organisationId, array $payload, string $idempotencyKey): string
    {
        $contact = $this->contact($organisationId);
        $date = $payload['date'];
        $reference = null;
        if (($payload['payments'] && ! $payload['sales']) || ($payload['refunds'] && ! $payload['credit_note'])) {
            throw new RuntimeException('Xero records payments against an invoice or credit note, and this day has payments with no matching sales or refunds. Check the day in the POS.');
        }

        $invoiceId = null;
        if ($payload['sales']) {
            $inv = $this->findOrCreate($organisationId, 'Invoices', 'ACCREC', $contact, $date, $payload['sales']['reference'], $payload['sales']['lines'], $idempotencyKey . ':inv');
            $invoiceId = $inv['InvoiceID'];
            $reference = $inv['InvoiceNumber'] ?? $inv['InvoiceID'];
        }
        foreach ($payload['payments'] as $p) {
            $this->payment($organisationId, ['Invoice' => ['InvoiceID' => $invoiceId]], $date, $payload['reference'] . '-P-' . $p['method'], $p, $idempotencyKey . ':P:' . $p['method']);
        }
        $creditId = null;
        if ($payload['credit_note']) {
            $cn = $this->findOrCreate($organisationId, 'CreditNotes', 'ACCRECCREDIT', $contact, $date, $payload['credit_note']['reference'], $payload['credit_note']['lines'], $idempotencyKey . ':cn');
            $creditId = $cn['CreditNoteID'];
            $reference ??= $cn['CreditNoteNumber'] ?? $cn['CreditNoteID'];
        }
        foreach ($payload['refunds'] as $p) {
            $this->payment($organisationId, ['CreditNote' => ['CreditNoteID' => $creditId]], $date, $payload['reference'] . '-R-' . $p['method'], $p, $idempotencyKey . ':R:' . $p['method']);
        }

        return mb_substr('Xero ' . ($reference ?? $payload['reference']), 0, 120);
    }

    private static function money(int $pence): float
    {
        return round($pence / 100, 2);
    }

    /** Escapes a value for a Xero where filter. */
    private static function quote(string $v): string
    {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $v) . '"';
    }

    private function contact(string $tenant): string
    {
        if ($this->contactId) return $this->contactId;
        $name = config('ra_xero.contact_name');
        $found = collect($this->request('GET', '/Contacts', $tenant, ['where' => 'Name==' . self::quote($name)])->json('Contacts') ?? [])
            ->first(fn ($c) => ($c['Name'] ?? null) === $name && ($c['ContactStatus'] ?? 'ACTIVE') === 'ACTIVE');
        $id = $found['ContactID'] ?? $this->request('PUT', '/Contacts', $tenant, [], ['Contacts' => [['Name' => $name, 'IsCustomer' => true]]], 'ra-contact:' . $tenant)->json('Contacts.0.ContactID');
        if (! $id) throw new RuntimeException('Xero did not create the POS sales contact.');

        return $this->contactId = (string) $id;
    }

    private function findOrCreate(string $tenant, string $endpoint, string $type, string $contact, string $date, string $reference, array $lines, string $key): array
    {
        $expected = array_sum(array_map(fn ($l) => $l['net_pence'] + $l['vat_pence'], $lines));
        $match = collect($this->request('GET', '/' . $endpoint, $tenant, ['where' => 'Type==' . self::quote($type) . ' AND Reference==' . self::quote($reference)])->json($endpoint) ?? [])
            ->first(fn ($d) => ($d['Reference'] ?? null) === $reference && ! in_array($d['Status'] ?? '', ['VOIDED', 'DELETED'], true));
        if ($match) {
            if ((int) round(((float) ($match['Total'] ?? -1)) * 100) !== $expected) {
                throw new RuntimeException("Xero already has {$reference} with different figures. Check it in Xero; nothing more was sent for this day.");
            }

            return $match;
        }
        $doc = $this->request('PUT', '/' . $endpoint, $tenant, [], [$endpoint => [['Type' => $type, 'Contact' => ['ContactID' => $contact], 'Date' => $date,
            'DueDate' => $date, 'Reference' => $reference, 'LineAmountTypes' => 'Exclusive', 'Status' => 'AUTHORISED', 'CurrencyCode' => 'GBP',
            'LineItems' => array_map(fn ($l) => ['Description' => $l['description'], 'Quantity' => 1, 'UnitAmount' => self::money($l['net_pence']),
                'LineAmount' => self::money($l['net_pence']), 'AccountCode' => $l['account'], 'TaxType' => $l['tax_code'], 'TaxAmount' => self::money($l['vat_pence'])], $lines)]]], $key)
            ->json($endpoint . '.0');
        $id = $doc[$endpoint === 'Invoices' ? 'InvoiceID' : 'CreditNoteID'] ?? null;
        if (! $id) throw new RuntimeException("Xero did not create {$reference}.");
        if ((int) round(((float) ($doc['Total'] ?? 0)) * 100) !== $expected) {
            throw new RuntimeException("Xero worked out a different total for {$reference}. Check the VAT mapping; the document is in Xero for review.");
        }

        return $doc;
    }

    private function payment(string $tenant, array $against, string $date, string $reference, array $p, string $key): void
    {
        $done = collect($this->request('GET', '/Payments', $tenant, ['where' => 'Reference==' . self::quote($reference)])->json('Payments') ?? [])
            ->contains(fn ($d) => ($d['Reference'] ?? null) === $reference && ($d['Status'] ?? '') !== 'DELETED');
        if ($done) return;
        $this->request('PUT', '/Payments', $tenant, [], ['Payments' => [$against + ['Account' => ['AccountID' => $p['account']], 'Date' => $date,
            'Amount' => self::money($p['amount_pence']), 'Reference' => $reference]]], $key);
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
            // Xero issues a new refresh token each time; the old one stops working, so save straight away.
            DB::table('ra_accounting_connections')->where('id', $this->conn->id)->update(['credentials' => Crypt::encryptString(json_encode($this->creds)), 'updated_at' => now()]);
        }

        return $this->creds['access_token'];
    }

    private function expired(): never
    {
        if ($this->conn) {
            DB::table('ra_accounting_connections')->where('id', $this->conn->id)->update(['status' => 'paused', 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $this->conn->ra_shop_id, 'action' => 'accounting.xero_sign_in_expired',
                'details' => json_encode(['connection' => $this->conn->id]), 'created_at' => now(), 'updated_at' => now()]);
        }
        throw new RuntimeException('The Xero sign-in has expired, so export is paused. Sign in to Xero again on this page to carry on.');
    }

    private function request(string $method, string $path, string $tenant, array $query = [], ?array $json = null, ?string $idempotencyKey = null): Response
    {
        $headers = ['Xero-tenant-id' => $tenant] + ($idempotencyKey ? ['Idempotency-Key' => mb_substr(hash('sha256', $idempotencyKey), 0, 64)] : []);
        $send = fn (string $token) => Http::withToken($token)->withHeaders($headers)->acceptJson()->timeout(30)->withoutRedirecting()
            ->send($method, config('ra_xero.api') . $path . ($query ? '?' . http_build_query($query) : ''), $json !== null ? ['json' => $json] : []);
        $r = $send($this->token());
        if ($r->status() === 401) $r = $send($this->token(true));
        if (! $r->successful()) {
            $msg = collect($r->json('Elements') ?? [])->flatMap(fn ($e) => collect($e['ValidationErrors'] ?? [])->pluck('Message'))->filter()->first()
                ?? $r->json('Detail') ?? $r->json('Message');
            throw new RuntimeException('Xero refused ' . $method . ' ' . $path . ' (HTTP ' . $r->status() . ')' . ($msg ? ': ' . mb_substr((string) $msg, 0, 200) : '.'));
        }

        return $r;
    }
}
