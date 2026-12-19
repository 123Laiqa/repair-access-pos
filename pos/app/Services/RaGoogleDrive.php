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
 * folder with four Google Sheets: Prices (repair prices), Products, Stock and Reports. Edits in the sheets come back:
 *   - repair and product prices update the POS after checks; a price that looks wrong is rejected, and a big jump
 *     (or a price set to zero) waits for an owner or manager to approve it in the POS;
 *   - stock counts never change straight from a sheet: each one waits for approval in the POS;
 *   - every change from a sheet is logged (ra_google_drive_changes), and the result is written in the sheet's status column.
 * Scope drive.file only: the POS can open the files it created and nothing else in the shop's Drive.
 */
class RaGoogleDrive
{
    public const AREAS = ['prices' => 'Prices', 'products' => 'Products', 'stock' => 'Stock', 'reports' => 'Reports'];

    /** Sheet headers. The first column is the POS row reference; the last is where the POS writes what happened. */
    public const HEADERS = [
        'prices' => ['POS ref (do not edit)', 'Brand', 'Model', 'Repair', 'Price (£)', 'Ask for quote (yes/no)', 'POS status'],
        'products' => ['POS ref (do not edit)', 'SKU', 'Name', 'Category', 'Price (£)', 'POS status'],
        'stock' => ['POS ref (do not edit)', 'Branch', 'SKU', 'Product', 'Quantity', 'POS status'],
        'reports' => ['Date', 'Sales', 'Sales total (£)', 'Repairs booked'],
    ];

    public static function available(): bool
    {
        return (bool) config('ra_google_drive.enabled') && Schema::hasTable('ra_google_drive_connections');
    }

    /** Google sign-in app keys are on the server (set by Dot or the owner). */
    public static function configured(): bool
    {
        return (string) config('ra_google_drive.client_id') !== '' && (string) config('ra_google_drive.client_secret') !== '';
    }

    public static function connection(int $shop): ?object
    {
        return DB::table('ra_google_drive_connections')->where('ra_shop_id', $shop)->first();
    }

    // ---------- Sign-in ----------

    public function authUrl(string $redirect, string $state): string
    {
        return config('ra_google_drive.auth_url') . '?' . http_build_query(['client_id' => config('ra_google_drive.client_id'), 'redirect_uri' => $redirect,
            'response_type' => 'code', 'scope' => config('ra_google_drive.scope'), 'access_type' => 'offline', 'prompt' => 'consent',
            'include_granted_scopes' => 'false', 'state' => $state]);
    }

    /** Finishes sign-in, saves the connection and creates the folder and sheets in the shop's Drive. */
    public function finish(User $u, string $code, string $redirect, string $folderName): object
    {
        $shop = (int) $u->ra_shop_id;
        $r = Http::asForm()->timeout($this->timeout())->post(config('ra_google_drive.token_url'), ['code' => $code, 'client_id' => config('ra_google_drive.client_id'),
            'client_secret' => config('ra_google_drive.client_secret'), 'redirect_uri' => $redirect, 'grant_type' => 'authorization_code']);
        if ($r->failed() || !$r->json('refresh_token')) throw new \RuntimeException('Google did not accept the sign-in. Try connecting again.');
        if (!str_contains(' ' . (string) $r->json('scope') . ' ', ' ' . config('ra_google_drive.scope') . ' ')) {
            throw new \RuntimeException('Google Drive access was not allowed. Tick the Drive box on Google\'s screen and try again.');
        }
        $row = ['account_email' => null, 'refresh_token_encrypted' => Crypt::encryptString((string) $r->json('refresh_token')),
            'access_token_encrypted' => Crypt::encryptString((string) $r->json('access_token')), 'access_expires_at' => now()->addSeconds(max(60, (int) $r->json('expires_in', 3600) - 60)),
            'folder_name' => $folderName, 'folder_id' => null, 'sheets' => null, 'seen' => null, 'last_error' => null, 'connected_by' => $u->id, 'updated_at' => now()];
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
        $this->createFiles(self::connection($shop));
        $c = self::connection($shop);
        app(RaGoogleDriveSheets::class)->exportAll($c);
        $this->audit($shop, $u->id, 'google_drive.connected', ['account' => $c->account_email, 'folder' => $folderName]);
        return self::connection($shop);
    }

    public function disconnect(User $u): void
    {
        $c = self::connection((int) $u->ra_shop_id);
        if (!$c) return;
        try {
            Http::asForm()->timeout($this->timeout())->post('https://oauth2.googleapis.com/revoke', ['token' => Crypt::decryptString($c->refresh_token_encrypted)]);
        } catch (\Throwable) {
            // The connection is removed here whatever Google answers; the files stay in the shop's own Drive.
        }
        DB::table('ra_google_drive_connections')->where('id', $c->id)->delete();
        $this->audit((int) $u->ra_shop_id, $u->id, 'google_drive.disconnected', ['account' => $c->account_email]);
    }

    // ---------- Drive and Sheets calls ----------

    private function createFiles(object $c): void
    {
        $drive = config('ra_google_drive.drive_api');
        $folder = $this->api($c, 'post', "$drive/files", ['name' => $c->folder_name, 'mimeType' => 'application/vnd.google-apps.folder'], 'fields=id')->json('id');
        if (!$folder) throw new \RuntimeException('Google Drive did not create the folder.');
        $sheets = [];
        foreach (self::AREAS as $area => $label) {
            $id = $this->api($c, 'post', "$drive/files", ['name' => $label, 'mimeType' => 'application/vnd.google-apps.spreadsheet', 'parents' => [$folder]], 'fields=id')->json('id');
            if (!$id) throw new \RuntimeException("Google Drive did not create the $label sheet.");
            $sheets[$area] = $id;
        }
        DB::table('ra_google_drive_connections')->where('id', $c->id)->update(['folder_id' => $folder, 'sheets' => json_encode($sheets), 'updated_at' => now()]);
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
        $r = Http::asForm()->timeout($this->timeout())->post(config('ra_google_drive.token_url'), ['client_id' => config('ra_google_drive.client_id'),
            'client_secret' => config('ra_google_drive.client_secret'), 'refresh_token' => Crypt::decryptString($fresh->refresh_token_encrypted), 'grant_type' => 'refresh_token']);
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
