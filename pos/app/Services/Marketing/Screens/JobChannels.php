<?php

namespace App\Services\Marketing\Screens;

use App\Models\User;
use App\Services\Till\RaTillExtras;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Where each repair came from, and what it left after its cost. Only money paid at the till counts as earned back.
 * "Google" said at the counter stays its own answer: nobody can tell an advert from the free profile by asking.
 */
final class JobChannels
{
    /** The one-tap answers to "How did they find us?". */
    public const ANSWERS = ['walked' => 'Walked past', 'before' => 'Been here before', 'friend' => 'A friend', 'google' => 'Google', 'bing' => 'Bing',
        'facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'unsaid' => "Didn't say"];
    /** Answers that are not marketing. */
    public const NOT_MARKETING = ['walked', 'before', 'friend', 'unsaid'];
    public const HOW = ['call' => 'Matched to a call', 'message' => 'Matched to a message', 'asked' => 'Asked at the counter', 'website' => 'Website booking'];

    public static function name(?string $channel): string
    {
        return ['google' => 'Google, not sure which', 'bing' => 'Bing, not sure which'][$channel] ?? Screens::CHANNELS[$channel][0] ?? self::ANSWERS[$channel] ?? 'Not recorded';
    }

    public static function set(object $repair, string $channel, string $how, ?int $by): void
    {
        DB::table('ra_repair_channels')->updateOrInsert(['ra_repair_id' => $repair->id],
            ['ra_shop_id' => $repair->ra_shop_id, 'channel' => $channel, 'how' => $how, 'set_by' => $by, 'set_at' => now(), 'updated_at' => now()]);
    }

    public static function setCost(object $repair, int $pence, int $by): void
    {
        DB::table('ra_repair_channels')->updateOrInsert(['ra_repair_id' => $repair->id], ['ra_shop_id' => $repair->ra_shop_id, 'cost_pence' => $pence, 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $by, 'ra_shop_id' => $repair->ra_shop_id, 'action' => 'marketing.job_cost_saved',
            'details' => json_encode(['repair_id' => $repair->id, 'cost_pence' => $pence]), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Ties a call or message to a job. Each job has at most one, and an answered one is never answered twice. */
    public static function match(object $contact, object $repair, int $by): void
    {
        DB::transaction(function () use ($contact, $repair, $by) {
            DB::table('ra_repairs')->where('id', $repair->id)->lockForUpdate()->value('id');
            if (DB::table('ra_marketing_contacts')->where('ra_repair_id', $repair->id)->exists()) throw ValidationException::withMessages(['repair' => 'That job is already matched to another call or message.']);
            $n = DB::table('ra_marketing_contacts')->where('id', $contact->id)->whereNull('outcome')
                ->update(['outcome' => 'job', 'ra_repair_id' => $repair->id, 'answered_by' => $by, 'answered_at' => now(), 'updated_at' => now()]);
            if ($n) self::set($repair, $contact->channel, $contact->kind, $by);
        });
    }

    // ---- The question while booking ----

    public static function asks(int $shop): bool
    {
        return Screens::on($shop) && (bool) StaffReminders::rules($shop)->is_on;
    }

    /** Calls and messages from the last four hours that nobody has matched yet, newest first. */
    public static function candidates(int $shop, array $branches): Collection
    {
        return self::open($shop, $branches)->where('external_id', 'not like', 'buyer:%')->where('happened_at', '>=', now()->subHours(4))->orderByDesc('happened_at')->limit(3)->get();
    }

    public static function open(int $shop, array $branches)
    {
        $q = DB::table('ra_marketing_contacts')->where('ra_shop_id', $shop)->whereNull('outcome')->where(fn ($q) => $q->whereNull('ra_branch_id')->orWhereIn('ra_branch_id', $branches));
        return \App\Services\Marketing\AdsShopLink::scopeContacts($q, $shop, $branches);
    }

    /** Saves the answer given while booking. */
    public static function answered(User $u, int $repairId, ?string $found, ?int $contactId): void
    {
        $repair = DB::table('ra_repairs')->where('ra_shop_id', $u->ra_shop_id)->where('id', $repairId)->first();
        if (!$repair || DB::table('ra_repair_channels')->where('ra_repair_id', $repairId)->whereNotNull('channel')->exists()) return; // the same booking sent twice
        $c = $contactId ? self::open((int) $u->ra_shop_id, [(int) $repair->ra_branch_id])->where('id', $contactId)->first() : null;
        if ($c) self::match($c, $repair, (int) $u->id);
        elseif (isset(self::ANSWERS[$found])) self::set($repair, $found, 'asked', (int) $u->id);
    }

    // ---- The money ----

    /**
     * Every job with a marketing channel booked between two UK days.
     * paid: at the till less refunds. cost: typed by staff, or the parts on the ticket; null when nobody saved one.
     */
    public static function jobs(int $shop, array $branches, string $from, string $to, ?string $channel = null): Collection
    {
        [$a, $b] = self::between($from, $to);
        $rows = DB::table('ra_repair_channels as c')->join('ra_repairs as r', 'r.id', '=', 'c.ra_repair_id')->leftJoin('ra_customers as p', 'p.id', '=', 'r.ra_customer_id')
            ->where('c.ra_shop_id', $shop)->whereIn('r.ra_branch_id', $branches)->whereNotNull('c.channel')->whereNotIn('c.channel', self::NOT_MARKETING)
            ->when($channel, fn ($q) => $q->where('c.channel', $channel))->where('r.status', '!=', 'cancelled')->where('r.created_at', '>=', $a)->where('r.created_at', '<', $b)
            ->orderByDesc('r.id')->limit(2000)->get(['r.id', 'r.ra_shop_id', 'r.ra_branch_id', 'r.created_at', 'r.device_model', 'r.fault', 'r.status', 'r.quote_pence', 'c.channel', 'c.how', 'c.cost_pence', 'p.name as customer']);
        $parts = self::parts($rows->pluck('id'));
        $money = self::moneyIds($rows->pluck('id'));
        foreach ($rows as $r) {
            $r->paid = isset($money[$r->id]) ? self::paid($r) : 0;
            $r->cost = $r->cost_pence !== null ? (int) $r->cost_pence : ($parts[$r->id] ?? null);
        }
        return $rows;
    }

    /** UK days as UTC times, the end day included. */
    public static function between(string $from, string $to): array
    {
        return [CarbonImmutable::parse($from, 'Europe/London')->startOfDay()->utc(), CarbonImmutable::parse($to, 'Europe/London')->startOfDay()->addDay()->utc()];
    }

    /** Parts cost per ticket. A ticket with any part that has no cost price has no known cost. */
    public static function parts(Collection $ids): array
    {
        $out = [];
        foreach ($ids->chunk(500) as $some) foreach (DB::table('ra_repair_parts')->whereIn('ra_repair_id', $some)->groupBy('ra_repair_id')->selectRaw('ra_repair_id, SUM(quantity * unit_cost_pence) c, MIN(unit_cost_pence) low')->get() as $p) {
            if ((int) $p->low > 0) $out[$p->ra_repair_id] = (int) $p->c;
        }
        return $out;
    }

    private static function moneyIds(Collection $ids): array
    {
        $out = collect();
        foreach ($ids->chunk(500) as $some) {
            $out = $out->concat(DB::table('ra_repair_sale_links')->whereIn('ra_repair_id', $some)->pluck('ra_repair_id'));
            if (Schema::hasTable('ra_till_extras')) $out = $out->concat(DB::table('ra_till_extras')->whereIn('ra_repair_id', $some)->whereNotNull('ra_sale_id')->pluck('ra_repair_id'));
        }
        return $out->flip()->all();
    }

    /** The till already takes refunds off its own repair lines; here the ones on a linked receipt come off too. */
    private static function paid(object $r): int
    {
        $linked = DB::table('ra_repair_sale_links')->where('ra_repair_id', $r->id)->whereNotIn('ra_sale_id', DB::table('ra_till_extras')->where('ra_repair_id', $r->id)->whereNotNull('ra_sale_id')->select('ra_sale_id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_sale_voids as v')->whereColumn('v.ra_sale_id', 'ra_repair_sale_links.ra_sale_id')->where('v.status', '!=', 'rejected'))->pluck('ra_sale_id');
        $back = $linked->isEmpty() ? 0 : (int) DB::table('ra_sale_refunds')->whereIn('ra_sale_id', $linked)->whereIn('status', ['pending', 'completed'])->sum('amount_pence');
        return max(0, RaTillExtras::repairPaid($r) - $back);
    }

    /**
     * The sum for some jobs. A paid job with no cost saved is left out of the profit and counted as left out.
     * @return array{jobs:int, waiting:int, earned:int, cost:int, spent:int, left_out:int, left_out_pence:int, profit:int}
     */
    public static function sum(Collection $jobs, int $spent): array
    {
        $done = $jobs->filter(fn ($j) => $j->paid > 0);
        $none = $done->filter(fn ($j) => $j->cost === null);
        $s = ['jobs' => $done->count(), 'waiting' => $jobs->count() - $done->count(), 'earned' => (int) $done->sum('paid'), 'cost' => (int) $done->sum(fn ($j) => (int) $j->cost), 'spent' => $spent,
            'left_out' => $none->count(), 'left_out_pence' => (int) $none->sum('paid')];
        return $s + ['profit' => $s['earned'] - $s['cost'] - $spent - $s['left_out_pence']];
    }
}
