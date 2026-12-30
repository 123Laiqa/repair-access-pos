<?php

namespace App\Services\AgentPro;

use App\Services\Spt\RaSptDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Eva's reminders and alerts (owner, 26 Dec 2026). A person's reminders are their own. What waits in a shop's old dashboard is
 * counted every five minutes; only record ids are kept here, never a name. Alerts land in the person's bell, pop up on the open
 * POS page and, once the phone app's notifications are switched on, go to their phone. Each kind and the sound can be off.
 */
final class EvaReminders
{
    public const EVERY = ['' => 'Once', 'day' => 'Every day', 'week' => 'Every week'];
    /** kind => [name on the settings page, one new, many new, still waiting, page of the old dashboard] */
    public const DASHBOARD = [
        'approval' => ['New shops to approve', 'A new shop to approve', '%d new shops to approve', 'shop to approve|shops to approve', 'business-verification'],
        'device' => ['New devices to let in', 'A new device to let in', '%d new devices to let in', 'new device to let in|new devices to let in', 'device-logins'],
        'order' => ['New app orders', 'A new app order', '%d new app orders', 'app order not started|app orders not started', 'orders'],
        'ticket' => ['Support tickets to answer', 'A support ticket to answer', '%d support tickets to answer', 'support ticket to answer|support tickets to answer', 'support-tickets'],
    ];
    /** Alerts the phone app already gets. Listed only while phone notifications are switched on. */
    public const PHONE = ['repair' => 'New repairs', 'low_stock' => 'Items running low', 'trade_order' => 'New trade orders'];

    public static function live(): bool
    {
        return !in_array(trim((string) config('ra_eva_reminders.shops')), ['', '0'], true) && Schema::hasTable('ra_eva_reminders') && Schema::hasTable('ra_user_notifications');
    }

    public static function on(?object $u): bool
    {
        return !\App\Services\RaAppWeb::noEva() && $u && $u->ra_shop_id && $u->ra_status === 'active' && $u->ra_role !== 'super_admin' && self::live() && EvaVoice::named((string) config('ra_eva_reminders.shops'), (int) $u->ra_shop_id);
    }

    private static function dashboard(object $u): bool
    {
        return in_array($u->ra_role, ['owner', 'manager'], true) && RaSptDashboard::opens((int) $u->ra_shop_id);
    }

    /** What this person can be told about. */
    public static function topics(object $u): array
    {
        return ['reminder' => 'My own reminders'] + (EvaPriceCheck::on($u) ? ['price' => "Prices that don't look right"] : []) + (self::dashboard($u) ? array_map(fn ($d) => $d[0], self::DASHBOARD) : [])
            + (\App\Services\RaMobilePush::enabled() && in_array($u->ra_role, \App\Services\RaMobilePush::ROLES, true) ? self::PHONE : []);
    }

    /** @return array{alerts: bool, sound: bool, topics: array<string, bool>} everything is on until the person says otherwise */
    public static function choices(int $user): array
    {
        $c = DB::table('ra_eva_alert_choices')->where('user_id', $user)->first();
        return ['alerts' => (bool) ($c->alerts ?? true), 'sound' => (bool) ($c->sound ?? true), 'topics' => array_map('boolval', (array) json_decode($c->topics ?? '', true))];
    }

    public static function wants(array $choices, string $topic): bool
    {
        return $choices['alerts'] && ($choices['topics'][$topic] ?? true);
    }

    public static function choose(object $u, array $d): void
    {
        $now = self::choices((int) $u->id);
        $topics = array_map('boolval', array_intersect_key((array) ($d['topics'] ?? []), self::topics($u))) + $now['topics'];
        DB::table('ra_eva_alert_choices')->updateOrInsert(['user_id' => $u->id], ['alerts' => $d['alerts'] ?? $now['alerts'], 'sound' => $d['sound'] ?? $now['sound'], 'topics' => json_encode($topics), 'updated_at' => now(), 'created_at' => now()]);
    }

    /* ---- The person's own reminders ---- */

