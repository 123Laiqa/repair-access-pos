<?php

namespace App\Services\Marketing\Social;

use App\Models\User;
use App\Http\Controllers\RaFastRepairController;
use App\Services\Marketing\Screens\{JobChannels, Screens};
use App\Services\RaWebsiteSettings;
use App\Services\WhatsApp\RaWhatsAppNumbers;
use App\Support\RaActiveBranch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * People who wrote to the shop, the ones ready to book or buy first. The sorting and the replies are plain rules:
 * nobody's message is sent to an AI. Nothing is answered or booked without a person's tap.
 */
final class BuyerMessages
{
    public const LABELS = ['book' => ['Wants to book', 'cal', 'Answer these first'], 'buy' => ['Wants to buy', 'bag', 'Answer these first'], 'price' => ['Asked a price', 'chat', 'May come back'], 'else' => ['Everyone else', 'people', 'No hurry']];
    public const CHANNELS = ['facebook' => ['Facebook', 'people'], 'instagram' => ['Instagram', 'camera'], 'whatsapp' => ['WhatsApp', 'chat']];

    private static function no(string $why, string $field = 'reply'): never { throw ValidationException::withMessages([$field => $why]); }

    // ---- Coming in ----

    /** A Facebook or Instagram message or comment. Nothing calls this until Facebook has approved the app. */
    public static function receive(int $shop, string $channel, string $kind, string $person, ?string $who, string $body, string $externalId, CarbonImmutable $at): ?int
    {
        if (!in_array($channel, ['facebook', 'instagram'], true) || !in_array($kind, ['message', 'comment'], true) || trim($body) === '' || !Social::on($shop)) return null;
        return DB::transaction(function () use ($shop, $channel, $kind, $person, $who, $body, $externalId, $at) {
            $key = ['ra_shop_id' => $shop, 'channel' => $channel, 'kind' => $kind, 'person_key' => mb_substr($person, 0, 120)];
            DB::table('ra_buyer_threads')->insertOrIgnore($key + ['who' => mb_substr((string) $who, 0, 120) ?: null, 'last_in_at' => $at->utc(), 'created_at' => now(), 'updated_at' => now()]);
            $t = DB::table('ra_buyer_threads')->where($key)->lockForUpdate()->first();
            if (DB::table('ra_buyer_messages')->insertOrIgnore(['ra_buyer_thread_id' => $t->id, 'direction' => 'in', 'body' => mb_substr($body, 0, 4000), 'external_id' => mb_substr($externalId, 0, 190), 'said_at' => $at->utc(), 'created_at' => now(), 'updated_at' => now()])) self::sort($t, $body, $at);

            return (int) $t->id;
        });
    }

    /** WhatsApp messages stay where the inbox keeps them; this only sorts the people. */
    private static function whatsapp(int $shop): void
    {
        if (!RaWhatsAppNumbers::enabled() || !Schema::hasTable('ra_whatsapp_messages')) return;
        $new = DB::table('ra_whatsapp_messages')->where('ra_shop_id', $shop)->where('direction', 'in')->where('created_at', '>=', now()->subDays(14))->selectRaw('phone_e164, MAX(id) id')->groupBy('phone_e164')->limit(300)->get();
        $have = DB::table('ra_buyer_threads')->where('ra_shop_id', $shop)->where('channel', 'whatsapp')->get()->keyBy('person_key'); $last = DB::table('ra_whatsapp_messages')->whereIn('id', $new->pluck('id'))->get()->keyBy('id');
        $out = DB::table('ra_whatsapp_messages')->where('ra_shop_id', $shop)->where('direction', 'out')->where('status', '!=', 'failed')->whereIn('phone_e164', $new->pluck('phone_e164'))->groupBy('phone_e164')->selectRaw('phone_e164, MAX(created_at) at')->pluck('at', 'phone_e164');
        $names = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereIn('id', $last->pluck('ra_customer_id')->filter())->pluck('name', 'id');
        foreach ($new as $n) {
            $m = $last[$n->id]; $at = CarbonImmutable::parse($m->created_at); $t = $have[$n->phone_e164] ?? null; $sent = $out[$n->phone_e164] ?? null;
            if (!$t) { DB::table('ra_buyer_threads')->insertOrIgnore(['ra_shop_id' => $shop, 'channel' => 'whatsapp', 'kind' => 'message', 'person_key' => $n->phone_e164, 'who' => $names[$m->ra_customer_id] ?? null, 'last_in_at' => $at, 'last_out_at' => $sent, 'created_at' => now(), 'updated_at' => now()]); $t = DB::table('ra_buyer_threads')->where('ra_shop_id', $shop)->where('channel', 'whatsapp')->where('person_key', $n->phone_e164)->first(); self::sort($t, $m->body, $at); }
            elseif ($at->gt(CarbonImmutable::parse($t->last_in_at))) self::sort($t, $m->body, $at);
            if ($t->last_out_at !== $sent) DB::table('ra_buyer_threads')->where('id', $t->id)->update(['last_out_at' => $sent]);
        }
    }

