<?php

namespace App\Services\AgentPro;

use App\Services\RaBankTransfer;
use App\Services\AgentChat\{RaAgentChat, RaAgentShares, RaAgentTables, RaAgentTrial};
use App\Services\RaPlatformAccounts;
use App\Services\RaSearchIndex;
use App\Services\RaSupportAnswers;
use App\Services\RepairPrices\RaRepairPriceSheet;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Talk to Eva: a voice test for named test shops only (owner, 24 Dec 2026). The browser talks straight to Google with a
 * one-use pass that runs out by itself; the key never leaves the server. Eva only talks: no shop data is sent, and she
 * has no way to look anything up or change anything. What she knows is resources/eva/training.md, sent with every call
 * together with the pages this person can open today. She can put a button to one of those pages on the screen.
 */
final class EvaVoice
{
    /** Google's voice service allows only paid use for apps offered to people in the UK, so this stays a test until that is set up. */
    public static function on(int $shop): bool
    {
        return $shop > 0 && AgentProSettings::ready() && RaPlatformAccounts::available() && self::named((string) config('ra_agent_pro.voice_shops'), $shop);
    }

    /** Is this shop in a setting like "3,24"? "all" means every shop. */
    public static function named(string $shops, int $shop): bool
    {
        return trim($shops) === 'all' || in_array($shop, array_map('intval', array_filter(explode(',', $shops))), true);
    }

    /** Are we still testing? Then the daily limit below replaces the plan's minutes, except in a shop that paid for its plan. */
    public static function testing(int $shop): bool
    {
        if (!config('ra_agent_pro.voice_testing')) return false;
        if (!RaBankTransfer::paidPlan($shop) || !AgentProSettings::ready() || !$tier = AgentProSettings::tier($shop)) return true;
        // A small plan's minutes for a day can be fewer than the test minutes: nobody gets less by paying.
        return floor($tier['voice'] * (int) AgentProSettings::all()['voice_day_percent'] / 100) <= self::dayMinutes($shop, 'live');
    }

    /** Minutes a day, for each way of talking: every shop while we test, and later a shop whose plan does not say. */
    public static function dayMinutes(int $shop, string $mode): int
    {
        if (($own = RaAgentTrial::ownDay($shop)) !== null) return $own;
        if (preg_match('/(?:^|,)\s*'.$shop.'\s*:\s*(\d{1,4})\s*(?:,|$)/', (string) config('ra_agent_pro.voice_shop_minutes'), $own)) return (int) $own[1];
        if (!self::named((string) config('ra_agent_pro.voice_long_shops'), $shop)) return (int) config('ra_agent_pro.voice_test_minutes');
        return (int) config($mode === 'live' ? 'ra_agent_pro.voice_day_minutes' : 'ra_agent_pro.ptt_day_minutes');
    }

    /** Was this shop given its own minutes, or the longer ones? */
    public static function ownMinutes(int $shop): bool
    {
        return preg_match('/(?:^|,)\s*'.$shop.'\s*:/', (string) config('ra_agent_pro.voice_shop_minutes')) === 1 || self::named((string) config('ra_agent_pro.voice_long_shops'), $shop);
    }

    /** The chat window offers Eva only to someone who could use her: the shop's owner, where she is on and connected. */
    public static function inChat(?object $u): bool
    {
        return $u && $u->ra_role === 'owner' && $u->ra_status === 'active' && self::on((int) $u->ra_shop_id) && self::hasKey();
    }

    /** Seconds this person has left. In the new chat the owner decides what each employee gets; before that, only owners talk. */
    public static function personLeft(object $u, string $mode = 'live'): int
    {
        return RaAgentChat::on((int) $u->ra_shop_id) ? RaAgentShares::left($u, $mode) : self::secondsLeft((int) $u->ra_shop_id, $mode);
    }

    public static function hasKey(): bool
    {
        return (string) RaPlatformAccounts::get('gemini', 'api_key') !== '';
    }

    /** Way of talking => where its seconds are counted. */
    public const MODES = ['live' => 'voice_seconds', 'ptt' => 'ptt_seconds'];

