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

    public static function hasKey(): bool
    {
        return (string) RaPlatformAccounts::get('gemini', 'api_key') !== '';
    }

    public static function secondsLeft(int $shop): int
    {
        return max(0, (int) config('ra_agent_pro.voice_day_minutes') * 60 - (int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->value('voice_seconds'));
    }

    /** @return array{call: string, url: string, model: string, seconds: int} */
    public static function start(object $u): array
    {
        $shop = (int) $u->ra_shop_id;
        abort_unless(self::hasKey(), 409, 'Eva is not connected yet. Save the Google Gemini key in Super Admin first.');
        // The whole call is counted first and the unused part given back at the end, so a closed tab can't talk for free.
        $seconds = DB::transaction(function () use ($shop) {
            DB::table('ra_agent_pro_use')->insertOrIgnore(['ra_shop_id' => $shop, 'day' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('ra_agent_pro_use')->where('ra_shop_id', $shop)->where('day', now()->toDateString())->lockForUpdate();
            $row->first();
            $n = min((int) config('ra_agent_pro.voice_call_seconds'), self::secondsLeft($shop));
            abort_if($n < 20, 429, 'Today\'s test minutes are used up. They start again tomorrow.');
            $row->increment('voice_seconds', $n, ['updated_at' => now()]);
            return $n;
        });
        $call = (string) Str::uuid();
        Cache::put("eva:$call", ['user' => (int) $u->id, 'shop' => $shop, 'day' => now()->toDateString(), 'seconds' => $seconds, 'at' => now()->timestamp], $seconds + 120);
        $model = (string) config('ra_agent_pro.voice_model');
        try {
            $r = Http::withHeaders(['x-goog-api-key' => (string) RaPlatformAccounts::get('gemini', 'api_key')])->acceptJson()->connectTimeout(5)->timeout(15)
                ->post('https://generativelanguage.googleapis.com/v1beta/auth_tokens', ['uses' => 1,
                    'newSessionExpireTime' => now()->addMinute()->utc()->format('Y-m-d\TH:i:s\Z'), 'expireTime' => now()->addSeconds($seconds + 15)->utc()->format('Y-m-d\TH:i:s\Z'),
                    'bidiGenerateContentSetup' => self::setup($u, $model)]);
            [$status, $pass] = [$r->status(), $r->successful() ? (string) $r->json('name') : ''];
        } catch (\Illuminate\Http\Client\ConnectionException) {
            [$status, $pass] = [0, ''];
        }
        if ($pass === '') {
            self::finish($u, $call, false);
            // Only the answer number is kept: Google's message can repeat part of the request.
            \Log::warning('Eva voice: Google gave no pass', ['status' => $status]);
            abort(502, match (true) {
                in_array($status, [400, 401, 403], true) => 'Google did not accept the Gemini key. Check it in Super Admin.',
                $status === 429 => 'Google\'s free limit is used up for now. Try again later.',
                default => 'Google did not answer. Try again in a moment.',
            });
        }
        return ['call' => $call, 'model' => "models/$model", 'seconds' => $seconds,
            'url' => 'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained?access_token='.rawurlencode($pass)];
    }

    /** Gives back the seconds that were not used. Timed here, once per call, whatever the browser says. */
    public static function finish(object $u, string $call, bool $spoke = true): void
    {
        $c = Cache::get("eva:$call");
        if (!$c || $c['user'] !== (int) $u->id || $c['shop'] !== (int) $u->ra_shop_id || !Cache::pull("eva:$call")) return;
        $back = $spoke ? $c['seconds'] - (now()->timestamp - $c['at']) : $c['seconds'];
        if ($back > 0) DB::table('ra_agent_pro_use')->where('ra_shop_id', $c['shop'])->where('day', $c['day'])->where('voice_seconds', '>=', $back)->decrement('voice_seconds', $back);
    }

    private static function setup(object $u, string $model): array
    {
        $pages = implode(', ', array_column(RaSupportAnswers::pages($u), 1));
        return ['model' => "models/$model",
            'generationConfig' => ['responseModalities' => ['AUDIO'], 'speechConfig' => ['languageCode' => 'en-GB', 'voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => (string) config('ra_agent_pro.voice_name')]]]],
            'systemInstruction' => ['parts' => [['text' => "You are Eva, the AI voice assistant inside Repair Access POS, a till and repair system for UK phone repair shops. Speak warm, clear British English in short sentences, one or two at a time. "
                ."If asked, say plainly that you are an AI.\nThis is a voice test. You cannot see the shop's sales, stock, repairs or customers, and you cannot change anything. If asked for those, say so and name the page to open. Never invent figures, prices or page names.\n"
                ."Do not ask for names, phone numbers, addresses, IMEI numbers, passwords or card details. If someone gives them, ask them to stop.\nPages this person can open in the POS: $pages."]]],
            'inputAudioTranscription' => (object) [], 'outputAudioTranscription' => (object) []];
    }
}
