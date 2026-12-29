<?php

namespace App\Services\AgentChat;

use App\Models\User;
use App\Services\RaLiveChatEva as Words;
use Illuminate\Support\Facades\DB;

/**
 * "Can you book iPhone 17 screen repair for a walk in customer" (owner, 29 Dec 2026). Opens Book Repair with the model, the
 * repair and Walk-in customer filled in. It only builds the address of the page: the person checks it and saves it themselves.
 * Only the shop's own models, repairs and prices are used, and small typing mistakes are put right first.
 */
final class RaAgentBooking
{
    /** Words that mistakes are put right to. The shop's own brand and model words are added. */
    private const KNOWN = ['book', 'booking', 'walk', 'walkin', 'walking', 'repair', 'customer', 'screen', 'display', 'battery', 'charging', 'camera', 'speaker', 'microphone', 'housing', 'glass', 'button', 'earpiece', 'software',
        'iphone', 'samsung', 'galaxy', 'pixel', 'google', 'huawei', 'macbook', 'motorola', 'ultra', 'water', 'damage'];
    /** Real words close to one of ours: never changed. */
    private const LEAVE = ['back', 'boom', 'boot', 'look', 'wall', 'work', 'bulk', 'books', 'booked', 'bookings', 'bookkeeping', 'customers', 'repairs', 'repaired', 'green', 'class', 'classic', 'later', 'wait', 'want', 'website', 'waiter', 'glasses'];
    private const PLEASE = '(?:please |hi |hey |hello |ok |okay |eva |can you |could you |will you |would you |can we |can i |could i |i want to |i want you to |i need to |i need you to |i need |i want |i would like to |id like to |lets |just |now |go ahead and |help me |to )*';
    /** Questions about bookings, and jobs that are not a new repair at the counter. */
    private const NOT_NOW = '/\b(how|why|where|when|what|which|who|many|cancel\w*|delete\w*|remove\w*|move|reschedul\w*|change|edit|find|show|list|search|open|print|refund\w*|website|online|page|settings?|offers?|banner|video|poster|advert|post|facebook|instagram|campaign|template|text|sms|email|booked|bookings|report|export|price|cost)\b/';
    private const OTHER = '/\b(how|why|cancel\w*|delete\w*|courier|parcel|royal mail|holiday|leave|day off|shift|demo|training|meeting|domain|page|settings?|offers?|website)\b/';

