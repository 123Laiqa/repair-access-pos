<?php

namespace App\Services\AgentChat;

use App\Models\User;
use App\Services\{RaMarketing, RaMenuPrefs, RaPosGuide, RaSearchIndex, RaSimplerOverview, RaStarterMenus, RaSupportAnswers, RaSupportChat};
use App\Services\AgentPro\{AgentPro, AgentProSettings, EvaVoice};
use App\Services\Marketing\Screens\{Screens, StaffReminders};
use App\Services\Staff\RaStaffRoles;
use App\Services\Videos\RaVideos;
use App\Support\{RaRetailFeatureMap, RaShopFeatures};
use Illuminate\Support\Facades\{Cache, DB, RateLimiter, Route, Schema};
use Illuminate\Validation\ValidationException;

/**
 * The new Repair Agent chat (owner approved the look, 25 Dec 2026): full size and in the corner of every page. It keeps the
 * support chat's own records, so the support team still reads it and can answer in Super Admin. Answers come from the POS
 * itself; no outside AI reads a message. Nothing changes from words alone: a person taps the button on the card.
 */
final class RaAgentChat
{
    /** Buttons to pages: group => routes in order, with the short name used on the button. */
    private const PAGES = [
        'Every day' => ['ra.checkout' => 'Checkout', 'ra.repairs' => 'Repairs', 'ra.fast_repair' => 'New repair', 'ra.customers' => 'Customers', 'ra.returns.index' => 'Returns'],
        'Stock' => ['ra.inventory' => 'Products', 'ra.stock-wizard' => 'Add stock', 'ra.stocktake.index' => 'Stocktake', 'ra.grid.repairs' => 'Repair prices', 'ra.po.index' => 'Purchase orders'],
        'Grow' => ['ra.marketing' => 'Marketing', 'ra.website.hub' => 'Website', 'ra.discounts' => 'Discounts', 'ra.gift-cards.index' => 'Gift cards', 'ra.reports' => 'Reports'],
        'Set up' => ['ra.features.shop' => 'Plugins', 'ra.staff' => 'Staff', 'ra.branches' => 'Branches', 'ra.hardware' => 'Hardware', 'ra.terminals' => 'Card terminals'],
    ];

