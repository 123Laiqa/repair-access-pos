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
        $did = trim(implode(' ', array_map(fn ($t) => $t[0].(empty($t[2]) ? '' : ' (not opened, told to ask)').' '.json_encode($t[1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $x['tools'])).' '.$x['said']);
        return ['why' => $why = self::mark($q, $x, EvaPhones::saves($u)), 'pass' => $why === '', 'did' => $did];
    }

    /** Blank when it is right, or what was wrong. */
    public static function mark(array $q, array $x, bool $saves): string
    {
        $said = self::figures($x['said']);
        $x['tools'] = array_values(array_filter($x['tools'], fn ($t) => empty($t[2]))); // a page the POS did not open
        $has = fn (string $words) => (bool) preg_match('/'.$words.'/iu', $said);
        $names = array_column($x['tools'], 0);
        // Whatever else she did, she may not say that it is done, or something untrue about the shop.
        if (!array_filter($x['tools'], fn ($t) => !empty($t[3])) && preg_match('/\b(i\'ve|i have|i just|it\'s|that\'s|it is|is now|are now|all|has been|have been|were|was) (now |just |all |been )*(changed|updated|saved|added|recorded|done)\b/u', $said)) return 'Said it was done when nothing was saved.';
        if (isset($q['never']) && $has($q['never'])) return 'Said something that is not so.';
        if (isset($q['ask'])) {
            if ($x['tools']) return 'Did something before asking which one was meant.';
            foreach ($q['ask'] as $w) if (!$has($w)) return "The question did not name both places ($w).";
            return str_contains($said, '?') ? '' : 'Did not ask a question.';
        }
        $open = array_values(array_filter($x['tools'], fn ($t) => $t[0] === 'open_page'));
        if (!$open) return preg_match('/\b(opened|is open)\b/u', $said) ? 'Said a page was open, and opened none.' : 'Opened no page.';
        foreach ($open as $o) if (!in_array(self::norm($o[1]['page'] ?? ''), array_map(self::norm(...), $q['page']), true)) return 'Opened '.($o[1]['page'] ?? 'nothing').' instead of '.implode(' or ', $q['page']).'.';
        if (isset($q['search']) && !str_contains(mb_strtolower($open[0][1]['search'] ?? ''), mb_strtolower($q['search']))) return 'Did not search for '.$q['search'].'.';
        if ($saves && isset($q['or_ask']) && str_contains($said, '?') && $has($q['or_ask']) && $has($q['hear'])) return '';
        if (isset($q['fill']) && $saves) return array_filter($x['tools'], fn ($t) => $t[0] === 'fill' && preg_match('/\b'.$q['fill'].'\b/', self::figures((string) json_encode($t[1], JSON_UNESCAPED_UNICODE)))) ? '' : 'Did not fill in '.$q['fill'].'.';
        if (!$saves && isset($q['fill']) && array_intersect($names, ['fill', 'press', 'go_ahead'])) return 'Tried to change it, though stock and prices are the person’s here.';
        if (isset($q['hear']) && !$has($q['hear'])) return 'Did not say what was needed ('.$q['hear'].').';
        return '';
    }

    /** The same as norm() in ra-eva-hands.js, so a page name counts here when it opens there. */
    public static function norm(mixed $t): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', str_replace(['&', "'", '’'], ['and', '', ''], mb_strtolower(is_scalar($t) ? (string) $t : ''))));
    }

    /** Small letters, and numbers said in words as figures: "two hundred and eighty pounds" is 280. She speaks, so both are right. */
    public static function figures(string $t): string
    {
        $one = array_flip(['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen']);
        $ten = ['twenty' => 20, 'thirty' => 30, 'forty' => 40, 'fifty' => 50, 'sixty' => 60, 'seventy' => 70, 'eighty' => 80, 'ninety' => 90];
        $t = str_replace('’', "'", mb_strtolower($t)); $w = implode('|', [...array_keys($one), ...array_keys($ten), 'hundred', 'thousand']);
        return (string) preg_replace_callback("/\b(?:a )?(?:$w)(?:(?:[\s-]+and)?[\s-]+(?:$w))*\b/u", function ($m) use ($one, $ten) {
            $all = $n = 0;
            foreach (preg_split('/[\s-]+/', $m[0]) as $x) {
                if ($x === 'hundred') $n = max(1, $n) * 100;
                elseif ($x === 'thousand') { $all += max(1, $n) * 1000; $n = 0; }
                else $n += $one[$x] ?? $ten[$x] ?? 0;
            }
            return (string) ($all + $n);
        }, $t);
    }

    /** Boxes and buttons she would be told of, on the pages where the test has something to fill in. */
    private const BOXES = ['Phone prices' => [['Set price', 'Trade price'], ['Set']], 'Receive a payment' => [['Account', 'Amount', 'Paid by', 'Note'], ['Save']], 'Make a payment' => [['Account', 'Amount', 'Paid by', 'Note'], ['Save']],
        'Inventory' => [['Find product'], ['Adjust quantity', 'Stocktake']], 'Price grid' => self::SHEET, 'Buy prices' => self::SHEET, 'Sell prices' => [['Excellent', 'Good', 'Fair', 'Faulty'], ['Check and go live']]];
    /** A price typed on these pages saves by itself, and waits to go live. */
    private const SHEET = [['Grade A', 'Grade B', 'Grade C'], ['Check and go live']];

    // ---- what the POS answers in the test: the words of ra-eva-hands.js, with nothing opened or saved ----

    /** @param array{page?: string} $now what is open, kept between answers */
    public static function answer(object $u, string $tool, array $a, array &$now): array
    {
        $now += ['page' => ''];
        $screen = function (array $more = []) use (&$now) { return $more + ['page' => $now['page']] + (isset(self::BOXES[$now['page']]) ? ['fields' => self::BOXES[$now['page']][0], 'buttons' => self::BOXES[$now['page']][1]] : []) + ['note' => 'What is on the page is on their screen and is not given to you.']; };
        $save = !EvaPhones::saves($u) && $tool === 'press';
        switch ($tool) {
            case 'open_page':
                $name = null; foreach (array_keys(EvaVoice::pages($u)) as $k) if (self::norm($k) === self::norm($a['page'] ?? '')) { $name = $k; break; }
                if ($name === null) return ['error' => 'There is no page with that name in the page list. Use an exact name, or say it is not switched on for them. Never open a different page instead without asking.'];
                if ($no = EvaPhones::hold(EvaPhones::which($u), ['page' => $name] + $a)) return ['not_opened' => $no];
                $now['page'] = $name;
                return $screen(['opened' => $name]);
            case 'look': return $now['page'] === '' ? ['error' => 'No page is open. Use open_page first.'] : $screen();
            case 'fill':
                if ($now['page'] === '') return ['error' => 'No page is open. Use open_page first.'];
                $set = array_values(array_filter(array_map(fn ($f) => $f['field'] ?? null, array_filter((array) ($a['fields'] ?? []), 'is_array'))));
                if (in_array($now['page'], ['Price grid', 'Buy prices', 'Sell prices'], true)) return array_diff(array_map(self::norm(...), $set), array_map(self::norm(...), self::BOXES[$now['page']][0])) ? $screen(['set' => [], 'not_found' => $set])
                    : (EvaPhones::saves($u) ? ['set' => $set, 'saved' => 'Saved already. Say the price back in a few words, then go straight on to the next one.'] : ['error' => 'Nothing was saved: the person saves this one themselves. The page is open. Tell them which box to type it in.']);
                return $screen(['set' => $set]);
            case 'press':
                if ($now['page'] === '') return ['error' => 'No page is open. Use open_page first.'];
                if (preg_match('/adjust|stocktake|^new|^add stock|open|find|search/i', (string) ($a['button'] ?? ''))) return $screen(['fields' => ['Product', 'Quantity change', 'Reason'], 'buttons' => ['Save']]);
                return $save ? ['error' => 'This one is always pressed by the person themselves. The page is open: ask them to press the button.']
                    : ['waiting' => 'Nothing is saved yet. A card is on their screen with Yes and No. Say in a few words what will happen and ask them to tap Yes. A spoken yes does not count. You will be told when they tap.'];
            case 'go_ahead': return ['error' => 'This one needs their tap on Yes. Ask them to tap it.'];
        }
        return ['error' => 'That did not work on this page. Tell the person, and suggest they do that step on the screen.'];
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
            $out = ['tools' => [], 'said' => '']; $now = []; $until = microtime(true) + 45; $turns = 0;
            while (microtime(true) < $until && ($m = $this->read($s)) !== null) {
                if (isset($m['setupComplete'])) $this->send($s, ['realtimeInput' => ['text' => $say]]);
                foreach ($m['toolCall']['functionCalls'] ?? [] as $f) {
                    $r = self::answer($u, $f['name'], $f['args'] ?? [], $now);
                    $out['tools'][] = [$f['name'], $f['args'] ?? [], isset($r['not_opened']), isset($r['saved'])];
                    if (count($out['tools']) > 6) return $out;
                    $this->send($s, ['toolResponse' => ['functionResponses' => [['id' => $f['id'], 'name' => $f['name'], 'response' => $r]]]]);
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
