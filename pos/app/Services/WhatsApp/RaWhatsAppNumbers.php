<?php

namespace App\Services\WhatsApp;

use App\Services\RaCustomerRecords;
use App\Services\RaPlatformAccounts;
use App\Services\RaResell;
use App\Services\RaSms;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * One-go list 4 (19 Dec call): WhatsApp from each shop's own number.
 *
 * The shop connects its number through Meta's embedded sign-up, run by Repair Access's Tech Provider app (Super Admin →
 * Accounts and resell → Meta), so it needs no developer account of its own. Meta charges the shop's own card for its
 * number (config own_number_paid_by); the older "resold" way, with a monthly limit, needs a Solution Partner credit line. Customer replies arrive in the POS WhatsApp inbox, and staff can answer within Meta's
 * 24-hour reply window.
 */
final class RaWhatsAppNumbers
{
    public static ?WhatsAppSender $sender = null; // tests

    public static function enabled(): bool
    {
        return (bool) config('ra_whatsapp.shop_numbers') && Schema::hasTable('ra_whatsapp_numbers');
    }

    public static function number(int $shop): ?object
    {
        return self::enabled() ? DB::table('ra_whatsapp_numbers')->where('ra_shop_id', $shop)->where('status', 'connected')->first() : null;
    }

    /** What the embedded sign-up button needs (public values only). Null while the Meta account is not set up. */
    public static function signupConfig(): ?array
    {
        $app = RaPlatformAccounts::get('meta', 'app_id');
        $cfg = RaPlatformAccounts::get('meta', 'embedded_signup_config_id');
        // Coexistence lets a shop keep using the WhatsApp Business app on its phone with the same number.
        return $app && $cfg ? ['app_id' => $app, 'config_id' => $cfg, 'graph_version' => (string) config('ra_whatsapp.meta.graph_version', 'v24.0'),
            'feature_type' => config('ra_whatsapp.coexistence') ? 'whatsapp_business_app_onboarding' : null] : null;
    }

    public static function shopPays(): bool
    {
        return config('ra_whatsapp.own_number_paid_by') !== 'resold';
    }

    private static function graph(): string
    {
        return 'https://graph.facebook.com/'.config('ra_whatsapp.meta.graph_version', 'v24.0');
    }

