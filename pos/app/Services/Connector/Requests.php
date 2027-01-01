<?php

namespace App\Services\Connector;

use App\Models\User;
use App\Services\AgentPro\{EvaHands, HandsRules};
use App\Services\RaMfaDeferral;
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Support\Str;

/**
 * Every save an assistant asks for. It is written down first, with exactly what it holds, and then waits for what config/ra_eva_hands.php says:
 * nothing, a yes in the chat, or the person's own tap in the POS or the staff app. Only this class runs one, and each one runs once.
 */
final class Requests
{
    /** Boxes that make one save one save. The page or this server fills them in, never the assistant. */
    private const ONCE = '/^(.*_)?(request_key|idempotency_key|booking_key|checkout_token|payment_token|dispatch_key|batch_key|return_token|refund_token|operation_key|submission_key|client_ref|request_uuid|check_key)$|^(key|uuid|token)$/';

    public static function once(string $name): bool
    {
        return preg_match(self::ONCE, $name) === 1;
    }

    /** What this save needs. A connector may be stricter than the shared rules, never looser. */
    public static function needs(User $u, string $method, string $address, array $fields = [], ?string $assistant = null): string
    {
        [$path, $q] = explode('?', $address, 2) + [1 => ''];
        parse_str($q, $more); $fields = [$fields, $more]; // the POS reads a box in the address as if it were in the form
        if (HandsRules::match(config('ra_connector.person_only'), $path)) return HandsRules::PERSON;
        $trader = $assistant === 'claude' ? ClaudePilot::trader($u, $path, $fields) : null;
        if ($trader) return HandsRules::PERSON;
        // Only the Eva-specific hold is omitted. Keep the shared person-only list and approval groups.
        $g = HandsRules::group($method, $path, $fields, $trader === '' ? null : $u);
        if ($assistant === 'claude' && $g !== HandsRules::PERSON &&
            (strtoupper($method) === 'DELETE' || HandsRules::tells($fields))) return HandsRules::TAP;
        if ($trader === '' && $g === HandsRules::NONE) return HandsRules::CHAT;
        return $g === HandsRules::NONE && HandsRules::onePrice($path) ? HandsRules::CHAT : $g;
    }

    /**
     * Writes a save down. One that needs no question runs straight away.
     *
     * @param array{method: string, address: string, fields: array, title: string, lines?: list<array>, near?: string, from?: string, json?: bool} $job
     */
    public static function propose(User $u, object $link, array $job, bool $again = false): array
    {
        $job['address'] = Runner::plain($job['address']);
        parse_str((string) parse_url($job['address'], PHP_URL_QUERY), $more);
        if ($more) $job['lines'] = [...$job['lines'] ?? [], ...Jobs::lines($u, $more)]; // so the card shows those too
        $method = strtoupper($job['method']); $route = Runner::route($method, $job['address']);
        if (!$route || $method === 'GET' || $method === 'HEAD') return ['refused' => 'There is no such job in the POS.'];
        $needs = self::needs($u, $method, $job['address'], $job['fields'], $link->assistant); $name = (string) $route->getName();
        if ($link->assistant==='chatgpt' && ChatGptData::needsCustomerPermission($job['address'],$job['fields'])) {
            if (!Connector::sees((int)$u->ra_shop_id,'chatgpt')) return ['refused'=>'Customer permissions are off.'];
            if ($needs!==HandsRules::PERSON) $needs=HandsRules::TAP;
        }
        if ($needs === HandsRules::PERSON) {
            Connector::log($link, 'save', 'refused', $name);
            if ($link->assistant === 'claude' && ($reason = ClaudePilot::trader($u, explode('?', $job['address'])[0], [$job['fields'], $more]))) return ['refused' => $reason];
            return ['refused' => 'This one is only ever done by the person themselves, in the POS. A yes to you does not change that.', 'open' => self::personPage($job['from'] ?? null)];
        }
        $print = self::print($u, $method, $job['address'], $job['fields']);
        return self::write($u, $link, $job, $needs, $name, $print, $method, $again);
    }

