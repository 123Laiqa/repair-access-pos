<?php

namespace App\Services;

use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Carbon\CarbonImmutable;

/** Sales requests are platform records, not retail/POS customer records. */
final class RaSalesIntake
{
    private const PATH = '/api/v1/sales-intake';

    public static function enabled(): bool
    {
        return (bool) config('ra_sales_intake.enabled') && Schema::hasTable('ra_sales_intake_outbox');
    }

    public static function queue(string $source, string $kind, array $payload): void
    {
        DB::table('ra_sales_intake_outbox')->insertOrIgnore([
            'source_id' => $source, 'kind' => $kind,
            'payload' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'next_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Reconcile successful, verified signups only. A CRM outage cannot block trial provisioning. */
    public static function scan(): int
    {
        $since = (string) config('ra_sales_intake.signup_since');
        if (!self::enabled() || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $since)) return 0;
        try { $from = CarbonImmutable::parse($since)->utc(); } catch (\Throwable) { return 0; }
        $rows = DB::table('ra_trial_signups as s')->where('s.status', 'provisioned')
            ->whereNotNull('s.email_verified_at')->whereNotNull('s.ra_shop_id')->whereNotNull('s.provisioned_at')
            ->where('s.provisioned_at', '>=', $from)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('ra_shops')->whereColumn('ra_shops.id', 's.ra_shop_id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_sales_intake_outbox')->whereColumn('source_id', 's.public_id'))
            ->orderBy('s.id')->limit(100)->get(['s.public_id', 's.shop_name', 's.owner_name', 's.email', 's.phone', 's.business_mode', 's.ra_shop_id', 's.provisioned_at']);
        foreach ($rows as $s) self::queue($s->public_id, 'trial_provisioned', [
            'business' => $s->shop_name, 'contact' => $s->owner_name, 'email' => $s->email,
            'phone' => $s->phone, 'business_mode' => $s->business_mode,
            'shop_id' => (int) $s->ra_shop_id,
        ]);
        return $rows->count();
    }

    public static function run(): array
    {
        $out = ['queued' => 0, 'delivered' => 0, 'failed' => 0];
        if (!self::enabled()) return $out;
        $out['queued'] = self::scan();
        $c = config('services.crm');
        if (empty($c['installation']) || empty($c['secret']) || !str_starts_with((string) ($c['url'] ?? ''), 'https://')) return $out;
        foreach (DB::table('ra_sales_intake_outbox')->whereNull('sent_at')->where('next_attempt_at', '<=', now())->orderBy('id')->limit(50)->get() as $row) {
            $result = 'unavailable';
            try {
                $body = json_encode(['source_id' => $row->source_id, 'kind' => $row->kind, 'data' => json_decode(Crypt::decryptString($row->payload), true, 512, JSON_THROW_ON_ERROR)], JSON_THROW_ON_ERROR);
                $ts = (string) time();
                $r = Http::connectTimeout(4)->timeout(8)->withoutRedirecting()->withHeaders([
                    'Accept' => 'application/json', 'X-RA-Installation' => $c['installation'], 'X-RA-Timestamp' => $ts,
                    'X-RA-Signature' => hash_hmac('sha256', "$ts\nPOST\n".self::PATH."\n".hash('sha256', $body), (string) $c['secret']),
                ])->withBody($body, 'application/json')->post(rtrim($c['url'], '/').self::PATH);
                if ($r->successful() && $r->json('source_id') === $row->source_id && in_array($r->json('result'), ['recorded', 'review'], true)) {
                    DB::table('ra_sales_intake_outbox')->where('id', $row->id)->update(['sent_at' => now(), 'payload' => null, 'last_result' => $r->json('result'), 'updated_at' => now()]);
                    $out['delivered']++; continue;
                }
                $result = 'http_'.$r->status();
            } catch (\Throwable) { /* never log request, response, exception or personal data */ }
            DB::table('ra_sales_intake_outbox')->where('id', $row->id)->whereNull('sent_at')->update([
                'attempts' => $row->attempts + 1, 'last_result' => $result, 'next_attempt_at' => now()->addMinutes(min(1440, 5 * 2 ** min(8, $row->attempts))), 'updated_at' => now(),
            ]);
            $out['failed']++;
            // On invalid configuration or service failure, don't hammer CRM with the whole backlog.
            if (in_array($result, ['unavailable','http_401','http_403','http_404','http_429','http_500','http_502','http_503'], true)) break;
        }
        return $out;
    }
}
