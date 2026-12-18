<?php

namespace App\Services\Connections;

use Illuminate\Support\Facades\{Crypt, DB, Http, Schema};
use Illuminate\Validation\ValidationException;

/** Parcel2Go courier quotes with the shop's own API client. Read only: nothing is booked or paid for. */
final class RaParcel2Go
{
    public static function available(): bool
    {
        return (bool) config('ra_parcel2go.enabled') && Schema::hasTable('ra_parcel2go_settings');
    }

    public static function settings(int $shop): ?object
    {
        return DB::table('ra_parcel2go_settings')->where('ra_shop_id', $shop)->first();
    }

    private static function base(object $s): string
    {
        return rtrim((string) ($s->sandbox ? config('ra_parcel2go.sandbox_api') : config('ra_parcel2go.api')), '/');
    }

    public static function token(object $s): string
    {
        try {
            $r = Http::asForm()->acceptJson()->timeout((int) config('ra_parcel2go.timeout_seconds', 20))->post(self::base($s).'/auth/connect/token', [
                'grant_type' => 'client_credentials', 'scope' => config('ra_parcel2go.scope'),
                'client_id' => $s->client_id, 'client_secret' => Crypt::decryptString($s->secret_encrypted)]);
        } catch (\Throwable) { throw ValidationException::withMessages(['parcel2go' => 'Couldn\'t reach Parcel2Go. Try again in a minute.']); }
        if (!$r->successful() || !$r->json('access_token')) throw ValidationException::withMessages(['parcel2go' => 'Parcel2Go did not accept the client ID and secret.']);
        return (string) $r->json('access_token');
    }

    public static function save(int $shop, int $actor, string $clientId, ?string $secret, bool $sandbox): void
    {
        $old = self::settings($shop);
        $clientId = trim($clientId); $secret = trim((string) $secret);
        if (!preg_match('/^[A-Za-z0-9_.:-]{3,120}$/', $clientId)) throw ValidationException::withMessages(['client_id' => 'Paste the client ID from Parcel2Go (My account, API).']);
        if ($secret === '' && !$old) throw ValidationException::withMessages(['secret' => 'Paste the client secret as well.']);
        $row = ['client_id' => $clientId, 'sandbox' => $sandbox, 'updated_by' => $actor, 'updated_at' => now(),
            'secret_encrypted' => $secret !== '' ? Crypt::encryptString($secret) : $old->secret_encrypted];
        self::token((object) $row);
        DB::table('ra_parcel2go_settings')->updateOrInsert(['ra_shop_id' => $shop], $row + ['checked_at' => now()] + ($old ? [] : ['created_at' => now()]));
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => 'parcel2go.saved', 'details' => json_encode(['sandbox' => $sandbox]),
            'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return list<array{courier:string, service:string, price_pence:int, price_ex_vat_pence:int, delivery:?string}> cheapest first */
    public static function quotes(object $s, string $from, string $to, int $grams, array $cm, int $valuePence): array
    {
        $r = Http::baseUrl(self::base($s))->acceptJson()->asJson()->timeout((int) config('ra_parcel2go.timeout_seconds', 20))->withToken(self::token($s))
            ->post('/api/quotes', ['CollectionAddress' => ['Country' => 'GBR', 'Postcode' => $from], 'DeliveryAddress' => ['Country' => 'GBR', 'Postcode' => $to],
                'Parcels' => [['Value' => round($valuePence / 100, 2), 'Weight' => round($grams / 1000, 3), 'Length' => $cm[0], 'Width' => $cm[1], 'Height' => $cm[2]]]]);
        if (!$r->successful()) throw ValidationException::withMessages(['parcel2go' => 'Parcel2Go couldn\'t quote for that parcel ('.$r->status().').']);
        $out = array_map(fn ($q) => ['courier' => (string) ($q['Service']['CourierName'] ?? ''), 'service' => (string) ($q['Service']['Name'] ?? ''),
            'price_pence' => (int) round(((float) ($q['TotalPrice'] ?? 0)) * 100), 'price_ex_vat_pence' => (int) round(((float) ($q['TotalPriceExVat'] ?? 0)) * 100),
            'delivery' => isset($q['EstimatedDeliveryDate']) ? substr((string) $q['EstimatedDeliveryDate'], 0, 10) : null], (array) $r->json('Quotes'));
        usort($out, fn ($a, $b) => $a['price_pence'] <=> $b['price_pence']);
        return array_slice($out, 0, 25);
    }
}
