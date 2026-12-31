<?php

namespace App\Services\Computers;

use App\Models\User;
use App\Services\AgentPro\EvaHands;
use Illuminate\Support\Facades\{Cache, DB, Schema};
use Illuminate\Support\{Carbon, Str};
use Illuminate\Validation\ValidationException;

/**
 * Screen help, see only. The shop asks, a named person at Repair Access offers, and the owner or a manager presses Allow in the app itself.
 *  - Allow needs two things at once: the computer's own key, which no web page has, and the owner's or manager's signed-in POS.
 *  - Each session is one computer, one viewer in one browser, 30 minutes at most, and is never opened again.
 *  - Every look and every picture checks all the rules again. Pictures: see Pictures.php. This writes down who and when, never what was seen.
 */
final class ScreenHelp
{
    public const MINUTES = 30;
    public const ASK_MINUTES = 15;     // a request nobody picks up
    public const ANSWER_SECONDS = 120; // Allow or Don't allow
    public const LOST_SECONDS = 20;    // nothing from the app
    public const AWAY_SECONDS = 120;   // the viewer closed the page
    public const HERE_SECONDS = 180;   // the app says hello every 30 seconds while it is open

    public const WHY = [
        'refused' => "The shop pressed Don't allow", 'no_answer' => 'Nobody answered', 'cancelled' => 'The shop took the request back',
        'stopped_shop' => 'The shop stopped it', 'stopped_eva' => 'The shop told Eva to stop', 'stopped_staff' => 'Repair Access ended it', 'stopped_all' => 'Repair Access stopped it for every shop',
        'app_closed' => 'The app was closed', 'shut_down' => 'The POS was shut down', 'time_up' => 'Time was up', 'lost' => 'The computer stopped answering',
        'viewer_left' => 'The person helping left', 'switched_off' => 'Screen help was switched off', 'failed' => 'The app could not start sharing',
    ];
    /** What the app itself may give as the reason. */
    public const APP_WHY = ['refused', 'no_answer', 'stopped_shop', 'app_closed', 'time_up', 'lost', 'failed', 'switched_off', 'shut_down'];

    public static function on(int $shop): bool
    {
        return Computers::ready('help') && Computers::on($shop) && Schema::hasTable('ra_computer_helps');
    }

    /** Is it switched on for any shop? */
    public static function anywhere(): bool
    {
        return Computers::ready('help') && !in_array(trim((string) config('ra_computer.shops')), ['', '0'], true) && Schema::hasTable('ra_computer_helps');
    }

    // ---------- Who ----------

    /** Named staff only: a Super Admin login that is on the list. */
    public static function helper(?User $u): bool
    {
        return $u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed() && !$u->ra_support_grant_id
            && in_array((int) $u->id, array_map('intval', array_filter(explode(',', (string) config('ra_computer.helpers')))), true);
    }

    /** The owner, or a manager of this computer's branch. Never somebody from Repair Access visiting the shop's POS. */
    public static function mayAllow(?User $u, object $device): bool
    {
        if (!$u || $u->trashed() || $u->ra_status !== 'active' || $u->ra_support_grant_id || (int) $u->ra_shop_id !== (int) $device->ra_shop_id) return false;
        return $u->ra_role === 'owner' || ($u->ra_role === 'manager' && self::atBranch($u, $device));
    }

    private static function atBranch(User $u, object $device): bool
    {
        return DB::table('ra_branch_user')->where('user_id', $u->id)->where('ra_shop_id', $device->ra_shop_id)->where('ra_branch_id', $device->ra_branch_id)->exists();
    }

    public static function name(?int $user): string
    {
        return (string) ($user ? DB::table('users')->where('id', $user)->value('name') : '') ?: 'Somebody';
    }

    // ---------- The shop's side ----------

