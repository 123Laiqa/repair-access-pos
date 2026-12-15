<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\Http;

/** Text-led banners drawn as SVG by Claude, paid by the Repair Access account. Output is cleaned before it is stored. */
final class AnthropicBannerProvider implements DesignProvider
{
    public function __construct(private array $config) {}

    public function name(): string { return 'anthropic'; }

    public function start(object $job): array
    {
        if (empty($this->config['anthropic_key'])) return self::fail('Claude is not set up.');
        [$w, $h] = array_map('intval', explode('x', $job->size) + [1080, 1080]);
        $ask = "Design a social media banner for a UK phone repair shop as one standalone SVG, width $w and height $h. "
            .($job->headline ? 'Headline: "'.$job->headline.'". ' : '').'Brief: '.$job->prompt
            .' Use only shapes, gradients and text. No images, scripts, links or external fonts. Reply with the SVG only.';
        $r = Http::withHeaders(['x-api-key' => $this->config['anthropic_key'], 'anthropic-version' => '2023-06-01'])
            ->timeout((int) ($this->config['timeout'] ?? 60))->acceptJson()
            ->post('https://api.anthropic.com/v1/messages', ['model' => $this->config['anthropic_model'], 'max_tokens' => 8000,
                'messages' => [['role' => 'user', 'content' => mb_substr($ask, 0, 4000)]]]);
        if (!$r->successful()) return self::fail(mb_substr('Claude said '.$r->status().': '.($r->json('error.message') ?? ''), 0, 250));
        $text = collect($r->json('content') ?? [])->where('type', 'text')->pluck('text')->implode('');
        $svg = SvgSanitizer::clean($text);
        return $svg ? ['status' => 'done', 'provider_job_id' => $r->json('id'), 'bytes' => $svg, 'mime' => 'image/svg+xml', 'error' => null]
            : self::fail('Claude did not return a usable banner.');
    }

    public function poll(object $job): array { return self::fail('Nothing to check.'); }

    private static function fail(string $e): array { return ['status' => 'failed', 'provider_job_id' => null, 'bytes' => null, 'mime' => null, 'error' => $e]; }
}
