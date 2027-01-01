<?php

namespace App\Services\Connector;

use App\Models\User;
use App\Services\{RaPrivacyLock, RaSignInMemory};
use App\Support\RaPortalHosts;
use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Cookie\CookieJar;
use Illuminate\Cookie\Middleware\{AddQueuedCookiesToResponse, EncryptCookies};
use Illuminate\Foundation\Http\Middleware\{ConvertEmptyStringsToNull, TrimStrings, ValidateCsrfToken};
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Routing\{Route, Router};
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\{Cache, Crypt, DB, Facade};
use Illuminate\Support\{Arr, Str, ViewErrorBag};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Opens a POS page, or presses one of its buttons, as one person and without a browser.
 *
 * The request goes through the POS's own route with every check on it: role, named role, branch, plugin, Privacy Lock, two-step sign-in
 * and the page's own validation. Only four parts of a browser visit are left out, because there is no browser: its cookies (two), its
 * session file and the form's anti-forgery stamp. The session lives in memory and is kept, encrypted, for this one connection, so a page
 * that checks first and saves after still works. Whatever was going on in the outer request is put back afterwards.
 */
final class Runner
{
    private const WITHOUT = [EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ValidateCsrfToken::class];
    /** Rebuilt for the page and put back after it. */
    private const PARTS = ['session', 'session.store', 'auth', 'cookie', 'redirect', ResponseFactory::class, ...self::WITHOUT];
    private const SAYS = ['message', 'status', 'success', 'financial_success', 'spt_ok'];
    private const WRONG = ['error', 'spt_error', 'draft_error', 'google_problem'];
    private static bool $busy = false;

    /** The route behind an address, or null. Only signed-in POS pages exist here: never Super Admin, a customer's link or a machine's address. */
    public static function route(string $method, string $address): ?Route
    {
        $path = explode('?', $address, 2)[0];
        if (!preg_match('~^/pos(/[A-Za-z0-9_-][A-Za-z0-9._-]*)*$~D', $path) || strlen($address) > 2000) return null;
        app(\Illuminate\Contracts\Http\Kernel::class); // knows the checks each page has, also when nothing was asked over the web yet
        try { $route = app('router')->getRoutes()->match(Request::create($path, $method)); } catch (HttpExceptionInterface) { return null; }
        return in_array('auth', app('router')->gatherRouteMiddleware($route), true) || in_array(\Illuminate\Auth\Middleware\Authenticate::class, app('router')->gatherRouteMiddleware($route), true) ? $route : null;
    }

    /** An address without the two boxes that would turn one kind of save into another: "_method" in the address counts for the POS just like the one in a form. */
    public static function plain(string $address): string
    {
        [$path, $q] = explode('?', $address, 2) + [1 => ''];
        parse_str($q, $has); unset($has['_method'], $has['_token']);
        return $has ? $path.'?'.http_build_query($has) : $path;
    }

