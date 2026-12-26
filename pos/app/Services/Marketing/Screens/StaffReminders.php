<?php

namespace App\Services\Marketing\Screens;

use App\Models\User;
use App\Support\RaActiveBranch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Eva's reminders to staff: a call or message with no job, a job with no cost, "how did they find us?" left empty, and the
 * monthly listings check. A reminder counts only when somebody signed in really saw it, so nobody is counted down overnight.
 */
final class StaffReminders
{
    public const TOPICS = ['call' => ['A Google or Bing call with no job', 'Pick the job, or say nobody came'], 'cost' => ['A job with no cost saved', 'So it can count in your profit'],
        'source' => ['“How did they find us?” left empty', 'For walk-ins'], 'message' => ['A Facebook or Instagram message with no job', 'Same as a call'], 'listings' => ['Listings to check by hand', 'Once a month']];
    public const FIRST = [10 => '10 minutes', 30 => '30 minutes', 60 => '1 hour'];
    public const EVERY = [30 => '30 minutes', 60 => '1 hour', 120 => '2 hours'];
    public const AFTER = [1 => '1 reminder', 2 => '2 reminders', 3 => '3 reminders', 5 => '5 reminders'];
    private const ROLES = ['owner', 'manager', 'cashier', 'staff', 'technician'];

