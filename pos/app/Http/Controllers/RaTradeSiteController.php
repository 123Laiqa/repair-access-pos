<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Phones\{Invoices, PhoneTrade};
use App\Services\RaWebsiteLive;
use App\Services\TradeSite\{Buyers, GoLive, Orders, Pictures, TradeSite, Visitor};
use App\Support\RaDedicatedStorefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, RateLimiter};
use Illuminate\Validation\Rules\Password;

/** The trade website itself, on the shop's own address. Every answer is worked out from who is signed in, at the server. */
final class RaTradeSiteController extends Controller
{
    private function site(Request $r): object
    {
        abort_unless($r->attributes->get(RaDedicatedStorefront::CUSTOMER) === true, 404);
        return TradeSite::here() ?? abort(404);
    }

    public function page(Request $r)
    {
        $site = $this->site($r);
        $design = TradeSite::test() ? 1 : (int) $site->live_design;
        $nonce = base64_encode(random_bytes(24));
        return response()->view('ra.trade-site.page', ['site' => $site, 'name' => TradeSite::name($site), 'state' => TradeSite::state($site, Visitor::from($r, $site)), 'design' => $design, 'nonce' => $nonce, 'v' => Pictures::version(), 'csrf' => $r->session()->token()])
            ->header('X-Content-Type-Options', 'nosniff')->header('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->header('Content-Security-Policy', "default-src 'self'; script-src 'nonce-$nonce'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
    }

    public function asset(Request $r, string $name)
    {
        $f = Pictures::file($this->site($r), $name) ?? abort(404);
        return response()->file($f[0], ['Content-Type' => $f[1], 'Cache-Control' => 'public, max-age=604800', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function state(Request $r)
    {
        $site = $this->site($r);
        return $this->now($r, $site);
    }

    /** The page after a change: a fresh look at everything, and the token for the next one. */
    private function now(Request $r, object $site, array $more = [])
    {
        return response()->json($more + ['state' => TradeSite::state(TradeSite::forWeb((int) $site->web_shop_id), Visitor::from($r, $site)), 'csrf' => $r->session()->token()]);
    }

    private function slow(string $key, int $max, int $seconds): void
    {
        if (RateLimiter::tooManyAttempts($key, $max)) PhoneTrade::no('Too many tries. Please wait '.max(1, (int) ceil(RateLimiter::availableIn($key) / 60)).' minutes and try again.', 'email');
        RateLimiter::hit($key, $seconds);
    }

    // ---------------------------------------------------------------- shops

    public function apply(Request $r)
    {
        $site = $this->site($r);
        $d = $r->validate(['biz' => 'required|string|max:160', 'co' => 'nullable|string|max:40', 'vat' => 'nullable|string|max:40', 'name' => 'required|string|max:120', 'tel' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\s-]{8,40}$/'], 'email' => 'required|email|max:190', 'addr' => 'required|string|max:500', 'note' => 'nullable|string|max:1000',
            'password' => ['required', 'string', 'max:200', Password::min(10)]], ['tel.regex' => 'Type a phone number.', 'password.min' => 'Use at least 10 characters for your password.']);
        $this->slow('trade-site-apply:'.$site->id.':'.$r->ip(), 6, 3600);
        Visitor::enter($r, $site, Buyers::apply($site, $d));
        return $this->now($r, $site);
    }

    public function signIn(Request $r)
    {
        $site = $this->site($r);
        $d = $r->validate(['email' => 'required|string|max:190', 'password' => 'required|string|max:200']);
        $mine = 'trade-site-in:'.$site->id.':'.sha1(Buyers::email($d['email']));
        $this->slow('trade-site-in:'.$site->id.':'.$r->ip(), 30, 900);
        $this->slow($mine, 8, 900);
        $b = Buyers::check($site, $d['email'], $d['password']) ?? PhoneTrade::no('That email and password do not match an account here.', 'email');
        RateLimiter::clear($mine);
        Visitor::enter($r, $site, $b);
        return $this->now($r, $site);
    }

    public function signOut(Request $r)
    {
        $site = $this->site($r);
        Visitor::leave($r);
        return $this->now($r, $site);
    }

    public function password(Request $r)
    {
        $site = $this->site($r);
        $d = $r->validate(['token' => 'required|string|size:48', 'password' => ['required', 'string', 'max:200', Password::min(10)]], ['password.min' => 'Use at least 10 characters for your password.']);
        $this->slow('trade-site-reset:'.$site->id.':'.$r->ip(), 10, 900);
        Visitor::enter($r, $site, Buyers::reset($site, $d['token'], $d['password']));
        return $this->now($r, $site);
    }

    public function hold(Request $r)
    {
        $site = $this->site($r);
        $b = Visitor::from($r, $site)->needApproved();
        $d = $r->validate(['basket' => 'required|array|min:1|max:200', 'basket.*' => 'integer|min:0|max:1000']);
        return $this->now($r, $site, ['until' => Orders::hold($site, $b, $d['basket'])->getTimestamp() * 1000]);
    }

    public function order(Request $r)
    {
        $site = $this->site($r);
        $b = Visitor::from($r, $site)->needApproved();
        $d = $r->validate(['key' => 'required|uuid', 'basket' => 'required|array|min:1|max:200', 'basket.*' => 'integer|min:0|max:1000', 'ship' => 'required|string|max:20', 'pay' => 'required|string|max:20', 'po' => 'nullable|string|max:60', 'total' => 'required|integer|min:1']);
        $o = Orders::place($site, $b, $d);
        return $this->now($r, $site, ['order' => (int) $o->id]);
    }

    public function received(Request $r, int $id)
    {
        $site = $this->site($r);
        Orders::received($site, Visitor::from($r, $site)->needApproved(), $id);
        return $this->now($r, $site);
    }

    public function cancel(Request $r, int $id)
    {
        $site = $this->site($r);
        Orders::cancel($site, Visitor::from($r, $site)->needApproved(), $id);
        return $this->now($r, $site);
    }

    public function invoice(Request $r, int $id)
    {
        $site = $this->site($r);
        $sales = Orders::sales($site, Visitor::from($r, $site)->needApproved(), $id);
        $n = max(1, min(count($sales), (int) $r->query('n', 1)));
        return response(Invoices::pdf((int) $site->stock_shop_id, $sales[$n - 1]))->withHeaders(['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="invoice-'.strtolower(Orders::ref($id)).($n > 1 ? '-'.$n : '').'.pdf"', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** The phones of an order with their IMEIs, with the headings "Stock in" reads, so the shop can add them to its own POS. */
    public function imeis(Request $r, int $id)
    {
        $site = $this->site($r);
        $sales = Orders::sales($site, Visitor::from($r, $site)->needApproved(), $id);
        $rows = [['Type', 'Make', 'Model', 'Capacity', 'Grade', 'Colour', 'IMEI', 'Purchase price']];
        foreach (DB::table('ra_sale_lines as l')->join('ra_serial_units as u', 'u.id', '=', 'l.ra_serial_unit_id')->leftJoin('ra_phone_products as k', 'k.ra_product_id', '=', 'l.ra_product_id')->whereIn('l.ra_sale_id', $sales)->orderBy('l.id')->get(['k.*', 'u.serial', 'l.unit_pence']) as $x)
            $rows[] = [$x->type, $x->make, $x->model, $x->capacity, $x->grade, $x->colour, $x->serial, number_format($x->unit_pence / 100, 2, '.', '')];
        $f = fopen('php://temp', 'r+');
        foreach ($rows as $row) fputcsv($f, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v, $row), ',', '"', '');
        rewind($f);
        return response("\xEF\xBB\xBF".stream_get_contents($f))->withHeaders(['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="phones-'.strtolower(Orders::ref($id)).'.csv"', 'X-Content-Type-Options' => 'nosniff']);
    }

    // ---------------------------------------------------------------- the owner

    /** The owner comes from the POS with a ticket that works once, for two minutes. */
    public function owner(Request $r)
    {
        $site = $this->site($r);
        $t = (string) $r->query('t');
        $k = preg_match('/^[A-Za-z0-9]{48}$/D', $t) ? DB::table('ra_trade_site_tickets')->where('ra_trade_site_id', $site->id)->where('hash', hash('sha256', $t))->where('until', '>', now())->whereNull('used_at')->first() : null;
        $u = $k && DB::table('ra_trade_site_tickets')->where('id', $k->id)->whereNull('used_at')->update(['used_at' => now()]) ? User::find($k->user_id) : null;
        if (!TradeSite::owns($site, $u)) return redirect(TradeSite::posUrl($site, '/pos/phones/trade-website/open'));
        Visitor::enterOwner($r, $site, $u);
        return redirect($r->getSchemeAndHttpHost().($r->query('to') === 'shop' && TradeSite::test() ? '/' : '/trade').($r->query('to') === 'settings' ? '#setup' : ''));
    }

    public function setting(Request $r)
    {
        $site = $this->site($r);
        $u = Visitor::from($r, $site)->needOwner();
        $d = $r->validate(['what' => 'required|string|max:30', 'value' => 'nullable|string|max:300']);
        TradeSite::change($site, (int) $u->id, $d['what'], (string) ($d['value'] ?? ''));
        return $this->now($r, $site);
    }

    public function price(Request $r)
    {
        $site = $this->site($r);
        $u = Visitor::from($r, $site)->needOwner();
        $d = $r->validate(['key' => 'required_without:all|string|max:40', 'price' => 'nullable|string|max:20', 'show' => 'nullable|boolean', 'all' => 'nullable|boolean']);
        if (!empty($d['all'])) TradeSite::posPrices($site, (int) $u->id);
        else TradeSite::price($site, (int) $u->id, $d['key'], $r->has('price') ? (string) ($d['price'] ?? '') : null, isset($d['show']) ? !$d['show'] : null);
        return $this->now($r, $site);
    }

    public function logo(Request $r)
    {
        $site = $this->site($r);
        $u = Visitor::from($r, $site)->needOwner();
        $r->validate(['logo' => 'required|file|max:1024'], ['logo.max' => 'Use a picture under 1 MB.']);
        TradeSite::logo($site, (int) $u->id, $r->file('logo'));
        return $this->now($r, $site);
    }

    /** The second "yes". The page names the address first and sends back the one the owner agreed to. */
    public function live(Request $r)
    {
        $site = $this->site($r);
        $u = Visitor::from($r, $site)->needOwner();
        $d = $r->validate(['what' => 'required|in:trade,retail,off', 'design' => 'nullable|integer|in:1,2', 'domain' => 'required|string|max:190', 'yes' => 'accepted']);
        abort_unless(hash_equals((string) RaWebsiteLive::domain((int) $site->web_shop_id), $d['domain']), 422, 'The address has changed. Reload the page and try again.');
        $this->slow('trade-site-live:'.$site->id, 10, 3600);
        $say = match ($d['what']) {
            'trade' => GoLive::go($site, (int) $u->id, (int) ($d['design'] ?? 0)),
            'off' => GoLive::off($site, (int) $u->id),
            'retail' => TradeSite::test() ? RaWebsiteLive::go((int) $site->web_shop_id, (int) $u->id) : abort(404),
        };
        return $this->now($r, $site, ['say' => $say]);
    }

    /** For the shop's retail website: the "Trade website" button, and the owner's own bar on the test address. */
    public static function retailScript(Request $r, int $shop, string $nonce): string
    {
        $site = TradeSite::here();
        if (!$site || (int) $site->web_shop_id !== $shop) return '';
        $v = Visitor::from($r, $site);
        $own = $v->owner && TradeSite::test() ? ['name' => TradeSite::name($site), 'domain' => RaWebsiteLive::domain($shop), 'live' => RaWebsiteLive::state($shop)['connected'], 'csrf' => $r->session()->token()] : null;
        return view('ra.trade-site.retail', ['nonce' => $nonce, 'own' => $own])->render();
    }
}
