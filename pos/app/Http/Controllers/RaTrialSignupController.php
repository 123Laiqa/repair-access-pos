<?php

namespace App\Http\Controllers;

use App\Services\RaTrialSignup;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Public Repair Access website and the free-trial signup. Every route is 404 while the flag is off. */
class RaTrialSignupController extends Controller
{
    private const SESSION = 'ra_trial_signup';

    public function __construct(private RaTrialSignup $trial) {}

    /** Only on the platform's own address: never on a shop's storefront domain, and on the staff portal host only
     *  for the signup paths when RA_TRIAL_ON_STAFF_HOST is on (the marketing pages stay with the static sales site). */
    private function on(): void
    {
        $r = request();
        abort_unless(RaTrialSignup::enabled()
            && $r->attributes->get(\App\Support\RaDedicatedStorefront::CUSTOMER) !== true
            && ($r->attributes->get(\App\Support\RaPortalHosts::REQUEST_KEY) === null
                || $r->attributes->get(\App\Support\RaPortalHosts::TRIAL_KEY) === true), 404);
    }

    private function common(): array
    {
        $pence = (int) config('ra_trial.monthly_pence', 2000);
        return ['price' => '£'.rtrim(rtrim(number_format($pence / 100, 2), '0'), '.'), 'pricePence' => $pence,
            'firstCharge' => RaTrialSignup::firstChargeOn(), 'testMode' => (bool) config('ra_trial.show_test_links'),
            // Brief 14 Dec (03:39): exact collection date, the service period it pays for and the cancellation terms, before signup.
            'adv' => RaTrialSignup::advance() ? RaTrialSignup::advanceDates() : null];
    }

    public function home() { $this->on(); return view('ra.site.home', $this->common()); }
    public function features() { $this->on(); return view('ra.site.features', $this->common()); }
    public function pricing() { $this->on(); return view('ra.site.pricing', $this->common()); }
    public function demo() { $this->on(); return view('ra.site.demo', $this->common()); }

    public function form()
    {
        $this->on();
        if (Auth::check()) return redirect()->route('ra.home');
        return view('ra.site.signup', $this->common());
    }

