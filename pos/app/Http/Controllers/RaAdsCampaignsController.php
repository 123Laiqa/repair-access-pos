<?php

namespace App\Http\Controllers;

use App\Services\Marketing\RaAdsCampaigns as A;
use App\Services\RaMarketing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Marketing Studio → Google Ads campaigns. Owner only, and only while RA_GOOGLE_ADS_CAMPAIGNS is on. */
final class RaAdsCampaignsController extends Controller
{
    private function owner(Request $r): object
    {
        abort_unless(A::on(), 404);
        $u = RaSeoSettingsController::admin($r);
        abort_unless($u->ra_role === 'owner' && !$u->ra_support_grant_id, 403, 'Only the shop owner can run ads.');
        return $u;
    }

    private function find(object $u, int $id): object
    {
        return DB::table('ra_google_ads_campaigns')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->first() ?? abort(404);
    }

    private function branches(object $u)
    {
        return DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->orderBy('id')->get();
    }

    public function index(Request $r)
    {
        $u = $this->owner($r);
        return view('ra.marketing.campaigns', ['kinds' => A::KINDS, 'connection' => A::connection((int) $u->ra_shop_id), 'test' => RaMarketing::adsClient()->name() !== 'google',
            'campaigns' => DB::table('ra_google_ads_campaigns')->where('ra_shop_id', $u->ra_shop_id)->orderBy('id')->get()]);
    }

    public function form(Request $r)
    {
        $u = $this->owner($r);
        $edit = $r->query('edit') ? $this->find($u, (int) $r->query('edit')) : null;
        abort_if($edit && $edit->status !== 'draft', 409, 'This campaign is already at Google.');
        $kind = $edit->kind ?? (string) $r->query('kind', 'phones');
        abort_unless(isset(A::KINDS[$kind]), 404);
        $branches = $this->branches($u);
        abort_if($branches->isEmpty(), 409, 'Add a branch first.');
        $branch = $branches->firstWhere('id', $edit->ra_branch_id ?? (int) $r->query('branch')) ?? $branches->first();
        $v = $edit ? ['budget' => $edit->daily_pence / 100] + json_decode($edit->spec, true) : A::defaults($kind, $branch);
        return view('ra.marketing.campaign_form', compact('kind', 'branches', 'branch', 'v', 'edit') + ['k' => A::KINDS[$kind], 'max' => (int) config('ra_marketing.google_ads.max_daily_pence')]);
    }

    public function save(Request $r)
    {
        $u = $this->owner($r);
        $max = (int) config('ra_marketing.google_ads.max_daily_pence') / 100;
        $d = $r->validate(['id' => 'nullable|integer', 'kind' => 'required|in:'.implode(',', array_keys(A::KINDS)), 'branch_id' => 'required|integer', 'miles' => 'required|integer',
            'budget' => ['required', 'numeric', 'min:1', 'max:'.$max, 'regex:/^\d+(\.\d{1,2})?$/'], 'url' => 'required|string|max:500', 'phone' => 'required|string|max:30',
            'headlines' => 'required|string|max:1000', 'descriptions' => 'required|string|max:1000', 'keywords' => 'required|string|max:5000'],
            ['budget.*' => "Enter a daily budget from £1 to £$max.", 'miles.*' => 'Enter how many miles around the shop to advertise.']);
        $branch = $this->branches($u)->firstWhere('id', (int) $d['branch_id']) ?? abort(404);
        $row = ['ra_branch_id' => $branch->id, 'kind' => $d['kind'], 'daily_pence' => (int) round($d['budget'] * 100), 'spec' => json_encode(A::spec($d['kind'], $branch, $d), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'last_error' => null, 'updated_at' => now()];
        if (!empty($d['id'])) {
            $c = $this->find($u, (int) $d['id']);
            abort_unless(DB::table('ra_google_ads_campaigns')->where('id', $c->id)->where('status', 'draft')->update($row), 409, 'This campaign is already at Google.');
            $id = $c->id;
        } else {
            abort_if(DB::table('ra_google_ads_campaigns')->where('ra_shop_id', $u->ra_shop_id)->count() >= 30, 409, 'Delete an old draft first.');
            $id = DB::table('ra_google_ads_campaigns')->insertGetId($row + ['ra_shop_id' => $u->ra_shop_id, 'status' => 'draft', 'created_by' => $u->id, 'created_at' => now()]);
        }
        return redirect()->route('ra.marketing.campaigns.show', $id);
    }

    public function show(Request $r, int $id)
    {
        $u = $this->owner($r);
        $live = A::live($this->find($u, $id));
        $c = $this->find($u, $id);
        return view('ra.marketing.campaign', ['c' => $c, 's' => json_decode($c->spec, true), 'k' => A::KINDS[$c->kind], 'live' => $live, 'connection' => A::connection((int) $u->ra_shop_id),
            'print' => A::fingerprint($c), 'max' => (int) config('ra_marketing.google_ads.max_daily_pence'), 'test' => RaMarketing::adsClient()->name() !== 'google']);
    }

    public function act(Request $r, int $id, string $action)
    {
        $u = $this->owner($r);
        $c = $this->find($u, $id);
        $back = fn () => redirect()->route('ra.marketing.campaigns.show', $id);
        if ($action === 'delete') {
            abort_unless(DB::table('ra_google_ads_campaigns')->where('id', $id)->where('status', 'draft')->delete(), 409, 'Only a draft can be deleted here.');
            return redirect()->route('ra.marketing.campaigns')->with('message', 'Draft deleted.');
        }
        try {
            switch ($action) {
                case 'approve':
                    $d = $r->validate(['print' => 'required|string', 'agree' => 'accepted'], ['agree.*' => 'Tick the box to approve this campaign.']);
                    if (!hash_equals(A::fingerprint($c), $d['print'])) return $back()->withErrors(['agree' => 'This campaign changed since you opened it. Read it again, then approve.']);
                    A::create($c, (int) $u->id);
                    return $back()->with('message', 'Created in your Google Ads account and paused. Nothing is spent until you press Start.');
                case 'start':
                    $d = $r->validate(['daily' => 'required|integer']);
                    if ((int) $d['daily'] !== (int) $c->daily_pence) return $back()->withErrors(['agree' => 'The budget changed since you opened this page. Check it, then press Start.']);
                    A::setRunning($c, (int) $u->id, true);
                    return $back()->with('message', 'Started. Google checks each ad before it shows, which can take a day or so.');
                case 'pause':
                    A::setRunning($c, (int) $u->id, false);
                    return $back()->with('message', 'Paused. This campaign has stopped spending.');
                default:
                    $max = (int) config('ra_marketing.google_ads.max_daily_pence') / 100;
                    $d = $r->validate(['from' => 'required|integer', 'budget' => ['required', 'numeric', 'min:1', 'max:'.$max, 'regex:/^\d+(\.\d{1,2})?$/']], ['budget.*' => "Enter a daily budget from £1 to £$max. To stop spending, press Pause."]);
                    if ((int) $d['from'] !== (int) $c->daily_pence) return $back()->withErrors(['budget' => 'The budget changed since you opened this page. Check it and try again.']);
                    A::setBudget($c, (int) $u->id, (int) round($d['budget'] * 100));
                    return $back()->with('message', 'Daily budget is now £'.number_format($d['budget'], 2).'.');
            }
        } catch (RuntimeException $e) {
            if (get_class($e) !== RuntimeException::class) throw $e; // validation and HTTP errors keep their own handling
            return $back()->withErrors(['google' => $e->getMessage()]);
        }
    }
}