    /** Why nobody can be asked just now, in words for the shop, or null. */
    public static function cannotAsk(object $device): ?string
    {
        $why = Computers::whyNot($device, 'help');
        if ($why === 'switched_off') return 'Screen help is off on this computer. The owner can turn it on.';
        if ($why === 'stopped_for_all') return 'Repair Access has stopped screen help on every computer for now.';
        if ($why !== null) return "Screen help isn't on for this computer.";
        if (!Pictures::folder()) return "Screen help isn't ready on our side. Contact support another way.";
        if (!$device->last_seen_at || Carbon::parse($device->last_seen_at)->lt(now()->subSeconds(self::HERE_SECONDS))) return 'Open the Repair Access Till app on this computer first, then ask again.';
        $v = Computers::rules($device)->app_version;
        if (!$v || version_compare($v, (string) config('ra_computer.help_app'), '<')) return 'This computer needs the newest version of the app first. See The app on this page.';
        return null;
    }

    public static function ask(User $u, object $device, string $via, ?int $ticket = null): object
    {
        abort_if($u->ra_support_grant_id, 403); // somebody from Repair Access can never ask on a shop's behalf
        if ($open = self::open($device)) return $open;
        if ($no = self::cannotAsk($device)) throw ValidationException::withMessages(['help' => $no]);
        if ($ticket && !DB::table('ra_support_tickets')->where('id', $ticket)->where('ra_shop_id', $device->ra_shop_id)->exists()) throw ValidationException::withMessages(['ticket' => 'Choose one of your own tickets.']);
        $new = DB::table('ra_computer_helps')->insertOrIgnore(['uid' => (string) Str::uuid(), 'ra_shop_id' => $device->ra_shop_id, 'ra_branch_id' => $device->ra_branch_id, 'ra_device_id' => $device->id, 'open_device_id' => $device->id,
            'status' => 'asked', 'asked_by' => $u->id, 'via' => $via, 'ra_support_ticket_id' => $ticket, 'answer_by' => now()->addMinutes(self::ASK_MINUTES), 'created_at' => now(), 'updated_at' => now()]);
        if ($new) Computers::log($device, 'help', $via === 'eva' ? 'Asked Eva for screen help.' : 'Asked for screen help.', $u);
        return self::open($device);
    }

    /** The one request or session open on this computer, or null. */
    public static function open(object $device): ?object
    {
        if (!Schema::hasTable('ra_computer_helps')) return null;
        $h = DB::table('ra_computer_helps')->where('open_device_id', $device->id)->first();
        $h = $h ? self::fresh($h, $device) : null;
        return $h && $h->status !== 'ended' ? $h : null;
    }

    /** What the app hears when it asks for its rules. The name is only there once somebody has offered. */
    public static function forApp(object $device): ?array
    {
        if (!self::on((int) $device->ra_shop_id) || !($h = self::open($device))) return null;
        return ['id' => $h->uid, 'state' => $h->status, 'name' => $h->viewer_id ? self::name((int) $h->viewer_id) : null, 'seconds' => $h->status === 'offered' ? self::left($h->answer_by) : null];
    }

    /** Who is signed in to the POS on that computer, and a proof of it that works once, for a minute, together with the computer's own key. */
    public static function who(User $u, object $device, string $uid): array
    {
        $h = self::open($device);
        abort_unless($h && $h->uid === $uid && $h->status === 'offered', 404);
        $may = self::mayAllow($u, $device); $proof = Str::random(48);
        Cache::put('ra-help-who:'.hash('sha256', $proof), ['help' => (int) $h->id, 'user' => (int) $u->id], 60);
        return ['name' => $u->name, 'may' => $may, 'proof' => $proof];
    }

    private static function proven(object $h, ?string $proof): ?User
    {
        $p = $proof ? Cache::pull('ra-help-who:'.hash('sha256', $proof)) : null;
        return is_array($p) && $p['help'] === (int) $h->id ? User::find($p['user']) : null;
    }

    // ---------- Allow, from the app ----------

