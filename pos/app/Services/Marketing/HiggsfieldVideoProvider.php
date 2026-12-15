<?php

namespace App\Services\Marketing;

use Illuminate\Support\Facades\Http;

/**
 * Short promo videos from Higgsfield, paid by the Repair Access account. Higgsfield's request and status paths are set in
 * config (ra_marketing.design.higgsfield_*) and must be checked against their API docs when the account is opened:
 * this class was written without access to a live account and stays off until then.
 */
final class HiggsfieldVideoProvider implements DesignProvider
{
    public function __construct(private array $config) {}

    public function name(): string { return 'higgsfield'; }

    private function http()
    {
        return Http::withHeaders(['hf-api-key' => (string) $this->config['higgsfield_key'], 'hf-secret' => (string) $this->config['higgsfield_secret']])
            ->acceptJson()->timeout((int) ($this->config['timeout'] ?? 60));
    }

    public function start(object $job): array
    {
        if (empty($this->config['higgsfield_key'])) return self::fail('Higgsfield is not set up.');
        $r = $this->http()->post(rtrim($this->config['higgsfield_base_url'], '/').$this->config['higgsfield_video_path'],
            ['params' => ['prompt' => mb_substr(trim(($job->headline ? $job->headline.'. ' : '').$job->prompt), 0, 1500)]]);
        $id = $r->json('id') ?? $r->json('request_id') ?? $r->json('jobs.0.id');
        return $r->successful() && $id ? ['status' => 'running', 'provider_job_id' => (string) $id, 'bytes' => null, 'mime' => null, 'error' => null]
            : self::fail(mb_substr('Higgsfield said '.$r->status().': '.($r->json('detail') ?? $r->json('message') ?? ''), 0, 250));
    }

    public function poll(object $job): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{4,120}$/', (string) $job->provider_job_id)) return self::fail('Unknown Higgsfield job.');
        $r = $this->http()->get(rtrim($this->config['higgsfield_base_url'], '/').'/v1/job-sets/'.$job->provider_job_id);
        if (!$r->successful()) return self::fail('Higgsfield said '.$r->status());
        $status = strtolower((string) ($r->json('jobs.0.status') ?? $r->json('status') ?? ''));
        if (in_array($status, ['failed', 'nsfw', 'canceled', 'cancelled'], true)) return self::fail('Higgsfield could not make this video ('.$status.').');
        $url = $r->json('jobs.0.results.raw.url') ?? $r->json('video.url') ?? $r->json('result.url');
        if ($status !== 'completed' || !$url || !str_starts_with((string) $url, 'https://')) return ['status' => 'running', 'provider_job_id' => $job->provider_job_id, 'bytes' => null, 'mime' => null, 'error' => null];
        $file = Http::timeout(120)->get($url);
        if (!$file->successful() || strlen($file->body()) > 200 * 1024 * 1024) return self::fail('The finished video could not be downloaded.');
        return ['status' => 'done', 'provider_job_id' => $job->provider_job_id, 'bytes' => $file->body(), 'mime' => 'video/mp4', 'error' => null];
    }

    private static function fail(string $e): array { return ['status' => 'failed', 'provider_job_id' => null, 'bytes' => null, 'mime' => null, 'error' => $e]; }
}