    private static function sort(object $t, string $body, CarbonImmutable $at): void
    {
        [$label, $why] = self::label($body);
        // Someone a person moved stays where they were put for that conversation: a month's silence starts a new one.
        $kept = $t->moved_by && $at->lt(CarbonImmutable::parse($t->last_in_at)->addDays(30));
        // "thanks" after "can I come in today" does not make them any less ready to book.
        if (!$kept && $label === 'else' && $t->label && $t->label !== 'else' && !preg_match(self::BYE, $body) && $at->lt(CarbonImmutable::parse($t->last_in_at)->addDays(2))) $kept = true;
        DB::table('ra_buyer_threads')->where('id', $t->id)->update(['last_in_at' => $at->max(CarbonImmutable::parse($t->last_in_at))->utc(), 'updated_at' => now()] + ($kept ? [] : ['label' => $label, 'why' => $why, 'moved_by' => null, 'ra_repair_id' => null]));
    }

    private const BYE = '/no longer|not interested|changed my mind|sorted (it|now)|got it (fixed|done) (else|already)|\bcancel\b/i';

    /** Plain words, and the reason in plain words. @return array{0:string,1:string} */
    public static function label(string $text): array
    {
        $t = str_replace('’', "'", mb_strtolower($text)); $day = preg_match('/\b(today|tomorrow|tonight|monday|tuesday|wednesday|thursday|friday|saturday|sunday|this week|this afternoon|this morning)\b/', $t, $m) ? $m[1] : null;
        if (preg_match(self::BYE, $t)) return ['else', 'They said they no longer need it.'];
        $work = preg_match('/screen|batter|charg|repair|fix|broken|smash|crack|camera|speaker|water|back glass|won\'?t turn/', $t);
        if (preg_match('/\b(book|appointment|drop (it|my|this) (in|off)|bring (it|my|this|in)|come in|pop in|fit me in|slot|walk in)\b/', $t) && !preg_match('/\b(where|when) (is|are) my\b/', $t)) return ['book', $day ? "They asked to come in $day." : 'They asked to come in or book.'];
        if ($work && ($day || preg_match('/\b(i\'?m free|how soon|same day|now)\b/', $t))) return ['book', $day ? "They need a repair and said $day." : 'They need a repair soon.'];
        if (preg_match('/\b(still (for sale|available|got|have)|in stock|for sale|do you (sell|have|stock)|can i buy|want to buy|i\'?ll (take|have) it|reserve|put (it|one) (by|aside|to one side))\b/', $t)) return ['buy', 'They asked about something you sell.'];
        if (preg_match('/how much|\bprices?\b|\bcosts?\b|\bquote\b|£|\bcharge for\b/', $t)) return ['price', 'They asked a price and gave no day.'];

        return ['else', 'Nothing about booking, buying or a price.'];
    }

    // ---- The list ----

    /** @return list<int> */
    private static function branches(User $u): array { return RaActiveBranch::allowed($u)->pluck('id')->map(fn ($i) => (int) $i)->all(); }

    private static function mine(User $u)
    {
        return DB::table('ra_buyer_threads')->where('ra_shop_id', $u->ra_shop_id)->where(fn ($q) => $q->whereNull('ra_branch_id')->orWhereIn('ra_branch_id', self::branches($u)));
    }

    /** Still open: written in the last week, not booked in, and not answered since. */
    private static function open(User $u)
    {
        return self::mine($u)->where('last_in_at', '>=', now()->subDays(7))->whereNull('ra_repair_id')->where(fn ($q) => $q->whereNull('last_out_at')->orWhereColumn('last_out_at', '<', 'last_in_at'));
    }

    /** Ready to book or buy, for the badge in the menu. */
    public static function waiting(User $u): int
    {
        return self::open($u)->whereIn('label', ['book', 'buy'])->count();
    }

