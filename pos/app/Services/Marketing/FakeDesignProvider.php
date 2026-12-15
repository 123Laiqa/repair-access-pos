<?php

namespace App\Services\Marketing;

/** Test double. Draws a simple banner locally (no outside service, no cost). Videos come back as a still "storyboard" card. */
final class FakeDesignProvider implements DesignProvider
{
    public static bool $fail = false;

    public function name(): string { return 'fake'; }

    public function start(object $job): array
    {
        if (self::$fail) return ['status' => 'failed', 'provider_job_id' => null, 'bytes' => null, 'mime' => null, 'error' => 'Simulated design failure'];
        [$w, $h] = array_map('intval', explode('x', $job->size) + [1080, 1080]);
        $e = fn ($s) => htmlspecialchars(mb_substr((string) $s, 0, 60), ENT_XML1 | ENT_QUOTES);
        $label = $job->kind === 'video' ? 'TEST VIDEO STORYBOARD' : 'TEST BANNER';
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'
            .'<rect width="100%" height="100%" fill="#1849a9"/><rect x="40" y="40" width="'.($w - 80).'" height="'.($h - 80).'" rx="28" fill="#ffffff" opacity="0.08"/>'
            .'<text x="50%" y="42%" text-anchor="middle" font-family="Arial" font-size="'.max(28, intdiv($w, 14)).'" font-weight="700" fill="#ffffff">'.$e($job->headline ?: 'Phone repairs').'</text>'
            .'<text x="50%" y="55%" text-anchor="middle" font-family="Arial" font-size="'.max(18, intdiv($w, 30)).'" fill="#dbe7ff">'.$e($job->prompt).'</text>'
            .'<text x="50%" y="'.($h - 70).'" text-anchor="middle" font-family="Arial" font-size="20" fill="#9fb8ee">'.$label.'</text></svg>';
        return ['status' => 'done', 'provider_job_id' => 'fake-'.$job->id, 'bytes' => $svg, 'mime' => 'image/svg+xml', 'error' => null];
    }

    public function poll(object $job): array { return $this->start($job); }
}
