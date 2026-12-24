<?php

namespace App\Services\AgentPro;

use App\Services\RaPlatformAccounts;
use App\Services\RaSupportAnswers;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Talk to Eva: a voice test for named test shops only (owner, 24 Dec 2026). The browser talks straight to Google with a
 * one-use pass that runs out by itself; the key never leaves the server. Eva only talks: no shop data is sent, and she
 * has no way to look anything up or change anything.
 */
final class EvaVoice
{
    /** Google's voice service allows only paid use for apps offered to people in the UK, so this stays a test until that is set up. */
    public static function on(int $shop): bool
    {
        return $shop > 0 && AgentProSettings::ready() && RaPlatformAccounts::available()
            && in_array($shop, array_map('intval', array_filter(explode(',', (string) config('ra_agent_pro.voice_shops')))), true);
    }

    /** The chat window offers Eva only to someone who could use her: the shop's owner, where she is on and connected. */
    public static function inChat(?object $u): bool
    {
        return $u && $u->ra_role === 'owner' && $u->ra_status === 'active' && self::on((int) $u->ra_shop_id) && self::hasKey();
    }

    public static function hasKey(): bool
    {
        return (string) RaPlatformAccounts::get('gemini', 'api_key') !== '';
    }

    /** Way of talking => where its seconds are counted. */
    public const MODES = ['live' => 'voice_seconds', 'ptt' => 'ptt_seconds'];

    /** The shop's plan decides. A test shop with no plan, or a plan without push to talk yet, has its own small daily limit. */
    public static function secondsLeft(int $shop, string $mode = 'live'): int
    {
        $tier = AgentProSettings::tier($shop);
        if ($tier && ($mode === 'live' || $tier['ptt'] > 0)) return app(AgentPro::class)->allowance($shop, $tier)[$mode === 'live' ? 'voice_seconds_left' : 'ptt_seconds_left'];
        return max(0, (int) config($mode === 'live' ? 'ra_agent_pro.voice_day_minutes' : 'ra_agent_pro.ptt_day_minutes') * 60
            - (int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->value(self::MODES[$mode]));
    }

    /** Used and allowed minutes for each way of talking, for the shop's page and Super Admin. */
    public static function limits(int $shop): array
    {
        $tier = AgentProSettings::tier($shop);
        $day = DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->first();
        $out = [];
        foreach (self::MODES as $mode => $col) {
            $plan = $tier ? (int) $tier[$mode === 'live' ? 'voice' : 'ptt'] : 0;
            $own = $tier && ($mode === 'live' || $plan > 0);
            $a = $own ? app(AgentPro::class)->allowance($shop, $tier) : [];
            $most = $own ? (int) floor($plan * (int) AgentProSettings::all()['voice_day_percent'] / 100) : (int) config($mode === 'live' ? 'ra_agent_pro.voice_day_minutes' : 'ra_agent_pro.ptt_day_minutes');
            $month = $own ? ['used' => $a[$mode === 'live' ? 'voice_used' : 'ptt_used'], 'limit' => $plan] : null;
            $out[$mode] = ['used' => (int) ceil((int) ($day->$col ?? 0) / 60), 'limit' => $most, 'month' => $month, 'off' => self::secondsLeft($shop, $mode) < 20,
                'back' => $month && $month['used'] >= $plan ? 'next month' : 'tomorrow'];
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
        $seconds = DB::transaction(function () use ($shop, $mode, $most) {
            DB::table('ra_agent_pro_use')->insertOrIgnore(['ra_shop_id' => $shop, 'day' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->lockForUpdate();
            $row->first();
            $n = min($most, self::secondsLeft($shop, $mode));
            abort_if($n < 20, 429, $mode === 'live' ? 'Your live call minutes are used up for now.' : 'Your push to talk minutes are used up for now.');
            $row->increment(self::MODES[$mode], $n, ['updated_at' => now()]);
            return $n;
        });
        // A live call is timed by the clock. Push to talk stays connected between presses, so its connection may outlast its talking time.
        $open = $mode === 'live' ? $seconds : $most;
        $call = (string) Str::uuid();
        Cache::put("eva:$call", ['user' => (int) $u->id, 'shop' => $shop, 'day' => now()->toDateString(), 'mode' => $mode, 'seconds' => $seconds, 'at' => now()->timestamp], $open + 120);
        $model = (string) config('ra_agent_pro.voice_model');
        try {
            $r = Http::withHeaders(['x-goog-api-key' => (string) RaPlatformAccounts::get('gemini', 'api_key')])->acceptJson()->connectTimeout(5)->timeout(15)
                ->post('https://generativelanguage.googleapis.com/v1beta/auth_tokens', ['uses' => 1,
                    'newSessionExpireTime' => now()->addMinute()->utc()->format('Y-m-d\TH:i:s\Z'), 'expireTime' => now()->addSeconds($open + 15)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'bidiGenerateContentSetup' => self::setup($u, $model, $mode)]);
            [$status, $pass] = [$r->status(), $r->successful() ? (string) $r->json('name') : ''];
        } catch (\Illuminate\Http\Client\ConnectionException) {
            [$status, $pass] = [0, ''];
        }
        if ($pass === '') {
            self::finish($u, $call, null, false);
            // Only the answer number is kept: Google's message can repeat part of the request.
            \Log::warning('Eva voice: Google gave no pass', ['status' => $status]);
            abort(502, match (true) {
                in_array($status, [400, 401, 403], true) => 'Google did not accept the Gemini key. Check it in Super Admin.',
                $status === 429 => 'Google\'s free limit is used up for now. Try again later.',
                default => 'Google did not answer. Try again in a moment.',
            });
        }
        return ['call' => $call, 'model' => "models/$model", 'seconds' => $seconds, 'open' => $open,
            'url' => 'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained?access_token='.rawurlencode($pass)];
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
        if ($back > 0) DB::table('ra_agent_pro_use')->where('ra_shop_id', $c['shop'])->where('day', $c['day'])->where($col, '>=', $back)->decrement($col, $back);
    }

    private static function setup(object $u, string $model, string $mode): array
    {
        $pages = implode(', ', array_column(RaSupportAnswers::pages($u), 1));
        // Push to talk: the button says when the person starts and stops, not Google.
        return ($mode === 'ptt' ? ['realtimeInputConfig' => ['automaticActivityDetection' => ['disabled' => true]]] : []) + ['model' => "models/$model",
            'generationConfig' => ['responseModalities' => ['AUDIO'], 'speechConfig' => ['languageCode' => 'en-GB', 'voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => (string) config('ra_agent_pro.voice_name')]]]],
            'systemInstruction' => ['parts' => [['text' => "You are Eva, the AI voice assistant inside Repair Access POS, a till and repair system for UK phone repair shops. Speak warm, clear British English in short sentences, one or two at a time. "
                ."If asked, say plainly that you are an AI.\nThis is a voice test. You cannot see the shop's sales, stock, repairs or customers, and you cannot change anything. If asked for those, say so and name the page to open. Never invent figures, prices or page names.\n"
                ."Do not ask for names, phone numbers, addresses, IMEI numbers, passwords or card details. If someone gives them, ask them to stop.\nPages this person can open in the POS: $pages."]]],
            'inputAudioTranscription' => (object) [], 'outputAudioTranscription' => (object) []];
    }
}
