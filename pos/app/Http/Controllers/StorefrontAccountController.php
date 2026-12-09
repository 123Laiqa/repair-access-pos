<?php

namespace App\Http\Controllers;

use App\Services\StorefrontRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class StorefrontAccountController
{
    // The shop comes from the website's domain (or the customer app's configured shop). The client never selects a tenant.
    private const CHALLENGE = 'retail.challenge';
    private const ACCOUNT = 'retail.account';

    public function sessionState(Request $request): JsonResponse
    {
        $pending = $request->session()->get(self::CHALLENGE);
        return $this->reply([
            'csrf' => $request->session()->token(),
            'signed_in' => $this->customerAccount($request) !== null || ($request->attributes->get('market_seller') && RaMarketAccountController::customer($request) !== null),
            'awaiting_code' => $pending && $pending['expires'] > now()->timestamp,
        ]);
    }

    public function start(Request $request): JsonResponse
    {
        $email = strtolower(trim($request->validate(['email' => 'required|email:rfc|max:200'])['email']));
        $key = 'retail-send:'.StorefrontRequests::shop().':'.hash('sha256', $email);
        abort_if(RateLimiter::tooManyAttempts($key, 3), 429);
        RateLimiter::hit($key, 900);
        $code = (string)random_int(10000000, 99999999);
        $challenge = Str::random(40);
        $request->session()->forget(self::CHALLENGE);
        Mail::raw("Your sign-in code is {$code}. It expires in 10 minutes.", function ($message) use ($email) {
            $message->to($email)->subject('Your shop account sign-in code');
        });
        $request->session()->put(self::CHALLENGE, [
            'email' => $email, 'id' => $challenge, 'expires' => now()->addMinutes(10)->timestamp,
            'digest' => hash_hmac('sha256', $challenge.$code, config('app.key')),
        ]);
        return $this->reply(['sent' => true]);
    }

    public function verify(Request $request): JsonResponse
    {
        $code = $request->validate(['code' => 'required|digits:8'])['code'];
        $pending = $request->session()->get(self::CHALLENGE);
        abort_unless($pending && $pending['expires'] > now()->timestamp, 422);
        $attempts = 'retail-code:'.$pending['id'];
        abort_if(RateLimiter::increment($attempts, 600) > 5, 429);
        abort_unless(hash_equals($pending['digest'], hash_hmac('sha256', $pending['id'].$code, config('app.key'))), 422);
        abort_unless(Cache::add($attempts.':used', true, 600), 422);
        $identity = ['ra_shop_id' => StorefrontRequests::shop(), 'email' => $pending['email']];
        DB::table('ra_storefront_accounts')->insertOrIgnore($identity + ['verified_at' => now()]);
        $account = DB::table('ra_storefront_accounts')->where($identity)->firstOrFail();
        $request->session()->forget(self::CHALLENGE);
        $request->session()->regenerate(true);
        $request->session()->put(self::ACCOUNT, $account->id);
        return $this->reply(['signed_in' => true]);
    }

    public function claim(Request $request): JsonResponse
    {
        $account = $this->verifiedAccount($request);
        $ref = strtoupper(trim($request->validate(['reference' => 'required|string|max:32'])['reference']));
        $this->linkReference($account, $ref);
        return $this->reply(['linked' => true]);
    }

    public function linkReference(object $account, string $ref): void
    {
        DB::transaction(function () use ($account, $ref) {
            $record = StorefrontRequests::table()->where('ra_shop_id', StorefrontRequests::shop())
                ->where('customer_email', $account->email)->where('reference', $ref)->lockForUpdate()->first(['reference']);
            abort_unless($record, 404);
            $identity = ['ra_shop_id' => StorefrontRequests::shop(), 'reference' => $record->reference];
            $claims = DB::table('ra_storefront_account_claims');
            $claims->insertOrIgnore($identity + ['storefront_account_id' => $account->id]);
            abort_unless($claims->where($identity)->where('storefront_account_id', $account->id)->exists(), 404);
        }, 3);
    }

    public function history(Request $request): JsonResponse
    {
        $account = $this->verifiedAccount($request);
        $records = $this->linkedReceipts($account)->orderByDesc('created_at')->orderByDesc('id')
            ->simplePaginate(25, ['reference', 'kind', 'status', 'total_pence', 'created_at']);
        $this->refreshRepairStatuses($account, $records->getCollection());
        return $this->reply([
            'requests' => $records->items(),
            'has_more' => $records->hasMorePages(),
            'display_name' => $account->display_name ?? null,
        ]);
    }

    public function status(Request $request, string $reference): JsonResponse
    {
        $account = $this->verifiedAccount($request);
        $receipt = $this->linkedReceipts($account)->where('reference', strtoupper($reference))
            ->first(['reference', 'kind', 'status', 'total_pence', 'created_at']);
        abort_unless($receipt, 404);
        $this->refreshRepairStatuses($account, collect([$receipt]));
        return $this->reply(['request' => $receipt]);
    }

    private function linkedReceipts(object $account): \Illuminate\Database\Query\Builder
    {
        return StorefrontRequests::table()->where('ra_shop_id', StorefrontRequests::shop())
            ->where('customer_email', $account->email)
            ->whereIn('reference', DB::table('ra_storefront_account_claims')->select('reference')
                ->where('ra_shop_id', StorefrontRequests::shop())->where('storefront_account_id', $account->id));
    }

    private function refreshRepairStatuses(object $account, \Illuminate\Support\Collection $receipts): void
    {
        // POS decisions live on the public repair request; the original storefront receipt retains its intake status.
        $repairs = $receipts->where('kind', 'repair');
        if ($repairs->isNotEmpty()) {
            $statuses = DB::table('ra_public_repair_requests as repair')
                ->join('ra_storefront_requests as receipt', function ($join) {
                    $join->on('receipt.reference', '=', 'repair.reference')
                        ->on('receipt.ra_shop_id', '=', 'repair.ra_shop_id')
                        ->on('receipt.ra_branch_id', '=', 'repair.ra_branch_id');
                })
                ->where('receipt.ra_shop_id', StorefrontRequests::shop())
                ->where('receipt.customer_email', $account->email)
                ->whereIn('receipt.reference', $repairs->pluck('reference'))
                ->pluck('repair.status', 'receipt.reference');
            foreach ($repairs as $repair) {
                $repair->status = $statuses[$repair->reference] ?? $repair->status;
            }
        }
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $account = $this->verifiedAccount($request);
        $data = $request->validate([
            'display_name' => ['present', 'nullable', 'string', 'max:80', 'not_regex:/[\p{Cc}\p{Cf}]/u'],
        ]);
        $name = trim($data['display_name'] ?? '');
        DB::table('ra_storefront_accounts')->where('id', $account->id)
            ->where('ra_shop_id', StorefrontRequests::shop())
            ->update(['display_name' => $name === '' ? null : $name]);
        return $this->reply(['saved' => true]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->session()->forget([self::CHALLENGE, self::ACCOUNT]);
        $request->session()->regenerate(true);
        return $this->reply(['signed_in' => false]);
    }

    public function verifiedAccount(Request $request): object
    {
        $account = $this->customerAccount($request, true);
        abort_unless($account, 401);
        return $account;
    }

    /**
     * The shop's own customer account. Inside the marketplace (Q-CAP-3) a customer signed in once for the
     * marketplace is matched to this shop's account by verified email; the shop's record is only created when
     * $create is set, which is when they act at this shop (ordering, claiming), never by browsing or reading.
     */
    private function customerAccount(Request $request, bool $create = false): ?object
    {
        $own = DB::table('ra_storefront_accounts')->where('ra_shop_id', StorefrontRequests::shop())
            ->where('id', $request->session()->get(self::ACCOUNT))->first();
        if ($own || !$request->attributes->get('market_seller')) return $own;
        $market = RaMarketAccountController::customer($request);
        if (!$market) return null;
        $identity = ['ra_shop_id' => StorefrontRequests::shop(), 'email' => $market->email];
        if ($create) DB::table('ra_storefront_accounts')->insertOrIgnore($identity + ['verified_at' => now()]);
        return DB::table('ra_storefront_accounts')->where($identity)->first();
    }

    private function reply(array $body): JsonResponse
    {
        return response()->json($body)->header('Cache-Control', 'private, no-store');
    }
}
