<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Q-CAP-3: one customer login across the marketplace (behind RA_CUSTOMER_MARKET_ENABLED).
 *
 * The customer signs in once with an emailed code. Inside a seller, the storefront account
 * for that shop is found, or created when they first order there (StorefrontAccountController::
 * verifiedAccount), so every shop still holds only its own customers and orders. Each checkout
 * is submitted to one seller. The cross-shop order list is shown only to the customer.
 */
final class RaMarketAccountController
{
    public const CHALLENGE = 'market.challenge';
    public const CUSTOMER = 'market.customer';

    public function sessionState(Request $request): JsonResponse
    {
        $pending = $request->session()->get(self::CHALLENGE);
        $customer = self::customer($request);
        return $this->reply(['csrf' => $request->session()->token(), 'signed_in' => (bool) $customer,
            'email' => $customer ? self::mask($customer->email) : null, 'awaiting_code' => $pending && $pending['expires'] > now()->timestamp]);
    }

    public function start(Request $request): JsonResponse
    {
        $email = strtolower(trim($request->validate(['email' => 'required|email:rfc|max:200'])['email']));
        $key = 'market-send:'.hash('sha256', $email);
        abort_if(RateLimiter::tooManyAttempts($key, 3), 429);
        RateLimiter::hit($key, 900);
        $code = (string) random_int(10000000, 99999999);
        $challenge = Str::random(40);
        $request->session()->forget(self::CHALLENGE);
        Mail::raw("Your Repair Access sign-in code is {$code}. It expires in 10 minutes.", function ($m) use ($email) {
            $m->to($email)->subject('Your Repair Access sign-in code');
        });
        $request->session()->put(self::CHALLENGE, ['email' => $email, 'id' => $challenge, 'expires' => now()->addMinutes(10)->timestamp,
            'digest' => hash_hmac('sha256', $challenge.$code, (string) config('app.key'))]);
        return $this->reply(['sent' => true]);
    }

    public function verify(Request $request): JsonResponse
    {
        $code = $request->validate(['code' => 'required|digits:8'])['code'];
        $pending = $request->session()->get(self::CHALLENGE);
        abort_unless($pending && $pending['expires'] > now()->timestamp, 422);
        $attempts = 'market-code:'.$pending['id'];
        abort_if(RateLimiter::increment($attempts, 600) > 5, 429);
        abort_unless(hash_equals($pending['digest'], hash_hmac('sha256', $pending['id'].$code, (string) config('app.key'))), 422);
        abort_unless(Cache::add($attempts.':used', true, 600), 422);
        DB::table('ra_market_customers')->insertOrIgnore(['email' => $pending['email'], 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $customer = DB::table('ra_market_customers')->where('email', $pending['email'])->first();
        DB::table('ra_market_customers')->where('id', $customer->id)->update(['last_signed_in_at' => now(), 'updated_at' => now()]);
        $request->session()->forget(self::CHALLENGE);
        $request->session()->regenerate(true);
        $request->session()->put(self::CUSTOMER, $customer->id);
        return $this->reply(['signed_in' => true]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->session()->forget([self::CHALLENGE, self::CUSTOMER, 'retail.account', 'retail.challenge']);
        $request->session()->regenerate(true);
        return $this->reply(['signed_in' => false]);
    }

    /** The customer's own orders and requests across every published shop, newest first. */
    public function orders(Request $request): JsonResponse
    {
        $customer = self::customer($request);
        abort_unless($customer, 401);
        $rows = DB::table('ra_storefront_account_claims as cl')
            ->join('ra_storefront_accounts as a', 'a.id', '=', 'cl.storefront_account_id')
            ->join('ra_storefront_requests as r', function ($j) { $j->on('r.reference', '=', 'cl.reference')->on('r.ra_shop_id', '=', 'cl.ra_shop_id'); })
            ->join('ra_app_sellers as s', 's.ra_shop_id', '=', 'cl.ra_shop_id')
            ->where('a.email', $customer->email)->whereColumn('r.customer_email', 'a.email')->where('s.status', 'published')
            ->orderByDesc('r.created_at')->limit(50)
            ->get(['r.reference', 'r.kind', 'r.status', 'r.total_pence', 'r.created_at', 's.slug as seller', 's.display_name as seller_name']);
        return $this->reply(['orders' => $rows]);
    }

    /** The signed-in marketplace customer, or null. */
    public static function customer(Request $request): ?object
    {
        $id = $request->hasSession() ? $request->session()->get(self::CUSTOMER) : null;
        return $id ? DB::table('ra_market_customers')->where('id', $id)->first() : null;
    }

    private static function mask(string $email): string
    {
        [$user, $domain] = explode('@', $email, 2) + [1 => ''];
        return mb_substr($user, 0, 1).str_repeat('•', max(1, min(6, mb_strlen($user) - 1))).'@'.$domain;
    }

    private function reply(array $body): JsonResponse
    {
        return response()->json($body)->header('Cache-Control', 'private, no-store');
    }
}
