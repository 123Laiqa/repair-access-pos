<?php

namespace App\Http\Controllers;

use App\Services\RaFeaturePreferences;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class RaAiFeatureChatController extends Controller
{
    private const TABLE = 'ra_ai_feature_requests';

    public function index(Request $request)
    {
        [$shop, $actor] = $this->owner($request);
        $shopName = DB::table('ra_shops')->where('id', $shop)->value('name');
        $receipts = EvaServiceRequestController::enabled()
            ? DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where('actor_id', $actor)
                ->where('action', 'eva.service_received')->latest('id')->limit(20)->pluck('details')->map(fn ($d) => json_decode($d))
            : null;

        return response()->view('ra.features.ai-chat', compact('shopName', 'receipts'))->header('Cache-Control', 'no-store');
    }

    public function submit(Request $request)
    {
        [$shop, $actor] = $this->owner($request);
        $data = $request->validate(['message' => 'required|string|max:600']);
        $id = DB::transaction(function () use ($shop, $actor, $data) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            abort_if(DB::table(self::TABLE)->where('ra_shop_id', $shop)
                ->whereIn('status', ['queued', 'running'])->where('expires_at', '>', now())->count() >= 3,
                429, 'This shop already has requests waiting for Paperclip.');
            $id = (string) Str::uuid();
            DB::table(self::TABLE)->insert([
                'id' => $id, 'ra_shop_id' => $shop, 'actor_id' => $actor, 'status' => 'queued',
                'prompt' => Crypt::encryptString($data['message']), 'expires_at' => now()->addMinutes(6),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            return $id;
        }, 3);

        return response()->json(['id' => $id], 202);
    }

    public function status(Request $request, string $job)
    {
        $query = $this->ownedRequest($request, $job);
        $row = $query->first();
        abort_unless($row, 404);
        if ($row->expires_at <= now()->toDateTimeString()) {
            return response()->json(['status' => 'expired']);
        }

        return response()->json(['status' => $row->status] + (json_decode($row->result ?? '{}', true) ?? []))
            ->header('Cache-Control', 'no-store');
    }

    public function apply(Request $request, string $job, RaFeaturePreferences $preferences)
    {
        $query = $this->ownedRequest($request, $job);
        DB::transaction(function () use ($query, $preferences) {
            $row = $query->lockForUpdate()->first();
            abort_unless($row, 404);
            if ($row->status === 'applied') {
                return;
            }
            abort_unless($row->status === 'review' && $row->expires_at > now()->toDateTimeString(), 409, 'Request a new preview.');
            $result = json_decode($row->result, true, flags: JSON_THROW_ON_ERROR);
            $changes = array_map(fn ($feature) => $feature['desired'], $result['preview']['features']);
            $preferences->apply((int) $row->ra_shop_id, (int) $row->actor_id, $changes, $result['preview'], [
                'source' => 'pos_ai_chat', 'request_id' => $row->id, 'paperclip_run_id' => $row->run_id,
            ]);
            $query->update(['status' => 'applied', 'updated_at' => now()]);
        }, 3);

        return response()->json(['status' => 'applied']);
    }

    public function claim(Request $request)
    {
        $this->worker($request);
        $run = $request->validate(['run_id' => 'required|uuid'])['run_id'];
        $job = DB::transaction(function () use ($run) {
            $pending = $this->activeQueue();
            $job = (clone $pending)->where(function ($query) {
                $query->where('status', 'queued')->orWhere('lease_until', '<=', now());
            })->oldest()->orderBy('id')->lockForUpdate()->first();
            if (!$job) {
                return null;
            }
            DB::table(self::TABLE)->where('id', $job->id)->update([
                'status' => 'running', 'run_id' => $run, 'lease_until' => now()->addMinutes(4), 'updated_at' => now(),
            ]);
            return $job;
        }, 3);

        if (!$job) {
            return response()->noContent();
        }
        return response()->json([
            'id' => $job->id,
            'message' => Crypt::decryptString($job->prompt),
            'features' => array_map(fn ($feature) => $feature['name'], RaShopFeatures::DEFINITIONS),
        ])->header('Cache-Control', 'no-store');
    }

    public function finish(Request $request, string $job, RaFeaturePreferences $preferences)
    {
        $this->worker($request);
        $data = $request->validate([
            'run_id' => 'required|uuid', 'intent' => ['required', Rule::in(['inspect', 'change', 'clarify', 'unsupported', 'offline', 'answer'])],
            // A how-to answer is plain words. It can never carry feature changes with it.
            'text' => 'required_if:intent,answer|nullable|string|max:2000',
            'features' => ['present', 'array', $request->input('intent') === 'answer' ? 'max:0' : 'max:10'],
            'features.*.key' => ['required', 'distinct', Rule::in(array_keys(RaShopFeatures::DEFINITIONS))],
            'features.*.enabled' => 'present|nullable|boolean',
        ]);
        DB::transaction(function () use ($job, $data, $preferences) {
            $query = DB::table(self::TABLE)->where('id', $job)->where('run_id', $data['run_id']);
            $row = $query->lockForUpdate()->first();
            abort_unless($row && self::isEnrolled((int) $row->ra_shop_id), 404);
            if (!in_array($row->status, ['queued', 'running'], true)) {
                return;
            }
            abort_unless($row->status === 'running' && $row->expires_at > now()->toDateTimeString()
                && $row->lease_until > now()->toDateTimeString(), 409);

            $status = $data['intent'];
            $result = $status === 'answer' ? ['text' => $data['text']] : [];
            if (in_array($status, ['inspect', 'change'], true)) {
                $states = RaShopFeatures::states((int) $row->ra_shop_id);
                $selected = array_column($data['features'], 'enabled', 'key');
                if ($status === 'inspect') {
                    $result['features'] = $selected ? array_intersect_key($states, $selected) : $states;
                } elseif (!$selected || in_array(null, $selected, true)) {
                    $status = 'clarify';
                } else {
                    $status = 'review';
                    $result['preview'] = $preferences->preview($states, array_map('boolval', $selected));
                }
            }

            $query->update([
                'status' => $status, 'result' => json_encode($result, JSON_THROW_ON_ERROR), 'prompt' => null,
                'expires_at' => now()->addMinutes($status === 'review' ? 10 : 6), 'updated_at' => now(),
            ]);
        }, 3);
        return response()->noContent();
    }

    private function activeQueue()
    {
        $queue = DB::table(self::TABLE)->whereIn('status', ['queued', 'running'])->where('expires_at', '>', now());
        $shops = self::shopList();
        if (!in_array('*', $shops, true)) {
            $queue->whereIn('ra_shop_id', $shops);
        }
        return $queue;
    }

    private function ownedRequest(Request $request, string $job)
    {
        [$shop, $actor] = $this->owner($request);
        return DB::table(self::TABLE)->where('id', $job)->where('ra_shop_id', $shop)->where('actor_id', $actor);
    }

    private function owner(Request $request): array
    {
        $user = $request->user();
        abort_unless($user && !$user->trashed() && $user->ra_status === 'active'
            && $user->ra_role === 'owner' && !$user->ra_support_grant_id, 403);
        $shop = (int) $user->ra_shop_id;
        abort_unless(self::isEnrolled($shop) && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 404);

        return [$shop, (int) $user->id];
    }

    private function worker(Request $request): void
    {
        $verifier = (string) config('ra_ai_feature_chat.worker_verifier');
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $verifier), 404);
        $token = $request->bearerToken() ?? '';
        abort_unless($token !== '' && hash_equals($verifier, hash('sha256', $token)), 401);
    }

    public static function isEnrolled(int $shop): bool
    {
        return $shop > 0 && (in_array('*', self::shopList(), true) || in_array((string) $shop, self::shopList(), true));
    }

    private static function shopList(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) config('ra_ai_feature_chat.shops'))),
            fn ($shop) => $shop === '*' || ctype_digit($shop)));
    }
}
