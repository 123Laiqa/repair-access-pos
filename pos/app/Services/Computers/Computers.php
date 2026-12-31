<?php

namespace App\Services\Computers;

use App\Models\User;
use App\Services\AgentPro\EvaVoice;
use App\Services\RaPrivacyLock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Eva and screen help on one shop computer. The two parts are separate, both start off, and this decides whether either may run:
 * the app asks here and does nothing while the answer is no, or while it gets no answer.
 */
final class Computers
{
    public const PARTS = ['eva' => 'Eva', 'help' => 'Screen help', 'app' => 'The app'];
    public const JOB = [5, 10, 15, 20, 30];
    public const DAY = [10, 20, 30, 60];

    public static function on(int $shop): bool
    {
        return $shop > 0 && EvaVoice::named((string) config('ra_computer.shops'), $shop) && Schema::hasTable('ra_computer_rules');
    }

    public static function ready(string $part): bool
    {
        return config("ra_computer.ready.$part") === true;
    }

    public static function master(): object
    {
        return DB::table('ra_computer_master')->orderBy('id')->first() ?? (object) ['stopped' => 0, 'stops' => 0, 'changed_by' => null, 'updated_at' => null];
    }

    /** The rules of one computer, with what a new computer starts on. */
    public static function rules(object $device): object
    {
        $row = DB::table('ra_computer_rules')->where('ra_device_id', $device->id)->first()
            ?? (object) ['eva_on' => 0, 'help_on' => 0, 'sites' => null, 'from_hour' => 9, 'to_hour' => 18, 'job_minutes' => 15, 'day_minutes' => 20, 'stops' => 0, 'app_version' => null, 'updated_at' => null];
        $row->sites = json_decode((string) $row->sites, true) ?: [];
        return $row;
    }

    /** Why a part may not run now, or null when it may. The order is the order a person would check. */
    public static function whyNot(object $device, string $part): ?string
    {
        if (!self::ready($part)) return 'not_ready';
        if (!self::on((int) $device->ra_shop_id)) return 'shop_off';
        if ($device->status !== 'active') return 'removed';
        if (RaPrivacyLock::active((int) $device->ra_shop_id)) return 'locked';
        if (self::master()->stopped) return 'stopped_for_all';
        $r = self::rules($device);
        if (!$r->{$part.'_on'}) return 'switched_off';
        if ($part === 'eva') {
            if (!$r->sites) return 'no_sites';
            $h = now('Europe/London')->hour;
            if ($h < $r->from_hour || $h >= $r->to_hour) return 'outside_hours';
        }
        return null;
    }

    /** What the app needs to know, and nothing about customers. */
    public static function forApp(object $device): ?array
    {
        if (!self::on((int) $device->ra_shop_id)) return null;
        $r = self::rules($device);
        $may = fn (string $p) => ['may' => ($why = self::whyNot($device, $p)) === null, 'why' => $why];
        return ['stops' => (int) $r->stops + (int) self::master()->stops, 'eva' => $may('eva'), 'help' => $may('help'), 'help_request' => ScreenHelp::forApp($device),
            'sites' => array_values($r->sites), 'job_minutes' => (int) $r->job_minutes, 'day_minutes' => (int) $r->day_minutes];
    }

    public static function save(User $owner, object $device, array $d): void
    {
        if ((int) $d['to_hour'] <= (int) $d['from_hour']) throw ValidationException::withMessages(['to_hour' => 'The end time must be after the start time.']);
        self::write($device, ['from_hour' => (int) $d['from_hour'], 'to_hour' => (int) $d['to_hour'], 'job_minutes' => (int) $d['job_minutes'], 'day_minutes' => (int) $d['day_minutes'], 'updated_by' => $owner->id]);
        self::log($device, 'eva', 'Changed the hours and limits: '.self::hour((int) $d['from_hour']).' to '.self::hour((int) $d['to_hour']).', '.(int) $d['job_minutes'].' minutes a job, '.(int) $d['day_minutes'].' minutes a day.', $owner);
    }

    public static function addSite(User $owner, object $device, string $typed): string
    {
        $host = self::host($typed);
        DB::transaction(function () use ($owner, $device, $host) {
            self::write($device, []);
            $sites = json_decode((string) DB::table('ra_computer_rules')->where('ra_device_id', $device->id)->lockForUpdate()->value('sites'), true) ?: [];
            if (in_array($host, $sites, true)) throw ValidationException::withMessages(['site' => $host.' is already on the list.']);
            if (count($sites) >= 20) throw ValidationException::withMessages(['site' => 'The list holds 20 websites. Take one off first.']);
            self::write($device, ['sites' => json_encode([...$sites, $host]), 'updated_by' => $owner->id]);
            self::log($device, 'eva', 'Added a website to the list.', $owner, $host);
        });
        return $host;
    }

    public static function dropSite(User $owner, object $device, string $host): void
    {
        $sites = self::rules($device)->sites;
        if (!in_array($host, $sites, true)) return;
        self::write($device, ['sites' => json_encode(array_values(array_diff($sites, [$host]))), 'updated_by' => $owner->id]);
        self::log($device, 'eva', 'Took a website off the list.', $owner, $host);
    }

