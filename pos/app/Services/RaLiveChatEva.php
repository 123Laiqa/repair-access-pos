<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Eva on the shop's website chat (owner, 29 Dec 2026). No AI model and no cost: she reads the shop's own published
 * website prices and opening hours, and answers only what is plainly there. Anything else is left for the team.
 *
 * The owner chooses: off, "ask me first" (a reply waits for a tap) or by herself for the ticked topics.
 * She never replies by herself once a person has joined the chat or the customer has asked for one.
 */
final class RaLiveChatEva
{
    public const NAME = 'Eva';
    public const MODES = ['off', 'ask', 'auto'];
    public const TOPICS = ['price' => 'Repair prices already on my website', 'link' => 'The page to book that repair', 'hours' => 'Opening hours and address'];

    /** Words that name a kind of repair, in the order they are looked for ("back glass" before "glass"). */
    private const REPAIRS = [
        'back glass' => ['back glass', 'rear glass', 'back cover', 'back panel', 'rear cover', 'rear housing', 'housing', 'back of the phone', 'back of my phone', 'back is cracked', 'back is smashed'],
        'camera glass' => ['camera glass', 'camera lens', 'lens'],
        'front camera' => ['front camera', 'selfie camera'],
        'camera' => ['rear camera', 'back camera', 'main camera', 'camera', 'cameras'],
        'charging' => ['charging port', 'charge port', 'charger port', 'charging', 'dock connector', 'usb port', 'wont charge', 'not charge', 'doesnt charge'],
        'battery' => ['battery', 'batteries'],
        'screen' => ['screen', 'screens', 'lcd', 'oled', 'display', 'front glass', 'glass', 'digitizer', 'digitiser', 'touchscreen'],
        'speaker' => ['loudspeaker', 'loud speaker', 'ear speaker', 'earpiece', 'speaker', 'speakers'],
        'microphone' => ['microphone', 'mic'],
        'water' => ['water damage', 'liquid damage', 'water damaged', 'dropped in water', 'got wet'],
        'button' => ['power button', 'volume button', 'home button', 'buttons', 'button'],
        'face id' => ['face id', 'faceid'],
        'software' => ['software'],
    ];

    private const BRANDS = ['apple' => 'apple', 'iphone' => 'apple', 'ipad' => 'apple', 'macbook' => 'apple', 'samsung' => 'samsung', 'galaxy' => 'samsung', 'google' => 'google', 'pixel' => 'google',
        'huawei' => 'huawei', 'oneplus' => 'oneplus', 'honor' => 'honor', 'sony' => 'sony', 'xperia' => 'sony', 'motorola' => 'motorola', 'moto' => 'motorola', 'oppo' => 'oppo', 'redmi' => 'xiaomi', 'xiaomi' => 'xiaomi',
        'poco' => 'xiaomi', 'nokia' => 'nokia', 'infinix' => 'infinix', 'tcl' => 'tcl', 'realme' => 'realme', 'vivo' => 'vivo', 'tecno' => 'tecno', 'nothing' => 'nothing', 'nintendo' => 'nintendo', 'playstation' => 'sony', 'xbox' => 'microsoft'];

    /** A model name followed by one of these is a different model, so it is never priced as the shorter one. */
    private const VARIANTS = ['pro', 'max', 'plus', 'mini', 'ultra', 'fe', 'lite', 'air', 'e', 'se', '5g', '4g', 'xl', 'fold', 'flip', 't', 's', 'r', 'c', 'x', 'neo', 'edge', 'note', 'core', 'cellular', 'gen', 'th', 'nd', 'rd', 'inch'];

    /** Anything about an existing job, money back or selling goes to a person. */
    private const TEAM = '/\b(refund\w*|complain\w*|warrant\w*|guarantee\w*|ready|status|reference|order\w*|deliver\w*|invoice|receipt|cancel\w*|solicitor|legal|police|stolen|unlock\w*|icloud|sell\w*|trade in|buy|buying|discount\w*|cheaper|price match|again|already|still|insurance|human|person|someone|staff|manager|not happy|unhappy|used|refurb\w*|second hand|for sale|case|cover for|protector)\b/';