    /** @return array{0: string, 1: null, 2: ?string}|null what to say and the page to open, or null when this is not a request to book */
    public static function ask(User $u, string $body): ?array
    {
        if (mb_strlen($body) > 400 || !preg_match('/\p{L}/u', $body)) return null;
        $first = self::fix(Words::norm($body), self::KNOWN);
        if (!preg_match('/\b(book|booking|repair)\b/', $first)) return null;
        $shop = (int) $u->ra_shop_id;
        $models = self::models($shop);
        $t = self::fix($first, [...self::KNOWN, ...self::modelWords($models)]);
        // "a 17 pro max", "iphone 17promax" and "fix" are how people type it.
        $kinds = Words::kinds($t);
        $names = preg_match('/\d|\b(iphone|ipad|galaxy|samsung|pixel|macbook|huawei|xbox|playstation|switch)\b/', $t) === 1;
        $walk = preg_match('/\bwalk(?:ing|ed|s)? ?in\b|\bwalk(?:in|ing) (?:customer|person|client)\b|\bwalk customer\b/', $t) === 1;
        if (!self::wants($t, (bool) $kinds, $names, $walk)) return null;

        if (!RaAgentChat::opens($u, 'ra.fast_repair')) return ['Booking repairs is not switched on for you. Ask the shop owner.', null, null];
        $url = fn (array $with) => route('ra.fast_repair', array_filter($with + ['walk_in' => $walk ? 1 : null], fn ($v) => $v !== null && $v !== ''), false);
        $who = $walk ? ' for a walk-in customer' : '';
        $end = ' Check it and save it yourself. Nothing is booked yet.';
        if (!$names && !$kinds) return ["Opening Book Repair$who.$end", null, $url([])];

        if (!$models) return ["Opening Book Repair$who. Your shop has no phone models or repair prices yet, so I can't fill in the repair. ".(in_array($u->ra_role, ['owner', 'manager'], true) ? 'Add your devices and prices first.' : 'Ask the owner or a manager to add them.').' Nothing is booked yet.', null, $url([])];
        [$hits, $family] = Words::models($t, $models, []);
        $hits = array_values($hits);
        // The same phone listed twice: the one with repair prices is meant.
        $same = count(array_unique(array_map(fn ($m) => Words::norm($m['name']), $hits))) === 1;
        if ($same && count($hits) > 1) $hits = array_values(array_filter($hits, fn ($m) => self::services($shop, $m))) ?: [$hits[0]];
        $repair = implode(' and ', $kinds);
        if (count($hits) !== 1) {
            // Several models fit ("iphone 17" when the shop has only 17 Pro and 17 Air), or none does: the search shows what there is.
            $some = $hits ?: $family;
            $q = $some ? trim(self::start(array_column($some, 'name')).($same && $kinds ? ' '.self::search($kinds[0]) : '')) : trim(self::left($t).' '.($kinds[0] ?? ''));
            return [$some ? "Opening Book Repair$who. ".($same ? "{$some[0]['name']} is in your list more than once" : 'I found more than one model like that').", so pick the right one.$end"
                : ($names ? "Opening Book Repair$who. I can't find that model in your price list, so check the name there." : "Opening Book Repair$who. Pick the model for the $repair repair.").$end, null, $url(['q' => mb_substr($q, 0, 120)])];
        }
        $m = $hits[0];
        $rows = self::services($shop, $m);
        if (!$kinds) return ["Opening Book Repair with {$m['name']}$who. Pick the repair.$end", null, $url(['q' => $m['name']])];
        $add = $several = $missing = [];
        foreach ($kinds as $k) {
            $fits = array_values(array_filter($rows, fn ($r) => Words::kinds(Words::norm($r->repair_name), true) === [$k]));
            $one = self::one($fits, $t);
            if ($one) $add[] = $one; elseif ($fits) $several[] = $k; else $missing[] = $k;
        }
        $with = ['add' => implode(',', array_map(fn ($r) => $r->id, $add)), 'q' => $several ? $m['name'].' '.self::search($several[0]) : ($missing && $rows && !$add ? $m['name'] : null)];
        if ($missing) $with += ['model' => $m['deviceId'] ?: null, 'repair' => $missing[0]];
        $say = $add ? 'Opening Book Repair with '.$m['name'].' and '.implode(' and ', array_map(fn ($r) => $r->repair_name, $add)).' filled in'.$who.'.' : 'Opening Book Repair for '.$m['name'].$who.'.';
        if ($several) $say .= ' You have more than one '.implode(' and ', $several).' repair for it, so pick the right one.';
        if ($missing) $say .= ' '.$m['name'].' has no '.implode(' or ', $missing).' repair in your price list yet. '.(in_array($u->ra_role, ['owner', 'manager', 'cashier'], true) ? 'Type your price for it there.' : 'Ask a manager to add it.');
        return [$say.$end, null, $url($with)];
    }

    private static function wants(string $t, bool $kind, bool $device, bool $walk): bool
    {
        if (preg_match('/^'.self::PLEASE.'book(?:ing)?\b(.*)$/', $t, $m)) return !preg_match(self::OTHER, $t) && ($device || $kind || $walk || preg_match('/^(?: \w+){0,4} repair\b/', $m[1]));
        if (preg_match(self::NOT_NOW, $t)) return false;
        if (preg_match('/^'.self::PLEASE.'(?:make|create|start|add|log|new|raise|take|do|put|set up)\b.*\b(?:book(?:ing)?|repair (?:job|ticket)|(?:job|ticket) for)\b/', $t)) return $device || $kind || $walk || str_contains($t, 'repair');
        return preg_match('/\bbook(?:ing)?\b/', $t) === 1 && $device && ($kind || $walk);
    }

