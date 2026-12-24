<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Services Repair Access resells to shops through its own accounts. Taswar sets a price per unit and a default
 * monthly cap per shop in Super Admin; a shop switches a service on in the POS without signing up anywhere.
 * Usage is counted per month: a warning at 80% of the cap, and the service pauses at the cap.
 * No charge is taken for usage yet: billing for resold services needs Taswar's yes.
 */
final class RaResell
{
    public const SERVICES = [
        'sms' => ['name' => 'Text messages (SMS)', 'unit' => 'message', 'account' => 'twilio', 'note' => 'Repair updates and reminders by text.'],
        'whatsapp' => ['name' => 'WhatsApp messages', 'unit' => 'template message', 'account' => 'meta', 'note' => 'Sent from the shop\'s own WhatsApp number. Meta charges per template message.'],
        'claude' => ['name' => 'Claude AI agent', 'unit' => 'task', 'account' => 'anthropic', 'note' => 'Chats go to Anthropic; the privacy page and chat say so.'],
        'chatgpt' => ['name' => 'ChatGPT AI agent', 'unit' => 'task', 'account' => 'openai', 'note' => 'Chats go to OpenAI; the privacy page and chat say so.'],
        'video_google' => ['name' => 'Everyday videos (Google Gemini Omni Flash)', 'unit' => 'video', 'account' => 'gemini_video', 'building' => true, 'note' => 'Google charges by the second. Set a price that covers a 15 second video.'],
        'video_grok' => ['name' => 'Low-cost videos (xAI Grok)', 'unit' => 'video', 'account' => 'xai', 'building' => true, 'needs_terms' => true, 'note' => 'xAI charges by the second, more for sharper video.'],
        'video' => ['name' => 'Best quality videos (Higgsfield)', 'unit' => 'video', 'account' => 'higgsfield', 'needs_terms' => true,
            'note' => 'A "make a promo video" button with templates, not raw access. Needs Higgsfield\'s written OK before it can be switched on.'],
        'banners' => ['name' => 'Banner designs', 'unit' => 'design', 'account' => 'image_ai', 'note' => 'Banners from templates with the shop\'s logo.'],
        'imagekit' => ['name' => 'Image storage', 'unit' => 'GB', 'account' => 'imagekit', 'note' => 'Product photos on ImageKit.'],
    ];

    public static function installed(): bool
    {
        return Schema::hasTable('ra_resell_services');
    }

    public static function shopFacing(): bool
    {
        return (bool) config('ra_platform_accounts.resell_enabled') && self::installed();
    }

    public static function settings(): array
    {
        $rows = self::installed() ? DB::table('ra_resell_services')->get()->keyBy('service') : collect();
        $out = [];
        foreach (self::SERVICES as $k => $s) {
            $r = $rows->get($k);
            $out[$k] = $s + ['key' => $k, 'enabled' => (bool) ($r->enabled ?? false), 'price_pence' => (int) ($r->price_pence ?? 0),
                'default_cap' => (int) ($r->default_cap ?? 0), 'terms_confirmed' => (bool) ($r->terms_confirmed ?? false),
                'account_ready' => (bool) (RaPlatformAccounts::overview()[$s['account']]['configured'] ?? false)];
        }
        return $out;
    }

