<?php

namespace App\Http\Controllers;

use App\Services\RaGbpPosts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** SEO A3b: promotion suggestions, promotions and Google posts, with owner approval. */
final class RaGbpPostsController extends Controller
{
    private function scope(Request $request, ?int $branchId = null): array
    {
        $u = RaSeoSettingsController::admin($request);
        $shop = (int) $u->ra_shop_id;
        $branches = RaGbpController::branchesFor($u, $shop);
        abort_if($branches->isEmpty(), 403, 'No branch to manage.');
        $id = $branchId ?? (int) $request->input('branch_id', $request->query('branch', $branches->keys()->first()));
        abort_unless($branches->has($id), 403, 'Branch access denied.');
        return [$u, $shop, $branches[$id], $branches];
    }

    public function index(Request $request)
    {
        [$u, $shop, $branch, $branches] = $this->scope($request);
        $suggestions = RaGbpPosts::suggestions($shop, $branch);
        $taken = DB::table('ra_seo_promotions')->where('ra_branch_id', $branch->id)->whereIn('status', ['pending', 'approved'])->whereNotNull('rec_key')->pluck('rec_key')->flip();
        $use = collect($suggestions)->firstWhere('key', (string) $request->query('use'));
        $promotions = DB::table('ra_seo_promotions')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('id')->limit(30)->get();
        $posts = DB::table('ra_gbp_posts')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderByDesc('id')->limit(30)->get();
        $media = DB::table('ra_seo_media')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('status', 'approved')->orderByDesc('id')->limit(50)->get();
        return view('ra.seo.posts', compact('branch', 'branches', 'suggestions', 'taken', 'use', 'promotions', 'posts', 'media')
            + ['owner' => $u->ra_role === 'owner', 'kinds' => RaGbpPosts::KINDS, 'types' => RaGbpPosts::TYPES, 'ctas' => RaGbpPosts::CTAS,
                'site' => RaSeoSettingsController::hosts($shop)[0] ?? null]);
    }

    public function promote(Request $request)
    {
        [$u, $shop, $branch] = $this->scope($request);
        $d = $request->validate([
            'rec_key' => ['nullable', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:'.RaGbpPosts::TITLE_MAX],
            'offer_kind' => ['required', Rule::in(array_keys(RaGbpPosts::KINDS))],
            'value' => ['exclude_if:offer_kind,extra', 'required', 'integer', 'min:1', Rule::when($request->input('offer_kind') === 'percent', ['max:50'], ['max:100000'])],
            'applies_to' => ['required', 'string', 'max:160'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before:'.now()->addMonths(6)->toDateString()],
            'terms' => ['nullable', 'string', 'max:500'],
        ]);
        foreach (['title', 'applies_to', 'terms'] as $k) {
            if (isset($d[$k]) && RaGbpPosts::hasPhoneNumber($d[$k])) return back()->withInput()->withErrors([$k => 'Google rejects offers that contain a phone number. Remove it; the profile has a call button.']);
        }
        if (($d['offer_kind'] ?? '') === 'amount') $d['value'] = (int) $d['value'] * 100; // entered in pounds
        $r = RaGbpPosts::proposePromotion($u, $shop, (int) $branch->id, $d, $d['rec_key'] ?? null);
        return redirect()->route('ra.seo.posts', ['branch' => $branch->id])
            ->with('message', $r['applied'] ? 'Promotion approved. Its Google offer post is ready below.' : 'Sent to the shop owner for approval.');
    }

    public function post(Request $request)
    {
        [$u, $shop, $branch] = $this->scope($request);
        $d = $request->validate([
            'type' => ['required', Rule::in(array_keys(RaGbpPosts::TYPES))],
            'title' => ['exclude_if:type,update', 'required', 'string', 'max:'.RaGbpPosts::TITLE_MAX],
            'body' => ['required', 'string', 'max:'.RaGbpPosts::BODY_MAX],
            'starts_on' => ['exclude_if:type,update', 'required', 'date_format:Y-m-d'],
            'ends_on' => ['exclude_if:type,update', 'required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'coupon' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-]+$/'],
            'terms' => ['nullable', 'string', 'max:500'],
            'cta_type' => ['nullable', Rule::in(array_keys(RaGbpPosts::CTAS))],
            'cta_url' => ['nullable', 'required_with:cta_type', 'url:https', 'max:255'],
            'media_id' => ['nullable', 'integer'],
        ]);
        if (!empty($d['media_id']) && !DB::table('ra_seo_media')->where('id', $d['media_id'])->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('status', 'approved')->exists()) {
            return back()->withInput()->withErrors(['media_id' => 'Choose an approved photo or video from this branch.']);
        }
        if (RaGbpPosts::hasPhoneNumber($d['body'].' '.($d['title'] ?? '').' '.($d['terms'] ?? ''))) {
            return back()->withInput()->withErrors(['body' => 'Google rejects posts that contain a phone number. Remove it; the profile has a call button.']);
        }
        $r = RaGbpPosts::proposePost($u, $shop, (int) $branch->id, $d);
        return redirect()->route('ra.seo.posts', ['branch' => $branch->id])->with('message', $r['applied'] ? 'Post approved.' : 'Sent to the shop owner for approval.');
    }

    public function decide(Request $request, string $what, int $id)
    {
        $table = $what === 'promotion' ? 'ra_seo_promotions' : 'ra_gbp_posts';
        $me = RaSeoSettingsController::admin($request);
        $row = DB::table($table)->where('id', $id)->where('ra_shop_id', (int) $me->ra_shop_id)->first();
        abort_unless($row, 404);
        [$u, , $branch] = $this->scope($request, (int) $row->ra_branch_id);
        abort_unless($u->ra_role === 'owner', 403, 'Only the shop owner can approve.');
        $d = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:255']]);
        $approve = $d['decision'] === 'approve';
        $what === 'promotion' ? RaGbpPosts::decidePromotion($id, $u, $approve, $d['note'] ?? null) : RaGbpPosts::decidePost($id, $u, $approve, $d['note'] ?? null);
        return redirect()->route('ra.seo.posts', ['branch' => $branch->id])->with('message', $approve ? 'Approved.' : 'Rejected.');
    }
}
