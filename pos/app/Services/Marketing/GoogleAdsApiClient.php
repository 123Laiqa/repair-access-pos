<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Read-only Google Ads reporting for the shop's own account. Needs a developer token and an OAuth client. */
final class GoogleAdsApiClient implements GoogleAdsClient
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    public const API = 'https://googleads.googleapis.com/';

    public function __construct(private array $config) {}

    public function name(): string { return 'google'; }

    public function authUrl(string $state, string $redirect): string
    {
        return self::AUTH_URL.'?'.http_build_query(['client_id' => $this->config['client_id'], 'redirect_uri' => $redirect, 'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/adwords', 'access_type' => 'offline', 'prompt' => 'consent', 'state' => $state]);
    }

    public function exchange(string $code, string $redirect): array
    {
        $t = Http::asForm()->timeout(20)->post(self::TOKEN_URL, ['code' => $code, 'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'], 'redirect_uri' => $redirect, 'grant_type' => 'authorization_code']);
        if (!$t->successful() || !$t->json('access_token')) throw new RuntimeException('Google did not accept the sign-in.');
        $access = (string) $t->json('access_token');
        $list = $this->api($access)->get(self::API.$this->config['api_version'].'/customers:listAccessibleCustomers');
        $first = (string) (($list->json('resourceNames') ?? [])[0] ?? '');
        if (!preg_match('/^customers\/(\d{10})$/', $first, $m)) throw new RuntimeException('No Google Ads account was found for this sign-in.');
        return ['access' => $access, 'refresh' => $t->json('refresh_token'), 'expires_in' => (int) $t->json('expires_in', 3600),
            'account_id' => $m[1], 'account_name' => 'Google Ads '.substr($m[1], 0, 3).'-'.substr($m[1], 3, 3).'-'.substr($m[1], 6)];
    }

    public function daily(object $connection, string $from, string $to): array
    {
        abort_unless(preg_match('/^\d{10}$/', (string) $connection->account_id) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to), 422);
        $query = "SELECT segments.date, metrics.impressions, metrics.clicks, metrics.cost_micros, metrics.conversions, customer.currency_code "
            ."FROM customer WHERE segments.date BETWEEN '$from' AND '$to'";
        $r = $this->api($this->accessToken($connection))->post(self::API.$this->config['api_version'].'/customers/'.$connection->account_id.'/googleAds:searchStream', ['query' => $query]);
        if (!$r->successful()) throw new RuntimeException(mb_substr('Google Ads said '.$r->status().': '.($r->json('0.error.message') ?? $r->json('error.message') ?? ''), 0, 250));
        $rows = [];
        foreach ((array) $r->json() as $batch) foreach (($batch['results'] ?? []) as $row) {
            $rows[] = ['day' => (string) ($row['segments']['date'] ?? ''), 'impressions' => (int) ($row['metrics']['impressions'] ?? 0),
                'clicks' => (int) ($row['metrics']['clicks'] ?? 0), 'cost_micros' => (int) ($row['metrics']['costMicros'] ?? 0),
                'conversions' => (float) ($row['metrics']['conversions'] ?? 0), 'currency' => (string) ($row['customer']['currencyCode'] ?? 'GBP')];
        }
        return $rows;
    }

    private function accessToken(object $c): string
    {
        if ($c->token_encrypted && $c->token_expires_at && now()->addMinute()->lt($c->token_expires_at)) return Crypt::decryptString($c->token_encrypted);
        abort_unless($c->refresh_encrypted, 409, 'Connect Google Ads again.');
        $t = Http::asForm()->timeout(20)->post(self::TOKEN_URL, ['client_id' => $this->config['client_id'], 'client_secret' => $this->config['client_secret'],
            'refresh_token' => Crypt::decryptString($c->refresh_encrypted), 'grant_type' => 'refresh_token']);
        if (!$t->successful() || !$t->json('access_token')) throw new RuntimeException('Google Ads sign-in has expired. Connect it again.');
        DB::table('ra_marketing_connections')->where('id', $c->id)->update(['token_encrypted' => Crypt::encryptString((string) $t->json('access_token')),
            'token_expires_at' => now()->addSeconds((int) $t->json('expires_in', 3600)), 'updated_at' => now()]);
        return (string) $t->json('access_token');
    }

    private function api(string $token)
    {
        $headers = ['developer-token' => (string) $this->config['developer_token']];
        if (!empty($this->config['login_customer_id'])) $headers['login-customer-id'] = preg_replace('/\D/', '', (string) $this->config['login_customer_id']);
        return Http::withToken($token)->withHeaders($headers)->acceptJson()->timeout(30);
    }
}
