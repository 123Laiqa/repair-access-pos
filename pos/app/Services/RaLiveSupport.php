<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Q-SUP-2 phase 1: "Share POS only".
 *
 * A shop user agrees to share and gets a one-time code. They read it to a Soft Access
 * staff member, who enters it in Super Admin and sees a read-only, masked copy of the
 * POS page the shop user is on. The copy is relayed through the POS server cache (never
 * stored), rendered in a sandboxed frame with no scripts, and stops as soon as the shop
 * user leaves POS. No screen capture, voice, relay provider or remote control.
 *
 * A session ends when either side stops it, when it expires, when the shop user has no
 * POS page open for a short while, on sign-out, and on Privacy Lock. Every step is logged;
 * screen contents never are.
 */
class RaLiveSupport
{
    /** Route names that are never mirrored: sign-in, security, payments and the lock itself. */
    public const HIDDEN_ROUTES = [
        'ra.account*', 'ra.mfa*', 'ra.identity*', 'ra.privacy_lock*', 'ra.live_support*', 'ra.support_access*',
        '*password*', '*stripe*', '*payment*', '*card_terminal*', '*checkout*', '*api_key*', '*w128*',
    ];

    public static function installed(): bool
    {
        return Schema::hasTable('ra_live_support_sessions') && Schema::hasTable('ra_live_support_events');
    }

    public static function enabled(): bool
    {
        return (bool) config('ra_live_support.enabled') && self::installed();
    }

    public static function canShare(?User $u): bool
    {
        return $u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->ra_support_grant_id
            && in_array($u->ra_role, ['owner', 'manager', 'cashier', 'technician'], true);
    }

    public static function isStaff(?User $u): bool
    {
        return $u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed();
    }

    public static function hiddenRoute(?string $name): bool
    {
        if ($name === null || $name === '') return true;
        foreach (self::HIDDEN_ROUTES as $p) if (\Illuminate\Support\Str::is($p, $name)) return true;
        return false;
    }

    /** Route name for a POS path, or null when it is not a POS page. */
    public static function routeForPath(string $path): ?string
    {
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) return null;
        try {
            $route = app('router')->getRoutes()->match(Request::create($path, 'GET'));
        } catch (\Throwable) {
            return null;
        }
        $name = $route->getName();
        $mw = $route->gatherMiddleware();
        return $name && in_array('auth', $mw, true) ? $name : null;
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    // ---------- Shop side ----------