    /** @return array{key: string, seconds: int} */
    public static function allow(object $device, string $uid, string $proof, string $what): array
    {
        $h = self::mine($device, $uid);
        $by = self::proven($h, $proof);
        abort_unless($by && self::mayAllow($by, $device), 403, 'Only the owner or a manager can allow this.');
        abort_unless($h->status === 'offered', 409, 'That request is over. Ask again.');
        $key = Pictures::open($h->uid); abort_unless($key, 503, "Screen help isn't ready on our side.");
        // Only one press can turn an offer into a session, and only while the same person is still offering.
        $n = DB::table('ra_computer_helps')->where('id', $h->id)->where('status', 'offered')->where('viewer_id', $h->viewer_id)
            ->update(['status' => 'live', 'allowed_by' => $by->id, 'what' => $what, 'started_at' => now(), 'ends_at' => now()->addMinutes(self::MINUTES), 'updated_at' => now()]);
        if (!$n) { Pictures::forget($h->uid); abort(409, 'That request is over. Ask again.'); }
        Computers::log($device, 'help', 'Allowed '.self::name((int) $h->viewer_id).' to see '.($what === 'screen' ? 'the whole screen' : 'the POS window').'. See only, '.self::MINUTES.' minutes at most.', $by);
        self::audit($by->id, $h, 'allowed', ['what' => $what]);
        return ['key' => $key, 'seconds' => self::MINUTES * 60];
    }

    /** The app says it is over, or that somebody pressed Don't allow. No proof is needed: ending is always safe. */
    public static function appEnds(object $device, string $uid, string $why, ?string $proof): void
    {
        $h = self::mine($device, $uid);
        $by = self::proven($h, $proof);
        self::end($h, $why, $by && (int) $by->ra_shop_id === (int) $device->ra_shop_id ? $by : null);
    }

    /** One picture, or why there is none. Returns the seconds left, or null when the session is over. */
    public static function picture(object $device, string $uid, int $seq, string $body, ?string $note): ?int
    {
        $h = self::mine($device, $uid);
        if ($h->status !== 'live') return null;
        if ($body === '' && $note === null) $note = 'none';
        $kept = Pictures::put($h->uid, $seq, $note === null ? $body : '', $note);
        if ($kept === null) { self::end($h, 'lost'); return null; }
        if ($kept && ($note === 'paused') !== (bool) $h->paused) {
            DB::table('ra_computer_helps')->where('id', $h->id)->update(['paused' => $note === 'paused', 'updated_at' => now()]);
            Computers::log($device, 'help', $note === 'paused' ? 'Paused. No picture is sent.' : 'Carried on after a pause.');
        }
        return self::left($h->ends_at);
    }

    private static function mine(object $device, string $uid): object
    {
        abort_unless(self::on((int) $device->ra_shop_id), 404);
        $h = DB::table('ra_computer_helps')->where('uid', $uid)->where('ra_device_id', $device->id)->where('ra_shop_id', $device->ra_shop_id)->first();
        abort_unless($h, 404);
        return self::fresh($h, $device);
    }

    // ---------- Repair Access's side ----------

    /** Takes a waiting request. Returns the secret that ties it to this one browser, or null when somebody was quicker or it has lapsed. */
    public static function offer(User $staff, string $uid): ?string
    {
        abort_unless(self::helper($staff), 403);
        $h = self::find($uid);
        if ($h->status !== 'asked') return null;
        $key = Str::random(40);
        $n = DB::table('ra_computer_helps')->where('id', $h->id)->where('status', 'asked')->whereNull('viewer_id')
            ->update(['status' => 'offered', 'viewer_id' => $staff->id, 'viewer_key' => hash('sha256', $key), 'answer_by' => now()->addSeconds(self::ANSWER_SECONDS), 'updated_at' => now()]);
        if (!$n) return null;
        Computers::log(self::device($h), 'help', $staff->name.' at Repair Access offered to help.', $staff);
        self::audit($staff->id, $h, 'offered');
        return $key;
    }

