<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Repair Access's own provider accounts (Super Admin > Accounts). Taswar signs up with each provider, then pastes
 * the keys here. Secret fields are stored encrypted and never shown again; plain fields (IDs, names) are shown.
 */
final class RaPlatformAccounts
{
    /** Field types: 'plain' is shown back, 'secret' is encrypted and never shown, 'text' is a multi-line secret. */
    public const SLOTS = [
        // Priority accounts (19 Dec call), in Taswar's order.
        'windows_signing' => ['name' => 'Windows code-signing certificate', 'priority' => 1,
            'why' => 'Signs the Windows desktop app so Windows trusts the download.',
            'fields' => ['publisher_name' => ['Publisher name on the certificate', 'plain'], 'certificate_pfx_base64' => ['Certificate (.pfx) as base64', 'text'], 'certificate_password' => ['Certificate password', 'secret']]],
        'meta' => ['name' => 'Meta Business, WhatsApp and Tech Provider', 'priority' => 2,
            'why' => 'WhatsApp messages from each shop\'s own number, and Facebook/Instagram connections.',
            'fields' => ['app_id' => ['Meta app ID', 'plain'], 'business_id' => ['Business portfolio ID', 'plain'], 'embedded_signup_config_id' => ['WhatsApp embedded sign-up configuration ID', 'plain'],
                'app_secret' => ['App secret', 'secret'], 'system_user_token' => ['System user access token', 'secret'], 'webhook_verify_token' => ['Webhook verify token (any long random text)', 'secret']]],
        'openai' => ['name' => 'OpenAI (ChatGPT) API', 'priority' => 3, 'why' => 'Paid ChatGPT agents and AI features in the POS.',
            'fields' => ['organization_id' => ['Organisation ID (optional)', 'plain'], 'api_key' => ['API key', 'secret']]],
        'anthropic' => ['name' => 'Anthropic (Claude) API', 'priority' => 3, 'why' => 'Paid Claude agents and AI features in the POS.',
            'fields' => ['api_key' => ['API key', 'secret']]],
        'gemini' => ['name' => 'Google Gemini API', 'priority' => 3, 'why' => 'Eva, the voice agent in Repair Agent Pro. The key comes from Google AI Studio. This is not the Google sign-in app below.',
            'fields' => ['api_key' => ['API key', 'secret']]],
        'google_play' => ['name' => 'Google Play developer', 'priority' => 4, 'why' => 'Publishes new Android app versions. The first release is done by hand; Google\'s review still applies.',
            'fields' => ['package_names' => ['App package names (comma separated)', 'plain'], 'service_account_json' => ['Publishing service account key (JSON)', 'text']]],
        'apple' => ['name' => 'Apple developer (iOS and Mac)', 'priority' => 5, 'why' => 'Publishes the iPhone app and signs the Mac desktop app. The first release is done by hand; Apple\'s review still applies.',
            'fields' => ['team_id' => ['Team ID', 'plain'], 'issuer_id' => ['App Store Connect issuer ID', 'plain'], 'key_id' => ['App Store Connect key ID', 'plain'], 'private_key_p8' => ['App Store Connect private key (.p8)', 'text']]],
        'imagekit' => ['name' => 'ImageKit (resold image storage)', 'priority' => 6, 'why' => 'Product photos for every shop, one folder per shop.',
            'manage_route' => 'ra.admin.image-storage', 'fields' => []],
        'google_signin' => ['name' => 'Google sign-in app (Drive, Sheets, Picker)', 'priority' => 7, 'why' => 'Shops connect their Google Drive; reports are kept in the Repair Access Google account.',
            'fields' => ['client_id' => ['OAuth client ID', 'plain'], 'project_number' => ['Cloud project number', 'plain'], 'client_secret' => ['OAuth client secret', 'secret'], 'picker_api_key' => ['Picker API key', 'secret']]],
        'expo' => ['name' => 'Expo (phone app builds and push alerts)', 'priority' => 8,
            'why' => 'Push alerts to the admin phone app on Android and iPhone. The project ID is on the project\'s page at expo.dev.',
            'fields' => ['project_id' => ['Expo project ID', 'plain'], 'access_token' => ['Push access token (optional, if push security is on)', 'secret']]],
        'pagespeed' => ['name' => 'Google PageSpeed (website speed checks)', 'priority' => 28, 'why' => 'Shops see how fast their website opens. The key is free: Google Cloud, PageSpeed Insights API, then Credentials.',
            'fields' => ['api_key' => ['API key', 'secret']]],
        'shop_search' => ['name' => 'Search company (finds shops to watch)', 'priority' => 27, 'why' => 'Finds new names for Research, Shops to watch. Any company that answers searches with JSON will do. It stays off until its switch on that page is on.',
            'fields' => ['provider' => ['Company', 'plain'], 'address' => ['Search address (https, with {q} where the words go)', 'plain'], 'key_name' => ['Name of the header that carries the key, such as X-API-Key (optional)', 'plain'], 'api_key' => ['API key', 'secret']]],
        // Other accounts that run through Repair Access (resell section).
        'twilio' => ['name' => 'Twilio SMS', 'priority' => 20, 'why' => 'Text messages for shops that switch on SMS.',
            'fields' => ['account_sid' => ['Account SID', 'plain'], 'from' => ['Sender (number or name)', 'plain'], 'auth_token' => ['Auth token', 'secret']]],
        'email_sending' => ['name' => 'Email sending', 'priority' => 21, 'why' => 'Transactional email for shops without their own mail server.',
            'fields' => ['provider' => ['Provider (e.g. Postmark, Amazon SES)', 'plain'], 'from_domain' => ['Sending domain', 'plain'], 'api_key' => ['API key', 'secret']]],
        'gemini_video' => ['name' => 'Google Gemini Omni Flash (video)', 'priority' => 20, 'group' => 'video', 'why' => 'Everyday promo videos, 3 to 15 seconds with sound. Google has no free plan for video, so use a key from its own Google AI Studio project with billing on. Keep it apart from Eva\'s key, so video never turns Eva\'s calls into paid ones.',
            'fields' => ['api_key' => ['API key', 'secret']]],
        'xai' => ['name' => 'xAI Grok (video)', 'priority' => 21, 'group' => 'video', 'why' => 'Low-cost promo videos. The key comes from the xAI console. Check xAI\'s price and its terms for selling videos on to shops first.',
            'fields' => ['api_key' => ['API key', 'secret']]],
        'higgsfield' => ['name' => 'Higgsfield (best quality video)', 'priority' => 22, 'group' => 'video', 'why' => 'For shops that want the best looking videos. Waits for Higgsfield\'s written OK to resell.',
            'fields' => ['api_key' => ['API key', 'secret']]],
        'image_ai' => ['name' => 'Banner and image AI', 'priority' => 23, 'why' => 'Banner designs from templates in the POS.',
            'fields' => ['provider' => ['Provider', 'plain'], 'api_key' => ['API key', 'secret']]],
        'imei_checks' => ['name' => 'IMEI checks (CheckMEND or similar)', 'priority' => 24, 'why' => 'Blacklist and finance checks before buying a device.',
            'fields' => ['provider' => ['Provider', 'plain'], 'account_id' => ['Account ID', 'plain'], 'api_key' => ['API key', 'secret']]],
        'address_lookup' => ['name' => 'Address lookup', 'priority' => 25, 'why' => 'Postcode to address at booking and checkout.',
            'fields' => ['provider' => ['Provider (e.g. getAddress.io)', 'plain'], 'api_key' => ['API key', 'secret']]],
        'courier_labels' => ['name' => 'Courier labels', 'priority' => 26, 'why' => 'Courier labels for shops without their own courier account.',
            'fields' => ['provider' => ['Provider', 'plain'], 'account_id' => ['Account ID', 'plain'], 'api_key' => ['API key', 'secret']]],
    ];

