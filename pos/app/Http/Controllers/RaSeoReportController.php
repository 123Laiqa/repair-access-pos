<?php

namespace App\Http\Controllers;

use App\Services\RaGbp;
use App\Services\RaSeoListings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * SEO A3c: monthly profile report per branch. The current month is recalculated and saved each time it is opened
 * (no scheduled job); earlier months show the saved snapshot. Google's own numbers arrive with part B.
 */
final class RaSeoReportController extends Controller
{
    public function index(Request $request)
    {
        $u = RaSeoSettingsController::admin($request);
        $shop = (int) $u->ra_shop_id;
        $branches = RaGbpController::branchesFor($u, $shop);
        abort_if($branches->isEmpty(), 403, 'No branch to manage.');
        $id = (int) $request->query('branch', $branches->keys()->first());
        abort_unless($branches->has($id), 403, 'Branch access denied.');
        $branch = $branches[$id];
        $now = CarbonImmutable::now('Europe/London');
        $month = (string) $request->query('month', $now->format('Y-m'));
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month) && $month <= $now->format('Y-m'), 404);

        $ctx = RaGbp::context($shop, $branch, RaSeoSettingsController::hosts($shop));
        $p = RaGbp::profile($shop, $id);
        $score = RaGbp::completeness($branch, $p, $ctx);
        if ($month === $now->format('Y-m')) {
            $metrics = self::activity($shop, $branch, $month);
            DB::table('ra_gbp_monthly')->updateOrInsert(['ra_branch_id' => $id, 'month' => $month],
                ['ra_shop_id' => $shop, 'score' => $score['score'], 'metrics' => json_encode($metrics), 'updated_at' => now(), 'created_at' => now()]);
        }
        $snap = DB::table('ra_gbp_monthly')->where('ra_shop_id', $shop)->where('ra_branch_id', $id)->where('month', $month)->first();
        $history = DB::table('ra_gbp_monthly')->where('ra_shop_id', $shop)->where('ra_branch_id', $id)->orderByDesc('month')->limit(12)->get(['month', 'score']);
        $tips = array_slice(RaGbp::recommendations($branch, $p, $ctx, $score), 0, 3);
        return view('ra.seo.report', ['branches' => $branches, 'branch' => $branch, 'month' => $month, 'snap' => $snap,
            'metrics' => $snap ? json_decode((string) $snap->metrics, true) : null, 'history' => $history, 'tips' => $tips,
            'months' => $history->pluck('month')->push($now->format('Y-m'))->unique()->sortDesc()->values()]);
    }

    /** What the shop did on its profile this month, from POS records. */
    public static function activity(int $shop, object $branch, string $month): array
    {
        $from = CarbonImmutable::parse($month.'-01', 'Europe/London')->startOfMonth()->utc();
        $to = $from->addMonth();
        $in = fn ($q) => $q->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('decided_at', '>=', $from)->where('decided_at', '<', $to);
        $shopName = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        $nap = RaSeoListings::nap($shopName, $branch);
        $live = DB::table('ra_seo_listings')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch->id)->where('kind', 'directory')->where('status', 'live')->get();
        return [
            'profile_changes' => $in(DB::table('ra_gbp_changes'))->where('status', 'approved')->count(),
            'posts' => $in(DB::table('ra_gbp_posts'))->where('status', 'approved')->count(),
            'promotions' => $in(DB::table('ra_seo_promotions'))->where('status', 'approved')->count(),
            'media' => $in(DB::table('ra_seo_media'))->where('status', 'approved')->count(),
            'listings_live' => $live->count(),
            'listings_mismatched' => $live->filter(fn ($l) => array_filter(RaSeoListings::compare($nap, $l), fn ($i) => !str_ends_with($i, 'not recorded.')))->count(),
            'backlinks_live' => DB::table('ra_seo_listings')->where('ra_shop_id', $shop)->where('kind', 'backlink')->where('status', 'live')->count(),
            'google' => null, // part B: calls, direction requests, website clicks, searches and top search terms
        ];
    }
}
