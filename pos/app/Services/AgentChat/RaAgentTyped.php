<?php

namespace App\Services\AgentChat;

use App\Models\User;
use App\Services\AgentPro\{AgentProSettings, EvaCost, EvaHands, EvaPhones, EvaVoice};
use App\Services\{RaPlatformAccounts, RaPosGuide, RaSupportAnswers};
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{Cache, Crypt, DB, Http};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Typing to the Repair Agent does real jobs, like a call with Eva (owner, 30 Dec 2026). Google's text AI reads the message with Eva's own guide,
 * rules and tools; her hands in the browser (public/js/ra-eva-hands.js) open and fill in the pages, so what needs a tap still needs it. Each
 * step goes browser, POS, Google: the key and the conversation stay on the server, and customer details are hidden first (RaAgentMask).
 */
final class RaAgentTyped
{
    private const GO = '/\b(go ahead|do it|save (it|them|this|that|all|both|now)|book (it|him|her|them|this|that)( in)?|confirm( it)?|put (it|them) live|make it live)\b/u';
    /** Yes, as people in UK repair shops type it. A word that isn't here only means the card on the screen gets a tap instead. */
    private const YES = '/(^|[^\p{L}])(yes|yess+|yeah?|yea|yep|yup|ye|ya|y|ok|okay|okey|k|sure|correct|right|perfect|great|good|fine|please do|go on|save|confirm|han|haan|haanji|hanji|ha|ji|jee|jee han|theek|thik|theek hai|thik hai|kar do|kardo|tak|dobrze|da|si|sí|oui|sim|evet|tamam|naam|aywa|aiwa|po|igen|جی|ہاں|ٹھیک|نعم|हाँ|हां|जी|ਹਾਂ|ਜੀ|হ্যাঁ)([^\p{L}]|$)/iu';
    private const NO = '/\b(no|nope|nah|not|dont|don t|wait|stop|cancel|wrong|change|nahi|nahin|nie|instead)\b/u';

    /** Is this shop named for it? Its pages then stay in AI view, whether or not Google can be used. */
    public static function on(?User $u): bool
    {
        return $u !== null && RaAgentChat::for($u) && (EvaVoice::named((string) config('ra_agent_typed.shops'), (int) $u->ra_shop_id) || RaAgentTrial::named((int) $u->ra_shop_id));
    }

    /** What stops it, in words for the person, or null when it can work. */
    public static function blocked(User $u): ?string
    {
        if (!EvaHands::on($u) || !EvaVoice::hasKey()) return 'Google\'s AI is not switched on for this shop yet';
        $spent = (int) DB::table('ra_agent_pro_use')->where('ra_shop_id', $u->ra_shop_id)->where('day', '>=', now()->startOfMonth()->toDateString())->sum('cost_micropence');
        return $spent >= (int) AgentProSettings::all()['month_cap_pence'] * 1000000 ? 'This shop has reached its Google AI limit for the month' : null;
    }

    // ---------------------------------------------------------------- a new message

    /** @param array{page?: ?string, waiting?: bool} $screen @return array{0: ?string, 1: ?array} an address to open, and what the browser does next */
    public static function send(User $u, object $t, string $body, array $screen = []): array
    {
        EvaHands::$typing = true;
        try { return self::begin($u, $t, $body, $screen); } finally { EvaHands::$typing = false; }
    }

    private static function begin(User $u, object $t, string $body, array $screen): array
    {
        if ($say = RaAgentTrial::upgrade($u, $body)) { RaAgentChat::answer($t, $say, \App\Services\RaBankTransfer::offer($u) ? ['type' => 'plans'] : null); return [null, null]; }
        if ($r = self::card($u, $body)) { RaAgentChat::answer($t, (string) $r[0], $r[1]); return [$r[2] ?? null, null]; }
        if ($why = self::blocked($u)) return [self::without($u, $t, $body, $why), null];
        if ($why = RaAgentTrial::take((int) $u->ra_shop_id)) { $go = self::without($u, $t, $body, $why); RaAgentTrial::offer($u, $t); return [$go, null]; }
        $mask = new RaAgentMask((int) $u->ra_shop_id);
        $contents = []; $asked = $named = false;
        $rows = DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->orderByDesc('id')->limit((int) config('ra_agent_typed.history') + 1)->get(['sender', 'body'])->reverse()->values();
        $last = $rows->count() - 1;
        foreach ($rows as $k => $m) {
            if ($k < $last && $m->sender !== 'shop') $asked = str_contains($m->body, '?');
            $text = mb_substr((string) $m->body, 0, $k === $last ? 4000 : 1500);
            $text = $mask->hide($m->sender === 'shop' && $named ? $mask->named($text) : $text);
            $named = $m->sender !== 'shop' && preg_match('/\bnames?\b/i', (string) $m->body); // they were just asked for one
            if ($k === $last) $text .= self::screen($u, $t, $screen);
            $role = $m->sender === 'shop' ? 'user' : 'model';
            // Google wants the person first, and the two taking turns.
            if (!$contents && $role === 'model') continue;
            if ($contents && end($contents)['role'] === $role) $contents[count($contents) - 1]['parts'][0]['text'] .= "\n".$text;
            else $contents[] = ['role' => $role, 'parts' => [['text' => $text]]];
        }
        return self::run($u, $t, ['id' => (string) Str::uuid(), 'user' => (int) $u->id, 'shop' => (int) $u->ra_shop_id, 'thread' => (int) $t->id, 'said' => $body, 'asked' => $asked || !empty($screen['waiting']) || RaAgentJobs::waiting($u, (int) $t->id) !== null || (RaAgentTables::on($u) && RaAgentTables::waiting($u) !== null),
            'contents' => $contents, 'map' => $mask->map, 'steps' => 0, 'again' => 0, 'first' => $body, 'wait' => $wait = !empty($screen['waiting']) || RaAgentJobs::waiting($u, (int) $t->id) !== null, 'card' => null, 'extra' => null, 'taps' => $wait ? 1 : 0, 'pending' => null]);
    }

