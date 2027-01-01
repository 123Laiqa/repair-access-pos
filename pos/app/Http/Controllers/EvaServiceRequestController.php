<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\BrowserAssist\EvaLedger;
use App\Services\Connector\Runner;
use App\Services\Eva\ReservedMessages;
use App\Services\Eva\ServiceDraft;
use App\Services\Eva\ServiceReview;
use App\Services\RaCrmPortal;
use App\Services\RaShopLayouts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class EvaServiceRequestController extends Controller
{
    public const TYPES = ['app' => 'App', 'storefront_change' => 'Website', 'other' => 'Custom feature'];

    public static function enabled(): bool
    {
        return app()->environment('testing') && config('ra_ai_feature_chat.service_trial') === true
            && Http::preventingStrayRequests()
            && config('services.crm.url') === 'https://crm.example.test'
            && app()->bound(ReservedMessages::class) && app(RaCrmPortal::class)->configured();
    }

    private function owner(Request $request, array $fields): User
    {
        abort_unless(self::enabled(), 404);
        abort_if($request->isMethod('post') && Runner::working(), 403);
        $u = $request->user()->fresh();
        abort_unless($u && !$u->trashed() && $u->ra_status === 'active' && $u->ra_role === 'owner'
            && !$u->ra_support_grant_id && $u->ra_shop_id == $request->user()->ra_shop_id, 403);
        abort_unless(RaAiFeatureChatController::isEnrolled((int) $u->ra_shop_id)
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 404);
        abort_if(array_diff(array_keys($request->all()), $fields), 422);
        return $u;
    }

    public function preview(Request $request)
    {
        $u = $this->owner($request, ['category', 'message', 'layout']);
        $shop = (int) $u->ra_shop_id;
        $layouts = RaShopLayouts::canChoose($u) ? RaShopLayouts::offered($shop, 'ra_layouts2.list') : [];
        $data = $request->validate([
            'category' => ['required', 'string', Rule::in(array_keys(self::TYPES))],
            'message' => ['required', 'string', 'max:600', 'not_regex:/[<>@£$€]|\d{5}|\b(bank|card|invoice|revenue|profit|password|token|balance|salary)\b/iu'],
            'layout' => ['nullable', 'string', Rule::in($layouts)],
        ]);
        $id = (string) Str::uuid();
        $category = $data['category'];
        $layout = $data['layout'] ?? null;
        $team = ServiceReview::team($u);
        $reply = ServiceDraft::summarize($u, $id, $data['message']);
        abort_unless(ServiceReview::team($u) === $team, 403);
        $parts = $reply['content'] ?? null;
        $summary = $parts[0]['text'] ?? null;
        abort_unless(($reply['stop_reason'] ?? null) === 'end_turn' && is_array($parts) && count($parts) === 1
            && ($parts[0]['type'] ?? null) === 'text' && is_string($summary)
            && preg_match("/^[\\pL\\pM ,.'!?-]{1,300}$/uD", $summary) && trim($summary) !== '', 502);

        // Only the owner's verbatim request goes into the ticket. AI prose stays on screen.
        $body = [
            'category' => $category, 'branch_id' => $team['branch'], 'subject' => 'Eva review - '.self::TYPES[$category],
            'description' => "Manager review required. Assign only to approved developers. Use a branch and tests. Owner and staff review required before release. No live edits.\n"
                .($layout ? "Proposed layout: $layout\n" : '')."Owner request:\n".$data['message'],
        ];
        Cache::put($this->key($u, $id), Crypt::encryptString(json_encode(compact('team', 'body'), JSON_THROW_ON_ERROR)), now()->addMinutes(10));
        return response()->json(compact('id', 'summary', 'body') + [
            'warning' => 'AI answers need verification. Check the exact request below. Send it for review?',
        ])->header('Cache-Control', 'no-store');
    }

    private function key(User $u, string $id): string
    {
        return "eva-service:$u->ra_shop_id:$u->id:$id";
    }

    private function receipts(User $u, string $id)
    {
        return DB::table('ra_audit_logs')->where('actor_id', $u->id)->where('ra_shop_id', $u->ra_shop_id)
            ->where('action', 'eva.service_received')->where('details->request_id', $id);
    }

    public function confirm(Request $request, string $id, RaCrmPortal $crm)
    {
        $u = $this->owner($request, ['confirmation']);
        abort_unless($request->input('confirmation') === 'yes', 422);
        $key = $this->key($u, $id);
        $lock = Cache::lock($key.':sending', 30);
        abort_unless($lock->get(), 409);
        try {
            $encrypted = Cache::get($key);
            abort_unless($encrypted, 404);
            $ref = $this->receipts($u, $id)->value('details->ref');
            if (!$ref) {
                $draft = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
                $body = $draft['body'];
                abort_unless($draft['team'] === ServiceReview::team($u), 403);
                EvaLedger::locked(fn () => ServiceDraft::current($u, $id));
                $res = $crm->post($u, 'tickets', $body, $id);
                $ref = $res['data']['id'] ?? null;
                abort_unless($res['ok'] && is_string($ref) && preg_match('/^T-\d{1,10}$/D', $ref), 502);
                DB::table('ra_audit_logs')->insert([
                    'actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => 'eva.service_received',
                    'details' => json_encode(['request_id' => $id, 'ref' => $ref, 'category' => $body['category'], 'team' => $draft['team'], 'confirmation' => 'yes']),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return response()->json(compact('id', 'ref'))->header('Cache-Control', 'no-store');
        } finally {
            $lock->release();
        }
    }

    public function queue(Request $request)
    {
        abort_unless(self::enabled(), 404);
        $user = $request->user()->fresh();
        abort_unless(!Runner::working() && $user && $user->ra_shop_id == $request->user()->ra_shop_id
            && $user->ra_status === 'active' && !$user->ra_support_grant_id && !$user->trashed(), 403);
        abort_if($request->all(), 422);

        return response()->json(ServiceReview::queue($user))->header('Cache-Control', 'no-store');
    }

    public function review(Request $request, string $id)
    {
        abort_unless(self::enabled(), 404);
        abort_if(Runner::working(), 403);
        abort_if(array_diff(array_keys($request->all()), ['action', 'commit', 'confirmation']), 422);
        abort_unless($request->input('confirmation') === 'yes', 422);
        $data = $request->validate(['action' => 'required|string|in:assign,submit_tests,approve_staff,approve_owner',
            'commit' => ['nullable', 'string', 'regex:/^[a-f0-9]{40}$/D']]);
        $user = $request->user()->fresh();
        abort_unless($user && $user->ra_shop_id == $request->user()->ra_shop_id, 403);

        return response()->json(ServiceReview::advance($user, $id, $data['action'], $data['commit'] ?? null))
            ->header('Cache-Control', 'no-store');
    }

    public function status(Request $request, string $id, RaCrmPortal $crm)
    {
        $u = $this->owner($request, []);
        $ref = $this->receipts($u, $id)->value('details->ref');
        abort_unless($ref && preg_match('/^T-\d{1,10}$/D', $ref), 404);
        $res = $crm->get($u, 'tickets/'.$ref);
        $status = $res['data']['status'] ?? null;
        abort_unless($res['ok'] && !$res['stale'] && ($res['data']['id'] ?? null) === $ref
            && in_array($status, ['open', 'in_progress', 'waiting_client', 'resolved', 'closed'], true), 502);
        return response()->json(compact('ref', 'status'))->header('Cache-Control', 'no-store');
    }
}