    public static function find(string $uid): object
    {
        $h = DB::table('ra_computer_helps')->where('uid', $uid)->first();
        abort_unless($h, 404);
        return self::fresh($h, self::device($h));
    }

    /** The one viewer, in the browser they offered from. */
    public static function views(User $u, object $h, ?string $key): bool
    {
        return self::helper($u) && (int) $h->viewer_id === (int) $u->id && $h->viewer_key && $key && hash_equals($h->viewer_key, hash('sha256', $key));
    }

    /** What the viewer's page shows now. @return array{0: array, 1: string} the state and the encrypted picture, blank when there is none newer */
    public static function look(object $h, int $have): array
    {
        $say = ['state' => $h->status, 'why' => $h->status === 'ended' ? (self::WHY[$h->end_why] ?? 'It has ended') : null];
        if ($h->status === 'offered') $say['left'] = self::left($h->answer_by);
        if ($h->status !== 'live') return [$say, ''];
        $p = Pictures::look($h->uid);
        if (!$p) { self::end($h, 'lost'); return [['state' => 'ended', 'why' => self::WHY['lost']], '']; }
        [$head, $picture] = $p;
        $say += ['left' => self::left($h->ends_at), 'note' => $head['note'] ?? ($picture === '' ? 'late' : null), 'seq' => $head['seq'], 'key' => $head['key']];
        return [$say, $head['seq'] > $have ? $picture : ''];
    }

    // ---------- Over ----------

    /** Ends it, whoever asks and however often. The picture and its key go first. */
    public static function end(object $h, string $why, ?User $by = null): bool
    {
        Pictures::forget($h->uid);
        if (in_array($h->status, ['asked', 'offered'], true) && $why === 'stopped_shop') $why = 'cancelled';
        $n = DB::table('ra_computer_helps')->where('id', $h->id)->where('status', '!=', 'ended')
            ->update(['status' => 'ended', 'open_device_id' => null, 'viewer_key' => null, 'paused' => false, 'end_why' => $why, 'ended_by' => $by?->id, 'ended_at' => now(), 'updated_at' => now()]);
        Pictures::forget($h->uid); // an Allow pressed at the same moment may have made a new place for it
        if (!$n) return false;
        Computers::log(self::device($h), 'help', 'Screen help ended: '.lcfirst(self::WHY[$why] ?? $why).'.', $by);
        self::audit($by?->id, $h, 'ended', ['why' => $why]);
        return true;
    }

    public static function endFor(object $device, string $why, ?User $by = null): void
    {
        if (!Schema::hasTable('ra_computer_helps')) return;
        foreach (DB::table('ra_computer_helps')->where('open_device_id', $device->id)->get() as $h) self::end($h, $why, $by);
    }

    /** One shop's, or every shop's when none is given. */
    public static function endAll(string $why, ?User $by = null, ?int $shop = null): void
    {
        if (!Schema::hasTable('ra_computer_helps')) return;
        foreach (DB::table('ra_computer_helps')->whereNotNull('open_device_id')->when($shop, fn ($q) => $q->where('ra_shop_id', $shop))->get() as $h) self::end($h, $why, $by);
    }

    /** The rules again: what was true when it started must still be true now. */
    private static function fresh(object $h, object $device): object
    {
        if ($h->status === 'ended') return $h;
        $why = match (Computers::whyNot($device, 'help')) { null => null, 'locked' => 'shut_down', 'stopped_for_all' => 'stopped_all', default => 'switched_off' };
        if (!$why && !self::shopOpen($device)) $why = 'switched_off';
        if (!$why && $h->viewer_id && !self::helper(User::find($h->viewer_id))) $why = 'viewer_left';
        if (!$why && $h->status !== 'live' && now()->gte($h->answer_by)) $why = 'no_answer';
        if (!$why && $h->status === 'live') {
            $ms = now()->getTimestampMs(); $p = Pictures::head($h->uid);
            $why = match (true) {
                now()->gte($h->ends_at) => 'time_up',
                !$p || $ms - $p['heard'] > self::LOST_SECONDS * 1000 => 'lost',
                $ms - $p['seen'] > self::AWAY_SECONDS * 1000 => 'viewer_left',
                default => null,
            };
        }
        if ($why) { self::end($h, $why); return DB::table('ra_computer_helps')->find($h->id); }
        return $h;
    }