    /** @return Collection<int, object> first the ones ready to book or buy, then prices, then everyone else; the newest first in each */
    public static function list(User $u): Collection
    {
        self::whatsapp((int) $u->ra_shop_id);
        $rows = self::open($u)->orderByRaw("CASE label WHEN 'book' THEN 0 WHEN 'buy' THEN 0 WHEN 'price' THEN 1 ELSE 2 END")->orderByDesc('last_in_at')->limit(200)->get();
        $said = DB::table('ra_buyer_messages')->whereIn('id', DB::table('ra_buyer_messages')->whereIn('ra_buyer_thread_id', $rows->pluck('id'))->where('direction', 'in')->groupBy('ra_buyer_thread_id')->selectRaw('MAX(id)'))->pluck('body', 'ra_buyer_thread_id');
        $phones = $rows->where('channel', 'whatsapp')->pluck('person_key');
        $wa = $phones->isEmpty() ? collect() : DB::table('ra_whatsapp_messages')->whereIn('id', DB::table('ra_whatsapp_messages')->where('ra_shop_id', $u->ra_shop_id)->whereIn('phone_e164', $phones)->where('direction', 'in')->groupBy('phone_e164')->selectRaw('MAX(id)'))->pluck('body', 'phone_e164');

        return $rows->each(function ($t) use ($said, $wa) { self::dress($t); $t->said = $t->channel === 'whatsapp' ? ($wa[$t->person_key] ?? '') : ($said[$t->id] ?? ''); });
    }

    private static function dress(object $t): void
    {
        $t->label ??= 'else'; $t->name = $t->who ?: ($t->channel === 'whatsapp' ? $t->person_key : 'Someone on '.self::CHANNELS[$t->channel][0]); $t->first = $t->who ? explode(' ', trim($t->who))[0] : null;
        $t->at = CarbonImmutable::parse($t->last_in_at, 'UTC')->tz('Europe/London'); $t->by = $t->kind === 'comment' ? $t->at->addDays(7) : $t->at->addHours(24); $t->late = $t->by->isPast();
    }

    public static function find(User $u, int $id): object
    {
        $t = self::mine($u)->where('id', $id)->first(); abort_unless($t, 404); self::dress($t);
        $t->messages = $t->channel === 'whatsapp'
            ? DB::table('ra_whatsapp_messages')->where('ra_shop_id', $u->ra_shop_id)->where('phone_e164', $t->person_key)->orderByDesc('id')->limit(6)->get(['direction', 'body', 'created_at as said_at', 'status'])->where('status', '!=', 'failed')->reverse()->values()
            : DB::table('ra_buyer_messages')->where('ra_buyer_thread_id', $id)->orderByDesc('id')->limit(6)->get(['direction', 'body', 'said_at'])->reverse()->values();
        $t->said = (string) $t->messages->where('direction', 'in')->pluck('body')->last();

        return $t;
    }

    // ---- What the POS knows about it ----

    /** @return array{service:?object, product:?object, stock:?int, times:list<array{day:string,time:string,text:string}>, asks:?string, branch:?object} */
    public static function facts(User $u, object $t): array
    {
        $shop = (int) $u->ra_shop_id; $mine = self::branches($u); $b = Facts::branch($shop, $t->ra_branch_id ? (int) $t->ra_branch_id : ((int) RaActiveBranch::id($u) ?: null)); if ($b && !in_array((int) $b->id, $mine, true)) $b = Facts::branch($shop, $mine[0] ?? null);
        $text = $t->messages->where('direction', 'in')->pluck('body')->join(' '); $f = ['service' => null, 'product' => null, 'stock' => null, 'times' => [], 'asks' => null, 'branch' => $b];
        if ($t->label === 'buy') {
            if ($p = self::product($shop, $text)) { $f['product'] = $p; $f['stock'] = $b ? (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $b->id)->where('ra_product_id', $p->id)->sum('quantity') : null; }
            else $f['asks'] = 'Which item is it? Eva could not find it in your stock.';
        } elseif ($t->label !== 'else') {
            [$f['service'], $f['asks']] = self::service($shop, $text);
        }
        if ($t->label === 'book' && $b) $f['times'] = self::times($shop, (int) $b->id, $text);

        return $f;
    }

