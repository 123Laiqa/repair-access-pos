<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Google Drive and Sheets connector (Taswar, 19 Dec). Each shop connects its own Google account. The POS creates a
 * "Repair Access POS" folder with Reports, Repair Prices, Stock and Stock Images folders inside.
 *   - Repair prices and stock: edits and new rows go into the POS after checks. A price or count that looks wrong is
 *     rejected or held, and every deleted row is flagged for approval in the POS before anything is removed.
 *   - Reports: owned by the Repair Access Google account and shared with the shop as view only (Google enforces it), with a
 *     "Reports" shortcut in the shop's folder; rewritten hourly, past months kept in subfolders.
 *   - Stock Images: photos the shop picks in Google's file picker are matched by SKU or barcode and stored on ImageKit.
 *   - Every change from a sheet is logged (ra_google_drive_changes) and the result shown in the sheet's status column.
 * Scope drive.file only: the POS can open the files it created and nothing else in the shop's Drive.
 */
class RaGoogleDrive
{
    /** The Repair Access Google account (Super Admin) is stored as the connection of "shop" 0; it owns every shop's reports. */
    public const PLATFORM = 0;

    /**
     * Folders the POS makes inside the shop's "Repair Access POS" folder (Taswar's plan, 19 Dec). Reports are not here:
     * they live in the Repair Access Google account, shared with the shop as view only, with a "Reports" shortcut here.
     */
    public const FOLDERS = ['prices' => 'Repair Prices', 'stock' => 'Stock', 'images' => 'Stock Images'];

    /** Sheets: area => [folder, sheet name]. Prices and Stock are in the shop's Drive; reports are in the Repair Access account. */
    public const FILES = [
        'prices' => ['prices', 'Repair prices'],
        'stock' => ['stock', 'Stock list'],
        'devices' => ['root', 'Buy and sell prices'],
        'sales' => ['reports', 'Sales'],
        'repairs' => ['reports', 'Repairs'],
        'stock_report' => ['reports', 'Stock value'],
        'commissions' => ['reports', 'Staff commissions'],
    ];

    public const REPORTS = ['sales', 'repairs', 'stock_report', 'commissions'];

    public static function available(): bool
    {
        return (bool) config('ra_google_drive.enabled') && Schema::hasTable('ra_google_drive_connections');
    }

    /** Google sign-in app keys are on the server (set by Dot or the owner). */
    public static function configured(): bool
    {
        return self::clientId() !== '' && self::clientSecret() !== '';
    }

    /** Keys pasted in Super Admin > Accounts (Google sign-in app) win; the server .env is the fallback. */
    public static function key(string $field, string $config): string
    {
        try { $v = RaPlatformAccounts::get('google_signin', $field); } catch (\Throwable) { $v = null; }
        return trim((string) ($v ?? '')) !== '' ? trim((string) $v) : (string) config($config);
    }

    public static function clientId(): string { return self::key('client_id', 'ra_google_drive.client_id'); }
    public static function clientSecret(): string { return self::key('client_secret', 'ra_google_drive.client_secret'); }
    public static function pickerKey(): string { return self::key('picker_api_key', 'ra_image_storage.picker_api_key'); }
    public static function pickerAppId(): string { return self::key('project_number', 'ra_image_storage.picker_app_id'); }

    public static function connection(int $shop): ?object
    {
        return DB::table('ra_google_drive_connections')->where('ra_shop_id', $shop)->first();
    }

    // ---------- Sign-in ----------

    public function authUrl(string $redirect, string $state): string
    {
        return config('ra_google_drive.auth_url') . '?' . http_build_query(['client_id' => self::clientId(), 'redirect_uri' => $redirect,
            'response_type' => 'code', 'scope' => config('ra_google_drive.scope'), 'access_type' => 'offline', 'prompt' => 'consent',
            'include_granted_scopes' => 'false', 'state' => $state]);
    }