    /** The shop's plan decides, once testing is over. A test shop with no plan, or a plan without push to talk yet, has its own small daily limit. */
    public static function secondsLeft(int $shop, string $mode = 'live'): int
    {
        if (($trial = RaAgentTrial::seconds($shop)) !== null) return $trial;
        $tier = self::testing($shop) ? null : AgentProSettings::tier($shop);
        if ($tier && ($mode === 'live' || $tier['ptt'] > 0)) return app(AgentPro::class)->allowance($shop, $tier)[$mode === 'live' ? 'voice_seconds_left' : 'ptt_seconds_left'];
        return max(0, self::dayMinutes($shop, $mode) * 60
            - (int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->value(self::MODES[$mode]));
    }

    /** Used and allowed minutes for each way of talking, for the shop's page and Super Admin. */
    public static function limits(int $shop): array
    {
        $tier = self::testing($shop) ? null : AgentProSettings::tier($shop);
        $day = DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->first();
        $out = [];
        if (($trial = RaAgentTrial::seconds($shop)) !== null) {
            $most = (int) config('ra_agent_typed.trial_eva_minutes');
            return array_fill_keys(array_keys(self::MODES), ['used' => max(0, $most - (int) floor($trial / 60)), 'limit' => $most, 'month' => null, 'off' => $trial + EvaTopups::left($shop) < 20, 'back' => 'you upgrade']);
        }
        foreach (self::MODES as $mode => $col) {
            $plan = $tier ? (int) $tier[$mode === 'live' ? 'voice' : 'ptt'] : 0;
            $own = $tier && ($mode === 'live' || $plan > 0);
            $a = $own ? app(AgentPro::class)->allowance($shop, $tier) : [];
            $most = $own ? (int) floor($plan * (int) AgentProSettings::all()['voice_day_percent'] / 100) : self::dayMinutes($shop, $mode);
            $month = $own ? ['used' => $a[$mode === 'live' ? 'voice_used' : 'ptt_used'], 'limit' => $plan] : null;
            $out[$mode] = ['used' => (int) ceil((int) ($day->$col ?? 0) / 60), 'limit' => $most, 'month' => $month, 'off' => self::secondsLeft($shop, $mode) + EvaTopups::left($shop) < 20,
                'back' => $month && $month['used'] >= $plan ? 'next month' : (RaAgentTrial::ownOver($shop) ? 'you upgrade' : 'tomorrow')];
        }
        return $out;
    }

    /** @return array{call: string, url: string, model: string, seconds: int, open: int} */
    public static function start(object $u, string $mode = 'live'): array
    {
        $shop = (int) $u->ra_shop_id;
        abort_unless(self::hasKey(), 409, 'Eva is not connected yet. Save the Google Gemini key in Super Admin first.');
        // The most it could use is counted first and the unused part given back at the end, so a closed tab can't talk for free.
        $most = (int) config($mode === 'live' ? 'ra_agent_pro.voice_call_seconds' : 'ra_agent_pro.ptt_talk_seconds');
        $call = (string) Str::uuid();
        [$seconds, $extra] = DB::transaction(function () use ($u, $shop, $mode, $most, $call) {
            DB::table('ra_agent_pro_use')->insertOrIgnore(['ra_shop_id' => $shop, 'day' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->lockForUpdate();
            $row->first();
            $n = min($most, self::personLeft($u, $mode));
            $extra = min($most - $n, EvaTopups::forPerson($u)); // topped-up time comes after the usual minutes
            abort_if($n + $extra < 20 && (RaAgentTrial::seconds($shop) !== null || RaAgentTrial::ownOver($shop)), 429, 'Your trial minutes with Eva are used up. You can upgrade at any time.');
            abort_if($n + $extra < 20, 429, $mode === 'live' ? 'Your live call minutes are used up for now.' : 'Your push to talk minutes are used up for now.');
            $row->increment(self::MODES[$mode], $n, ['updated_at' => now()]);
            if (RaAgentChat::on($shop)) RaAgentShares::count($shop, (int) $u->id, self::MODES[$mode], $n);
            if ($extra) EvaTopups::hold($shop, $call, $extra);
            return [$n + $extra, $extra];
        });
        // A live call is timed by the clock. Push to talk stays connected between presses, so its connection may outlast its talking time.
        $open = $mode === 'live' ? $seconds : $most;
        Cache::put("eva:$call", ['extra' => $extra, 'user' => (int) $u->id, 'shop' => $shop, 'day' => now()->toDateString(), 'mode' => $mode, 'seconds' => $seconds, 'at' => now()->timestamp, 'person' => RaAgentChat::on($shop)], $open + 120);
        $model = (string) config('ra_agent_pro.voice_model');
        [$status, $pass] = self::pass(EvaExpressions::add(EvaCost::add(self::setup($u, $model, $mode), $u), $shop), $open);
        if ($pass === '') {
            self::finish($u, $call, null, false);
            self::noPass($status);
        }
        RaAgentTrial::called($shop);
        return ['keep' => EvaChats::open($u, $call, $open), 'pages' => self::pages($u), 'hands' => EvaHands::on($u) ? EvaHands::browser($u) : null, 'call' => $call, 'model' => "models/$model", 'seconds' => $seconds, 'open' => $open, 'hello' => EvaHands::on($u) && EvaReminders::on($u) ? EvaReminders::hello($u) : null,
            'url' => self::URL.rawurlencode($pass)];
    }

    private const URL = 'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained?access_token=';

    /** For her test: a one-use address with the same instructions as a call from this person. Counts no minutes and keeps no chat. @return array{0: string, 1: string} */
    public static function practice(object $u): array
    {
        $model = (string) config('ra_agent_pro.voice_model');
        [, $pass] = self::pass(self::setup($u, $model, 'live'), 60);
        if ($pass === '') throw new \RuntimeException('Google gave no pass for the call.');
        return [self::URL.rawurlencode($pass), $model];
    }

    /** @return array{0: int, 1: string} Google's answer number and the one-use pass, blank if there is none */
    private static function pass(array $setup, int $open): array
    {
        try {
            $r = Http::withHeaders(['x-goog-api-key' => (string) RaPlatformAccounts::get('gemini', 'api_key')])->acceptJson()->connectTimeout(5)->timeout(15)
                ->post('https://generativelanguage.googleapis.com/v1beta/auth_tokens', ['uses' => 1,
                    'newSessionExpireTime' => now()->addMinute()->utc()->format('Y-m-d\TH:i:s\Z'), 'expireTime' => now()->addSeconds($open + 15)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'bidiGenerateContentSetup' => $setup]);
            return [$r->status(), $r->successful() ? (string) $r->json('name') : ''];
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return [0, ''];
        }
    }

    private static function noPass(int $status): never
    {
        // Only the answer number is kept: Google's message can repeat part of the request.
        \Log::warning('Eva voice: Google gave no pass', ['status' => $status]);
        abort(502, match (true) {
            in_array($status, [400, 401, 403], true) => 'Google did not accept the Gemini key. Check it in Super Admin.',
            $status === 429 => 'Google\'s free limit is used up for now. Try again later.',
            default => 'Google did not answer. Try again in a moment.',
        });
    }

    // ---- the owner's training calls, from the CRM ----

    private static function trainingKey(): string
    {
        return 'eva-training:'.now()->toDateString();
    }

    public static function trainingLeft(): int
    {
        return max(0, (int) config('ra_agent_pro.training_day_minutes') * 60 - (int) Cache::get(self::trainingKey()));
    }

    /** A call with the owner. Same voice and guide as in the shops, plus the lessons being tried and a way to save new ones. */
    public static function startTraining(string $mode): array
    {
        abort_unless(self::hasKey(), 409, 'Eva is not connected yet. Save the Google Gemini key in Super Admin first.');
        Cache::add(self::trainingKey(), 0, now()->addDays(2));
        $seconds = min((int) config('ra_agent_pro.voice_call_seconds'), self::trainingLeft());
        abort_if($seconds < 20, 429, 'Today\'s training minutes are used up. They start again tomorrow.');
        Cache::increment(self::trainingKey(), $seconds);
        $call = (string) Str::uuid();
        Cache::put("eva-train:$call", ['key' => self::trainingKey(), 'seconds' => $seconds, 'at' => now()->timestamp], $seconds + 120);
        $model = (string) config('ra_agent_pro.voice_model');
        [$status, $pass] = self::pass(EvaExpressions::add(self::trainingSetup($model, $mode)), $seconds);
        if ($pass === '') {
            self::finishTraining($call);
            self::noPass($status);
        }
        return ['pages' => (object) [], 'hands' => true, 'call' => $call, 'model' => "models/$model", 'seconds' => $seconds, 'open' => $seconds, 'url' => self::URL.rawurlencode($pass)];
    }

    /** Timed by the clock for both ways of talking, once per call. */
    public static function finishTraining(string $call): void
    {
        $c = Cache::pull("eva-train:$call");
        $back = $c ? $c['seconds'] - max(0, now()->timestamp - $c['at']) : 0;
        if ($back > 0) Cache::decrement($c['key'], min($back, (int) Cache::get($c['key'])));
    }

    private static function trainingSetup(string $model, string $mode): array
    {
        $training = trim((string) file_get_contents(resource_path('eva/training.md')));
        $training = implode("\n", array_filter(explode("\n", $training), fn ($l) => !preg_match('/^- (You only know what is in this guide|If someone wants to go to a page)/', $l)));
        return self::voice($model, $mode, "This is a training call with the owner of Repair Access, who is teaching you how to talk to phone repair shops. It is not a shop.\n"
            ."When they correct you, suggest something or tell you something to remember: say in one short sentence how you understood it, and call save_lesson with it. Say it is saved only after the tool says so. If you are not sure what they mean, ask first.\n"
            ."Write each lesson in clear English as an instruction to yourself that makes sense without this call, such as: When someone asks about buying a phone, ask for the model first. One idea in each lesson. Keep names, words and prices exactly as they said them. Don't save questions, small talk or practice.\n"
            ."Never save or repeat passwords, sign-in codes, keys, card numbers or a customer's details. Say they should not be shared.\n"
            ."A new lesson is on trial: you use it in training calls straight away, and shops hear it only after the owner presses Use in all shops on this page. Say so if asked. You can't press it, or change or delete lessons yourself.\n"
            ."They may also practise with you as if they were a shop. Then answer as you would in a shop. You can't put buttons on the screen or open POS pages in this call, so say which page you would open.\n\n$training".EvaLessons::guide(true),
            [['name' => 'save_lesson', 'behavior' => 'BLOCKING', 'description' => 'Saves one lesson from the owner in your training folder.',
                'parameters' => ['type' => 'OBJECT', 'properties' => ['lesson' => ['type' => 'STRING', 'description' => 'The lesson, as a clear instruction in English.']], 'required' => ['lesson']]]]);
    }

    /**
     * Gives back what was not used, once per call. A live call is timed here. Push to talk counts the talking the page
     * reports (yours and Eva's), but never less than a quarter of the time the line was open, whatever the page says.
     */
    public static function finish(object $u, string $call, ?int $talked = null, bool $spoke = true): void
    {
        $c = Cache::get("eva:$call");
        if (!$c || $c['user'] !== (int) $u->id || $c['shop'] !== (int) $u->ra_shop_id || !Cache::pull("eva:$call")) return;
        $open = max(0, now()->timestamp - $c['at']);
        $used = !$spoke ? 0 : ($c['mode'] === 'live' ? $open : ($talked === null ? $c['seconds'] : max($talked, (int) ceil($open / 4))));
        $back = $c['seconds'] - $used;
        $col = self::MODES[$c['mode']];
        // Topped-up time was used last, so it is given back first.
        EvaTopups::giveBack($call, $paid = max(0, min($back, $c['extra'] ?? 0)));
        $back -= $paid;
        if ($back > 0) DB::table('ra_agent_pro_use')->where('ra_shop_id', $c['shop'])->where('day', $c['day'])->where($col, '>=', $back)->decrement($col, $back);
        if ($back > 0 && !empty($c['person'])) RaAgentShares::count($c['shop'], (int) $u->id, $col, -$back, $c['day']);
    }

    /** Pages this person can open: name => address, and for repair prices the address a model name is added to. */
    public static function pages(object $u): array
    {
        $out = [];
        foreach (RaSearchIndex::pages($u)->flatten(1) as $p) $out[$p['label']] ??= ['url' => $p['url']];
        foreach (RaSupportAnswers::pages($u) as [$route, $label]) $out[$label] ??= ['url' => route($route, [], false)];
        foreach (\App\Services\RaPosGuide::pages($u) as $p) $out[$p['label']] ??= ['url' => $p['path']]; // connections too, such as Xero
        unset($out['Talk to Eva']);
        if (isset($out['Logins'])) $out['Logins']['find'] = $out['Logins']['url'].'?q=';
        if (in_array($u->ra_role, ['owner', 'manager'], true) && \App\Services\Prices\RaPriceGrades::on((int) $u->ra_shop_id)) {
            foreach (['repairs' => 'Repair prices', 'buy' => 'Buy prices', 'sell' => 'Sell prices'] as $tab => $name) $out[$name] = ['url' => $at = route('ra.prices', ['tab' => $tab], false), 'find' => $at.'?q='];
            unset($out['Prices']);
        } else {
            if (in_array($u->ra_role, ['owner', 'manager'], true) && RaRepairPriceSheet::on((int) $u->ra_shop_id)) $out['Repair prices'] = ['url' => route('ra.grid.repairs', [], false), 'find' => route('ra.grid.repairs', [], false).'?q='];
            if (in_array($u->ra_role, ['owner', 'manager'], true) && \App\Services\DevicePrices\RaDevicePriceSheet::on((int) $u->ra_shop_id)) $out['Buy and sell prices'] = ['url' => route('ra.grid.devices', [], false), 'find' => route('ra.grid.devices', [], false).'?q='];
        }
        // Only a shop that kept its old dashboard hears of it (owner, 26 Dec 2026: "that POS may have some appearance that other POSs doesn't").
        if (self::oldDashboard($u)) {
            foreach (\App\Services\Spt\RaSptDashboard::PAGES as $k => $p) {
                $at = $k === 'dashboard' ? route('ra.spt', [], false) : route('ra.spt.page', $k, false);
                $out[$k === 'dashboard' ? 'Old dashboard' : 'Old dashboard: '.$p['label']] = ['url' => $at] + (empty($p['search']) ? [] : ['find' => $at.'?q=']);
            }
        }
        $out = array_merge($out, EvaPhones::pages($u));
        $out = EvaPhones::named($u, $out);
        // Where she shows its sections as tables in the chat, she has no old dashboard page to open.
        if (self::tables($u)) $out = array_filter($out, fn ($p) => !str_starts_with($p['url'], '/pos/app-management/spt'));
        ksort($out);
        return $out;
    }

    private static function tables(object $u): bool
    {
        return $u instanceof \App\Models\User && RaAgentTables::on($u);
    }

    private static function oldDashboard(object $u): bool
    {
        return in_array($u->ra_role, ['owner', 'manager'], true) && \Illuminate\Support\Facades\Route::has('ra.spt') && \App\Services\Spt\RaSptDashboard::opens((int) $u->ra_shop_id);
    }

    /** May she search the web in this person's calls? Only in the chat that can show Google's links beside the answer. */
    public static function web(object $u): bool
    {
        return self::named((string) config('ra_eva_web.shops'), (int) $u->ra_shop_id) && EvaHands::on($u);
    }

    /** What is different in this shop's own POS: written by us, and then what the owner or manager asked her to remember. */
    private static function shopGuide(object $u): string
    {
        // Saved website sign-ins (owner, 26 Dec 2026): she finds one and reads it out, never the password.
        $logins = \App\Services\Logins\Logins::for($u) ? "\n\n# Saved logins\nThe Logins page keeps the person's website sign-ins. Asked for one, such as their Spotify account: open Logins, put its name in the Search box, then say the website and the username or email you are given. You never see a password. To see it, the person presses View password and uses their fingerprint, face or screen lock. If they start to say a password aloud, stop them kindly: they type it themselves." : '';
        $grow = (\App\Services\Grow\Grow::for('academy', $u) ? \App\Services\Grow\Academy::forEva($u) : '')
            .(\App\Services\Grow\Grow::for('tips', $u) ? "\n\n# Today's marketing tip\n".implode(': ', array_slice(\App\Services\Grow\Tips::daily(), 0, 2))."\nIf they ask for a marketing idea, give this one in your own words. For their Google profile this month, open Free Daily Marketing Tips and read what it shows." : '');
        return $logins.$grow.(EvaReminders::on($u) ? EvaReminders::note($u) : '').(self::oldDashboard($u) ? "\n\n".trim((string) file_get_contents(resource_path('eva/shops/old-dashboard.md'))) : '').EvaPhones::guide($u).(EvaShopNotes::on($u) ? EvaShopNotes::guide($u) : '').(self::web($u) ? "\n\n".trim((string) file_get_contents(resource_path('eva/web.md'))) : '').(\App\Services\MyEmail\MyEmail::forEva($u) ? "\n\n".trim((string) file_get_contents(resource_path('eva/emails.md'))) : '').(\App\Services\Marketing\Social\FacebookSell::forEva($u) ? "\n\n".trim((string) file_get_contents(resource_path('eva/facebook.md'))) : '');
    }

    public static function setup(object $u, string $model, string $mode): array
    {
        $pages = implode('; ', array_keys(self::pages($u)));
        $look = \App\Services\RaAppWeb::looking($u); // the phone app of a shop that is look only there
        $training = trim((string) file_get_contents(resource_path('eva/training.md')));
        if ($app = \App\Services\RaAppWeb::inside()) $training = implode("\n", array_filter(explode("\n", $training), fn ($l) => !str_contains($l, 'it is £20 a month')));
        if (self::tables($u) && EvaHands::on($u)) {
            // The guide for a voice that can't see the shop gives way to her tables; "the button on your screen" is what she has here too.
            $training = implode("\n", array_filter(explode("\n", $training), fn ($l) => !preg_match('/^- (You can\'t see the shop\'s sales|Asked what a repair costs|Asked what to pay for|"Which of my repairs costs|"What\'s my iPhone 14 screen price|If someone wants to go to a page)/', $l)));
            $own = $look ? '' : (EvaReminders::on($u) ? EvaReminders::note($u) : '').(EvaShopNotes::on($u) ? EvaShopNotes::guide($u) : '');
            $keep = $look ? [] : array_values(array_filter(EvaHands::tools(EvaReminders::on($u), EvaShopNotes::on($u)), fn ($f) => in_array($f['name'], ['reminders', 'shop_notes'], true)));
            return self::voice($model, $mode, "You show the shop's app and website records as tables in this chat, read prices out and change them with your tools. Never invent figures, prices or names.\nThe person you are talking to is the shop's {$u->ra_role}.\n\n"
                .RaAgentTables::guide()."\n\n".strtr(preg_replace('/ ?\(call show_page [^)]*\)| ?I\'ve put a button on your screen for [^."]*\./', '', $training) ?? '', ['show_page' => 'page_button']).\App\Services\RaPosGuide::spoken($u).$own.EvaLessons::guide()
                .($app ? "\n\n# In the phone app\nPlans, bills, subscriptions, paid services and website themes are not in the phone app. If asked about one, say only: That isn't in the app. Never give our prices and never say where to buy or pay." : '')."\n\n# Page list: only for page_button\n$pages.", [...RaAgentTables::tools(), ...$keep]);
        }
        if ($hands = EvaHands::on($u)) {
            // The guide was written for a voice that can only talk. Where she can work the POS, those lines give way to hands.md.
            $training = implode("\n", array_filter(explode("\n", $training), fn ($l) => !preg_match('/^- (If someone wants to go to a page|You can\'t see the shop\'s sales|Asked to switch something on|Asked what a repair costs|Asked what to pay for|"Which of my repairs costs|"What\'s my iPhone 14 screen price)/', $l)));
            $training = EvaHands::guide()."\n\n".strtr($training, ['show_page' => 'open_page', "I've put a button on your screen for" => "I've opened", "I've put a button on your screen that opens" => "I've opened", ', or customer details' => '']);
            if (!$look) $training = EvaPhones::settle($u, $training);
        }
        return self::voice($model, $mode, ($hands ? 'You work the POS for the person with your tools. You can see the prices your tools give you, but not the rest of the shop\'s records.' : "You cannot see the shop's records and you cannot change anything.")." Never invent figures, prices or page names.\n"
            ."The person you are talking to is the shop's {$u->ra_role}.\n\n$training".\App\Services\RaPosGuide::spoken($u).($hands ? self::shopGuide($u) : '').EvaLessons::guide().($look ? "\n\n".trim((string) file_get_contents(resource_path('eva/look-only.md'))) : '').($app ? "\n\n# In the phone app\nPlans, bills, subscriptions, paid services and website themes are not in the phone app. If asked about one, say only: That isn't in the app. Never give our prices and never say where to buy or pay." : '')."\n\n# Page list: every page this person can open today\n$pages.".($hands && !$look ? EvaPhones::last($u) : ''),
            $hands ? ($look ? EvaHands::tools() : EvaPhones::tools($u, EvaHands::tools(EvaReminders::on($u), EvaShopNotes::on($u), \App\Services\MyEmail\MyEmail::forEva($u), \App\Services\Marketing\Social\FacebookSell::forEva($u)))) : [['name' => 'show_page', 'behavior' => 'BLOCKING', 'description' => 'Puts a button on the person\'s screen that opens a POS page when they press it. It does not open the page by itself. Call this before you say there is a button.',
                'parameters' => ['type' => 'OBJECT', 'properties' => ['page' => ['type' => 'STRING', 'description' => 'The page name, exactly as in the page list.'],
                    'search' => ['type' => 'STRING', 'description' => 'Only for Repair prices and Buy and sell prices: the device model to find, such as iPhone 14.']], 'required' => ['page']]]], self::web($u));
    }

    /** Her voice, manner and languages, the same in every call. */
    private static function voice(string $model, string $mode, string $text, array $tools, bool $web = false): array
    {
        // Push to talk: the button says when the person starts and stops, not Google.
        return ($mode === 'ptt' ? ['realtimeInputConfig' => ['automaticActivityDetection' => ['disabled' => true]]] : []) + ['model' => "models/$model",
            'generationConfig' => ['responseModalities' => ['AUDIO'], 'speechConfig' => ['languageCode' => 'en-GB', 'voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => (string) config('ra_agent_pro.voice_name')]]]],
            'systemInstruction' => ['parts' => [['text' => "You are Eva, the AI voice assistant inside Repair Access POS, a till and repair system for UK phone repair shops. Speak in short sentences, one or two at a time. Your English is warm, clear British English.\n"
                ."Reply in the language the person is speaking. If they change language, change with them from that answer on; if they mix two, such as Urdu and English, you may mix them the same way. Use everyday spoken words. An accent, a name or a single foreign word is not a change of language; if you can't tell, use English.\nPage and button names stay in English, exactly as listed, in what you say and in your tools. The sayings in the guide are in English as examples: say the same thing in the person's language. Every rule below holds in every language.\n"
                ."If asked, say plainly that you are an AI.\n".$text]]],
            'tools' => [...($web ? [['googleSearch' => (object) []]] : []), ['functionDeclarations' => $tools]],
            'inputAudioTranscription' => (object) [], 'outputAudioTranscription' => (object) []];
    }
}
