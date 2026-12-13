<?php

namespace App\Http\Controllers;

use App\Services\RaGbp;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * SEO A2: Google Business Profile screen per branch. Owners' changes apply at once; managers' changes wait
 * for an owner. Nothing is sent to Google here.
 */
final class RaGbpController extends Controller
{
    /** [user, shop, branch ids the user may manage]. */
    private function actor(Request $request): array
    {
        $u = RaSeoSettingsController::admin($request);
        $shop = (int) $u->ra_shop_id;
        return [$u, $shop, self::branchesFor($u, $shop)];
    }

    /** Active branches the user may manage: all for the owner, assigned ones for a manager. */
    public static function branchesFor(object $u, int $shop): \Illuminate\Support\Collection
    {
        $q = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at');
        if ($u->ra_role !== 'owner') {
            $q->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('user_id', $u->id)->select('ra_branch_id'));
        }
        return $q->orderBy('id')->get()->keyBy('id');
    }

    private function branch(Request $request): array
    {
        [$u, $shop, $branches] = $this->actor($request);
        $id = (int) $request->input('branch_id', $branches->keys()->first());
        abort_unless($branches->has($id), 403, 'Branch access denied.');
        return [$u, $shop, $branches[$id], $branches];
    }

    public function index(Request $request)
    {
        [$u, $shop, $branches] = $this->actor($request);
        abort_if($branches->isEmpty(), 403, 'No branch to manage.');
        $id = (int) $request->query('branch', $branches->keys()->first());
        abort_unless($branches->has($id), 403, 'Branch access denied.');
        $branch = $branches[$id];
        $p = RaGbp::profile($shop, $id);
        $ctx = RaGbp::context($shop, $branch, RaSeoSettingsController::hosts($shop));
        $score = RaGbp::completeness($branch, $p, $ctx);
        $recs = RaGbp::recommendations($branch, $p, $ctx, $score);
        $pendingKeys = DB::table('ra_gbp_changes')->where('ra_branch_id', $id)->where('status', 'pending')->whereNotNull('rec_key')->pluck('rec_key')->flip();
        $changes = DB::table('ra_gbp_changes as c')->leftJoin('users as r', 'r.id', '=', 'c.requested_by')->leftJoin('users as d', 'd.id', '=', 'c.decided_by')
            ->where('c.ra_shop_id', $shop)->where('c.ra_branch_id', $id)->orderByRaw("case when c.status = 'pending' then 0 else 1 end")->orderByDesc('c.id')->limit(30)
            ->get(['c.*', 'r.name as requested_name', 'd.name as decided_name']);
        $pendingOther = DB::table('ra_gbp_changes')->where('ra_shop_id', $shop)->where('status', 'pending')->whereIn('ra_branch_id', $branches->keys())
            ->where('ra_branch_id', '!=', $id)->count();
        return view('ra.seo.google', [
            'branches' => $branches, 'branch' => $branch, 'p' => $p, 'ctx' => $ctx, 'score' => $score, 'recs' => $recs, 'pendingKeys' => $pendingKeys,
            'changes' => $changes, 'pendingOther' => $pendingOther, 'owner' => $u->ra_role === 'owner', 'suggested' => RaGbp::suggestDescription($branch, $ctx),
            'categories' => RaGbp::CATEGORIES, 'attributes' => RaGbp::ATTRIBUTES, 'photoKinds' => RaGbp::PHOTO_KINDS,
            'holidaysAhead' => RaGbp::upcomingHolidays($ctx['today'], 365),
            'api' => self::apiState($shop, $id),
        ]);
    }

    /** Part B panel state. All false while the API switch is off. */
    private static function apiState(int $shop, int $branch): array
    {
        $on = \App\Services\RaGbpApi::enabled() && \Illuminate\Support\Facades\Schema::hasTable('ra_gbp_connections');
        $conn = $on ? \App\Services\RaGbpApi::connection($shop) : null;
        return ['enabled' => $on, 'connected' => $conn && $conn->status === 'active', 'revoked' => $conn && $conn->status === 'revoked',
            'pending' => $on && $conn ? \App\Services\RaGbpSync::pending($shop, $branch) : ['changes' => 0, 'posts' => 0]];
    }

    public function saveProfile(Request $request)
    {
        [$u, $shop, $branch] = $this->branch($request);
        $d = $request->validate([
            'primary_category' => ['nullable', 'string', 'max:80'],
            'extra_categories' => ['nullable', 'array', 'max:9'], 'extra_categories.*' => ['string', 'max:80'],
            'description' => ['nullable', 'string', 'max:'.RaGbp::DESCRIPTION_MAX],
            'website_url' => ['nullable', 'url:https', 'max:255'], 'booking_url' => ['nullable', 'url:https', 'max:255'],
            'opening_date' => ['nullable', 'date', 'before_or_equal:today'],
            'attributes' => ['nullable', 'array'], 'attributes.*' => [Rule::in(array_keys(RaGbp::ATTRIBUTES))],
            'place_id' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{10,200}$/D'],
        ]);
        $old = RaGbp::profile($shop, (int) $branch->id);
        $new = [
            'primary_category' => $d['primary_category'] ?? null ?: null,
            'extra_categories' => array_values(array_unique(array_filter(array_map('trim', $d['extra_categories'] ?? []), fn ($c) => $c !== '' && $c !== ($d['primary_category'] ?? null)))),
            'description' => trim((string) ($d['description'] ?? '')) ?: null,
            'website_url' => $d['website_url'] ?? null ?: null, 'booking_url' => $d['booking_url'] ?? null ?: null,
            'opening_date' => $d['opening_date'] ?? null ?: null,
            'attributes' => array_fill_keys($d['attributes'] ?? [], true),
            'place_id' => trim((string) ($d['place_id'] ?? '')) ?: null,
        ];
        $diff = array_filter($new, fn ($v, $k) => $v != $old->$k, ARRAY_FILTER_USE_BOTH);
        if (!$diff) return $this->back($branch, 'Nothing changed.');
        $r = RaGbp::propose($u, $shop, (int) $branch->id, 'profile', $diff, 'Profile: '.implode(', ', array_map(fn ($k) => str_replace('_', ' ', $k), array_keys($diff))));
        $this->audit($u, 'gbp.profile', ['branch' => $branch->id, 'change' => $r['id'], 'fields' => array_keys($diff)]);
        return $this->back($branch, $r['applied'] ? 'Profile saved.' : 'Sent to the shop owner for approval.');
    }

    public function savePhotos(Request $request)
    {
        [$u, $shop, $branch] = $this->branch($request);
        $d = $request->validate(['photos' => ['nullable', 'array'], 'photos.*' => [Rule::in(array_keys(RaGbp::PHOTO_KINDS))]]);
        $old = RaGbp::profile($shop, (int) $branch->id)->photos;
        $today = CarbonImmutable::now('Europe/London')->toDateString();
        $photos = [];
        foreach ($d['photos'] ?? [] as $k) $photos[$k] = $old[$k] ?? $today;
        if ($request->boolean('refresh')) foreach ($photos as $k => $_) $photos[$k] = $today;
        $r = RaGbp::propose($u, $shop, (int) $branch->id, 'profile', ['photos' => $photos], 'Photos on Google: '.(implode(', ', array_keys($photos)) ?: 'none'));
        return $this->back($branch, $r['applied'] ? 'Photo checklist saved.' : 'Sent to the shop owner for approval.');
    }

    public function addHours(Request $request)
    {
        [$u, $shop, $branch] = $this->branch($request);
        $d = $request->validate([
            'day' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+2 years'],
            'closed' => ['required', 'boolean'],
            'opens' => ['exclude_if:closed,1', 'required', 'date_format:H:i'], 'closes' => ['exclude_if:closed,1', 'required', 'date_format:H:i', 'after:opens'],
            'label' => ['nullable', 'string', 'max:80'], 'close_dispatch' => ['nullable', 'boolean'],
        ]);
        $payload = ['day' => $d['day'], 'closed' => (bool) $d['closed'], 'opens' => $d['opens'] ?? null, 'closes' => $d['closes'] ?? null,
            'label' => $d['label'] ?? (RaGbp::bankHolidays((int) substr($d['day'], 0, 4))[$d['day']] ?? null), 'close_dispatch' => (bool) ($d['close_dispatch'] ?? false)];
        $summary = ($payload['label'] ?: 'Special hours').' '.$d['day'].': '.($payload['closed'] ? 'closed' : $payload['opens'].'–'.$payload['closes']);
        $r = RaGbp::propose($u, $shop, (int) $branch->id, 'special_hours', $payload, $summary, 'holiday-'.$d['day']);
        return $this->back($branch, $r['duplicate'] ? 'A change for that day is already waiting for approval.' : ($r['applied'] ? 'Holiday hours saved.' : 'Sent to the shop owner for approval.'));
    }

    public function removeHours(Request $request)
    {
        [$u, $shop, $branch] = $this->branch($request);
        $d = $request->validate(['day' => ['required', 'date_format:Y-m-d']]);
        abort_unless(DB::table('ra_gbp_special_hours')->where('ra_branch_id', $branch->id)->where('day', $d['day'])->exists(), 404);
        $r = RaGbp::propose($u, $shop, (int) $branch->id, 'special_hours_remove', ['day' => $d['day'], 'open_dispatch' => $request->boolean('open_dispatch')],
            'Remove special hours on '.$d['day']);
        return $this->back($branch, $r['applied'] ? 'Special hours removed.' : 'Sent to the shop owner for approval.');
    }

    /** Turns a recommendation into a change. Rebuilt from current data so a stale form cannot inject values. */
    public function applyRecommendation(Request $request)
    {
        [$u, $shop, $branch] = $this->branch($request);
        $key = (string) $request->validate(['key' => ['required', 'string', 'max:60']])['key'];
        $p = RaGbp::profile($shop, (int) $branch->id);
        $ctx = RaGbp::context($shop, $branch, RaSeoSettingsController::hosts($shop));
        $rec = collect(RaGbp::recommendations($branch, $p, $ctx, RaGbp::completeness($branch, $p, $ctx)))->firstWhere('key', $key);
        abort_unless($rec && isset($rec['change']), 404, 'That recommendation no longer applies.');
        $r = RaGbp::propose($u, $shop, (int) $branch->id, $rec['change']['kind'], $rec['change']['payload'], $rec['change']['summary'], $key);
        $this->audit($u, 'gbp.recommendation', ['branch' => $branch->id, 'key' => $key, 'change' => $r['id']]);
        return $this->back($branch, $r['duplicate'] ? 'Already waiting for approval.' : ($r['applied'] ? 'Recommendation applied.' : 'Sent to the shop owner for approval.'));
    }

    public function decide(Request $request, int $change)
    {
        [$u, $shop, , $branches] = $this->branch($request);
        abort_unless($u->ra_role === 'owner', 403, 'Only the shop owner can approve changes.');
        $d = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:255']]);
        $c = DB::table('ra_gbp_changes')->where('id', $change)->where('ra_shop_id', $shop)->first();
        abort_unless($c && $branches->has((int) $c->ra_branch_id), 404);
        $d['decision'] === 'approve' ? RaGbp::approve($change, $u, $d['note'] ?? null) : RaGbp::reject($change, $u, $d['note'] ?? null);
        $this->audit($u, 'gbp.'.$d['decision'], ['change' => $change]);
        return $this->back($branches[(int) $c->ra_branch_id], $d['decision'] === 'approve' ? 'Change approved and applied.' : 'Change rejected.');
    }

    private function back(object $branch, string $msg)
    {
        return redirect()->route('ra.seo.google', ['branch' => $branch->id])->with('message', $msg);
    }

    private function audit(object $u, string $action, array $details): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
