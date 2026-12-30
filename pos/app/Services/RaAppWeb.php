<?php

namespace App\Services;

use App\Models\User;
use App\Services\AgentChat\RaAgentChat;
use App\Services\AgentPro\EvaVoice;
use App\Support\RaPortalHosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Cache, DB};
use Illuminate\Support\Str;

/**
 * The POS's own pages, Eva and the AI view inside the phone app (owner, 26 Dec 2026).
 *
 * The phone swaps its own sign-in for a pass that works once and for a minute. The pass opens a web session that belongs to that
 * phone sign-in: it ends when the phone is signed out, expires or the account changes, and it is look only where the phone is.
 */
final class RaAppWeb
{
    public const SESSION = 'ra_app_session';
    public const HEADER = 'X-RA-App-Pass';
    private const SECONDS = 60;

    /** All a look-only phone may send: talking to Eva and the assistant, the view switch, its own code, the lock and signing out. */
    private const LOOK_ONLY_MAY = ['ra.eva.start', 'ra.eva.labels', 'ra.eva.words', 'ra.eva.end', 'ra.agent.send', 'ra.agent.task', 'ra.agent.view', 'ra.mfa.verify', 'ra.lock.on', 'ra.lock.open', 'ra.logout'];
    /** Opened with a plain link, but they start something: joining another company's account, or a fresh copy from one. */
    private const LOOK_ONLY_NOT = ['*.callback', '*.connect', '*.authorize', '*.start', '*.sync', 'ra.google-connect.return', 'ra.wallet.connected', 'ra.notifications.open'];

    /**
     * Where a shop pays us: not in the phone app (owner, 27 Dec 2026; Google wants its own billing for software sold in an app).
     * The POS website keeps every one of these pages.
     */
    private const NOT_IN_APP = ['ra.plan.*', 'ra.subscriptions.*', 'ra.billing', 'ra.billing.*', 'ra.direct-debit', 'ra.direct-debit.*', 'ra.services', 'ra.services.*',
        'ra.store', 'ra.store.buy', 'ra.marketing.plans', 'ra.marketing.plans.*', 'ra.website.themes', 'ra.website.themes.*', 'ra.wallet.subscriptions'];
    /** The start of those pages' addresses, for links to them on other pages. */
    private const NOT_IN_APP_PATHS = ['/pos/settings/plan', '/pos/subscriptions', '/pos/billing', '/pos/services', '/pos/online-platforms', '/pos/marketing/plans', '/pos/website/themes', '/pos/wallet/subscriptions'];

    /** Eva's own pages and the ones she fills, left out of the phone app while she is off there (RA_MOBILE_APP_EVA). */
    private const EVA = ['ra.eva', 'ra.eva.*', 'ra.agent', 'ra.agent.*', 'ra.ai-usage', 'ra.my_email', 'ra.my_email.*', 'ra.social.*', 'ra.computer', 'ra.computer.*', 'ra.live_chat.eva'];
    private const EVA_PATHS = ['/pos/eva', '/pos/agent', '/pos/ai-usage', '/pos/my-emails', '/pos/this-computer', '/pos/marketing/week', '/pos/marketing/ideas', '/pos/marketing/shops', '/pos/marketing/buyers', '/pos/marketing/sell'];

    /** Left out of the phone app, kept on the web (owner, 30 Dec 2026): the POS AI chat, the video maker and the Business Growth Centre. */
    private const WEB_ONLY = ['ra.ai-feature-chat.*', 'ra.videos', 'ra.videos.*', 'ra.film', 'ra.film.*', 'ra.growth', 'ra.growth.*', 'ra.marketing.chat', 'ra.marketing.chat.*', 'ra.marketing.designs', 'ra.marketing.design.*'];
    private const WEB_ONLY_PATHS = ['/pos/ai-feature-chat', '/pos/videos', '/pos/film', '/pos/growth', '/pos/marketing/studio', '/pos/marketing/designs'];
    /** Words that speak of them. Cards, tips and switches that use these are not shown in the app. */
    private const WEB_ONLY_WORDS = '/POS AI chat|make a video|video maker|growth centre|marketing designs|studio chat|AI banners?|AI plan|AI \+ human/i';

