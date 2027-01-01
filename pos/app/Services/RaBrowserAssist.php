<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Browser assist: a helper sees and controls a customer's Chrome tab only with the customer's permission.
 *  - The customer pairs the extension with a one-time code. Pairing alone shares nothing.
 *  - "View" and "Control" are separate permissions the customer gives in the extension. Control needs view.
 *  - Commands are refused unless the matching permission is on at the moment they are queued AND delivered.
 *  - Either side can end the session; it also ends on its own after session_minutes.
 * Screen frames live in the cache for a few seconds only and are never stored in the database.
 */
class RaBrowserAssist
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function available(): bool
    {
        return (bool) config('ra_browser_assist.enabled') && Schema::hasColumn('ra_browser_assist_sessions', 'screen_allowed_at');
    }

    /** The saved Super Admin choice wins; until one is saved, shops follow RA_BROWSER_ASSIST_SHOPS. */
    public static function settings(): object
    {
        return DB::table('ra_browser_assist_settings')->orderBy('id')->first() ?? (object) [
            'id' => null, 'shops_enabled' => (bool) config('ra_browser_assist.shops_default'), 'ai_enabled' => false, 'internal_browser_on' => false,
            'internal_browser_url' => null, 'internal_browser_domains' => null, 'internal_browser_max_minutes' => 30,
        ];
    }

    public static function isSuperAdmin(?User $u): bool
    {
        return $u && $u->ra_role === 'super_admin' && $u->ra_status === 'active';
    }

    /** Who may start a session: Super Admin always; a shop's owner or manager only when Super Admin allows shops. */
    public static function canHelp(?User $u): bool
    {
        if (!$u || !self::available()) return false;
        if (self::isSuperAdmin($u)) return true;
        return (bool) self::settings()->shops_enabled && $u->ra_status === 'active' && $u->ra_shop_id
            && in_array($u->ra_role, ['owner', 'manager'], true) && !$u->ra_support_grant_id;
    }

    public function saveSettings(User $u, array $d): void
    {
        $hardware = (bool) config('ra_browser_assist.internal_browser_hardware');
        $domains = collect(preg_split('/[\s,]+/', (string) ($d['internal_browser_domains'] ?? '')))->map(fn ($x) => strtolower(trim($x)))
            ->filter(fn ($x) => $x !== '' && preg_match('/^(\*\.)?[a-z0-9.-]+\.[a-z]{2,}$/', $x))->unique()->implode("\n");
        $url = trim((string) ($d['internal_browser_url'] ?? ''));
        if ($url !== '' && !preg_match('#^https://#i', $url)) throw ValidationException::withMessages(['internal_browser_url' => 'Use an https:// address.']);
        if (!empty($d['internal_browser_on']) && !$hardware) {
            throw ValidationException::withMessages(['internal_browser_on' => 'The internal Ollama browser stays off until the 128 GB GPU server is in place.']);
        }
        $row = ['shops_enabled' => !empty($d['shops_enabled']), 'ai_enabled' => !empty($d['ai_enabled']),
            'internal_browser_on' => $hardware && !empty($d['internal_browser_on']), 'internal_browser_url' => $url ?: null,
            'internal_browser_domains' => $domains ?: null, 'internal_browser_max_minutes' => max(5, min(240, (int) ($d['internal_browser_max_minutes'] ?? 30))),
            'updated_by' => $u->id, 'updated_at' => now()];
        $id = self::settings()->id;
        $id ? DB::table('ra_browser_assist_settings')->where('id', $id)->update($row) : DB::table('ra_browser_assist_settings')->insert($row + ['created_at' => now()]);
    }

    // ---------- Helper side ----------

    /** @return array{0: object, 1: string} the session and its one-time pairing code (shown once). */
    public function create(User $u, string $controller, ?string $label): array
    {
        abort_unless(self::canHelp($u), 403);
        $controller = $controller === 'ai' ? 'ai' : 'staff';
        if ($controller === 'ai' && !self::settings()->ai_enabled) {
            throw ValidationException::withMessages(['controller' => 'Super Admin has not allowed the Repair Agent to use browser assist.']);
        }
        return $this->open($u->id, $controller, $label, self::isSuperAdmin($u) ? null : (int) $u->ra_shop_id);
    }

    /** A shop owner moving over asks for help: the session belongs to Soft Access support, not to the shop's own staff. */
    public function createForMove(int $ownerId, string $label, bool $ai): array
    {
        return $this->open(null, $ai ? 'ai' : 'staff', $label, null, $ownerId);
    }

    private function open(?int $helperId, string $controller, ?string $label, ?int $shop, ?int $askedBy = null): array
    {
        $code = '';
        for ($i = 0; $i < 8; $i++) $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        $id = DB::table('ra_browser_assist_sessions')->insertGetId([
            'ra_shop_id' => $shop, 'created_by' => $helperId, 'controller' => $controller,
            'label' => $label !== null ? Str::limit(trim(strip_tags($label)), 110, '') : null, 'status' => 'waiting',
            'pair_code_hash' => hash('sha256', $code), 'pair_expires_at' => now()->addMinutes((int) config('ra_browser_assist.code_minutes')),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $askedBy ? $this->event($id, 'customer', $askedBy, 'created') : $this->event($id, 'helper', $helperId, 'created');
        return [$this->find($id), $code];
    }

    public function find(int $id): ?object
    {
        $s = DB::table('ra_browser_assist_sessions')->where('id', $id)->first();
        return $s ? $this->refresh($s) : null;
    }

    /** A helper only sees sessions of their own shop; Super Admin only the platform's own (no shop). */
    public function forHelper(User $u, int $id): object
    {
        abort_unless(self::canHelp($u), 403);
        $s = $this->find($id);
        $mine = $s && (self::isSuperAdmin($u) ? $s->ra_shop_id === null : (int) $s->ra_shop_id === (int) $u->ra_shop_id);
        abort_unless($mine, 404);
        if (str_starts_with($s->controller, 'eva_')) abort_unless($u->ra_role === 'owner' && (int) $s->created_by === (int) $u->id, 404);
        return $s;
    }

    public function listFor(User $u)
    {
        $q = DB::table('ra_browser_assist_sessions as s')->leftJoin('users as u', 'u.id', '=', 's.created_by')->select('s.*', 'u.name as helper_name');
        self::isSuperAdmin($u) ? $q->whereNull('s.ra_shop_id') : $q->where('s.ra_shop_id', $u->ra_shop_id);
        $q->where(fn ($q) => $q->whereIn('s.controller', ['staff', 'ai'])->orWhere('s.created_by', $u->id));
        return $q->orderByDesc('s.id')->limit(25)->get()->map(fn ($s) => $this->refresh($s));
    }

    // ---------- State ----------

    private function refresh(object $s): object
    {
        $now = now();
        $expired = ($s->status === 'waiting' && $s->pair_expires_at && $now->greaterThan($s->pair_expires_at))
            || ($s->status === 'paired' && $s->expires_at && $now->greaterThan($s->expires_at));
        if ($expired) {
            DB::table('ra_browser_assist_sessions')->where('id', $s->id)->update(['status' => 'expired', 'pair_code_hash' => null,
                'view_allowed_at' => null, 'control_allowed_at' => null, 'screen_allowed_at' => null, 'ended_at' => $now, 'ended_by' => 'timeout', 'updated_at' => $now]);
            $this->closeQueue($s->id, 'session ended');
            $this->forgetFrames($s->id);
            $s = DB::table('ra_browser_assist_sessions')->where('id', $s->id)->first();
        }
        $s->can_view = $s->status === 'paired' && $s->view_allowed_at !== null;
        $s->can_control = $s->can_view && $s->control_allowed_at !== null;
        $s->can_screen = $s->can_view && $s->screen_allowed_at !== null;
        return $s;
    }

    public function viewKinds(): array { return config('ra_browser_assist.view_kinds'); }
    public function controlKinds(): array { return config('ra_browser_assist.control_kinds'); }

    // ---------- Customer (extension) side ----------

    /** @return array{0: object, 1: string} the session and the device token for the extension. */
    public function pair(string $code, ?string $scope = null): array
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        $s = strlen($code) === 8 ? DB::table('ra_browser_assist_sessions')->where('pair_code_hash', hash('sha256', $code))->where('status', 'waiting')->first() : null;
        $s = $s ? $this->refresh($s) : null;
        if (!$s || $s->status !== 'waiting' || ($scope ? $scope !== $s->controller : str_starts_with($s->controller, 'eva_'))) throw ValidationException::withMessages(['code' => 'That code is not valid or has expired. Ask for a new one.']);
        $token = Str::random(48);
        $now = now();
        $claimed = DB::table('ra_browser_assist_sessions')->where('id', $s->id)
            ->where('status', 'waiting')->where('pair_code_hash', hash('sha256', $code))
            ->where('pair_expires_at', '>', $now)->update(['status' => 'paired', 'pair_code_hash' => null,
            'device_token_hash' => hash('sha256', $token), 'paired_at' => $now, 'last_seen_at' => $now,
            'expires_at' => $now->copy()->addMinutes(max(5, (int) config('ra_browser_assist.session_minutes'))), 'updated_at' => $now]);
        if ($claimed !== 1) throw ValidationException::withMessages(['code' => 'That code is not valid or has expired. Ask for a new one.']);
        $this->event($s->id, 'customer', null, 'paired');
        return [$this->find($s->id), $token];
    }

    public function byDeviceToken(?string $token): ?object
    {
        if (!$token || strlen($token) !== 48) return null;
        $s = DB::table('ra_browser_assist_sessions')->where('device_token_hash', hash('sha256', $token))->first();
        if (!$s) return null;
        $s = $this->refresh($s);
        if ($s->status === 'paired') DB::table('ra_browser_assist_sessions')->where('id', $s->id)->update(['last_seen_at' => now()]);
        return $s;
    }

    /** The customer gives or takes back permission. Control and whole screen need view; taking view back takes all of it back. */
    public function consent(object $s, bool $view, bool $control, bool $screen = false): object
    {
        abort_unless($s->status === 'paired', 410);
        $control = $view && $control;
        $screen = $view && $screen;
        $now = now();
        DB::table('ra_browser_assist_sessions')->where('id', $s->id)->update([
            'view_allowed_at' => $view ? ($s->view_allowed_at ?? $now) : null,
            'control_allowed_at' => $control ? ($s->control_allowed_at ?? $now) : null,
            'screen_allowed_at' => $screen ? ($s->screen_allowed_at ?? $now) : null, 'updated_at' => $now]);
        if ($view !== $s->can_view) $this->event($s->id, 'customer', null, $view ? 'view_allowed' : 'view_stopped');
        if ($control !== $s->can_control) $this->event($s->id, 'customer', null, $control ? 'control_allowed' : 'control_stopped');
        if ($screen !== $s->can_screen) $this->event($s->id, 'customer', null, $screen ? 'screen_allowed' : 'screen_stopped');
        if (!$view) $this->forgetFrames($s->id);
        if (!$screen) Cache::forget($this->frameKey($s->id, 'screen'));
        if (!$control) $this->closeQueue($s->id, 'The customer has not allowed control.', $this->controlKinds());
        if (!$view) $this->closeQueue($s->id, 'The customer has not allowed view.');
        return $this->find($s->id);
    }

    /** @param string $source 'tab' or 'screen'. A note (why there is no picture) replaces the last picture at once. */
    public function storeFrame(object $s, string $image, string $source = 'tab', ?string $note = null): void
    {
        $allowed = $source === 'screen' ? $s->can_screen : $s->can_view;
        if ($allowed && $note !== null) {
            Cache::put($this->frameKey($s->id, $source), ['image' => null, 'note' => $note, 'at' => now()->toIso8601String()], (int) config('ra_browser_assist.frame_seconds'));
            return;
        }
        if (!$allowed) throw ValidationException::withMessages(['image' => 'View is not allowed.']);
        if (strlen($image) > (int) config('ra_browser_assist.frame_max_bytes') || !preg_match('#^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+$#', $image)) {
            throw ValidationException::withMessages(['image' => 'The frame must be a JPEG, PNG or WebP image under the size limit.']);
        }
        Cache::put($this->frameKey($s->id, $source), ['image' => $image, 'at' => now()->toIso8601String()], (int) config('ra_browser_assist.frame_seconds'));
    }

    public function frame(object $s, string $source = 'tab'): ?array
    {
        return ($source === 'screen' ? $s->can_screen : $s->can_view) ? Cache::get($this->frameKey($s->id, $source)) : null;
    }

    /** Hands queued commands to the extension, re-checking permission at delivery. */
    public function deliver(object $s): array
    {
        if (!$s->can_view) return [];
        $kinds = $s->can_control ? array_merge($this->viewKinds(), $this->controlKinds()) : $this->viewKinds();
        if (!$s->can_control) $this->closeQueue($s->id, 'The customer has not allowed control.', $this->controlKinds());
        $rows = DB::table('ra_browser_assist_commands')->where('session_id', $s->id)->where('status', 'queued')->whereIn('kind', $kinds)->orderBy('id')->limit(10)->get();
        if ($rows->isEmpty()) return [];
        DB::table('ra_browser_assist_commands')->whereIn('id', $rows->pluck('id'))->update(['status' => 'sent', 'updated_at' => now()]);
        return $rows->map(fn ($c) => ['id' => $c->id, 'kind' => $c->kind, 'payload' => json_decode((string) $c->payload, true) ?: [], 'by_ai' => (bool) $c->by_ai])->all();
    }

    public function result(object $s, int $commandId, bool $ok, ?string $result): void
    {
        $c = DB::table('ra_browser_assist_commands')->where('id', $commandId)->where('session_id', $s->id)->where('status', 'sent')->first();
        if ($c && $ok && in_array($c->kind, RaMoveAgent::KINDS, true)) {
            if (!$s->can_view) [$ok, $result] = [false, 'The customer has stopped sharing.'];
            else try { $result = RaMoveAgent::receive($s, $c, (string) $result); } catch (ValidationException $e) { [$ok, $result] = [false, $e->getMessage()]; }
        }
        $n = DB::table('ra_browser_assist_commands')->where('id', $commandId)->where('session_id', $s->id)->where('status', 'sent')
            ->update(['status' => $ok ? 'done' : 'failed', 'result' => $result !== null ? Str::limit($result, 20000, '…') : null, 'updated_at' => now()]);
        abort_unless($n === 1, 404);
    }

    // ---------- Commands ----------

    /** Queue a command for the customer's tab. Refused unless the customer currently allows it. */
    public function queue(object $s, ?User $u, bool $byAi, string $kind, array $in): object
    {
        if ($s->status !== 'paired') throw ValidationException::withMessages(['kind' => 'The session is not active.']);
        if ($byAi && $s->controller !== 'ai') throw ValidationException::withMessages(['kind' => 'This session is not for the Repair Agent.']);
        $isView = in_array($kind, $this->viewKinds(), true);
        $isControl = in_array($kind, $this->controlKinds(), true);
        if (!$isView && !$isControl) throw ValidationException::withMessages(['kind' => 'Unknown action.']);
        if (!$s->can_view) throw ValidationException::withMessages(['kind' => 'The customer has not allowed view.']);
        if ($isControl && !$s->can_control) throw ValidationException::withMessages(['kind' => 'The customer has not allowed control.']);
        if ($byAi && RaMoveAgent::moveFor((int) $s->id) && !in_array($kind, RaMoveAgent::AI_KINDS, true)) throw ValidationException::withMessages(['kind' => 'The AI helper cannot do that while a shop is moving over.']);
        $payload = in_array($kind, RaMoveAgent::KINDS, true) ? RaMoveAgent::payload($s, $kind, $in) : $this->payload($kind, $in);
        $id = DB::table('ra_browser_assist_commands')->insertGetId(['session_id' => $s->id, 'kind' => $kind, 'payload' => json_encode($payload),
            'status' => 'queued', 'created_by' => $u?->id, 'by_ai' => $byAi, 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_browser_assist_commands')->where('id', $id)->first();
    }

    private function payload(string $kind, array $in): array
    {
        $selector = fn () => Str::limit(trim((string) ($in['selector'] ?? '')), 300, '');
        $bad = fn (string $m) => throw ValidationException::withMessages(['payload' => $m]);
        switch ($kind) {
            case 'navigate':
                $url = trim((string) ($in['url'] ?? ''));
                if (!preg_match('#^https?://[^\s]+$#i', $url) || strlen($url) > 2000) $bad('Enter a full web address starting with http:// or https://.');
                return ['url' => $url];
            case 'click':
                if ($selector() !== '') return ['selector' => $selector()];
                // A click on the picture: how far across and down the page it was, 0 to 1.
                if (isset($in['fx'], $in['fy']) && is_numeric($in['fx']) && is_numeric($in['fy'])) {
                    return ['fx' => round(max(0, min(1, (float) $in['fx'])), 4), 'fy' => round(max(0, min(1, (float) $in['fy'])), 4)];
                }
                if (isset($in['x'], $in['y']) && is_numeric($in['x']) && is_numeric($in['y'])) return ['x' => (int) $in['x'], 'y' => (int) $in['y']];
                $bad('Give a selector or a position to click.');
            case 'type':
                if ((string) ($in['text'] ?? '') === '') $bad('Enter the text to type.');
                // No selector: the field that was clicked last.
                return ['selector' => $selector(), 'text' => Str::limit((string) ($in['text'] ?? ''), 500, '')];
            case 'scroll':
                return ['dy' => max(-5000, min(5000, (int) ($in['dy'] ?? 600)))];
            case 'key':
                $key = (string) ($in['key'] ?? '');
                in_array($key, ['Enter', 'Tab', 'Escape', 'ArrowDown', 'ArrowUp'], true) || $bad('That key is not allowed.');
                return ['key' => $key];
            default:
                return [];
        }
    }

    public function end(object $s, string $by, ?int $userId = null): void
    {
        if (!in_array($s->status, ['waiting', 'paired'], true)) return;
        DB::table('ra_browser_assist_sessions')->where('id', $s->id)->update(['status' => 'ended', 'pair_code_hash' => null,
            'view_allowed_at' => null, 'control_allowed_at' => null, 'screen_allowed_at' => null, 'ended_at' => now(), 'ended_by' => $by, 'updated_at' => now()]);
        $this->closeQueue($s->id, 'session ended');
        $this->forgetFrames($s->id);
        $this->event($s->id, $by, $userId, 'ended');
    }

    public function log(int $sessionId)
    {
        $c = DB::table('ra_browser_assist_commands')->where('session_id', $sessionId)->orderByDesc('id')->limit(30)->get();
        $e = DB::table('ra_browser_assist_events')->where('session_id', $sessionId)->orderByDesc('id')->limit(30)->get();
        return [$c, $e];
    }

    private function closeQueue(int $sessionId, string $why, ?array $kinds = null): void
    {
        $q = DB::table('ra_browser_assist_commands')->where('session_id', $sessionId)->whereIn('status', ['queued', 'sent']);
        if ($kinds) $q->whereIn('kind', $kinds);
        $q->update(['status' => 'refused', 'result' => $why, 'updated_at' => now()]);
    }

    private function frameKey(int $id, string $source = 'tab'): string { return 'ra-browser-assist-frame-' . $id . ($source === 'screen' ? '-screen' : ''); }

    private function forgetFrames(int $id): void
    {
        foreach (['tab', 'screen'] as $source) Cache::forget($this->frameKey($id, $source));
    }

    private function event(int $sessionId, string $actor, ?int $userId, string $action): void
    {
        DB::table('ra_browser_assist_events')->insert(['session_id' => $sessionId, 'actor' => $actor, 'user_id' => $userId, 'action' => $action, 'created_at' => now()]);
    }
}