    /** Whole words, so "13" never matches "13 Pro" or "S213". @return list<string> */
    private static function words(string $t): array
    {
        $t = mb_strtolower(str_replace('+', ' plus', $t)); $t = preg_replace('/\b(iphone|ipad|galaxy|pixel)(\d)/', '$1 $2', $t); $t = preg_replace('/(\d)(pro|plus|max|mini|ultra)\b/', '$1 $2', $t);
        return array_values(array_filter(preg_split('/[^a-z0-9]+/', preg_replace('/\bpromax\b/', 'pro max', $t))));
    }

    private const TELLS = ['pro', 'plus', 'max', 'mini', 'ultra', 'fe', 'lite', 'se', 'fold', 'flip', 'air', 'edge', 'note'];
    private const VAGUE = ['apple', 'samsung', 'google', 'galaxy', 'iphone', 'huawei', 'honor', 'oneplus', 'xiaomi', 'sony', 'nokia', 'motorola', 'oppo', '5g', '4g'];

    /** How well a name fits the message: every telling word of the name is in it, and nothing like "Pro" is left over. */
    private static function fits(array $said, string $name): int
    {
        $n = self::words($name); $must = array_diff($n, self::VAGUE);
        if (!$must || array_diff($must, $said) || array_diff(array_intersect(self::TELLS, $said), $n)) return 0;
        return count($must) * 10 + count(array_intersect($n, $said));
    }

    /** @return array{0:?object,1:?string} the repair, or what to ask staff */
    public static function service(int $shop, string $text): array
    {
        $said = self::words($text); $rows = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', 1)->get(['id', 'device_brand', 'device_model', 'repair_name', 'price_pence', 'ask_quote']);
        $best = $rows->groupBy('device_model')->map(fn ($g, $m) => self::fits($said, (string) $m))->filter()->sortDesc(); $top = $best->first(); $models = $best->filter(fn ($n) => $n === $top)->keys();
        if ($models->count() !== 1) return [null, $models->isEmpty() ? 'Which device is it? Eva could not match it to a repair on your price list.' : 'It could be '.$models->take(3)->join(', ', ' or ').'. Which one is it?'];
        $these = $rows->where('device_model', $models[0]);
        foreach (['/back ?glass|rear glass/i' => '/back|rear/i', '/screen|display|smash|crack|lcd/i' => '/screen|display|lcd/i', '/batter|dies|flat/i' => '/batter/i', '/charg/i' => '/charg/i', '/camera/i' => '/camera/i', '/speaker|sound/i' => '/speaker/i', '/water|wet/i' => '/water|liquid/i'] as $asked => $is) if (preg_match($asked, $text)) {
            $hit = $these->filter(fn ($r) => preg_match($is, $r->repair_name) && ($is !== '/screen|display|lcd/i' || !preg_match('/protector/i', $r->repair_name)))->values();
            if ($hit->isEmpty()) return [null, "You have no price saved for that on the $models[0]. What should she say?"];
            if ($hit->count() > 1) return [null, "The $models[0] has ".$hit->count().' of these: '.$hit->take(4)->map(fn ($r) => $r->repair_name.' '.($r->ask_quote || $r->price_pence < 1 ? '(ask for a quote)' : Facts::pounds((int) $r->price_pence)))->join(', ').'. Which one?'];
            return $hit[0]->ask_quote || $hit[0]->price_pence < 1 ? [null, "The $models[0] ".mb_strtolower($hit[0]->repair_name).' has no fixed price. What should she say?'] : [$hit[0], null];
        }

        return [null, "What is wrong with the $models[0]? They didn't say."];
    }

    private static function product(int $shop, string $text): ?object
    {
        $said = self::words($text); $best = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->where('ask_quote', 0)->where('price_pence', '>', 0)->where('serialized', 1)->limit(3000)->get(['id', 'name', 'price_pence', 'website_price_pence'])
            ->map(function ($p) use ($said) { $p->fit = self::fits($said, preg_replace('/\b(\d+ ?(gb|tb)|black|white|blue|green|red|purple|pink|gold|silver|grey|gray|midnight|starlight|graphite|unlocked|used|refurbished|grade|[abc])\b/i', '', $p->name)); return $p; })->where('fit', '>', 0)->sortByDesc('fit')->values();

        return $best->isEmpty() || ($best->count() > 1 && $best[0]->fit === $best[1]->fit) ? null : $best[0]; // two that fit the same is a question for staff
    }

