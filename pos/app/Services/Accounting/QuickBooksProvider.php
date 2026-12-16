<?php

namespace App\Services\Accounting;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * QuickBooks Online provider (Accounting API v3, UK company). A day is posted as one invoice to a "Repair Access POS
 * sales" customer, with one payment per payment method linked to it. Refunds go as one refund receipt when they were
 * paid out one way, or as a credit memo when nothing was paid out. Every create carries a requestid (QuickBooks'
 * idempotency key) and each document has a fixed DocNumber, so a retry finds what already exists and only adds what
 * is missing. A document found with a different total stops the day.
 */
class QuickBooksProvider implements AccountingProvider
{
    private ?string $customerId = null;
    private array $items = [];
    private array $creds = [];

    public function __construct(private ?object $conn = null)
    {
        if ($conn && $conn->credentials) $this->creds = json_decode(Crypt::decryptString($conn->credentials), true) ?: [];
    }

    public static function available(): bool
    {
        return (bool) config('ra_quickbooks.enabled') && filled(config('ra_quickbooks.client_id')) && filled(config('ra_quickbooks.client_secret'));
    }

    public static function authUrl(string $state, string $redirect): string
    {
        return config('ra_quickbooks.auth_url') . '?' . http_build_query(['client_id' => config('ra_quickbooks.client_id'), 'response_type' => 'code',
            'scope' => config('ra_quickbooks.scopes'), 'redirect_uri' => $redirect, 'state' => $state]);
    }

