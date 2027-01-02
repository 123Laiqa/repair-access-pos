<?php

namespace App\Services\AgentChat;

use App\Models\User;
use App\Services\AgentPro\{AgentProSettings, EvaVoice};
use App\Services\RaBankTransfer;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * A limited trial of the typed chat that does jobs (owner, 30 Dec 2026): a few messages a day for some days, then the shop picks a plan.
 * With it come a few minutes of Eva calls in total. The days start with the shop's first typed message or call, not when the switch is turned on. Shops named in RA_AGENT_TYPED_SHOPS and
 * shops with an Eva plan are not on it. When it is used up the simple chat goes on, and support still reads every message.
 */
final class RaAgentTrial
{
    public const OFFER = 'Here are the plans. Pick one and pay by bank transfer. It starts once we have your payment.';

    public static function named(int $shop): bool
    {
        return $shop > 0 && !EvaVoice::named((string) config('ra_agent_typed.shops'), $shop) && EvaVoice::named((string) config('ra_agent_typed.trial_shops'), $shop)
            && Schema::hasColumn('ra_agent_shops', 'typed_from');
    }

    /** How the shop's trial stands, or null when it has none: a plan, or full use. @return array{of: int, left: int, ends: ?string, over: bool, eva: ?int}|null */
    public static function of(int $shop): ?array
    {
        if (!self::named($shop) || (AgentProSettings::ready() && AgentProSettings::tier($shop))) return null;
        $row = DB::table('ra_agent_shops')->where('ra_shop_id', $shop)->first();
        if ($own = self::own($shop, $row)) return ['of' => $own['messages'], 'left' => $own['over'] ? 0 : max(0, $own['messages'] - ($row && substr((string) $row->typed_day, 0, 10) === self::today() ? (int) $row->typed_used : 0)),
            'ends' => $own['ends'], 'over' => $own['over'], 'eva' => null];
        $of = max(0, (int) config('ra_agent_typed.trial_messages')); $last = $row?->typed_from ? self::last((string) $row->typed_from) : null;
        $over = $last !== null && self::today() > $last;
        return ['of' => $of, 'left' => $over ? 0 : max(0, $of - ($row && substr((string) $row->typed_day, 0, 10) === self::today() ? (int) $row->typed_used : 0)),
            'ends' => $last ? \Illuminate\Support\Carbon::parse($last)->format('j F') : null, 'over' => $over, 'eva' => self::talks($shop) ? self::pot($shop, $row?->typed_from, $over) : null];
    }

    /** This shop's own two weeks, as they stand today. Null when it has none, or a plan. @return array{messages: int, minutes: int, over: bool, ends: ?string}|null */
    private static function own(int $shop, ?object $row = null): ?array
    {
        if (!$o = self::ownPlan($shop)) return null;
        $row ??= DB::table('ra_agent_shops')->where('ra_shop_id', $shop)->first(); $from = $row?->own_from;
        $day = $from ? (int) \Illuminate\Support\Carbon::parse(substr((string) $from, 0, 10))->diffInDays(\Illuminate\Support\Carbon::parse(self::today())) : 0;
        $over = $from && $day >= 14; $second = $from && $day >= 7;
        return ['messages' => !$from ? (int) config('ra_agent_typed.trial_own_before') : $o[$second ? 4 : 2], 'minutes' => $over ? 0 : $o[$second ? 5 : 3], 'over' => $over,
            'ends' => $from ? \Illuminate\Support\Carbon::parse(substr((string) $from, 0, 10))->addDays(13)->format('j F') : null];
    }

    /** @return list<int>|null shop, login, messages and minutes of week 1, then of week 2 */
    private static function ownPlan(int $shop): ?array
    {
        foreach (explode(',', (string) config('ra_agent_typed.trial_own')) as $x)
            if (preg_match('/^\s*'.$shop.':\d+(:\d{1,4}){4}\s*$/', $x)) return self::named($shop) && Schema::hasColumn('ra_agent_shops', 'own_from') && !(AgentProSettings::ready() && AgentProSettings::tier($shop)) ? array_map('intval', explode(':', trim($x))) : null;
        return null;
    }

    /** Minutes a day of this shop's own two weeks: 0 when they are over, null when it has none. */
    public static function ownDay(int $shop): ?int
    {
        return self::own($shop)['minutes'] ?? null;
    }

    public static function ownOver(int $shop): bool
    {
        return self::own($shop)['over'] ?? false;
    }

    /** Someone signed in, in the browser or the app. The first time it is the login named for a shop's own two weeks, they start, with a fresh count. */
    public static function signedIn(?User $u): void
    {
        if (!$u || trim((string) config('ra_agent_typed.trial_own')) === '') return;
        try {
            if ((self::ownPlan((int) $u->ra_shop_id)[1] ?? 0) !== (int) $u->id || $u->ra_status !== 'active') return;
            DB::table('ra_agent_shops')->insertOrIgnore(['ra_shop_id' => $u->ra_shop_id, 'share' => true, 'created_at' => now(), 'updated_at' => now()]);
            $new = DB::table('ra_agent_shops')->where('ra_shop_id', $u->ra_shop_id)->whereNull('own_from')->update(['own_from' => self::today(), 'typed_from' => self::today(), 'typed_day' => null, 'typed_used' => 0, 'updated_at' => now()]);
            if ($new) DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => 'agent.own_trial_started', 'details' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        } catch (\Throwable $e) { report($e); } // never in the way of a sign-in
    }