    /** True while the app's own list of pages is being made, which happens outside a page of the app. */
    private static bool $listing = false;

    /** Remembers, for this request only, which phone it came from. */
    public static function from(object $phone): void
    {
        request()->attributes->set(self::SESSION, $phone);
    }

    /** Is Eva on in this phone's app? Everywhere, or only in an Android version built with her or the private iPhone test app, for the shops named. */
    private static function eva(): bool
    {
        if (config('ra_mobile_staff.app_eva')) return true;
        $phone = request()->attributes->get(self::SESSION);
        $shops = [RaMobileStaff::WITH_EVA => 'android_eva_shops', RaMobileStaff::IPHONE_TEST => 'iphone_test_eva_shops'][$phone->platform ?? ''] ?? null;
        return $shops && EvaVoice::named((string) config("ra_mobile_staff.$shops"), (int) $phone->ra_shop_id);
    }

    /** This page or list is for the phone app, and Eva is off there: say nothing about her. Always false on the web. */
    public static function noEva(): bool
    {
        return !self::eva() && (self::$listing || self::inside());
    }

    /** This text is for the phone app and speaks of something that is only on the web. Always false on the web. */
    public static function webOnly(string $text): bool
    {
        return (self::$listing || self::inside()) && preg_match(self::WEB_ONLY_WORDS, $text) === 1;
    }

    private static function paths(): array
    {
        return [...self::NOT_IN_APP_PATHS, ...self::WEB_ONLY_PATHS, ...(self::eva() ? [] : self::EVA_PATHS)];
    }

    /** Is this address one the phone app leaves out? */
    public static function leftOut(string $path): bool
    {
        foreach (self::paths() as $p) if ($path === $p || str_starts_with($path, $p.'/')) return true;
        return false;
    }

    public static function kept(Request $r): bool
    {
        return Str::is([...self::NOT_IN_APP, ...self::WEB_ONLY, ...(self::eva() ? [] : self::EVA)], (string) $r->route()?->getName()) || self::leftOut('/'.trim($r->decodedPath(), '/'));
    }

    /** Takes links and buttons to those pages off every other page. */
    public static function css(): string
    {
        return implode(',', array_map(fn ($p) => "a[href*=\"$p\"],form[action*=\"$p\"]", self::paths())).'{display:none!important}';
    }

    public static function on(int $shop): bool
    {
        return config('ra_mobile_staff.enabled') && EvaVoice::named((string) config('ra_mobile_staff.app_pages_shops'), $shop);
    }

    /** The approved everyday view, with the POS's own pages: owners and managers. */
    public static function for(User $u): bool
    {
        return self::on((int) $u->ra_shop_id) && in_array($u->ra_role, ['owner', 'manager'], true);
    }

    /** @return array{pages: bool, eva: bool, ai: bool} what the app adds for this person */
    public static function setup(User $u): array
    {
        $eva = self::eva() && self::for($u) && RaAgentChat::for($u);
        return ['pages' => self::for($u), 'eva' => $eva, 'ai' => $eva && RaAgentChat::view($u) === 'ai'];
    }

    public static function path(string $to): ?string
    {
        return strlen($to) <= 500 && preg_match('~^/(pos|account|help)(?:[/?#][^\s\\\\]*)?$~D', $to) && !str_contains($to, '//') && !str_starts_with($to, '/pos/app-open') ? $to : null;
    }

    public static function pass(User $u, object $phone, string $to): string
    {
        $pass = Str::random(64);
        Cache::put('ra-app-pass:'.hash('sha256', $pass), ['user' => (int) $u->id, 'phone' => (int) $phone->id, 'to' => $to], self::SECONDS);
        return $pass;
    }

