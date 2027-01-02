<?php

namespace App\Services\AgentChat;

use App\Models\User;
use App\Services\AgentPro\{AgentProSettings, EvaTopups, EvaVoice};
use App\Services\RaSupportChat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Who can use what": how much of the shop's Repair Agent allowance each employee gets. What isn't given stays the owner's.
 * The shop's own limits (AgentPro, EvaVoice) always apply as well, so nobody can use more than the shop has.
 */
final class RaAgentShares
{
    /** What is shared => where it is counted. */
    public const KINDS = ['messages' => 'messages', 'ptt' => 'ptt_seconds', 'live' => 'voice_seconds'];

    /** What the shop has: kind => [how many (messages or minutes), "day" or "month"]. */
    public static function plan(int $shop): array
    {
        $tier = AgentProSettings::ready() ? AgentProSettings::tier($shop) : null;
        $voice = EvaVoice::on($shop) && EvaVoice::hasKey();
        $own = EvaVoice::testing($shop) ? null : $tier; // while testing, the daily limit replaces the plan's minutes
        $trial = $voice && RaAgentTrial::seconds($shop) !== null ? [(int) config('ra_agent_typed.trial_eva_minutes'), 'trial'] : null; // one pot for both ways of talking
        return [
            'messages' => [$tier ? $tier['messages'] : (int) config('ra_agent_chat.day_messages'), 'day'],
            'ptt' => !$voice ? [0, 'day'] : $trial ?? ($own && $own['ptt'] > 0 ? [$own['ptt'], 'month'] : [EvaVoice::dayMinutes($shop, 'ptt'), 'day']),
            'live' => !$voice ? [0, 'day'] : $trial ?? ($own ? [$own['voice'], 'month'] : [EvaVoice::dayMinutes($shop, 'live'), 'day']),
        ];
    }

    public static function shared(int $shop): bool
    {
        return (bool) (DB::table('ra_agent_shops')->where('ra_shop_id', $shop)->value('share') ?? true);
    }

    /** The shop's employees with what each was given. */
    public static function staff(int $shop): \Illuminate\Support\Collection
    {
        $people = User::query()->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereNull('ra_support_grant_id')->where('ra_role', '!=', 'owner')
            ->whereIn('ra_role', (array) config('ra_support_chat.shop_roles'))->orderBy('name')->get(['id', 'name', 'ra_role']);
        $set = DB::table('ra_agent_people')->where('ra_shop_id', $shop)->whereIn('user_id', $people->pluck('id'))->get()->keyBy('user_id');
        $each = min((int) config('ra_agent_chat.staff_messages'), intdiv(self::plan($shop)['messages'][0], $people->count() + 1));
        return $people->map(fn ($p) => (object) ['id' => (int) $p->id, 'name' => $p->name, 'role' => $p->ra_role, 'messages' => (int) ($set[$p->id]->messages ?? $each),
            'ptt' => (int) ($set[$p->id]->ptt ?? 0), 'live' => (int) ($set[$p->id]->live ?? 0)]);
    }

    /** Messages or minutes this person may use in the period. Owners share whatever isn't given out. */
    public static function limit(User $u, string $kind): int
    {
        $shop = (int) $u->ra_shop_id;
        $staff = self::shared($shop) ? self::staff($shop) : collect();
        if ($u->ra_role === 'owner') {
            [$all, $given] = [self::plan($shop)[$kind][0], (int) $staff->sum($kind)];
            // Minutes given out from a plan's month can add up to more than one test day: the owner is not shut out by that.
            return $kind !== 'messages' && $given >= $all && EvaVoice::testing($shop) ? $all : max(0, $all - $given);
        }
        return (int) ($staff->firstWhere('id', (int) $u->id)->$kind ?? 0);
    }