    /** For the person's screen: the trial, and for the owner the plans that can be paid for. */
    public static function shown(User $u): ?array
    {
        $t = self::of((int) $u->ra_shop_id);
        return $t ? $t + ['offer' => RaBankTransfer::offer($u)] : null;
    }

    /** Seconds of Eva left in the trial, calls and push to talk together. Null when this shop's minutes are not the trial's. */
    public static function seconds(int $shop): ?int
    {
        return self::of($shop)['eva'] ?? null;
    }

    /** The first day of the trial, or today while it has not started. */
    public static function since(int $shop): string
    {
        return substr((string) (DB::table('ra_agent_shops')->where('ra_shop_id', $shop)->value('typed_from') ?: self::today()), 0, 10);
    }

    /** A call starts the trial's days too. */
    public static function called(int $shop): void
    {
        if (self::seconds($shop) === null) return;
        DB::table('ra_agent_shops')->insertOrIgnore(['ra_shop_id' => $shop, 'share' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_agent_shops')->where('ra_shop_id', $shop)->whereNull('typed_from')->update(['typed_from' => self::today(), 'updated_at' => now()]);
    }

    /** A shop that was given its own or longer minutes keeps them. */
    private static function talks(int $shop): bool
    {
        return EvaVoice::on($shop) && !EvaVoice::ownMinutes($shop);
    }

    private static function pot(int $shop, ?string $from, bool $over): int
    {
        if ($over) return 0;
        $used = DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', '>=', substr($from ?: self::today(), 0, 10))->selectRaw('coalesce(sum(voice_seconds + ptt_seconds), 0) as s')->value('s');
        return max(0, (int) config('ra_agent_typed.trial_eva_minutes') * 60 - (int) $used);
    }

    /** Takes one message from the trial. Null when it may go on, else why not, in words for the person. */
    public static function take(int $shop): ?string
    {
        if (!self::of($shop)) return null;
        return DB::transaction(function () use ($shop) {
            DB::table('ra_agent_shops')->insertOrIgnore(['ra_shop_id' => $shop, 'share' => true, 'created_at' => now(), 'updated_at' => now()]);
            $q = DB::table('ra_agent_shops')->where('ra_shop_id', $shop); $row = (clone $q)->lockForUpdate()->first(); $t = self::of($shop);
            if ($t['over']) return 'Your trial of the full chat with Eva has ended. You can upgrade at any time';
            if ($t['left'] < 1) return "Today's {$t['of']} trial messages are used up. More come tomorrow, or you can upgrade at any time";
            $new = substr((string) $row->typed_day, 0, 10) !== self::today();
            $q->update(['typed_from' => $row->typed_from ?: self::today(), 'typed_day' => self::today(), 'typed_used' => $new ? 1 : (int) $row->typed_used + 1, 'updated_at' => now()]);
            return null;
        });
    }

    /** Google gave no answer at all, so that message is not charged to the trial. */
    public static function back(int $shop): void
    {
        if (self::of($shop)) DB::table('ra_agent_shops')->where('ra_shop_id', $shop)->where('typed_day', self::today())->where('typed_used', '>', 0)->decrement('typed_used');
    }

    /** The trial has ended: the owner is offered the plans, once a day in each chat. */
    public static function offer(User $u, object $t): void
    {
        if (!(self::of((int) $u->ra_shop_id)['over'] ?? false) || !RaBankTransfer::offer($u)) return;
        if (DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->where('sender', 'system')->where('data', json_encode(['type' => 'plans']))->where('created_at', '>=', now()->startOfDay())->exists()) return;
        RaAgentChat::answer($t, self::OFFER, ['type' => 'plans']);
    }

    /** "Upgrade": the support team gets it in this chat and answers there. Nothing is bought or changed here. */
    public static function upgrade(User $u, string $body): ?string
    {
        if (!self::of((int) $u->ra_shop_id) || !preg_match('/^(please |can (i|we) |(i|we)( would|d)? (want|like) to |how (do|can) (i|we) )*upgrade( please| now| (my|our) (plan|shop)| repair agent| to| eva| lite| standard| plus| pro)*$/', trim(preg_replace('/[^\p{L}]+/u', ' ', mb_strtolower(str_replace(["'", '’'], '', $body))) ?? ''))) return null;
        if (RaBankTransfer::offer($u)) return self::OFFER.' If you need help, ask here and our team will answer.';
        return $u->ra_role === 'owner' ? 'Thank you. Our team can see this and will answer here with the plans and prices. Nothing changes until you choose one.' : 'Only the shop owner can upgrade. Please ask them to press Upgrade in their own chat.';
    }

    private static function today(): string
    {
        return now()->toDateString(); // the same day the shop's other limits are counted by
    }

    private static function last(string $from): string
    {
        return \Illuminate\Support\Carbon::parse(substr($from, 0, 10))->addDays(max(1, (int) config('ra_agent_typed.trial_days')) - 1)->toDateString();
    }
}
