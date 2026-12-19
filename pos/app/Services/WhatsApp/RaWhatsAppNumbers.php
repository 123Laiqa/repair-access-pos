<?php

namespace App\Services\WhatsApp;

use App\Services\RaCustomerRecords;
use App\Services\RaPlatformAccounts;
use App\Services\RaResell;
use App\Services\RaSms;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * One-go list 4 (19 Dec call): WhatsApp from each shop's own number.
 *
 * The shop connects its number through Meta's embedded sign-up, run by Repair Access's Tech Provider app (Super Admin →
 * Accounts and resell → Meta). Messages are paid by Repair Access and resold, so each message counts against the
 * shop's monthly WhatsApp limit (RaResell 'whatsapp'): a warning at 80%, and sending pauses at the limit until next
 * month or a higher limit. Customer replies arrive in the POS WhatsApp inbox, and staff can answer within Meta's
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
        return $app && $cfg ? ['app_id' => $app, 'config_id' => $cfg, 'graph_version' => (string) config('ra_whatsapp.meta.graph_version', 'v21.0'),
            'feature_type' => config('ra_whatsapp.coexistence') ? 'whatsapp_business_app_onboarding' : null] : null;
    }

    /** Finish embedded sign-up: swap Meta's one-time code for the shop's token, read the number and subscribe for replies. */
    public static function connect(int $shop, int $actor, string $code, string $wabaId, string $phoneNumberId): object
    {
        abort_unless(self::enabled(), 404);
        if (!preg_match('/^\d{5,30}$/', $wabaId) || !preg_match('/^\d{5,30}$/', $phoneNumberId)) {
            throw ValidationException::withMessages(['whatsapp' => 'Meta did not return your WhatsApp number. Please try again.']);
        }
        $appId = RaPlatformAccounts::get('meta', 'app_id');
        $secret = RaPlatformAccounts::get('meta', 'app_secret');
        if (!$appId || !$secret) throw ValidationException::withMessages(['whatsapp' => 'WhatsApp connection is not set up on Repair Access yet.']);
        if (DB::table('ra_whatsapp_numbers')->where('phone_number_id', $phoneNumberId)->where('ra_shop_id', '!=', $shop)->exists()) {
            throw ValidationException::withMessages(['whatsapp' => 'This WhatsApp number is already connected to another shop.']);
        }
        $g = 'https://graph.facebook.com/'.config('ra_whatsapp.meta.graph_version', 'v21.0');
        $tok = Http::timeout(15)->acceptJson()->get($g.'/oauth/access_token', ['client_id' => $appId, 'client_secret' => $secret, 'code' => $code]);
        $token = $tok->json('access_token');
        if (!$tok->successful() || !is_string($token)) throw ValidationException::withMessages(['whatsapp' => 'Meta did not accept the sign-up. Please try again.']);
        $num = Http::timeout(15)->withToken($token)->acceptJson()->get($g.'/'.$phoneNumberId, ['fields' => 'display_phone_number']);
        Http::timeout(15)->withToken($token)->acceptJson()->post($g.'/'.$wabaId.'/subscribed_apps');
        DB::table('ra_whatsapp_numbers')->updateOrInsert(['ra_shop_id' => $shop], ['waba_id' => $wabaId, 'phone_number_id' => $phoneNumberId,
            'display_phone' => mb_substr((string) $num->json('display_phone_number'), 0, 40) ?: null, 'status' => 'connected',
            'token_encrypted' => Crypt::encryptString($token), 'connected_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        self::audit($shop, $actor, 'whatsapp.number_connected', ['phone_number_id' => $phoneNumberId]);
        return self::number($shop);
    }

    public static function disconnect(int $shop, int $actor): void
    {
        DB::table('ra_whatsapp_numbers')->where('ra_shop_id', $shop)->update(['status' => 'disconnected', 'token_encrypted' => null, 'updated_at' => now()]);
        self::audit($shop, $actor, 'whatsapp.number_disconnected', []);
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
        $r = RaResell::consume($shop, 'whatsapp', 1);
        if (!$r['ok']) return $r['reason'] === 'cap' ? 'This month\'s WhatsApp limit is reached.' : 'WhatsApp messages are not switched on for this shop.';
        if (!empty($r['first_warning'])) self::audit($shop, null, 'whatsapp.limit_warning', ['used' => $r['used'], 'cap' => $r['cap']]);
        return null;
    }

    /** This month's use, for the inbox banner. */
    public static function usage(int $shop): ?array
    {
        $s = RaResell::forShop($shop)['whatsapp'] ?? null;
        if (!$s) return null;
        $pct = $s['cap'] > 0 ? intdiv($s['used'] * 100, $s['cap']) : 100;
        return ['on' => $s['on'], 'used' => $s['used'], 'cap' => $s['cap'], 'percent' => $pct,
            'warn' => $pct >= (int) config('ra_platform_accounts.warn_at_percent', 80), 'paused' => $s['used'] >= $s['cap']];
    }

    /** A customer's message from Meta's webhook, filed in the right shop's inbox. Repeats are ignored. */
    public static function receive(array $value, array $m): void
    {
        if (!self::enabled() || ($m['type'] ?? '') !== 'text' || !is_string($m['id'] ?? null)) return;
        $phone = RaSms::e164('+'.preg_replace('/\D/', '', (string) ($m['from'] ?? '')));
        if (!$phone) return;
        $pid = (string) ($value['metadata']['phone_number_id'] ?? '');
        $shop = DB::table('ra_whatsapp_numbers')->where('phone_number_id', $pid)->value('ra_shop_id');
        // A reply to Repair Access's shared number goes to the shop that last messaged this customer.
        $shop ??= DB::table('ra_sms_outbox')->where('to_e164', $phone)->where('channel', 'whatsapp')->orderByDesc('id')->value('ra_shop_id');
        if (!$shop) return;
        DB::table('ra_whatsapp_messages')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_customer_id' => self::customer((int) $shop, $phone),
            'phone_e164' => $phone, 'direction' => 'in', 'body' => mb_substr((string) ($m['text']['body'] ?? ''), 0, 4096),
            'wa_message_id' => $m['id'], 'status' => 'received', 'created_at' => now(), 'updated_at' => now()]);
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
        $shop = DB::table('ra_whatsapp_numbers')->where('phone_number_id', $pid)->value('ra_shop_id');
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
