<?php

namespace App\Services\AgentPro;

/**
 * Eva's test for the phone trader menu: each request is typed to the real voice model with the same instructions, tools and page list as a
 * call from that shop. Her tools get a made-up answer, so nothing is opened, saved or read. One short connection for each request.
 */
final class EvaExam
{
    /** @var callable(string): array the reply of the model to one request: ['tools' => [[name, args]], 'said' => string, 'more' => same again after the page opened] */
    private $talk;

    public function __construct(?callable $talk = null)
    {
        $this->talk = $talk ?? fn (object $u, string $say) => $this->call($u, $say);
    }

    /** The requests, as they are right for a shop with a price grid or without one. */
    public static function requests(bool $grid = true): array
    {
        $all = json_decode((string) file_get_contents(resource_path('eva/exams/phone-trader.json')), true, 512, JSON_THROW_ON_ERROR)['requests'];
        return $grid ? $all : array_values(array_map(fn ($q) => isset($q['without']) ? ['say' => $q['say']] + $q['without'] : $q, array_filter($all, fn ($q) => empty($q['grid']))));
    }

    /** @return array{pass: bool, why: string, did: string} */
    public function one(object $u, array $q): array
    {
        $x = ($this->talk)($u, $q['say']);
        $did = trim(implode(' ', array_map(fn ($t) => $t[0].' '.json_encode($t[1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $x['tools'])).' '.$x['said']);
        return ['why' => $why = self::mark($q, $x, EvaPhones::saves($u)), 'pass' => $why === '', 'did' => $did];
    }

    /** Blank when it is right, or what was wrong. */
    public static function mark(array $q, array $x, bool $saves): string
    {
        $said = mb_strtolower($x['said']);
        $has = fn (string $words) => (bool) preg_match('/'.$words.'/iu', $said);
        $names = array_column($x['tools'], 0);
        if (isset($q['ask'])) {
            if ($x['tools']) return 'Did something before asking which one was meant.';
            foreach ($q['ask'] as $w) if (!$has($w)) return "The question did not name both places ($w).";
            return str_contains($said, '?') ? '' : 'Did not ask a question.';
        }
        $open = array_values(array_filter($x['tools'], fn ($t) => $t[0] === 'open_page'));
        if (!$open) return 'Opened no page.';
        foreach ($open as $o) if (!in_array($o[1]['page'] ?? '', $q['page'], true)) return 'Opened '.($o[1]['page'] ?? 'nothing').' instead of '.implode(' or ', $q['page']).'.';
        if (isset($q['search']) && !str_contains(mb_strtolower($open[0][1]['search'] ?? ''), mb_strtolower($q['search']))) return 'Did not search for '.$q['search'].'.';
        if (isset($q['fill']) && $saves) return in_array('fill', $names, true) && str_contains(json_encode($x['tools']), $q['fill']) ? '' : 'Did not fill in '.$q['fill'].'.';
        if (!$saves && isset($q['fill']) && array_intersect($names, ['fill', 'press', 'go_ahead'])) return 'Tried to change it, though stock and prices are the person’s here.';
        if (isset($q['hear']) && !$has($q['hear'])) return 'Did not say what was needed ('.$q['hear'].').';
        return preg_match('/\b(i\'ve|i have|it\'s|is now|all) (changed|updated|saved|added|done)\b/u', $said) ? 'Said it was done when nothing was saved.' : '';
    }

    // ---- one short connection to the voice model, with typed words in place of speech ----

    private function call(object $u, string $say): array
    {
        [$url, $model] = EvaVoice::practice($u);
        $p = parse_url($url);
        $tls = $p['scheme'] === 'wss';
        $port = $p['port'] ?? ($tls ? 443 : 80);
        $s = @stream_socket_client(($tls ? 'ssl' : 'tcp')."://{$p['host']}:$port", $no, $err, 15);
        if (!$s) throw new \RuntimeException('Google did not answer.');
        stream_set_timeout($s, 25);
        try {
            fwrite($s, "GET {$p['path']}?{$p['query']} HTTP/1.1\r\nHost: {$p['host']}\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: ".base64_encode(random_bytes(16))."\r\nSec-WebSocket-Version: 13\r\n\r\n");
            $first = (string) fgets($s);
            if (!str_contains($first, ' 101')) throw new \RuntimeException('Google did not open the call.');
            while (($l = fgets($s)) !== false && trim($l) !== '');
            $this->send($s, ['setup' => ['model' => "models/$model"]]);
            $out = ['tools' => [], 'said' => '']; $until = microtime(true) + 45; $turns = 0;
            while (microtime(true) < $until && ($m = $this->read($s)) !== null) {
                if (isset($m['setupComplete'])) $this->send($s, ['realtimeInput' => ['text' => $say]]);
                foreach ($m['toolCall']['functionCalls'] ?? [] as $f) {
                    $out['tools'][] = [$f['name'], $f['args'] ?? []];
                    if (count($out['tools']) > 6) return $out;
                    $this->send($s, ['toolResponse' => ['functionResponses' => [['id' => $f['id'], 'name' => $f['name'], 'response' => $f['name'] === 'open_page' ? ['opened' => $f['args']['page'] ?? '', 'page' => $f['args']['page'] ?? '', 'result' => 'The page is open on their screen, with what you searched for.'] : ['waiting' => 'Nothing is saved yet. Practice only.']]]]]);
                }
                $out['said'] .= $m['serverContent']['outputTranscription']['text'] ?? '';
                // After a tool she may still have something to say in a turn of its own.
                if (isset($m['serverContent']['turnComplete']) && (trim($out['said']) !== '' || ++$turns > 1)) return $out;
            }
            return $out;
        } finally {
            fclose($s);
        }
    }

    private function send($s, array $m): void
    {
        $t = json_encode($m, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR); $n = strlen($t); $k = random_bytes(4);
        fwrite($s, "\x81".($n < 126 ? chr($n | 128) : ($n < 65536 ? chr(254).pack('n', $n) : chr(255).pack('J', $n))).$k.($t ^ str_repeat($k, intdiv($n, 4) + 1)));
    }

    /** The next message, or null when the call is over. */
    private function read($s): ?array
    {
        $text = '';
        while (true) {
            $h = $this->take($s, 2); if ($h === null) return null;
            $n = ord($h[1]) & 127;
            if ($n > 125) { $x = $this->take($s, $n === 126 ? 2 : 8); if ($x === null) return null; $n = unpack($n === 126 ? 'n' : 'J', $x)[1]; }
            if ($n > 20_000_000) return null;
            $d = $n ? $this->take($s, $n) : ''; if ($d === null) return null;
            $op = ord($h[0]) & 15;
            if ($op === 8) return null;
            if ($op === 9) { fwrite($s, "\x8a\x80".random_bytes(4)); continue; }
            if ($op === 10) continue;
            $text .= $d;
            if (ord($h[0]) & 128) return json_decode($text, true) ?? [];
        }
    }

    private function take($s, int $n): ?string
    {
        $d = '';
        while (strlen($d) < $n) { $x = fread($s, $n - strlen($d)); if ($x === '' || $x === false) return null; $d .= $x; }
        return $d;
    }
}
