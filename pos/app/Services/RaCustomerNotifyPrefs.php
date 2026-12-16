<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How each customer wants repair updates: email, SMS and WhatsApp, each on or off. Only service updates about the
 * customer's own repairs; marketing consent is recorded separately. A customer with no saved row gets every channel.
 */
class RaCustomerNotifyPrefs
{
    public const CHANNELS = ['email' => 'Email', 'sms' => 'Text message (SMS)', 'whatsapp' => 'WhatsApp'];

    public static function available(): bool
    {
        return (bool) config('ra_customer_notify.enabled') && Schema::hasTable('ra_customer_notify_prefs');
    }

    /** @return array{email: bool, sms: bool, whatsapp: bool} */
    public static function get(int $shop, int $customer): array
    {
        $row = self::available() ? DB::table('ra_customer_notify_prefs')->where('ra_shop_id', $shop)->where('ra_customer_id', $customer)->first() : null;
        return ['email' => (bool) ($row->repair_email ?? true), 'sms' => (bool) ($row->repair_sms ?? true), 'whatsapp' => (bool) ($row->repair_whatsapp ?? true)];
    }

    public static function allows(int $shop, ?int $customer, string $channel): bool
    {
        if (!$customer || !self::available()) return true;
        return self::get($shop, $customer)[$channel] ?? true;
    }

    public static function save(int $shop, int $customer, array $choice, ?int $actor, string $source = 'staff'): void
    {
        $values = ['repair_email' => !empty($choice['email']), 'repair_sms' => !empty($choice['sms']), 'repair_whatsapp' => !empty($choice['whatsapp'])];
        DB::transaction(function () use ($shop, $customer, $values, $actor, $source) {
            $before = self::get($shop, $customer);
            DB::table('ra_customer_notify_prefs')->updateOrInsert(['ra_shop_id' => $shop, 'ra_customer_id' => $customer],
                $values + ['source' => $source, 'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'customer.notify_prefs_changed',
                'details' => json_encode(['customer' => $customer, 'before' => $before, 'after' => array_map('boolval', array_combine(['email', 'sms', 'whatsapp'], array_values($values))), 'source' => $source]),
                'created_at' => now(), 'updated_at' => now()]);
        });
    }
}
