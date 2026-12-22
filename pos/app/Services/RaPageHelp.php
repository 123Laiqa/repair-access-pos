<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\{Carbon, Str};
use Illuminate\Validation\ValidationException;

/**
 * Page help (owner, 22 Dec 2026, RA_PAGE_HELP, off by default): Repair Access staff work on a shop's Facebook, Instagram,
 * TikTok and Google profile only after the shop owner says Yes, once per job or with a standing "Always allow".
 *
 * Rules: only pages the shop connected itself; only the shop's real owner answers (never a support identity); "Always allow"
 * covers routine jobs only and ends when it is turned off, the owner leaves, or the page is disconnected or connected again.
 * No password is ever asked for or kept, and staff never see a page's token.
 */
final class RaPageHelp
{
    public const PLACES = RaMarketing::POST_TARGETS;

    public static function enabled(): bool
    {
        return (bool) config('ra_page_help.enabled') && RaMarketing::enabled() && Schema::hasTable('ra_page_help_always');
    }

    /** Our own staff. A support identity inside a shop does not count. */
    public static function isStaff(?User $u): bool
    {
        return $u && !$u->trashed() && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->ra_support_grant_id;
    }

    /** The one person who may say Yes. */
    public static function isOwner(?User $u): bool
    {
        return $u && !$u->trashed() && $u->ra_role === 'owner' && $u->ra_status === 'active' && $u->ra_shop_id && !$u->ra_support_grant_id
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists();
    }

    /** Connected pages: place => ['name', 'ref']. The ref changes on every new connection, so old permission never carries over. */
    public static function connected(int $shop): array
    {
        $out = [];
        if (RaMarketing::socialOn()) {
            $rows = RaMarketing::connections($shop);
            foreach (['facebook', 'instagram', 'tiktok'] as $p) {
                $c = $rows->get($p);
                if ($c && $c->status === 'active') $out[$p] = ['name' => (string) $c->account_name, 'ref' => mb_substr($c->account_id.'@'.$c->created_at, 0, 160)];
            }
        }
        if (Schema::hasTable('ra_gbp_connections') && RaGbpApi::connected($shop)) {
            $c = RaGbpApi::connection($shop);
            $out['gbp'] = ['name' => 'Google Business Profile', 'ref' => $c->id.'@'.$c->created_at];
        }
        return $out;
    }

    /** Standing permissions still in force: place => row. */
    public static function always(int $shop): array
    {
        $now = self::connected($shop);
        $out = [];
        foreach (DB::table('ra_page_help_always')->where('ra_shop_id', $shop)->whereNull('revoked_at')->get() as $a) {
            if (($now[$a->place]['ref'] ?? null) !== $a->account_ref) continue;
            $by = User::find($a->granted_by);
            if (self::isOwner($by) && (int) $by->ra_shop_id === $shop) $out[$a->place] = $a;
        }
        return $out;
    }