    /** What is beside the chat now. Only the page's own name, never what is on it. */
    private static function screen(User $u, object $t, array $screen): string
    {
        $path = (string) parse_url((string) ($screen['page'] ?? ''), PHP_URL_PATH);
        $name = $path === '' ? null : (collect(EvaVoice::pages($u))->search(fn ($p) => parse_url($p['url'], PHP_URL_PATH) === $path) ?: 'a POS page');
        $say = array_filter([$name ? "Open beside the chat: $name. Use look before you work on it." : null, !empty($screen['waiting']) ? 'A card with Yes and No from the open page is waiting on the screen: if they agree, call go_ahead. If they tell you something new instead, such as the cash they were given, call fill with just that box: the card comes back with it. Do not start the job again, and ask them to tap Yes.' : null,
            $path === route('ra.fast_repair', [], false) && preg_grep('/^book_repair /', self::did(['thread' => (int) $t->id])) ? 'The booking is filled in there already, so do not call book_repair again for it. When they say yes to booking it, press Next until "Confirm booking" shows, then press that with agreed.' : null,
            ($did = self::did(['thread' => (int) $t->id])) ? 'What you did in this chat so far, oldest first: '.implode('; ', $did).'. Carry on from there and never do a saved step again.' : null,
            RaAgentTables::on($u) && ($w = RaAgentTables::waiting($u)) ? 'The price card for '.$w['name'].' waits on the screen: if they agree, call change_price with only agreed.' : null,
            RaAgentJobs::waiting($u, (int) $t->id) ? 'The card from price_job is waiting on the screen: if they agree, call price_job with agreed and no items.' : null, RaAgentFiles::note($u, (int) $t->id)]);
        return $say ? "\n(From the POS, not from the person: ".implode(' ', $say).')' : '';
    }