    private static function shopOpen(object $d): bool
    {
        return DB::table('ra_shops')->where('id', $d->ra_shop_id)->where('status', 'approved')->exists();
    }

    /** Every minute: ends what nobody is looking after, and clears the memory of anything left behind. */
    public static function tidy(): int
    {
        if (!Schema::hasTable('ra_computer_helps')) return 0;
        foreach (DB::table('ra_computer_helps')->whereNotNull('open_device_id')->get() as $h) self::fresh($h, self::device($h));
        DB::table('ra_computer_helps')->where('status', 'ended')->where('ended_at', '<', now()->subDays((int) config('ra_computer.keep_days')))->delete();
        return Pictures::sweep(DB::table('ra_computer_helps')->where('status', 'live')->pluck('uid')->all());
    }

    // ---------- Small things ----------

    /** Somebody may be looking at a screen in this shop. */
    public static function watched(int $shop): bool
    {
        return self::on($shop) && DB::table('ra_computer_helps')->where('ra_shop_id', $shop)->whereIn('status', ['offered', 'live'])->exists();
    }

    /** The sessions to show on top of every POS page for this person. */
    public static function banner(?User $u): \Illuminate\Support\Collection
    {
        if (!$u || !$u->ra_shop_id || !self::on((int) $u->ra_shop_id)) return collect();
        $out = collect();
        foreach (DB::table('ra_computer_helps as h')->join('ra_devices as d', 'd.id', '=', 'h.ra_device_id')->where('h.ra_shop_id', $u->ra_shop_id)->where('h.status', 'live')->get(['d.*']) as $d) {
            if ($u->ra_role !== 'owner' && !self::atBranch($u, $d)) continue;
            if (($h = self::open($d)) && $h->status === 'live') $out->push((object) ['device' => $d, 'name' => self::name((int) $h->viewer_id)]);
        }
        return $out;
    }

    /** May Eva open or stop screen help in this person's call? */
    public static function forEva(object $u): bool
    {
        return $u instanceof User && $u->ra_shop_id && !$u->ra_support_grant_id && self::on((int) $u->ra_shop_id) && EvaHands::on($u);
    }

    /** The computer this person means: the one the app says it is, or the only one that is open at their branches. */
    public static function computer(User $u, ?int $id): ?object
    {
        $all = DB::table('ra_devices')->where('ra_shop_id', $u->ra_shop_id)->where('status', 'active')->when($id, fn ($q) => $q->where('id', $id), fn ($q) => $q->where('last_seen_at', '>=', now()->subSeconds(self::HERE_SECONDS)))->get()
            ->filter(fn ($d) => $u->ra_role === 'owner' || self::atBranch($u, $d))->values();
        return $all->count() === 1 ? $all[0] : null;
    }

    private static function device(object $h): object
    {
        return DB::table('ra_devices')->find($h->ra_device_id) ?? (object) ['id' => $h->ra_device_id, 'ra_shop_id' => $h->ra_shop_id, 'ra_branch_id' => $h->ra_branch_id, 'status' => 'removed', 'last_seen_at' => null];
    }

    public static function left(string $until): int
    {
        return max(0, (int) ceil(now()->diffInSeconds(Carbon::parse($until), false)));
    }

    private static function audit(?int $actor, object $h, string $what, array $more = []): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $h->ra_shop_id, 'action' => 'computers.help_'.$what, 'details' => json_encode(['help' => (int) $h->id, 'till' => (int) $h->ra_device_id] + $more), 'created_at' => now(), 'updated_at' => now()]);
    }
}
