<?php

namespace App\Http\Controllers;

use App\Services\Email\RaEmailDesigns as E;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Settings > Customer emails: design and colour per email, live preview, test send to your own address. Owner only. */
final class RaEmailDesignsController extends Controller
{
    private function owner(Request $r): int
    {
        abort_unless(E::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_status === 'active' && $u->ra_shop_id && $u->ra_role === 'owner' && !$u->ra_support_grant_id, 403);
        abort_unless(DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return (int) $u->ra_shop_id;
    }

    private function key(string $key): string
    {
        abort_unless(E::exists($key), 404);
        return $key;
    }

    public function index(Request $r)
    {
        $shop = $this->owner($r);
        return view('ra.email-designs.index', ['groups' => E::groups(), 'settings' => E::settings($shop), 'designs' => E::available(), 'brand' => E::brandColor($shop)]);
    }

    public function edit(Request $r, string $key)
    {
        $shop = $this->owner($r);
        $key = $this->key($key);
        return view('ra.email-designs.edit', ['key' => $key, 'template' => E::templates()[$key], 'setting' => E::setting($shop, $key),
            'designs' => E::available(), 'brand' => E::brandColor($shop), 'swatches' => E::SWATCHES]);
    }

    /** The real view with sample data and the shop's own logo, colour and contact details. */
    public function preview(Request $r, string $key)
    {
        $shop = $this->owner($r);
        $key = $this->key($key);
        $design = (string) $r->query('design', '');
        $color = (string) $r->query('color', '');
        try { $color = E::normaliseColor($color); } catch (Throwable) { $color = null; }
        $out = E::render($shop, $key, [], isset(E::available()[$design]) ? $design : null, $color, true);
        return response($out['html'])->header('Content-Type', 'text/html; charset=UTF-8')->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('Cache-Control', 'no-store')->header('Content-Security-Policy', "default-src 'none'; img-src https: data: 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'");
    }

    public function save(Request $r, string $key)
    {
        $shop = $this->owner($r);
        $key = $this->key($key);
        $d = $r->validate(['design' => 'required|string', 'color_mode' => 'required|in:brand,custom', 'color' => 'nullable|string|max:7', 'enabled' => 'nullable|boolean']);
        E::save($shop, (int) $r->user()->id, $key, $d['design'], $d['color_mode'] === 'custom' ? ($d['color'] ?? null) : null, $r->boolean('enabled'));
        return redirect()->route('ra.email-designs.edit', $key)->with('message', 'Saved. '.E::templates()[$key]['name'].' uses the '.E::DESIGNS[$d['design']].' design.');
    }

    public function reset(Request $r, string $key)
    {
        $shop = $this->owner($r);
        E::reset($shop, (int) $r->user()->id, $this->key($key));
        return redirect()->route('ra.email-designs.edit', $key)->with('message', 'This email is back to the default design and colour.');
    }

    public function applyAll(Request $r)
    {
        $shop = $this->owner($r);
        $d = $r->validate(['design' => 'required|string', 'confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm.']);
        E::applyToAll($shop, (int) $r->user()->id, $d['design']);
        return redirect()->route('ra.email-designs.index')->with('message', 'All 30 emails now use the '.E::DESIGNS[$d['design']].' design. Colours and on/off choices are kept.');
    }

    public function resetAll(Request $r)
    {
        $shop = $this->owner($r);
        $r->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Tick the box to confirm.']);
        E::reset($shop, (int) $r->user()->id);
        return redirect()->route('ra.email-designs.index')->with('message', 'All emails are back to the defaults.');
    }

    /** Sends sample data to the signed-in owner's own address only: never to a customer. */
    public function test(Request $r, string $key)
    {
        $shop = $this->owner($r);
        $key = $this->key($key);
        $d = $r->validate(['design' => 'nullable|string', 'color' => 'nullable|string|max:7']);
        try { $color = E::normaliseColor($d['color'] ?? null); } catch (Throwable) { $color = null; }
        $out = E::render($shop, $key, [], $d['design'] ?? null, $color, true);
        $to = (string) $r->user()->email;
        try {
            Mail::html($out['html'], fn ($m) => $m->to($to)->subject('[Test] '.$out['subject']));
        } catch (Throwable $e) {
            Log::warning('email design test send failed', ['shop' => $shop, 'template' => $key, 'error' => class_basename($e)]);
            return back()->withErrors(['test' => 'The test email could not be sent. Check your email settings and try again.']);
        }
        DB::table('ra_audit_logs')->insert(['actor_id' => $r->user()->id, 'ra_shop_id' => $shop, 'action' => 'email_designs.test_sent',
            'details' => json_encode(['template' => $key]), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', 'Test email sent to '.$to.' with sample details.');
    }

    public function admin(Request $r)
    {
        $this->superAdmin($r);
        $counts = DB::table('ra_shop_email_settings')->selectRaw('design, count(*) as n')->groupBy('design')->pluck('n', 'design');
        $shops = DB::table('ra_shop_email_settings')->distinct()->count('ra_shop_id');
        return view('ra.email-designs.admin', ['designs' => E::DESIGNS, 'counts' => $counts, 'blocked' => E::blocked(), 'shops' => $shops]);
    }

    public function adminBlock(Request $r)
    {
        $admin = $this->superAdmin($r);
        $d = $r->validate(['design' => 'required|in:'.implode(',', array_keys(E::DESIGNS)), 'off' => 'required|boolean']);
        if ($d['design'] === 'classic' && $r->boolean('off')) return back()->withErrors(['design' => 'Classic is the fallback design and stays on.']);
        $r->boolean('off')
            ? DB::table('ra_email_design_blocks')->insertOrIgnore(['design' => $d['design'], 'blocked_by' => $admin, 'created_at' => now(), 'updated_at' => now()])
            : DB::table('ra_email_design_blocks')->where('design', $d['design'])->delete();
        DB::table('ra_audit_logs')->insert(['actor_id' => $admin, 'ra_shop_id' => null, 'action' => 'email_designs.design_'.($r->boolean('off') ? 'off' : 'on'),
            'details' => json_encode(['design' => $d['design']]), 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('message', E::DESIGNS[$d['design']].($r->boolean('off') ? ' is switched off for every shop; emails using it fall back to Classic.' : ' is available again.'));
    }

    private function superAdmin(Request $r): int
    {
        abort_unless(E::enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return (int) $u->id;
    }
}
