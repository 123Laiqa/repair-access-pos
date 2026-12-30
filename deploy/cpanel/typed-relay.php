<?php
// For a browser test on a made-up shop: passes its questions to Google with the platform's own key, for a few minutes and at most 60 questions.
// The key is never written or printed. Questions and answers are files in the private control folder and are removed at the end.
[, $live, $ctl] = $argv; require "$live/vendor/autoload.php";
$app = require "$live/bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$key = App\Services\RaPlatformAccounts::get('gemini', 'api_key'); $model = config('ra_agent_typed.model'); $n = 1; $end = time() + 240; $codes = [];
array_map('unlink', glob("$ctl/typed-relay-*.json")); file_put_contents("$ctl/typed-relay-ready.json", '{"ready":true}');
while (time() < $end && $n <= 60) {
    clearstatcache(); $q = "$ctl/typed-relay-q$n.json";
    if (is_file("$ctl/typed-relay-stop.json")) break;
    $body = is_file($q) ? json_decode((string) file_get_contents($q)) : null;
    if (!$body || !isset($body->contents)) { usleep(300000); continue; }
    try { $r = Illuminate\Support\Facades\Http::withHeaders(['x-goog-api-key' => $key])->timeout(30)->withBody(json_encode($body), 'application/json')->post("https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent"); $s = $r->status(); $j = $r->json(); }
    catch (Throwable $e) { $s = 504; $j = null; }
    $codes[$s] = ($codes[$s] ?? 0) + 1;
    file_put_contents("$ctl/typed-relay-a$n.tmp", json_encode(['status' => $s, 'body' => $s === 200 ? $j : ['error' => ['code' => $s]]])); rename("$ctl/typed-relay-a$n.tmp", "$ctl/typed-relay-a$n.json"); $n++;
}
array_map('unlink', glob("$ctl/typed-relay-*.json")); echo 'relay ended, answers by code: '.json_encode($codes)."\n";
