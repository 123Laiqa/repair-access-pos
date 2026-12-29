<?php

namespace App\Http\Controllers;

use App\Services\RaPaymentMethods;
use App\Services\RaServiceQuote;
use App\Services\RaWebsiteSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Read-only website API for a shop's frontend: site profile, slots, service quote and eligible payment methods.
 * Authenticated with a website API token (scope branches:read); the shop always comes from the token.
 */
class RaWebsitePublicApiController extends Controller
{
    private function respond(array $body, int $status = 200)
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private')->header('X-Content-Type-Options', 'nosniff');
    }

    private function client(Request $request): ?object
    {
        $token = $request->bearerToken();
        if (!is_string($token) || !preg_match('/^ra122_[A-Za-z0-9_-]{48}$/D', $token)) return null;
        $c = DB::table('ra_api_clients')->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first();
        if (!$c || $c->scope !== 'branches:read') return null;
        if (!DB::table('ra_shops')->where('id', $c->ra_shop_id)->where('status', 'approved')->exists()) return null;
        return $c;
    }

    private function guard(Request $request): mixed
    {
        $key = 'ra_site_api:'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($key, 120)) return $this->respond(['error' => 'Rate limit exceeded'], 429);
        RateLimiter::hit($key, 60);
        return $this->client($request) ?? $this->respond(['error' => 'Unauthorized'], 401);
    }

    public function site(Request $request, RaWebsiteSettings $site)
    {
        $c = $this->guard($request); if ($c instanceof \Illuminate\Http\JsonResponse) return $c;
        return $this->respond(['data' => $site->publicSite((int) $c->ra_shop_id, $request->query('domain'))]);
    }

    public function slots(Request $request, RaWebsiteSettings $site, int $branchId)
    {
        $c = $this->guard($request); if ($c instanceof \Illuminate\Http\JsonResponse) return $c;
        $date = (string) $request->query('date', now('Europe/London')->format('Y-m-d'));
        if ($c->ra_branch_id !== null && (int) $c->ra_branch_id !== $branchId) return $this->respond(['error' => 'Branch not permitted'], 403);
        return $this->respond(['data' => $site->slots((int) $c->ra_shop_id, $branchId, $date)]);
    }

    public function quote(Request $request, RaServiceQuote $svc)
    {
        $c = $this->guard($request); if ($c instanceof \Illuminate\Http\JsonResponse) return $c;
        $d = $request->validate(['workflow' => 'required|string|max:20', 'method' => 'required|string|max:20', 'postcode' => 'nullable|string|max:12', 'town' => 'nullable|string|max:80',
            'branch_id' => 'nullable|integer', 'latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180']);
        $q = $svc->quote((int) $c->ra_shop_id, $d['workflow'], $d['method'], array_filter($d, fn ($v, $k) => $v !== null && !in_array($k, ['workflow', 'method'], true), ARRAY_FILTER_USE_BOTH));
        return $this->respond(['data' => ['available' => $q['available'], 'fee_pence' => $q['fee_pence'], 'reason' => $q['reason'], 'breakdown' => $q['snapshot']['parts'] ?? []]]);
    }

    /** Postcode check for the website address form: validates and returns area names and coordinates. */
    public function postcode(Request $request, \App\Services\RaPostcodeLookup $lookup, string $postcode)
    {
        $c = $this->guard($request); if ($c instanceof \Illuminate\Http\JsonResponse) return $c;
        return self::postcodeResponse($lookup, $postcode, (int) $c->ra_shop_id, $request->boolean('autocomplete'));
    }

    public static function postcodeResponse(\App\Services\RaPostcodeLookup $lookup, string $postcode, ?int $shopId = null, bool $autocomplete = false)
    {
        if (\App\Services\RaLocalPostcodeLookup::enabledFor($shopId)) {
            $local = app(\App\Services\RaLocalPostcodeLookup::class);
            if ($autocomplete) {
                $suggestions = $local->suggestions($postcode, $shopId);
                return response()->json(['data' => ['postcodes' => $suggestions, 'manual_entry' => true], 'postcodes' => $suggestions, 'manual_entry' => true])
                    ->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
            }
            $a = $local->address($postcode, $shopId); $g = is_array($a['geo']) ? $a['geo'] : [];
            $data = ['postcode' => $a['postcode'], 'town' => $g['town'] ?? null, 'district' => $g['district'] ?? null,
                'county' => $g['county'] ?? null, 'latitude' => $g['latitude'] ?? null, 'longitude' => $g['longitude'] ?? null,
                'addresses' => $a['addresses'], 'manual_entry' => true, 'postcode_verified' => $a['postcode_verified'],
                'approximate' => !empty($g), 'dataset_version' => $a['dataset_version'], 'status' => $a['kind']];
            $body = ['data' => $data, 'addresses' => $a['addresses'], 'manual_entry' => true];
            $status = match ($a['kind']) { 'invalid' => 400, 'unavailable' => 503, default => 200 };
            if ($status !== 200) $body['error'] = $status === 400 ? 'Enter a valid UK postcode.' : 'Postcode check unavailable. Enter the address manually.';
            return response()->json($body, $status)->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
        }
        $r = $lookup->lookup($postcode, $shopId);
        if ($r === false) return response()->json(['error' => 'Postcode check unavailable. Enter the address manually.'], 503)->header('Cache-Control', 'no-store');
        if ($r === null) return response()->json(['error' => 'Postcode not found. Check it and try again.'], 404)->header('Cache-Control', 'no-store');
        return response()->json(['data' => ['postcode' => $r['postcode'], 'town' => $r['town'], 'district' => $r['district'], 'county' => $r['county'], 'latitude' => $r['latitude'], 'longitude' => $r['longitude']]])
            ->header('Cache-Control', 'public, max-age=86400')->header('X-Content-Type-Options', 'nosniff');
    }

    public function paymentMethods(Request $request, RaPaymentMethods $pay)
    {
        $c = $this->guard($request); if ($c instanceof \Illuminate\Http\JsonResponse) return $c;
        $w = (string) $request->query('workflow', 'repair');
        if (!isset(RaPaymentMethods::WORKFLOWS[$w])) return $this->respond(['error' => 'Unknown workflow'], 422);
        return $this->respond(['data' => array_map(fn ($m) => ['method' => $m, 'label' => RaPaymentMethods::METHODS[$m]], $pay->eligible((int) $c->ra_shop_id, $w))]);
    }
}