    public static function settings(int $shop): object
    {
        $row = DB::table('ra_live_chat_settings')->where('ra_shop_id', $shop)->first();
        $mode = $row->eva_mode ?? 'off';
        $saved = isset($row->eva_topics) ? json_decode((string) $row->eva_topics, true) : null;
        return (object) ['mode' => in_array($mode, self::MODES, true) ? $mode : 'off', 'topics' => is_array($saved) ? array_values(array_intersect(array_keys(self::TOPICS), $saved)) : array_keys(self::TOPICS)];
    }

    /** Eva looks at new messages here: retail website, chat on, the owner's permission, and no other assistant answering. */
    public static function on(int $shop, int $branch, string $channel): bool
    {
        return $channel === 'retail' && RaLiveChat::enabled() && RaLiveChat::settings($shop)->enabled && self::settings($shop)->mode !== 'off'
            && !RaLiveChat::aiEligible($shop, $branch, $channel) && !RaPrivacyLock::websitePaused($shop) && !RaPrivacyLock::websiteOffline($shop);
    }

    /** She may reply by herself in this conversation: no person has joined it, and the customer has not asked for one. */
    public static function mayReply(object $t): bool
    {
        return $t->mode === 'human' && $t->status === 'open' && !$t->last_staff_message_at && !$t->handoff_reason
            && self::on((int) $t->ra_shop_id, (int) $t->ra_branch_id, $t->channel) && self::settings((int) $t->ra_shop_id)->mode === 'auto';
    }

    /**
     * What Eva would say to this message, or null when it is for the team.
     * @return array{text:string, topics:list<string>, state:array}|null
     */
    public function answer(object $t, string $message): ?array
    {
        $shop = (int) $t->ra_shop_id; $branch = (int) $t->ra_branch_id;
        $state = json_decode((string) ($t->eva_state ?? ''), true) ?: [];
        $text = self::norm($message);
        if ($text === '' || mb_strlen($text) > 400) return null;
        if (preg_match('/^(hi|hello|hey|hiya|good (morning|afternoon|evening))( there| eva)?$/', $text)) {
            return ['text' => "Hi, I'm Eva, the shop's automated assistant. Tell me your phone model and what needs fixing, and I'll check the price.", 'topics' => [], 'state' => $state];
        }
        $hours = preg_match('/\b(open|opening|close|closes|closing|hours)\b/', $text) || preg_match('/\b(address|postcode|where are you|where is (the|your) shop|directions|located)\b/', $text);
        $kinds = self::kinds($text);
        if ($hours && !$kinds) return preg_match(self::TEAM, $text) ? null : $this->hours($shop, $branch, $state);
        if (preg_match(self::TEAM, $text)) return null;

        $items = RaLiveChatQuotes::items($shop, $branch);
        if (!$items) return null;
        [$found, $family] = self::models($text, $items, $state['ask'] ?? []);
        $asks = (int) ($state['asks'] ?? 0);
        $price = (bool) preg_match('/\b(how much|price|prices|cost|costs|quote|fix|fixed|repair|repaired|repairs|replace|replaced|replacement|broken|cracked|smashed)\b/', $text);
        if (!$kinds && $found) $kinds = $state['kinds'] ?? [];
        if (!$found && !$family && $kinds && isset($state['device']) && !self::namesDevice($text)) $found = array_values(array_filter($items, fn ($i) => (int) $i['deviceId'] === (int) $state['device']));
        if (count($found) > 1) { $family = $found; $found = []; }

        if (!$found) {
            if ((!$family && !$kinds) || (!$family && self::namesDevice($text)) || $asks >= 2) return null;   // a model that is not on the website, or not a repair question
            $names = array_map(fn ($i) => $i['label'], array_slice($family, 0, 6));
            return ['text' => $names ? "Which model is it?\n".implode("\n", array_map(fn ($n) => '• '.$n, $names)).(count($family) > 6 ? "\nIf yours isn't here, just type it." : '') : 'Which phone or tablet is it? For example, iPhone 13 or Galaxy S22.',
                'topics' => ['price'], 'state' => ['kinds' => $kinds, 'asks' => $asks + 1, 'ask' => array_map(fn ($i) => (int) $i['deviceId'], $family)] + $state];
        }
        $item = $found[0];
        if (!$item['prices'] || (!$kinds && !$price && empty($state['ask']))) return null;
        $keep = ['device' => (int) $item['deviceId'], 'kinds' => $kinds, 'asks' => 0, 'ask' => []];
        $rows = $item['prices'];
        if ($kinds) {
            $rows = array_filter($rows, fn ($name) => (bool) array_intersect($kinds, self::kinds(self::norm($name), true)), ARRAY_FILTER_USE_KEY);
            foreach ($kinds as $k) if (!array_filter(array_keys($rows), fn ($n) => in_array($k, self::kinds(self::norm($n), true), true))) return null;   // one of the repairs has no price on the website
        }
        $more = count($rows) > 8;
        $rows = array_slice($rows, 0, 8, true);
        $money = fn (int $p) => '£'.($p % 100 ? number_format($p / 100, 2) : number_format($p / 100));
        $body = count($rows) === 1 ? $item['label'].', '.array_key_first($rows).': '.$money((int) reset($rows)).'.'
            : $item['label'].":\n".implode("\n", array_map(fn ($n, $p) => '• '.$n.': '.$money((int) $p), array_keys($rows), $rows)).($more ? "\nThere are more repairs on our website." : '');
        $body .= "\nWe confirm the final price when we check the device.";
        $topics = ['price'];
        if ($link = self::link($t, $item, count($rows) === 1 ? (string) array_key_first($rows) : null)) { $body .= "\nBook this repair: ".$link; $topics[] = 'link'; }
        return ['text' => $body, 'topics' => $topics, 'state' => $keep];
    }