    private static function write(User $u, object $link, array $job, string $needs, string $name, string $print, string $method, bool $again): array
    {
        [$row, $new] = DB::transaction(function () use ($u, $link, $job, $needs, $name, $print, $method, $again) {
            DB::table('ra_connector_links')->where('id', $link->id)->lockForUpdate()->first(); // two calls at once: the second waits, then finds the first
            $same = DB::table('ra_connector_requests')->where('user_id', $u->id)->where('fingerprint', $print)->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('link_id', $link->id)->where('status', 'waiting')->where('expires_at', '>', now()))
                ->orWhere(fn ($q) => $q->whereIn('status', ['done', 'running'])->where('updated_at', '>', now()->subMinutes((int) config('ra_connector.again_minutes')))))->orderByDesc('id')->first();
            if ($same && ($same->status !== 'done' || !$again)) return [$same, false];
            do $ref = strtoupper(Str::random(4).'-'.Str::random(4)); while (DB::table('ra_connector_requests')->where('ref', $ref)->exists());
            $id = DB::table('ra_connector_requests')->insertGetId(['ref' => $ref, 'link_id' => $link->id, 'ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'assistant' => $link->assistant,
                'needs' => $needs, 'status' => 'waiting', 'route' => mb_substr($name, 0, 120), 'fingerprint' => $print,
                'details' => Crypt::encryptString(json_encode(['method' => $method, 'address' => $job['address'], 'fields' => $job['fields'], 'title' => $job['title'], 'lines' => $job['lines'] ?? [], 'near' => $job['near'] ?? '', 'from' => $job['from'] ?? null, 'json' => $job['json'] ?? false, 'do' => $job['do'] ?? null], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
                'expires_at' => now()->addMinutes((int) config('ra_connector.yes_minutes')), 'created_at' => now(), 'updated_at' => now()]);
            return [DB::table('ra_connector_requests')->find($id), true];
        });
        if (!$new && $link->assistant === 'chatgpt' && (int) $row->link_id !== (int) $link->id) return ['status' => $row->status, 'saved' => $row->status === 'done', 'note' => 'This exact save was already submitted in another connection. Open the POS to check it.'];
        if (!$new && $row->status !== 'waiting') return ['reference' => $row->ref, 'status' => $row->status] + ($row->status === 'done' ? ['saved' => true, 'note' => 'This exact save was already done a moment ago, so it was not done twice. If the person really wants a second one, send it again with second_one true.', 'result' => self::result($row)] : ['note' => 'This exact save is being done now.']);
        if ($needs === HandsRules::NONE) return self::run($u, $link, $row, 'chat');
        if ($new) Connector::log($link, 'asked', $needs === HandsRules::TAP ? 'waits_tap' : 'waits_yes', $name, $row->ref);
        return self::waiting($u, $link, $row);
    }

    /** What the assistant is told about one that waits. */
    private static function waiting(User $u, object $link, object $row): array
    {
        $d = self::details($row); $see = Connector::sees((int) $u->ra_shop_id, $link->assistant);
        $out = ['reference' => $row->ref, 'status' => 'waiting', 'saved' => false, 'will_do' => $see || EvaHands::known([$d['title']]) ? $d['title'] : 'Save', 'with' => self::told($d['lines'], $see), 'until' => \Illuminate\Support\Carbon::parse($row->expires_at)->toIso8601String()];
        if ($see && $d['near'] !== '') $out['about'] = $d['near'];
        return $out + ($row->needs === HandsRules::TAP
            ? ['needs' => 'tap', 'yes_page' => Connector::page('/pos/connected-apps/yes/'.$row->ref), 'next' => 'Nothing is saved yet. The person must tap Yes themselves, in the POS or the staff app, or on yes_page. Give them that link. A yes typed to you is not enough, and you cannot tap it. Then call check_request with the reference.']
            : ['needs' => 'yes_in_chat', 'next' => 'Nothing is saved yet. Tell the person exactly what will be saved and ask. Only after they say yes, call confirm_request with this reference and their words. If they want something different, prepare it again.']);
    }

    /** What will change, as the person's own words went in. Without leave to see customers, what the form held before is left out. */
    private static function told(array $lines, bool $see): array
    {
        return array_map(function ($l) use ($see) {
            $out = ['box' => $l['label'], 'now' => $l['now']];
            // A choice sent as a number would come back as a name, and a label can hold one: then only what was sent is said.
            if (!$see && empty($l['open']) && isset($l['box'])) $out = ['box' => EvaHands::known([$l['label']]) ? $l['label'] : $l['box'], 'now' => $l['sent']];
            if (($see || !empty($l['open'])) && $l['was'] !== '') $out['was'] = Page::redact((string) $l['was']); // "open": a price of the shop's own
            if ($see && !empty($l['name'])) $out['that_is'] = $l['name'];
            return $out;
        }, array_slice($lines, 0, 60));
    }