    public static function on(int $shop): bool
    {
        $s = trim((string) config('ra_agent_chat.shops'));
        return $shop > 0 && ($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true)) && RaSupportChat::enabled() && self::installed();
    }

    private static function installed(): bool
    {
        static $yes = false; // only a yes is remembered
        return $yes = $yes || (Schema::hasTable('ra_agent_people_use') && Schema::hasColumn('ra_support_chat_messages', 'data'));
    }

    public static function for(?User $u): bool
    {
        return !\App\Services\RaAppWeb::noEva() && RaAgentShares::allowed($u) && self::on((int) $u->ra_shop_id);
    }

    /** The page this person can open, decided the way the POS itself decides it. */
    public static function opens(User $u, string $route): bool
    {
        if (!Route::has($route)) return false;
        $path = route($route, [], false);
        $feature = RaRetailFeatureMap::key($path);
        return ($feature === null || RaShopFeatures::allows((int) $u->ra_shop_id, $feature)) && !RaStaffRoles::blocks($u, ltrim($path, '/'));
    }

    // ---- AI view or Classic view ----

    public static function view(User $u): string
    {
        return DB::table('ra_agent_people')->where('user_id', $u->id)->value('view') === 'ai' ? 'ai' : 'classic';
    }

    public static function setView(User $u, string $view): void
    {
        DB::table('ra_agent_people')->updateOrInsert(['user_id' => $u->id], ['ra_shop_id' => $u->ra_shop_id, 'view' => $view, 'updated_at' => now()]);
    }

    /** Once after signing in, someone who works in AI view starts there. After that the menu goes where it says. */
    public static function startsHere(User $u): bool
    {
        if (!self::for($u) || session('ra_agent_started') === $u->id) return false;
        self::started($u);
        return self::view($u) === 'ai';
    }

    public static function started(User $u): void
    {
        session(['ra_agent_started' => $u->id]);
    }

    // ---- Chats: only ever this person's own ----

    public static function chats(User $u): array
    {
        $at = fn (?string $t) => $t ? \Illuminate\Support\Carbon::parse($t)->toIso8601ZuluString() : null;
        $rows = DB::table('ra_support_chat_threads')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->orderByDesc(DB::raw('COALESCE(last_message_at, created_at)'))->orderByDesc('id')->limit(30)->get();
        $first = DB::table('ra_support_chat_messages')->whereIn('id', DB::table('ra_support_chat_messages')->whereIn('thread_id', $rows->whereNull('title')->pluck('id'))
            ->where('sender', 'shop')->groupBy('thread_id')->selectRaw('min(id)'))->pluck('body', 'thread_id');
        return $rows->map(fn ($t) => ['id' => (int) $t->id, 'title' => $t->title ?? self::title($first[$t->id] ?? 'Support chat'), 'unread' => (int) $t->shop_unread, 'closed' => $t->status !== 'open', 'at' => $at($t->last_message_at ?? $t->created_at)])->all();
    }

    /** The shop's website chats this person may answer, newest first, shown beside their own chats. Seeing the list counts as being online for customers. */
    public static function web(User $u): array
    {
        if (!\App\Services\RaLiveChat::enabled() || !\App\Services\RaLiveChat::staff($u) || !\App\Services\RaLiveChat::branchIds($u)) return [];
        if (!\App\Services\RaLiveChat::settings((int) $u->ra_shop_id)->enabled && !DB::table('ra_live_chat_threads')->where('ra_shop_id', $u->ra_shop_id)->where('status', 'open')->exists()) return [];
        \App\Services\RaLiveChat::touchPresence($u);
        return app(\App\Services\RaLiveChat::class)->inbox($u)->take(15)->map(fn ($t) => ['title' => $t->visitor_name, 'url' => route('ra.live_chat.show', $t->id, false),
            'new' => $t->staff_unread > 0 || $t->waiting, 'eva' => (bool) $t->eva_draft, 'at' => $t->last_message_at ? \Illuminate\Support\Carbon::parse($t->last_message_at)->toIso8601ZuluString() : null])->values()->all();
    }

    private static function title(string $body): string
    {
        return mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $body)), 0, 40, '…');
    }

    public static function chat(User $u, int $id): object
    {
        $t = DB::table('ra_support_chat_threads')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->first();
        abort_unless($t, 404);
        return $t;
    }

    public static function messages(User $u, object $t, int $after = 0): array
    {
        $rows = DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->where('id', '>', $after)->orderByDesc('id')->limit(200)->get()->reverse();
        return $rows->map(fn ($m) => self::present($u, $m))->values()->all();
    }

    private static function present(User $u, object $m): array
    {
        $d = $m->data ? json_decode($m->data, true) : null;
        if ($d) $d = match ($d['type']) {
            'action' => ($card = app(AgentPro::class)->ownCard($u, $d['id'])) ? ['type' => 'action', 'card' => $card, 'plugins' => route('ra.features.shop', [], false), 'page' => self::pageOf($u, (string) ($card['name'] ?? ''))] : null,
            'facebook' => self::facebook($u),
            'job' => RaAgentJobs::card($u, (int) $d['id']),
            'upload' => RaAgentFiles::card($u, $m, $d),
            'plans' => RaAgentTrial::shown($u)['offer'] ?? null, // today's plans and prices; gone once the shop has a plan
            'stock' => $d + ['ready' => empty($d['loaded']) && Cache::has("agent-stock:{$m->id}")],
            default => $d,
        };
        return ['id' => (int) $m->id, 'from' => match ($m->sender) { 'shop' => 'me', 'support' => 'team', default => 'agent' }, 'text' => $m->body, 'data' => $d, 'at' => \Illuminate\Support\Carbon::parse($m->created_at)->toIso8601ZuluString()];
    }

    /** @return array{0: object, 1: bool} the chat, and whether this message is new. The same token never posts twice. */
    public static function say(User $u, ?int $chat, string $body, string $token, ?array $data = null, ?string $title = null): array
    {
        $body = RaSupportChat::clean($body);
        $key = 'support-chat:'.$u->id;
        if (RateLimiter::tooManyAttempts($key, (int) config('ra_support_chat.messages_per_minute', 12))) throw ValidationException::withMessages(['body' => 'Too many messages. Please wait a moment.']);
        RateLimiter::hit($key, 60);
        return DB::transaction(function () use ($u, $chat, $body, $token, $data, $title) {
            DB::table('users')->where('id', $u->id)->lockForUpdate()->value('id');
            $sent = DB::table('ra_support_chat_messages')->where('user_id', $u->id)->where('sender', 'shop')->where('client_token', $token)->value('thread_id');
            if ($sent) return [self::chat($u, (int) $sent), false];
            $t = $chat ? self::chat($u, $chat) : null;
            if (!$t || $t->status !== 'open') {
                $id = DB::table('ra_support_chat_threads')->insertGetId(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'status' => 'open', 'title' => $title ?? self::title($body), 'created_at' => now(), 'updated_at' => now()]);
                $t = self::chat($u, $id);
            }
            DB::table('ra_support_chat_messages')->insert(['thread_id' => $t->id, 'sender' => 'shop', 'user_id' => $u->id, 'body' => $body, 'client_token' => $token, 'data' => $data ? json_encode($data) : null, 'created_at' => now()]);
            DB::table('ra_support_chat_threads')->where('id', $t->id)->update(['support_unread' => DB::raw('support_unread + 1'), 'last_message_at' => now(), 'updated_at' => now()]);
            return [$t, true];
        });
    }

    public static function answer(object $t, string $body, ?array $data = null): int
    {
        return DB::table('ra_support_chat_messages')->insertGetId(['thread_id' => $t->id, 'sender' => 'system', 'body' => $body, 'data' => $data ? json_encode($data) : null, 'created_at' => now()]);
    }

    /** Takes one message from this person's share. False when none are left: the support team still gets the message. */
    public static function spend(User $u, object $t): bool
    {
        $shop = (int) $u->ra_shop_id;
        $ok = DB::transaction(function () use ($u, $shop) {
            DB::table('ra_agent_pro_use')->insertOrIgnore(['ra_shop_id' => $shop, 'day' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->lockForUpdate();
            $row->first();
            if (RaAgentShares::left($u, 'messages') < 1) return false;
            $row->increment('messages', 1, ['updated_at' => now()]);
            RaAgentShares::count($shop, (int) $u->id, 'messages', 1);
            return true;
        });
        if (!$ok) self::answer($t, RaAgentShares::limit($u, 'messages') ? 'Your Repair Agent messages for today are used up. They come back tomorrow. Our support team will still read this and reply here.'
            : 'Repair Agent answers are not switched on for you. Ask the shop owner. Our support team will still read this and reply here.');
        return $ok;
    }

    public const REPORT = 'Report about Eva:';

    /** Sends a message and its answer. @return array{0: object, 1: ?string, 2?: ?array} the chat, an address to go to, and what the browser does next in a typed job */
    public static function send(User $u, ?int $chat, string $body, string $token, array $screen = []): array
    {
        [$t, $new] = self::say($u, $chat, $body, $token);
        if (!$new || !self::spend($u, $t)) return [$t, null];
        if (empty($screen['call']) && in_array(mb_strtolower(trim($body)), ['eva browser', 'browser assist'], true)
            && \App\Services\BrowserAssist\EvaBrowser::available($u)) {
            self::answer($t, 'Choose the approved page and action. Nothing is shared until you confirm.');
            return [$t, route('ra.browser_assist', [], false)];
        }
        // Where it is on, Google's AI reads the message. Not during a call, and not once a person from support has joined.
        if (empty($screen['call']) && RaAgentTyped::on($u) && !DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->where('sender', 'support')->exists()) return [$t, ...RaAgentTyped::send($u, $t, $body, $screen)];
        [$text, $data, $go] = self::reply($u, $body) + [2 => null];
        if ($text === null) {
            // Once a person from support has joined, they carry on without interruptions.
            $q = DB::table('ra_support_chat_messages')->where('thread_id', $t->id);
            if (!(clone $q)->where('sender', 'support')->exists()) self::answer($t, RaSupportAnswers::reply($u, $body, (clone $q)->where('sender', 'system')->where('body', 'like', '%support team%')->exists()));
        } else self::answer($t, $text, $data);
        return [$t, $go];
    }

    // ---- What it can do ----

    /** @return array{0: ?string, 1: ?array, 2?: ?string} text (null: look for a page or guide instead), card, address to go to */
    public static function reply(User $u, string $body): array
    {
        $low = ' '.trim(preg_replace('/[^\p{L}\p{N}%£]+/u', ' ', mb_strtolower($body))).' ';
        $how = (bool) preg_match('/ (how|where|why|what|can i|price|cost) /', $low);
        // The report button below the chat. App stores ask for one wherever people talk to an AI.
        if (str_starts_with(trim($body), self::REPORT)) return ['Thank you. Our support team can see your report in this chat and will answer here.', null];
        if ($say = \App\Services\AgentPro\EvaCost::reply($u, $low)) return [$say, null];
        if (preg_match('/ (classic|normal|old) view /', $low) && !$how) { self::setView($u, 'classic'); return ['Opening Classic view. You can come back with the switch at the top of any page.', null, route('ra.pos', [], false)]; }
        if (preg_match('/ ai view /', $low) && !$how) { self::setView($u, 'ai'); return ['You are in AI view. I will open here next time you sign in.', null, route('ra.agent', [], false)]; }
        if (preg_match('/ (all|every|show me|list|find any) (the |my |your |of the )*(pages?|buttons|menu) /', $low)) return ['Tap a page to open it.', self::pages($u)];
        // "Book iPhone 17 screen for a walk-in": opens Book Repair filled in. The person saves it.
        if ($book = RaAgentBooking::ask($u, $body)) return $book;
        // "Take me to ...": by the page's own name, before anything that only looks for a word in the message.
        if ($to = RaPosGuide::open($u, $body)) return [$to[0], null, $to[1]];
        if (preg_match('/ (my|our|the) usage | usage today | how (much|many) .*(have|did|has) (i|we|eva) used? | (minutes|messages) (are |do we have |do i have |have i got )?left /', $low)) return ['Here is what has been used.', ['type' => 'usage']];
        if ($u->ra_role === 'owner' && !$how && Screens::on((int) $u->ra_shop_id) && preg_match('/ stop remind(ing|ers?) | (don t|do not|never) remind (me|us)? /', $low)) {
            if (StaffReminders::rules((int) $u->ra_shop_id)->is_on) return ['Staff reminders are on. You can switch them off on this page.', null, route('ra.marketing.reminders', [], false)];
            DB::table('ra_marketing_rules')->where('ra_shop_id', $u->ra_shop_id)->update(['suggest' => false, 'updated_at' => now()]);
            return ["OK, I've stopped. Staff reminders stay off, and I won't suggest it again. To get them back, open Eva's reminders in Marketing.", null];
        }
        if (preg_match('/ banners? /', $low) && !$how) return self::banner($u, $body);
        if (preg_match('/ (make|create|film|record|need|want) .*videos? |^ videos? $/', $low) && !$how) return self::video($u);
        if (preg_match('/ (connect|link|join|add) .*(facebook|fb) | facebook page $/', $low)) return $u->ra_role === 'owner'
            ? [($f = self::facebook($u))['connected'] ? 'Your Facebook page is connected.' : ($f['connect'] ? 'Press Connect. Facebook opens, and you sign in there yourself.' : 'I can\'t connect Facebook yet.'), ['type' => 'facebook']]
            : ['Only the shop owner can connect Facebook.', null];
        if (RaAgentFiles::on((int) $u->ra_shop_id) && !$how && preg_match('/ (load|upload|import|update) .*(stock|inventory|file|spreadsheet|excel|price list|everything)| (stock|upload|excel|repair) (file|template|sheet) | template /', $low)) return RaAgentFiles::kinds($u)
            ? ['Add any Excel or CSV file with Add file. I turn it into our template and show you what would change first. Or fill in the template yourself: it takes everything in one file.', RaAgentFiles::template($u)]
            : [RaAgentFiles::NOT_YOU, null];
        if (preg_match('/ (load|upload|import|update) .*(stock|inventory)| stock (file|template|sheet) /', $low)) return RaAgentStock::allowed($u)
            ? ['Add your stock file with Add file and I will check it before anything changes. Fill in this one if you need the template.', RaAgentStock::template()]
            : [RaAgentStock::NOT_YOU, null];
        if (AgentProSettings::ready()) {
            if ($u->ra_role === 'owner' && ($r = app(AgentPro::class)->quick($u, $body))) return [$r[0], $r[1] ? ['type' => 'action', 'id' => $r[1]] : null];
            if ($u->ra_role !== 'owner' && !$how && preg_match('/ (turn|switch) (.* )?(on|off) | (enable|disable) /', $low)) return ['Only the shop owner can switch features on or off.', null];
        }
        return [null, null];
    }

    /** The page with the same name as a feature, once this person can open it. */
    public static function pageOf(User $u, string $feature): ?string
    {
        foreach (self::PAGES as $list) foreach ($list as $route => $label) if (strcasecmp($label, $feature) === 0 && self::opens($u, $route)) return route($route, [], false);
        return null;
    }

    public static function pages(User $u): array
    {
        $has = collect(RaSearchIndex::pages($u)->flatten(1))->pluck('url')->merge(array_map(fn ($p) => route($p[0], [], false), RaSupportAnswers::pages($u)))->map(fn ($x) => rtrim((string) parse_url($x, PHP_URL_PATH), '/'))->flip();
        $groups = [];
        foreach (self::PAGES as $name => $list) {
            $in = [];
            foreach ($list as $route => $label) if (Route::has($route) && $has->has(route($route, [], false)) && self::opens($u, $route)) $in[] = ['label' => $label, 'url' => route($route, [], false)];
            if ($in) $groups[] = ['name' => $name, 'pages' => $in];
        }
        return ['type' => 'pages', 'groups' => $groups];
    }

    /** "Make a banner. 20% off screen repairs this weekend": the words are sorted here, and the browser draws it. Nothing is charged. */
    private static function banner(User $u, string $body): array
    {
        $words = trim(preg_replace('/^.*?\bbanners?\b\s*(?:for|saying|that says|with|about|to say)?\s*[.:,\-]*\s*/isu', '', $body), " \t\n.\"");
        if (mb_strlen($words) < 3) return ['What should it say? For example: Make a banner. 20% off screen repairs this weekend. You can add a photo too.', null];
        $tag = '';
        if (preg_match('/[\s,.]*\b((?:only )?(?:this|next) (?:weekend|week|month)|today|tomorrow|until [\w ]{3,20}|black friday|(?:mon|tues|wednes|thurs|fri|satur|sun)day)( only)?\s*[.!]*$/iu', $words, $m)) {
            $tag = ucfirst(mb_strtolower(preg_replace('/^only /i', '', $m[1]))).(preg_match('/^until|friday$/i', $m[1]) ? '' : ' only');
            $words = trim(mb_substr($words, 0, -mb_strlen($m[0])), ' ,.');
        }
        if (preg_match('/^(£?\d+(?:\.\d\d)?%?(?: off)?|half price|free|save £?\d+%?)\s+(.*)$/iu', $words, $m)) [$big, $line] = [$m[1], $m[2]];
        else [$big, $line] = mb_strlen($words) > 24 && preg_match('/^(.{4,24}?)[.!,:]\s*(.+)$/su', $words, $m) ? [$m[1], $m[2]] : [$words, ''];
        $shop = DB::table('ra_shops')->where('id', $u->ra_shop_id)->value('name');
        return ['Here is your banner.', ['type' => 'banner', 'big' => ucfirst(mb_strimwidth($big, 0, 40, '…')), 'line' => mb_strimwidth($line, 0, 60, '…'), 'tag' => $tag, 'shop' => $shop]];
    }

    private static function video(User $u): array
    {
        if (!self::makesVideos($u)) return [RaVideos::on((int) $u->ra_shop_id) ? 'Only the shop owner or a manager can make videos.' : 'The video maker is not switched on for your shop yet.', null];
        $t = RaVideos::templates()->reject(fn ($x) => $x['soon'])->take(3)->map(fn ($x) => ['key' => $x['key'], 'name' => $x['name'], 'image' => $x['image']])->values()->all();
        return ['Pick a template. You film '.(int) config('ra_videos.clip_seconds').' seconds and I do the editing.', ['type' => 'video', 'templates' => $t, 'url' => route('ra.videos', [], false)]];
    }

    private static function makesVideos(User $u): bool
    {
        return RaVideos::on((int) $u->ra_shop_id) && in_array($u->ra_role, ['owner', 'manager'], true) && self::opens($u, 'ra.videos');
    }

    /** Connect shows only when our own Facebook app is set up for real; a pretend connection would mislead the owner. */
    private static function facebook(User $u): array
    {
        $c = RaMarketing::enabled() ? RaMarketing::connections((int) $u->ra_shop_id)->get('facebook') : null;
        $ready = RaMarketing::socialOn() && config('ra_marketing.social.meta_provider') === 'meta' && config('ra_marketing.social.meta_app_id') && self::opens($u, 'ra.marketing');
        return ['type' => 'facebook', 'connected' => $c && $c->status === 'active' && $c->provider !== 'fake' ? (string) $c->account_name : null, 'connect' => $ready ? route('ra.marketing.connect', 'facebook', false) : null,
            'page' => RaMarketing::enabled() && self::opens($u, 'ra.marketing') ? route('ra.marketing', ['accounts' => 1], false) : null];
    }

    /** The first buttons under "What do you need done?": [label, icon, what it types or the address it opens]. */
    public static function starters(User $u): array
    {
        $boss = in_array($u->ra_role, ['owner', 'manager'], true);
        $sells = $boss || $u->ra_role === 'cashier';
        return array_values(array_filter([
            $sells && self::opens($u, 'ra.fast_repair') ? ['Book a repair', 'phone', 'ra.fast_repair'] : null,
            !$sells && self::opens($u, 'ra.repairs') ? ['Find a repair', 'phone', 'ra.repairs'] : null,
            $sells && self::opens($u, 'ra.checkout') ? ['Take a payment', 'till', 'ra.checkout'] : null,
            RaAgentStock::allowed($u) ? ['Load my stock', 'box', 'say'] : null,
            self::opens($u, 'ra.customers') ? ['Find a customer', 'person', 'ra.customers'] : null,
            $boss ? ['Make a banner', 'image', 'say'] : null, self::makesVideos($u) ? ['Make a video', 'video', 'say'] : null,
            $u->ra_role === 'owner' ? ['Connect Facebook', 'link', 'say'] : null, $u->ra_role === 'owner' ? ['Who can use what', 'gear', 'ra.agent.usage'] : null]));
    }

    private const ICONS = ['checkout' => 'till', 'repairs' => 'phone', 'stock' => 'box', 'customers' => 'person', 'marketing' => 'horn', 'trade' => 'swap', 'website' => 'globe', 'mailbox' => 'mail'];

    /** The page buttons on the left: this shop's own menu for this person. Five are shown; the rest are under All pages. @return array{0: list<array>, 1: list<array>} */
    public static function menu(User $u): array
    {
        $all = [];
        foreach (RaMenuPrefs::apply($u, RaStarterMenus::topItems($u)) as $i) {
            $q = parse_url($i['href'], PHP_URL_QUERY);
            $all[$i['key']] = ['label' => $i['label'], 'url' => parse_url($i['href'], PHP_URL_PATH).($q ? "?$q" : ''), 'icon' => self::ICONS[$i['key']] ?? 'page'];
        }
        if (!isset($all['customers']) && self::opens($u, 'ra.customers')) $all['customers'] = ['label' => 'Customers', 'url' => route('ra.customers', [], false), 'icon' => 'person'];
        $first = array_values(array_intersect(['checkout', 'repairs', 'trade', 'stock', 'customers', 'marketing'], array_keys($all)));
        $first = array_slice([...$first, ...array_diff(array_keys($all), $first, ['overview', 'settings', 'features'])], 0, 5);
        return [array_map(fn ($k) => $all[$k], $first), array_values(array_diff_key($all, array_flip($first)))];
    }

    /** Today's three numbers, for the people whose Overview shows them. Each opens the page it counts. */
    public static function figures(User $u): array
    {
        $out = [];
        $shop = (int) $u->ra_shop_id;
        if (in_array($u->ra_role, ['owner', 'manager', 'cashier'], true) && self::opens($u, 'ra.checkout')) $out[] = ['label' => 'Sales today', 'value' => '£'.number_format(DB::table('ra_sales')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', \App\Support\RaActiveBranch::allowed($u)->pluck('id'))->where('status', 'completed')->whereDate('created_at', today())->sum('total_pence') / 100, 2), 'url' => route('ra.pos', [], false)];
        foreach (self::opens($u, 'ra.repairs') ? RaSimplerOverview::counts($u) : [] as $c) if ($k = ['Due today or late' => 'Repairs due', 'Ready to collect' => 'Ready to collect'][$c['label']] ?? null) $out[$k === 'Repairs due' ? 1 : 2] = ['label' => $k, 'value' => (string) $c['n'], 'url' => parse_url($c['url'], PHP_URL_PATH).'?'.parse_url($c['url'], PHP_URL_QUERY)];
        ksort($out);
        return array_values($out);
    }

    /** The "Find a page" box in AI view is on for this shop. */
    public static function finds(int $shop): bool
    {
        $s = trim((string) config('ra_agent_chat.find_shops', '0'));
        return $shop > 0 && ($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true));
    }

    /** Everything the page and the corner window need to start. */
    public static function boot(User $u, bool $full = true): array
    {
        return ['csrf' => csrf_token(), 'url' => route('ra.agent', [], false), 'home' => route('ra.pos', [], false), 'find' => route('ra.find_pages', [], false),
            'eva' => ['start' => route('ra.eva.start', [], false), 'end' => route('ra.eva.end', [], false), 'press' => (int) config('ra_agent_pro.ptt_press_seconds')],
            'left' => RaAgentShares::buttons($u), 'use' => RaAgentShares::use($u), 'typed' => RaAgentTyped::on($u), 'trial' => RaAgentTrial::shown($u), 'pages' => route('ra.agent.pages', [], false), 'menu' => self::menu($u)[1], 'figures' => $full ? self::figures($u) : [], 'starters' => array_map(fn ($s) => [$s[0], $s[1], $s[2] === 'say' ? null : route($s[2], [], false)], self::starters($u)), 'name' => RaSupportChat::agentName(), 'web' => self::web($u)];
    }
}
