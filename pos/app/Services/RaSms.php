<?php

namespace App\Services;

use App\Services\Sms\{FakeSmsProvider, SmsProvider, TwilioSmsProvider};
use Illuminate\Support\Facades\{DB, Schema};

/** SMS repair updates paid for with prepaid credits (1 credit = 1 SMS segment). */
final class RaSms
{
    public const STATUS_LABELS = [
        'pending' => 'booked in', 'diagnosing' => 'being checked', 'waiting_approval' => 'waiting for your approval',
        'waiting_parts' => 'waiting for parts', 'in_progress' => 'being repaired', 'ready' => 'ready to collect',
        'completed' => 'complete', 'collected' => 'collected', 'cancelled' => 'cancelled',
    ];

    public static function available(): bool
    {
        return (bool) config('ra_customer_comms.sms_enabled') && Schema::hasTable('ra_sms_outbox');
    }

    public static function provider(): SmsProvider
    {
        return config('ra_customer_comms.sms_provider') === 'twilio'
            ? new TwilioSmsProvider((array) config('ra_customer_comms.twilio'))
            : new FakeSmsProvider();
    }

    /** UK numbers to E.164. Returns null when the number can't be used for SMS. */
    public static function e164(?string $raw): ?string
    {
        $n = preg_replace('/[\s().-]/', '', (string) $raw);
        if (str_starts_with($n, '00')) $n = '+'.substr($n, 2);
        if (preg_match('/^07\d{9}$/', $n)) $n = '+44'.substr($n, 1);
        if (preg_match('/^447\d{9}$/', $n)) $n = '+'.$n;
        return preg_match('/^\+[1-9]\d{7,14}$/', $n) ? $n : null;
    }

    public static function segments(string $body): int
    {
        $gsm = preg_match('/^[A-Za-z0-9 \r\n@£$¥èéùìòÇØøÅå_^{}\\\\\[~\]|€ÆæßÉ!"#¤%&\'()*+,\-.\/:;<=>?¡ÄÖÑÜ§¿äöñüà]*$/u', $body) === 1;
        $len = $gsm ? mb_strlen($body) + preg_match_all('/[\^{}\\\[~\]|€]/u', $body) : intdiv(strlen(mb_convert_encoding($body, 'UTF-16BE', 'UTF-8')), 2);
        [$single, $multi] = $gsm ? [160, 153] : [70, 67];
        return $len <= $single ? 1 : (int) ceil($len / $multi);
    }

    public static function settings(int $shop): object
    {
        return DB::table('ra_sms_settings')->where('ra_shop_id', $shop)->first()
            ?? (object) ['ra_shop_id' => $shop, 'enabled' => false, 'repair_updates' => true, 'include_tracking_link' => true];
    }

    public static function balance(int $shop): int
    {
        return (int) (DB::table('ra_sms_credit_ledger')->where('ra_shop_id', $shop)->orderByDesc('id')->value('balance_after') ?? 0);
    }

