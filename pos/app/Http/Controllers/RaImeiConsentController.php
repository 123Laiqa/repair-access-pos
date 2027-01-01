<?php

namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Models\User;
use App\Services\Connections\RaDeviceChecks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RaImeiConsentController extends Controller
{
    private const PURPOSE = 'device-handover-v1';

    public function __invoke(Request $request, string $action)
    {
        abort_unless(app()->environment('testing') && config('imei_review.enabled', false) === true, 404);
        abort_unless($request->isJson() && ! $request->query->count(), 400);

        return DB::transaction(function () use ($request, $action) {
            $actor = User::query()->lockForUpdate()->find($request->user()->id);
            abort_unless($actor && $actor->ra_shop_id, 403);
            $shop = (int) $actor->ra_shop_id;
            // Serialize rolling budgets across accounts in this shop.
            $approved = DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->value('status') === 'approved';
            $reply = function (string $outcome, array $data = [], int $code = 200, ?string $id = null) use ($shop, $actor, $action) {
                DB::table('ra_imei_events')->insert([
                    'shop' => $shop, 'actor' => $actor->id, 'consent' => $id,
                    'action' => $action, 'outcome' => $outcome, 'created_at' => now(),
                ]);

                return response()->json($data, $code)->header('Cache-Control', 'private, no-store');
            };
            if (! $this->owner($actor, $shop) || (! $approved && $action !== 'withdraw')) {
                return $reply('denied', [], 403);
            }

            $data = $request->json()->all();
            if (in_array($action, ['grant', 'check'], true)) {
                $attempts = DB::table('ra_imei_events')->where('shop', $shop)->where('action', $action)
                    ->where('created_at', '>', now()->subMinute())->count();
                if ($attempts >= 5) {
                    return $reply('limited', [], 429);
                }
                if (($data['purpose'] ?? null) !== self::PURPOSE) {
                    return $reply('denied', [], 403);
                }
            }

            if ($action === 'grant') {
                $recipient = $data['recipient'] ?? null;
                $unit = $data['unit'] ?? null;
                if (($data['consent'] ?? null) !== true || ! is_int($unit) || ! is_int($recipient)
                    || $recipient === $shop || count($data) !== 4) {
                    return $reply('invalid', [], 422);
                }
                $id = (string) Str::uuid();
                $tag = $this->unitTag($actor, $shop, $unit, $id);
                if (! $tag || ! DB::table('ra_shops')->where('id', $recipient)->where('status', 'approved')->exists()) {
                    return $reply('unavailable', [], 404);
                }
                // A retry must never leave a second usable invitation behind.
                DB::table('ra_imei_consents')->where('source', $shop)->where('unit', $unit)
                    ->where('recipient', $recipient)->where('status', 'active')
                    ->update(['status' => 'replaced', 'tag' => null, 'updated_at' => now()]);
                $expires = now()->addMinutes(10);
                DB::table('ra_imei_consents')->insert([
                    'id' => $id, 'source' => $shop, 'owner' => $actor->id, 'recipient' => $recipient,
                    'unit' => $unit, 'purpose' => self::PURPOSE, 'tag' => $tag, 'status' => 'active',
                    'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now(),
                ]);

                return $reply('granted', ['id' => $id, 'expires_at' => $expires], 201, $id);
            }

            $id = $data['id'] ?? null;
            if (! is_string($id) || ! Str::isUuid($id)) {
                return $reply('invalid', [], 422);
            }
            $query = DB::table('ra_imei_consents')->where('id', $id)->where('purpose', self::PURPOSE);
            $check = $action === 'check';
            $row = $query->where($check ? 'recipient' : 'source', $shop)->lockForUpdate()->first();
            if (! $row) {
                return $check ? $reply('unavailable', ['match' => false]) : $reply('unavailable', [], 404);
            }

            $status = $row->status;
            if ($status === 'active') {
                if ($action === 'withdraw') {
                    $status = 'withdrawn';
                } elseif ($row->expires_at <= now()->toDateTimeString()) {
                    $status = 'expired';
                } elseif ($check) {
                    $status = 'used';
                }
                if ($status !== 'active') {
                    $query->update(['status' => $status, 'tag' => null, 'updated_at' => now()]);
                }
            }
            if (! $check) {
                return $reply($status, ['status' => $status, 'purpose' => $row->purpose, 'recipient' => $row->recipient,
                    'unit' => $row->unit, 'expires_at' => $row->expires_at], 200, $id);
            }

            $imei = $data['imei'] ?? null;
            $match = $row->status === 'active' && $status === 'used' && count($data) === 3
                && is_string($imei) && preg_match('/^[0-9]{15}$/D', $imei)
                && DB::table('ra_shops')->where('id', $row->source)->lockForUpdate()->value('status') === 'approved'
                && $row->tag !== null
                && hash_equals($row->tag, $this->unitTag(User::query()->lockForUpdate()->find($row->owner), $row->source, $row->unit, $row->id) ?? '')
                && hash_equals($row->tag, $this->tag($row->id, $imei));

            return $reply($match ? 'matched' : 'unavailable', ['match' => $match], 200, $id);
        }, 3);
    }

    private function owner(?User $user, int $shop): bool
    {
        return $user && (int) $user->ra_shop_id === $shop && $user->ra_role === 'owner'
            && $user->ra_status === 'active' && ! $user->ra_support_grant_id;
    }

    private function unitTag(?User $owner, int $shop, int $unit, string $id): ?string
    {
        if (! $this->owner($owner, $shop)) {
            return null;
        }
        $serial = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('id', $unit)
            ->whereIn('ra_branch_id', RaBranch::availableTo($owner)->select('id'))
            ->where('status', 'in_stock')->whereNull('ra_sale_id')->lockForUpdate()->value('serial');
        $imei = RaDeviceChecks::normalise($serial ?? '');

        return $imei && (int) $imei > 0 ? $this->tag($id, $imei) : null;
    }

    private function tag(string $id, string $imei): string
    {
        $key = config('imei_review.key');
        abort_unless(is_string($key) && strlen($key) >= 32, 503);

        return hash_hmac('sha256', self::PURPOSE.'|'.$id.'|'.$imei, $key);
    }
}