    /** One website's name out of what was typed. Refuses banks, payment sites and systems that do not allow automated tools. */
    public static function host(string $typed): string
    {
        $no = fn (string $m) => throw ValidationException::withMessages(['site' => $m]);
        $typed = strtolower(trim($typed));
        if (!str_contains($typed, '://')) $typed = 'https://'.$typed;
        $p = parse_url($typed);
        $host = preg_replace('/^www\./', '', rtrim((string) ($p['host'] ?? ''), '.'));
        if (($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['port'])) $no('Type a website address that starts https://');
        if (strlen($host) > 120 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $host) || preg_match('/\.(local|internal|localhost|lan|test|home|corp)$/', $host)) $no('That is not a website address.');
        foreach ((array) config('ra_computer.refused_sites') as $bad) if ($host === $bad || str_ends_with($host, '.'.$bad)) $no('Eva never uses that website. It takes payments, is official, or does not allow automated tools.');
        if (array_intersect(preg_split('/[.-]/', $host), (array) config('ra_computer.refused_words'))) $no('Eva never opens a bank website.');
        return $host;
    }

    /** Stop, from the POS or a phone. Anybody working at the shop may press it: stopping is always safe. */
    public static function stop(User $by, object $device, string $help = 'stopped_shop'): void
    {
        self::write($device, []);
        DB::table('ra_computer_rules')->where('ra_device_id', $device->id)->increment('stops');
        self::log($device, 'eva', 'Pressed Stop.', $by);
        ScreenHelp::endFor($device, $help, $by);
    }

    public static function master_set(User $admin, bool $stopped): void
    {
        $m = self::master();
        DB::table('ra_computer_master')->updateOrInsert(['id' => $m->id ?? 1], ['stopped' => $stopped, 'stops' => (int) $m->stops + ($stopped ? 1 : 0), 'changed_by' => $admin->id, 'updated_at' => now()] + (isset($m->id) ? [] : ['created_at' => now()]));
        DB::table('ra_audit_logs')->insert(['actor_id' => $admin->id, 'ra_shop_id' => null, 'action' => $stopped ? 'computers.stopped_for_all' : 'computers.allowed_again', 'details' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
        if ($stopped) ScreenHelp::endAll('stopped_all', $admin);
    }

    /** The owner's own switch for screen help on one computer. Off ends whatever is running. */
    public static function helpSwitch(User $owner, object $device, bool $on): void
    {
        self::write($device, ['help_on' => $on, 'updated_by' => $owner->id]);
        self::log($device, 'help', $on ? 'Turned screen help on.' : 'Turned screen help off.', $owner);
        if (!$on) ScreenHelp::endFor($device, 'switched_off', $owner);
    }

    public static function write(object $device, array $set): void
    {
        if (!DB::table('ra_computer_rules')->where('ra_device_id', $device->id)->exists()) DB::table('ra_computer_rules')->insertOrIgnore(['ra_device_id' => $device->id, 'ra_shop_id' => $device->ra_shop_id, 'created_at' => now(), 'updated_at' => now()]);
        if ($set) DB::table('ra_computer_rules')->where('ra_device_id', $device->id)->update($set + ['updated_at' => now()]);
    }

    public static function log(object $device, string $part, string $words, ?User $by = null, ?string $site = null): void
    {
        DB::table('ra_computer_log')->insert(['ra_shop_id' => $device->ra_shop_id, 'ra_device_id' => $device->id, 'part' => $part, 'words' => mb_substr($words, 0, 300), 'site' => $site,
            'who' => $by?->name, 'user_id' => $by?->id, 'happened_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Lines the app wrote down itself, some of them while offline. Sent twice, kept once. Returns the ids that are now safe here. */
    public static function fromApp(object $device, array $lines): array
    {
        $kept = [];
        foreach ($lines as $l) {
            $at = Carbon::parse($l['at']); if ($at->isFuture() || $at->lt(now()->subDays(30))) $at = now();
            DB::table('ra_computer_log')->insertOrIgnore(['ra_shop_id' => $device->ra_shop_id, 'ra_device_id' => $device->id, 'client_uuid' => $l['id'], 'part' => $l['part'], 'words' => mb_substr($l['words'], 0, 300),
                'site' => isset($l['site']) ? mb_substr($l['site'], 0, 120) : null, 'who' => 'The app', 'happened_at' => $at->utc(), 'created_at' => now(), 'updated_at' => now()]);
            $kept[] = $l['id'];
        }
        return $kept;
    }

    public static function record(object $device, ?string $day, ?string $part)
    {
        $q = DB::table('ra_computer_log')->where('ra_shop_id', $device->ra_shop_id)->where('ra_device_id', $device->id)->orderByDesc('happened_at')->orderByDesc('id');
        if ($part) $q->where('part', $part);
        if ($day) $q->whereBetween('happened_at', [Carbon::parse($day, 'Europe/London')->startOfDay()->utc(), Carbon::parse($day, 'Europe/London')->endOfDay()->utc()]);
        return $q;
    }

    public static function tidy(): int
    {
        return Schema::hasTable('ra_computer_log') ? DB::table('ra_computer_log')->where('happened_at', '<', now()->subDays((int) config('ra_computer.keep_days')))->delete() : 0;
    }

    public static function hour(int $h): string
    {
        return ($h % 12 ?: 12).' '.($h < 12 || $h === 24 ? 'AM' : 'PM');
    }
}