    /**
     * @param array $as ['json' => what the page's own script asks for, 'link' => the connection, 'fresh' => a two-step code was just given]
     * @return array{status: int, html: ?string, json: mixed, file: bool, away: bool, to: ?string, says: list<string>, wrong: list<string>}
     */
    public static function run(User $u, object $link, string $method, string $address, array $fields = [], array $as = []): array
    {
        $out = ['status' => 404, 'html' => null, 'json' => null, 'file' => false, 'away' => false, 'to' => null, 'says' => [], 'wrong' => []];
        $method = strtoupper($method);
        if (self::$busy || !$route = self::route($method, $address)) return ['wrong' => ['There is no such page in the POS.']] + $out;

        $address = self::plain($address); unset($fields['_method'], $fields['_token']);
        $app = app(); $outer = $app['request'];
        $r = Request::create($outer->getSchemeAndHttpHost().$address, $method, $fields, [], [], ['REMOTE_ADDR' => $outer->ip(), 'HTTP_USER_AGENT' => 'Repair Access connector',
            'HTTP_ACCEPT' => !empty($as['json']) ? 'application/json' : 'text/html', 'HTTP_REFERER' => $outer->getSchemeAndHttpHost().($as['from'] ?? $address)]);
        if (!empty($as['json'])) $r->headers->set('X-Requested-With', 'XMLHttpRequest');
        if (($portal = $outer->attributes->get(RaPortalHosts::REQUEST_KEY)) !== null || RaPortalHosts::enabled()) $r->attributes->set(RaPortalHosts::REQUEST_KEY, $portal ?? RaPortalHosts::STAFF);

        $router = $app['router']; $driver = config('session.driver'); $level = DB::transactionLevel();
        $kept = (fn (array $parts) => array_intersect_key($this->instances, array_flip($parts)))->call($app, self::PARTS);
        [$current, $asked] = (fn () => [$this->current, $this->currentRequest])->call($router);
        self::$busy = true;
        try {
            config(['session.driver' => 'array']);
            foreach (self::PARTS as $p) $app->forgetInstance($p);
            foreach (self::WITHOUT as $p) $app->instance($p, new class { public function handle($r, $next) { return $next($r); } });
            $app->instance('session', $sessions = new SessionManager($app));
            $app->instance('session.store', $s = $sessions->driver());
            $app->instance('auth', $auth = new AuthManager($app));
            $app->instance('cookie', new CookieJar);
            self::clear();
            $s->start();
            $s->replace(self::memory($link, $u));
            // Signed in with a code when the connection was made. As on a remembered computer, the most sensitive pages still ask for a new one.
            if ($u->hasMfa()) $s->put(['ra_mfa_passed' => $u->id] + (empty($as['fresh']) ? [RaSignInMemory::SESSION_TRUSTED => $u->id] : []));
            if ($link->active_branch_id) $s->put('ra_active_branch_id', (int) $link->active_branch_id);
            $r->setLaravelSession($s);
            $app->instance('request', $r);
            $auth->guard()->setUser($u);
            RaPrivacyLock::flush();
            $route->flushController();

            try {
                $res = app(TrimStrings::class)->handle($r, fn ($r) => app(ConvertEmptyStringsToNull::class)->handle($r, fn ($r) => $router->dispatch($r)));
            } catch (HttpResponseException $e) {
                $res = $e->getResponse();
            }
            $out['status'] = $res->getStatusCode();
            foreach (self::SAYS as $k) if (is_string($v = $s->get($k)) && trim($v) !== '') $out['says'][] = trim($v);
            foreach (self::WRONG as $k) if (is_string($v = $s->get($k)) && trim($v) !== '') $out['wrong'][] = trim($v);
            if (($bag = $s->get('errors')) instanceof ViewErrorBag) foreach ($bag->getBags() as $b) array_push($out['wrong'], ...$b->all());
            $type = strtolower((string) $res->headers->get('Content-Type'));
            if ($res->isRedirection()) $out = self::where($r, (string) $res->headers->get('Location')) + $out;
            elseif ($res instanceof JsonResponse || str_contains($type, 'json')) $out['json'] = json_decode((string) $res->getContent(), true);
            elseif ($res->headers->has('Content-Disposition') || $res->getContent() === false || ($type !== '' && !str_contains($type, 'text/html'))) $out['file'] = true;
            elseif ($out['status'] < 400) $out['html'] = (string) $res->getContent();
            if ($out['status'] >= 400 && !$out['wrong']) $out['wrong'][] = self::refusal($out, $res->exception ?? null);
        } catch (\Throwable $e) {
            if ($link->assistant === 'claude' && $e instanceof \Illuminate\Validation\ValidationException) {
                $out = ['status' => 422, 'wrong' => Arr::flatten($e->errors())] + $out;
            } elseif ($link->assistant === 'claude' && $e instanceof HttpExceptionInterface) {
                $out = ['status' => $e->getStatusCode(), 'wrong' => [$e->getMessage()]] + $out;
            } else {
                report($e);
                $out = ['status' => 500, 'wrong' => [self::refusal(['status' => 500, 'json' => null], $e)]] + $out;
            }
        } finally {
            while (DB::transactionLevel() > $level) DB::rollBack();
            if (isset($s)) self::remember($link, $u, $s->all());
            foreach (self::PARTS as $p) $app->forgetInstance($p);
            config(['session.driver' => $driver]);
            foreach ($kept as $p => $was) $app->instance($p, $was);
            $app->instance('request', $outer); // only ever swapped, never taken away: that is what tells the rest of the app who is asking
            (function () use ($current, $asked) { $this->current = $current; $this->currentRequest = $asked; })->call($router);
            self::clear();
            $app['view']->share('errors', new ViewErrorBag);
            self::$busy = false;
        }
        $out['wrong'] = array_values(array_unique(array_filter($out['wrong'], 'is_string')));
        if ($link->assistant === 'claude' && $out['status'] >= 400) {
            $out['wrong'] = [ClaudePilot::reason($out['status'], $out['wrong'])];
            $out['json'] = null;
        }
        return $out;
    }

