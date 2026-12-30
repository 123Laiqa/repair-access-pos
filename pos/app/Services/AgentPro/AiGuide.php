<?php

namespace App\Services\AgentPro;

use App\Services\RaResell;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * What a shop has used of its AI package, and a short explanation of how the AI works.
 * A line about an AI is only shown to shops while that AI is really connected here, whatever Super Admin has typed.
 */
final class AiGuide
{
    /** name => [label for Super Admin, starting wording]. {ai} becomes the AI company in use. */
    public const LINES = [
        'pos' => ['Answered by the POS', 'Questions about your own shop: the POS answers from your own pages and figures, without using an AI company.'],
        'everyday' => ['Everyday questions', 'Everyday questions: {ai}.'],
        'strong' => ['Harder questions', 'Harder questions: a stronger model from {ai}, if your package includes it.'],
        'backup' => ['When one AI does not answer', 'If one AI company does not answer, another one is tried.'],
        'voice' => ['Everyday voice (Google Gemini)', 'Voice chats: Google Gemini.'],
        'voice_hard' => ['Harder voice (OpenAI)', 'More complex voice chats: OpenAI.'],
        'coding' => ['Website and coding work (Claude)', 'Website and coding work: Claude.'],
        'video' => ['Videos (Grok)', 'Videos: Grok.'],
    ];

    /** name => [label, starting wording, most letters] */
    public const TEXTS = [
        'intro' => ['First paragraph', 'Your POS answers first, from your own shop. When a question needs more, a router sends it to the AI chosen for that kind of job.', 500],
        'why' => ['Second paragraph', 'One package covers them all, so you do not need to open and pay for a separate account with each AI company.', 500],
        'price' => ['Price comparison', '', 300],
    ];

    public static function ready(): bool
    {
        return Schema::hasTable('ra_ai_guide');
    }

    public static function words(): array
    {
        $saved = self::ready() ? DB::table('ra_ai_guide')->pluck('value', 'name')->all() : [];
        $out = ['price_checked' => $saved['price_checked'] ?? ''];
        foreach (self::TEXTS as $k => $t) $out[$k] = $saved[$k] ?? $t[1];
        foreach (self::LINES as $k => $l) $out[$k] = $saved[$k] ?? $l[1];
        return $out;
    }

    public static function save(array $in, int $user): void
    {
        DB::transaction(function () use ($in, $user) {
            foreach (array_intersect_key($in, self::TEXTS + self::LINES + ['price_checked' => 1]) as $k => $v)
                DB::table('ra_ai_guide')->upsert([['name' => $k, 'value' => trim((string) $v), 'updated_by' => $user, 'created_at' => now(), 'updated_at' => now()]], ['name'], ['value', 'updated_by', 'updated_at']);
        });
    }

    /** What is true here now: line => the AI company to name, '' when none needs naming, or null when it is not connected. */
    public static function connected(): array
    {
        $on = AgentProSettings::ready();
        $name = fn (array $models) => $models ? preg_replace('/^.*\((.+)\)$/', '$1', AgentProSettings::PROVIDERS[$models[0]['provider']]) : null;
        $everyday = $on ? AgentProSettings::models(false) : [];
        $strong = $on ? AgentProSettings::models(true) : [];
        // Voice, coding and video AIs have no connection in this app yet. Give each a real check here when it is built.
        return ['pos' => $on ? '' : null, 'everyday' => $name($everyday), 'strong' => $name($strong), 'backup' => count($everyday) > 1 ? '' : null,
            'voice' => null, 'voice_hard' => null, 'coding' => null, 'video' => null];
    }

    /** @return array{paragraphs: list<string>, lines: list<string>, ai: bool} */
    public static function forShops(): array
    {
        $w = self::words();
        $c = self::connected();
        $ai = $c['everyday'] !== null || $c['strong'] !== null;
        $lines = [];
        foreach ($c as $k => $name) if ($name !== null && $w[$k] !== '') $lines[] = str_replace('{ai}', $name, $w[$k]);
        $p = $ai ? [$w['intro'], $w['why']] : ['Your POS answers from your own shop\'s pages and figures. No AI company is connected yet.'];
        if ($ai && $w['price'] !== '' && $w['price_checked'] !== '') $p[] = $w['price'].' (Prices checked '.\Illuminate\Support\Carbon::parse($w['price_checked'])->format('j F Y').'.)';
        return ['paragraphs' => array_values(array_filter($p)), 'lines' => $lines, 'ai' => $ai];
    }

    /** @return array{package: ?string, meters: list<array{name: string, used: ?int, limit: int, unit: string, per: string, note: ?string}>} */
    public static function use(int $shop): array
    {
        $tier = AgentProSettings::ready() ? AgentProSettings::tier($shop) : null;
        $m = [];
        $add = function (string $name, ?int $used, int $limit, string $unit, string $per, ?string $note = null) use (&$m) { $m[] = compact('name', 'used', 'limit', 'unit', 'per', 'note'); };
        if ($tier) {
            $a = app(AgentPro::class)->allowance($shop, $tier);
            $paused = $a['cost'] >= (int) AgentProSettings::all()['month_cap_pence'] * 1_000_000;
            // Past its limits the assistant still answers from the POS itself, so say so.
            $add('Text', min($a['messages_used'], $a['messages_a_day']), $a['messages_a_day'], 'messages', 'today',
                $paused ? 'AI answers are paused until next month. Answers from your own POS still work.' : ($a['messages_used'] >= $a['messages_a_day'] ? 'Answers from your own POS still work.' : null));
            foreach (['voice' => $a['ptt_a_month'] > 0 ? 'Live voice calls' : 'Voice', 'ptt' => 'Push to talk'] as $k => $name) {
                if ($k === 'ptt' && $a['ptt_a_month'] < 1) continue;
                if (EvaVoice::testing($shop)) {
                    $l = EvaVoice::limits($shop)[$k === 'voice' ? 'live' : 'ptt'];
                    $add($name, min($l['used'], $l['limit']), $l['limit'], 'minutes', 'today');
                    continue;
                }
                [$used, $most, $day] = [$a["{$k}_used"], $a["{$k}_a_month"], (int) floor($a["{$k}_seconds_left"] / 60)];
                $add($name, $used, $most, 'minutes', 'this month', $used < $most && $day < $most - $used ? "You can use up to $day more ".($day === 1 ? 'minute' : 'minutes').' today.' : null);
            }
        }
        $services = RaResell::shopFacing() ? RaResell::forShop($shop) : [];
        foreach (['claude' => 'Claude tasks', 'chatgpt' => 'ChatGPT tasks', 'banners' => 'Banner designs'] as $k => $n)
            if ($services[$k]['on'] ?? false) $add($n, $services[$k]['used'], $services[$k]['cap'], $k === 'banners' ? 'designs' : 'tasks', 'this month');
        $v = $services['video'] ?? null;
        $add('Videos', $v && $v['on'] ? $v['used'] : null, $v && $v['on'] ? $v['cap'] : 0, 'videos', 'this month', $v ? ($v['on'] ? null : 'Switched off for your shop.') : 'Not available yet.');
        return ['package' => $tier['name'] ?? null, 'meters' => $m];
    }
}