    /** The person said yes in the chat. Only for saves where that is enough. */
    public static function confirm(User $u, object $link, string $ref, string $words): array
    {
        $row = self::find($u, $ref);
        if (!$row || (int) $row->link_id !== (int) $link->id) return ['refused' => 'There is no such reference in this connection. Prepare it again.'];
        if ($row->status !== 'waiting') return self::state($u, $link, $row);
        if ($row->needs !== HandsRules::CHAT) return ['refused' => 'This one needs the person\'s own tap on Yes in the POS or the staff app. Their words to you are not enough.', 'yes_page' => Connector::page('/pos/connected-apps/yes/'.$row->ref)];
        if (preg_match('/\p{L}{2}|👍|\bk\b|y/iu', $words) !== 1) return ['refused' => 'Ask the person first, then send the words they said.'];
        if (preg_match('/^\W*(no|nope|don.?t|do not|stop|cancel|wait|not yet)\b/iu', $words) === 1) return self::decline($u, $row, 'chat', $link);
        if ($link->assistant === 'claude' && !preg_match('/^(?:yes(?: please)?|ok(?:ay)?(?: book it)?|confirm|go ahead|do it|👍)[.!]?$/iuD', trim($words))) {
            return ['refused' => 'Ask for a clear yes to this exact change. Nothing was saved.'];
        }
        return self::run($u, $link, $row, 'chat');
    }

    /** The person's own answer on a card. $fresh: they typed a two-step code in this sign-in. */
    public static function tap(User $u, string $ref, bool $yes, string $in, bool $fresh = false): array
    {
        $row = self::find($u, $ref);
        if (!$row) return ['refused' => 'There is nothing waiting with that reference.'];
        $link = DB::table('ra_connector_links')->find($row->link_id);
        if ($row->status !== 'waiting' || now()->greaterThan($row->expires_at)) return self::state($u, $link, $row);
        if (!$yes) return self::decline($u, $row, $in, $link);
        if (!$link || $link->revoked_at || !Links::person($link)) return ['refused' => 'That connection has ended, so nothing was saved.'];
        if (!$fresh && self::sensitive($row)) return ['code_first' => true, 'refused' => 'This needs your two-step code. Do it on the POS website.'];
        return self::run($u, $link, $row, $in, $fresh);
    }

    /** Does the POS ask for a two-step code for this one, whoever does it? */
    public static function sensitive(object $row): bool
    {
        return RaMfaDeferral::protectedRoute((string) $row->route);
    }

    /** The assistant drops one that still waits. */
    public static function drop(User $u, object $link, object $row): array
    {
        return $row->status === 'waiting' ? self::decline($u, $row, 'chat', $link) : self::state($u, $link, $row);
    }

    private static function decline(User $u, object $row, string $in, ?object $link): array
    {
        $n = DB::table('ra_connector_requests')->where('id', $row->id)->where('status', 'waiting')->update(['status' => 'declined', 'answered_in' => $in, 'answered_at' => now(), 'updated_at' => now()]);
        if ($n && $link) Connector::log($link, 'answer', 'declined', $row->route, $row->ref);
        return ['reference' => $row->ref, 'status' => 'declined', 'saved' => false];
    }

