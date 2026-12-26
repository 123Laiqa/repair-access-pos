<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Marketing\Social\{BuyerMessages, Drafts, Facts, Ideas, Social, WatchShops, WeekPlan};
use App\Services\RaPlatformAccounts;
use App\Support\RaActiveBranch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\Rule;

/** Eva's social screens (approved 26 Dec 2026). Shops not in RA_SOCIAL_SCREENS_SHOPS get "not found". Only a person's own tap posts, sends or books. */
class RaSocialScreensController extends Controller
{
    private function person(Request $r, bool $owner = false): User
    {
        $u = $r->user(); abort_unless($u && Social::on((int) $u->ra_shop_id), 404); abort_unless(Social::for($u), 403); abort_if($owner && $u->ra_role !== 'owner', 403, 'Only the shop owner can do this.');
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);

        return $u;
    }

    // ---- Week plan ----

    public function week(Request $r)
    {
        $u = $this->person($r); $d = $r->validate(['week' => 'nullable|date_format:Y-m-d', 'post' => 'nullable|integer', 'change' => 'nullable|boolean']); $shop = (int) $u->ra_shop_id;
        $one = isset($d['post']) ? WeekPlan::find($shop, (int) $d['post']) : null; abort_if($one && $one->status === 'skipped', 404);
        $monday = WeekPlan::monday($one->day ?? $d['week'] ?? null); $posts = WeekPlan::open($u, $monday); $asked = (bool) $one;
        $one = $posts->firstWhere('id', $one->id ?? 0) ?? $posts->first(fn ($p) => in_array($p->state, ['ask', 'photo'], true)) ?? $posts->first();
        $next = $one ? $posts->first(fn ($p) => $p->id !== $one->id && $p->status === 'draft' && $p->state !== 'late' && $p->at->gt($one->at)) ?? $posts->first(fn ($p) => $p->id !== $one->id && $p->status === 'draft' && $p->state !== 'late') : null;
        $b = Facts::branch($shop); $days = []; foreach (range(0, 6) as $i) { $day = $monday->addDays($i); $days[] = ['day' => $day, 'posts' => $posts->where('day', $day->toDateString())->values(), 'shut' => Facts::closed($shop, $b, $day->toDateString()), 'gone' => $day->toDateString() < CarbonImmutable::now('Europe/London')->toDateString()]; }

        return view('ra.marketing.social.week', compact('u', 'monday', 'posts', 'one', 'next', 'days', 'asked') + ['page' => 'week', 'on' => WeekPlan::connected($shop), 'change' => (bool) ($d['change'] ?? false), 'best' => WeekPlan::bestTime($shop), 'hours' => $b && DB::table('ra_branch_hours')->where('ra_branch_id', $b->id)->exists()]);
    }

    public function weekDo(Request $r, int $id)
    {
        $d = $r->validate(['do' => 'required|in:yes,skip,undo,shorter,friendlier,picture,time', 'tiktok_who' => 'nullable|in:me']); $u = $this->person($r, in_array($d['do'], ['yes', 'undo'], true)); $shop = (int) $u->ra_shop_id; $p = WeekPlan::find($shop, $id);
        if ($d['do'] === 'yes') { if (isset($d['tiktok_who']) && $p->status === 'draft') DB::table('ra_week_posts')->where('id', $id)->update(['tiktok_who' => 'me']); WeekPlan::yes($u, $id); }
        elseif ($d['do'] === 'skip') WeekPlan::skip($u, $id); elseif ($d['do'] === 'undo') WeekPlan::undo($u, $id); else WeekPlan::quick($u, $id, $d['do']);
        if (!in_array($d['do'], ['yes', 'skip'], true)) return redirect()->route('ra.social.week', ['post' => $id])->with('message', $d['do'] === 'undo' ? 'It will not go out. You can say yes again.' : 'Changed.');
        // The next one that waits opens by itself.
        $all = WeekPlan::posts($shop, WeekPlan::monday($p->day))->filter(fn ($x) => $x->status === 'draft' && $x->state !== 'late'); $next = $all->first(fn ($x) => $x->at->gt($p->at)) ?? $all->first();

        return redirect()->route('ra.social.week', $next ? ['post' => $next->id] : ['week' => WeekPlan::monday($p->day)->toDateString()])->with('message', $d['do'] === 'yes' ? 'It goes out '.$p->at->format('D j M').', '.Facts::clock($p->time).'.' : 'Skipped.');
    }

    public function weekSave(Request $r, int $id)
    {
        $u = $this->person($r);
        $d = $r->validate(['title' => 'required|string|max:80', 'words' => 'required|string|max:1500', 'day' => 'required|date_format:Y-m-d', 'time' => 'required|date_format:H:i', 'targets' => 'required|array|min:1', 'targets.*' => [Rule::in(array_keys(WeekPlan::GOES_TO))], 'big' => 'nullable|string|max:40', 'mid' => 'nullable|string|max:60', 'low' => 'nullable|string|max:60', 'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:12288'], ['targets.required' => 'Choose where it goes.', 'words.required' => 'Write the words first.', 'photo.max' => 'That photo is too big. Use one under 12 MB.']);
        WeekPlan::change($u, $id, $d, $r->file('photo'));

        return redirect()->route('ra.social.week', ['post' => $id])->with('message', 'Saved. It still needs a yes.');
    }

    /** Just the photo, straight from the phone's camera. */
    public function weekPhoto(Request $r, int $id)
    {
        $u = $this->person($r); $r->validate(['photo' => 'required|file|mimes:jpg,jpeg,png,webp|max:12288'], ['photo.required' => 'Choose a photo first.', 'photo.max' => 'That photo is too big. Use one under 12 MB.']); $p = WeekPlan::find((int) $u->ra_shop_id, $id);
        WeekPlan::change($u, $id, ['title' => $p->title, 'words' => $p->words, 'day' => $p->day, 'time' => $p->time, 'targets' => $p->targets], $r->file('photo'));

        return redirect()->route('ra.social.week', ['post' => $id])->with('message', 'Your photo is on it. It still needs a yes.');
    }

    public function weekAdd(Request $r)
    {
        $u = $this->person($r); $d = $r->validate(['key' => 'nullable|string|max:80', 'change' => 'nullable|boolean']); $id = WeekPlan::add($u, $d['key'] ?? null);

        return redirect()->route('ra.social.week', ['post' => $id] + (empty($d['key']) || !empty($d['change']) ? ['change' => 1] : []))->with('message', empty($d['key']) ? 'Write your post, then save it.' : 'It is in your week. It still needs a yes.');
    }

    public function picture(Request $r, int $id)
    {
        $u = $this->person($r); $p = WeekPlan::find((int) $u->ra_shop_id, $id); $j = $p->ra_design_job_id ? DB::table('ra_design_jobs')->where('ra_shop_id', $u->ra_shop_id)->where('id', $p->ra_design_job_id)->first() : null;
        abort_unless($j && str_starts_with((string) $j->result_mime, 'image/') && Storage::disk('local')->exists($j->result_path), 404);

        return response(Storage::disk('local')->get($j->result_path), 200, ['Content-Type' => $j->result_mime, 'Cache-Control' => 'private, max-age=600', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ---- Post ideas and the shops behind them ----

    public function ideas(Request $r)
    {
        $u = $this->person($r); $shop = (int) $u->ra_shop_id; $d = $r->validate(['idea' => 'nullable|string|max:80']); $ideas = collect(Ideas::three($shop)); $one = $ideas->firstWhere('key', $d['idea'] ?? null);
        if (!$one && isset($d['idea']) && ($x = Drafts::make($shop, $d['idea']))) $one = ['key' => $d['idea'], 'from' => str_starts_with($d['idea'], 'seen') ? 'seen' : 'own', 'why' => '', 'draft' => $x];

        return view('ra.marketing.social.ideas', compact('u', 'ideas') + ['page' => 'ideas', 'one' => $one ?? $ideas->first(), 'picked' => (bool) $one, 'list' => WatchShops::list($shop)]);
    }

    public function ideaPass(Request $r)
    {
        $u = $this->person($r); Ideas::pass($u, $r->validate(['key' => 'required|string|max:80'])['key']);

        return redirect()->route('ra.social.ideas')->with('message', 'Eva will not suggest that one again.');
    }

    public function watch(Request $r)
    {
        $u = $this->person($r); $d = $r->validate(['shop' => 'nullable|integer', 'on' => 'nullable|in:instagram,facebook,tiktok', 'all' => 'nullable|boolean', 'add' => 'nullable|boolean']); $list = WatchShops::list((int) $u->ra_shop_id); $one = isset($d['shop']) ? $list->firstWhere('id', (int) $d['shop']) : null; abort_if(isset($d['shop']) && !$one, 404);

        return view('ra.marketing.social.watch', compact('u', 'list') + ['page' => 'ideas', 'one' => $one ?? $list->first(), 'picked' => (bool) $one, 'on' => $d['on'] ?? null, 'all' => (bool) ($d['all'] ?? false), 'topic' => ($one ?? $list->first())?->figures['best']['topic'] ?? null]);
    }

    public function watchAdd(Request $r)
    {
        $u = $this->person($r); $d = $r->validate(['link' => 'required|string|max:300', 'name' => 'nullable|string|max:100', 'town' => 'nullable|string|max:80'], ['link.required' => 'Paste a link to its page.']);

        return redirect()->route('ra.social.watch', ['shop' => WatchShops::add($u, $d['link'], $d['name'] ?? null, $d['town'] ?? null)])->with('message', 'It is on your list.');
    }

    public function watchDo(Request $r, int $id)
    {
        $u = $this->person($r); $d = $r->validate(['do' => 'required|in:remove,link', 'link' => 'required_if:do,link|nullable|string|max:300']);
        if ($d['do'] === 'link') { WatchShops::complete($u, $id, $d['link']); return redirect()->route('ra.social.watch', ['shop' => $id])->with('message', 'Saved.'); }
        WatchShops::remove($u, $id);

        return redirect()->route('ra.social.watch')->with('message', 'It is off your list. Other shops keep theirs.');
    }

    // ---- Buyer messages ----

    public function buyers(Request $r)
    {
        $u = $this->person($r); $d = $r->validate(['who' => 'nullable|integer', 'all' => 'nullable|boolean', 'book' => 'nullable|boolean', 'services' => 'nullable']); $list = BuyerMessages::list($u); $id = $d['who'] ?? $list->first()?->id; $one = $id ? BuyerMessages::find($u, (int) $id) : null; $facts = $one ? BuyerMessages::facts($u, $one) : null;

        return view('ra.marketing.social.buyers', compact('u', 'list', 'one', 'facts') + ['page' => 'buyers', 'picked' => isset($d['who']), 'all' => (bool) ($d['all'] ?? false), 'book' => $one && !$one->ra_repair_id && !empty($d['book']), 'draft' => $one ? BuyerMessages::draft($one, $facts) : '', 'branches' => RaActiveBranch::allowed($u),
            'services' => $one && !empty($d['book']) ? DB::table('ra_repair_services')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->where('ask_quote', 0)->where('price_pence', '>', 0)->when($facts['service'], fn ($q) => $q->orderByRaw('CASE WHEN device_model = ? THEN 0 ELSE 1 END', [$facts['service']->device_model]))->orderBy('device_brand')->orderBy('device_model')->orderBy('repair_name')->limit(1500)->get() : collect()]);
    }

    public function buyerDo(Request $r, int $id)
    {
        $u = $this->person($r); $d = $r->validate(['do' => 'required|in:reply,move', 'reply' => 'required_if:do,reply|nullable|string|max:1000', 'label' => ['required_if:do,move', 'nullable', Rule::in(array_keys(BuyerMessages::LABELS))]], ['reply.required_if' => 'Write the reply first.']);
        if ($d['do'] === 'move') { BuyerMessages::move($u, $id, $d['label']); return redirect()->route('ra.social.buyers')->with('message', 'Moved to '.BuyerMessages::LABELS[$d['label']][0].'.'); }
        BuyerMessages::reply($u, $id, $d['reply']);

        return redirect()->route('ra.social.buyers')->with('message', 'Your reply is sent.');
    }

    public function buyerBook(Request $r, int $id)
    {
        $u = $this->person($r);
        $d = $r->validate(['key' => 'required|uuid', 'service' => 'required|integer|min:1', 'name' => 'required|string|max:160', 'phone' => 'nullable|string|max:40', 'day' => 'nullable|date_format:Y-m-d', 'time' => 'nullable|required_with:day|date_format:H:i', 'branch' => 'required|integer'], ['service.required' => 'Choose the repair.', 'name.required' => 'Type their name.', 'time.required_with' => 'Choose a time too.']);
        $job = BuyerMessages::book($r, $u, $id, $d + ['phone' => null, 'day' => null, 'time' => null]);

        return redirect()->route('ra.repairs.show', $job)->with('message', 'Booked. The job is linked to their message.');
    }

    // ---- Super Admin, Research: Shops to watch ----

    private function admin(Request $r): int
    {
        abort_unless(config('ra_social_screens.watch_admin') && \Illuminate\Support\Facades\Schema::hasTable('ra_watch_shops'), 404); $u = $r->user(); abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);

        return (int) $u->id;
    }

    public function admins(Request $r)
    {
        $this->admin($r); $d = $r->validate(['show' => 'nullable|in:new,kept,rejected']); $all = WatchShops::admin();

        return view('ra.marketing.social.admin', ['all' => $all, 'show' => $d['show'] ?? ($all->contains('status', 'new') ? 'new' : ($all->contains('status', 'kept') ? 'kept' : 'new')), 's' => WatchShops::settings(), 'reads' => WatchShops::canRead(), 'key' => WatchShops::searchReady(), 'slot' => fn ($f) => RaPlatformAccounts::get(WatchShops::SLOT, $f)]);
    }

    public function adminAdd(Request $r)
    {
        $by = $this->admin($r); $d = $r->validate(['name' => 'nullable|string|max:100', 'town' => 'nullable|string|max:80', 'facebook' => 'nullable|string|max:300', 'instagram' => 'nullable|string|max:300', 'tiktok' => 'nullable|string|max:300', 'website' => 'nullable|string|max:300', 'example' => 'nullable|boolean']);
        WatchShops::adminAdd($by, $d);

        return redirect()->route('ra.admin.watch', ['show' => 'new'])->with('message', 'Added under New to check. Tap Keep to put it on every shop\'s list.');
    }

    public function adminDo(Request $r, int $id)
    {
        $by = $this->admin($r); $d = $r->validate(['do' => 'required|in:kept,rejected,new,link', 'reason' => 'nullable|string|max:12', 'link' => 'required_if:do,link|nullable|string|max:300']);
        $d['do'] === 'link' ? WatchShops::complete(null, $id, $d['link'], true) : WatchShops::decide($by, $id, $d['do'], $d['reason'] ?? null);

        return back()->with('message', ['kept' => 'Kept. Every shop has it now.', 'rejected' => 'Rejected. It will not be suggested again.', 'new' => 'Back under New to check.', 'link' => 'Saved.'][$d['do']]);
    }

    public function adminSettings(Request $r)
    {
        $by = $this->admin($r); $d = $r->validate(['do' => 'required|in:looks,search,test', 'kind' => 'required_if:do,looks|nullable|string|max:60', 'where' => 'required_if:do,looks|nullable|string|max:60', 'followers' => 'required_if:do,looks|nullable|integer|min:0|max:10000000', 'posts' => 'required_if:do,looks|nullable|integer|min:0|max:50', 'search_on' => 'nullable|boolean', 'limit' => 'required_if:do,search|nullable|integer|min:1|max:5000']);
        if ($d['do'] === 'looks') WatchShops::saveSettings($by, ['looks_for' => json_encode(['kind' => trim($d['kind']), 'where' => trim($d['where']), 'followers' => (int) $d['followers'], 'posts' => (int) $d['posts']])]);
        elseif ($d['do'] === 'test') return back()->with('message', 'It works: '.WatchShops::testSearch().' links came back. That was one search.');
        else {
            if (!empty($d['search_on']) && !WatchShops::searchReady()) return back()->withErrors(['search' => 'Add the address and the key first.']);
            WatchShops::saveSettings($by, ['search_on' => !empty($d['search_on']), 'search_limit' => (int) $d['limit']]);
        }

        return back()->with('message', 'Saved.');
    }
}