    public function submit(Request $r)
    {
        $this->on();
        $d = $r->validate([
            'shop_name' => 'required|string|max:160', 'owner_name' => 'required|string|max:100',
            'email' => 'required|email|max:255', 'phone' => 'nullable|string|max:40',
            'business_mode' => 'required|in:retail,trade,both', 'trade_focus' => 'nullable|in:parts,devices', 'slug' => 'required|string|max:40',
            'password' => 'required|string|min:12|confirmed', 'terms' => 'accepted',
            'company_number' => 'nullable|string|max:20', 'postcode' => 'nullable|string|max:12',
            'domain' => 'nullable|string|max:190', 'domain_choice' => 'nullable|in:existing,new',
        ], ['terms.accepted' => 'Please accept the trial terms to continue.']);
        if (filled($d['domain'] ?? null) && \App\Services\RaHostingAutoSetup::installed()) {
            // Root domains only (yourshop.co.uk). Subdomains such as demo. or pos. are made by the system and are never taken at signup.
            $dom = \App\Services\RaHostingAutoSetup::normaliseDomain($d['domain']);
            if (!$dom) throw \Illuminate\Validation\ValidationException::withMessages(['domain' => 'Enter a domain like yourshop.co.uk.']);
            if (!\App\Services\RaHostingAutoSetup::isRootDomain($dom)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['domain' => 'Enter your main domain, like yourshop.co.uk, not a subdomain like demo.yourshop.co.uk.']);
            }
        }
        if (($d['domain_choice'] ?? 'existing') === 'new') {
            // Buying a domain is offered only while eNom is switched on and verified; otherwise the option is not shown.
            if (!\App\Services\Domains\RaEnom::signupOpen()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['domain' => 'Buying a new domain is not available yet. Enter a domain you already have, or leave it blank.']);
            }
            if (!\App\Services\RaHostingAutoSetup::normaliseDomain($d['domain'] ?? null)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['domain' => 'Enter the domain you want, like yourshop.co.uk.']);
            }
        }
        $out = $this->trial->start($d);
        $r->session()->put(self::SESSION, $out['signup']->public_id);
        return redirect()->route('ra.trial.sent')->with('ra_trial_test_link', config('ra_trial.show_test_links') ? $out['verify_url'] : null);
    }

    public function checkSlug(Request $r)
    {
        $this->on();
        $slug = RaTrialSignup::normaliseSlug((string) $r->query('slug', ''));
        $problem = RaTrialSignup::slugProblem($slug);
        return response()->json(['slug' => $slug, 'ok' => $problem === null, 'message' => $problem]);
    }

    public function sent(Request $r)
    {
        $this->on();
        $signup = $this->current($r);
        return view('ra.site.sent', $this->common() + ['signup' => $signup, 'testLink' => session('ra_trial_test_link')]);
    }

    public function verify(Request $r, string $token)
    {
        $this->on();
        $signup = $this->trial->verify($token);
        if (!$signup) return redirect()->route('ra.trial.form')->withErrors(['email' => 'That link has expired or was already replaced. Please start again with the same email.']);
        if ($signup->status === 'provisioned') return redirect()->route('ra.login')->with('message', 'Your shop is ready. Please sign in.');
        $r->session()->put(self::SESSION, $signup->public_id);
        // Listed as Paid offline in Super Admin: no card step, the shop is created now.
        if (\App\Services\RaPaidOffline::matchFor($signup)) return $this->paidOffline($r, $signup);
        // Keep it free (Super Admin): no card step, the shop is created now.
        if (\App\Services\RaKeepFree::on() && ($done = $this->trial->provisionKeepFree($signup)) && $done->status === 'provisioned') return $this->signedIn($r, $done);
        return redirect()->route('ra.trial.payment', ['signup' => $signup->public_id]);
    }

    private function paidOffline(Request $r, object $signup)
    {
        $done = $this->trial->provisionPaidOffline($signup);
        if (!$done || $done->status !== 'provisioned') {
            return redirect()->route('ra.trial.payment', ['signup' => $signup->public_id]);
        }
        return $this->signedIn($r, $done);
    }

    private function signedIn(Request $r, object $done)
    {
        $r->session()->forget(self::SESSION);
        $user = User::find($done->user_id);
        if (Auth::check() && Auth::id() !== $user?->id) Auth::logout();
        if ($user && !Auth::check()) {
            Auth::login($user);
            $r->session()->regenerate();
        }
        return redirect()->route('ra.trial.welcome');
    }

    public function payment(Request $r, string $signup)
    {
        $this->on();
        $s = $this->owned($r, $signup);
        if ($s->status === 'provisioned') return redirect()->route('ra.login')->with('message', 'Your shop is ready. Please sign in.');
        if ($s->status === 'pending_verification') return redirect()->route('ra.trial.sent');
        if (\App\Services\RaPaidOffline::matchFor($s)) {
            $done = $this->trial->provisionPaidOffline($s);
            if ($done && $done->status === 'provisioned') return $this->signedIn($r, $done);
        }
        if (\App\Services\RaKeepFree::on() && ($done = $this->trial->provisionKeepFree($s)) && $done->status === 'provisioned') return $this->signedIn($r, $done);
        return view('ra.site.payment', $this->common() + ['signup' => $s, 'gateway' => $this->trial->gateway()->name()]);
    }

    public function startPayment(Request $r, string $signup)
    {
        $this->on();
        $s = $this->owned($r, $signup);
        if ($s->status === 'provisioned') return redirect()->route('ra.login');
        $d = $r->validate(['charge_terms' => 'accepted', 'terms_start' => 'nullable|date_format:Y-m-d'],
            ['charge_terms.accepted' => 'Please confirm you understand when the first payment is taken.']);
        if (\App\Services\RaDirectDebit::enabled() && \Illuminate\Support\Facades\Schema::hasColumn('ra_trial_signups', 'billing_method')) {
            $method = $r->input('billing_method') === 'card' ? 'card' : 'direct_debit';
            \Illuminate\Support\Facades\DB::table('ra_trial_signups')->where('id', $s->id)->update(['billing_method' => $method]);
        }
        $url = $this->trial->startPayment($s, route('ra.trial.return', ['signup' => $s->public_id]), route('ra.trial.payment', ['signup' => $s->public_id]),
            $d['terms_start'] ?? null);
        return redirect()->away($url);
    }

    public function simulated(Request $r, string $signup)
    {
        $this->on();
        $s = $this->owned($r, $signup);
        abort_unless($s->payment_gateway === 'simulated' && $s->payment_ref === (string) $r->query('ref'), 404);
        return view('ra.site.simulated_card', $this->common() + ['signup' => $s, 'ref' => $s->payment_ref]);
    }

    public function simulatedSubmit(Request $r, string $signup)
    {
        $this->on();
        $s = $this->owned($r, $signup);
        $d = $r->validate(['ref' => 'required|string|max:120', 'card' => 'required|string|max:32', 'expiry' => 'required|string|max:7', 'cvc' => 'required|string|max:4']);
        $this->trial->completeSimulatedCard($s, $d['ref'], $d['card']);
        return redirect()->route('ra.trial.return', ['signup' => $s->public_id, 'ref' => $d['ref']]);
    }

    /** Return from the provider. Opening it twice, or after a webhook, still gives one shop. */
    public function return(Request $r, string $signup)
    {
        $this->on();
        $s = $this->owned($r, $signup);
        $done = $this->trial->confirmAndProvision($s->public_id, (string) $r->query('ref', (string) $s->payment_ref));
        if (!$done || $done->status !== 'provisioned') {
            return redirect()->route('ra.trial.payment', ['signup' => $s->public_id])->withErrors(['payment' => 'We could not confirm your payment method yet. Please try again.']);
        }
        return $this->signedIn($r, $done);
    }

    public function welcome(Request $r)
    {
        $this->on();
        $u = $r->user();
        $plan = DB::table('ra_shop_plans')->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($u->ra_role === 'owner' && $plan, 404);
        $hosting = \App\Services\RaHostingAutoSetup::installed()
            ? DB::table('ra_hosting_setups')->where('ra_shop_id', $u->ra_shop_id)->orderByDesc('id')->first() : null;
        return view('ra.site.welcome', $this->common() + ['plan' => $plan, 'shop' => DB::table('ra_shops')->find($u->ra_shop_id), 'hosting' => $hosting,
            'mfaNeeded' => $u->mfaRequired() && !$u->hasMfa()]);
    }

    /** The signup this browser started or verified; anything else is not found. */
    private function owned(Request $r, string $publicId): object
    {
        abort_unless(is_string($r->session()->get(self::SESSION)) && hash_equals($r->session()->get(self::SESSION), $publicId), 404);
        $s = DB::table('ra_trial_signups')->where('public_id', $publicId)->first();
        abort_unless($s, 404);
        return $s;
    }

    private function current(Request $r): ?object
    {
        $id = $r->session()->get(self::SESSION);
        return is_string($id) ? DB::table('ra_trial_signups')->where('public_id', $id)->first() : null;
    }
}