    /** Exchanges Google's sign-in code and saves the connection for a shop (or PLATFORM). */
    private function saveConnection(int $shop, ?int $actor, string $code, string $redirect, string $folderName): object
    {
        $r = Http::asForm()->timeout($this->timeout())->post(config('ra_google_drive.token_url'), ['code' => $code, 'client_id' => self::clientId(),
            'client_secret' => self::clientSecret(), 'redirect_uri' => $redirect, 'grant_type' => 'authorization_code']);
        if ($r->failed() || !$r->json('refresh_token')) throw new \RuntimeException('Google did not accept the sign-in. Try connecting again.');
        if (!str_contains(' ' . (string) $r->json('scope') . ' ', ' ' . config('ra_google_drive.scope') . ' ')) {
            throw new \RuntimeException('Google Drive access was not allowed. Tick the Drive box on Google\'s screen and try again.');
        }
        $row = ['account_email' => null, 'refresh_token_encrypted' => Crypt::encryptString((string) $r->json('refresh_token')),
            'access_token_encrypted' => Crypt::encryptString((string) $r->json('access_token')), 'access_expires_at' => now()->addSeconds(max(60, (int) $r->json('expires_in', 3600) - 60)),
            'folder_name' => $folderName, 'folder_id' => null, 'sheets' => null, 'seen' => null, 'exported' => null, 'exported_at' => null, 'last_error' => null, 'connected_by' => $actor, 'updated_at' => now()];
        DB::table('ra_google_drive_connections')->where('ra_shop_id', $shop)->exists()
            ? DB::table('ra_google_drive_connections')->where('ra_shop_id', $shop)->update($row)
            : DB::table('ra_google_drive_connections')->insert($row + ['ra_shop_id' => $shop, 'created_at' => now()]);
        $c = self::connection($shop);
        try {
            $email = $this->api($c, 'get', config('ra_google_drive.drive_api') . '/about', ['fields' => 'user(emailAddress)'])->json('user.emailAddress');
        } catch (\RuntimeException) {
            $email = null;
        }
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['account_email' => $email ? Str::limit((string) $email, 180, '') : null]);
        return self::connection($shop);
    }

    /** Finishes a shop's sign-in and creates its folders and sheets; reports follow when the Repair Access account is connected. */
    public function finish(User $u, string $code, string $redirect, string $folderName): object
    {
        $shop = (int) $u->ra_shop_id;
        $this->saveConnection($shop, $u->id, $code, $redirect, $folderName);
        $this->createFiles(self::connection($shop));
        app(RaGoogleDriveSheets::class)->exportAll(self::connection($shop));
        $c = self::connection($shop);
        $this->audit($shop, $u->id, 'google_drive.connected', ['account' => $c->account_email, 'folder' => $folderName]);
        return $c;
    }

    /** Super Admin connects the Repair Access Google account that owns all shops' report sheets. */
    public function finishPlatform(User $u, string $code, string $redirect): object
    {
        $c = $this->saveConnection(self::PLATFORM, $u->id, $code, $redirect, 'Repair Access shop reports');
        $root = $this->folder($c, 'Repair Access shop reports', null);
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['folder_id' => $root]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => null, 'action' => 'google_drive.platform_connected',
            'details' => json_encode(['account' => $c->account_email]), 'created_at' => now(), 'updated_at' => now()]);
        return self::connection(self::PLATFORM);
    }

    /**
     * Makes the shop's report folder and sheets in the Repair Access account, shares the folder with the shop's Google
     * account as view only (Google enforces it), and puts a "Reports" shortcut in the shop's folder. False until both
     * accounts are connected.
     */
    public function setupReports(object $shopConn): bool
    {
        $owner = self::connection(self::PLATFORM);
        if (!$owner || !$owner->folder_id || !$shopConn->folder_id) return false;
        if (!$shopConn->account_email) {
            DB::table('ra_google_drive_connections')->where('id', $shopConn->id)->update(['last_error' => 'Reports could not be shared: Google did not give this account\'s email. Reconnect Google Drive.']);
            return false;
        }
        $shopName = (string) DB::table('ra_shops')->where('id', $shopConn->ra_shop_id)->value('name');
        $folder = $this->folder($owner, Str::limit($shopName, 80, '') . ' reports (shop ' . $shopConn->ra_shop_id . ')', $owner->folder_id);
        $files = [];
        foreach (self::REPORTS as $area) $files[$area] = $this->sheet($owner, self::FILES[$area][1], $folder);
        $permission = $this->api($owner, 'post', config('ra_google_drive.drive_api') . '/files/' . rawurlencode($folder) . '/permissions',
            ['type' => 'user', 'role' => 'reader', 'emailAddress' => $shopConn->account_email], 'sendNotificationEmail=false&fields=id')->json('id');
        $shortcut = null;
        try {
            $shortcut = $this->api($shopConn, 'post', config('ra_google_drive.drive_api') . '/files', ['name' => 'Reports', 'mimeType' => 'application/vnd.google-apps.shortcut',
                'parents' => [$shopConn->folder_id], 'shortcutDetails' => ['targetId' => $folder]], 'fields=id')->json('id');
        } catch (\RuntimeException) {
            // The reports are still shared with the shop ("Shared with me") without the shortcut.
        }
        $meta = json_decode((string) $shopConn->sheets, true) ?: [];
        $meta['folders']['reports'] = $folder;
        $meta['files'] = array_merge($meta['files'] ?? [], $files);
        $meta['reports'] = ['owner' => 'platform', 'permission' => $permission, 'shortcut' => $shortcut];
        DB::table('ra_google_drive_connections')->where('id', $shopConn->id)->update(['sheets' => json_encode($meta)]);
        return true;
    }

    public function disconnect(User $u): void
    {
        $c = self::connection($u->ra_role === 'super_admin' ? self::PLATFORM : (int) $u->ra_shop_id);
        if (!$c) return;
        // Stop sharing the shop's reports; the report sheets stay in the Repair Access account.
        $meta = json_decode((string) $c->sheets, true) ?: [];
        if (($owner = self::connection(self::PLATFORM)) && !empty($meta['reports']['permission']) && (int) $c->ra_shop_id !== self::PLATFORM) {
            try {
                $this->api($owner, 'delete', config('ra_google_drive.drive_api') . '/files/' . rawurlencode($meta['folders']['reports']) . '/permissions/' . rawurlencode($meta['reports']['permission']));
            } catch (\RuntimeException) {
            }
        }
        try {
            if (RaGoogleConnect::mayRevoke((int) $c->ra_shop_id, 'drive')) Http::asForm()->timeout($this->timeout())->post('https://oauth2.googleapis.com/revoke', ['token' => Crypt::decryptString($c->refresh_token_encrypted)]);
        } catch (\Throwable) {
            // The connection is removed here whatever Google answers; the files stay in the shop's own Drive.
        }
        DB::table('ra_google_drive_connections')->where('id', $c->id)->delete();
        if ((int) $c->ra_shop_id !== self::PLATFORM) $this->audit((int) $u->ra_shop_id, $u->id, 'google_drive.disconnected', ['account' => $c->account_email]);
    }

    // ---------- Drive and Sheets calls ----------

    private function createFiles(object $c): void
    {
        $root = $this->folder($c, $c->folder_name, null);
        $folders = ['root' => $root];
        foreach (self::FOLDERS as $key => $label) $folders[$key] = $this->folder($c, $label, $root);
        $files = [];
        foreach (self::FILES as $area => [$folder, $label]) {
            if ($area === 'devices' && !DevicePrices\RaDevicePriceSheet::on((int) $c->ra_shop_id)) continue;
            if (!in_array($area, self::REPORTS, true)) $files[$area] = $this->sheet($c, $label, $folders[$folder]);
        }
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['folder_id' => $root,
            'sheets' => json_encode(['folders' => $folders, 'files' => $files]), 'updated_at' => now()]);
    }

    public function folder(object $c, string $name, ?string $parent): string
    {
        $id = $this->api($c, 'post', config('ra_google_drive.drive_api') . '/files', ['name' => $name, 'mimeType' => 'application/vnd.google-apps.folder']
            + ($parent ? ['parents' => [$parent]] : []), 'fields=id')->json('id');
        if (!$id) throw new \RuntimeException("Google Drive did not create the $name folder.");
        return (string) $id;
    }

    public function sheet(object $c, string $name, string $parent): string
    {
        $id = $this->api($c, 'post', config('ra_google_drive.drive_api') . '/files', ['name' => $name, 'mimeType' => 'application/vnd.google-apps.spreadsheet', 'parents' => [$parent]], 'fields=id')->json('id');
        if (!$id) throw new \RuntimeException("Google Drive did not create the $name sheet.");
        return (string) $id;
    }

    /** Name, type and size of a file the shop picked in Google's file picker (drive.file grants access to picked files only). */
    public function fileInfo(object $c, string $fileId): array
    {
        return $this->api($c, 'get', config('ra_google_drive.drive_api') . '/files/' . rawurlencode($fileId), ['fields' => 'id,name,mimeType,size'])->json() ?? [];
    }

    public function download(object $c, string $fileId): string
    {
        return $this->api($c, 'get', config('ra_google_drive.drive_api') . '/files/' . rawurlencode($fileId), ['alt' => 'media'])->body();
    }

    /** A short-lived access token for Google's file picker in the shop's own browser (drive.file scope only). */
    public function pickerToken(object $c): string
    {
        return $this->token($c);
    }

    public function modifiedTime(object $c, string $fileId): ?string
    {
        return $this->api($c, 'get', config('ra_google_drive.drive_api') . '/files/' . rawurlencode($fileId), ['fields' => 'modifiedTime'])->json('modifiedTime');
    }

    /** @return list<list<string>> */
    public function read(object $c, string $sheetId, string $range): array
    {
        $v = $this->api($c, 'get', config('ra_google_drive.sheets_api') . '/' . rawurlencode($sheetId) . '/values/' . rawurlencode($range), ['valueRenderOption' => 'FORMATTED_VALUE'])->json('values') ?? [];
        return array_map(fn ($row) => array_map(fn ($cell) => (string) $cell, (array) $row), (array) $v);
    }

    public function write(object $c, string $sheetId, string $range, array $values): void
    {
        $this->api($c, 'put', config('ra_google_drive.sheets_api') . '/' . rawurlencode($sheetId) . '/values/' . rawurlencode($range), ['values' => $values], 'valueInputOption=RAW');
    }

    /** Several cell ranges in one request. @param array<string, list<list<string>>> $ranges range => values */
    public function writeMany(object $c, string $sheetId, array $ranges): void
    {
        foreach (array_chunk($ranges, 500, true) as $some) {
            $this->api($c, 'post', config('ra_google_drive.sheets_api') . '/' . rawurlencode($sheetId) . '/values:batchUpdate',
                ['valueInputOption' => 'RAW', 'data' => array_map(fn ($range, $values) => ['range' => $range, 'values' => $values], array_keys($some), $some)]);
        }
    }

    /** New rows after the last one. */
    public function append(object $c, string $sheetId, array $values): void
    {
        $this->api($c, 'post', config('ra_google_drive.sheets_api') . '/' . rawurlencode($sheetId) . '/values/' . rawurlencode('A1') . ':append', ['values' => $values], 'valueInputOption=RAW&insertDataOption=INSERT_ROWS');
    }

    public function clear(object $c, string $sheetId, string $range): void
    {
        $this->api($c, 'post', config('ra_google_drive.sheets_api') . '/' . rawurlencode($sheetId) . '/values/' . rawurlencode($range) . ':clear', []);
    }

    private function api(object $c, string $method, string $url, array $data = [], string $query = '')
    {
        $req = Http::withToken($this->token($c))->timeout($this->timeout())->acceptJson();
        $r = $method === 'get' ? $req->get($url, $data) : $req->{$method}($url . ($query !== '' ? '?' . $query : ''), $data);
        if ($r->failed()) {
            $why = (string) $r->json('error.message');
            throw new \RuntimeException('Google ' . ($r->status() === 404 ? 'could not find a POS file. It may have been deleted; reconnect to make new sheets.' : 'answered with an error') . ($why !== '' && $r->status() !== 404 ? ': ' . Str::limit($why, 140) : '.'));
        }
        return $r;
    }

    private function token(object $c): string
    {
        $fresh = DB::table('ra_google_drive_connections')->where('id', $c->id)->first() ?? $c;
        if ($fresh->access_token_encrypted && $fresh->access_expires_at && now()->lessThan($fresh->access_expires_at)) return Crypt::decryptString($fresh->access_token_encrypted);
        $r = Http::asForm()->timeout($this->timeout())->post(config('ra_google_drive.token_url'), ['client_id' => self::clientId(),
            'client_secret' => self::clientSecret(), 'refresh_token' => Crypt::decryptString($fresh->refresh_token_encrypted), 'grant_type' => 'refresh_token']);
        if ($r->failed() || !$r->json('access_token')) throw new \RuntimeException('The Google sign-in has expired or was removed. Reconnect Google Drive.');
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['access_token_encrypted' => Crypt::encryptString((string) $r->json('access_token')),
            'access_expires_at' => now()->addSeconds(max(60, (int) $r->json('expires_in', 3600) - 60))]);
        return (string) $r->json('access_token');
    }

    private function timeout(): int
    {
        return (int) config('ra_google_drive.timeout_seconds', 20);
    }

    public function audit(int $shop, ?int $actor, string $action, array $details): void
    {
        if (Schema::hasTable('ra_audit_logs')) {
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
        }
    }
}