    /** Small mistakes put right: one wrong, missing, extra or swapped letter, two in a long word. */
    private static function fix(string $text, array $known): string
    {
        $known = array_values(array_unique($known)); $is = array_flip($known);
        return implode(' ', array_map(function ($w) use ($known, $is) {
            $n = strlen($w);
            if (isset($is[$w]) || in_array($w, self::LEAVE, true) || preg_match('/\d/', $w)) return $w;
            if (in_array($w, ['bok', 'boo', 'bbok', 'vook', 'nook', 'bpok'], true)) return 'book';
            if ($n < 4) return $w;
            $best = null; $far = 9;
            foreach ($known as $k) {
                $l = strlen($k);
                if ($k[0] !== $w[0] || abs($l - $n) > 2) continue;
                $d = levenshtein($w, $k);
                if ($d === 2 && $l === $n && count_chars($w, 1) === count_chars($k, 1)) $d = 1;
                if ($d <= ($l >= 7 && $n >= 6 ? 2 : 1) && $d < $far) [$best, $far] = [$k, $d];
            }
            return $best ?? $w;
        }, explode(' ', $text)));
    }

    /** The shop's own models: its catalogue, and older repairs that were typed in by name. */
    private static function models(int $shop): array
    {
        $out = [];
        $rows = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', 1)->orderBy('id')->get(['id', 'brand', 'model as name'])
            ->concat(DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', true)->whereNull('device_id')->distinct()->get(['device_brand as brand', 'device_model as name']));
        foreach ($rows as $r) {
            $key = mb_strtolower(trim($r->brand).'|'.trim($r->name));
            if (!isset($out[$key]) || isset($r->id)) $out[isset($out[$key]) ? $key.'|'.$r->id : $key] = ['deviceId' => (int) ($r->id ?? 0), 'brand' => (string) $r->brand, 'name' => trim((string) $r->name)];
        }
        return array_values($out);
    }

    private static function modelWords(array $models): array
    {
        $w = [];
        foreach ($models as $m) foreach (explode(' ', Words::norm($m['brand'].' '.$m['name'])) as $x) if (strlen($x) > 4 && preg_match('/^[a-z]+$/', $x)) $w[$x] = true;
        return array_keys($w);
    }

    private static function services(int $shop, array $m): array
    {
        return DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', true)
            ->where(fn ($q) => $m['deviceId'] ? $q->where('device_id', $m['deviceId'])->orWhere(fn ($x) => $x->whereNull('device_id')->where('device_brand', $m['brand'])->where('device_model', $m['name']))
                : $q->whereNull('device_id')->where('device_brand', $m['brand'])->where('device_model', $m['name']))->orderBy('id')->get(['id', 'repair_name'])->all();
    }

    /** The one repair they mean. Several of the same kind: the one whose whole name they typed ("screen oled"), or none. */
    private static function one(array $rows, string $t): ?object
    {
        if (count($rows) < 2) return $rows[0] ?? null;
        $said = explode(' ', $t); $best = []; $most = 0;
        foreach ($rows as $r) {
            $w = array_diff(explode(' ', Words::norm($r->repair_name)), ['repair', 'replacement', 'replace', 'fix']);
            if (!$w || array_diff($w, $said) || count($w) < $most) continue;
            $best = count($w) > $most ? [$r] : [...$best, $r]; $most = count($w);
        }
        return count($best) === 1 ? $best[0] : null;
    }

    /** How Book Repair's own search finds a kind of repair. */
    private static function search(string $kind): string
    {
        return ['charging' => 'charg', 'back glass' => 'back', 'camera glass' => 'camera'][$kind] ?? $kind;
    }

    /** The words that several model names start with. */
    private static function start(array $names): string
    {
        $w = explode(' ', $names[0]);
        foreach ($names as $n) foreach (explode(' ', $n) + array_fill(0, count($w), '') as $k => $x) if (isset($w[$k]) && mb_strtolower($w[$k]) !== mb_strtolower($x)) $w = array_slice($w, 0, $k);
        return implode(' ', $w) ?: $names[0];
    }

    /** What is left of an unknown model: "nokia 3310". */
    private static function left(string $t): string
    {
        return preg_match('/\b((?:[a-z]+ )?[a-z]*\d+[a-z]*(?: (?:pro|max|plus|mini|ultra|fe|lite|air))*)\b/', preg_replace('/\b(book|booking|repair|a|an|the|for|in|can|you|please|my|one)\b/', ' ', $t), $m) ? trim(preg_replace('/\s+/', ' ', $m[1])) : '';
    }
}