    /** The page on the shop's own website where this model is booked. */
    private static function link(object $t, array $item, ?string $repair): ?string
    {
        if (!$t->origin_host || !preg_match('/^[a-z0-9.-]+$/i', $t->origin_host)) return null;
        $theme = RaStorefrontThemes::enabled() ? (RaStorefrontThemes::choice((int) $t->ra_shop_id)->published_theme ?? '') : '';
        return 'https://'.$t->origin_host.'/#/'.($theme === 'phonelabs-v3' ? 'service/'.rawurlencode($item['name']) : 'repair/product/repair-'.$item['deviceId'].($repair !== null ? '?service='.rawurlencode($repair) : ''));
    }

    private function hours(int $shop, int $branch, array $state): ?array
    {
        $b = \App\Support\RaPublicBranches::only(DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $branch)->where('is_active', 1)->whereNull('deleted_at'))->first();
        if (!$b) return null;
        $lines = [];
        if ($b->hours_structured) {
            foreach (app(RaWebsiteSettings::class)->hours($branch) as $d) $lines[] = $d['day'].': '.($d['closed'] ? 'closed' : substr((string) $d['opens'], 0, 5).' to '.substr((string) $d['closes'], 0, 5));
        } elseif (trim((string) $b->opening_hours) !== '') $lines[] = trim((string) $b->opening_hours);
        $address = implode(', ', array_filter([$b->address, $b->address_line2, $b->city, $b->postcode]));
        if (!$lines || $address === '') return null;
        return ['text' => $b->name.' opening hours:'."\n".implode("\n", $lines)."\nAddress: ".$address."\nHolidays may be different.", 'topics' => ['hours'], 'state' => $state];
    }

    // ---- reading the message ----

    /** Lower case, plain words, and "iphone13", "17pro" and "s 24" written the usual way. */
    public static function norm(string $s): string
    {
        $s = preg_replace("/['’]s\\b/u", '', $s) ?? $s;
        $s = str_replace(["'", '’', '+'], ['', '', ' plus '], mb_strtolower($s));
        $s = trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? '');
        $s = preg_replace(['/(pro)(max)\b/', '/\b([a-z]{3,})(\d)/', '/(\d)(pro|plus|max|mini|ultra|fe|lite|air|se|e|th|nd|rd|gen)\b/', '/\b([b-z]|(?<=samsung |galaxy )a) (\d)/'], ['$1 $2', '$1 $2', '$1 $2', '$1$2'], $s) ?? $s;
        return trim(preg_replace('/\s+/', ' ', $s) ?? '');
    }

    /** The kinds of repair named in a message, or (for a price's own name) the one kind it is. */
    public static function kinds(string $text, bool $one = false): array
    {
        $out = [];
        foreach (self::REPAIRS as $kind => $words) {
            foreach ($words as $w) {
                if (!preg_match('/\b'.preg_quote($w, '/').'\b/', $text)) continue;
                $out[] = $kind;
                if ($one) return $out;
                $text = preg_replace('/\b'.preg_quote($w, '/').'\b/', ' ', $text) ?? $text;
            }
        }
        return array_values(array_unique($out));
    }

    private static function brands(string $text): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($w) => self::BRANDS[$w] ?? null, explode(' ', $text)))));
    }

    private static function namesDevice(string $text): bool
    {
        return preg_match('/\d|\b(se|x|xr|xs|flip|fold|tablet|laptop|watch|console|switch|macbook)\b/', $text) === 1;
    }

    /** The website models named in the message, and the ones it could mean ("iphone 17"). @return array{0: list<array>, 1: list<array>} */
    private static function models(string $text, array $items, array $asked): array
    {
        $brands = self::brands($text);
        $hits = $family = [];
        foreach ($items as $i) {
            $brand = self::norm($i['brand']); $mine = self::brands($brand) ?: [$brand];
            if ($brands && !array_intersect($brands, [...$mine, ...self::brands(self::norm($i['name']))])) continue;
            $name = self::norm($i['name']);
            $short = trim(preg_replace('/\b(samsung|galaxy|google|huawei|oneplus|honor|sony|motorola|oppo|xiaomi)\b/', '', $name) ?? '');
            $forms = [$name];
            if (preg_match('/^[a-z]/', $short) && preg_match('/\d/', $short)) $forms[] = $short;
            if (in_array((int) $i['deviceId'], $asked, true)) $forms[] = trim(preg_replace('/^\S+ /', '', $name) ?? '');
            foreach (array_unique(array_filter($forms, 'strlen')) as $f) {
                if (preg_match('/(^| )'.preg_quote($f, '/').'(?= |$)(?: (\S+))?/', $text, $m)) {
                    if (in_array($m[2] ?? '', self::VARIANTS, true)) continue;
                    $hits[] = [$f, $i]; continue 2;
                }
            }
            // "iphone 17": the start of longer names, when the message says nothing more exact.
            foreach (array_unique(array_filter($forms, 'strlen')) as $f) {
                $w = explode(' ', $f);
                for ($n = count($w) - 1; $n >= 1; $n--) {
                    $start = implode(' ', array_slice($w, 0, $n));
                    if (!preg_match('/\d/', $start) || (!in_array((int) $i['deviceId'], $asked, true) && !preg_match('/[a-z]/', $start))) break;
                    if (preg_match('/(^| )'.preg_quote($start, '/').'(?= |$)(?: (\S+))?/', $text, $m) && !in_array($m[2] ?? '', self::VARIANTS, true)) { $family[] = $i; continue 3; }
                }
            }
        }
        // "iphone 17 pro" also holds "iphone 17": only the longest names count.
        $keep = [];
        foreach ($hits as [$f, $i]) {
            if (!array_filter($hits, fn ($h) => $h[0] !== $f && str_contains(' '.$h[0].' ', ' '.$f.' '))) $keep[] = $i;
        }
        return $keep ? [$keep, []] : [[], $family];
    }
}
