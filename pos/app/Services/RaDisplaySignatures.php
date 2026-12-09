<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Customer display pairing and quote signatures. A display holds a long
 * device token (only its hash is kept). A signature request binds one
 * repair, one quote version and a hash of the exact terms shown; signing
 * re-checks all of them, so a changed, decided, cancelled or expired
 * request can never be signed. Capturing a signature records evidence; the
 * quote decision itself stays in the existing approval workflow.
 */
final class RaDisplaySignatures
{
    public const REQUEST_MINUTES = 10;
    public const PAIRING_MINUTES = 10;
    private const MAX_PNG_BYTES = 200000;

    public function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_signature_requests')
            && RaShopFeatures::allows($shop, 'retail-repairs') && RaShopFeatures::allows($shop, 'customer-display-signatures');
    }

    public function requireOn(int $shop): void
    {
        if (!$this->enabled($shop)) throw new HttpException(403, 'Customer display signatures are switched off for this shop.');
    }

    /** Staff start pairing: returns a short code to type on the display. */
    public function startPairing(int $shop, int $branch, int $actor, string $name): array
    {
        $this->requireOn($shop);
        $code = str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        $id = DB::table('ra_customer_displays')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'name' => $name,
            'pairing_code_hash' => hash('sha256', 'pair:'.$code), 'pairing_expires_at' => now()->addMinutes(self::PAIRING_MINUTES),
            'created_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
        return ['display_id' => $id, 'pairing_code' => $code, 'expires_at' => now()->addMinutes(self::PAIRING_MINUTES)->toIso8601String()];
    }

    /** The display sends the code once and receives its device token. */
    public function completePairing(string $code): array
    {
        return DB::transaction(function () use ($code) {
            $d = DB::table('ra_customer_displays')->where('pairing_code_hash', hash('sha256', 'pair:'.preg_replace('/\D/', '', $code)))
                ->whereNull('device_token_hash')->whereNull('revoked_at')->lockForUpdate()->first();
            if (!$d || now()->gte($d->pairing_expires_at)) throw new HttpException(404, 'Pairing code not recognised or expired.');
            $token = Str::random(64);
            DB::table('ra_customer_displays')->where('id', $d->id)->update(['device_token_hash' => hash('sha256', $token), 'pairing_code_hash' => null,
                'pairing_expires_at' => null, 'paired_at' => now(), 'updated_at' => now()]);
            return ['display_id' => (int) $d->id, 'name' => $d->name, 'device_token' => $token];
        }, 3);
    }

    public function display(?string $token): object
    {
        $d = $token ? DB::table('ra_customer_displays')->where('device_token_hash', hash('sha256', $token))->whereNull('revoked_at')->first() : null;
        if (!$d || !$this->enabled((int) $d->ra_shop_id)) throw new HttpException(401, 'This display is not paired.');
        DB::table('ra_customer_displays')->where('id', $d->id)->update(['last_seen_at' => now()]);
        return $d;
    }

    public function revoke(int $shop, array $branches, int $displayId): void
    {
        $n = DB::table('ra_customer_displays')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('id', $displayId)
            ->whereNull('revoked_at')->update(['revoked_at' => now(), 'device_token_hash' => null, 'updated_at' => now()]);
        if ($n !== 1) throw new HttpException(404, 'Display not found.');
        DB::table('ra_signature_requests')->where('ra_customer_display_id', $displayId)->where('status', 'pending')
            ->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    private function terms(object $repair, object $quote): array
    {
        return ['repair_id' => (int) $repair->id, 'reference' => 'RA-R'.$repair->id, 'device' => trim($repair->device_brand.' '.$repair->device_model),
            'quote_version' => (int) $quote->version, 'amount_pence' => (int) $quote->amount_pence, 'description' => (string) $quote->description,
            'statement' => 'I approve this repair quote and the shop\'s repair terms.'];
    }

    public static function termsHash(array $terms): string
    {
        return hash('sha256', json_encode($terms, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Staff send a quote version to a display. Any earlier pending request on that display is cancelled. */
    public function request(int $shop, array $branches, int $actor, int $displayId, int $repairId, int $quoteVersionId): array
    {
        $this->requireOn($shop);
        return DB::transaction(function () use ($shop, $branches, $actor, $displayId, $repairId, $quoteVersionId) {
            $display = DB::table('ra_customer_displays')->where('ra_shop_id', $shop)->where('id', $displayId)->whereNull('revoked_at')
                ->whereNotNull('device_token_hash')->lockForUpdate()->first();
            if (!$display || !in_array((int) $display->ra_branch_id, $branches, true)) throw new HttpException(404, 'Paired display not found at your branches.');
            $repair = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $repairId)->first();
            if (!$repair || (int) $repair->ra_branch_id !== (int) $display->ra_branch_id) throw new HttpException(422, 'The repair must belong to the display\'s branch.');
            if (in_array($repair->status, ['collected', 'cancelled'], true)) throw new HttpException(409, 'This repair is closed.');
            $quote = DB::table('ra_repair_quote_versions')->where('ra_shop_id', $shop)->where('ra_repair_id', $repairId)->where('id', $quoteVersionId)->first();
            if (!$quote) throw new HttpException(404, 'Quote version not found for this repair.');
            if ($quote->status !== 'awaiting_decision') throw new HttpException(409, 'Only a quote awaiting the customer\'s decision can be signed.');
            $latest = (int) DB::table('ra_repair_quote_versions')->where('ra_repair_id', $repairId)->max('version');
            if ((int) $quote->version !== $latest) throw new HttpException(409, 'A newer quote version exists. Send the latest version.');
            DB::table('ra_signature_requests')->where('ra_customer_display_id', $displayId)->where('status', 'pending')
                ->update(['status' => 'cancelled', 'cancelled_by' => $actor, 'updated_at' => now()]);
            $terms = $this->terms($repair, $quote);
            $id = DB::table('ra_signature_requests')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $display->ra_branch_id,
                'ra_customer_display_id' => $displayId, 'ra_repair_id' => $repairId, 'ra_repair_quote_version_id' => $quoteVersionId,
                'quote_version' => (int) $quote->version, 'amount_pence' => (int) $quote->amount_pence, 'terms_sha256' => self::termsHash($terms),
                'status' => 'pending', 'expires_at' => now()->addMinutes(self::REQUEST_MINUTES), 'requested_by' => $actor,
                'created_at' => now(), 'updated_at' => now()]);
            return ['request_id' => $id, 'status' => 'pending', 'terms' => $terms, 'expires_at' => now()->addMinutes(self::REQUEST_MINUTES)->toIso8601String()];
        }, 3);
    }

    public function cancel(int $shop, array $branches, int $actor, int $requestId): void
    {
        $n = DB::table('ra_signature_requests')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('id', $requestId)
            ->where('status', 'pending')->update(['status' => 'cancelled', 'cancelled_by' => $actor, 'updated_at' => now()]);
        if ($n !== 1) throw new HttpException(409, 'Only a pending request can be cancelled.');
    }

    /** What the display should show now, if anything. */
    public function current(object $display): ?array
    {
        $req = DB::table('ra_signature_requests')->where('ra_customer_display_id', $display->id)->where('status', 'pending')
            ->where('expires_at', '>', now())->orderByDesc('id')->first();
        if (!$req) return null;
        $repair = DB::table('ra_repairs')->find($req->ra_repair_id);
        $quote = DB::table('ra_repair_quote_versions')->find($req->ra_repair_quote_version_id);
        $terms = $this->terms($repair, $quote);
        if (!hash_equals($req->terms_sha256, self::termsHash($terms))) return null; // changed since sent: do not show
        return ['request_id' => (int) $req->id, 'terms' => $terms, 'terms_sha256' => $req->terms_sha256, 'expires_at' => (string) $req->expires_at];
    }

    public function sign(object $display, int $requestId, array $in): array
    {
        $png = (string) $in['signature'];
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $png, $m)) throw ValidationException::withMessages(['signature' => 'Send the signature as a PNG image.']);
        $bin = base64_decode($m[1], true);
        if ($bin === false || strlen($bin) < 100 || strlen($bin) > self::MAX_PNG_BYTES || !str_starts_with($bin, "\x89PNG\r\n\x1a\n")) {
            throw ValidationException::withMessages(['signature' => 'The signature image is empty, too large or not a PNG.']);
        }
        return DB::transaction(function () use ($display, $requestId, $in, $png, $bin) {
            $req = DB::table('ra_signature_requests')->where('id', $requestId)->where('ra_customer_display_id', $display->id)->lockForUpdate()->first();
            if (!$req) throw new HttpException(404, 'Signature request not found on this display.');
            if ($req->status === 'signed') {
                if (hash_equals((string) $req->signature_sha256, hash('sha256', $bin))) return ['request_id' => (int) $req->id, 'status' => 'signed', 'replayed' => true];
                throw new HttpException(409, 'This request has already been signed.');
            }
            if ($req->status === 'cancelled') throw new HttpException(410, 'This request was cancelled by the shop.');
            if ($req->status === 'expired' || now()->gte($req->expires_at)) {
                DB::table('ra_signature_requests')->where('id', $req->id)->update(['status' => 'expired', 'updated_at' => now()]);
                throw new HttpException(410, 'This request has expired. Ask the shop to send it again.');
            }
            if ((int) $in['quote_version'] !== (int) $req->quote_version || !hash_equals($req->terms_sha256, (string) $in['terms_sha256'])) {
                throw new HttpException(409, 'The quote shown is not the version requested. Refresh the display.');
            }
            $repair = DB::table('ra_repairs')->where('id', $req->ra_repair_id)->lockForUpdate()->first();
            $quote = DB::table('ra_repair_quote_versions')->where('id', $req->ra_repair_quote_version_id)->lockForUpdate()->first();
            if (!$quote || $quote->status !== 'awaiting_decision' || !hash_equals($req->terms_sha256, self::termsHash($this->terms($repair, $quote)))) {
                DB::table('ra_signature_requests')->where('id', $req->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
                throw new HttpException(409, 'The quote changed after it was sent. Ask the shop to send it again.');
            }
            DB::table('ra_signature_requests')->where('id', $req->id)->update(['status' => 'signed', 'signature_png' => $png,
                'signature_sha256' => hash('sha256', $bin), 'signed_name' => mb_substr(trim((string) ($in['signed_name'] ?? '')), 0, 160) ?: null,
                'signed_at' => now(), 'updated_at' => now()]);
            DB::table('ra_repair_events')->insert(['ra_repair_id' => $req->ra_repair_id, 'user_id' => null, 'old_status' => $repair->status, 'new_status' => $repair->status,
                'note' => 'Customer signed quote version '.$req->quote_version.' on display "'.$display->name.'".', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $req->ra_shop_id, 'action' => 'repair.quote_signed_on_display',
                'details' => json_encode(['request_id' => (int) $req->id, 'repair_id' => (int) $req->ra_repair_id, 'quote_version' => (int) $req->quote_version,
                    'display_id' => (int) $display->id]), 'created_at' => now(), 'updated_at' => now()]);
            return ['request_id' => (int) $req->id, 'status' => 'signed', 'replayed' => false];
        }, 3);
    }

    public function show(int $shop, array $branches, int $requestId): array
    {
        $r = DB::table('ra_signature_requests')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('id', $requestId)->first();
        if (!$r) throw new HttpException(404, 'Signature request not found.');
        $status = $r->status === 'pending' && now()->gte($r->expires_at) ? 'expired' : $r->status;
        return ['request_id' => (int) $r->id, 'repair_id' => (int) $r->ra_repair_id, 'quote_version' => (int) $r->quote_version,
            'amount_pence' => (int) $r->amount_pence, 'status' => $status, 'signed_name' => $r->signed_name, 'signed_at' => $r->signed_at,
            'signature_png' => $r->signature_png, 'expires_at' => (string) $r->expires_at];
    }
}
