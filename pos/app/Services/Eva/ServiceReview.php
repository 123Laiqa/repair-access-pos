<?php

namespace App\Services\Eva;

use App\Http\Controllers\RaAiFeatureChatController;
use App\Models\RaBranch;
use App\Models\User;
use App\Services\BrowserAssist\EvaLedger;
use Illuminate\Support\Facades\DB;

/** Local review of native ticket receipts. No CRM assignment privileges or release command. */
final class ServiceReview
{
    private const FLOW = [
        'submitted' => ['manager', 'assign', 'assigned'],
        'assigned' => ['developer', 'submit_tests', 'tested'],
        'tested' => ['reviewer', 'approve_staff', 'staff_reviewed'],
        'staff_reviewed' => ['owner', 'approve_owner', 'reviewed'],
    ];

    public static function team(User $owner): array
    {
        $shop = (int) $owner->ra_shop_id;
        $cfg = config('ra_ai_feature_chat.review_teams')[$shop] ?? [];
        abort_unless($shop > 0 && RaAiFeatureChatController::isEnrolled($shop)
            && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists()
            && is_int($cfg['branch'] ?? null) && $cfg['branch'] > 0, 403);
        $members = ['branch' => $cfg['branch']];
        foreach (['owner' => 'owner', 'manager' => 'manager', 'developer' => 'staff', 'reviewer' => 'staff'] as $slot => $role) {
            $id = $slot === 'owner' ? $owner->id : ($cfg[$slot] ?? null);
            abort_unless(is_int($id) && $id > 0, 403);
            $user = User::where('ra_shop_id', $shop)->where('ra_status', 'active')->where('ra_role', $role)
                ->whereNull('ra_support_grant_id')->find($id);
            abort_unless($user && RaBranch::availableTo($user)->whereKey($cfg['branch'])->exists(), 403);
            $members[$slot] = $id;
        }
        abort_if($members['developer'] === $members['reviewer'], 403);

        return $members;
    }

    public static function queue(User $actor): array
    {
        $shop = (int) $actor->ra_shop_id;
        $cfg = config('ra_ai_feature_chat.review_teams')[$shop] ?? [];
        abort_unless(RaAiFeatureChatController::isEnrolled($shop)
            && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        abort_unless($actor->ra_role === 'owner' || in_array($actor->id,
            [$cfg['manager'] ?? null, $cfg['developer'] ?? null, $cfg['reviewer'] ?? null], true), 403);
        $receipts = DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where('action', 'eva.service_received')
            ->when($actor->ra_role === 'owner', fn ($q) => $q->where('actor_id', $actor->id))
            ->latest('id')->limit(20)->get();
        $result = [];
        foreach ($receipts as $receipt) {
            $details = json_decode($receipt->details, true, flags: JSON_THROW_ON_ERROR);
            if (!isset($details['team'])) continue;
            $owner = User::where('ra_shop_id', $shop)->find($receipt->actor_id);
            if (!$owner || self::team($owner) != $details['team']) continue;
            $id = $details['request_id'];
            $prior = DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where('action', 'eva.service_review')
                ->where('details->request_id', $id)->latest('id')->value('details');
            $event = $prior ? json_decode($prior, true, flags: JSON_THROW_ON_ERROR) : [];
            $result[] = ['id' => $id, 'ref' => $details['ref'], 'category' => $details['category'],
                'state' => $event['state'] ?? 'submitted', 'branch' => $event['branch'] ?? null, 'commit' => $event['commit'] ?? null];
        }

        return $result;
    }

    public static function advance(User $actor, string $id, string $action, ?string $commit): array
    {
        return EvaLedger::locked(function () use ($actor, $id, $action, $commit) {
            $shop = (int) $actor->ra_shop_id;
            $logs = DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where('details->request_id', $id);
            $receipt = (clone $logs)->where('action', 'eva.service_received')->first();
            abort_unless($receipt, 404);
            $owner = User::where('ra_shop_id', $shop)->find($receipt->actor_id);
            abort_unless($owner, 403);
            $team = self::team($owner);
            $details = json_decode($receipt->details, true, flags: JSON_THROW_ON_ERROR);
            abort_unless(($details['team'] ?? []) == $team && ($details['confirmation'] ?? null) === 'yes', 403);
            ServiceDraft::current($owner, $id);

            $last = (clone $logs)->where('action', 'eva.service_review')->latest('id')->first();
            $prior = $last ? json_decode($last->details, true, flags: JSON_THROW_ON_ERROR) : ['state' => 'submitted'];
            $step = self::FLOW[$prior['state']] ?? null;
            abort_unless($step && $step[1] === $action, 409);
            abort_unless($team[$step[0]] === $actor->id, 403);

            $branch = 'review/eva-'.$id;
            if ($action === 'assign') {
                abort_unless($commit === null, 422);
            } else {
                // Evidence comes only from the synthetic server fixture, never a caller-supplied pass flag.
                $proof = config('ra_ai_feature_chat.review_evidence')[$shop][$id] ?? [];
                abort_unless($commit && ($proof['branch'] ?? null) === $branch && ($proof['commit'] ?? null) === $commit
                    && ($proof['developer'] ?? null) === $team['developer'] && ($proof['passed'] ?? null) === true
                    && ($action === 'submit_tests' || ($prior['commit'] ?? null) === $commit), 409);
            }
            $event = ['request_id' => $id, 'state' => $step[2], 'branch' => $branch, 'commit' => $commit,
                'developer' => $team['developer'], 'role' => $step[0], 'confirmation' => 'yes'];
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor->id, 'ra_shop_id' => $shop,
                'action' => 'eva.service_review', 'details' => json_encode($event, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now()]);

            return $event;
        });
    }
}