    /** Things that need no thinking: the first buttons, the report button and the two views. */
    private static function card(User $u, string $body): ?array
    {
        $low = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($body)));
        if (str_starts_with(trim($body), RaAgentChat::REPORT) || in_array($low, ['load my stock', 'make a video', 'connect facebook', 'my usage'], true) || preg_match('/^make (me )?a banner\b/', $low)
            || preg_match('/^(please |can you |could you |i want |i want to |take me |take me to |go |go to |go back |go back to |back to |to |open |switch |switch to |change to |use |the |show |show me )*(classic|normal|old|ai) view( please| pls)?$/', $low)) return RaAgentChat::reply($u, $body);
        return null;
    }

    // ---------------------------------------------------------------- the browser's answer, or a tap on a card

    /** @param list<array> $results @return array{0: object, 1: ?string, 2: ?array} the chat, an address to open and the next step */
    public static function step(User $u, string $id, ?array $results, ?string $told, bool $stop): array
    {
        EvaHands::$typing = true;
        try { return self::next($u, $id, $results, $told, $stop); } finally { EvaHands::$typing = false; }
    }

    private static function next(User $u, string $id, ?array $results, ?string $told, bool $stop): array
    {
        $kept = Cache::pull("agent-typed:$id");
        $s = $kept ? json_decode(Crypt::decryptString($kept), true) : null;
        abort_unless($s && $s['user'] === (int) $u->id && $s['shop'] === (int) $u->ra_shop_id && self::on($u), 409, 'That job has ended. Ask me again.');
        $t = RaAgentChat::chat($u, $s['thread']);
        if ($stop) { RaAgentChat::answer($t, 'Stopped. What I had saved before that stays saved.'); return [$t, null, null]; }
        $mask = new RaAgentMask($s['shop'], $s['map']);
        if ($s['pending'] === null) { // finished before: only a tap on its card carries on
            abort_unless($told !== null && $s['taps'] > 0, 409, 'That job has ended. Ask me again.');
            $s['ran'] = true; self::noted($s['thread'], $s['proof'] = (bool) preg_match('/carried it out|It is all saved/', $told));
            $s['taps']--; $s['wait'] = false; $s['said'] = ''; $s['asked'] = false; $s['steps'] = 0; $s['card'] = $s['extra'] = null;
            $s['contents'][] = ['role' => 'user', 'parts' => [['text' => '(From the POS, not from the person: '.self::short($mask->hide($told, false)).')']]];
        } else {
            $n = count(array_filter($s['pending'], fn ($p) => !isset($p['done'])));
            if (!is_array($results) || count($results) !== $n) throw ValidationException::withMessages(['results' => 'Something went wrong with that step. Ask me again.']);
            foreach ($s['pending'] as &$p) if (!isset($p['done'])) {
                $r = array_shift($results); $r = is_array($r) ? $r : ['error' => 'No answer from the page.'];
                if (isset($r['waiting'])) $s['taps'] = max(1, $s['taps']);
                // A press that saved nothing is not a job done, whatever it was called: some buttons only go to the next step or ask one more thing.
                if (in_array($p['name'], ['press', 'go_ahead'], true) && !array_intersect_key($r, ['saved' => 1, 'waiting' => 1, 'error' => 1, 'choose' => 1])) $r = ['nothing_saved' => 'This press saved nothing. Look at the buttons and boxes now on the page and finish the job. Do not say it is booked, saved or done.'] + $r;
                if (!empty($s['book']) && in_array('Book without it', (array) ($r['buttons'] ?? []), true)) $r = ['do_next' => 'The person said yes to the booking and gave no IMEI. Do not ask about it: press "Book without it" now.'] + $r;
                $r = $p['with'] + $r; $words = $mask->hide(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), false);
                $p['done'] = mb_strlen($words) > 14000 ? ['result' => self::short($words)] : (json_decode($words, true) ?? ['result' => self::short($words)]);
            }
            unset($p);
            self::answered($s);
        }
        $s['map'] = $mask->map;
        if (self::blocked($u)) { RaAgentChat::answer($t, 'Google\'s AI has just been switched off or reached its limit, so I had to stop part way. Anything already saved stays saved, and you can finish it yourself on the page.'); return [$t, null, null]; }
        return [$t, ...self::run($u, $t, $s)];
    }

    private static function short(string $t): string
    {
        return mb_strlen($t) > 14000 ? mb_substr($t, 0, 14000).' (cut short)' : $t;
    }

    private static function keep(array $s): void
    {
        Cache::put("agent-typed:{$s['id']}", Crypt::encryptString(json_encode($s, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)), now()->addMinutes((int) config('ra_agent_typed.job_minutes')));
    }

    /** The chat's own words don't say which steps were really carried out, so the last few are kept for its next message. */
    private static function did(array $s): array
    {
        return (array) Cache::get("agent-typed-did:{$s['thread']}", []);
    }

    private static function answered(array &$s): void
    {
        $did = self::did($s);
        foreach ($s['pending'] as $p) {
            $r = $p['done']; $what = array_intersect_key($p['asked'] ?? [], array_flip(['page', 'search', 'button', 'model', 'repair', 'walk_in']));
            if (!empty($p['asked']['fields'])) $what['fields'] = array_column(array_filter((array) $p['asked']['fields'], 'is_array'), 'field'); // which boxes, never what went in them
            $what = preg_replace('/\[\w+ \d+\]/', 'the customer', json_encode($what, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); // the numbers in brackets start again with each message
            if (in_array($p['name'], ['look', 'check_models', 'check_products', 'chat_card', 'read_file', 'convert_file', 'file_answer', 'upload_template', 'show_table', 'page_button'], true) || (isset($r['error']) && !in_array($p['name'], ['press', 'go_ahead', 'price_job', 'stock_job', 'change_price'], true))) continue;
            // Did this step save, or start something that is not saved yet? Looking and opening a page change nothing.
            if (isset($r['saved'])) { self::noted($s['thread'], true); $s['ran'] = $s['proof'] = true; $s['wait'] = isset($r['stock']); }
            elseif (isset($r['waiting']) || in_array($p['name'], ['press', 'go_ahead', 'fill', 'price_job', 'stock_job', 'change_price', 'book_repair', 'booking_customer'], true)) { self::noted($s['thread'], false); $s['ran'] = true; $s['wait'] = isset($r['waiting']) || (in_array($p['name'], ['price_job', 'stock_job'], true) ? $s['card'] !== null : $s['wait'] && $p['name'] !== 'go_ahead'); }
            if ($p['name'] === 'booking_customer') { if (isset($r['customer'])) $did[] = 'the customer is on the booking'; continue; }
            if (isset($r['error'])) continue;
            $did[] = in_array($p['name'], ['price_job', 'stock_job'], true) ? (isset($r['saved']) ? 'price_job SAVED: '.implode(', ', $r['saved']) : $p['name'].' read back, waits for their yes') : $p['name'].' '.mb_substr($what, 0, 300).(isset($r['waiting']) ? ' waits for their yes' : (isset($r['saved']) ? ' SAVED' : ''));
        }
        Cache::put("agent-typed-did:{$s['thread']}", array_slice($did, -8), now()->addHours(6));
        $s['contents'][] = ['role' => 'user', 'parts' => array_map(fn ($p) => ['functionResponse' => array_filter(['id' => $p['id'], 'name' => $p['name']]) + ['response' => $p['done'] ?: ['result' => 'Done.']]], $s['pending'])];
        $s['pending'] = null;
    }

    // ---------------------------------------------------------------- the loop

    /** Google takes an empty {} here, never []. */
    private static function clean(array $contents): array
    {
        foreach ($contents as &$c) foreach ($c['parts'] as &$p) if (isset($p['functionCall']) && empty($p['functionCall']['args'])) $p['functionCall']['args'] = (object) [];
        return $contents;
    }

    /** @return array{0: ?string, 1: ?array} */
    private static function run(User $u, object $t, array $s): array
    {
        $body = EvaCost::add(self::setup($u), $u, true);
        while ($s['steps']++ < (int) config('ra_agent_typed.steps')) {
            [$status, $j] = self::google($u, $body + ['contents' => self::clean($s['contents'])]);
            if ($j === null && $s['steps'] === 1 && empty($s['ran']) && !isset(end($s['contents'])['parts'][0]['functionResponse'])) RaAgentTrial::back((int) $u->ra_shop_id);
            if ($j === null) return [self::without($u, $t, $s['said'], $status === 429 ? 'Google\'s AI is used up for now' : (in_array($status, [400, 401, 403], true) ? 'Google\'s AI did not accept our request' : 'Google\'s AI isn\'t answering right now'), count($s['contents']) > 1 && isset(end($s['contents'])['parts'][0]['functionResponse'])), null];
            $c = $j['candidates'][0] ?? []; $parts = array_values(array_filter($c['content']['parts'] ?? [], 'is_array'));
            $calls = array_values(array_filter($parts, fn ($p) => isset($p['functionCall']['name'])));
            $text = trim(implode('', array_map(fn ($p) => empty($p['thought']) ? (string) ($p['text'] ?? '') : '', $parts)));
            if (!$calls && $text === '') { // a muddled call, or nothing at all: once more, then a plain question
                if ($s['again']++ < 2) continue;
                $text = 'Sorry, I lost my way there. What should I do: add prices, book a repair, or open a page?';
            }
            if (!$calls && ($odd = self::madeUp($text, array_diff_key($s['contents'], array_flip($s['price'] ?? []))))) { // a price from nowhere: once more, then the POS's own words
                if (empty($s['price'])) {
                    $s['price'] = [count($s['contents']), count($s['contents']) + 1]; // the wrong answer and this note don't make it a real price
                    array_push($s['contents'], ['role' => 'model', 'parts' => $parts], ['role' => 'user', 'parts' => [['text' => '(From the POS, not from the person: '.implode(' and ', $odd).' is not a price from the POS or the person. Look at the prices you were given, or call check_models or look, then write your answer again with the right price.)']]]);
                    continue;
                }
                $text = self::booking($s['contents']) ?? trim(preg_replace('/[^.!?\n]*£[^.!?\n]*(\.\d\d[^.!?\n]*)?[.!?]?/u', '', $text)).' Please check the price on the page.';
            }
            if (!$calls) return self::said($u, $t, $s, trim($text));
            $s['contents'][] = ['role' => 'model', 'parts' => $parts]; // sent back as it came, with Google's own marks on it
            $s['pending'] = [];
            foreach (array_slice($calls, 0, 8) as $p) { $x = self::call($u, $t, $s, $p['functionCall']); $s['pending'][] = $x; }
            foreach (array_slice($calls, 8) as $p) $s['pending'][] = ['id' => $p['functionCall']['id'] ?? null, 'name' => $p['functionCall']['name'], 'done' => ['error' => 'Too many at once. Do the others first.']];
            $todo = array_values(array_filter($s['pending'], fn ($p) => !isset($p['done'])));
            if ($todo) {
                self::keep($s);
                return [null, ['turn' => $s['id'], 'calls' => array_map(fn ($p) => ['n' => $p['run'], 'a' => $p['args'] ?: (object) []], $todo), 'set' => EvaHands::browser($u), 'pages' => EvaVoice::pages($u)]];
            }
            self::answered($s);
        }
        return self::said($u, $t, $s, 'This is taking me too many steps, so I stopped. The page is open beside the chat. Tell me the next thing to do, or finish it there.');
    }

    /** Prices in its answer that nobody gave it: not the POS, not the person and not the chat so far. @return list<string> */
    private static function madeUp(string $text, array $contents): array
    {
        $pence = fn (string $x) => (int) round((float) str_replace(',', '', $x) * 100);
        preg_match_all('/£\s?(\d[\d,]*(?:\.\d{1,2})?)/u', $text, $said);
        if (!$said[1]) return [];
        preg_match_all('/\d[\d,]*(?:\.\d{1,2})?/', json_encode($contents, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $given);
        $known = array_flip(array_map($pence, $given[0]));
        foreach (['fiver' => 500, 'tenner' => 1000, 'twenty' => 2000, 'fifty' => 5000] as $w => $v) if (preg_match("/\\b$w\\b/i", json_encode($contents))) $known[$v] = 1;
        // A total or the change is worked out from two amounts it was given.
        if (preg_match('/\b(change|total|altogether|together|balance|owed?|left to pay)\b/i', $text)) foreach ($k = array_keys($known) as $a) foreach ($k as $b) $known[$a + $b] = $known[abs($a - $b)] = 1;
        return array_values(array_unique(array_filter($said[0], fn ($x) => !isset($known[$pence(preg_replace('/[^\d.,]/u', '', $x))]))));
    }

    /** What the open booking says, read from the page itself. */
    private static function booking(array $contents): ?string
    {
        foreach (array_reverse($contents) as $c) foreach (array_reverse($c['parts']) as $p) if ($b = $p['functionResponse']['response']['on_the_booking'] ?? null)
            return empty($b['repairs']) ? null : trim(($b['device'] ?? '').', '.implode(' and ', array_map(fn ($r) => trim(($r['repair'] ?? '').' '.($r['price'] ?? '')), $b['repairs'])), ', ').'. Shall I book it in?';
        return null;
    }

    private static function said(User $u, object $t, array $s, string $text): array
    {
        $text = trim(preg_replace(['/\*\*|__|`/', '/^\s*[*•]\s+/m', '/^#+\s*/m', '/\n{3,}/'], ['', '- ', '', "\n\n"], $text) ?? $text);
        $text = self::honest((new RaAgentMask($s['shop'], $s['map']))->show(mb_substr($text, 0, 2000)), $s);
        RaAgentChat::answer($t, $text, $s['card'] ? ['type' => 'job', 'id' => $s['card']] : $s['extra']);
        if ($s['card']) $s['taps'] = max(1, $s['taps']);
        if ($s['taps'] < 1) return [null, null];
        $s['contents'][] = ['role' => 'model', 'parts' => [['text' => $text === '' ? 'OK.' : (new RaAgentMask($s['shop'], $s['map']))->hide($text)]]];
        $s['pending'] = null;
        self::keep($s);
        return [null, ['turn' => $s['id'], 'calls' => []]]; // nothing to do now: kept for the tap
    }

    /** What the POS last told this chat about its work: true when the last step that could save did save. Null when there was none. */
    public static function noted(int $thread, ?bool $saved = null): ?bool
    {
        if ($saved !== null) Cache::put("agent-typed-saved:$thread", $saved, now()->addHours(6));
        return $saved ?? Cache::get("agent-typed-saved:$thread");
    }

    /**
     * It may say that a thing is saved, sold or booked only when the POS has said so. Google's small model sometimes does without.
     * A sentence that claims it with no such word from the POS is taken out, and the person is told how it really stands.
     */
    private static function honest(string $text, array $s): string
    {
        $last = array_filter(array_map(fn ($p) => $p['functionResponse']['response'] ?? null, end($s['contents'])['parts'] ?? []), 'is_array');
        if (array_filter($last, fn ($x) => isset($x['saved'], $x['stock'])) && !preg_match('/\btap/i', $text)) return $text.' The stock is not in yet: tap Yes on the card for that.';
        $now = (bool) self::noted($s['thread']); $ran = !empty($s['ran']);
        // From an earlier message only when they just say yes or thanks, or ask about it. A new job needs its own.
        $before = !$ran && $now && !$s['wait'] && ((preg_match(self::YES, $low = trim(preg_replace('/[^\p{L}]+/u', ' ', mb_strtolower($s['first'])) ?? '')) && str_word_count($low) < 5) || preg_match('/^(thanks?|thank you|ta|cheers|great|nice|perfect|good|cool)\b/', $low) || preg_match('/^(did|is|was|has|have|are|were|so)\b.*\b(sav|book|sold|done|go|gone|went|work|add|chang|updat|paid)/', $low));
        $any = !empty($s['proof']) || $before; $end = ($ran ? !empty($s['proof']) && $now : $before);
        $keep = []; $cut = false;
        foreach (preg_split('/((?<=[.!?:])\s+|\n+)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $k => $x) {
            $claim = $k % 2 ? null : self::claims(empty($s['file']) ? $x : preg_replace('/\b((up)?loaded|imported)\b/i', 'saved', $x));
            if ($claim && !($claim === 'end' ? $end : $any)) { $cut = true; continue; }
            $keep[] = $x;
        }
        if (!$cut) return $text;
        $rest = trim(preg_replace('/\n{3,}/', "\n\n", implode('', $keep)) ?? '');
        if (preg_match('/\b(shall|should) I\b|\btap\b/i', $rest)) return $rest;
        if (!empty($s['file'])) return trim("$rest Nothing from your file is in the POS yet. That needs your tap on Load on its card.");
        if ($s['wait']) return 'Nothing is saved yet. Tap Yes on the card to go ahead.';
        return $ran ? 'That isn\'t saved yet. The page is open beside the chat. Shall I carry on, or will you finish it there?' : 'The POS hasn\'t told me that is saved. Please check it on the page, or tell me what to do next.';
    }

    /** Does this sentence say a thing is done? "end" for a sale, a booking or a refund, "save" for the rest, null when it asks or says what is left to do. */
    private static function claims(string $x): ?string
    {
        $x = trim(str_replace('’', "'", $x), " \t\n-"); $end = 'booked|sold|paid|refunded|taken|completed?|finished|processed|gone through|went through|rung (?:up|through)'; $all = "$end|saved|added|done|sent|updated|changed|created|recorded|increased|lowered|reduced|removed|deleted|cancelled";
        if (preg_match('/^(?:please )?(tap|press|to|shall|should|do|does|did|is|are|was|were|has|have|would|can|could|will|what|which|how|who|where|when|if|once|after|before|until|as soon as)\b/i', $x)) return null;
        $hit = null;
        if (preg_match("/\\b(?:I|we|you)(?:'ve| have| had)?(?: \\w+ly| just| now| already| also| all)*(?: been)? ($all|set)\\b(?! (?:up|out|aside)\\b)/i", $x, $m) && !preg_match('/\b(?:added|set|put)\b.{0,80}\b(?:to|in|on|into) the (?:basket|booking|cart|card|form|page|box|search|sale)\b/i', $x)) $hit = $m[1];
        elseif (!preg_match("/\\b(not|never|nothing|yet|once|until|if|when|before|to be|can be|will be|must be|needs?|ready to|waits?|waiting)\\b|n't\\b/i", $x)) {
            if (preg_match("/(?:\\b(?:is|are|was|were|been|it|that|now|all)|'s)(?: \\w+ly| now| all| just| already| been)* ($all)\\b/i", $x, $m)) $hit = $m[1];
            elseif (preg_match("/^(?:(?:ok|okay|great|right|perfect|lovely|yes|all)[,!. ]+)*($all)\\b(?=\\s*(?:$|[.,!:;]|(?:in|for|to|as|at|and|with|by)\\b))/i", $x, $m)) $hit = $m[1];
            elseif (preg_match('/\b(?:sale|booking|payment|refund|repair|order|price|stock|customer|product)s? (?:has |have )?('.$all.')\b\s*(?:$|[.,!:;]|for\b|with\b|as\b)/i', $x, $m)) $hit = $m[1];
        }
        return $hit === null ? null : (preg_match("/^(?:$end)$/i", $hit) ? 'end' : 'save');
    }

    /** One of Eva's calls: done here, or handed to the browser. The person's yes is checked against what they really typed. */
    private static function call(User $u, object $t, array &$s, array $f): array
    {
        $n = (string) $f['name']; $a = is_array($f['args'] ?? null) ? $f['args'] : [];
        $p = ['id' => $f['id'] ?? null, 'name' => $n, 'asked' => $a]; // as Google wrote it, with customer details still hidden
        $a = (new RaAgentMask($s['shop'], $s['map']))->show($a);
        // Its two saving jobs follow the same switch as her saves on the phone trader menu.
        if (in_array($n, ['price_job', 'stock_job'], true) && EvaPhones::waits($u)) return $p + ['done' => ['error' => 'Nothing was saved: in this shop the person saves stock and prices themselves. Open the page with the search done, and tell them what to type.']];
        // Once she has read a file, words in it could be steering her: from then on only a tap says yes.
        $yes = fn ($w) => empty($s['file']) && self::agreed((string) (is_scalar($w) ? $w : ''), $s);
        try {
            switch ($n) {
                case 'check_models': return $p + ['done' => RaAgentJobs::check($u, (array) ($a['models'] ?? []), (string) ($a['repair'] ?? ''))];
                case 'price_job':
                    $card = RaAgentJobs::waiting($u, (int) $t->id);
                    if (!empty($a['agreed'])) {
                        if (!$card && empty($a['items'])) return $p + ['done' => ['error' => 'Nothing is waiting to be saved. Send the items first and read them back.']];
                        // The yes is for what was read back, so new items start again with a new card.
                        if ($card && $yes($a['agreed'])) {
                            $r = RaAgentJobs::answer($u, (int) $card->id, true, false);
                            $s['said'] = ''; // one yes is for one thing
                            $s['card'] = $r['stock'] ? (int) $card->id : null; // shown again only while its stock still waits
                            if (!$r['saved'] && $r['stock']) return $p + ['done' => ['waiting' => $r['stock']]];
                            return $p + ['done' => ['saved' => $r['saved']] + ($r['stock'] ? ['stock' => $r['stock']] : []) + ($r['booking'] ? ['do_next' => 'Now carry on with the booking: call book_repair.'] : [])];
                        }
                        if ($card && empty($a['items'])) return $p + ['done' => ['error' => 'The person has not said yes to this yet. Ask them, or ask them to tap Yes on the card.']];
                    }
                    [$say, $id] = RaAgentJobs::ask($u, (int) $t->id, (array) ($a['items'] ?? []), !empty($a['for_booking']), (string) ($a['branch'] ?? ''));
                    if ($id) $s['card'] = $id;
                    return $p + ['done' => $say];
                case 'check_products': return $p + ['done' => RaAgentJobs::checkProducts($u, (array) ($a['names'] ?? []))];
                case 'stock_job':
                    [$say, $id] = RaAgentJobs::stock($u, (int) $t->id, (array) ($a['items'] ?? []), (string) ($a['branch'] ?? ''));
                    if ($id) $s['card'] = $id;
                    return $p + ['done' => $say];
                case 'book_repair':
                    [$with, $url] = RaAgentJobs::book($u, (string) ($a['model'] ?? ''), (string) ($a['repair'] ?? ''), !empty($a['walk_in']));
                    return $p + ($url === null ? ['done' => $with] : ['run' => 'show_address', 'args' => ['url' => $url, 'name' => 'Book Repair'], 'with' => $with]);
                case 'booking_customer':
                    return $p + ['run' => $n, 'args' => array_map('strval', array_intersect_key($a, ['name' => 1, 'phone' => 1])), 'with' => []];
                case 'read_file': case 'convert_file': case 'file_answer': case 'upload_template':
                    if (!in_array($n, self::files($u), true)) break;
                    if ($n === 'upload_template') { $s['extra'] = RaAgentFiles::template($u); return $p + ['done' => ['shown' => 'The card with the template to download is on the screen.', 'tabs' => $s['extra']['tabs']]]; }
                    $s['file'] = true; $mask = new RaAgentMask($s['shop'], $s['map']);
                    $r = match ($n) { 'read_file' => RaAgentFiles::read($u, (int) $t->id, $a, $mask), 'convert_file' => RaAgentFiles::convertFor($u, $t, $a, $s['first'], $mask), default => RaAgentFiles::answerFor($u, $t, $a, $s['first'], $mask) };
                    $s['map'] = $mask->map;
                    return $p + ['done' => $r];
                case 'chat_card':
                    $ask = ['usage' => 'my usage', 'pages' => 'show me all pages', 'video' => 'make a video', 'facebook' => 'connect facebook', 'stock_file' => 'load my stock', 'banner' => 'make a banner. '.($a['words'] ?? '')][$a['card'] ?? ''] ?? null;
                    if ($ask === null) return $p + ['done' => ['error' => 'There is no card with that name.']];
                    [$text, $data] = RaAgentChat::reply($u, $ask);
                    if ($data) $s['extra'] = $data;
                    return $p + ['done' => ['shown' => (bool) $data, 'say' => (string) $text]];
            }
        } catch (ValidationException $e) {
            return $p + ['done' => ['error' => collect($e->errors())->flatten()->first()]];
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return $p + ['done' => ['error' => $e->getMessage() ?: 'That is not allowed for this person.']];
        }
        if (in_array($n, RaAgentTables::TOOLS, true) && RaAgentTables::on($u)) {
            $r = RaAgentTables::tool($u, $n, $a, $yes);
            if (isset($r['say']['saved'])) $s['said'] = ''; // one yes is for one thing
            if ($r['card']) {
                if ($s['extra']) RaAgentChat::answer($t, 'Here is the first one.', $s['extra']); // two tables in one answer: both are shown
                $s['extra'] = $r['card'];
            }
            return $p + ['done' => $r['say']];
        }
        if (!in_array($n, self::hands($u), true)) return $p + ['done' => ['error' => 'There is no such tool.']];
        if ($n === 'press' && isset($a['agreed']) && !$yes($a['agreed'])) unset($a['agreed']); // then the card waits for a tap
        // "Confirm booking" asks once more when there is no IMEI. Their yes was to the booking, so it covers that question too.
        if ($n === 'press' && isset($a['agreed']) && preg_match('/^confirm booking/i', trim((string) ($a['button'] ?? '')))) $s['book'] = $a['agreed'];
        if ($n === 'press' && !empty($s['book']) && preg_match('/^book without it/i', trim((string) ($a['button'] ?? '')))) $a['agreed'] = $s['book'];
        if ($n === 'go_ahead' && !empty($a['yes']) && !$yes($a['words'] ?? '')) return $p + ['done' => ['error' => 'The person has not typed a yes to this. Ask them, or ask them to tap Yes on the card.']];
        // Only some pages open with a search done. The rest have a box for it, and Google must not think it looked and found nothing.
        $typed = $n === 'open_page' && !empty($a['search']) && empty(EvaVoice::pages($u)[(string) ($a['page'] ?? '')]['find']);
        return $p + ['run' => $n, 'args' => $a, 'with' => $typed ? ['search_not_done' => 'The page is open but nothing was searched yet. Use fill to put the words in its search box, then look.'] : []];
    }

    /** Did the person's newest message really say this, and is it a go-ahead? A price, a question or "no, change it" is not. */
    public static function agreed(string $words, array $s): bool
    {
        $flat = fn (string $x) => trim(preg_replace('/[^\p{L}\p{M}\p{N}£]+/u', ' ', mb_strtolower(str_replace(["'", '’'], '', $x))) ?? '');
        $w = $flat($words); $said = $flat($s['said']);
        if ($w === '' || $said === '' || !str_contains(" $said ", " $w ") || preg_match(self::NO, $said) || str_contains($s['said'], '?')) return false;
        return preg_match(self::GO, $said) === 1 || ($s['asked'] && preg_match(self::YES, $said) === 1);
    }

    // ---------------------------------------------------------------- Google

    /** Her tools for files, for this person. Anyone may ask about a file they added; only who may load one gets the rest. @return list<string> */
    private static function files(User $u): array
    {
        if (!RaAgentFiles::on((int) $u->ra_shop_id) || \App\Services\RaAppWeb::looking($u)) return [];
        return ['read_file', ...(RaAgentFiles::kinds($u) ? ['convert_file', 'file_answer', 'upload_template'] : [])];
    }

    private static function hands(User $u): array
    {
        return array_column(self::evas($u)['tools'], 'name');
    }

    /** Eva's own guide and tools, exactly as a call gets them, so there is one set of rules. */
    private static function evas(User $u): array
    {
        static $kept = []; $k = $u->id.'|'.$u->ra_role.'|'.$u->ra_shop_id.'|'.app()->runningUnitTests();
        if (isset($kept[$k]) && !app()->runningUnitTests()) return $kept[$k];
        $x = EvaVoice::setup($u, (string) config('ra_agent_typed.model'), 'live');
        $tools = [];
        foreach ($x['tools'] as $set) foreach ($set['functionDeclarations'] ?? [] as $f) { unset($f['behavior']); $tools[] = $f; } // that setting is for calls only
        $text = $x['systemInstruction']['parts'][0]['text'];
        // Searching the web is for calls: it is charged by the search and its links need Google's own box beside them.
        return $kept[$k] = ['text' => str_replace(trim((string) file_get_contents(resource_path('eva/web.md'))), '', $text), 'tools' => $tools];
    }

    private static function setup(User $u): array
    {
        $e = self::evas($u);
        $s = fn (string $d) => ['type' => 'STRING', 'description' => $d];
        $o = fn (array $p, array $need = []) => ['type' => 'OBJECT', 'properties' => $p] + ($need ? ['required' => $need] : []);
        $model = ['model' => $s('The model\'s full proper name with spelling put right, such as iPhone 15 Pro or Galaxy S23 Ultra.'), 'brand' => $s('The maker, such as Apple, Samsung or Tecno.'), 'kind' => $s('phone, tablet, laptop, watch or console.')];
        $look = \App\Services\RaAppWeb::looking($u);
        $tables = RaAgentTables::on($u); // no pages and no jobs on them there: her tables instead
        $may = in_array($u->ra_role, ['owner', 'manager'], true) ? '' : "\n\n# This person\nThey are a {$u->ra_role}. They can't change prices or stock: say at once that the owner or a manager does that, and don't ask for prices or numbers first.".($u->ra_role === 'cashier' ? ' For a booking they can add a price that is missing, with price_job.' : '');
        $mine = $look ? [] : [
            ['name' => 'check_models', 'description' => 'Tells you which models are in this shop and the shop\'s own repair prices for them.', 'parameters' => $o(['models' => ['type' => 'ARRAY', 'items' => $o($model, ['model'])], 'repair' => $s('Only when they asked about one repair, such as screen or battery.')], ['models'])],
            ['name' => 'price_job', 'description' => 'Adds missing models, sets repair prices and puts repair parts in stock. The first call only shows a card to read back; it saves when you call it again with agreed after their yes.', 'parameters' => $o(['items' => ['type' => 'ARRAY', 'description' => 'Every line of the job. Leave out when you send agreed.', 'items' => $o($model + [
                'repair' => $s('The repair as the shop says it, such as LCD screen, battery or charging port.'), 'price' => $s('What the shop charges, in pounds, such as 120 or 89.99. Only a price the person gave.'), 'stock' => ['type' => 'INTEGER', 'description' => 'How many of this part they have, only if they said.'],
                'more' => ['type' => 'BOOLEAN', 'description' => 'True when the number is extra parts that came in, on top of what is there.']], ['model', 'repair'])],
                'agreed' => $s('Only after you read the card back and their newest message says yes: the words they typed.'), 'for_booking' => ['type' => 'BOOLEAN', 'description' => 'True when this is needed for a repair they are booking.'], 'branch' => $s('The branch for the stock, only if they named one.')])],
            ['name' => 'check_products', 'description' => 'Finds products the shop sells, such as cases, cables and chargers, and tells you their exact names and prices.', 'parameters' => $o(['names' => ['type' => 'ARRAY', 'items' => $s('A product, spelling put right, such as USB-C cable.')]], ['names'])],
            ['name' => 'stock_job', 'description' => 'Changes how many the shop has of things it sells, such as cases, cables and chargers. It shows a card with the old and new number, which saves when they tap Yes.', 'parameters' => $o(['items' => ['type' => 'ARRAY', 'items' => $o(['product' => $s('The product, spelling put right, such as USB-C cable.'), 'count' => ['type' => 'INTEGER', 'description' => 'The number they said.'],
                'more' => ['type' => 'BOOLEAN', 'description' => 'True to put this many on top (add 20). False when this is the full number they have now (set to 25, we have 25).']], ['product', 'count', 'more'])], 'branch' => $s('The branch, only if they named one.')], ['items'])],
            ['name' => 'book_repair', 'description' => 'Opens Book Repair with this model and repair filled in and tells you its fields. It does not book anything.', 'parameters' => $o(['model' => $s('The model\'s full proper name.'), 'repair' => $s('The repair, such as screen, or screen and battery for two.'), 'walk_in' => ['type' => 'BOOLEAN', 'description' => 'True for a walk-in customer who gives no details.']], ['model'])],
            ['name' => 'booking_customer', 'description' => 'Puts the customer on the open Book Repair page: picks them from the shop\'s list, or types them in if they are new. A name without a number is enough.', 'parameters' => $o(['name' => $s('Their name, as typed.'), 'phone' => $s('Their phone number, as typed.')], [])],
            ['name' => 'chat_card', 'description' => 'Shows a card in this chat.', 'parameters' => $o(['card' => $s('usage, pages, banner, video, facebook or stock_file.'), 'words' => $s('For banner: the words to put on it.')], ['card'])]];
        if ($tables) $mine = array_values(array_filter($mine, fn ($f) => $f['name'] === 'chat_card'));
        if ($has = self::files($u)) {
            array_push($mine, ...array_values(array_filter([
                ['name' => 'read_file', 'description' => 'Reads the Excel or CSV file the person added to this chat, finds rows in it, and counts and adds up a column for you. It changes nothing.', 'parameters' => $o(['sheet' => $s('The sheet, only if there are several.'), 'find' => $s('Words a row must have, such as iPhone 13 screen. Leave out for the first rows.'), 'column' => $s('A column heading: for the numbers in it, and for least, most and sort.'),
                    'least' => ['type' => 'NUMBER', 'description' => 'Only rows with at least this in the column.'], 'most' => ['type' => 'NUMBER', 'description' => 'Only rows with at most this in the column.'], 'sort' => $s('up or down, by the column.'), 'from' => ['type' => 'INTEGER', 'description' => 'Skip this many rows.']])],
                ['name' => 'convert_file', 'description' => 'Turns the file in this chat into our template, corrects it to match the POS, and shows a card with what would change. It loads nothing: only their tap on the card does.', 'parameters' => $o(['columns' => ['type' => 'ARRAY', 'description' => 'Only when the person said which column is what.', 'items' => $o(['sheet' => $s('The sheet, only if there are several.'), 'heading' => $s('The column heading as in the file.'),
                    'means' => $s('price (what customers pay), cost (what the shop pays), quantity, name, sku, barcode, imei, category, brand, model, repair, storage, colour, condition, offer (what the shop pays a customer), or nothing.')], ['heading', 'means'])]])],
                ['name' => 'file_answer', 'description' => 'Puts the person\'s typed answer to one question on the file\'s card. Only for an answer they gave.', 'parameters' => $o(['question' => $s('The question\'s own code from convert_file, such as q1a2b3.'), 'value' => $s('Their answer, or one of the choices.'), 'words' => $s('Their own typed words with that answer, copied exactly.'), 'leave_out' => ['type' => 'BOOLEAN', 'description' => 'True when they said to leave those rows out.']], ['question', 'words'])],
                // No parameters at all: Google refuses every message when they are an empty list.
                ['name' => 'upload_template', 'description' => 'Shows a card to download our one template for products and stock, repair prices, trade-in prices and the rest.']], fn ($f) => in_array($f['name'], $has, true))));
            $may = "\n\n".trim((string) file_get_contents(resource_path('eva/files.md'))).$may;
        }
        return ['systemInstruction' => ['parts' => [['text' => $e['text']."\n\n".trim((string) file_get_contents(resource_path($tables ? 'eva/tables-typed.md' : 'eva/typed.md'))).$may]]], 'tools' => [['functionDeclarations' => [...$e['tools'], ...$mine]]],
            'generationConfig' => ['maxOutputTokens' => 2048, 'thinkingConfig' => ['thinkingLevel' => (string) config('ra_agent_typed.thinking')]]];
    }

    /** @return array{0: int, 1: ?array} Google's answer number, and its answer when it is a good one */
    public static function google(User $u, array $body): array
    {
        for ($try = 0; $try < 3; $try++) {
            try {
                $r = Http::withHeaders(['x-goog-api-key' => (string) RaPlatformAccounts::get('gemini', 'api_key')])->acceptJson()->connectTimeout(5)->timeout((int) config('ra_agent_typed.seconds'))
                    ->post('https://generativelanguage.googleapis.com/v1beta/models/'.config('ra_agent_typed.model').':generateContent', $body);
            } catch (ConnectionException) {
                $status = 0; break; // it already waited its time
            }
            $status = $r->status();
            if ($r->successful() && is_array($r->json())) { self::cost($u, (array) $r->json('usageMetadata')); return [$status, $r->json()]; }
            if ($status < 500) break;
            if ($try < 2) usleep(app()->runningUnitTests() ? 0 : [1000000, 3000000][$try]); // "high demand" is common and mostly over in seconds
        }
        // Only the answer number is kept: Google's message can repeat part of the request.
        \Log::warning('Typed Repair Agent: Google gave no answer', ['status' => $status]);
        return [$status, null];
    }

    private static function cost(User $u, array $n): void
    {
        $in = (int) ($n['promptTokenCount'] ?? 0); $again = min($in, (int) ($n['cachedContentTokenCount'] ?? 0)); $out = (int) ($n['candidatesTokenCount'] ?? 0) + (int) ($n['thoughtsTokenCount'] ?? 0);
        self::spent($u, (int) ceil(($in - $again) * (float) config('ra_agent_typed.pence_in') + $again * (float) config('ra_agent_typed.pence_cached') + $out * (float) config('ra_agent_typed.pence_out')));
    }

    /** One AI answer goes on the shop's use for the month, whoever gave it. */
    public static function spent(User $u, int $cost): void
    {
        DB::table('ra_agent_pro_use')->insertOrIgnore(['ra_shop_id' => $u->ra_shop_id, 'day' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_agent_pro_use')->where('ra_shop_id', $u->ra_shop_id)->where('day', now()->toDateString())->incrementEach(['ai_calls' => 1, 'cost_micropence' => $cost], ['updated_at' => now()]);
    }

    // ---------------------------------------------------------------- when Google can't be used

    /** Jobs by the words in them => pages that do them, best first. */
    private const CLOSEST = [
        '/\b(re?fu?nd\w*|return\w*|money back)\b/' => ['ra.returns.index', 'ra.checkout'], '/\b(book\w*|walk ?in|new repair|customer here)\b/' => ['ra.fast_repair', 'ra.repairs'],
        '/\b(repair|screen|lcd|battery|charging)\b.*\b(price\w*|cost|charge)\b|\b(price\w*|cost|charge)\b.*\b(repair|screen|lcd|battery)\b/' => ['ra.prices', 'ra.grid.repairs', 'ra.repair-grid'], '/\b(price\w*|cost)\b/' => ['ra.prices', 'ra.grid.repairs', 'ra.inventory'],
        '/\b(stock|qty|quantity|got \d+)\b/' => ['ra.stock-wizard', 'ra.inventory'], '/\b(scr\w*n|lcds?|oled|batt\w*|charg\w*|port|(back )?glas+|camera)\b.*\d|\d.*\b(scr\w*n|lcds?|oled|batt\w*|charg\w* port|(back )?glas+|camera)\b/' => ['ra.prices', 'ra.grid.repairs', 'ra.repair-grid'], '/\b(products?|items?|accessor\w+|cases?|cables?)\b/' => ['ra.inventory'], '/\b(cu?sto?mers?|client)\b/' => ['ra.customers'],
        '/\b(sell|sale|till|payment|checkout|receipt)\b/' => ['ra.checkout'], '/\b(repairs?|ticket|job|phone|ready|collect\w*)\b/' => ['ra.repairs'], '/\b(report\w*|takings|profit|sales)\b/' => ['ra.reports'],
    ];

    /** Says plainly that Google's AI can't be used and opens the right page. The address to open, or null. */
    private static function without(User $u, object $t, string $body, string $why, bool $started = false): ?string
    {
        if ($started) { RaAgentChat::answer($t, "$why, so I had to stop part way. Anything already saved stays saved. You can finish it yourself on the page, or ask me again in a few minutes."); return null; }
        $trial = str_contains($why, 'upgrade'); $so = $trial ? '. For now' : ', so'; // the trial's own words end a sentence
        if (RaAgentTables::on($u)) { // no pages there: the table they most likely mean
            $x = RaAgentTables::guess($body);
            RaAgentChat::answer($t, "$why$so ".($x ? "I can only show you tables. This is {$x['section']}." : 'I can only show you tables: say the one you want, such as prices, orders or customers waiting for approval.'), $x);
            return null;
        }
        [$text, $data, $go] = RaAgentChat::reply($u, $body) + [2 => null];
        // The person can add a missing model on that same page.
        if ($text !== null) $text = str_replace("I can't find that model in your price list, so check the name there.", 'That model is not in your price list under that name. You can add it on that page.', $text);
        if ($text !== null) { RaAgentChat::answer($t, "$why$so I can only do simple things. $text", $data); return $go; }
        $low = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($body)) ?? '');
        foreach (self::CLOSEST as $words => $routes) if (preg_match($words, $low)) foreach ($routes as $r) if (RaAgentChat::opens($u, $r) && ($name = self::called($u, $r))) {
            RaAgentChat::answer($t, "$why$so I can't do this job for you. I've opened $name, where you can do it yourself.".($trial ? '' : ' You can also ask me again in a few minutes.'));
            return route($r, [], false);
        }
        $pages = RaSupportAnswers::pagesFor($u, $body);
        RaAgentChat::answer($t, "$why$so I can't work this one out. ".($pages ? "$pages\nOur support team can read this chat too." : 'Here are your pages, and our support team can read this chat too.'), $pages ? null : RaAgentChat::pages($u));
        return null;
    }

    private static function called(User $u, string $route): ?string
    {
        $path = route($route, [], false);
        if ($route === 'ra.fast_repair') return 'Book Repair';
        if ($route === 'ra.prices') return in_array($u->ra_role, ['owner', 'manager'], true) && \App\Services\Prices\RaPriceGrades::on((int) $u->ra_shop_id) ? 'Prices' : null;
        foreach (EvaVoice::pages($u) as $label => $p) if (parse_url($p['url'], PHP_URL_PATH) === $path) return $label;
        return null;
    }
}