    public static function available(): bool
    {
        return (bool) config('ra_platform_accounts.enabled') && Schema::hasTable('ra_platform_accounts');
    }

    public static function row(string $slot): ?object
    {
        return Schema::hasTable('ra_platform_accounts') ? DB::table('ra_platform_accounts')->where('slot', $slot)->first() : null;
    }

    /** What the Super Admin page shows: plain values, and for secrets only whether they are saved. */
    public static function overview(): array
    {
        $out = [];
        foreach (self::SLOTS as $key => $slot) {
            $row = self::row($key);
            $plain = $row ? (json_decode((string) $row->plain, true) ?: []) : [];
            $secrets = $row && $row->secrets_encrypted ? array_keys(self::decrypt($row->secrets_encrypted)) : [];
            $fields = [];
            foreach ($slot['fields'] as $f => [$label, $type]) {
                $fields[$f] = ['label' => $label, 'type' => $type, 'value' => $type === 'plain' ? ($plain[$f] ?? '') : null,
                    'saved' => $type === 'plain' ? (($plain[$f] ?? '') !== '') : in_array($f, $secrets, true)];
            }
            $configured = $slot['fields'] ? collect($fields)->every(fn ($f) => $f['saved'] || str_contains($f['label'], 'optional')) : self::externalConfigured($key);
            $out[$key] = $slot + ['key' => $key, 'fields_state' => $fields, 'configured' => $configured, 'updated_at' => $row->updated_at ?? null];
        }
        return $out;
    }