    /** Does it, once. Whoever changes "waiting" to "running" is the only one who runs it. */
    private static function run(User $u, object $link, object $row, string $in, bool $fresh = false): array
    {
        $d = self::details($row);
        if ($link->assistant==='chatgpt' && ChatGptData::needsCustomerPermission($d['address'],$d['fields']) && (!Connector::sees((int)$u->ra_shop_id,'chatgpt') || $in==='chat'))
            return ['refused'=>'Customer record permissions or native approval are required.'];
        // The rules may have changed since it was written down.
        $needs = self::needs($u, $d['method'], $d['address'], $d['fields'], $link->assistant);
        $rank = [HandsRules::NONE => 0, HandsRules::CHAT => 1, HandsRules::TAP => 2, HandsRules::PERSON => 3];
        if ($rank[$needs] > $rank[$in === 'chat' ? $row->needs : HandsRules::TAP]) return ['refused' => 'The shop\'s rules for this changed. Prepare it again.'];
        $mine = DB::table('ra_connector_requests')->where('id', $row->id)->where('status', 'waiting')->where('expires_at', '>', now())
            ->update(['status' => 'running', 'answered_in' => $in, 'answered_at' => now(), 'updated_at' => now()]);
        if (!$mine) return self::state($u, $link, DB::table('ra_connector_requests')->find($row->id));
        $r = !empty($d['do']) ? Jobs::run($u, $d) : Runner::run($u, $link, $d['method'], $d['address'], $d['fields'], ['json' => $d['json'], 'from' => $d['from'] ?? null, 'fresh' => $fresh]);
        $ok = $r['status'] < 400 && !$r['wrong'] && !$r['file'];
        $json = is_array($r['json']) ? $r['json'] : null;
        if ($ok && $json !== null && (($json['ok'] ?? null) === false || ($json['success'] ?? null) === false)) { $ok = false; $r['wrong'] = [(string) ($json['message'] ?? $json['error'] ?? 'The POS did not accept it.')]; }
        if (!$ok && $link->assistant === 'claude') {
            $r['wrong'] = [ClaudePilot::reason($r['status'], $r['wrong'])];
            $r['to'] = null;
        }
        $res = ['ok' => $ok, 'says' => $ok ? $r['says'] : $r['wrong'], 'to' => $r['to'], 'away' => $r['away'], 'json' => $ok ? self::small($json) : null];
        if ($r['file']) $res['says'] = ['The POS made a file. Open the page in the POS to get it.'];
        DB::table('ra_connector_requests')->where('id', $row->id)->update(['status' => $ok ? 'done' : 'refused', 'result' => Crypt::encryptString(json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)), 'updated_at' => now()]);
        Connector::log($link, 'save', $ok ? 'done' : 'not_saved', $row->route, $row->ref);
        if ($ok) Connector::audit($u, 'connector.saved', ['ref' => $row->ref, 'route' => $row->route, 'assistant' => $link->assistant, 'answered_in' => $in]);
        return self::state($u, $link, DB::table('ra_connector_requests')->find($row->id));
    }

    /** How one stands, for the assistant. */
    public static function state(User $u, ?object $link, object $row): array
    {
        if ($row->status === 'waiting' && now()->greaterThanOrEqualTo($row->expires_at)) {
            DB::table('ra_connector_requests')->where('id', $row->id)->where('status', 'waiting')->update(['status' => 'expired', 'updated_at' => now()]);
            $row->status = 'expired';
        }
        if ($row->status === 'waiting' && $link) return self::waiting($u, $link, $row);
        $out = ['reference' => $row->ref, 'status' => $row->status, 'saved' => $row->status === 'done'];
        return $out + match ($row->status) {
            'done' => ['result' => self::result($row)],
            'refused' => ['why' => self::result($row), 'next' => 'The POS did not save it. Put right what it says and prepare it again.'],
            'declined' => ['next' => 'The person said no. Do not ask again unless they do.'],
            'expired' => ['next' => 'It waited too long or the connection ended, so nothing was saved. Prepare it again if they still want it.'],
            default => ['next' => now()->subMinutes(5)->greaterThan($row->updated_at) ? 'It started but never reported back. Look at the page to see whether it was saved. Do not send it again before that.' : 'It is being done now. Check again in a moment.'],
        };
    }

    /** What the POS said, as far as this shop lets the assistant hear it. */
    private static function result(object $row): array
    {
        $r = $row->result ? json_decode(Crypt::decryptString($row->result), true) : []; $says = $r['says'] ?? [];
        if (!Connector::sees((int) $row->ra_shop_id, $row->assistant)) {
            $known = EvaHands::known($says);
            // Why something was refused is wording from the POS itself, but it may quote what was typed.
            return ['says' => $known ?: [($r['ok'] ?? false) ? 'Saved.' : 'Not saved. Look at the page in the POS for the reason.']] + (isset($r['json']['repair_id']) ? ['repair_number' => (int) $r['json']['repair_id']] : []);
        }
        return array_filter(['says' => array_map([Page::class, 'redact'], $says) ?: [($r['ok'] ?? false) ? 'Saved.' : 'Not saved.'], 'now_on' => $r['to'] ?? null, 'details' => $r['json'] ?? null, 'note' => ($r['away'] ?? false) ? 'The next step is on another website. The person does that in the POS.' : null]);
    }

    /** An answer meant for a page's own script, without keys, links to pay, or more than a few hundred words. */
    private static function small(mixed $j, int $deep = 0): mixed
    {
        if (is_string($j)) return Page::redact(mb_substr($j, 0, 300));
        if (!is_array($j)) return $j;
        if ($deep > 3) return null;
        $out = [];
        foreach (array_slice($j, 0, 30, true) as $k => $v) if (!is_string($k) || (!Page::secret($k) && !preg_match('/html|url|link|svg|qr/i', $k))) $out[$k] = self::small($v, $deep + 1);
        return $out;
    }

    // ---- cards ------------------------------------------------------------------------------------------------

    public static function find(User $u, string $ref): ?object
    {
        return DB::table('ra_connector_requests')->where('ref', strtoupper(trim($ref)))->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->first();
    }

    /** Cards waiting for this person's tap. */
    public static function cards(User $u): \Illuminate\Support\Collection
    {
        return DB::table('ra_connector_requests')->where('user_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)->where('status', 'waiting')->where('needs', HandsRules::TAP)->where('expires_at', '>', now())
            ->whereIn('link_id', DB::table('ra_connector_links')->where('user_id', $u->id)->whereNull('revoked_at')->select('id'))->orderBy('id')->limit(20)->get()->map(fn ($r) => self::card($r));
    }

    /** A card in the POS's words. Nothing on it was written by the assistant except the values the person will see saved. */
    public static function card(object $r): array
    {
        $d = self::details($r);
        return ['ref' => $r->ref, 'assistant' => Connector::name($r->assistant), 'title' => $d['title'], 'near' => $d['near'], 'lines' => $d['lines'], 'status' => $r->status, 'needs' => $r->needs, 'sensitive' => self::sensitive($r),
            'until' => \Illuminate\Support\Carbon::parse($r->expires_at)->timezone('Europe/London')->format('H:i'), 'where' => $d['method'] === 'DELETE' || preg_match('/permanent|erase|delete|remove|void|scrap|wipe|cancel/i', explode('?', $d['address'])[0]) ? 'This deletes or cancels something.' : null, 'address' => $d['address'], 'page' => $d['from'] ?? null];
    }

    /** What the POS said about one, in full, for the person whose card it was. */
    public static function says(User $u, string $ref): string
    {
        $r = self::find($u, $ref); $d = $r?->result ? json_decode(Crypt::decryptString($r->result), true) : [];
        return implode(' ', $d['says'] ?? []);
    }

    private static function details(object $r): array
    {
        return json_decode(Crypt::decryptString($r->details), true) + ['lines' => [], 'near' => '', 'title' => 'Save', 'fields' => [], 'json' => false];
    }

    /** The same save by the same person has the same print, whichever one-time key the page gave it. */
    private static function print(User $u, string $method, string $address, array $fields): string
    {
        $clean = function (array $a) use (&$clean) {
            $out = [];
            foreach ($a as $k => $v) if (!is_string($k) || (!in_array($k, ['_token', '_method'], true) && !(self::once($k) && is_string($v) && Str::isUuid($v)))) $out[$k] = is_array($v) ? $clean($v) : (string) (is_bool($v) ? (int) $v : $v);
            if (!array_is_list($out)) ksort($out);
            return $out;
        };
        return hash_hmac('sha256', json_encode([$u->id, $method, $address, $clean($fields)], JSON_PARTIAL_OUTPUT_ON_ERROR), (string) config('app.key'));
    }

    private static function personPage(?string $from): string
    {
        return Connector::page($from && Runner::route('GET', $from) ? $from : '/pos');
    }

    /** For the staff app's alerts: something waits for this one person's tap. It does not say what. */
    public static function pushes(\DateTimeInterface $since): array
    {
        if (!Connector::live()) return [];
        return DB::table('ra_connector_requests')->where('status', 'waiting')->where('needs', HandsRules::TAP)->where('created_at', '>=', $since)->where('expires_at', '>', now())->limit(500)->get(['ref', 'ra_shop_id', 'user_id', 'assistant'])
            ->map(fn ($r) => ['shop' => (int) $r->ra_shop_id, 'kind' => 'connector_yes', 'ref' => $r->ref, 'user' => (int) $r->user_id, 'title' => Connector::name($r->assistant).' needs your yes', 'body' => 'Open Repair Access to see what it is, then tap Yes or No.', 'data' => ['connector' => 1]])->all();
    }
}