    /** True while a page is being opened or saved for an assistant, for the few places that need to know. */
    public static function working(): bool
    {
        return self::$busy;
    }

    private static function clear(): void
    {
        foreach (['request', 'session', 'session.store', 'auth', 'cookie', 'redirect', ResponseFactory::class] as $p) Facade::clearResolvedInstance($p);
    }

    /** Where the POS sent the person next: another POS page, or somewhere outside it, which is only told as such. */
    private static function where(Request $r, string $to): array
    {
        $p = parse_url($to);
        $here = !isset($p['host']) || strtolower($p['host']) === strtolower($r->getHost());
        $path = '/'.ltrim($p['path'] ?? '/', '/').(isset($p['query']) ? '?'.$p['query'] : '');
        if (!$here || !preg_match('~^/pos([/?]|$)~', $path)) return $here && preg_match('~^/(login|logout|account|pending|reopen|close-or-reopen)?([/?]|$)~', $path) ? ['to' => null, 'status' => 403, 'wrong' => ['The POS needs the person to do this themselves: sign-in or a two-step code. Ask them to do it in the POS.']] : ['away' => true];
        return ['to' => $path];
    }

    /** Why it was refused, in the POS's own words where it gave any. A fault inside the POS is never quoted. */
    private static function refusal(array $out, ?\Throwable $e): string
    {
        $say = is_array($out['json']) ? ($out['json']['message'] ?? $out['json']['error'] ?? null) : null;
        if (is_array($out['json']['errors'] ?? null)) $say = implode(' ', array_filter(Arr::flatten($out['json']['errors']), 'is_string'));
        if ($e instanceof HttpExceptionInterface && !$e->getPrevious() && !str_contains($e->getMessage(), 'could not be found')) $say = $say ?: $e->getMessage();
        if ($out['status'] >= 500 && !$e instanceof HttpExceptionInterface) $say = null;
        return is_string($say) && trim($say) !== '' ? trim($say) : match (true) {
            $out['status'] === 401 => 'Sign in again.',
            $out['status'] === 403 => 'This is not part of this person\'s role, or it is switched off for the shop.',
            $out['status'] === 404 => 'Not found in this shop, or not switched on for this person.',
            $out['status'] === 419 => 'That page was open too long. Open it again.',
            $out['status'] === 429 => 'Too many tries. Wait a minute.',
            $out['status'] >= 500 => 'The POS had a problem with that.',
            default => 'The POS did not accept it.',
        };
    }

    // ---- what one page hands to the next -----------------------------------------------------------------------

    private static function memory(object $link, User $u): array
    {
        try { $kept = Cache::get('connector-session:'.$link->id); $kept = $kept ? unserialize(Crypt::decryptString($kept), ['allowed_classes' => true]) : []; } catch (\Throwable) { $kept = []; }
        return is_array($kept) && ($kept['_for'] ?? 0) === $u->id ? $kept : ['_for' => $u->id, '_token' => Str::random(40)];
    }

    /** Messages and typed values are for one page only, and who is signed in is worked out afresh each time. */
    private static function remember(object $link, User $u, array $all): void
    {
        foreach ((array) ($all['_flash']['new'] ?? []) as $k) Arr::forget($all, $k);
        foreach ((array) ($all['_flash']['old'] ?? []) as $k) Arr::forget($all, $k);
        unset($all['_flash'], $all['_previous'], $all['url'], $all['ra_mfa_passed'], $all[RaSignInMemory::SESSION_TRUSTED], $all['ra_active_branch_id'], $all['ra_app_session']);
        foreach (array_keys($all) as $k) if (str_starts_with($k, 'login_') || str_starts_with($k, 'password_hash_')) unset($all[$k]);
        try { Cache::put('connector-session:'.$link->id, Crypt::encryptString(serialize(['_for' => $u->id] + $all)), 1800); } catch (\Throwable) { Cache::forget('connector-session:'.$link->id); }
    }

    public static function forget(int $link): void
    {
        Cache::forget('connector-session:'.$link);
    }
}
