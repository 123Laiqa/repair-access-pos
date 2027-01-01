<?php

namespace App\Services\BrowserAssist;

use Symfony\Component\Process\Process;

/** Self-hosted Playwright, one new sandboxed Chromium per approved public inventory page. */
class EvaCloud
{
    public function ready(): void
    {
        $python = config('eva_browser.python');
        abort_unless(config('eva_browser.provider') === 'playwright' && is_string($python)
            && str_starts_with($python, '/') && is_executable($python) && is_file(base_path('tools/eva/count.py')), 503);
    }

    public function count(string $url, int $remaining): int
    {
        $this->ready();
        abort_if($remaining < 16000, 410);
        $worker = new Process(['/usr/bin/env', '-i', 'PATH=/usr/bin:/bin', 'LANG=C.UTF-8', 'PLAYWRIGHT_BROWSERS_PATH=0', config('eva_browser.python'), '-I', base_path('tools/eva/count.py')]);
        $worker->setInput($url);
        $worker->setTimeout(15);
        try {
            $worker->run();
        } catch (\Throwable) {
            abort(502);
        }
        $result = trim($worker->getOutput());
        abort_unless($worker->isSuccessful() && preg_match('/\A[0-9]{1,7}\z/D', $result) && (int) $result <= 1000000, 502);

        return (int) $result;
    }
}