    /** Must run inside a transaction. Locks the shop row so balances can't race. */
    public static function adjust(int $shop, int $change, string $reason, array $extra = []): int
    {
        DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
        $balance = self::balance($shop) + $change;
        abort_if($balance < 0, 409, 'Not enough SMS credits.');
        DB::table('ra_sms_credit_ledger')->insert($extra + ['ra_shop_id' => $shop, 'change' => $change, 'balance_after' => $balance,
            'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);
        return $balance;
    }

    public static function body(object $shop, object $repair, string $status, ?string $trackUrl): string
    {
        $label = self::STATUS_LABELS[$status] ?? str_replace('_', ' ', $status);
        $text = $shop->name.': your '.trim($repair->device_brand.' '.$repair->device_model).' repair RA-R'.$repair->id.' is now '.$label.'.';
        if ($trackUrl) $text .= ' Track it: '.$trackUrl;
        return $text.' Reply STOP to opt out.';
    }

    /** Queue one SMS per new status change for repairs whose customer opted in. */
    public static function scan(int $limit = 100): int
    {
        if (!self::available()) return 0;
        $queued = 0;
        $prefs = DB::table('ra_sms_preferences')->where('enabled', true)->whereNotNull('phone_e164')->orderBy('id')->limit(500)->get();
        foreach ($prefs as $p) {
            $queued += DB::transaction(function () use ($p, $limit) {
                $pref = DB::table('ra_sms_preferences')->where('id', $p->id)->lockForUpdate()->first();
                if (!$pref || !$pref->enabled) return 0;
                $settings = self::settings((int) $pref->ra_shop_id);
                if (!$settings->enabled || !$settings->repair_updates) return 0;
                $shop = DB::table('ra_shops')->where('id', $pref->ra_shop_id)->where('status', 'approved')->first();
                $repair = DB::table('ra_repairs')->where('id', $pref->ra_repair_id)->where('ra_shop_id', $pref->ra_shop_id)
                    ->where('ra_customer_id', $pref->ra_customer_id)->first();
                $customer = DB::table('ra_customers')->where('id', $pref->ra_customer_id)->where('ra_shop_id', $pref->ra_shop_id)->whereNull('erased_at')->first();
                if (!$shop || !$repair || !$customer || self::e164($customer->phone) !== $pref->phone_e164) return 0;
                $events = DB::table('ra_repair_events')->where('ra_repair_id', $repair->id)->where('id', '>', $pref->last_event_id)
                    ->whereNotNull('old_status')->whereColumn('old_status', '!=', 'new_status')->orderBy('id')->limit($limit)->get();
                $n = 0;
                foreach ($events as $e) {
                    $track = $settings->include_tracking_link ? RaCustomerLinks::trackingUrl($repair, null) : null;
                    $body = self::body($shop, $repair, $e->new_status, $track);
                    $channel = \App\Services\WhatsApp\RaWhatsApp::channelFor($settings, $pref->phone_e164);
                    // The customer's own choice: WhatsApp off falls back to SMS; a channel they turned off is never used.
                    if ($channel === 'whatsapp' && !RaCustomerNotifyPrefs::allows((int) $shop->id, (int) $customer->id, 'whatsapp')) $channel = 'sms';
                    if (!RaCustomerNotifyPrefs::allows((int) $shop->id, (int) $customer->id, $channel)) continue;
                    $n += DB::table('ra_sms_outbox')->insertOrIgnore([
                        'ra_shop_id' => $shop->id, 'ra_branch_id' => $repair->ra_branch_id, 'ra_repair_id' => $repair->id,
                        'ra_repair_event_id' => $e->id, 'ra_customer_id' => $customer->id, 'to_e164' => $pref->phone_e164,
                        'body' => $body, 'segments' => $channel === 'whatsapp' ? max(1, (int) config('ra_whatsapp.credits_per_message', 1)) : self::segments($body),
                        'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                    ] + ($channel === 'whatsapp' ? ['channel' => 'whatsapp'] : []));
                }
                if ($events->isNotEmpty()) DB::table('ra_sms_preferences')->where('id', $pref->id)->update(['last_event_id' => $events->last()->id, 'updated_at' => now()]);
                return $n;
            }, 3);
        }
        return $queued;
    }

    /** Send pending messages. Credits are taken before sending and refunded when the provider refuses. */
    public static function deliver(int $limit = 50): array
    {
        $counts = ['sent' => 0, 'failed' => 0, 'no_credit' => 0, 'cancelled' => 0, 'fallback' => 0];
        if (!self::available()) return $counts;
        $provider = self::provider();
        $ids = DB::table('ra_sms_outbox')->where('status', 'pending')->orderBy('id')->limit($limit)->pluck('id');
        foreach ($ids as $id) {
            $claim = DB::transaction(function () use ($id) {
                $row = DB::table('ra_sms_outbox')->where('id', $id)->where('status', 'pending')->lockForUpdate()->first();
                if (!$row) return null;
                $customer = DB::table('ra_customers')->where('id', $row->ra_customer_id)->where('ra_shop_id', $row->ra_shop_id)->first();
                $pref = DB::table('ra_sms_preferences')->where('ra_repair_id', $row->ra_repair_id)->where('ra_shop_id', $row->ra_shop_id)->first();
                $settings = self::settings((int) $row->ra_shop_id);
                if (\App\Support\TestCopy::is($row->ra_shop_id) || !$customer || $customer->erased_at || !$pref || !$pref->enabled || !$settings->enabled
                    || self::e164($customer->phone) !== $row->to_e164
                    || !RaCustomerNotifyPrefs::allows((int) $row->ra_shop_id, (int) $customer->id, $row->channel ?? 'sms')) {
                    DB::table('ra_sms_outbox')->where('id', $id)->update(['status' => 'cancelled', 'updated_at' => now()]);
                    return 'cancelled';
                }
                DB::table('ra_shops')->where('id', $row->ra_shop_id)->lockForUpdate()->first();
                if (self::balance((int) $row->ra_shop_id) < $row->segments) {
                    DB::table('ra_sms_outbox')->where('id', $id)->update(['status' => 'no_credit', 'updated_at' => now()]);
                    return 'no_credit';
                }
                self::adjust((int) $row->ra_shop_id, -$row->segments, 'send', ['ra_sms_outbox_id' => $row->id]);
                DB::table('ra_sms_outbox')->where('id', $id)->update(['status' => 'sending', 'updated_at' => now()]);
                return $row;
            }, 3);
            if (is_string($claim)) { $counts[$claim]++; continue; }
            if (!$claim) continue;
            if (($claim->channel ?? 'sms') === 'whatsapp') {
                $counts[self::deliverWhatsApp($claim)]++;
                continue;
            }
            $result = $provider->send($claim->to_e164, $claim->body, (string) config('ra_customer_comms.sms_from'));
            DB::transaction(function () use ($claim, $result, $provider) {
                DB::table('ra_sms_outbox')->where('id', $claim->id)->update([
                    'status' => $result['ok'] ? 'sent' : 'failed', 'provider' => $provider->name(),
                    'provider_message_id' => $result['id'], 'last_error' => $result['error'],
                    'sent_at' => $result['ok'] ? now() : null, 'updated_at' => now(),
                ]);
                if (!$result['ok']) self::adjust((int) $claim->ra_shop_id, (int) $claim->segments, 'refund', ['ra_sms_outbox_id' => $claim->id]);
            }, 3);
            $counts[$result['ok'] ? 'sent' : 'failed']++;
        }
        return $counts;
    }

    /** WhatsApp leg of deliver(). A message WhatsApp can't deliver goes back in the queue as a text if the shop allows it. */
    private static function deliverWhatsApp(object $claim): string
    {
        $wa = \App\Services\WhatsApp\RaWhatsApp::class;
        // A shop with its own connected number sends from it, counted against its monthly WhatsApp limit.
        $own = \App\Services\WhatsApp\RaWhatsAppNumbers::updateSender((int) $claim->ra_shop_id);
        $sender = $own ?? $wa::sender();
        $refused = $own && $wa::available() ? \App\Services\WhatsApp\RaWhatsAppNumbers::take((int) $claim->ra_shop_id) : null;
        $result = !$wa::available() ? ['ok' => false, 'id' => null, 'error' => 'WhatsApp is switched off']
            : ($refused ? ['ok' => false, 'id' => null, 'error' => $refused] : $sender->sendTemplate(\App\Services\WhatsApp\RaWhatsAppNumbers::destination($claim), $wa::values($claim)));
        $fallback = !$result['ok'] && (bool) (self::settings((int) $claim->ra_shop_id)->whatsapp_fallback_sms ?? true)
            && RaCustomerNotifyPrefs::allows((int) $claim->ra_shop_id, (int) $claim->ra_customer_id, 'sms');
        DB::transaction(function () use ($claim, $result, $sender, $fallback, $own) {
            if ($result['ok']) {
                DB::table('ra_sms_outbox')->where('id', $claim->id)->update(['status' => 'sent', 'provider' => $sender->name(),
                    'provider_message_id' => $result['id'], 'last_error' => null, 'sent_at' => now(), 'updated_at' => now()]);
                // Meta already charges the shop for its own number, so the message credit goes back.
                if ($own && \App\Services\WhatsApp\RaWhatsAppNumbers::shopPays()) self::adjust((int) $claim->ra_shop_id, (int) $claim->segments, 'refund', ['ra_sms_outbox_id' => $claim->id]);
                return;
            }
            self::adjust((int) $claim->ra_shop_id, (int) $claim->segments, 'refund', ['ra_sms_outbox_id' => $claim->id]);
            DB::table('ra_sms_outbox')->where('id', $claim->id)->update($fallback
                ? ['channel' => 'sms', 'segments' => self::segments((string) $claim->body), 'status' => 'pending', 'last_error' => mb_substr('WhatsApp: '.$result['error'], 0, 480), 'updated_at' => now()]
                : ['status' => 'failed', 'provider' => $sender->name(), 'last_error' => $result['error'], 'updated_at' => now()]);
        }, 3);
        return $result['ok'] ? 'sent' : ($fallback ? 'fallback' : 'failed');
    }
}
