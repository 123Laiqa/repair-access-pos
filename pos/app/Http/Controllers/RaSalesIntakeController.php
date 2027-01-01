<?php

namespace App\Http\Controllers;

use App\Services\RaSalesIntake;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class RaSalesIntakeController extends Controller
{
    private function guard(Request $r): void
    {
        $host = (string) config('ra_sales_intake.host');
        abort_unless(RaSalesIntake::enabled() && $host !== '' && $r->getHost() === $host && ($r->isSecure() || app()->environment('testing')), 404);
    }

    public function form(Request $r)
    {
        $this->guard($r);
        $kind = $r->query('kind') === 'demo' ? 'demo' : 'enquiry';
        $r->session()->put('sales_intake', ['id' => (string) Str::uuid(), 'time' => now()->timestamp, 'kind' => $kind]);
        return response()->view('ra.site.sales-intake', ['kind' => $kind])->header('Cache-Control', 'no-store, private');
    }

    public function submit(Request $r)
    {
        $this->guard($r);
        $nonce = $r->session()->get('sales_intake');
        abort_unless($nonce && now()->timestamp - $nonce['time'] >= 2 && now()->timestamp - $nonce['time'] <= 1800, 422, 'Please reopen the form.');
        $d = $r->validate(['business' => 'required|string|max:160', 'contact' => 'required|string|max:100', 'email' => 'required|email:rfc|max:190',
            'phone' => 'nullable|string|max:40|regex:/^[+0-9 ()-]+$/D', 'message' => 'required|string|max:1500', 'website' => 'nullable|max:0']);
        unset($d['website']);
        $d['email'] = mb_strtolower($d['email']);
        $key = 'ra-sales-email:'.hash_hmac('sha256', $d['email'], (string) config('app.key'));
        if (RateLimiter::tooManyAttempts($key, 3)) abort(429);
        RateLimiter::hit($key, 3600);
        try { RaSalesIntake::queue($nonce['id'], $nonce['kind'], $d); }
        catch (\Throwable) { abort(503, 'We could not save the request. Please try again later.'); }
        $r->session()->forget('sales_intake');
        return redirect()->route('ra.sales.intake.received');
    }

    public function received(Request $r)
    {
        $this->guard($r);
        return response()->view('ra.site.sales-intake-received')->header('Cache-Control', 'no-store, private');
    }
}