    /** The next two free times on the day they named, or the next open day. */
    private static function times(int $shop, int $branch, string $text): array
    {
        $now = CarbonImmutable::now('Europe/London'); $t = mb_strtolower($text); $day = $now;
        if (str_contains($t, 'tomorrow')) $day = $now->addDay(); else foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $i => $d) if (preg_match("/\\b$d\\b/", $t)) { $day = $now->addDays(($i + 1 - $now->isoWeekday() + 7) % 7); break; }
        for ($i = 0; $i < 7; $i++) {
            $d = $day->addDays($i); $free = collect(app(RaWebsiteSettings::class)->slots($shop, $branch, $d->toDateString()))->where('available', true)->take(2);
            if ($free->isNotEmpty()) return $free->map(fn ($s) => ['day' => $d->toDateString(), 'time' => $s['time'], 'text' => Facts::clock($s['time'])])->values()->all();
        }

        return [];
    }

    public static function dayName(string $day): string
    {
        $d = CarbonImmutable::parse($day, 'Europe/London'); $n = (int) CarbonImmutable::now('Europe/London')->startOfDay()->diffInDays($d);
        return $n === 0 ? 'today' : ($n === 1 ? 'tomorrow' : 'on '.$d->format('l j M'));
    }

    /** Eva's words, only from what the POS holds. Empty when she has to ask staff first. */
    public static function draft(object $t, array $f): string
    {
        $hi = $t->first && !preg_match('/[\d_]/', $t->first) ? "Hi $t->first, " : 'Hi, ';
        $when = $f['times'] ? 'Is '.collect($f['times'])->pluck('text')->join(' or ').' '.self::dayName($f['times'][0]['day']).' '.(count($f['times']) > 1 ? 'better' : 'good').' for you?' : 'When would you like to come in?';
        if ($t->label === 'buy') return $f['product'] ? ($f['stock'] > 0 ? "{$hi}yes, we have the {$f['product']->name} here for ".Facts::pounds((int) ($f['product']->website_price_pence ?: $f['product']->price_pence)).'. Would you like us to put it to one side for you?' : "{$hi}sorry, the {$f['product']->name} has gone. Would you like us to message you when another one comes in?") : '';
        if ($t->label === 'else' || !$f['service']) return '';
        $s = Facts::repairName($f['service']); $p = Facts::pounds((int) $f['service']->price_pence); $a = preg_match('/^(a|e|i|o|u)/i', $s) ? 'An' : 'A';

        return $t->label === 'book' ? "{$hi}yes, we can help. $a $s repair is $p. $when" : $hi.lcfirst($a)." $s repair is $p. Would you like to book it in?";
    }

    // ---- What a person does ----

    public static function reply(User $u, int $id, string $body): void
    {
        $t = self::find($u, $id); $shop = (int) $u->ra_shop_id; $body = trim($body); if ($body === '') self::no('Write the reply first.');
        if ($t->late) self::no($t->kind === 'comment' ? 'Facebook allows a private reply for 7 days after a comment. That time has passed.' : self::CHANNELS[$t->channel][0].' allows a reply for 24 hours after their message. That time has passed, so call them if you have their number.');
        if ($t->channel === 'whatsapp') { $m = RaWhatsAppNumbers::reply($shop, (int) $u->id, $t->person_key, $body); if ($m->status !== 'sent') self::no('WhatsApp did not send it: '.($m->error ?: 'no reason given')); $at = $m->created_at; }
        else {
            if ($t->kind === 'comment' && $t->last_out_at) self::no('Only one private reply is allowed for a comment, and it was already sent.');
            self::meta($shop, $t, $body); $at = now();
            DB::table('ra_buyer_messages')->insert(['ra_buyer_thread_id' => $id, 'direction' => 'out', 'body' => $body, 'sent_by' => $u->id, 'said_at' => $at, 'created_at' => $at, 'updated_at' => $at]);
        }
        DB::table('ra_buyer_threads')->where('id', $id)->update(['last_out_at' => $at, 'updated_at' => now()]); Social::log((int) $u->id, $shop, 'buyer.replied', ['thread' => $id, 'on' => $t->channel]);
    }

    /** Facebook's own reply calls. Without a real connection nothing is pretended. */
    private static function meta(int $shop, object $t, string $body): void
    {
        $c = Screens::connection($shop, $t->channel); if (!$c || $c->provider === 'fake') self::no(self::CHANNELS[$t->channel][0].' is not connected for messages yet.');
        $to = $t->kind === 'comment' ? ['comment_id' => $t->person_key] : ['id' => $t->person_key];
        try { $r = Http::timeout(20)->withToken(Crypt::decryptString($c->token_encrypted))->post('https://graph.facebook.com/'.config('ra_marketing.social.meta_graph_version')."/$c->account_id/messages", ['recipient' => $to, 'message' => ['text' => $body]] + ($t->kind === 'message' ? ['messaging_type' => 'RESPONSE'] : [])); }
        catch (\Throwable) { self::no('Facebook did not answer. Look on Facebook before you send it again, in case it arrived.'); }
        if (!$r->successful()) self::no('Facebook did not send it: '.mb_substr((string) $r->json('error.message', 'no reason given'), 0, 150));
    }

    public static function move(User $u, int $id, string $label): void
    {
        abort_unless(isset(self::LABELS[$label]), 422); self::find($u, $id);
        DB::table('ra_buyer_threads')->where('id', $id)->update(['label' => $label, 'why' => 'Moved here by '.mb_substr($u->name, 0, 120).'.', 'moved_by' => $u->id, 'updated_at' => now()]);
    }

    /**
     * Books the repair exactly as the Book Repair page does, then ties the job to this message.
     * @param array{key:string,service:int,name:string,phone:?string,day:?string,time:?string,branch:int} $d
     */
    public static function book(Request $r, User $u, int $id, array $d): int
    {
        $t = self::find($u, $id); if ($t->ra_repair_id) return (int) $t->ra_repair_id; $shop = (int) $u->ra_shop_id;
        $s = DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('id', $d['service'])->where('is_active', 1)->first(); if (!$s || $s->ask_quote || $s->price_pence < 1) self::no('That repair has no price now. Book it on the Book Repair page.', 'service');
        if ($d['day'] && $d['time'] && CarbonImmutable::parse("$d[day] $d[time]", 'Europe/London')->isPast()) self::no('Choose a time that is still to come.', 'time');
        $contact = self::contact($t, $s);
        $send = Request::create('/', 'POST', array_filter(['branch_id' => $d['branch'], 'counter_booking_key' => $d['key'], 'services' => [['service_id' => $s->id, 'repair_price' => number_format($s->price_pence / 100, 2, '.', '')]], 'customer_name' => $d['name'], 'customer_phone' => $d['phone'],
            'fulfilment_mode' => 'shop_drop_off', 'due_date' => $d['day'], 'due_time' => $d['day'] ? $d['time'] : null, 'notes' => 'Booked from their '.self::CHANNELS[$t->channel][0].' message.', 'found_contact' => $contact], fn ($v) => $v !== null && $v !== ''));
        $send->headers->set('Accept', 'application/json'); $send->setUserResolver(fn () => $u); $send->setLaravelSession($r->session());
        $done = app(RaFastRepairController::class)->quickCreate($send); $job = (int) ($done->getData(true)['repair_id'] ?? 0);
        if (!$job) self::no('A customer with this number is already saved. Book it on the Book Repair page, where you can pick them.', 'phone');
        if (!DB::table('ra_marketing_contacts')->where('id', $contact)->whereNotNull('ra_repair_id')->exists()) { try { JobChannels::match(DB::table('ra_marketing_contacts')->find($contact), DB::table('ra_repairs')->find($job), (int) $u->id); } catch (ValidationException) {} }
        DB::table('ra_buyer_threads')->where('id', $id)->update(['ra_repair_id' => $job, 'updated_at' => now()]); Social::log((int) $u->id, $shop, 'buyer.booked', ['thread' => $id, 'repair' => $job, 'on' => $t->channel]);

        return $job;
    }

    /** One contact per conversation. Staff are never asked about it: see StaffReminders. */
    private static function contact(object $t, object $s): int
    {
        $key = 'buyer:'.$t->id.':'.$t->at->format('YmdHis'); $w = ['ra_shop_id' => $t->ra_shop_id, 'channel' => $t->channel, 'external_id' => $key];
        DB::table('ra_marketing_contacts')->insertOrIgnore($w + ['kind' => 'message', 'happened_at' => $t->at->utc(), 'who' => mb_substr($t->name, 0, 80), 'about' => mb_substr(Facts::repairName($s), 0, 80), 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('ra_marketing_contacts')->where($w)->value('id');
    }

    /** Messages are kept 90 days; the count of what a channel brought in lives on the job. */
    public static function forget(): int
    {
        return DB::table('ra_buyer_threads')->where('last_in_at', '<', now()->subDays(90))->delete();
    }
}