    /** The page to open, or null when the pass is wrong, used or too old. */
    public static function redeem(Request $r): ?string
    {
        $pass = (string) $r->header(self::HEADER);
        if (!preg_match('/^[A-Za-z0-9]{64}$/D', $pass)) return null;
        $key = hash('sha256', $pass);
        if (!($p = Cache::get("ra-app-pass:$key")) || !Cache::add("ra-app-pass-used:$key", 1, self::SECONDS * 2)) return null;
        Cache::forget("ra-app-pass:$key");
        [$u, $phone] = self::phone($p['phone']);
        if (!$u || (int) $u->id !== $p['user'] || !self::for($u)) return null;
        $s = $r->session();
        // A page that is already open, such as a call with Eva, carries on: the same phone keeps its session.
        if ((int) $s->get(self::SESSION) !== (int) $phone->id || Auth::id() !== $u->id) {
            $s->invalidate();
            Auth::login($u);
            $s->put(self::SESSION, (int) $phone->id);
            // The phone signed in with a code. As on a remembered computer, the most sensitive pages still ask for a new one.
            if ($u->hasMfa()) $s->put(['ra_mfa_passed' => $u->id, RaSignInMemory::SESSION_TRUSTED => $u->id]);
            // Or with one of the three skips: the same sign-in, so its pages don't ask for another.
            else $s->put(RaMfaSkips::SESSION, RaMfaSkips::phoneSignIn((int) $phone->id));
        }
        if ($phone->active_branch_id) $s->put('ra_active_branch_id', (int) $phone->active_branch_id);
        return $p['to'];
    }

    /**
     * The authenticator was just set up, with the password, on a page inside the app. That changes the login, which would sign this phone
     * out before the recovery codes are shown. This phone stays signed in; the person's other phones are signed out as usual.
     */
    public static function keepPhone(Request $r, User $u): void
    {
        if ($id = (int) $r->session()->get(self::SESSION)) DB::table('ra_mobile_sessions')->where('id', $id)->where('user_id', $u->id)->whereNull('revoked_at')
            ->update(['credential_stamp' => RaMobileStaff::stamp($u), 'updated_at' => now()]);
    }

    /** @return array{0: ?User, 1: ?object} the person and the phone sign-in, while both are still good */
    public static function phone(int $id): array
    {
        $s = DB::table('ra_mobile_sessions')->where('id', $id)->first();
        $u = $s && !$s->revoked_at && now()->lessThan($s->expires_at) ? User::find($s->user_id) : null;
        $good = $u && app(RaMobileStaff::class)->eligible($u) && (int) $u->ra_shop_id === (int) $s->ra_shop_id && hash_equals($s->credential_stamp, RaMobileStaff::stamp($u));
        return $good ? [$u, $s] : [null, null];
    }

    /** Is this request from a page inside the phone app? */
    public static function inside(): bool
    {
        $r = request();
        return $r->hasSession() && $r->session()->has(self::SESSION);
    }

    /** From the app of a shop whose phones are look only. */
    public static function looking(object $u): bool
    {
        return self::inside() && RaMobileStaff::lookOnly((int) $u->ra_shop_id);
    }

    public static function lookOnlyMay(Request $r): bool
    {
        $route = (string) $r->route()?->getName();
        return $r->isMethodSafe() ? !Str::is(self::LOOK_ONLY_NOT, $route) : in_array($route, self::LOOK_ONLY_MAY, true);
    }

    /** Every page this person can open, for the app's own menu: the POS's list, with the name of each page's address. */
    public static function pages(User $u): array
    {
        self::$listing = true;
        try { $areas = RaSearchIndex::pages($u); } finally { self::$listing = false; }
        $out = [];
        foreach ($areas as $area => $list) foreach ($list as $p) {
            $path = '/'.ltrim((string) parse_url($p['url'], PHP_URL_PATH), '/');
            if (!self::path($path) || self::leftOut($path) || isset($out[$path])) continue;
            try { $id = app('router')->getRoutes()->match(Request::create($path))->getName(); } catch (\Throwable) { continue; }
            $out[$path] = ['id' => (string) $id, 'label' => $p['label'], 'area' => (string) $area, 'path' => $path, 'words' => mb_substr((string) $p['words'], 0, 160)];
        }
        return array_values($out);
    }
}