    /** QuickBooks names the company (realmId) on the redirect, not in the token response, so it is kept with the tokens. */
    public static function exchange(string $code, string $redirect): array
    {
        $realm = request()->query('realmId');
        if (! is_string($realm) || ! preg_match('/^\d{1,30}$/', $realm)) throw new RuntimeException('QuickBooks did not say which company was chosen.');

        return self::tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect]) + ['realm_id' => $realm];
    }

    /** The one company this QuickBooks sign-in was granted: [['id' => realmId, 'name' => ...]]. */
    public static function businessesFor(string $accessToken, array $tokens = []): array
    {
        $realm = (string) ($tokens['realm_id'] ?? '');
        if ($realm === '') return [];
        $r = Http::withToken($accessToken)->acceptJson()->timeout(20)->withoutRedirecting()
            ->get(config('ra_quickbooks.api') . '/v3/company/' . $realm . '/companyinfo/' . $realm, ['minorversion' => config('ra_quickbooks.minor_version')]);
        if (! $r->successful()) throw new RuntimeException('QuickBooks did not return your company (HTTP ' . $r->status() . ').');
        $country = strtoupper((string) $r->json('CompanyInfo.Country', 'GB'));
        if (! in_array($country, ['GB', 'UK'], true)) return []; // UK VAT companies only

        return [['id' => $realm, 'name' => (string) ($r->json('CompanyInfo.CompanyName') ?: $realm)]];
    }

    public static function revoke(array $creds): void
    {
        if (empty($creds['refresh_token'])) return;
        try {
            Http::asJson()->acceptJson()->withBasicAuth(config('ra_quickbooks.client_id'), config('ra_quickbooks.client_secret'))->timeout(10)->withoutRedirecting()
                ->post(config('ra_quickbooks.revoke_url'), ['token' => $creds['refresh_token']]);
        } catch (\Throwable) {
            // Best effort: the tokens are deleted here either way.
        }
    }

    private static function tokenRequest(array $form): array
    {
        $r = Http::asForm()->acceptJson()->withBasicAuth(config('ra_quickbooks.client_id'), config('ra_quickbooks.client_secret'))
            ->timeout(20)->withoutRedirecting()->post(config('ra_quickbooks.token_url'), $form);
        if (! $r->successful() || ! $r->json('access_token')) {
            throw new RuntimeException($r->json('error') === 'invalid_grant' ? 'invalid_grant' : 'QuickBooks sign-in failed (HTTP ' . $r->status() . ').');
        }

        return ['access_token' => $r->json('access_token'), 'refresh_token' => $r->json('refresh_token'),
            'expires_at' => now()->addSeconds(max(60, (int) $r->json('expires_in', 3600)))->getTimestamp()];
    }

    public function organisations(): array
    {
        return self::businessesFor($this->token(), $this->creds);
    }

    /** Income accounts, VAT codes and the bank/cash accounts payments can be deposited to. */
    public function codes(string $realm): array
    {
        $accounts = collect($this->query($realm, "select * from Account where Active = true maxresults 1000")['Account'] ?? []);
        $ledger = $accounts->filter(fn ($a) => in_array($a['AccountType'] ?? '', ['Income', 'Other Income'], true))
            ->map(fn ($a) => ['id' => (string) $a['Id'], 'name' => (string) ($a['FullyQualifiedName'] ?? $a['Name'] ?? '')])->values()->all();
        $bank = $accounts->filter(fn ($a) => in_array($a['AccountType'] ?? '', ['Bank', 'Other Current Asset'], true))
            ->map(fn ($a) => ['id' => (string) $a['Id'], 'name' => (string) ($a['FullyQualifiedName'] ?? $a['Name'] ?? '')])->values()->all();
        $tax = collect($this->query($realm, "select * from TaxCode where Active = true maxresults 1000")['TaxCode'] ?? [])
            ->map(fn ($t) => ['id' => (string) $t['Id'], 'name' => (string) ($t['Name'] ?? '')])->values()->all();

        return ['ledger' => $ledger, 'tax' => $tax, 'bank' => $bank];
    }

    public function post(string $organisationId, array $payload, string $idempotencyKey): string
    {
        if ($payload['payments'] && ! $payload['sales']) {
            throw new RuntimeException('QuickBooks records payments against an invoice, and this day has payments with no matching sales. Check the day in the POS.');
        }
        if ($payload['refunds'] && ! $payload['credit_note']) {
            throw new RuntimeException('This day has refunds paid out with no matching credit note. Check the day in the POS.');
        }
        if ($payload['credit_note'] && count($payload['refunds']) > 1) {
            throw new RuntimeException('Refunds that day were paid out more than one way. QuickBooks needs one refund receipt per payment method, so post this day by hand.');
        }
        $customer = $this->customer($organisationId);
        $date = $payload['date'];
        $reference = null;

        if ($payload['sales']) {
            $inv = $this->findOrCreate($organisationId, 'Invoice', $customer, $date, $payload['sales']['reference'], $payload['sales']['lines'], [], $idempotencyKey . ':inv');
            $reference = $inv['DocNumber'] ?? $inv['Id'];
            foreach ($payload['payments'] as $p) {
                $this->payment($organisationId, $customer, (string) $inv['Id'], $date, $payload['reference'] . '-P-' . $p['method'], $p, $idempotencyKey . ':P:' . $p['method']);
            }
        }
        if ($payload['credit_note']) {
            $refund = $payload['refunds'][0] ?? null;
            $doc = $refund
                ? $this->findOrCreate($organisationId, 'RefundReceipt', $customer, $date, $payload['credit_note']['reference'], $payload['credit_note']['lines'],
                    ['DepositToAccountRef' => ['value' => (string) $refund['account']]], $idempotencyKey . ':rr', $refund['amount_pence'])
                : $this->findOrCreate($organisationId, 'CreditMemo', $customer, $date, $payload['credit_note']['reference'], $payload['credit_note']['lines'], [], $idempotencyKey . ':cm');
            $reference ??= $doc['DocNumber'] ?? $doc['Id'];
        }

        return mb_substr('QuickBooks ' . ($reference ?? $payload['reference']), 0, 120);
    }

    private static function money(int $pence): float
    {
        return round($pence / 100, 2);
    }

    /** Escapes a value for a QuickBooks query string literal. */
    private static function quote(string $v): string
    {
        return "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $v) . "'";
    }

    private function customer(string $realm): string
    {
        if ($this->customerId) return $this->customerId;
        $name = config('ra_quickbooks.customer_name');
        $found = $this->query($realm, 'select * from Customer where DisplayName = ' . self::quote($name))['Customer'][0]['Id'] ?? null;
        $id = $found ?? ($this->request('POST', '/customer', $realm, ['DisplayName' => $name], 'ra-customer:' . $realm)->json('Customer.Id'));
        if (! $id) throw new RuntimeException('QuickBooks did not create the POS sales customer.');

        return $this->customerId = (string) $id;
    }

    /** One service item per income account, so each line lands on the account the owner mapped. */
    private function item(string $realm, string $account): string
    {
        if (isset($this->items[$account])) return $this->items[$account];
        $name = 'Repair Access POS sales ' . $account;
        $id = $this->query($realm, 'select * from Item where Name = ' . self::quote($name))['Item'][0]['Id'] ?? null;
        $id ??= $this->request('POST', '/item', $realm, ['Name' => $name, 'Type' => 'Service', 'IncomeAccountRef' => ['value' => $account]], 'ra-item:' . $realm . ':' . $account)->json('Item.Id');
        if (! $id) throw new RuntimeException('QuickBooks did not create the sales item for account ' . $account . '.');

        return $this->items[$account] = (string) $id;
    }

    private function findOrCreate(string $realm, string $entity, string $customer, string $date, string $docNumber, array $lines, array $extra, string $key, ?int $expectedOverride = null): array
    {
        $expected = $expectedOverride ?? array_sum(array_map(fn ($l) => $l['net_pence'] + $l['vat_pence'], $lines));
        $match = collect($this->query($realm, 'select * from ' . $entity . ' where DocNumber = ' . self::quote($docNumber))[$entity] ?? [])
            ->first(fn ($d) => ($d['DocNumber'] ?? null) === $docNumber);
        if ($match) {
            if ((int) round(((float) ($match['TotalAmt'] ?? -1)) * 100) !== $expected) {
                throw new RuntimeException("QuickBooks already has {$docNumber} with different figures. Check it in QuickBooks; nothing more was sent for this day.");
            }

            return $match;
        }
        $body = ['CustomerRef' => ['value' => $customer], 'TxnDate' => $date, 'DocNumber' => $docNumber, 'GlobalTaxCalculation' => 'TaxExcluded',
            'CurrencyRef' => ['value' => 'GBP'], 'PrivateNote' => 'Repair Access POS daily export ' . $docNumber,
            'Line' => array_map(fn ($l) => ['DetailType' => 'SalesItemLineDetail', 'Amount' => self::money($l['net_pence']), 'Description' => $l['description'],
                'SalesItemLineDetail' => ['ItemRef' => ['value' => $this->item($realm, (string) $l['account'])], 'Qty' => 1, 'UnitPrice' => self::money($l['net_pence']),
                    'TaxCodeRef' => ['value' => (string) $l['tax_code']]]], $lines)] + $extra;
        $doc = $this->request('POST', '/' . strtolower($entity), $realm, $body, $key)->json($entity);
        if (empty($doc['Id'])) throw new RuntimeException("QuickBooks did not create {$docNumber}.");
        if ((int) round(((float) ($doc['TotalAmt'] ?? 0)) * 100) !== $expected) {
            throw new RuntimeException("QuickBooks worked out a different total for {$docNumber}. Check the VAT mapping; the document is in QuickBooks for review.");
        }

        return $doc;
    }

    private function payment(string $realm, string $customer, string $invoiceId, string $date, string $note, array $p, string $key): void
    {
        $done = collect($this->query($realm, "select * from Payment where TxnDate = '" . $date . "' and CustomerRef = " . self::quote($customer))['Payment'] ?? [])
            ->contains(fn ($d) => ($d['PrivateNote'] ?? null) === $note);
        if ($done) return;
        $this->request('POST', '/payment', $realm, ['CustomerRef' => ['value' => $customer], 'TxnDate' => $date, 'TotalAmt' => self::money($p['amount_pence']),
            'DepositToAccountRef' => ['value' => (string) $p['account']], 'PrivateNote' => $note,
            'Line' => [['Amount' => self::money($p['amount_pence']), 'LinkedTxn' => [['TxnId' => $invoiceId, 'TxnType' => 'Invoice']]]]], $key);
    }

    private function token(bool $force = false): string
    {
        if (! $force && ! empty($this->creds['access_token']) && ($this->creds['expires_at'] ?? 0) > now()->addMinute()->getTimestamp()) return $this->creds['access_token'];
        if (empty($this->creds['refresh_token'])) $this->expired();
        try {
            $this->creds = self::tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $this->creds['refresh_token']]) + ['realm_id' => $this->creds['realm_id'] ?? null];
        } catch (RuntimeException $e) {
            if ($e->getMessage() === 'invalid_grant') $this->expired();
            throw $e;
        }
        if ($this->conn) {
            // QuickBooks may rotate the refresh token; save the newest straight away.
            DB::table('ra_accounting_connections')->where('id', $this->conn->id)->update(['credentials' => Crypt::encryptString(json_encode($this->creds)), 'updated_at' => now()]);
        }

        return $this->creds['access_token'];
    }

    private function expired(): never
    {
        if ($this->conn) {
            DB::table('ra_accounting_connections')->where('id', $this->conn->id)->update(['status' => 'paused', 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $this->conn->ra_shop_id, 'action' => 'accounting.quickbooks_sign_in_expired',
                'details' => json_encode(['connection' => $this->conn->id]), 'created_at' => now(), 'updated_at' => now()]);
        }
        throw new RuntimeException('The QuickBooks sign-in has expired, so export is paused. Sign in to QuickBooks again on this page to carry on.');
    }

    private function query(string $realm, string $sql): array
    {
        return $this->request('GET', '/query', $realm, null, null, ['query' => $sql])->json('QueryResponse') ?? [];
    }

    private function request(string $method, string $path, string $realm, ?array $json = null, ?string $idempotencyKey = null, array $query = []): Response
    {
        $query += ['minorversion' => config('ra_quickbooks.minor_version')] + ($idempotencyKey ? ['requestid' => mb_substr(hash('sha256', $idempotencyKey), 0, 50)] : []);
        $url = config('ra_quickbooks.api') . '/v3/company/' . $realm . $path . '?' . http_build_query($query);
        $send = fn (string $token) => Http::withToken($token)->acceptJson()->timeout(30)->withoutRedirecting()
            ->send($method, $url, $json !== null ? ['json' => $json] : []);
        $r = $send($this->token());
        if ($r->status() === 401) $r = $send($this->token(true));
        if (! $r->successful()) {
            $msg = $r->json('Fault.Error.0.Detail') ?? $r->json('Fault.Error.0.Message');
            throw new RuntimeException('QuickBooks refused ' . $method . ' ' . $path . ' (HTTP ' . $r->status() . ')' . ($msg ? ': ' . mb_substr((string) $msg, 0, 200) : '.'));
        }

        return $r;
    }
}
