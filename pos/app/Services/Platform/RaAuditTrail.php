<?php

namespace App\Services\Platform;

use App\Services\RaStaffHours;
use Illuminate\Support\Facades\DB;

/** Super Admin's read-only view of the activity log across every shop. */
final class RaAuditTrail
{
    /** Never shown, whatever a log entry holds: secrets, and customers' and staff's contact details. */
    private const PRIVATE = '/secret|token|passw|key|hash|pin|code|cookie|signature|credential|email|phone|mobile|whatsapp|address|postcode|contact|imei|serial|card|account_n|sort|iban|ip$|customer|before|after|name|notes?$|reason|message|body|recipient|user_agent/i';

    public static function page(array $f): array
    {
        $today = RaStaffHours::local(now());
        $to = $f['to'] ?? max($today->toDateString(), $f['from'] ?? '');
        $from = $f['from'] ?? min($today->copy()->subDays(6)->toDateString(), $to);
        [$a, $b] = RaStaffHours::range($from, $to);
        $like = fn (string $s) => '%'.str_replace(['%', '_'], '', $s).'%';
        $rows = DB::table('ra_audit_logs as l')->leftJoin('users as u', 'u.id', '=', 'l.actor_id')->leftJoin('ra_shops as s', 's.id', '=', 'l.ra_shop_id')
            ->where('l.created_at', '>=', $a)->where('l.created_at', '<', $b)
            ->when(($f['shop'] ?? '') === 'platform', fn ($q) => $q->whereNull('l.ra_shop_id'))
            ->when(ctype_digit((string) ($f['shop'] ?? '')), fn ($q) => $q->where('l.ra_shop_id', (int) $f['shop']))
            ->when(trim((string) ($f['q'] ?? '')) !== '', function ($q) use ($f, $like) {
                // People type "stock adjusted"; the log holds stock.adjusted or stock_adjusted.
                foreach (preg_split('/[^a-z0-9]+/i', $f['q'], -1, PREG_SPLIT_NO_EMPTY) as $w) $q->where('l.action', 'like', $like($w));
            })
            ->when(trim((string) ($f['person'] ?? '')) !== '', fn ($q) => $q->where('u.name', 'like', $like(trim($f['person']))))
            ->orderByDesc('l.id')->select(['l.id', 'l.action', 'l.details', 'l.created_at', 'u.name as person', 's.name as shop'])->simplePaginate(50)->withQueryString();
        return compact('rows', 'from', 'to');
    }

    /** Short "field: value" pairs that are safe to show. */
    public static function details(?string $json): array
    {
        $d = json_decode((string) $json, true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $k => $v) {
            if (is_int($k) || preg_match(self::PRIVATE, $k) || !is_scalar($v) || (is_string($v) && str_contains($v, '@'))) continue;
            $out[ucfirst(str_replace(['_', '-', '.'], ' ', $k))] = is_bool($v) ? ($v ? 'Yes' : 'No') : mb_strimwidth((string) $v, 0, 80, '…');
            if (count($out) === 8) break;
        }
        return $out;
    }
}