    public static function mine(object $u): \Illuminate\Support\Collection
    {
        return DB::table('ra_eva_reminders')->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->whereNull('done_at')->orderBy('due_at')->limit(100)->get()
            ->each(function ($r) { $at = CarbonImmutable::parse($r->due_at, 'UTC'); $r->when = self::say($at); $r->late = $at->isPast(); });
    }

    public static function say(CarbonImmutable $at): string
    {
        $t = $at->tz('Europe/London'); $day = $t->startOfDay()->diffInDays(now('Europe/London')->startOfDay());
        return ($t->isToday() ? 'Today' : ($t->isTomorrow() ? 'Tomorrow' : $t->format('l j F'))).' at '.$t->format('g:i A');
    }

    /** $d: what, then minutes from now, or a UK date and time. */
    public static function add(object $u, array $d): object
    {
        $what = trim((string) preg_replace('/\s+/', ' ', (string) ($d['what'] ?? '')));
        if (mb_strlen($what) < 2) throw ValidationException::withMessages(['what' => 'Say what the reminder is about.']);
        if (DB::table('ra_eva_reminders')->where('user_id', $u->id)->whereNull('done_at')->count() >= (int) config('ra_eva_reminders.max')) throw ValidationException::withMessages(['what' => 'You have a lot of reminders already. Finish some first.']);
        if (!empty($d['minutes'])) $at = CarbonImmutable::now('UTC')->addMinutes((int) $d['minutes']);
        else {
            if (empty($d['time'])) throw ValidationException::withMessages(['time' => 'Choose a time.']);
            $at = CarbonImmutable::parse(($d['date'] ?? '' ?: now('Europe/London')->toDateString()).' '.$d['time'], 'Europe/London');
            if ($at->isPast() && empty($d['date'])) $at = $at->addDay(); // "at 9" said in the evening means tomorrow
        }
        if ($at->isPast()) throw ValidationException::withMessages(['time' => 'That time has already gone.']);
        if ($at->gt(now()->addYear())) throw ValidationException::withMessages(['date' => 'Choose a day within a year.']);
        $id = DB::table('ra_eva_reminders')->insertGetId(['user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'what' => mb_substr($what, 0, 200), 'due_at' => $at->utc(), 'every' => isset(self::EVERY[$d['every'] ?? '']) ? (string) ($d['every'] ?? '') : '', 'created_at' => now(), 'updated_at' => now()]);
        return self::mine($u)->firstWhere('id', $id);
    }

    public static function done(object $u, int $id): bool
    {
        $r = DB::table('ra_eva_reminders')->where('user_id', $u->id)->where('id', $id)->whereNull('done_at')->first();
        if (!$r) return false;
        $set = ['done_at' => now()];
        if ($r->every !== '') { // the same UK time next time, also when the clocks change
            $at = CarbonImmutable::parse($r->due_at, 'UTC')->tz('Europe/London');
            do { $at = $r->every === 'day' ? $at->addDay() : $at->addWeek(); } while ($at->isPast());
            $set = ['due_at' => $at->utc(), 'told_at' => null];
        }
        DB::table('ra_eva_reminders')->where('id', $id)->update($set + ['updated_at' => now()]);
        self::clear((int) $u->id, "eva-reminder-$id-");
        return true;
    }

    /** Stops a reminder for good, a repeating one too. */
    public static function stop(object $u, int $id): bool
    {
        self::clear((int) $u->id, "eva-reminder-$id-");
        return (bool) DB::table('ra_eva_reminders')->where('user_id', $u->id)->where('id', $id)->whereNull('done_at')->update(['done_at' => now(), 'updated_at' => now()]);
    }

    public static function later(object $u, int $id): bool
    {
        self::clear((int) $u->id, "eva-reminder-$id-");
        return (bool) DB::table('ra_eva_reminders')->where('user_id', $u->id)->where('id', $id)->whereNull('done_at')->update(['due_at' => now()->addHour(), 'told_at' => null, 'updated_at' => now()]);
    }

    private static function clear(int $user, string $key): void
    {
        DB::table('ra_user_notifications')->where('user_id', $user)->where('dedupe_key', 'like', $key.'%')->whereNull('read_at')->update(['read_at' => now(), 'updated_at' => now()]);
    }

    /* ---- What is waiting ---- */

    /** @return array<string, array{count: int, text: string, url: string}> */
    public static function waiting(object $u): array
    {
        if (!self::dashboard($u)) return [];
        $out = [];
        // An hour without a good count means the dashboard stopped answering: say nothing rather than an old number.
        foreach (DB::table('ra_eva_waiting')->where('ra_shop_id', $u->ra_shop_id)->where('updated_at', '>=', now()->subHour())->get() as $w) {
            $d = self::DASHBOARD[$w->kind] ?? null; $n = count((array) json_decode($w->ids, true));
            if ($d && $n) $out[$w->kind] = ['count' => $n, 'text' => $n.' '.explode('|', $d[3])[$n === 1 ? 0 : 1], 'url' => route('ra.spt.page', $d[4], false)];
        }
        return array_intersect_key(array_replace(array_intersect_key(self::DASHBOARD, $out), $out), $out);
    }

    /** One short note for the start of a call: numbers and the person's own reminders, never a customer. */
    public static function note(object $u): string
    {
        $now = now('Europe/London'); $c = self::choices((int) $u->id);
        $wait = array_filter(self::waiting($u), fn ($k) => $c['topics'][$k] ?? true, ARRAY_FILTER_USE_KEY);
        $late = self::mine($u)->filter(fn ($r) => $r->late)->take(5);
        return "\n\n".trim((string) file_get_contents(resource_path('eva/reminders.md')))."\n- It is now ".$now->format('l j F Y, g:i A').' in the UK.'
            ."\n- Waiting when this call started: ".($wait ? implode(', ', array_map(fn ($w, $k) => $w['text'].' (page "Old dashboard: '.RaSptDashboard::PAGES[self::DASHBOARD[$k][4]]['label'].'")', $wait, array_keys($wait))) : 'nothing you know of').'.'
            ."\n- Their reminders that are due: ".($late->isEmpty() ? 'none' : $late->map(fn ($r) => '"'.str_replace('"', "'", $r->what).'"')->implode(', ')).'.';
    }

    public static function hello(object $u): ?string
    {
        $c = self::choices((int) $u->id);
        $has = array_filter(self::waiting($u), fn ($k) => $c['topics'][$k] ?? true, ARRAY_FILTER_USE_KEY) || self::mine($u)->contains(fn ($r) => $r->late);
        return $has ? 'Say hello in a few words, then say in one short sentence what is due or waiting, from your notes, and ask if they would like you to open it.' : null;
    }

    /* ---- The background run ---- */

    /** Every minute: reminders that are due. $count: also look at the old dashboards. Returns how many alerts were made. */
    public static function run(bool $count): int
    {
        if (!self::live()) return 0;
        $n = 0; $shut = \App\Services\RaPrivacyLock::lockedShops(); // a shut shop hears nothing until it opens again
        foreach (DB::table('ra_eva_reminders')->whereNotIn('ra_shop_id', $shut)->whereNull('done_at')->whereNull('told_at')->where('due_at', '<=', now())->orderBy('due_at')->limit(300)->get() as $r) {
            $u = \App\Models\User::query()->find($r->user_id);
            DB::table('ra_eva_reminders')->where('id', $r->id)->update(['told_at' => now()]);
            if (!$u || (int) $u->ra_shop_id !== (int) $r->ra_shop_id || !self::on($u)) continue;
            $n += self::alert($u, 'reminder', "eva-reminder-$r->id-".strtotime($r->due_at), 'Reminder', $r->what, route('ra.eva.alerts', [], false));
        }
        if (!$count) return $n;
        foreach (array_unique(array_merge(array_map('intval', (array) config('ra_spt.shop_ids', [])), array_map('intval', (array) config('ra_spt.sample_shop_ids', [])))) as $shop) {
            if (!$shop || in_array($shop, $shut) || !EvaVoice::named((string) config('ra_eva_reminders.shops'), $shop) || !RaSptDashboard::opens($shop) || !DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists()) continue;
            foreach (app(RaSptDashboard::class)->waiting($shop) as $kind => $ids) {
                $was = DB::table('ra_eva_waiting')->where('ra_shop_id', $shop)->where('kind', $kind)->value('ids');
                $new = array_values(array_diff($ids, (array) json_decode($was ?? '', true)));
                DB::table('ra_eva_waiting')->updateOrInsert(['ra_shop_id' => $shop, 'kind' => $kind], ['ids' => json_encode($ids), 'updated_at' => now(), 'created_at' => now()]);
                if (!$new) continue;
                [, $one, $many, , $page] = self::DASHBOARD[$kind]; $k = count($new); $all = count($ids);
                foreach (\App\Models\User::query()->where('ra_shop_id', $shop)->where('ra_status', 'active')->whereIn('ra_role', ['owner', 'manager'])->get() as $u) {
                    $n += self::alert($u, $kind, "eva-$kind-".md5(implode(',', $new)), $k === 1 ? $one : sprintf($many, $k), $all > $k ? "$all are waiting in all." : 'Open the list to see who it is.', route('ra.spt.page', $page, false));
                }
            }
        }
        return $n;
    }

    private static function alert(object $u, string $topic, string $key, string $title, string $body, string $path): int
    {
        if (!self::wants(self::choices((int) $u->id), $topic)) return 0;
        return DB::table('ra_user_notifications')->insertOrIgnore(['user_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'kind' => "eva-$topic", 'dedupe_key' => $key, 'title' => $title, 'body' => $body, 'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Alerts for the open POS page: unread ones of the last day after the last one this browser showed. */
    public static function fresh(object $u, int $after): array
    {
        $rows = DB::table('ra_user_notifications')->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->where('kind', 'like', 'eva-%')->whereNull('read_at')->where('id', '>', $after)->where('created_at', '>=', now()->subDay())->orderBy('id')->limit(20)->get();
        return ['sound' => self::choices((int) $u->id)['sound'], 'last' => max($after, (int) $rows->max('id')), 'alerts' => $rows->sortBy(fn ($n) => [$n->kind !== 'eva-reminder', -$n->id])->take(5)->map(fn ($n) => ['id' => (int) $n->id, 'title' => $n->title, 'body' => $n->body, 'url' => route('ra.notifications.open', $n->id, false),
            'reminder' => preg_match('/^eva-reminder-(\d+)-/', $n->dedupe_key, $m) ? (int) $m[1] : null])->values()->all()];
    }

    /** The same for phones, sent by RaMobilePush. */
    public static function pushes(\DateTimeInterface $since): array
    {
        if (!self::live()) return [];
        return DB::table('ra_user_notifications')->where('kind', 'like', 'eva-%')->whereNull('read_at')->where('created_at', '>=', $since)->orderBy('id')->limit(500)->get()
            ->map(fn ($n) => ['shop' => (int) $n->ra_shop_id, 'kind' => substr($n->kind, 0, 20), 'ref' => (string) $n->id, 'title' => $n->title, 'body' => (string) $n->body, 'data' => ['path' => $n->path, 'notification_id' => (int) $n->id], 'user' => (int) $n->user_id])->all();
    }

    /** Everything a phone needs for its alerts page and for a widget: numbers and the person's own reminders. */
    public static function forPhone(object $u): array
    {
        $c = self::choices((int) $u->id);
        return ['alerts' => $c['alerts'], 'sound' => $c['sound'], 'topics' => collect(self::topics($u))->map(fn ($name, $k) => ['key' => $k, 'name' => $name, 'on' => $c['topics'][$k] ?? true])->values()->all(),
            'waiting' => collect(self::waiting($u))->map(fn ($w, $k) => ['key' => $k] + $w)->values()->all(),
            'reminders' => self::mine($u)->map(fn ($r) => ['id' => (int) $r->id, 'what' => $r->what, 'due_at' => CarbonImmutable::parse($r->due_at, 'UTC')->toIso8601ZuluString(), 'when' => $r->when, 'due' => $r->late, 'every' => $r->every])->values()->all(), 'updated_at' => now()->toIso8601ZuluString()];
    }
}