    /** Messages, or seconds, this person has left right now. */
    public static function left(User $u, string $kind): int
    {
        $shop = (int) $u->ra_shop_id;
        if (!$limit = self::limit($u, $kind)) return 0;
        $since = match (self::plan($shop)[$kind][1]) { 'month' => now()->startOfMonth()->toDateString(), 'trial' => RaAgentTrial::since($shop), default => now()->toDateString() };
        $who = $u->ra_role === 'owner' ? User::query()->where('ra_shop_id', $shop)->where('ra_role', 'owner')->pluck('id') : [$u->id];
        $used = (int) DB::table('ra_agent_people_use')->where('ra_shop_id', $shop)->whereIn('user_id', $who)->where('day', '>=', $since)->sum(self::KINDS[$kind]);
        $mine = $limit * ($kind === 'messages' ? 1 : 60) - $used;
        $all = $kind === 'messages' ? self::plan($shop)['messages'][0] - (int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->value('messages')
            : EvaVoice::secondsLeft($shop, $kind);
        return max(0, min($mine, $all));
    }

    /** For the message box: which buttons to show, and what to say when one is used up. */
    public static function buttons(User $u): array
    {
        $out = ['messages' => self::left($u, 'messages')]; $extra = EvaTopups::forPerson($u); $ended = RaAgentTrial::ownOver((int) $u->ra_shop_id);
        foreach (['ptt', 'live'] as $k) {
            $limit = self::limit($u, $k);
            $left = ($limit ? self::left($u, $k) : 0) + $extra;
            // A new month only helps when the month itself is used up; until then more comes back tomorrow.
            $per = self::plan((int) $u->ra_shop_id)[$k][1];
            $month = $per === 'month' && $limit && self::monthGone($u, $k, $limit);
            $out[$k] = ['on' => $limit > 0 || $extra > 0 || $ended, 'seconds' => $left, 'back' => $per === 'trial' || $ended ? 'when you upgrade' : ($month ? 'next month' : 'tomorrow')];
        }
        return $out;
    }

    /**
     * What this person has used, for the bars: today and this month. A limit is shown only where one is really set, and only for the
     * period it is set for. Owners share one number, as they do for the limits themselves.
     */
    public static function use(User $u): array
    {
        $shop = (int) $u->ra_shop_id;
        $who = $u->ra_role === 'owner' ? User::query()->where('ra_shop_id', $shop)->where('ra_role', 'owner')->pluck('id') : [$u->id];
        $rows = DB::table('ra_agent_people_use')->where('ra_shop_id', $shop)->whereIn('user_id', $who)->where('day', '>=', now()->startOfMonth()->toDateString())->get();
        $plan = self::plan($shop);
        $out = [];
        foreach (['today' => $rows->filter(fn ($r) => substr((string) $r->day, 0, 10) === now()->toDateString()), 'month' => $rows] as $when => $set) {
            $out[$when] = ['tasks' => ['used' => (int) $set->sum('tasks'), 'limit' => null], 'text' => ['used' => (int) $set->sum('messages'), 'limit' => null]];
            foreach (['live' => 'voice_seconds', 'ptt' => 'ptt_seconds'] as $k => $col) $out[$when][$k] = ['used' => (int) ceil($set->sum($col) / 60),
                'limit' => $plan[$k][1] === ($when === 'today' ? 'day' : 'month') ? self::limit($u, $k) : null];
        }
        return $out;
    }

    private static function monthGone(User $u, string $kind, int $limit): bool
    {
        $shop = (int) $u->ra_shop_id;
        $since = now()->startOfMonth()->toDateString();
        $col = self::KINDS[$kind];
        $shopUsed = (int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', '>=', $since)->sum($col);
        $mine = (int) DB::table('ra_agent_people_use')->where('ra_shop_id', $shop)->where('user_id', $u->id)->where('day', '>=', $since)->sum($col);
        return $limit * 60 - $mine < 20 || self::plan($shop)[$kind][0] * 60 - $shopUsed < 20;
    }

    public static function count(int $shop, int $user, string $column, int $by, ?string $day = null): void
    {
        $day ??= now()->toDateString();
        DB::table('ra_agent_people_use')->insertOrIgnore(['ra_shop_id' => $shop, 'user_id' => $user, 'day' => $day, 'created_at' => now(), 'updated_at' => now()]);
        $row = DB::table('ra_agent_people_use')->where('user_id', $user)->where('day', $day);
        $by >= 0 ? $row->increment($column, $by, ['updated_at' => now()]) : $row->where($column, '>=', -$by)->decrement($column, -$by, ['updated_at' => now()]);
    }

    public static function keep(int $shop, bool $share): void
    {
        DB::table('ra_agent_shops')->updateOrInsert(['ra_shop_id' => $shop], ['share' => $share, 'updated_at' => now(), 'created_at' => now()]);
    }

    /** The owner sets one employee's numbers. Together they can never be more than the shop has. */
    public static function give(int $shop, int $user, array $n): void
    {
        DB::transaction(function () use ($shop, $user, $n) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->value('id');
            $staff = self::staff($shop);
            abort_unless($staff->contains('id', $user), 404);
            foreach (self::plan($shop) as $kind => [$most, $per]) {
                $free = $most - (int) $staff->where('id', '!=', $user)->sum($kind);
                $now = $staff->firstWhere('id', $user)->$kind;
                // Lowering a number is always allowed, even if the shop's plan has since become smaller.
                if ($n[$kind] > max(0, $free) && $n[$kind] > $now) throw ValidationException::withMessages([$kind => 'You have '.max(0, $free).($kind === 'messages' ? ' messages' : ' minutes')." a $per to give this person."]);
            }
            DB::table('ra_agent_people')->updateOrInsert(['user_id' => $user], array_intersect_key($n, self::KINDS) + ['ra_shop_id' => $shop, 'updated_at' => now()]);
        });
    }

    public static function table(int $shop): array
    {
        $plan = self::plan($shop);
        $staff = self::staff($shop);
        return ['share' => self::shared($shop), 'plan' => $plan, 'staff' => $staff->values()->all(),
            'mine' => collect($plan)->map(fn ($p, $k) => max(0, $p[0] - (self::shared($shop) ? (int) $staff->sum($k) : 0)))->all()];
    }

    /** Someone who may use the chat at all: the same people as the support chat. */
    public static function allowed(?User $u): bool
    {
        return $u !== null && RaSupportChat::shopUser($u);
    }
}
