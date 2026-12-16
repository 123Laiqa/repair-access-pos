<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\Http;

/** Banner pictures from OpenAI's image API, paid by the Repair Access account. */
final class OpenAiImageProvider implements DesignProvider
{
    public function __construct(private array $config) {}

    public function name(): string { return 'openai'; }

    public function start(object $job): array
    {
        if (empty($this->config['openai_key'])) return self::fail('OpenAI is not set up.');
        [$w, $h] = array_map('intval', explode('x', $job->size) + [1080, 1080]);
        $size = $w === $h ? '1024x1024' : ($w > $h ? '1536x1024' : '1024x1536');
        $prompt = 'Advertising banner for a UK mobile phone repair shop. '.($job->headline ? 'Headline text: "'.$job->headline.'". ' : '').$job->prompt
            .' Clean, professional, readable text, no logos of other brands.';
        $r = Http::withToken($this->config['openai_key'])->timeout((int) ($this->config['timeout'] ?? 60))->acceptJson()
            ->post('https://api.openai.com/v1/images/generations', ['model' => $this->config['openai_image_model'], 'prompt' => mb_substr($prompt, 0, 3800), 'size' => $size, 'n' => 1]);
        $b64 = $r->json('data.0.b64_json');
        if (!$r->successful() || !$b64) return self::fail(mb_substr('OpenAI said '.$r->status().': '.($r->json('error.message') ?? ''), 0, 250));
        return ['status' => 'done', 'provider_job_id' => null, 'bytes' => base64_decode($b64), 'mime' => 'image/png', 'error' => null];
    }

    public function poll(object $job): array { return self::fail('Nothing to check.'); }

    private static function fail(string $e): array { return ['status' => 'failed', 'provider_job_id' => null, 'bytes' => null, 'mime' => null, 'error' => $e]; }
}