    /**
     * Finish embedded sign-up: swap Meta's one-time code (valid about 30 seconds) for the shop's token, check the number really
     * is in the account that was shared, switch it on, subscribe for replies and ask for the message templates.
     * $onPhoneApp: the shop keeps this number on the WhatsApp Business app, so it must not be registered again.
     */
    public static function connect(int $shop, int $actor, string $code, string $wabaId, string $phoneNumberId, bool $onPhoneApp = false): object
    {
        abort_unless(self::enabled(), 404);
        $stop = fn (string $m) => throw ValidationException::withMessages(['whatsapp' => $m]);
        if (!preg_match('/^\d{5,30}$/', $wabaId) || !preg_match('/^(\d{5,30})?$/', $phoneNumberId)) $stop('Meta did not return your WhatsApp number. Please try again.');
        $appId = RaPlatformAccounts::get('meta', 'app_id');
        $secret = RaPlatformAccounts::get('meta', 'app_secret');
        if (!$appId || !$secret) $stop('WhatsApp connection is not set up on Repair Access yet.');
        $g = self::graph();
        try {
            $tok = Http::timeout(15)->acceptJson()->get($g.'/oauth/access_token', ['client_id' => $appId, 'client_secret' => $secret, 'code' => $code]);
            $token = $tok->json('access_token');
            if (!$tok->successful() || !is_string($token)) $stop('Meta did not accept the sign-up. Please try again.');
            $api = fn () => Http::timeout(15)->withToken($token)->acceptJson();
            // Never trust the numbers the browser sent: only a number this token can see in this account is accepted.
            $numbers = collect((array) $api()->get("$g/$wabaId/phone_numbers", ['fields' => 'id,display_phone_number'])->json('data'));
            $num = $phoneNumberId !== '' ? $numbers->firstWhere('id', $phoneNumberId) : ($numbers->count() === 1 ? $numbers->first() : null);
            if (!$num) $stop('We could not find that number in your WhatsApp account. Please connect again and choose one number.');
            $phoneNumberId = (string) $num['id'];
            if (DB::table('ra_whatsapp_numbers')->where('phone_number_id', $phoneNumberId)->where('ra_shop_id', '!=', $shop)->exists()) $stop('This WhatsApp number is already connected to another shop.');
            $pin = null;
            if (!$onPhoneApp) {
                $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $reg = $api()->post("$g/$phoneNumberId/register", ['messaging_product' => 'whatsapp', 'pin' => $pin]);
                if (!$reg->successful()) $stop('Meta could not switch this number on: '.mb_substr((string) ($reg->json('error.error_user_msg') ?? $reg->json('error.message')), 0, 200).' If the number has a WhatsApp two-step PIN, turn the PIN off and connect again.');
            }
            if (!$api()->post("$g/$wabaId/subscribed_apps")->successful()) $stop('Meta would not send us your customers\' messages. Please connect again.');
        } catch (ConnectionException) {
            $stop('Meta did not answer. Please connect again.');
        }
        DB::table('ra_whatsapp_numbers')->updateOrInsert(['ra_shop_id' => $shop], ['waba_id' => $wabaId, 'phone_number_id' => $phoneNumberId,
            'display_phone' => mb_substr((string) ($num['display_phone_number'] ?? ''), 0, 40) ?: null, 'status' => 'connected',
            'token_encrypted' => Crypt::encryptString($token), 'pin_encrypted' => $pin ? Crypt::encryptString($pin) : null, 'templates' => null, 'templates_checked_at' => null,
            'connected_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        self::audit($shop, $actor, 'whatsapp.number_connected', ['phone_number_id' => $phoneNumberId, 'keeps_phone_app' => $onPhoneApp]);
        self::templates($shop);
        return self::number($shop);
    }

    public static function disconnect(int $shop, int $actor): void
    {
        $n = self::number($shop);
        if ($n && $n->token_encrypted && config('ra_whatsapp.provider') === 'meta') {
            try { Http::timeout(10)->withToken(Crypt::decryptString($n->token_encrypted))->delete(self::graph().'/'.$n->waba_id.'/subscribed_apps'); } catch (\Throwable) {} // messages are dropped below either way
        }
        DB::table('ra_whatsapp_numbers')->where('ra_shop_id', $shop)->update(['status' => 'disconnected', 'token_encrypted' => null, 'pin_encrypted' => null, 'templates' => null, 'updated_at' => now()]);
        self::audit($shop, $actor, 'whatsapp.number_disconnected', []);
    }

    /** The two messages Meta must approve in each shop's own account before they can be sent. Placeholders match RaWhatsApp::values and the offer sender. */
    private static function wanted(): array
    {
        $w = [(string) config('ra_whatsapp.meta.template') => ['UTILITY', "Hello from {{1}}. Your {{2}} repair ({{3}}) is now {{4}}.\n\n{{5}}\n\nReply STOP to stop repair updates.",
            ['Example Phone Shop', 'iPhone 13', 'RA-R123', 'ready to collect', 'Track it: https://example.com/track']]];
        if (config('ra_whatsapp.promos')) $w[(string) config('ra_whatsapp.promo_template')] = ['MARKETING', "An offer from {{1}}: {{2}}\n\nTo stop offers: {{3}}\n\nThank you.",
            ['Example Phone Shop', '10% off screen protectors this week', 'https://example.com/stop']];
        return $w;
    }

    /** Asks Meta which templates are approved and creates any that are missing. Returns [name => status]. */
    public static function templates(int $shop): array
    {
        $n = self::number($shop);
        if (!$n || !$n->token_encrypted) return [];
        $state = json_decode((string) $n->templates, true) ?: [];
        try {
            $api = fn () => Http::timeout(15)->withToken(Crypt::decryptString($n->token_encrypted))->acceptJson();
            $url = self::graph().'/'.$n->waba_id.'/message_templates';
            $lang = (string) config('ra_whatsapp.meta.language', 'en_GB');
            foreach (self::wanted() as $name => [$category, $text, $example]) {
                $r = $api()->get($url, ['name' => $name, 'fields' => 'name,status,language', 'limit' => 50]);
                if (!$r->successful()) continue;
                $has = collect((array) $r->json('data'))->first(fn ($t) => ($t['name'] ?? '') === $name && ($t['language'] ?? '') === $lang);
                if (!$has) {
                    $c = $api()->post($url, ['name' => $name, 'language' => $lang, 'category' => $category, 'components' => [['type' => 'BODY', 'text' => $text, 'example' => ['body_text' => [$example]]]]]);
                    $has = $c->successful() ? ['status' => $c->json('status') ?? 'PENDING'] : ['status' => 'NOT_CREATED'];
                }
                $state[$name] = (string) ($has['status'] ?? 'PENDING');
            }
        } catch (\Throwable $e) {
            report($e);
        }
        DB::table('ra_whatsapp_numbers')->where('id', $n->id)->update(['templates' => json_encode($state), 'templates_checked_at' => now()]);
        return $state;
    }

    public static function templateReady(int $shop, string $name): bool
    {
        if (config('ra_whatsapp.provider') !== 'meta') return true; // the test sender has no templates to approve
        return (json_decode((string) (self::number($shop)?->templates), true)[$name] ?? '') === 'APPROVED';
    }

    /** For repair updates: the shop's own number once its update message is approved; until then the shared number is used. */
    public static function updateSender(int $shop): ?WhatsAppSender
    {
        return self::templateReady($shop, (string) config('ra_whatsapp.meta.template')) ? self::senderFor($shop) : null;
    }

    /** The shop's own sender, or null when it has no connected number (repair updates then use Repair Access's number). */
    public static function senderFor(int $shop): ?WhatsAppSender
    {
        $n = self::number($shop);
        if (!$n || !$n->token_encrypted) return null;
        if (self::$sender) return self::$sender;
        if (config('ra_whatsapp.provider') !== 'meta') return new FakeWhatsAppSender();
        try { $token = Crypt::decryptString($n->token_encrypted); } catch (\Throwable) { return null; }
        return new MetaWhatsAppSender(['phone_number_id' => $n->phone_number_id, 'access_token' => $token] + (array) config('ra_whatsapp.meta'));
    }

    /**
     * Counts one message against the shop's monthly WhatsApp limit. Returns null when it may be sent, otherwise
     * why not. Shops without the resold WhatsApp service switched on cannot send from their own number.
     */
    public static function take(int $shop): ?string
    {
        if (self::shopPays()) return null; // Meta charges the shop's own card and applies the shop's own limits
        $r = RaResell::consume($shop, 'whatsapp', 1);
        if (!$r['ok']) return $r['reason'] === 'cap' ? 'This month\'s WhatsApp limit is reached.' : 'WhatsApp messages are not switched on for this shop.';
        if (!empty($r['first_warning'])) self::audit($shop, null, 'whatsapp.limit_warning', ['used' => $r['used'], 'cap' => $r['cap']]);
        return null;
    }

    /** This month's use, for the inbox banner. */
    public static function usage(int $shop): ?array
    {
        if (self::shopPays()) {
            // Replies typed in the POS this month. Offers are saved here too, but Meta counts those separately.
            $used = DB::table('ra_whatsapp_messages')->where('ra_shop_id', $shop)->where('direction', 'out')->where('status', 'sent')->whereNotNull('sent_by')
                ->where('body', 'not like', '%(Offer. Stop offers: %')->where('created_at', '>=', now()->startOfMonth())->count();
            return ['free' => (int) config('ra_whatsapp.free_replies'), 'replies' => $used, 'warn' => false, 'paused' => false, 'cap' => 0];
        }
        $s = RaResell::forShop($shop)['whatsapp'] ?? null;
        if (!$s) return null;
        $pct = $s['cap'] > 0 ? intdiv($s['used'] * 100, $s['cap']) : 100;
        return ['on' => $s['on'], 'used' => $s['used'], 'cap' => $s['cap'], 'percent' => $pct,
            'warn' => $pct >= (int) config('ra_platform_accounts.warn_at_percent', 80), 'paused' => $s['used'] >= $s['cap']];
    }

    /** A customer's message from Meta's webhook, filed in the right shop's inbox. Repeats are ignored. */
    public static function receive(array $value, array $m): void
    {
        if (!self::enabled() || !is_string($m['id'] ?? null) || in_array($m['type'] ?? '', ['', 'reaction', 'system', 'unsupported'], true)) return;
        $phone = RaSms::e164('+'.preg_replace('/\D/', '', (string) ($m['from'] ?? '')));
        if (!$phone) return;
        $pid = (string) ($value['metadata']['phone_number_id'] ?? '');
        $own = DB::table('ra_whatsapp_numbers')->where('phone_number_id', $pid)->first(['ra_shop_id', 'status']);
        if ($own && $own->status !== 'connected') return; // the shop disconnected: its messages are no longer ours to keep
        $shop = $own?->ra_shop_id;
        // A reply to Repair Access's shared number goes to the shop that last messaged this customer.
        $shop ??= DB::table('ra_sms_outbox')->where('to_e164', $phone)->where('channel', 'whatsapp')->orderByDesc('id')->value('ra_shop_id');
        if (!$shop) return;
        DB::table('ra_whatsapp_messages')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_customer_id' => self::customer((int) $shop, $phone),
            'phone_e164' => $phone, 'direction' => 'in', 'body' => mb_substr(self::text($m), 0, 4096),
            'wa_message_id' => $m['id'], 'status' => 'received', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** What staff see. Files are not downloaded, but staff must know one arrived. */
    private static function text(array $m): string
    {
        $type = (string) $m['type'];
        $said = (string) ($m['text']['body'] ?? $m['button']['text'] ?? $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? $m[$type]['caption'] ?? '');
        $names = ['image' => 'Photo', 'video' => 'Video', 'audio' => 'Voice message', 'document' => 'File', 'sticker' => 'Sticker', 'location' => 'Location', 'contacts' => 'Contact card'];
        return isset($names[$type]) ? trim('['.$names[$type].' received. It can\'t be opened in the POS.] '.$said) : ($said !== '' ? $said : '[Message received. It can\'t be shown in the POS.]');
    }

    /** Staff reply from the inbox, inside Meta's 24-hour window, counted against the monthly limit. */
    public static function reply(int $shop, int $actor, string $phone, string $body): object
    {
        abort_unless(self::enabled(), 404);
        $body = trim($body);
        if ($body === '') throw ValidationException::withMessages(['body' => 'Write a reply.']);
        $last = DB::table('ra_whatsapp_messages')->where('ra_shop_id', $shop)->where('phone_e164', $phone)->where('direction', 'in')->max('created_at');
        abort_unless($last, 404);
        if (now()->subHours(24)->greaterThan($last)) {
            throw ValidationException::withMessages(['body' => 'WhatsApp only allows replies within 24 hours of the customer\'s last message. Call or text them instead.']);
        }
        $sender = self::senderFor($shop);
        if (!$sender) throw ValidationException::withMessages(['body' => 'Connect your shop\'s WhatsApp number to reply here.']);
        if ($why = self::take($shop)) throw ValidationException::withMessages(['body' => $why.' Nothing was sent.']);
        $r = $sender->sendText($phone, $body);
        $id = DB::table('ra_whatsapp_messages')->insertGetId(['ra_shop_id' => $shop, 'ra_customer_id' => self::customer($shop, $phone), 'phone_e164' => $phone,
            'direction' => 'out', 'body' => $body, 'wa_message_id' => $r['id'], 'status' => $r['ok'] ? 'sent' : 'failed',
            'error' => $r['ok'] ? null : mb_substr((string) $r['error'], 0, 200), 'sent_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_whatsapp_messages')->find($id);
    }

    /** Conversations, newest first, with unread counts. */
    public static function threads(int $shop): \Illuminate\Support\Collection
    {
        $rows = DB::table('ra_whatsapp_messages')->where('ra_shop_id', $shop)
            ->selectRaw('phone_e164, MAX(id) as last_id, SUM(CASE WHEN direction = \'in\' AND read_at IS NULL THEN 1 ELSE 0 END) as unread')
            ->groupBy('phone_e164')->orderByDesc('last_id')->limit(200)->get();
        $last = DB::table('ra_whatsapp_messages')->whereIn('id', $rows->pluck('last_id'))->get()->keyBy('id');
        $names = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereIn('id', $last->pluck('ra_customer_id')->filter())->pluck('name', 'id');
        return $rows->map(fn ($r) => (object) ['phone' => $r->phone_e164, 'unread' => (int) $r->unread, 'last' => $last[$r->last_id],
            'name' => $names[$last[$r->last_id]->ra_customer_id] ?? null]);
    }

    /** Customers in a shop whose WhatsApp, mobile or telephone number is this one (WhatsApp number first). */
    public static function customersByNumber(int $shop, string $phone): array
    {
        $tail = '%'.substr($phone, -6);
        $cols = RaCustomerRecords::numbersAvailable() ? ['whatsapp', 'mobile', 'phone'] : ['phone'];
        $rows = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('erased_at')
            ->where(function ($q) use ($cols, $tail) { foreach ($cols as $c) $q->orWhere($c, 'like', $tail); })
            ->orderBy('id')->limit(50)->get(array_merge(['id'], $cols));
        $ids = [];
        foreach ($cols as $c) foreach ($rows as $r) if (RaSms::e164((string) $r->{$c}) === $phone) $ids[(int) $r->id] = true;
        return array_keys($ids);
    }

    private static function customer(int $shop, string $phone): ?int
    {
        return self::customersByNumber($shop, $phone)[0] ?? null;
    }

    /**
     * Where a repair update goes on WhatsApp: the customer's separate WhatsApp number when RA_CUSTOMER_NUMBERS is on
     * and one is saved, otherwise the number the update was queued for.
     */
    public static function destination(object $claim): string
    {
        if (!RaCustomerRecords::numbersEnabled() || empty($claim->ra_customer_id)) return $claim->to_e164;
        $wa = DB::table('ra_customers')->where('id', $claim->ra_customer_id)->where('ra_shop_id', $claim->ra_shop_id)->value('whatsapp');
        return ($wa && ($e = RaSms::e164((string) $wa))) ? $e : $claim->to_e164;
    }

    /** STOP on WhatsApp withdraws WhatsApp offers for every customer record with that number. */
    public static function stopMarketing(string $phone): void
    {
        if (!Schema::hasTable('ra_customer_record_events')) return;
        $shops = DB::table('ra_customer_record_events')->where('channel', 'marketing_whatsapp')->distinct()->pluck('ra_shop_id');
        foreach ($shops as $shop) foreach (self::customersByNumber((int) $shop, $phone) as $cid) {
            app(RaCustomerRecords::class)->withdrawMarketing((int) $shop, $cid, 'marketing_whatsapp', 'whatsapp_stop');
        }
    }

    /**
     * Coexistence: a message the shop sent from the WhatsApp Business app on its phone, echoed by Meta, is filed in
     * the POS conversation so staff see the whole thread. Repeats are ignored.
     */
    public static function echo(array $value, array $m): void
    {
        if (!self::enabled() || !config('ra_whatsapp.coexistence') || !is_string($m['id'] ?? null)) return;
        $pid = (string) ($value['metadata']['phone_number_id'] ?? '');
        $shop = DB::table('ra_whatsapp_numbers')->where('phone_number_id', $pid)->where('status', 'connected')->value('ra_shop_id');
        $phone = RaSms::e164('+'.preg_replace('/\D/', '', (string) ($m['to'] ?? '')));
        if (!$shop || !$phone) return;
        $body = (string) ($m['text']['body'] ?? '['.($m['type'] ?? 'message').' sent from the WhatsApp Business app]');
        DB::table('ra_whatsapp_messages')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_customer_id' => self::customer((int) $shop, $phone),
            'phone_e164' => $phone, 'direction' => 'out', 'body' => mb_substr($body, 0, 4096), 'wa_message_id' => $m['id'], 'status' => 'sent',
            'created_at' => now(), 'updated_at' => now()]);
    }

    private static function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
