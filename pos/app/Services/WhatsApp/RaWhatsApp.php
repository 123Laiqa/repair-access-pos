<?php

namespace App\Services\WhatsApp;

use App\Services\RaSms;
use Illuminate\Support\Facades\{DB, Schema};

/** WhatsApp as a second channel for the repair updates that RaSms queues and charges for. */
final class RaWhatsApp
{
    public static ?WhatsAppSender $sender = null;

    public static function available(): bool
    {
        return (bool) config('ra_whatsapp.enabled') && RaSms::available() && Schema::hasColumn('ra_sms_outbox', 'channel');
    }

    public static function sender(): WhatsAppSender
    {
        if (self::$sender) return self::$sender;
        return config('ra_whatsapp.provider') === 'meta' ? new MetaWhatsAppSender((array) config('ra_whatsapp.meta')) : new FakeWhatsAppSender();
    }

    public static function channelFor(object $settings, string $phone): string
    {
        return self::available() && ($settings->channel ?? 'sms') === 'whatsapp' && !self::optedOut($phone) ? 'whatsapp' : 'sms';
    }

    public static function optedOut(string $phone): bool
    {
        return Schema::hasTable('ra_whatsapp_opt_outs') && DB::table('ra_whatsapp_opt_outs')->where('phone_e164', $phone)->exists();
    }

    /** Values for the approved template: shop, device, repair number, status, and the tracking line. */
    public static function values(object $row): array
    {
        $shop = DB::table('ra_shops')->where('id', $row->ra_shop_id)->first();
        $repair = DB::table('ra_repairs')->where('id', $row->ra_repair_id)->first();
        $status = (string) DB::table('ra_repair_events')->where('id', $row->ra_repair_event_id)->value('new_status');
        $track = preg_match('#Track it: (\S+)#', (string) $row->body, $m) ? 'Track it: '.$m[1] : 'Ask the shop if you have any questions.';
        $clean = fn ($v) => mb_substr(trim(preg_replace('/\s+/', ' ', (string) $v)), 0, 200); // Meta refuses new lines and long runs of spaces
        return [$clean($shop->name ?? 'Your repair shop'), $clean(trim(($repair->device_brand ?? '').' '.($repair->device_model ?? '')) ?: 'device'),
            'RA-R'.$row->ra_repair_id, $clean(RaSms::STATUS_LABELS[$status] ?? str_replace('_', ' ', $status)), $clean($track)];
    }

    /** Apply a status update or a reply from Meta's webhook. */
    public static function handleWebhook(array $payload): void
    {
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $v = (array) ($change['value'] ?? []);
                foreach ((array) ($v['statuses'] ?? []) as $s) {
                    if (!is_string($s['id'] ?? null) || !in_array($s['status'] ?? '', ['delivered', 'read', 'failed'], true)) continue;
                    DB::table('ra_sms_outbox')->where('channel', 'whatsapp')->where('provider_message_id', $s['id'])
                        ->where(fn ($q) => $q->whereNull('delivery_status')->orWhere('delivery_status', '!=', 'read'))
                        ->update(['delivery_status' => $s['status'], 'updated_at' => now()]);
                    // Meta can accept a reply and refuse it later, for example when the free replies are used up and no card is added.
                    if ($s['status'] === 'failed' && RaWhatsAppNumbers::enabled()) DB::table('ra_whatsapp_messages')->where('wa_message_id', $s['id'])->where('direction', 'out')
                        ->update(['status' => 'failed', 'error' => mb_substr((string) ($s['errors'][0]['error_data']['details'] ?? $s['errors'][0]['title'] ?? 'Meta did not deliver it'), 0, 200), 'updated_at' => now()]);
                }
                // Coexistence: messages the shop sent from the WhatsApp Business app on its phone.
                foreach ((array) ($v['message_echoes'] ?? []) as $m) RaWhatsAppNumbers::echo($v, (array) $m);
                foreach ((array) ($v['messages'] ?? []) as $m) {
                    $text = strtoupper(trim((string) ($m['text']['body'] ?? $m['button']['text'] ?? '')));
                    $phone = RaSms::e164('+'.preg_replace('/\D/', '', (string) ($m['from'] ?? '')));
                    if (!$phone) continue;
                    // Meta's "Stop promotions" button (or "STOP OFFERS") stops offers only; repair updates still arrive.
                    if (in_array($text, ['STOP PROMOTIONS', 'STOP OFFERS'], true)) { RaWhatsAppNumbers::stopMarketing($phone); continue; }
                    if (!in_array($text, ['STOP', 'UNSUBSCRIBE', 'STOP ALL', 'OPT OUT'], true)) { RaWhatsAppNumbers::receive($v, (array) $m); continue; }
                    DB::table('ra_whatsapp_opt_outs')->insertOrIgnore(['phone_e164' => $phone, 'created_at' => now(), 'updated_at' => now()]);
                    RaWhatsAppNumbers::stopMarketing($phone); // also recorded on the customer's marketing choices
                    // A STOP turns off repair updates for that number on every channel, as the customer would expect.
                    DB::table('ra_sms_preferences')->where('phone_e164', $phone)->update(['enabled' => false, 'updated_at' => now()]);
                    DB::table('ra_sms_outbox')->where('to_e164', $phone)->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);
                }
            }
        }
    }
}
