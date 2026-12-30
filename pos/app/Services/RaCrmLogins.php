<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/**
 * Tells the office CRM who has a login at each shop: name, email, branches and access level. A shop's whole list goes whenever anything in it changed,
 * whichever page or job changed it, so removed logins drop out by themselves. Never a password, code or authenticator detail: only the fields named in list().
 */
final class RaCrmLogins
{
    private const PATH = '/api/v1/pos-logins';
    private const LEVEL = ['owner' => 'owner', 'manager' => 'manager'];

    public static function allows(int $shop): bool
    {
        $s = trim((string) config('ra_crm_logins.shops'));
        return $shop > 0 && ($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true));
    }

    public static function ready(): bool
    {
        return !in_array(trim((string) config('ra_crm_logins.shops')), ['', '0'], true) && app(RaCrmPortal::class)->configured() && Schema::hasTable('ra_crm_login_sends');
    }

    /** @return array{sent:int, failed:int} */
    public static function run(): array
    {
        $n = ['sent' => 0, 'failed' => 0];
        if (!self::ready()) return $n;
        $known = DB::table('ra_crm_login_sends')->get()->keyBy('ra_shop_id'); $shops = DB::table('ra_shops')->orderBy('id')->get(['id', 'name', 'status'])->keyBy('id');
        foreach ($known->keys()->diff($shops->keys()) as $gone) $shops->put($gone, (object) ['id' => $gone, 'name' => 'Closed shop '.$gone, 'status' => 'closed']);
        foreach ($shops as $s) {
            if ($n['sent'] >= (int) config('ra_crm_logins.each_run')) break;
            if (!self::allows((int) $s->id)) continue;
            $list = self::list($s); $print = hash('sha256', json_encode($list)); $was = $known->get($s->id);
            if ($was && $was->fingerprint === $print && $was->sent_at && now()->subDay()->lt($was->sent_at)) continue;
            $error = self::send($list);
            DB::table('ra_crm_login_sends')->updateOrInsert(['ra_shop_id' => $s->id], ($error ? [] : ['fingerprint' => $print, 'sent_at' => now()]) + ['last_error' => $error, 'updated_at' => now()] + ($was ? [] : ['created_at' => now()]));
            $error ? $n['failed']++ : $n['sent']++;
            if ($error && $error !== 'refused 422') break; // the CRM is off, busy or not answering: try again next time
        }
        return $n;
    }

    /** Everything the CRM gets about one shop. */
    public static function list(object $shop): array
    {
        $users = User::where('ra_shop_id', $shop->id)->whereNull('ra_support_grant_id')->where('ra_role', '!=', 'super_admin')->orderBy('id')->get(['id', 'name', 'email', 'ra_role', 'ra_status']);
        $more = DB::table('ra_login_emails')->whereIn('user_id', $users->pluck('id'))->whereNotNull('verified_at')->orderBy('email')->get(['user_id', 'email'])->groupBy('user_id');
        $at = DB::table('ra_branch_user as x')->join('ra_branches as b', 'b.id', '=', 'x.ra_branch_id')->whereIn('x.user_id', $users->pluck('id'))->where('b.ra_shop_id', $shop->id)->whereNull('b.deleted_at')
            ->orderBy('b.name')->get(['x.user_id', 'b.name'])->groupBy('user_id');
        return ['shop' => ['id' => (int) $shop->id, 'name' => mb_substr((string) $shop->name, 0, 190), 'status' => (string) $shop->status], 'logins' => $users->map(fn ($u) => [
            'id' => (int) $u->id, 'name' => mb_substr((string) $u->name, 0, 190), 'email' => mb_strtolower($u->email), 'other_emails' => $more->get($u->id, collect())->pluck('email')->map(fn ($e) => mb_strtolower($e))->values()->all(),
            'level' => self::LEVEL[$u->ra_role] ?? 'staff', 'active' => $u->ra_status === 'active', 'all_branches' => $u->ra_role === 'owner',
            'branches' => $u->ra_role === 'owner' ? [] : $at->get($u->id, collect())->pluck('name')->unique()->values()->all(),
        ])->all()];
    }

    /** Null when the CRM took it, otherwise a short reason without any detail about a person. */
    private static function send(array $list): ?string
    {
        $body = json_encode(['sent_at' => (int) floor(microtime(true) * 1000)] + $list); $ts = (string) time(); $c = config('services.crm');
        try {
            $r = Http::connectTimeout(4)->timeout((int) ($c['timeout'] ?? 6))->withoutRedirecting()->withHeaders(['Accept' => 'application/json', 'X-RA-Installation' => $c['installation'], 'X-RA-Timestamp' => $ts,
                'X-RA-Signature' => hash_hmac('sha256', "$ts\nPOST\n".self::PATH."\n".hash('sha256', $body), (string) $c['secret'])])->withBody($body, 'application/json')->post(rtrim((string) $c['url'], '/').self::PATH);
        } catch (\Throwable) { return 'no answer'; }
        return $r->successful() ? null : 'refused '.$r->status();
    }
}