    /** @return array{0:object,1:string} the session and its one-time code */
    public function start(User $u): array
    {
        abort_unless(self::canShare($u), 403);
        if (RaPrivacyLock::active((int) $u->ra_shop_id)) {
            throw ValidationException::withMessages(['consent' => 'This POS is locked. Live support is not available.']);
        }
        $open = DB::table('ra_live_support_sessions')->where('user_id', $u->id)->whereIn('status', ['waiting', 'live'])->get();
        foreach ($open as $s) $this->end($s, 'shop', $u->id, 'restarted');

        do {
            $code = (string) random_int(10000000, 99999999);
        } while (DB::table('ra_live_support_sessions')->where('code_hash', self::hash($code))->where('status', 'waiting')->exists());

        $id = DB::table('ra_live_support_sessions')->insertGetId([
            'ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'code_hash' => self::hash($code), 'status' => 'waiting',
            'consented_at' => now(), 'join_by' => now()->addMinutes((int) config('ra_live_support.join_minutes', 10)),
            'expires_at' => now()->addMinutes((int) config('ra_live_support.session_minutes', 30)),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->log($id, (int) $u->ra_shop_id, 'consent_given', 'shop', $u->id, ['mode' => 'pos_only_read_only']);

        return [DB::table('ra_live_support_sessions')->find($id), $code];
    }

    /** The user's open session, after ending it if it has expired, gone stale or the shop is locked. */
    public function current(?User $u): ?object
    {
        if (!$u || !$u->ra_shop_id || !self::installed()) return null;
        $s = DB::table('ra_live_support_sessions')->where('user_id', $u->id)->whereIn('status', ['waiting', 'live'])->orderByDesc('id')->first();
        return $s ? $this->fresh($s) : null;
    }

    /** Ends a session that should no longer run and returns null; otherwise returns it. */
    public function fresh(object $s): ?object
    {
        if (!in_array($s->status, ['waiting', 'live'], true)) return null;
        $reason = null;
        if (RaPrivacyLock::active((int) $s->ra_shop_id)) $reason = 'privacy_lock';
        elseif (now()->gte($s->expires_at)) $reason = 'expired';
        elseif ($s->status === 'waiting' && now()->gte($s->join_by)) $reason = 'code_unused';
        elseif ($s->status === 'live') {
            $last = $s->last_frame_at ?? $s->joined_at;
            if ($last && now()->diffInSeconds($last, true) > (int) config('ra_live_support.stale_seconds', 90)) $reason = 'left_pos';
        }
        if ($reason) {
            $this->end($s, 'system', null, $reason);
            return null;
        }
        return $s;
    }

    public function ownSession(User $u, int $id): object
    {
        $s = DB::table('ra_live_support_sessions')->where('id', $id)->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($s, 404);
        return $s;
    }

    /**
     * Stores the latest masked POS page in cache. "away" clears it at once (the user is leaving the page).
     * Pages that are not POS pages, or are on the hidden list, are replaced by a notice.
     */
    public function pushFrame(User $u, int $id, array $in): array
    {
        $s = $this->fresh($this->ownSession($u, $id));
        if (!$s) return ['state' => 'ended'];
        $key = 'ra_live_support_frame:' . $s->id;
        $ttl = (int) config('ra_live_support.frame_seconds', 120);

        if (!empty($in['away'])) {
            Cache::forget($key);
            return ['state' => $s->status];
        }
        $path = (string) ($in['path'] ?? '');
        $route = self::routeForPath($path);
        if ($route === null || self::hiddenRoute($route)) {
            $frame = ['hidden' => true, 'title' => 'Hidden page', 'html' => '', 'css' => '', 'at' => now()->toIso8601String()];
        } elseif (!empty($in['same']) && Cache::has($key)) {
            $frame = Cache::get($key);
            $frame['at'] = now()->toIso8601String();
        } else {
            $html = (string) ($in['html'] ?? '');
            $css = (string) ($in['css'] ?? '');
            if (strlen($html) + strlen($css) > (int) config('ra_live_support.frame_max_bytes', 400000)) {
                $frame = ['hidden' => true, 'title' => 'Page too large to share', 'html' => '', 'css' => '', 'at' => now()->toIso8601String()];
            } else {
                $frame = ['hidden' => false, 'title' => mb_substr(strip_tags((string) ($in['title'] ?? '')), 0, 120),
                    'html' => self::cleanHtml($html), 'css' => self::cleanCss($css), 'at' => now()->toIso8601String()];
            }
        }
        $frame['route'] = $route;
        Cache::put($key, $frame, $ttl);
        if (!$s->last_frame_at || now()->diffInSeconds($s->last_frame_at, true) >= 10) {
            DB::table('ra_live_support_sessions')->where('id', $s->id)->update(['last_frame_at' => now(), 'updated_at' => now()]);
        }
        return ['state' => $s->status];
    }

    // ---------- Soft Access side ----------

    public function join(User $staff, string $code): object
    {
        abort_unless(self::isStaff($staff), 403);
        $limiter = 'ra-live-support-join:' . $staff->id;
        if (RateLimiter::tooManyAttempts($limiter, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many wrong codes. Try again in a few minutes.']);
        }
        $code = preg_replace('/\D/', '', $code);
        $s = $code === '' ? null : DB::table('ra_live_support_sessions')->where('code_hash', self::hash($code))->where('status', 'waiting')->orderByDesc('id')->first();
        $s = $s ? $this->fresh($s) : null;
        if (!$s) {
            RateLimiter::hit($limiter, 600);
            DB::table('ra_audit_logs')->insert(['actor_id' => $staff->id, 'ra_shop_id' => null, 'action' => 'live_support.code_failed',
                'details' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);
            throw ValidationException::withMessages(['code' => 'That code is not valid or has expired. Ask the shop to start sharing again.']);
        }
        RateLimiter::clear($limiter);
        $done = DB::table('ra_live_support_sessions')->where('id', $s->id)->where('status', 'waiting')
            ->update(['status' => 'live', 'viewer_id' => $staff->id, 'joined_at' => now(), 'code_hash' => str_repeat('0', 64), 'updated_at' => now()]);
        abort_unless($done === 1, 409);
        $this->log((int) $s->id, (int) $s->ra_shop_id, 'staff_joined', 'staff', $staff->id);
        return DB::table('ra_live_support_sessions')->find($s->id);
    }

    public function viewerSession(User $staff, int $id): object
    {
        abort_unless(self::isStaff($staff), 403);
        $s = DB::table('ra_live_support_sessions')->where('id', $id)->where('viewer_id', $staff->id)->first();
        abort_unless($s, 404);
        return $s;
    }

    public function frameFor(User $staff, int $id): array
    {
        $s = $this->fresh($this->viewerSession($staff, $id));
        if (!$s) return ['state' => 'ended'];
        $frame = Cache::get('ra_live_support_frame:' . $s->id);
        return ['state' => 'live', 'frame' => $frame, 'expires_at' => (string) $s->expires_at];
    }

    // ---------- Both ----------

    public function end(object $s, string $actorType, ?int $actorId, string $reason): void
    {
        $n = DB::table('ra_live_support_sessions')->where('id', $s->id)->whereIn('status', ['waiting', 'live'])
            ->update(['status' => 'ended', 'ended_at' => now(), 'end_reason' => $reason, 'code_hash' => str_repeat('0', 64), 'updated_at' => now()]);
        Cache::forget('ra_live_support_frame:' . $s->id);
        if ($n) $this->log((int) $s->id, (int) $s->ra_shop_id, 'ended', $actorType, $actorId, ['reason' => $reason]);
    }

    /** Privacy Lock, sign-out and similar: end every open session for a shop or user. */
    public function endAllFor(?int $shopId, ?int $userId, string $reason, ?int $actorId = null): int
    {
        if (!self::installed()) return 0;
        $q = DB::table('ra_live_support_sessions')->whereIn('status', ['waiting', 'live']);
        if ($shopId) $q->where('ra_shop_id', $shopId);
        if ($userId) $q->where('user_id', $userId);
        $rows = $q->get();
        foreach ($rows as $s) $this->end($s, $actorId ? 'shop' : 'system', $actorId, $reason);
        return $rows->count();
    }

    public function log(int $sessionId, int $shopId, string $kind, string $actorType, ?int $actorId, array $details = []): void
    {
        DB::table('ra_live_support_events')->insert(['session_id' => $sessionId, 'ra_shop_id' => $shopId, 'kind' => $kind,
            'actor_type' => $actorType, 'actor_id' => $actorId, 'details' => $details ? json_encode($details) : null, 'created_at' => now()]);
    }

    // ---------- Cleaning ----------

    /** Defence in depth: the viewer frame is sandboxed with no scripts, but markup is cleaned here as well. */
    public static function cleanHtml(string $html): string
    {
        if (trim($html) === '') return '';
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><!DOCTYPE html><html><body><div id="ra-ls-root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new \DOMXPath($doc);
        foreach (iterator_to_array($xp->query('//script|//iframe|//frame|//object|//embed|//link|//meta|//base|//template|//noscript|//style|//applet|//portal|//*[@data-ra-sensitive]')) as $n) {
            $n->parentNode?->removeChild($n);
        }
        foreach (iterator_to_array($xp->query('//input[@type="hidden"]|//input[@type="password"]')) as $n) $n->parentNode?->removeChild($n);
        foreach (iterator_to_array($xp->query('//@*')) as $a) {
            $name = strtolower($a->nodeName);
            $val = strtolower(preg_replace('/\s+/', '', $a->nodeValue ?? ''));
            if (str_starts_with($name, 'on') || in_array($name, ['srcdoc', 'formaction', 'action', 'ping', 'srcset'], true)
                || (in_array($name, ['href', 'src', 'xlink:href', 'poster', 'background', 'data'], true) && !str_starts_with($val, '#'))
                || ($name === 'style' && (str_contains($val, 'url(') || str_contains($val, 'expression(')))) {
                $a->ownerElement?->removeAttributeNode($a);
            }
        }
        $root = $doc->getElementById('ra-ls-root');
        $out = '';
        if ($root) foreach ($root->childNodes as $c) $out .= $doc->saveHTML($c);
        return $out;
    }

    public static function cleanCss(string $css): string
    {
        $css = preg_replace('#</?\s*style#i', '', $css);
        $css = preg_replace('/@import[^;]*;?/i', '', $css);
        $css = preg_replace('/url\s*\([^)]*\)/i', 'none', $css);
        return mb_substr($css, 0, 200000);
    }
}
