<?php

namespace App\Http\Controllers;

use App\Services\RaLabels;
use App\Services\Website\{RaAppointments, RaWebsiteWidget as W};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, RateLimiter};
use Illuminate\Validation\ValidationException;

/** Batch 7: website widget (owner screen and public pages), appointment limits and reminders, labels. */
class RaWebsiteWidgetController extends Controller
{
    private function shopUser(Request $r, array $roles): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, $roles, true), 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    private function branchIds(object $u): array
    {
        $ids = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->pluck('id')->all();
        if ($u->ra_role !== 'owner') $ids = DB::table('ra_branch_user')->where('user_id', $u->id)->whereIn('ra_branch_id', $ids)->pluck('ra_branch_id')->all();
        return array_map('intval', $ids);
    }

    // ---- Owner: widget set-up ------------------------------------------------------------------

    public function widgets(Request $r)
    {
        abort_unless(W::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $widgets = DB::table('ra_website_widgets')->where('ra_shop_id', $u->ra_shop_id)->orderBy('id')->get()
            ->each(fn ($w) => $w->origins = json_decode($w->allowed_origins, true) ?: []);
        $branches = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->orderBy('name')->get(['id', 'name']);
        $bookings = DB::table('ra_public_repair_requests')->where('ra_shop_id', $u->ra_shop_id)->whereNotNull('ra_website_widget_id')
            ->where('created_at', '>=', now()->subDays(30))->count();
        return view('ra.website_widget.index', compact('widgets', 'branches', 'bookings'));
    }

    public function saveWidget(Request $r, ?int $widget = null)
    {
        abort_unless(W::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['name' => 'required|string|max:80', 'allowed_origins' => 'required|string|max:2000', 'ra_branch_id' => 'nullable|integer',
            'booking_enabled' => 'nullable|boolean', 'tracker_enabled' => 'nullable|boolean', 'accent' => 'nullable|string|max:7']);
        if (empty($d['booking_enabled']) && empty($d['tracker_enabled'])) throw ValidationException::withMessages(['booking_enabled' => 'Switch on booking, tracking or both.']);
        W::save((int) $u->ra_shop_id, $widget, $d, (int) $u->id);
        return redirect()->route('ra.website-widget')->with('status', 'Widget saved. Paste the code below into your website.');
    }

    public function toggleWidget(Request $r, int $widget)
    {
        abort_unless(W::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        W::setActive((int) $u->ra_shop_id, $widget, $r->boolean('active'), (int) $u->id);
        return back()->with('status', $r->boolean('active') ? 'Widget switched on.' : 'Widget paused. Websites showing it now see a short notice.');
    }

    // ---- Public widget pages (no sign-in) --------------------------------------------------------

    private function framed($response, object $w)
    {
        return $response->header('Content-Security-Policy', W::frameAncestors($w))->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer')->header('X-Content-Type-Options', 'nosniff');
    }

    public function script(string $key)
    {
        $w = W::resolve($key);
        $src = $w ? route('ra.widget.page', $key) : null;
        $js = $src === null ? '/* Repair Access widget unavailable */' : view('ra.website_widget.embed_js', ['src' => $src, 'origin' => url('/')])->render();
        return response($js, $w ? 200 : 404)->header('Content-Type', 'application/javascript; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=300')->header('X-Content-Type-Options', 'nosniff');
    }

    public function page(Request $r, string $key)
    {
        $w = W::resolve($key);
        if (!$w) return response()->view('ra.website_widget.gone', [], 404)->header('Cache-Control', 'no-store');
        $shop = DB::table('ra_shops')->where('id', $w->ra_shop_id)->first(['name']);
        $tab = in_array($r->query('tab'), ['book', 'track'], true) ? $r->query('tab') : ($w->booking_enabled ? 'book' : 'track');
        return $this->framed(response()->view('ra.website_widget.page', ['w' => $w, 'shop' => $shop, 'branches' => W::branches($w), 'tab' => $tab,
            'token' => W::formToken($w)]), $w);
    }

    public function slots(Request $r, string $key)
    {
        $w = W::resolve($key);
        abort_unless($w && $w->booking_enabled, 404);
        $d = $r->validate(['branch_id' => 'required|integer', 'date' => 'required|date_format:Y-m-d']);
        abort_unless(W::branches($w)->firstWhere('id', (int) $d['branch_id']), 404);
        $slots = app(\App\Services\RaWebsiteSettings::class)->slots((int) $w->ra_shop_id, (int) $d['branch_id'], $d['date']);
        return response()->json(['data' => array_values(array_filter($slots, fn ($s) => $s['available']))])->header('Cache-Control', 'no-store');
    }

    private function limit(Request $r, object $w, string $what, int $max): void
    {
        $k = 'ra_widget_'.$what.':'.$w->id.':'.hash('sha256', (string) $r->ip());
        if (RateLimiter::tooManyAttempts($k, $max)) throw ValidationException::withMessages(['form' => 'Too many tries. Please wait a while, or call the shop.']);
        RateLimiter::hit($k, 3600);
    }

    public function book(Request $r, string $key)
    {
        $w = W::resolve($key);
        abort_unless($w && $w->booking_enabled, 404);
        try {
            W::checkToken($w, $r->input('form_token'));
            // A hidden field people never see; automated form fillers do.
            if ((string) $r->input('website') !== '') throw ValidationException::withMessages(['form' => 'Please reload the page and try again.']);
            $d = $r->validate([
                'branch_id' => 'required|integer', 'appointment_at' => 'nullable|date',
                'customer_name' => 'required|string|max:160', 'customer_phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\s.-]{7,40}$/'],
                'customer_email' => 'nullable|email|max:200', 'device_brand' => 'required|string|max:100', 'device_model' => 'required|string|max:130',
                'issue' => 'required|string|min:10|max:3000', 'consent' => 'accepted',
            ], ['consent.accepted' => 'Please tick the box so the shop can contact you about this repair.', 'customer_phone.regex' => 'Enter a phone number.']);
            $this->limit($r, $w, 'book', (int) config('ra_website_widget.bookings_per_hour', 5));
            $booking = W::book($w, $d);
        } catch (ValidationException $e) {
            return $this->framed(response()->view('ra.website_widget.page', ['w' => $w, 'shop' => DB::table('ra_shops')->where('id', $w->ra_shop_id)->first(['name']),
                'branches' => W::branches($w), 'tab' => 'book', 'token' => W::formToken($w), 'errors' => new \Illuminate\Support\MessageBag($e->errors()),
                'old' => $r->except(['form_token', 'website'])], 422), $w);
        }
        return $this->framed(response()->view('ra.website_widget.booked', ['w' => $w, 'booking' => $booking,
            'shop' => DB::table('ra_shops')->where('id', $w->ra_shop_id)->first(['name'])]), $w);
    }

    public function track(Request $r, string $key)
    {
        $w = W::resolve($key);
        abort_unless($w && $w->tracker_enabled, 404);
        $shop = DB::table('ra_shops')->where('id', $w->ra_shop_id)->first(['name']);
        $result = null; $errors = null;
        try {
            W::checkToken($w, $r->input('form_token'));
            $d = $r->validate(['reference' => 'required|string|max:30', 'phone' => 'required|string|max:40']);
            $this->limit($r, $w, 'track', (int) config('ra_website_widget.track_tries_per_hour', 10));
            $result = W::track($w, $d['reference'], $d['phone']);
            if (!$result) $errors = new \Illuminate\Support\MessageBag(['reference' => 'We couldn\'t find a repair with that reference and phone number. Check both and try again, or call the shop.']);
        } catch (ValidationException $e) {
            $errors = new \Illuminate\Support\MessageBag($e->errors());
        }
        return $this->framed(response()->view('ra.website_widget.page', ['w' => $w, 'shop' => $shop, 'branches' => W::branches($w), 'tab' => 'track',
            'token' => W::formToken($w), 'errors' => $errors ?? new \Illuminate\Support\MessageBag(), 'result' => $result,
            'old' => $r->only(['reference'])], $errors && $errors->any() ? 422 : 200), $w);
    }

    // ---- Appointments: blocked dates, daily caps, reminders -----------------------------------

    public function appointments(Request $r)
    {
        abort_unless(RaAppointments::available(), 403);
        $u = $this->shopUser($r, ['owner', 'manager']);
        $ids = $this->branchIds($u);
        $branches = DB::table('ra_branches as b')->leftJoin('ra_branch_booking_limits as l', 'l.ra_branch_id', '=', 'b.id')
            ->where('b.ra_shop_id', $u->ra_shop_id)->whereIn('b.id', $ids)->orderBy('b.name')
            ->get(array_merge(['b.id', 'b.name', 'l.daily_cap'], \Illuminate\Support\Facades\Schema::hasColumn('ra_branches', 'hours_structured') ? ['b.hours_structured'] : []));
        $blocked = DB::table('ra_branch_blocked_dates as d')->join('ra_branches as b', 'b.id', '=', 'd.ra_branch_id')->where('d.ra_shop_id', $u->ra_shop_id)
            ->whereIn('d.ra_branch_id', $ids)->where('d.blocked_on', '>=', now(RaAppointments::TZ)->toDateString())->orderBy('d.blocked_on')
            ->get(['d.id', 'd.blocked_on', 'd.reason', 'b.name as branch']);
        $settings = RaAppointments::settings((int) $u->ra_shop_id);
        $sent = DB::table('ra_appointment_reminders')->where('ra_shop_id', $u->ra_shop_id)->where('created_at', '>=', now()->subDays(30))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        // Weekly hours come from the branch schedule (Website › Branches), the same source the booking slots use.
        $hours = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('ra_branch_hours')) {
            $settingsSvc = app(\App\Services\RaWebsiteSettings::class);
            foreach ($branches as $b) $hours[$b->id] = !empty($b->hours_structured) ? $settingsSvc->hours((int) $b->id) : null;
        }
        return view('ra.website_widget.appointments', ['branches' => $branches, 'hours' => $hours, 'blocked' => $blocked, 'settings' => $settings, 'sent' => $sent,
            'clashes' => RaAppointments::clashes((int) $u->ra_shop_id), 'isOwner' => $u->ra_role === 'owner']);
    }

    public function saveReminders(Request $r)
    {
        abort_unless(RaAppointments::available(), 403);
        $u = $this->shopUser($r, ['owner']);
        $d = $r->validate(['reminders_enabled' => 'nullable|boolean', 'reminder_hours' => 'required|integer|min:3|max:72']);
        RaAppointments::saveSettings((int) $u->ra_shop_id, (bool) ($d['reminders_enabled'] ?? false), (int) $d['reminder_hours'], (int) $u->id);
        return back()->with('status', 'Reminder settings saved.');
    }

    public function saveCap(Request $r)
    {
        abort_unless(RaAppointments::available(), 403);
        $u = $this->shopUser($r, ['owner', 'manager']);
        $d = $r->validate(['branch_id' => 'required|integer', 'daily_cap' => 'nullable|integer|min:1|max:500']);
        abort_unless(in_array((int) $d['branch_id'], $this->branchIds($u), true), 403);
        RaAppointments::saveCap((int) $u->ra_shop_id, (int) $d['branch_id'], isset($d['daily_cap']) ? (int) $d['daily_cap'] : null, (int) $u->id);
        return back()->with('status', 'Daily limit saved.');
    }

    public function block(Request $r)
    {
        abort_unless(RaAppointments::available(), 403);
        $u = $this->shopUser($r, ['owner', 'manager']);
        $d = $r->validate(['branch_id' => 'required|integer', 'blocked_on' => 'required|date_format:Y-m-d|after_or_equal:today', 'reason' => 'nullable|string|max:120']);
        abort_unless(in_array((int) $d['branch_id'], $this->branchIds($u), true), 403);
        RaAppointments::block((int) $u->ra_shop_id, (int) $d['branch_id'], $d['blocked_on'], $d['reason'] ?? null, (int) $u->id);
        return back()->with('status', 'Date closed to online bookings. Bookings already made for that day are listed below.');
    }

    public function unblock(Request $r, int $id)
    {
        abort_unless(RaAppointments::available(), 403);
        $u = $this->shopUser($r, ['owner', 'manager']);
        $row = DB::table('ra_branch_blocked_dates')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($row && in_array((int) $row->ra_branch_id, $this->branchIds($u), true), 404);
        RaAppointments::unblock((int) $u->ra_shop_id, $id, (int) $u->id);
        return back()->with('status', 'Date opened for bookings again.');
    }

    // ---- Labels ------------------------------------------------------------------------------

    public function labels(Request $r)
    {
        abort_unless(RaLabels::available(), 403);
        $u = $this->shopUser($r, ['owner', 'manager', 'staff', 'cashier']);
        $q = (string) $r->query('q', '');
        $shop = (int) $u->ra_shop_id;
        return view('ra.labels.index', ['q' => $q, 'products' => RaLabels::search($shop, $q), 'layouts' => RaLabels::layouts($shop),
            'custom' => RaLabels::customLayouts($shop), 'canSave' => RaLabels::presetsInstalled() && in_array($u->ra_role, ['owner', 'manager'], true)]);
    }

    public function printLabels(Request $r)
    {
        abort_unless(RaLabels::available(), 403);
        $u = $this->shopUser($r, ['owner', 'manager', 'staff', 'cashier']);
        $d = $r->validate(['copies' => 'nullable|array|max:200', 'copies.*' => 'nullable|integer|min:0|max:200', 'repairs' => 'nullable|string|max:500',
            'layout' => 'required|string|max:40', 'show_price' => 'nullable|boolean', 'skip' => 'nullable|integer|min:0|max:64', 'test' => 'nullable|boolean']);
        $layouts = RaLabels::layouts((int) $u->ra_shop_id);
        if (!isset($layouts[$d['layout']])) return back()->withErrors(['layout' => 'Choose a label size.']);
        if (!empty($d['test'])) {
            // Test page: sample labels only, no shop records, so size and barcode can be checked at 100% scale.
            return response()->view('ra.labels.print', ['labels' => RaLabels::testLabels(), 'layout' => $layouts[$d['layout']], 'layoutKey' => $d['layout'], 'test' => true])
                ->header('Cache-Control', 'no-store, private');
        }
        $repairs = [];
        foreach (preg_split('/[\s,]+/', strtoupper((string) ($d['repairs'] ?? ''))) as $ref) {
            if ($ref !== '' && preg_match('/^(?:RA-?R)?(\d{1,10})$/', $ref, $m)) $repairs[] = (int) $m[1];
        }
        if ($repairs) {
            $allowed = DB::table('ra_repairs')->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_branch_id', $this->branchIds($u))->whereIn('id', $repairs)->pluck('id')->all();
            $repairs = array_map('intval', $allowed);
        }
        $copies = array_filter(array_map('intval', $d['copies'] ?? []));
        $labels = RaLabels::build((int) $u->ra_shop_id, $copies, $repairs, (bool) ($d['show_price'] ?? false), (int) ($d['skip'] ?? 0));
        if (!array_filter($labels)) return back()->withErrors(['copies' => 'Choose at least one product or repair to print.']);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => 'labels.printed',
            'details' => json_encode(['labels' => count(array_filter($labels)), 'layout' => $d['layout'], 'repairs' => $repairs]), 'created_at' => now(), 'updated_at' => now()]);
        return response()->view('ra.labels.print', ['labels' => $labels, 'layout' => $layouts[$d['layout']], 'layoutKey' => $d['layout']])->header('Cache-Control', 'no-store, private');
    }

    /** Owner or manager saves a custom label size for one of the shop's printers. */
    public function saveLabelPreset(Request $r)
    {
        abort_unless(RaLabels::available() && RaLabels::presetsInstalled(), 403);
        $u = $this->shopUser($r, ['owner', 'manager']);
        $d = $r->validate(['printer' => 'required|string|max:80', 'name' => 'required|string|max:80', 'page' => 'required|in:roll,a4',
            'orientation' => 'required|in:portrait,landscape', 'w_mm' => 'required|numeric|min:10|max:300', 'h_mm' => 'required|numeric|min:10|max:300',
            'cols' => 'nullable|integer|min:1|max:10', 'rows' => 'nullable|integer|min:1|max:30', 'top_mm' => 'nullable|numeric|min:0|max:30',
            'left_mm' => 'nullable|numeric|min:0|max:30', 'gapx_mm' => 'nullable|numeric|min:0|max:20', 'gapy_mm' => 'nullable|numeric|min:0|max:20']);
        $id = RaLabels::savePreset((int) $u->ra_shop_id, $d, (int) $u->id);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => 'labels.preset_saved',
            'details' => json_encode(['preset' => $id]), 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.labels')->with('status', 'Label size saved. Print a test page to check it at 100% scale.');
    }

    public function deleteLabelPreset(Request $r, int $id)
    {
        abort_unless(RaLabels::available() && RaLabels::presetsInstalled(), 403);
        $u = $this->shopUser($r, ['owner', 'manager']);
        abort_unless(DB::table('ra_label_presets')->where('ra_shop_id', $u->ra_shop_id)->where('id', $id)->delete(), 404);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => $u->id, 'action' => 'labels.preset_deleted',
            'details' => json_encode(['preset' => $id]), 'created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('ra.labels')->with('status', 'Label size deleted.');
    }
}
