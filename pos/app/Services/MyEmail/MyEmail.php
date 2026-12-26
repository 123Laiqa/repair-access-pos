<?php

namespace App\Services\MyEmail;

use App\Services\AgentPro\{EvaHands, EvaVoice};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A person's own emails beside the POS, with Eva as the helper. Made-up emails only for now. Each person sees only their own,
 * not even the shop's owner sees a manager's. A reply goes when the person presses Send, never before.
 */
final class MyEmail
{
    public static function on(?object $u): bool
    {
        return $u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true) && empty($u->ra_support_grant_id)
            && EvaVoice::named((string) config('ra_my_email.shops'), (int) $u->ra_shop_id) && Schema::hasTable('ra_my_emails');
    }

    private static function mine(object $u)
    {
        return DB::table('ra_my_emails')->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id);
    }

    /** The ones that need the person first, newest first in each part. */
    public static function all(object $u): Collection
    {
        return self::mine($u)->orderByDesc('came_at')->limit(200)->get()->sortBy(fn ($m) => $m->matters && !$m->sent_at ? 0 : 1)->values();
    }

    public static function one(object $u, int $id, bool $read = true): ?object
    {
        $m = self::mine($u)->where('id', $id)->first();
        if ($m && $read && !$m->read_at) self::mine($u)->where('id', $id)->update(['read_at' => now(), 'updated_at' => now()]);
        return $m;
    }

    public static function samples(object $u): void
    {
        DB::transaction(function () use ($u) {
            DB::table('users')->where('id', $u->id)->lockForUpdate()->first();
            self::mine($u)->where('sample', true)->delete();
            foreach (require resource_path('samples/my-emails.php') as [$ago, $name, $email, $subject, $body]) {
                DB::table('ra_my_emails')->insert(['user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'sample' => true, 'from_name' => $name, 'from_email' => $email, 'subject' => $subject,
                    'body' => $body, 'matters' => MailSort::why($subject, $body), 'came_at' => now()->subMinutes($ago), 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    public static function clear(object $u): void
    {
        self::mine($u)->where('sample', true)->delete();
    }

    public static function draft(object $u, int $id, string $words): bool
    {
        return (bool) self::mine($u)->where('id', $id)->whereNull('sent_at')->update(['reply' => $words, 'read_at' => now(), 'updated_at' => now()]);
    }

    /** Only made-up emails can be answered, and those answers go nowhere. */
    public static function send(object $u, int $id, string $words): bool
    {
        return (bool) self::mine($u)->where('id', $id)->where('sample', true)->whereNull('sent_at')->update(['reply' => $words, 'sent_at' => now(), 'read_at' => now(), 'updated_at' => now()]);
    }

    /* ---- What Eva is given ---- */

    /** Her words go through Google's free plan, which must not be given private emails: she gets made-up ones only. */
    public static function forEva(object $u): bool
    {
        return self::on($u) && EvaHands::on($u);
    }

    public static function toEva(object $u, ?int $id = null): array
    {
        $say = fn ($m) => ['id' => (int) $m->id, 'from' => $m->from_name, 'subject' => $m->subject, 'needs_them' => $m->matters ?? 'no, it can wait', 'came' => \Carbon\Carbon::parse($m->came_at, 'UTC')->tz('Europe/London')->format('l g:i A'), 'answered' => (bool) $m->sent_at];
        if ($id) { $m = self::mine($u)->where('sample', true)->where('id', $id)->first(); return $m ? $say($m) + ['email' => $m->body, 'draft' => $m->reply] : []; }
        return self::all($u)->where('sample', true)->take(20)->map(fn ($m) => $say($m) + ['starts' => mb_substr((string) preg_replace('/\s+/', ' ', $m->body), 0, 160)])->values()->all();
    }
}
