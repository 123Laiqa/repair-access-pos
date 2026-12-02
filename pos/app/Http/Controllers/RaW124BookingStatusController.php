<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

class RaW124BookingStatusController extends Controller
{
    private function json(array $body, int $status = 200)
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private')->header('X-Content-Type-Options', 'nosniff');
    }

    public function show(Request $request, string $reference)
    {
        $ipKey = 'ra_w124_ip:'.hash('sha256', (string) $request->ip());
        if (RateLimiter::tooManyAttempts($ipKey, 120)) return $this->json(['error'=>'Rate limit exceeded'], 429);
        RateLimiter::hit($ipKey, 60);
        if (!Schema::hasTable('ra_api_clients') || !Schema::hasTable('ra_public_repair_requests')) return $this->json(['error'=>'API unavailable'], 503);
        $token = $request->bearerToken();
        if (!is_string($token) || !preg_match('/^ra122_[A-Za-z0-9_-]{48}$/D', $token)) return $this->json(['error'=>'Unauthorized'], 401);
        $client = DB::table('ra_api_clients')->where('token_hash', hash('sha256', $token))->whereNull('revoked_at')->first();
        if (!$client || $client->scope !== 'bookings:read') return $this->json(['error'=>'Unauthorized'], 401);
        $clientKey = 'ra_w124_client:'.$client->id;
        if (RateLimiter::tooManyAttempts($clientKey, 60)) return $this->json(['error'=>'Rate limit exceeded'], 429);
        RateLimiter::hit($clientKey, 60);
        if (!DB::table('ra_shops')->where('id', $client->ra_shop_id)->where('status', 'approved')->exists()) return $this->json(['error'=>'Forbidden'], 403);
        if (strlen($reference) > 42 || !preg_match('/^(WEB|POS)-[A-Za-z0-9]{12}$/D', $reference)) return $this->json(['error'=>'Booking not found'], 404);
        $booking = DB::table('ra_public_repair_requests as r')
            ->join('ra_branches as b', 'b.id', '=', 'r.ra_branch_id')
            ->where('r.ra_shop_id', $client->ra_shop_id)
            ->where('b.ra_shop_id', $client->ra_shop_id)
            ->where('r.reference', $reference)
            ->when($client->ra_branch_id !== null, fn($q) => $q->where('r.ra_branch_id', $client->ra_branch_id))
            ->first(['r.reference', 'r.status']);
        if (!$booking) return $this->json(['error'=>'Booking not found'], 404);
        return $this->json(['data'=>['reference'=>$booking->reference, 'status'=>$booking->status]]);
    }
}