    public static function rules(int $shop): object
    {
        $r = DB::table('ra_marketing_rules')->where('ra_shop_id', $shop)->first();
        if (!$r) {
            DB::table('ra_marketing_rules')->insertOrIgnore(['ra_shop_id' => $shop, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $r = DB::table('ra_marketing_rules')->where('ra_shop_id', $shop)->first();
        }
        $r->people = json_decode($r->people ?? '', true) ?: [];
        $r->topics = (json_decode($r->topics ?? '', true) ?: []) + array_fill_keys(array_keys(self::TOPICS), true);
        return $r;
    }

    public static function people(int $shop): Collection
    {
        $all = User::query()->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereIn('ra_role', self::ROLES)->orderBy('name')->get(['id', 'name', 'ra_role', 'ra_shop_id']);
        $said = self::rules($shop)->people;
        $team = $all->contains(fn ($u) => $u->ra_role !== 'owner');
        // Until the owner chooses: everyone at the counter. Technicians don't take calls; the owner only when working alone.
        return $all->each(function ($u) use ($said, $team) { $u->reminded = (bool) ($said[$u->id] ?? ($u->ra_role === 'owner' ? !$team : $u->ra_role !== 'technician')); });
    }

    /**
     * Everything still waiting in these branches, oldest first.
     * @return Collection<object{key:string, kind:string, at:CarbonImmutable, title:string, more:string, user:?int, channel:?string, contact:?object, repair:?object}>
     */
    public static function waiting(int $shop, array $branches, ?object $rules = null): Collection
    {
        $rules ??= self::rules($shop);
        $since = max((string) $rules->started_at, now()->subDays(14)->toDateTimeString());
        $on = $rules->topics; $out = collect();
        $item = fn (string $key, string $kind, string $at, string $title, string $more, array $x = []) => (object) ($x + ['key' => $key, 'kind' => $kind, 'at' => CarbonImmutable::parse($at), 'title' => $title, 'more' => $more, 'user' => null, 'channel' => null, 'contact' => null, 'repair' => null]);
        foreach (JobChannels::open($shop, $branches)->where('external_id', 'not like', 'buyer:%')->where('happened_at', '>=', $since)->orderBy('happened_at')->limit(100)->get() as $c) {
            if (empty($on[$c->kind])) continue;
            $out->push($item("$c->kind:$c->id", $c->kind, $c->happened_at, self::contactTitle($c), self::contactMore($c), ['contact' => $c, 'channel' => $c->channel]));
        }
        $jobs = fn () => DB::table('ra_repairs as r')->leftJoin('ra_repair_channels as c', 'c.ra_repair_id', '=', 'r.id')->leftJoin('ra_customers as p', 'p.id', '=', 'r.ra_customer_id')
            ->where('r.ra_shop_id', $shop)->whereIn('r.ra_branch_id', $branches)->where('r.status', '!=', 'cancelled')->whereNotNull('r.created_by')->orderBy('r.id')->limit(100);
        $cols = ['r.id', 'r.ra_shop_id', 'r.ra_branch_id', 'r.created_by', 'r.assigned_to', 'r.created_at', 'r.updated_at', 'r.device_model', 'r.fault', 'p.name as customer', 'c.channel'];
        // Only jobs booked at the counter: brought-over tickets and website bookings are never asked about.
        if (!empty($on['source'])) foreach ($jobs()->whereNull('c.channel')->where('r.created_at', '>=', $since)->whereExists(fn ($q) => $q->selectRaw('1')->from('ra_repair_events as e')->whereColumn('e.ra_repair_id', 'r.id')
            ->whereNull('e.old_status')->where(fn ($w) => $w->where('e.note', 'Ticket created')->orWhere('e.note', 'like', 'Fast counter booking%')))->get($cols) as $r) {
            $out->push($item("source:$r->id", 'source', $r->created_at, self::jobName($r), 'How did they find us?', ['repair' => $r, 'user' => (int) $r->created_by]));
        }
        if (!empty($on['cost'])) {
            $rows = $jobs()->whereNotNull('c.channel')->whereNotIn('c.channel', JobChannels::NOT_MARKETING)->whereNull('c.cost_pence')->whereIn('r.status', ['ready', 'completed', 'collected'])->where('r.created_at', '>=', $since)->get($cols);
            $known = JobChannels::parts($rows->pluck('id'));
            foreach ($rows as $r) if (!isset($known[$r->id])) $out->push($item("cost:$r->id", 'cost', $r->updated_at, self::jobName($r), 'What did the parts cost you?', ['repair' => $r, 'user' => (int) $r->created_by]));
        }
        if (!empty($on['listings']) && !DB::table('ra_seo_listings')->where('ra_shop_id', $shop)->where('kind', 'directory')->where('checked_on', '>=', now()->subMonthNoOverflow()->toDateString())->exists()
            && now()->subMonthNoOverflow()->gte($rules->started_at)) {
            $m = now('Europe/London');
            $out->push($item('listings:'.$m->format('Y-m'), 'listings', $m->startOfMonth()->utc()->toDateTimeString(), 'Check your business listings', count((array) config('ra_listing_sites.national')).' places, once a month'));
        }
        $gone = DB::table('ra_marketing_reminders')->where('ra_shop_id', $shop)->whereNotNull('left_out_at')->pluck('item')->flip();
        return $out->reject(fn ($i) => isset($gone[$i->key]))->sortBy(fn ($i) => $i->at->getTimestamp())->values();
    }

    public static function contactTitle(object $c): string
    {
        $n = ['google_ads' => 'Google', 'bing_ads' => 'Bing'][$c->channel] ?? Screens::CHANNELS[$c->channel][0] ?? 'Unknown';
        return CarbonImmutable::parse($c->happened_at)->tz('Europe/London')->format('g:i A').' '.$n.' '.$c->kind;
    }

    public static function contactMore(object $c): string
    {
        $s = (int) $c->seconds;
        return implode(', ', array_filter([$c->who, $s ? ($s < 60 ? "$s seconds" : intdiv($s, 60).' min'.($s % 60 ? ' '.($s % 60).' sec' : '')) : null, $c->place, $c->about ? 'asked about '.$c->about : null])) ?: 'No other details given';
    }

    public static function jobName(object $r): string
    {
        return trim(($r->customer ?: 'Customer').', '.trim($r->device_model.' '.mb_strimwidth((string) $r->fault, 0, 40, '…')), ', ').', #RA-R'.$r->id;
    }

    /** Jobs that could belong to a call or message: booked in the next hours, same branch, not matched yet. The first is the best guess. */
    public static function guesses(object $c, array $branches, ?User $u = null): Collection
    {
        $at = CarbonImmutable::parse($c->happened_at);
        return DB::table('ra_repairs as r')->leftJoin('ra_customers as p', 'p.id', '=', 'r.ra_customer_id')->where('r.ra_shop_id', $c->ra_shop_id)->whereIn('r.ra_branch_id', $c->ra_branch_id ? array_intersect($branches, [(int) $c->ra_branch_id]) : $branches)
            ->where('r.created_at', '>=', $at)->where('r.created_at', '<', $at->addDays(3))->where('r.status', '!=', 'cancelled')
            ->when($u?->ra_role === 'technician', fn ($q) => $q->where('r.assigned_to', $u->id))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('ra_marketing_contacts as m')->whereColumn('m.ra_repair_id', 'r.id'))
            ->orderBy('r.created_at')->limit(8)->get(['r.id', 'r.device_model', 'r.fault', 'r.created_at', 'p.name as customer']);
    }

    // ---- What a person sees ----

    /**
     * The panel at the top of this person's pages, or null. Looking at it is what counts a reminder.
     * @return array{items:Collection, more:int, times:int, of:int, say:?string}|null
     */
    public static function panel(User $u): ?array
    {
        $shop = (int) $u->ra_shop_id;
        if (!Screens::on($shop) || !($rules = self::rules($shop))->is_on || !in_array($u->ra_role, self::ROLES, true)) return null;
        if (!(self::people($shop)->firstWhere('id', $u->id)?->reminded)) return null;
        $branches = self::branches($u);
        $seen = DB::table('ra_marketing_reminders')->where('ra_shop_id', $shop)->get()->keyBy('item');
        $due = self::waiting($shop, $branches, $rules)->filter(fn ($i) => (!$i->user || $i->user === (int) $u->id) && $i->at->addMinutes($rules->first_minutes)->isPast()
            && !($seen[$i->key]->told_at ?? null) && ($i->kind !== 'listings' || in_array($u->ra_role, ['owner', 'manager'], true))
            && ($u->ra_role !== 'technician' || !$i->repair || (int) $i->repair->assigned_to === (int) $u->id))->values();
        $times = 0; $say = null;
        $show = $due->take(3)->filter(function ($i) use ($seen, $rules, $u, $shop, &$times, &$say) {
            $r = $seen[$i->key] ?? null;
            $next = !$r?->last_at || CarbonImmutable::parse($r->last_at)->addMinutes($rules->every_minutes)->isPast();
            $n = (int) ($r->times ?? 0);
            if ($next && $n < $rules->tell_after) {
                if (!$r) DB::table('ra_marketing_reminders')->insertOrIgnore(['ra_shop_id' => $shop, 'item' => $i->key, 'created_at' => now(), 'updated_at' => now()]);
                // Two pages opened together count once.
                if (DB::table('ra_marketing_reminders')->where('ra_shop_id', $shop)->where('item', $i->key)->where('times', $n)->update(['times' => $n + 1, 'last_at' => now(), 'user_id' => $u->id, 'updated_at' => now()]) && $n + 1 === 2 && $rules->aloud) $say = 'x';
                $n++;
            } elseif ($next) {
                self::tell($shop, $i->key);
                return false;
            }
            $times = max($times, $n);
            return true;
        })->values();
        if ($show->isEmpty()) return null;
        if ($say) $say = strtok((string) $u->name, ' ').', please '.lcfirst(self::headline($show)).'.';
        return ['items' => $show, 'more' => $due->count() - $show->count(), 'times' => $times, 'of' => (int) $rules->tell_after, 'say' => $say, 'branches' => $branches];
    }

    /** The strip as HTML. A problem here must never take a till page down with it. */
    public static function html(): string
    {
        try {
            return trim(view('ra.marketing.screens._reminder')->render());
        } catch (\Throwable $e) {
            report($e);
            return '';
        }
    }

    public static function headline(Collection $items): string
    {
        $n = $items->countBy('kind'); $p = fn ($k, $one, $many) => ($c = $n[$k] ?? 0) ? "$c ".($c === 1 ? $one : $many) : null;
        $join = fn ($a) => ($a = array_values(array_filter($a))) ? (count($a) > 1 ? implode(', ', array_slice($a, 0, -1)).' and '.end($a) : $a[0]) : null;
        $match = $join([$p('call', 'call', 'calls'), $p('message', 'message', 'messages')]);
        return ucfirst((string) $join([$match ? "match $match" : null, ($n['source'] ?? 0) ? 'say how '.$p('source', 'customer', 'customers').' found you' : null, ($n['cost'] ?? 0) ? 'add the cost of '.$p('cost', 'job', 'jobs') : null, ($n['listings'] ?? 0) ? 'check your listings' : null]));
    }

    /** @return list<int> */
    public static function branches(User $u): array
    {
        return RaActiveBranch::allowed($u)->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    // ---- Telling the owner ----

    private static function tell(int $shop, string $item): void
    {
        DB::table('ra_marketing_reminders')->where('ra_shop_id', $shop)->where('item', $item)->whereNull('told_at')->update(['told_at' => now(), 'updated_at' => now()]);
    }

    /** Every few minutes: the last reminder has had its time and nobody answered. */
    public static function run(): int
    {
        $n = 0;
        foreach (DB::table('ra_marketing_rules')->where('is_on', true)->pluck('ra_shop_id') as $shop) {
            if (!Screens::on((int) $shop)) continue;
            $rules = self::rules((int) $shop);
            $late = DB::table('ra_marketing_reminders')->where('ra_shop_id', $shop)->whereNull('told_at')->whereNull('left_out_at')->where('times', '>=', $rules->tell_after)->where('last_at', '<=', now()->subMinutes($rules->every_minutes))->pluck('item');
            if ($late->isEmpty()) continue;
            $open = self::waiting((int) $shop, self::allBranches((int) $shop), $rules)->pluck('key')->flip();
            foreach ($late as $k) if (isset($open[$k])) { self::tell((int) $shop, $k); $n++; }
        }
        return $n;
    }

    public static function allBranches(int $shop): array
    {
        return DB::table('ra_branches')->where('ra_shop_id', $shop)->whereNull('deleted_at')->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /** What the owner has been told about and nobody has answered since. */
    public static function told(int $shop): Collection
    {
        $rows = DB::table('ra_marketing_reminders as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->where('m.ra_shop_id', $shop)->whereNotNull('m.told_at')->whereNull('m.left_out_at')->get(['m.item', 'm.times', 'm.last_at', 'm.told_at', 'u.name'])->keyBy('item');
        if ($rows->isEmpty()) return collect();
        return self::waiting($shop, self::allBranches($shop))->filter(fn ($i) => isset($rows[$i->key]))->each(function ($i) use ($rows) { foreach (['times', 'last_at', 'told_at', 'name'] as $k) $i->$k = $rows[$i->key]->$k; })->values();
    }

    /** The strip only the owner sees: unanswered reminders, or once a week that reminders are off. */
    public static function forOwner(User $u): ?array
    {
        $shop = (int) $u->ra_shop_id;
        if ($u->ra_role !== 'owner' || !Screens::on($shop)) return null;
        $rules = self::rules($shop);
        if ($rules->is_on) return $rules->tell_pos && ($t = self::told($shop))->isNotEmpty() ? ['kind' => 'told', 'items' => $t] : null;
        $now = now('Europe/London');
        if (!$rules->suggest || !$now->isFriday() || $now->hour < 10 || $rules->suggested_on === $now->toDateString()) return null;
        return ['kind' => 'off', 'open' => JobChannels::open($shop, self::allBranches($shop))->where('happened_at', '>=', now()->subWeek())->count()];
    }

    /** Phone notifications for the owner, for the admin app's own queue. */
    public static function pushes(\DateTimeInterface $since): array
    {
        $out = [];
        foreach (DB::table('ra_marketing_reminders as m')->join('ra_marketing_rules as r', 'r.ra_shop_id', '=', 'm.ra_shop_id')->where('r.is_on', true)->where('r.tell_phone', true)->whereNull('m.left_out_at')->where('m.told_at', '>=', $since)
            ->groupBy('m.ra_shop_id')->selectRaw('m.ra_shop_id, MAX(m.told_at) t')->get() as $s) {
            if (!Screens::on((int) $s->ra_shop_id) || ($t = self::told((int) $s->ra_shop_id))->isEmpty()) continue;
            $who = $t->pluck('name')->filter()->unique();
            $out[] = ['shop' => (int) $s->ra_shop_id, 'kind' => 'match', 'ref' => CarbonImmutable::parse($s->t)->format('YmdHi'), 'title' => $t->count() === 1 ? '1 customer not matched' : $t->count().' customers not matched',
                'body' => ($who->count() === 1 ? strtok($who->first(), ' ') : 'Your staff').' had '.$t->max('times').' reminders. Your marketing profit is missing these customers.', 'data' => ['path' => '/pos/marketing/waiting'], 'roles' => ['owner']];
        }
        return $out;
    }

    /** One line per person for this week, from Monday. */
    public static function week(int $shop): array
    {
        $from = now('Europe/London')->startOfWeek()->utc();
        $said = DB::table('ra_marketing_contacts')->where('ra_shop_id', $shop)->where('answered_at', '>=', $from)->groupBy('answered_by')->selectRaw('answered_by u, COUNT(*) n')->pluck('n', 'u');
        $asked = DB::table('ra_repair_channels')->where('ra_shop_id', $shop)->where('set_at', '>=', $from)->where('how', 'asked')->groupBy('set_by')->selectRaw('set_by u, COUNT(*) n')->pluck('n', 'u');
        $open = self::waiting($shop, self::allBranches($shop));
        $told = DB::table('ra_marketing_reminders')->where('ra_shop_id', $shop)->where('told_at', '>=', $from)->groupBy('user_id')->selectRaw('user_id u, COUNT(*) n')->pluck('n', 'u');
        $rows = self::people($shop)->filter(fn ($p) => $p->reminded)->map(fn ($p) => ['name' => $p->name, 'answered' => (int) ($said[$p->id] ?? 0) + (int) ($asked[$p->id] ?? 0), 'waiting' => $open->where('user', $p->id)->count(), 'told' => (int) ($told[$p->id] ?? 0)])->values()->all();
        if ($n = $open->whereNull('user')->count()) $rows[] = ['name' => 'Anyone', 'answered' => 0, 'waiting' => $n, 'told' => (int) ($told[''] ?? 0)];
        return $rows;
    }

    public static function roleName(string $role): string
    {
        return ['owner' => 'Owner', 'manager' => 'Manager', 'cashier' => 'Cashier', 'technician' => 'Technician', 'staff' => 'Staff'][$role] ?? ucfirst($role);
    }
}
