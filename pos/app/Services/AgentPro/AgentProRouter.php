<?php

namespace App\Services\AgentPro;

use Illuminate\Support\Facades\Http;

/** Sends one message to the first AI company that answers. It can ask for a change or a brief, but only the POS carries those out. */
final class AgentProRouter
{
    public const MAX_OUT = 1200;

    /** The two things the AI may suggest. Both become a card that waits for the owner's tap. */
    private static function tools(array $switches): array
    {
        return [
            ['name' => 'offer_switch', 'description' => 'Offer to turn a POS feature on or off. The owner sees a card and decides.',
                'schema' => ['type' => 'object', 'properties' => ['feature' => ['type' => 'string', 'enum' => $switches], 'enabled' => ['type' => 'boolean']], 'required' => ['feature', 'enabled']]],
            ['name' => 'offer_brief', 'description' => 'Offer to send the owner\'s need (website, app, POS, adverts or custom work) to the Repair Access team. Use only when they want it.',
                'schema' => ['type' => 'object', 'properties' => ['need' => ['type' => 'string'], 'brief' => ['type' => 'string']], 'required' => ['need', 'brief']]],
        ];
    }

    /** @return array{text: string, tool: ?array, provider: string, cost: int}|null null when no company answered */
    public static function ask(array $models, string $system, array $turns, ?array $switches): ?array
    {
        $tools = $switches === null ? [] : self::tools($switches); // null: words only
        foreach ($models as $m) {
            try {
                $r = $m['provider'] === 'anthropic' ? self::anthropic($m, $system, $turns, $tools) : self::openai($m, $system, $turns, $tools);
            } catch (\Throwable $e) {
                report(new \RuntimeException('Repair Agent Pro: '.$m['provider'].' did not answer ('.class_basename($e).').')); // never the message or key
                continue;
            }
            if ($r && ($r['text'] !== '' || $r['tool'])) {
                return ['text' => $r['text'], 'tool' => $r['tool'], 'provider' => $m['provider'], 'cost' => (int) ceil($r['in'] * $m['in'] + $r['out'] * $m['out'])];
            }
        }
        return null;
    }

    private static function anthropic(array $m, string $system, array $turns, array $tools): ?array
    {
        $r = Http::withHeaders(['x-api-key' => $m['key'], 'anthropic-version' => '2023-06-01'])->connectTimeout(5)->timeout(25)->acceptJson()
            ->post('https://api.anthropic.com/v1/messages', array_filter(['model' => $m['model'], 'max_tokens' => self::MAX_OUT, 'system' => $system,
                'tools' => array_map(fn ($t) => ['name' => $t['name'], 'description' => $t['description'], 'input_schema' => $t['schema']], $tools), 'messages' => $turns]));
        if (!$r->successful()) return null;
        $parts = collect($r->json('content') ?? []);
        $tool = $parts->firstWhere('type', 'tool_use');
        return ['text' => trim($parts->where('type', 'text')->pluck('text')->implode("\n")), 'tool' => $tool ? ['name' => $tool['name'], 'input' => (array) ($tool['input'] ?? [])] : null,
            'in' => (int) $r->json('usage.input_tokens'), 'out' => (int) $r->json('usage.output_tokens')];
    }

    private static function openai(array $m, string $system, array $turns, array $tools): ?array
    {
        $r = Http::withToken($m['key'])->connectTimeout(5)->timeout(25)->acceptJson()
            ->post('https://api.openai.com/v1/chat/completions', array_filter(['model' => $m['model'], 'max_completion_tokens' => self::MAX_OUT,
                'tools' => array_map(fn ($t) => ['type' => 'function', 'function' => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['schema']]], $tools),
                'messages' => [['role' => 'system', 'content' => $system], ...$turns]]));
        if (!$r->successful()) return null;
        $call = $r->json('choices.0.message.tool_calls.0.function');
        return ['text' => trim((string) $r->json('choices.0.message.content')), 'tool' => $call ? ['name' => $call['name'], 'input' => json_decode($call['arguments'] ?? '', true) ?: []] : null,
            'in' => (int) $r->json('usage.prompt_tokens'), 'out' => (int) $r->json('usage.completion_tokens')];
    }
}
