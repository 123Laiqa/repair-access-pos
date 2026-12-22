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
        abort_if($edit && $edit->status === 'creating', 409, 'This campaign is still being created.');
        $kind = $edit->kind ?? (string) $r->query('kind', 'phones');
        abort_unless(isset(A::KINDS[$kind]), 404);
        $branches = $this->branches($u);
        abort_if($branches->isEmpty(), 409, 'Add a branch first.');
        $branch = $branches->firstWhere('id', $edit->ra_branch_id ?? (int) $r->query('branch')) ?? $branches->first();
        $does = array_values(array_intersect(array_keys(A::DOES), (array) $r->query('does')));
        // The first campaign starts with the plan and what this shop really does, so the ads never claim more.
        if (!$edit && $kind === 'phones' && !$does && !$r->old()) return view('ra.marketing.campaign_start', compact('branches'));
        $wordsOnly = $edit && $edit->status !== 'draft';
        $step = $wordsOnly && in_array($r->query('step'), ['repairs', 'trim', 'fix'], true) ? $r->query('step') : null;
        if ($edit) {
            $spec = json_decode($wordsOnly && !$step ? ($edit->next_spec ?: $edit->spec) : $edit->spec, true);
            $v = ['budget' => $edit->daily_pence / 100] + ($step ? A::step($step, $spec, $step === 'fix' ? array_column(array_filter(A::refused($edit), fn ($x) => $x['refused']), 'text') : []) : $spec);
        } else {
            $v = A::defaults($kind, $branch, $does ?: array_keys(A::DOES));
        }
        return view('ra.marketing.campaign_form', compact('kind', 'branches', 'branch', 'v', 'edit', 'wordsOnly', 'step') + ['k' => A::KINDS[$kind], 'ideas' => A::connection((int) $u->ra_shop_id) !== null]);
    }

    public function save(Request $r)
    {
        $u = $this->owner($r);
        $max = (int) config('ra_marketing.google_ads.max_daily_pence') / 100;
        $edit = $r->input('id') ? $this->find($u, (int) $r->input('id')) : null;
        $wordsOnly = $edit && $edit->status !== 'draft';
        abort_if($edit && $edit->status === 'creating', 409, 'This campaign is still being created.');
        $rules = ['url' => 'required|string|max:500', 'headlines' => 'required|string|max:1000', 'descriptions' => 'required|string|max:1000', 'keywords' => 'required|string|max:10000'];
        if (!$wordsOnly) $rules += ['kind' => 'required|in:'.implode(',', array_keys(A::KINDS)), 'branch_id' => 'required|integer', 'miles' => 'required|integer', 'phone' => 'required|string|max:30',
            'budget' => ['required', 'numeric', 'min:1', 'max:'.$max, 'regex:/^\d+(\.\d{1,2})?$/'], 'does' => 'nullable|array'];
        $d = $r->validate($rules, ['budget.*' => "Enter a daily budget from £1 to £$max.", 'miles.*' => 'Enter how many miles around the shop to advertise.']);
        $json = fn (array $s) => json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($wordsOnly) {
            // Area, shop and phone stay as approved; only the words, page and searches can change here.
            $old = json_decode($edit->spec, true);
            $new = A::spec($edit->kind, (object) ['name' => $old['branch'], 'address' => $old['address']['streetAddress'], 'city' => $old['address']['cityName'], 'postcode' => $old['address']['postalCode']],
                $d + ['miles' => $old['miles'], 'phone' => $old['phone'], 'does' => $old['does'] ?? []]);
            DB::table('ra_google_ads_campaigns')->where('id', $edit->id)->update(['next_spec' => $new === $old ? null : $json($new), 'updated_at' => now()]);
            return redirect()->route('ra.marketing.campaigns.show', $edit->id);
        }
        $branch = $this->branches($u)->firstWhere('id', (int) $d['branch_id']) ?? abort(404);
        $row = ['ra_branch_id' => $branch->id, 'kind' => $d['kind'], 'daily_pence' => (int) round($d['budget'] * 100), 'spec' => $json(A::spec($d['kind'], $branch, $d)), 'last_error' => null, 'updated_at' => now()];
        if ($edit) {
            abort_unless(DB::table('ra_google_ads_campaigns')->where('id', $edit->id)->where('status', 'draft')->update($row), 409, 'This campaign is already at Google.');
            $id = $edit->id;
        } else {
            abort_if(DB::table('ra_google_ads_campaigns')->where('ra_shop_id', $u->ra_shop_id)->count() >= 30, 409, 'Delete an old draft first.');
            $id = DB::table('ra_google_ads_campaigns')->insertGetId($row + ['ra_shop_id' => $u->ra_shop_id, 'status' => 'draft', 'created_by' => $u->id, 'created_at' => now()]);
        }
        return redirect()->route('ra.marketing.campaigns.show', $id);
    }

    /** Google Keyword Planner ideas for the edit form. Reads only. */
    public function ideas(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate(['keywords' => 'required|string|max:10000']);
        $conn = A::connection((int) $u->ra_shop_id);
        if (!$conn) return response()->json(['message' => 'Connect Google Ads first.'], 422);
        $have = array_values(array_filter(array_map(fn ($l) => mb_strtolower(trim($l)), preg_split('/\R/u', $d['keywords']))));
        try {
            $ideas = RaMarketing::adsClient()->ideas($conn, $have);
        } catch (\Illuminate\Http\Client\ConnectionException|RuntimeException $e) {
            return response()->json(['message' => $e instanceof RuntimeException ? $e->getMessage() : 'Google did not answer. Try again shortly.'], 422);
        }
        return response()->json(['ideas' => array_slice(array_values(array_filter($ideas, fn ($i) => $i['text'] !== '' && !in_array($i['text'], $have, true))), 0, 40)]);
    }

    public function show(Request $r, int $id)
    {
        $u = $this->owner($r);
        $live = A::live($this->find($u, $id));
        $c = $this->find($u, $id);
        return view('ra.marketing.campaign', ['c' => $c, 's' => json_decode($c->spec, true), 'k' => A::KINDS[$c->kind], 'live' => $live, 'next' => $c->next_spec ? json_decode($c->next_spec, true) : null,
            'refused' => $live && $c->google_campaign && $live['status'] !== 'REMOVED' ? A::refused($c) : [], 'connection' => A::connection((int) $u->ra_shop_id),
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
                case 'words':
                    $d = $r->validate(['print' => 'required|string', 'agree' => 'accepted'], ['agree.*' => 'Tick the box to approve these changes.']);
                    if (!hash_equals(A::fingerprint($c), $d['print'])) return $back()->withErrors(['agree' => 'This changed since you opened it. Read it again, then approve.']);
                    A::applyWords($c, (int) $u->id);
                    return $back()->with('message', 'Changed in your Google Ads account. Google now checks the new wording.');
                case 'discard':
                    DB::table('ra_google_ads_campaigns')->where('id', $id)->update(['next_spec' => null, 'updated_at' => now()]);
                    return $back()->with('message', 'Changes dropped. Nothing was sent to Google.');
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