    private static function externalConfigured(string $key): bool
    {
        return $key === 'imagekit' && RaProductImages::configured();
    }

    /** Save a slot. Blank secret fields keep what is saved. */
    public static function save(string $slot, array $input, int $actor): void
    {
        abort_unless(isset(self::SLOTS[$slot]) && self::SLOTS[$slot]['fields'], 404);
        $row = self::row($slot);
        $plain = $row ? (json_decode((string) $row->plain, true) ?: []) : [];
        $secrets = $row && $row->secrets_encrypted ? self::decrypt($row->secrets_encrypted) : [];
        foreach (self::SLOTS[$slot]['fields'] as $f => [$label, $type]) {
            $v = trim((string) ($input[$f] ?? ''));
            if (mb_strlen($v) > 20000) throw ValidationException::withMessages([$f => $label.' is too long.']);
            if ($type === 'plain') {
                if (mb_strlen($v) > 300 || preg_match('/[\x00-\x1f\x7f]/', $v)) throw ValidationException::withMessages([$f => $label.': use one line of up to 300 characters.']);
                $plain[$f] = $v;
            } elseif ($v !== '') {
                $secrets[$f] = $v;
            }
        }
        $data = ['plain' => json_encode($plain), 'secrets_encrypted' => $secrets ? Crypt::encryptString(json_encode($secrets)) : null,
            'updated_by' => $actor, 'updated_at' => now()];
        DB::table('ra_platform_accounts')->updateOrInsert(['slot' => $slot], $data + ['created_at' => $row->created_at ?? now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'platform_accounts.saved',
            'details' => json_encode(['slot' => $slot, 'secret_fields' => array_keys($secrets)]), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function forget(string $slot, int $actor): void
    {
        abort_unless(isset(self::SLOTS[$slot]), 404);
        DB::table('ra_platform_accounts')->where('slot', $slot)->delete();
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'platform_accounts.removed',
            'details' => json_encode(['slot' => $slot]), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** For server code only: one value of a slot (plain or secret), or null. */
    public static function get(string $slot, string $field): ?string
    {
        $row = self::row($slot);
        if (!$row) return null;
        $plain = json_decode((string) $row->plain, true) ?: [];
        if (array_key_exists($field, $plain)) return $plain[$field] !== '' ? $plain[$field] : null;
        return $row->secrets_encrypted ? (self::decrypt($row->secrets_encrypted)[$field] ?? null) : null;
    }

    private static function decrypt(string $value): array
    {
        try { return json_decode(Crypt::decryptString($value), true) ?: []; } catch (\Throwable) { return []; }
    }
}