    public static function saveService(string $service, array $data, int $actor): void
    {
        abort_unless(isset(self::SERVICES[$service]), 404);
        if (!empty($data['enabled']) && !empty(self::SERVICES[$service]['building'])) {
            throw ValidationException::withMessages(['enabled' => 'The shop screen for this video maker is not built yet. Save the price with the switch off.']);
        }
        $needsTerms = self::SERVICES[$service]['needs_terms'] ?? false;
        $terms = (bool) ($data['terms_confirmed'] ?? false);
        if (!empty($data['enabled']) && $needsTerms && !$terms) {
            throw ValidationException::withMessages(['enabled' => 'Tick that you have the provider\'s written OK to resell before switching this on.']);
        }
        DB::table('ra_resell_services')->updateOrInsert(['service' => $service], ['enabled' => (bool) ($data['enabled'] ?? false),
            'price_pence' => (int) $data['price_pence'], 'default_cap' => (int) $data['default_cap'], 'terms_confirmed' => $terms,
            'updated_by' => $actor, 'updated_at' => now(), 'created_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'resell.service_saved',
            'details' => json_encode(['service' => $service] + $data), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Services a shop can see: switched on by Super Admin with the account keys saved. */
    public static function forShop(int $shop): array
    {
        $own = DB::table('ra_resell_shop_services')->where('ra_shop_id', $shop)->get()->keyBy('service');
        $period = now()->format('Y-m');
        $used = DB::table('ra_resell_usage')->where('ra_shop_id', $shop)->where('period', $period)->pluck('units', 'service');
        $out = [];
        foreach (self::settings() as $k => $s) {
            if (!$s['enabled'] || !$s['account_ready']) continue;
            $mine = $own->get($k);
            $cap = $mine && $mine->cap !== null ? (int) $mine->cap : $s['default_cap'];
            $out[$k] = $s + ['on' => (bool) ($mine->enabled ?? false), 'cap' => $cap, 'used' => (int) ($used[$k] ?? 0)];
        }
        return $out;
    }

    public static function setShop(int $shop, string $service, bool $on, int $actor, ?int $cap = null, bool $setCap = false): void
    {
        if (!isset(self::forShop($shop)[$service]) && $on) abort(404);
        $row = ['enabled' => $on, 'updated_by' => $actor, 'updated_at' => now()];
        if ($setCap) $row['cap'] = $cap;
        $exists = DB::table('ra_resell_shop_services')->where('ra_shop_id', $shop)->where('service', $service)->exists();
        $exists ? DB::table('ra_resell_shop_services')->where('ra_shop_id', $shop)->where('service', $service)->update($row)
            : DB::table('ra_resell_shop_services')->insert($row + ['ra_shop_id' => $shop, 'service' => $service, 'created_at' => now()]);
    }

    /**
     * Use $units of a service for a shop this month. Returns ['ok' => bool, 'warn' => bool, 'used' => int, 'cap' => int].
     * Refuses when the service is off for the shop or the month's cap would be passed. A cap of 0 means no use.
     */
    public static function consume(int $shop, string $service, int $units = 1): array
    {
        $s = self::forShop($shop)[$service] ?? null;
        if (!$s || !$s['on']) return ['ok' => false, 'warn' => false, 'used' => 0, 'cap' => 0, 'reason' => 'off'];
        $period = now()->format('Y-m');
        return DB::transaction(function () use ($shop, $service, $units, $s, $period) {
            DB::table('ra_resell_usage')->insertOrIgnore(['ra_shop_id' => $shop, 'service' => $service, 'period' => $period, 'units' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('ra_resell_usage')->where('ra_shop_id', $shop)->where('service', $service)->where('period', $period)->lockForUpdate()->first();
            $cap = $s['cap'];
            if ((int) $row->units + $units > $cap) return ['ok' => false, 'warn' => true, 'used' => (int) $row->units, 'cap' => $cap, 'reason' => 'cap'];
            $used = (int) $row->units + $units;
            $warn = $cap > 0 && $used * 100 >= $cap * (int) config('ra_platform_accounts.warn_at_percent', 80);
            $update = ['units' => $used, 'updated_at' => now()];
            $firstWarn = $warn && !$row->warned_at;
            if ($firstWarn) $update['warned_at'] = now();
            DB::table('ra_resell_usage')->where('id', $row->id)->update($update);
            return ['ok' => true, 'warn' => $warn, 'first_warning' => $firstWarn, 'used' => $used, 'cap' => $cap, 'reason' => null];
        });
    }

    /** Super Admin: this month's usage per shop and service. */
    public static function usage(): \Illuminate\Support\Collection
    {
        return DB::table('ra_resell_usage as u')->leftJoin('ra_shops as s', 's.id', '=', 'u.ra_shop_id')
            ->where('u.period', now()->format('Y-m'))->orderBy('s.name')->get(['u.*', 's.name']);
    }
}
