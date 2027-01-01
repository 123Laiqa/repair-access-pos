<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RaGbpApi;
use App\Services\Marketing\Screens\{ChannelData, ChannelPages, JobChannels, Listings, Screens, StaffReminders as Reminders};
use App\Support\RaActiveBranch;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule, ValidationException};

/** The marketing screens (approved 25 Dec 2026) and the answers staff give. Shops not in RA_MARKETING_SCREENS_SHOPS get "not found". */
class RaMarketingScreensController extends Controller
{
    private function person(Request $r, bool $owner = false): User
    {
        $u = $r->user();
        abort_unless($u && Screens::on((int) $u->ra_shop_id), 404);
        abort_unless(Screens::for($u), 403);
        abort_if(\App\Services\RaMarketing::adsOn() && !\App\Services\Marketing\AdsShopLink::canView($u), 403, 'Shop-wide Ads reports require access to every branch.');
        abort_if($owner && $u->ra_role !== 'owner', 403, 'Only the shop owner can do this.');
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    /** @return array{0:string, 1:string, 2:list<int>, 3:\Illuminate\Support\Collection, 4:?int} from, to, branch ids, all branches, chosen branch */
    private function period(Request $r, User $u): array
    {
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'branch' => 'nullable|integer']);
        $today = CarbonImmutable::now('Europe/London');
        $to = min($d['to'] ?? $today->toDateString(), $today->toDateString());
        $from = $d['from'] ?? CarbonImmutable::parse($to)->subDays(29)->toDateString();
        if ($from > $to) [$from, $to] = [$to, $from];
        $from = max($from, CarbonImmutable::parse($to)->subDays(365)->toDateString());
        $all = RaActiveBranch::allowed($u); $one = isset($d['branch']) ? (int) $d['branch'] : null;
        abort_if($one && !$all->contains('id', $one), 403, 'Branch access denied.');
        return [$from, $to, $one ? [$one] : $all->pluck('id')->map(fn ($i) => (int) $i)->all(), $all, $one];
    }

    public function summary(Request $r)
    {
        $u = $this->person($r); $shop = (int) $u->ra_shop_id;
        [$from, $to, $branches, $all, $one] = $this->period($r, $u);
        $sum = Screens::summary($shop, $branches, $from, $to);
        $told = $u->ra_role === 'owner' ? Reminders::told($shop) : collect();
        return view('ra.marketing.screens.summary', compact('u', 'from', 'to', 'all', 'one', 'sum', 'told') + ['page' => 'summary', 'weeks' => Screens::weeks($shop, $branches), 'needs' => Screens::needsYes($u),
            'posts' => Screens::posts($shop, $branches), 'budget' => Screens::budget($shop, $from, $to), 'giveaway' => Screens::giveaway($shop), 'tip' => Screens::tip($sum, $told)]);
    }

    /** The jobs behind one channel's figures. */
    public function jobs(Request $r, string $channel)
    {
        $u = $this->person($r);
        abort_unless(isset(Screens::CHANNELS[$channel]) || in_array($channel, ['google', 'bing'], true), 404);
        [$from, $to, $branches, $all, $one] = $this->period($r, $u);
        $jobs = JobChannels::jobs((int) $u->ra_shop_id, $branches, $from, $to, $channel);
        $spent = Screens::reported((int) $u->ra_shop_id, $channel, $from, $to)['spent'];
        return view('ra.marketing.screens.jobs', compact('u', 'from', 'to', 'all', 'one', 'channel', 'jobs', 'spent') + ['page' => 'summary', 'sum' => JobChannels::sum($jobs, (int) $spent)]);
    }

    // ---- Business listings: the table, then one place at a time ----

    /** One channel's own page. */
    public function channel(Request $r, string $channel)
    {
        $u = $this->person($r);
        abort_unless(in_array($channel, Screens::BUILT, true), 404);
        if ($channel === 'listings') return $this->listings($r, $u);
        [$from, $to, $branches, $all, $one] = $this->period($r, $u);
        return view('ra.marketing.screens.channel', compact('u', 'from', 'to', 'all', 'one', 'channel') + ['page' => $channel, 'd' => ChannelPages::build($u, $channel, $branches, $from, $to)]);
    }

    /** The owner's answer under a Google review. It goes out only from this button. */
    public function answerReview(Request $r)
    {
        $u = $this->person($r, true); $shop = (int) $u->ra_shop_id;
        $d = $r->validate(['branch' => 'required|integer', 'review' => ['required', 'regex:/^[A-Za-z0-9_-]{5,200}$/D'], 'text' => 'required|string|max:1000'], ['text.required' => 'Write your answer first.']);
        $p = ChannelData::places($shop, [(int) $d['branch']])->first(); abort_unless($p && $p->google_account, 404);
        abort_unless(collect(ChannelData::reviews($shop, [(int) $d['branch']])['reviews'] ?? [])->contains('id', $d['review']), 404);
        try { $problem = RaGbpApi::answerReview($shop, $p->google_account, $p->google_location, $d['review'], trim($d['text'])); } catch (\RuntimeException $e) { $problem = $e->getMessage(); }
        ChannelData::forgetReviews($shop, $p);
        if ($problem) return back()->withInput()->withErrors(['text' => $problem]);
        $this->log($u, 'marketing.review_answered', ['review' => $d['review'], 'branch' => (int) $d['branch']]);
        return back()->with('message', 'Your answer is on Google.');
    }

    // ---- The shop's own list of groups and local pages ----

    public function addPlace(Request $r)
    {
        $u = $this->person($r); $shop = (int) $u->ra_shop_id;
        $d = $r->validate(['kind' => 'required|in:group,follow', 'name' => 'required|string|max:80', 'url' => 'required|string|max:255', 'note' => 'nullable|string|max:80']);
        $site = $d['kind'] === 'group' ? 'facebook.com' : 'instagram.com'; $url = preg_match('#^https?://#i', trim($d['url'])) ? trim($d['url']) : 'https://'.trim($d['url']); $x = parse_url($url) ?: []; $host = strtolower($x['host'] ?? '');
        if (!in_array($host, [$site, "www.$site", "m.$site"], true) || isset($x['user']) || strlen(trim($x['path'] ?? '', '/')) < 1) throw ValidationException::withMessages(['url' => "Paste the page's own link from $site."]);
        if (DB::table('ra_marketing_places')->where('ra_shop_id', $shop)->count() >= 120) throw ValidationException::withMessages(['url' => 'Your list is full. Remove one first.']);
        DB::table('ra_marketing_places')->updateOrInsert(['ra_shop_id' => $shop, 'kind' => $d['kind'], 'url' => "https://www.$site".rtrim($x['path'], '/')], ['name' => trim($d['name']), 'note' => $d['note'] ?? null, 'created_by' => $u->id, 'updated_at' => now()]);
        return back()->with('message', 'Added.');
    }

    /** Opened: remember when. Remove: take it off the list. */
    public function changePlace(Request $r, int $id)
    {
        $u = $this->person($r); $say = $r->validate(['say' => 'required|in:opened,remove'])['say'];
        $q = DB::table('ra_marketing_places')->where('ra_shop_id', $u->ra_shop_id)->where('id', $id); abort_unless($q->exists(), 404);
        $say === 'remove' ? $q->delete() : $q->update(['last_at' => now(), 'updated_at' => now()]);
        return $r->expectsJson() ? response()->json(['ok' => true]) : back()->with('message', 'Removed.');
    }

    /** @return array{0:\Illuminate\Support\Collection, 1:object} the branches this person may see, and the one chosen */
    private function place(Request $r, User $u): array
    {
        $r->validate(['branch' => 'nullable|integer']);
        $all = RaGbpController::branchesFor($u, (int) $u->ra_shop_id); abort_if($all->isEmpty(), 403, 'No branch to manage.');
        $id = (int) ($r->input('branch') ?: $all->keys()->first()); abort_unless($all->has($id), 403, 'Branch access denied.');
        return [$all, $all[$id]];
    }

    private function listings(Request $r, User $u)
    {
        [$all, $branch] = $this->place($r, $u); $tab = $r->query('tab') === 'local' ? 'local' : 'national'; $sort = in_array($r->query('sort'), ['name', 'listed'], true) ? $r->query('sort') : '';
        return view('ra.marketing.screens.listings', compact('all', 'branch', 'tab', 'sort') + ['page' => 'listings', 'town' => Listings::town($branch), 'rows' => Listings::rows((int) $u->ra_shop_id, $branch, $tab, $sort),
            'counts' => ['national' => count(Listings::sites('national', $branch)), 'local' => count(Listings::sites('local', $branch))]]);
    }

    public function listing(Request $r, string $tab, string $site)
    {
        $u = $this->person($r); [$all, $branch] = $this->place($r, $u);
        [$rows, $one, $next] = Listings::walk((int) $u->ra_shop_id, $branch, $tab, $site);
        return view('ra.marketing.screens.listing', compact('all', 'branch', 'tab') + ['page' => 'listings', 'site' => $one, 'n' => $one->place + 1, 'of' => $rows->count(), 'next' => $next,
            'back' => $this->table($all, $branch, $tab), 'details' => Listings::details((int) $u->ra_shop_id, $branch, RaSeoSettingsController::hosts((int) $u->ra_shop_id))]);
    }

    public function saveListing(Request $r, string $tab, string $site)
    {
        $u = $this->person($r); [$all, $branch] = $this->place($r, $u);
        $d = $r->validate(['say' => ['required', Rule::in(array_keys(Listings::SAY))], 'phone' => ['nullable', 'string', 'max:30', Rule::requiredIf($r->input('say') === 'wrong' && !$r->filled('address'))], 'address' => 'nullable|string|max:255'],
            ['phone.required' => 'Type the phone number or the address that is wrong there.']);
        [$rows, $one, $next] = Listings::walk((int) $u->ra_shop_id, $branch, $tab, $site);
        Listings::save((int) $u->ra_shop_id, (int) $u->id, $branch, $tab, $site, $d['say'], $d);
        return redirect($next ? route('ra.marketing.listing', ['tab' => $tab, 'site' => $next->key] + ($all->count() > 1 ? ['branch' => $branch->id] : [])) : $this->table($all, $branch, $tab))->with('message', 'Saved for '.$one->name.'.');
    }

    private function table($all, object $branch, string $tab): string
    {
        return route('ra.marketing.screens.channel', ['channel' => 'listings'] + ($tab === 'local' ? ['tab' => 'local'] : []) + ($all->count() > 1 ? ['branch' => $branch->id] : []));
    }

    // ---- Staff answers: anyone at the counter, for jobs they can open ----

    public function answer(Request $r)
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && Screens::on((int) $u->ra_shop_id) && in_array($u->ra_role, ['owner', 'manager', 'cashier', 'staff', 'technician'], true), 404);
        $d = $r->validate(['item' => ['required', 'regex:/^(call|message|source|cost):\d{1,18}$/D'], 'say' => ['required', Rule::in(['job', 'no_job', 'nobody', 'found', 'cost'])], 'repair' => 'required_if:say,job|nullable|integer',
            'found' => ['required_if:say,found', 'nullable', Rule::in(array_keys(JobChannels::ANSWERS))], 'cost' => ['required_if:say,cost', 'nullable', 'regex:/^\d{1,6}(\.\d{1,2})?$/']], ['cost.regex' => 'Type the cost in pounds, like 31 or 31.50. Type 0 if you used no parts.']);
        [$kind, $id] = explode(':', $d['item']); $id = (int) $id; $branches = Reminders::branches($u);
        $job = function (int $id) use ($u, $branches) {
            $x = DB::table('ra_repairs')->where('ra_shop_id', $u->ra_shop_id)->where('id', $id)->whereIn('ra_branch_id', $branches)->first();
            abort_unless($x && ($u->ra_role !== 'technician' || (int) $x->assigned_to === (int) $u->id), 404);
            return $x;
        };
        $fits = ['call' => ['job', 'no_job', 'nobody'], 'message' => ['job', 'no_job', 'nobody'], 'source' => ['found'], 'cost' => ['cost']][$kind];
        if (!in_array($d['say'], $fits, true)) throw ValidationException::withMessages(['say' => 'That answer does not fit.']);
        if ($kind === 'call' || $kind === 'message') {
            $q = DB::table('ra_marketing_contacts')->where('ra_shop_id', $u->ra_shop_id)->where('kind', $kind)->where('id', $id)->where(fn ($q) => $q->whereNull('ra_branch_id')->orWhereIn('ra_branch_id', $branches));
            $c = \App\Services\Marketing\AdsShopLink::scopeContacts($q, (int) $u->ra_shop_id, $branches)->first();
            abort_unless($c, 404);
            if ($d['say'] === 'job') JobChannels::match($c, $job((int) $d['repair']), (int) $u->id);
            else DB::table('ra_marketing_contacts')->where('id', $id)->whereNull('outcome')->update(['outcome' => $d['say'], 'answered_by' => $u->id, 'answered_at' => now(), 'updated_at' => now()]);
        } elseif ($kind === 'source') {
            $x = $job($id);
            if (!DB::table('ra_repair_channels')->where('ra_repair_id', $id)->whereNotNull('channel')->exists()) JobChannels::set($x, $d['found'], 'asked', (int) $u->id);
        } else JobChannels::setCost($job($id), (int) round(((float) $d['cost']) * 100), (int) $u->id);
        if ($r->expectsJson()) return response()->json(['html' => Reminders::html()])->header('Cache-Control', 'no-store, private');
        return back()->with('message', 'Saved.');
    }

    // ---- The owner's list and rules ----

    public function waiting(Request $r)
    {
        $u = $this->person($r, true);
        $items = Reminders::told((int) $u->ra_shop_id);
        return view('ra.marketing.screens.waiting', ['u' => $u, 'items' => $items, 'page' => 'reminders', 'branches' => Reminders::branches($u), 'match' => $r->boolean('match')]);
    }

    public function decide(Request $r)
    {
        $u = $this->person($r, true); $shop = (int) $u->ra_shop_id;
        $say = $r->validate(['say' => 'required|in:again,leave', 'items' => 'required|array|max:200', 'items.*' => ['required', 'regex:/^(call|message|source|cost|listings):[\d-]{1,18}$/D']]);
        $q = DB::table('ra_marketing_reminders')->where('ra_shop_id', $shop)->whereNotNull('told_at')->whereIn('item', $say['items']);
        $n = $q->update($say['say'] === 'again' ? ['times' => 0, 'last_at' => null, 'told_at' => null, 'updated_at' => now()] : ['left_out_at' => now(), 'updated_at' => now()]);
        $this->log($u, 'marketing.reminders_'.($say['say'] === 'again' ? 'restarted' : 'left_out'), ['items' => $say['items']]);
        return redirect()->route('ra.marketing.reminders')->with('message', $say['say'] === 'again' ? 'Your staff will be reminded again.' : "$n left out. They won't count in your marketing profit.");
    }

    public function reminders(Request $r)
    {
        $u = $this->person($r, true); $shop = (int) $u->ra_shop_id;
        return view('ra.marketing.screens.reminders', ['u' => $u, 'page' => 'reminders', 'rules' => Reminders::rules($shop), 'people' => Reminders::people($shop), 'week' => Reminders::week($shop), 'told' => Reminders::told($shop)]);
    }

    public function saveRules(Request $r)
    {
        $u = $this->person($r, true); $shop = (int) $u->ra_shop_id; $old = Reminders::rules($shop);
        $d = $r->validate(['first' => ['required', Rule::in(array_keys(Reminders::FIRST))], 'every' => ['required', Rule::in(array_keys(Reminders::EVERY))], 'after' => ['required', Rule::in(array_keys(Reminders::AFTER))],
            'people' => 'nullable|array', 'people.*' => 'integer', 'topics' => 'nullable|array', 'topics.*' => [Rule::in(array_keys(Reminders::TOPICS))]]);
        $on = array_map('intval', $d['people'] ?? []);
        $new = ['is_on' => $r->boolean('is_on'), 'people' => json_encode(Reminders::people($shop)->mapWithKeys(fn ($p) => [$p->id => in_array((int) $p->id, $on, true)])->all(), JSON_FORCE_OBJECT), 'topics' => json_encode(array_map(fn ($k) => in_array($k, $d['topics'] ?? [], true), array_combine($k = array_keys(Reminders::TOPICS), $k))),
            'first_minutes' => $d['first'], 'every_minutes' => $d['every'], 'tell_after' => $d['after'], 'tell_phone' => $r->boolean('tell_phone'), 'tell_pos' => $r->boolean('tell_pos'), 'aloud' => $r->boolean('aloud'), 'suggest' => $r->boolean('suggest')];
        // Switched back on: what happened while it was off is not chased.
        DB::table('ra_marketing_rules')->where('ra_shop_id', $shop)->update($new + (!$old->is_on && $new['is_on'] ? ['started_at' => now()] : []) + ['updated_at' => now()]);
        $this->log($u, 'marketing.reminder_rules_saved', $new);
        return redirect()->route('ra.marketing.reminders')->with('message', 'Saved.');
    }

    /** Eva's weekly suggestion while reminders are off: on, not now, or stop suggesting. */
    public function suggestion(Request $r)
    {
        $u = $this->person($r, true);
        $say = $r->validate(['say' => 'required|in:on,later,stop'])['say'];
        DB::table('ra_marketing_rules')->where('ra_shop_id', $u->ra_shop_id)->where('is_on', false)->update(['on' => ['is_on' => true, 'started_at' => now()], 'later' => ['suggested_on' => now('Europe/London')->toDateString()], 'stop' => ['suggest' => false]][$say] + ['updated_at' => now()]);
        $this->log($u, 'marketing.reminder_suggestion', ['say' => $say]);
        return back()->with('message', ['on' => 'Staff reminders are on again.', 'later' => "OK. I'll ask again next Friday.", 'stop' => "OK, I've stopped. Staff reminders stay off, and I won't suggest it again."][$say]);
    }

    private function log(User $u, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