    /** Staff ask. Returns the request id. A routine job under "Always allow" is approved on the spot. */
    public static function ask(User $staff, int $shop, array $d): int
    {
        abort_unless(self::isStaff($staff), 403);
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 404);
        $fail = fn (string $field, string $text) => throw ValidationException::withMessages([$field => $text]);
        $job = config('ra_page_help.jobs')[$d['job']] ?? $fail('job', 'Choose a job.');
        $page = self::connected($shop)[$d['place']] ?? $fail('place', 'This shop hasn\'t connected that page.');
        if (!in_array($d['place'], $job['places'], true)) $fail('job', '"'.$job['name'].'" isn\'t available for '.self::PLACES[$d['place']].'.');
        $design = $branch = null;
        if ($d['job'] === 'post') {
            if (!RaMarketing::socialOn()) $fail('job', 'Posting is switched off.');
            if (mb_strlen($d['words']) > ($d['place'] === 'gbp' ? RaGbpPosts::BODY_MAX : 2200)) $fail('words', 'That post is too long.');
            if (!empty($d['design_id'])) {
                $design = DB::table('ra_design_jobs')->where('id', $d['design_id'])->where('ra_shop_id', $shop)->where('status', 'done')->first();
                if (!$design) $fail('design_id', 'That picture or video isn\'t ready for this shop.');
            }
            if (!$design && in_array($d['place'], ['instagram', 'tiktok'], true)) $fail('design_id', 'Instagram and TikTok need a picture or video.');
            if ($d['place'] === 'gbp') {
                if ($design) $fail('design_id', 'Google posts here are words only.');
                if (RaGbpPosts::hasPhoneNumber($d['words'])) $fail('words', 'Google turns down posts with a phone number in them.');
                $branch = DB::table('ra_branches')->where('id', $d['branch_id'] ?? 0)->where('ra_shop_id', $shop)->value('id') ?? $fail('branch_id', 'Choose one of this shop\'s branches.');
            }
        }
        return DB::transaction(function () use ($staff, $shop, $d, $job, $page, $design, $branch) {
            $made = DB::table('ra_page_help_requests')->insertOrIgnore(['ra_shop_id' => $shop, 'place' => $d['place'], 'account_ref' => $page['ref'],
                'job' => $d['job'], 'words' => $d['words'], 'ra_design_job_id' => $design?->id, 'ra_branch_id' => $branch, 'request_key' => $d['request_key'],
                'asked_by' => $staff->id, 'expires_at' => now()->addDays((int) config('ra_page_help.answer_days')), 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('ra_page_help_requests')->where('request_key', $d['request_key'])->first();
            if (!$made) {
                abort_unless((int) $row->asked_by === (int) $staff->id && (int) $row->ra_shop_id === $shop, 409);
                return (int) $row->id; // the button was pressed twice
            }
            RaMarketing::audit($shop, $staff->id, 'page_help.asked', ['request' => $row->id, 'place' => $row->place, 'job' => $row->job]);
            $standing = $job['routine'] ? (self::always($shop)[$row->place] ?? null) : null;
            $standing ? self::approve($row, User::findOrFail($standing->granted_by), 'always') : self::tellOwners($row);
            return (int) $row->id;
        });
    }

    /** The owner's answer: yes, no, or always (yes now, and routine jobs on this page from here on). */
    public static function answer(User $owner, int $id, string $answer, string $via): void
    {
        abort_unless(self::isOwner($owner), 403, 'Only the shop owner can answer this.');
        DB::transaction(function () use ($owner, $id, $answer, $via) {
            $row = DB::table('ra_page_help_requests')->where('id', $id)->where('ra_shop_id', $owner->ra_shop_id)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_unless(self::state($row) === 'pending', 409, 'This has already been answered or has run out.');
            if ($answer === 'no') {
                self::close($row, 'declined', ['decided_by' => $owner->id, 'decided_via' => $via, 'decided_at' => now()]);
                RaMarketing::audit($row->ra_shop_id, $owner->id, 'page_help.declined', ['request' => $row->id, 'via' => $via]);
                return;
            }
            if ((self::connected((int) $row->ra_shop_id)[$row->place]['ref'] ?? null) !== $row->account_ref) {
                abort(409, 'That page was disconnected or connected again since this was asked. Ask our team to send it again.');
            }
            if ($answer === 'always') {
                abort_unless(config('ra_page_help.jobs')[$row->job]['routine'] ?? false, 422, 'This kind of job always needs its own Yes.');
                self::allowAlways($owner, $row->place, $via);
            }
            self::approve($row, $owner, $via);
        });
    }

    public static function allowAlways(User $owner, string $place, string $via): void
    {
        abort_unless(self::isOwner($owner), 403, 'Only the shop owner can allow this.');
        $page = self::connected((int) $owner->ra_shop_id)[$place] ?? null;
        abort_unless($page, 422, 'Connect that page first.');
        DB::table('ra_page_help_always')->updateOrInsert(['ra_shop_id' => $owner->ra_shop_id, 'place' => $place], ['account_ref' => $page['ref'],
            'granted_by' => $owner->id, 'granted_at' => now(), 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now()]);
        RaMarketing::audit((int) $owner->ra_shop_id, $owner->id, 'page_help.always_on', ['place' => $place, 'via' => $via]);
    }

    /** Turns "Always allow" off and stops everything it had let through that has not happened yet. Works even with the page gone. */
    public static function stopAlways(User $owner, string $place, string $via): int
    {
        abort_unless(self::isOwner($owner), 403, 'Only the shop owner can change this.');
        return DB::transaction(function () use ($owner, $place, $via) {
            $shop = (int) $owner->ra_shop_id;
            DB::table('ra_page_help_always')->where('ra_shop_id', $shop)->where('place', $place)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
            $n = 0;
            foreach (DB::table('ra_page_help_requests')->where('ra_shop_id', $shop)->where('place', $place)->where('status', 'approved')->where('decided_via', 'always')->get() as $row) {
                $n += self::halt($row) ? 1 : 0;
            }
            RaMarketing::audit($shop, $owner->id, 'page_help.always_off', ['place' => $place, 'via' => $via, 'stopped' => $n]);
            return $n;
        });
    }

    /** The owner changes their mind about one job before it happens. */
    public static function stop(User $owner, int $id): void
    {
        abort_unless(self::isOwner($owner), 403);
        DB::transaction(function () use ($owner, $id) {
            $row = DB::table('ra_page_help_requests')->where('id', $id)->where('ra_shop_id', $owner->ra_shop_id)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_unless($row->status === 'approved' && self::halt($row), 409, 'It is too late to stop this one.');
            RaMarketing::audit($row->ra_shop_id, $owner->id, 'page_help.stopped', ['request' => $row->id]);
        });
    }

    public static function withdraw(User $staff, int $id): void
    {
        abort_unless(self::isStaff($staff), 403);
        DB::transaction(function () use ($staff, $id) {
            $row = DB::table('ra_page_help_requests')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_unless($row->status === 'pending', 409, 'This has already been answered.');
            self::close($row, 'withdrawn');
            RaMarketing::audit($row->ra_shop_id, $staff->id, 'page_help.withdrawn', ['request' => $row->id]);
        });
    }

    /** A job done by hand: staff write down what they changed, and the shop can read it. */
    public static function finish(User $staff, int $id, string $note): void
    {
        abort_unless(self::isStaff($staff), 403);
        DB::transaction(function () use ($staff, $id, $note) {
            $row = DB::table('ra_page_help_requests')->where('id', $id)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_unless($row->job !== 'post' && self::state($row) === 'approved', 409, 'There is no Yes in force for this job.');
            DB::table('ra_page_help_requests')->where('id', $id)->update(['status' => 'done', 'done_by' => $staff->id, 'done_at' => now(), 'done_note' => $note, 'updated_at' => now()]);
            RaMarketing::audit($row->ra_shop_id, $staff->id, 'page_help.done', ['request' => $row->id]);
        });
    }

    /** Before posts go out: stops any whose page was disconnected or swapped since the owner said Yes. */
    public static function sweep(): int
    {
        if (!Schema::hasTable('ra_page_help_requests')) return 0;
        $n = 0;
        $rows = DB::table('ra_page_help_requests as r')->join('ra_social_posts as p', 'p.id', '=', 'r.ra_social_post_id')
            ->where('r.status', 'approved')->where('p.status', 'approved')->get(['r.*']);
        foreach ($rows as $row) {
            if ((self::connected((int) $row->ra_shop_id)[$row->place]['ref'] ?? null) !== $row->account_ref && self::halt($row)) $n++;
        }
        return $n;
    }

    /** What to show: a request can run out without anything being written. */
    public static function state(object $row): string
    {
        if (in_array($row->status, ['pending', 'approved'], true) && !$row->ra_social_post_id && $row->expires_at && Carbon::parse($row->expires_at)->isPast()) return 'expired';
        if ($row->status !== 'approved' || !$row->ra_social_post_id) return $row->status;
        return match (DB::table('ra_social_posts')->where('id', $row->ra_social_post_id)->value('status')) {
            'done' => 'posted', 'failed', 'partly' => 'failed', 'rejected' => 'stopped', default => 'posting',
        };
    }

    public const STATES = ['pending' => 'Waiting for the owner', 'approved' => 'Yes, go ahead', 'posting' => 'Yes, posting soon', 'posted' => 'Posted', 'failed' => 'Didn\'t post',
        'declined' => 'Owner said no', 'withdrawn' => 'Taken back', 'stopped' => 'Stopped', 'done' => 'Done', 'expired' => 'Ran out'];

    /** Rows ready to show, newest first. */
    public static function list(?int $shop, int $limit = 50): array
    {
        return DB::table('ra_page_help_requests as r')->join('ra_shops as s', 's.id', '=', 'r.ra_shop_id')
            ->leftJoin('ra_branches as b', 'b.id', '=', 'r.ra_branch_id')->leftJoin('users as d', 'd.id', '=', 'r.done_by')
            ->when($shop, fn ($q) => $q->where('r.ra_shop_id', $shop))->orderByRaw("case when r.status = 'pending' then 0 else 1 end")->orderByDesc('r.id')->limit($limit)
            ->get(['r.*', 's.name as shop_name', 'b.name as branch_name', 'd.name as done_name'])->map(function ($r) {
                $job = config('ra_page_help.jobs')[$r->job] ?? ['name' => $r->job, 'routine' => false, 'by_hand' => true];
                $r->state = self::state($r);
                $r->state_name = self::STATES[$r->state];
                $r->job_name = $job['name'];
                $r->routine = $job['routine'];
                $r->place_name = self::PLACES[$r->place] ?? $r->place;
                $r->error = $r->state === 'failed' ? DB::table('ra_social_post_targets')->where('ra_social_post_id', $r->ra_social_post_id)->value('error') : null;
                return $r;
            })->all();
    }

    public static function waiting(int $shop): int
    {
        return DB::table('ra_page_help_requests')->where('ra_shop_id', $shop)->where('status', 'pending')->where('expires_at', '>', now())->count();
    }

    /* ---------- inside ---------- */

    private static function approve(object $row, User $owner, string $via): void
    {
        $set = ['status' => 'approved', 'decided_by' => $owner->id, 'decided_via' => $via, 'decided_at' => now(), 'updated_at' => now(),
            'expires_at' => now()->addDays((int) config('ra_page_help.job_days'))];
        if ($row->job === 'post') {
            // Goes through the same post queue, checks and publishers as a post the shop writes itself.
            $post = RaMarketing::createPost(User::findOrFail($row->asked_by), (int) $row->ra_shop_id, ['targets' => [$row->place], 'caption' => $row->words,
                'design_id' => $row->ra_design_job_id, 'branch_id' => $row->ra_branch_id]);
            RaMarketing::decidePost((int) $row->ra_shop_id, $post, $owner, true, $via === 'always' ? 'Always allow' : null);
            $set['ra_social_post_id'] = $post;
        }
        DB::table('ra_page_help_requests')->where('id', $row->id)->update($set);
        self::clearBell($row);
        RaMarketing::audit($row->ra_shop_id, $via === 'always' ? null : $owner->id, 'page_help.approved', ['request' => $row->id, 'via' => $via, 'owner' => $owner->id]);
    }

    /** Stops approved work that has not happened. False when the post is already on its way. */
    private static function halt(object $row): bool
    {
        if ($row->ra_social_post_id && !DB::table('ra_social_posts')->where('id', $row->ra_social_post_id)->where('status', 'approved')
            ->update(['status' => 'rejected', 'decision_note' => 'Permission was taken back', 'updated_at' => now()])) return false;
        return (bool) DB::table('ra_page_help_requests')->where('id', $row->id)->where('status', 'approved')->update(['status' => 'stopped', 'updated_at' => now()]);
    }

    private static function close(object $row, string $status, array $more = []): void
    {
        DB::table('ra_page_help_requests')->where('id', $row->id)->update($more + ['status' => $status, 'updated_at' => now()]);
        self::clearBell($row);
    }

    private static function tellOwners(object $row): void
    {
        if (!Schema::hasTable('ra_user_notifications')) return;
        foreach (User::where('ra_shop_id', $row->ra_shop_id)->where('ra_role', 'owner')->where('ra_status', 'active')->whereNull('ra_support_grant_id')->pluck('id') as $u) {
            DB::table('ra_user_notifications')->insertOrIgnore(['user_id' => $u, 'ra_shop_id' => $row->ra_shop_id, 'kind' => 'page-help', 'dedupe_key' => 'page-help-'.$row->id,
                'title' => 'Can we work on your '.self::PLACES[$row->place].'?', 'body' => Str::limit($row->words, 160), 'path' => '/pos/marketing/page-help',
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private static function clearBell(object $row): void
    {
        if (Schema::hasTable('ra_user_notifications')) DB::table('ra_user_notifications')->where('dedupe_key', 'page-help-'.$row->id)->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
    }
}
