<?php

namespace App\Services\BrowserAssist;

use App\Services\RaPlatformAccounts;
use Illuminate\Support\Facades\Http;

final class EvaClaude
{
    private const MODEL = 'claude-sonnet-5-6';

    public function authorize(int $id, string $kind): void
    {
        $key = RaPlatformAccounts::get('anthropic', 'api_key');
        abort_unless($key && in_array($kind, ['read_page', 'scroll'], true), 503);
        $task = $kind === 'scroll' ? 'Scroll down once by 120 pixels.' : 'Count table rows without reading their contents.';
        try {
            $reply = Http::withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
                ->withoutRedirecting()->connectTimeout(3)->timeout(9)->acceptJson()
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => self::MODEL, 'max_tokens' => EvaLedger::MAX_OUTPUT,
                    'messages' => [['role' => 'user', 'content' => $task.' Use only the approved tool if safe.']],
                    'tools' => [['name' => 'eva_step', 'description' => 'One customer-approved browser step.',
                        'input_schema' => ['type' => 'object', 'additionalProperties' => false,
                            'properties' => ['kind' => ['type' => 'string', 'enum' => [$kind]]], 'required' => ['kind']]]],
                ]);
        } catch (\Throwable) {
            abort(502);
        }
        abort_unless($reply->successful() && is_array($reply->json('usage')), 502);
        EvaLedger::settle($id, $reply->json('usage'));
        $parts = $reply->json('content');
        abort_unless($reply->json('model') === self::MODEL && $reply->json('stop_reason') === 'tool_use'
            && is_array($parts) && count($parts) === 1 && ($parts[0]['type'] ?? null) === 'tool_use'
            && ($parts[0]['name'] ?? null) === 'eva_step' && ($parts[0]['input'] ?? null) === ['kind' => $kind], 403);
    }
}
