<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * 0733 / 0753: automatic pickup of stock CSVs from one Drive folder into Stock drafts.
 *
 * Runs on the POS scheduler with a Google service account that has the read-only Drive scope and sees
 * only the folder shared with it. Each CSV revision is saved once as a draft (never applied); rejected
 * or duplicate files stay where they are and are listed with reasons. Nothing in Drive is moved,
 * renamed or deleted, and nothing here can change stock.
 */
class RaDriveStockInbox
{
    private const SCOPE = 'https://www.googleapis.com/auth/drive.readonly';
    private const API = 'https://www.googleapis.com/drive/v3';

    public static function folder(): string
    {
        return (string) config('ra_stock_drafts.drive_folder_id');
    }

    public static function settings(): ?object
    {
        return DB::table('ra_stock_draft_drive')->orderBy('id')->first();
    }

    public static function connected(): bool
    {
        return (bool) self::settings()?->credentials_encrypted;
    }

    /** Ready to run on the scheduler. */
    public static function active(): bool
    {
        return RaStockDrafts::enabled() && config('ra_stock_drafts.drive_pickup_enabled') && self::folder() !== '' && self::connected();
    }

    /** Validates and stores a service-account key (encrypted). Returns the account email to share the folder with. */
    public function saveKey(string $json, int $actor): string
    {
        $k = json_decode($json, true);
        if (!is_array($k) || ($k['type'] ?? '') !== 'service_account' || !filter_var($k['client_email'] ?? '', FILTER_VALIDATE_EMAIL)
            || !str_starts_with((string) ($k['token_uri'] ?? ''), 'https://oauth2.googleapis.com/') || !@openssl_pkey_get_private((string) ($k['private_key'] ?? ''))) {
            throw new \InvalidArgumentException('That is not a Google service account key (JSON). Paste the whole downloaded key file.');
        }
        $keep = ['type' => 'service_account', 'client_email' => $k['client_email'], 'private_key' => $k['private_key'], 'token_uri' => $k['token_uri']];
        $row = ['credentials_encrypted' => Crypt::encryptString(json_encode($keep)), 'client_email' => $k['client_email'], 'updated_by' => $actor, 'updated_at' => now()];
        $id = self::settings()?->id;
        $id ? DB::table('ra_stock_draft_drive')->where('id', $id)->update($row) : DB::table('ra_stock_draft_drive')->insert($row + ['created_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'catalogue.stock_drive_key_saved',
            'details' => json_encode(['client_email' => $k['client_email']]), 'created_at' => now(), 'updated_at' => now()]);
        return $k['client_email'];
    }

