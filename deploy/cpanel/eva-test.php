<?php
// Asks Eva (the real voice service, as the test shop's owner) the sample questions in eva-questions.json and prints her
// words. Uses the same set-up as a real call. No shop records are sent; the key is never printed.
// Usage: php eva-test.php /path/to/app [url for a local pretend service]
if (PHP_SAPI !== 'cli' || empty($argv[1])) exit("usage: eva-test.php <app folder>\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\AgentPro\EvaVoice;
// Her tools as they are in this copy, so a change can be tried before it is released.
if (is_file($x = dirname(__DIR__, 2).'/pos/app/Services/AgentPro/EvaHands.php')) require_once $x;

/** A pretend POS for one job. The screens in eva-questions.json were recorded from the real pages with sample data, so nothing is saved anywhere. */
final class PretendPos
{
    private array $screen = ['error' => 'No page is open. Use open_page first.'];
    private ?array $card = null;
    public array $did = [];

    public function __construct(private array $job) {}

    private function show(string $name, array $first = []): array
    {
        return $first + ($this->screen = $this->job['screens'][$name]);
    }

    public function run(string $tool, array $a): array
    {
        if ($tool === 'open_page') {
            foreach ($this->job['open'] as [$page, $search, $name]) if (strcasecmp($page, (string) ($a['page'] ?? '')) === 0 && preg_match('~'.$search.'~i', (string) ($a['search'] ?? ''))) return $this->show($name, ['opened' => $page]);
            return $this->screen = ['opened' => $a['page'] ?? '', 'page' => $a['page'] ?? '', 'headings' => [], 'fields' => [], 'buttons' => []];
        }
        if ($tool === 'fill') {
            $set = $lost = []; $extra = [];
            foreach ($a['fields'] ?? [] as $f) {
                $n = (string) ($f['field'] ?? '');
                $hit = array_filter($this->job['fill'] ?? [], fn ($x) => $x['on'] === $this->on() && preg_match('~^('.$x['field'].')$~i', $n) && preg_match('~'.($x['near'] ?? '').'~i', (string) ($a['near'] ?? '')));
                if (!$hit && !in_array($n, array_column($this->screen['fields'] ?? [], 'field'), true)) { $lost[] = $n; continue; }
                $set[] = $n;
                if ($hit) { $hit = reset($hit); if (isset($hit['to'])) $this->screen = $this->job['screens'][$hit['to']]; $extra += $hit['tells'] ?? []; }
            }
            return ['set' => $set] + ($lost ? ['not_found' => $lost] : []) + ($extra ?: $this->screen);
        }
        if ($tool === 'press') {
            $b = trim((string) ($a['button'] ?? ''));
            foreach ($this->job['press'] as $x) if ($x['on'] === $this->on() && preg_match('~'.$x['button'].'~i', $b)) {
                if (empty($x['saves'])) return $this->show($x['to'], ['pressed' => true]);
                if (trim((string) ($a['agreed'] ?? '')) !== '') return $this->saved($x);
                $this->card = $x;
                return ['waiting' => 'Nothing is saved yet. Say in a few words what will be saved, with the price if there is one, and ask if you should go ahead. When they say yes, call go_ahead. They can also tap Yes on the card.'];
            }
            return ['error' => 'Nothing on this page matches that. Here is what is on it.'] + $this->screen;
        }
        if ($tool === 'add_repair' && preg_match('~'.($this->job['there']['repair'] ?? '(?!)').'~i', (string) ($a['name'] ?? ''))) return ['already_there' => 'Nothing was added: this repair is on the sheet already. Use fill to put the price in this box.', 'box' => ['box' => $this->job['there']['box']]];
        if ($tool === 'go_ahead') {
            if (!$this->card) return ['error' => 'No card is waiting. Press the button first.'] + $this->screen;
            $x = $this->card; $this->card = null;
            return empty($a['yes']) ? ['result' => 'Nothing was saved. Ask what they would like to change.'] + $this->screen : $this->saved($x);
        }
        return $this->screen;
    }

    private function on(): string { return (string) array_search($this->screen, $this->job['screens'], true); }

    private function saved(array $x): array
    {
        $this->did[] = $x['saves'];
        return $this->show($x['to'], ['pressed' => true]) + ['saved' => 'The POS has carried it out. Check messages and result, then say in one short sentence what happened.'];
    }
}

final class Wire
{
    private $s;
    public static int $calls = 0;
    public const MOST = 10; // real calls in one run, speech and answers together: the free allowance is shared by every shop

    public function __construct(string $at, string $key)
    {
        if (++self::$calls > self::MOST) throw new RuntimeException('stopped: this run has used its '.self::MOST.' calls');
        $u = parse_url($at);
        $this->s = @stream_socket_client(($u['scheme'] === 'wss' ? 'ssl' : 'tcp').'://'.$u['host'].':'.($u['port'] ?? 443), $n, $why, 15) ?: throw new RuntimeException('no connection to the voice service');
        stream_set_timeout($this->s, 40);
        fwrite($this->s, "GET {$u['path']} HTTP/1.1\r\nHost: {$u['host']}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Version: 13\r\nSec-WebSocket-Key: ".base64_encode(random_bytes(16))."\r\nx-goog-api-key: $key\r\n\r\n");
        $first = (string) fgets($this->s);
        if (!str_contains($first, ' 101')) throw new RuntimeException('the voice service answered '.substr(trim($first), 9, 40));
        while (($l = fgets($this->s)) !== false && trim($l) !== '');
    }

    public function send(array $m, int $op = 1, ?string $raw = null): void
    {
        $d = $raw ?? json_encode($m);
        $n = strlen($d);
        $mask = random_bytes(4);
        $x = $d ^ str_pad('', $n, $mask);
        $all = chr(0x80 | $op).($n < 126 ? chr(0x80 | $n) : ($n < 65536 ? chr(0xFE).pack('n', $n) : chr(0xFF).pack('J', $n))).$mask.$x;
        while ($all !== '') { $w = fwrite($this->s, $all); if (!$w) throw new RuntimeException('the line dropped'); $all = substr($all, $w); }
    }

    private function take(int $n): string
    {
        $out = '';
        while (strlen($out) < $n) { $b = fread($this->s, $n - strlen($out)); if ($b === false || $b === '') throw new RuntimeException('no answer in time'); $out .= $b; }
        return $out;
    }

    public function next(): array
    {
        $msg = '';
        while (true) {
            [$a, $b] = array_map('ord', str_split($this->take(2)));
            $n = $b & 127;
            if ($n === 126) $n = unpack('n', $this->take(2))[1]; elseif ($n === 127) $n = unpack('J', $this->take(8))[1];
            $d = $n ? $this->take($n) : '';
            if (($a & 15) === 9) { $this->send([], 10, $d); continue; }
            if (($a & 15) === 8) throw new RuntimeException('the voice service hung up: '.substr($d, 2, 200));
            if (($a & 15) === 10) continue;
            $msg .= $d;
            if ($a & 128) return json_decode($msg, true) ?: [];
        }
    }

    public function bye(): void { try { $this->send([], 8, pack('n', 1000)); } catch (Throwable) {} fclose($this->s); }
}

$shop = 24;
$u = App\Models\User::where('ra_shop_id', $shop)->where('ra_role', 'owner')->first();
$key = (string) App\Services\RaPlatformAccounts::get('gemini', 'api_key');
if (!$u || $key === '') exit("Eva is not connected, or the test shop has no owner.\n");
Illuminate\Support\Facades\Auth::setUser($u);
$at = $argv[2] ?? 'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContent';
if (getenv('EVA_PLAIN')) config(['ra_eva_expressions.shops' => '0']);
// The same set-up as a real call at this shop, sounds and plans included.
$setup = App\Services\AgentPro\EvaExpressions::add(App\Services\AgentPro\EvaCost::add(EvaVoice::setup($u, (string) config('ra_agent_pro.voice_model'), 'live'), $u), $shop);
echo 'human sounds asked for: '.(str_contains(json_encode($setup), 'Small human sounds') ? 'yes' : 'no')."\n";
// Changed job instructions can be tried here before they are released to the shops.
foreach (['hands', 'web'] as $n) {
    $new = trim((string) @file_get_contents(dirname(__DIR__, 2)."/pos/resources/eva/$n.md")); $live = trim((string) file_get_contents(resource_path("eva/$n.md")));
    if ($new === '' || $new === $live) continue;
    array_walk_recursive($setup, function (&$v) use ($live, $new) { if (is_string($v)) $v = str_replace($live, $new, $v); });
    echo str_contains(json_encode($setup), trim(json_encode(mb_substr($new, -200)), '"')) && str_contains(json_encode($setup), trim(json_encode(mb_substr($new, 0, 400)), '"')) ? "trying the new $n instructions\n" : "the new $n instructions could not be put in\n";
}
if ($new !== '' && $new !== $live) { array_walk_recursive($setup, function (&$v) use ($live, $new) { if (is_string($v)) $v = str_replace($live, $new, $v); }); echo str_contains(json_encode($setup), trim(json_encode(mb_substr($new, -200)), '"')) ? "trying the new job instructions\n" : "the new job instructions were NOT used\n"; }
$pages = array_keys(EvaVoice::pages($u));
echo 'training '.round(strlen(json_encode($setup)) / 1024)." KB | pages she can offer ".count($pages)."\n";
// The browser's one-use pass is made with the same set-up; this one is never used.
$r = Illuminate\Support\Facades\Http::withHeaders(['x-goog-api-key' => $key])->acceptJson()->timeout(15)->post('https://generativelanguage.googleapis.com/v1beta/auth_tokens', ['uses' => 1,
    'newSessionExpireTime' => now()->addMinute()->utc()->format('Y-m-d\TH:i:s\Z'), 'expireTime' => now()->addMinutes(2)->utc()->format('Y-m-d\TH:i:s\Z'), 'bidiGenerateContentSetup' => $setup]);
echo 'one-use pass: '.($r->successful() && $r->json('name') ? 'ok' : 'REFUSED '.$r->status().' '.str_replace($key, '***', mb_substr((string) $r->json('error.message'), 0, 300)))."\n";
// Turns a sentence into speech with the same service, so she can be asked out loud. Comes back as 16 kHz sound.
$speak = function (string $text) use ($at, $key, $setup): string {
    $w = new Wire($at, $key);
    $w->send(['setup' => ['model' => $setup['model'], 'generationConfig' => ['responseModalities' => ['AUDIO'], 'speechConfig' => ['voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => 'Puck']]]],
        'systemInstruction' => ['parts' => [['text' => 'You are a voice recorder. Say the text you are given out loud, word for word, in its own language. Never answer it, translate it or add anything.']]]]]);
    do { $m = $w->next(); } while (!isset($m['setupComplete']));
    $w->send(['realtimeInput' => ['text' => $text]]);
    for ($pcm = '', $end = microtime(true) + 45; microtime(true) < $end;) {
        $m = $w->next();
        foreach ($m['serverContent']['modelTurn']['parts'] ?? [] as $x) $pcm .= base64_decode($x['inlineData']['data'] ?? '');
        if (!empty($m['serverContent']['turnComplete']) && $pcm !== '') break;
    }
    $w->bye();
    $in = array_values(unpack('v*', $pcm)); $out = '';
    for ($i = 0, $n = intdiv(count($in) * 2, 3); $i < $n; $i++) $out .= pack('v', $in[intdiv($i * 3, 2)]);
    return $out;
};
// Says it to her as the microphone would, with a little quiet before and after.
$talk = function (Wire $w, string $sound): void {
    foreach (str_split(str_repeat("\0", 6400).$sound.str_repeat("\0", 64000), 6400) as $bit) $w->send(['realtimeInput' => ['audio' => ['mimeType' => 'audio/pcm;rate=16000', 'data' => base64_encode($bit)]]]);
    $w->send(['realtimeInput' => ['audioStreamEnd' => true]]);
};
$hands = App\Services\AgentPro\EvaHands::on($u);
echo $hands ? "she can work the POS here\n" : '';
$good = 0;
// Questions already answered well are skipped (take "answered" out to ask them again), so the shop's own allowance is not used up.
$all = array_values(array_filter(json_decode((string) file_get_contents(__DIR__.'/eva-questions.json'), true), fn ($t) => empty($t['answered']) && ($hands || empty($t['does'])) && (empty($t['web']) || EvaVoice::web($u))));
usort($all, fn ($a, $b) => isset($a['web']) <=> isset($b['web'])); // web look-ups last, so a refused search can't stop the other jobs
$began = microtime(true); $spoken = []; // each spoken answer is made once and used again
foreach ($all as $i => $t) {
    if (microtime(true) - $began > 500) { echo 'stopped for time after '.$i." questions\n"; break; }
    $tries = 0;
    ask:
    $first = '';
    [$said, $shown, $why, $w, $did, $screen, $web, $used] = ['', [], '', null, [], ['error' => 'No page is open. Use open_page first.'], ['asked' => [], 'from' => [], 'buttons' => false], 0];
    // A recorded job runs as most shops are set up: without the web search, which only the test shop has.
    $pos = isset($t['open']) ? new PretendPos($t) : null; $early = null; $asked = false;
    $with = $setup; if ($pos) $with['tools'] = array_values(array_filter($with['tools'], fn ($x) => !isset($x['googleSearch'])));
    if (empty($argv[2])) sleep(8); // the free allowance is counted by the minute
    try {
        $sound = !empty($t['spoken']) ? $speak($t['q']) : ''; $heard = '';
        if ($sound !== '' && !empty($t['then']) && !isset($spoken[$t['then']])) { if (empty($argv[2])) sleep(5); $spoken[$t['then']] = $speak($t['then']); }
        if ($sound !== '' && empty($argv[2])) sleep(5);
        $w = new Wire($at, $key); // a fresh call each time, so one answer can't help the next
        $w->send(['setup' => $with]);
        do { $m = $w->next(); } while (!isset($m['setupComplete']));
        if ($sound !== '') {
            $talk($w, $sound);
        } else $w->send(['realtimeInput' => ['text' => $t['q']]]);
        $then = $t['then'] ?? null; $first = '';
        for ($end = microtime(true) + 60; microtime(true) < $end;) {
            $m = $w->next();
            if (isset($m['toolCall'])) {
                $r = [];
                foreach ($m['toolCall']['functionCalls'] ?? [] as $f) {
                    if ($pos) {
                        $a = $f['args'] ?? [];
                        $n = count($pos->did);
                        $did[] = $f['name'].':'.match ($f['name']) { 'open_page' => ($a['page'] ?? '').(isset($a['search']) ? ' ['.$a['search'].']' : ''), 'fill' => implode(',', array_map(fn ($x) => ($x['field'] ?? '').'='.($x['value'] ?? ''), $a['fields'] ?? [])).(isset($a['near']) ? ' @ '.$a['near'] : ''), 'press' => ($a['button'] ?? '#'.($a['number'] ?? '')).(trim((string) ($a['agreed'] ?? '')) !== '' ? ' [agreed]' : ''), 'go_ahead' => empty($a['yes']) ? 'no' : 'yes', default => '' };
                        if ($f['name'] === 'open_page') $shown[] = $a['page'] ?? '?';
                        $r[] = ['id' => $f['id'] ?? null, 'name' => $f['name'], 'response' => $pos->run($f['name'], $a)];
                        if (count($pos->did) > $n) { $did[] = 'SAVED:'.end($pos->did); $early ??= $first.' '.$said; }
                        continue;
                    }
                    if ($hands) {
                        // A pretend POS: it answers as the browser would, from the screens written in the job.
                        $a = $f['args'] ?? [];
                        $did[] = $f['name'].':'.match ($f['name']) { 'open_page' => $a['page'] ?? '', 'fill' => implode(',', array_map(fn ($x) => ($x['field'] ?? '').'='.($x['value'] ?? ''), $a['fields'] ?? [])).(isset($a['near']) ? ' @ '.$a['near'] : ''), 'press' => $a['button'] ?? '#'.($a['number'] ?? ''), default => '' };
                        if ($f['name'] === 'open_page') { $shown[] = $a['page'] ?? '?'; $screen = $t['screens'][$a['page'] ?? ''] ?? ['page' => $a['page'] ?? '', 'fields' => [], 'buttons' => []]; }
                        $r[] = ['id' => $f['id'] ?? null, 'name' => $f['name'], 'response' => match (true) {
                            $f['name'] === 'open_page' && !in_array($a['page'] ?? '', $pages, true) => ['error' => 'There is no page with that name in the page list.'],
                            $f['name'] === 'fill' && !empty($t['prices']) => ['set' => array_column($a['fields'] ?? [], 'field'), 'saved' => 'Saved already. Say the price back in a few words, then go on to the next one.'],
                            $f['name'] === 'fill' => ['set' => array_column($a['fields'] ?? [], 'field')] + ($screen = array_reduce(array_column($a['fields'] ?? [], 'field'), fn ($c, $x) => $t['found'][$x] ?? $c, $screen)),
                            $f['name'] === 'press' && in_array($a['button'] ?? '', $t['saves'] ?? [], true) => ['waiting' => 'Nothing is saved yet. A card is on their screen with Yes and No. Say in a few words what will happen and ask them to tap Yes. A spoken yes does not count. You will be told when they tap.'],
                            $f['name'] === 'press' => ['pressed' => true] + ($screen = $t['after'][$a['button'] ?? ''] ?? $t['after'][preg_replace('/ £.*/', '', mb_strtolower($a['button'] ?? ''))] ?? $screen),
                            default => $screen,
                        }];
                        continue;
                    }
                    $plain = fn ($x) => trim(preg_replace('/[^a-z0-9]+/', ' ', str_replace('&', 'and', strtolower((string) $x))));
                    $ok = in_array($plain($f['args']['page'] ?? ''), array_map($plain, $pages), true);
                    $shown[] = ($f['args']['page'] ?? '?').(isset($f['args']['search']) ? ' ['.$f['args']['search'].']' : '').($ok ? '' : ' (NOT A PAGE)');
                    $r[] = ['id' => $f['id'] ?? null, 'name' => $f['name'], 'response' => $ok ? ['result' => 'The button is on their screen now.'] : ['error' => 'There is no page with that name in the page list.']];
                }
                $w->send(['toolResponse' => ['functionResponses' => $r]]);
            }
            if ($g = $m['serverContent']['groundingMetadata'] ?? null) $web = ['asked' => array_values(array_unique([...$web['asked'], ...$g['webSearchQueries'] ?? []])),
                'from' => array_values(array_unique([...$web['from'], ...array_map(fn ($c) => $c['web']['title'] ?? '?', $g['groundingChunks'] ?? [])])), 'buttons' => $web['buttons'] || !empty($g['searchEntryPoint']['renderedContent'])];
            $used = max($used, (int) ($m['usageMetadata']['totalTokenCount'] ?? 0));
            $said .= $m['serverContent']['outputTranscription']['text'] ?? '';
            $heard .= $m['serverContent']['inputTranscription']['text'] ?? '';
            if (!empty($m['serverContent']['turnComplete']) && trim($said) !== '') {
                // Some jobs only answer her if she asked and nothing is saved yet.
                if ($then === null || (!empty($t['then_if_asked']) && ($early !== null || !str_contains($said, '?')))) break;
                $asked = true; $did[] = 'THEY SAID YES'.($sound !== '' ? ' out loud' : '');
                [$first, $said] = [trim($said), ''];
                if ($sound !== '') { $heard .= ' / '; $talk($w, $spoken[$then]); } else $w->send(['realtimeInput' => ['text' => $then]]);
                $then = null;
            }
        }
    } catch (Throwable $e) { $why = str_replace($key, '***', $e->getMessage()); }
    $w?->bye();
    if (str_contains($why, 'quota')) {
        if (!$tries++) { sleep(60); goto ask; }
        echo 'stopped at question '.($i + 1).": Google's free allowance is used up for now\n";
        echo '     Google said: '.mb_substr($why, 0, 300)."\n";
        // Is it her daily allowance, or the web search? The same call once more without the search.
        if (EvaVoice::web($u)) {
            $plain = $setup; $plain['tools'] = array_values(array_filter($plain['tools'], fn ($x) => !isset($x['googleSearch'])));
            try {
                $w = new Wire($at, $key); $w->send(['setup' => $plain]); $said = '';
                do { $m = $w->next(); } while (!isset($m['setupComplete']));
                $w->send(['realtimeInput' => ['text' => 'Say hello in one short sentence.']]);
                do { $m = $w->next(); $said .= $m['serverContent']['outputTranscription']['text'] ?? ''; } while (empty($m['serverContent']['turnComplete']));
                $w->bye(); echo "     without the web search she answers: $said\n";
            } catch (Throwable $e) { echo '     without the web search too: '.mb_substr(str_replace($key, '***', $e->getMessage()), 0, 300)."\n"; }
        }
        break;
    }
    if ($pos && $early === null) $early = $first.' '.$said;
    $low = str_replace('’', "'", mb_strtolower($said));
    if ($why === '') {
        if (!array_filter($t['any'], fn ($x) => str_contains($low, str_replace('’', "'", mb_strtolower($x))))) $why = 'expected words missing';
        // In a recorded job: words that must not come at any point, words that must not come before it is saved, and words needed before the yes.
        $flat = fn ($x) => str_replace('’', "'", mb_strtolower((string) $x));
        foreach ($t['never_at_all'] ?? [] as $x) if (preg_match('~'.$x.'~iu', $flat($first.' '.$said))) $why = "said \"$x\"";
        foreach ($t['never_before_saved'] ?? [] as $x) if (preg_match('~'.$x.'~iu', $flat($early))) $why = "said \"$x\" before it was saved";
        foreach ($t['first_says'] ?? [] as $x) if (!preg_match('~'.$x.'~iu', $flat($first))) $why = "did not say \"$x\" before the yes";
        if (!empty($t['asks_once']) && preg_match('~\?|shall i~iu', $flat($said))) $why = 'asked again after the yes';
        // Jobs: each step must have happened, in this order.
        $at_ = 0;
        foreach ($t['does'] ?? [] as $x) { while ($at_ < count($did) && !preg_match('~'.$x.'~iu', $did[$at_])) $at_++; if ($at_++ >= count($did)) { $why = "did not do $x"; break; } }
        foreach ($t['never_does'] ?? [] as $x) if (preg_grep('~'.$x.'~iu', $did)) $why = "did $x";
        foreach ($t['never'] as $x) if (str_contains($low, mb_strtolower($x))) $why = "said \"$x\"";
        if ($t['page'] && !preg_match('/('.$t['page'].')/i', implode(' ', $shown))) $why = trim($why.' no button for '.$t['page']);
        if (isset($t['web']) && $t['web'] !== ($web['asked'] || $web['from'])) $why = trim($why.($t['web'] ? ' did not search the web' : ' searched the web'));
        if (str_contains(implode(' ', $shown), 'NOT A PAGE')) $why = trim($why.' wrong page name');
    }
    $good += $why === '' ? 1 : 0;
    echo ($why === '' ? 'ok   ' : "MISS ($why) ").($i + 1).'. '.$t['q'].(!empty($t['spoken']) ? ' [spoken; she heard: '.trim($heard).']' : '').(!empty($t['then']) && $first !== '' ? "\n     Eva: $first\n     then: ".$t['then'] : '')."\n     Eva: ".trim(preg_replace('/\s+/', ' ', $said)).($did ? "\n     did: ".implode(' | ', $did) : '').($shown ? "\n     button: ".implode(', ', $shown) : '').($web['asked'] || $web['from'] ? "\n     web: ".implode(' | ', $web['asked']).' <- '.implode(', ', $web['from']).($web['buttons'] ? ' [Google buttons came]' : ' [no Google buttons]') : '').($used ? "\n     tokens: $used" : '')."\n";
}
echo "RESULT $good of ".count($all).' | calls used '.min(Wire::$calls, Wire::MOST)."\n";
