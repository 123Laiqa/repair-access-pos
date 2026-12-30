<?php
// Read-only: which Google project the saved Gemini key belongs to, from the project named in Google's own refusal of a service the key
// isn't for. Prints project, reason and yes/no only; never the key. No AI is used, so nothing is spent. Usage: google-key-project.php /path/to/app
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Http;
$key = (string) App\Services\RaPlatformAccounts::get('gemini', 'api_key');
if ($key === '') exit("no Gemini key saved\n");
$ask = fn (string $url) => Http::withHeaders(['x-goog-api-key' => $key])->acceptJson()->connectTimeout(5)->timeout(15)->get($url);
$safe = fn ($v) => preg_replace('/AIza[\w-]+|AQ\.[\w.-]+/', '(key hidden)', str_replace($key, '(key hidden)', (string) $v));
$r = $ask('https://generativelanguage.googleapis.com/v1beta/models?pageSize=1'); echo 'Gemini accepts the key: '.($r->ok() ? 'yes' : 'no, '.$r->status())."\n";
echo 'key kind: '.(str_starts_with($key, 'AIza') ? 'older' : 'newer, for Gemini services only')."\n";
foreach (['https://aiplatform.googleapis.com/v1beta1/publishers/google/models?pageSize=1', 'https://aiplatform.googleapis.com/v1/publishers/google/models/gemini-2.5-flash', 'https://translation.googleapis.com/language/translate/v2/languages'] as $u) {
    try {
        $r = $ask($u); echo parse_url($u, PHP_URL_HOST).': '.$r->status().' '.mb_substr($safe($r->json('error.message')), 0, 260)."\n";
        foreach ((array) $r->json('error.details') as $d) if (!empty($d['metadata'])) echo '  '.$safe(($d['reason'] ?? '').' '.json_encode(array_intersect_key($d['metadata'], array_flip(['consumer', 'containerInfo', 'service']))))."\n";
        if (preg_match('/project[ =\/]+([\w-]+)/i', (string) $r->json('error.message'), $m)) echo '  message names project '.$safe($m[1])."\n";
    } catch (Throwable $e) { echo '  could not ask ('.class_basename($e).")\n"; }
}
echo 'paid AI switch on: '.(config('ra_agent_pro.paid_ai') ? 'yes' : 'no').' | test limits on: '.(config('ra_agent_pro.voice_testing') ? 'yes' : 'no').' | key saved '.App\Services\RaPlatformAccounts::row('gemini')->updated_at."\nKEYPROJECT=done\n";