    public function removeKey(int $actor): void
    {
        DB::table('ra_stock_draft_drive')->update(['credentials_encrypted' => null, 'updated_by' => $actor, 'updated_at' => now()]);
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => null, 'action' => 'catalogue.stock_drive_key_removed',
            'details' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function token(): string
    {
        $k = json_decode(Crypt::decryptString((string) self::settings()->credentials_encrypted), true);
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        $now = time();
        $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode(['iss' => $k['client_email'], 'scope' => self::SCOPE,
            'aud' => $k['token_uri'], 'iat' => $now, 'exp' => $now + 600]));
        if (!openssl_sign($unsigned, $sig, $k['private_key'], OPENSSL_ALGO_SHA256)) throw new \RuntimeException('The Drive key could not sign a request.');
        $r = Http::asForm()->timeout(20)->post($k['token_uri'], ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned.'.'.$b64($sig)]);
        if (!$r->successful() || !$r->json('access_token')) throw new \RuntimeException('Google refused the Drive key ('.$r->status().'). Check the key and that the Drive API is enabled.');
        return (string) $r->json('access_token');
    }

    private function meta(string $token, string $id): array
    {
        $r = Http::withToken($token)->timeout(20)->get(self::API.'/files/'.rawurlencode($id), ['fields' => 'id,name,mimeType,parents,md5Checksum,size,trashed,modifiedTime', 'supportsAllDrives' => 'true']);
        if (!$r->successful()) throw new \RuntimeException('Drive could not read '.$id.' ('.$r->status().').');
        return $r->json();
    }

    /** One pickup pass. Returns counts. */
    public function run(bool $dryRun = false): array
    {
        $folder = self::folder();
        $counts = ['saved' => 0, 'duplicate' => 0, 'rejected' => 0, 'skipped' => 0, 'error' => 0, 'seen' => 0];
        try {
            $token = $this->token();
            $f = $this->meta($token, $folder);
            if (($f['mimeType'] ?? '') !== 'application/vnd.google-apps.folder' || !empty($f['trashed'])) throw new \RuntimeException('The configured Drive id is not a folder this key can read.');
            $files = []; $page = null;
            do {
                $r = Http::withToken($token)->timeout(30)->get(self::API.'/files', ['q' => "'".str_replace("'", "\\'", $folder)."' in parents and trashed = false",
                    'fields' => 'nextPageToken,files(id,name,mimeType,parents,md5Checksum,size,modifiedTime)', 'pageSize' => 100, 'pageToken' => $page,
                    'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true', 'orderBy' => 'modifiedTime']);
                if (!$r->successful()) throw new \RuntimeException('Drive could not list the folder ('.$r->status().').');
                $files = array_merge($files, $r->json('files') ?? []);
                $page = $r->json('nextPageToken');
            } while ($page && count($files) < 1000);
            foreach ($files as $file) {
                $counts['seen']++;
                $out = $this->one($token, $folder, $file, $dryRun);
                $counts[$out]++;
            }
            $result = "Checked {$counts['seen']} files: {$counts['saved']} saved as drafts, {$counts['duplicate']} duplicates, {$counts['rejected']} rejected, {$counts['skipped']} not CSV, {$counts['error']} errors.";
        } catch (\Throwable $e) {
            $counts['error']++;
            $result = 'Drive check failed: '.mb_substr($e->getMessage(), 0, 250);
        }
        if (!$dryRun) DB::table('ra_stock_draft_drive')->update(['last_checked_at' => now(), 'last_result' => mb_substr($result, 0, 300)]);
        return $counts + ['result' => $result];
    }

    private function one(string $token, string $folder, array $file, bool $dryRun): string
    {
        $name = mb_substr((string) ($file['name'] ?? ''), 0, 255);
        $isCsv = str_ends_with(mb_strtolower($name), '.csv') && in_array($file['mimeType'] ?? '', ['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/octet-stream'], true);
        $rev = (string) ($file['md5Checksum'] ?? ('mod:'.($file['modifiedTime'] ?? '')));
        if (DB::table('ra_stock_draft_intake')->where('file_id', $file['id'])->where('revision', $rev)->exists()) return 'skipped';
        $log = function (string $status, ?string $message, array $issues = [], ?int $draft = null) use ($folder, $file, $name, $rev, $dryRun) {
            if (!$dryRun) DB::table('ra_stock_draft_intake')->insertOrIgnore(['folder_id' => $folder, 'file_id' => $file['id'], 'revision' => $rev, 'file_name' => $name,
                'status' => $status, 'draft_id' => $draft, 'message' => $message ? mb_substr($message, 0, 500) : null, 'issues' => $issues ? json_encode(array_slice($issues, 0, 200)) : null,
                'file_modified_at' => isset($file['modifiedTime']) ? \Carbon\Carbon::parse($file['modifiedTime']) : null, 'created_at' => now()]);
            return $status;
        };
        if (!$isCsv) { $log('skipped', 'Not a CSV file. Only .csv files are read.'); return 'skipped'; }
        try {
            // Provenance from Drive itself, not from the listing request: parent, revision and size.
            $m = $this->meta($token, $file['id']);
            if (!in_array($folder, $m['parents'] ?? [], true) || !empty($m['trashed'])) { $log('rejected', 'Drive reports this file is not directly in the approved folder.'); return 'rejected'; }
            if ((int) ($m['size'] ?? 0) > (int) config('ra_stock_drafts.drive_max_bytes')) { $log('rejected', 'The file is larger than 2 MB.'); return 'rejected'; }
            $r = Http::withToken($token)->timeout(30)->get(self::API.'/files/'.rawurlencode($file['id']), ['alt' => 'media', 'supportsAllDrives' => 'true']);
            if (!$r->successful()) throw new \RuntimeException('Drive could not download the file ('.$r->status().').');
            $body = $r->body();
            if (isset($m['md5Checksum']) && !hash_equals($m['md5Checksum'], md5($body))) return 'error'; // changed while reading: next pass
            if ($dryRun) return 'saved';
            $id = app(RaStockDrafts::class)->create(RaStockDrafts::csvTable($body), ['source' => 'drive', 'source_name' => $name, 'source_ref' => $file['id']], null);
            $log('saved', 'Saved as draft '.$id.'. No stock has changed.', [], $id);
            return 'saved';
        } catch (RaStockDraftRejected $e) {
            return $e->existingDraftId ? $log('duplicate', $e->getMessage(), [], $e->existingDraftId) : $log('rejected', $e->getMessage(), $e->issues);
        } catch (\Throwable $e) {
            // Not logged per file, so the next pass tries again.
            report($e);
            return 'error';
        }
    }
}
