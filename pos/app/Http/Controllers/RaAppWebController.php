<?php

namespace App\Http\Controllers;

use App\Services\{RaAppWeb, RaMobileStaff};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The POS's own pages inside the phone app. See RaAppWeb. */
class RaAppWebController extends Controller
{
    private function phone(Request $r): array
    {
        abort_unless(config('ra_mobile_staff.enabled'), 404);
        [$u, $s] = app(RaMobileStaff::class)->authenticate($r->bearerToken());
        if (!$u) return [null, null, response()->json($s[1], $s[0])->header('Cache-Control', 'no-store')];
        abort_unless(RaAppWeb::for($u), 404);
        Auth::setUser($u);
        return [$u, $s, null];
    }

    public function pages(Request $r)
    {
        [$u, , $error] = $this->phone($r);
        return $error ?? response()->json(['pages' => RaAppWeb::pages($u)])->header('Cache-Control', 'no-store');
    }

    public function pass(Request $r)
    {
        [$u, $s, $error] = $this->phone($r);
        if ($error) return $error;
        $to = RaAppWeb::path($r->validate(['to' => 'required|string|max:500'])['to']);
        abort_unless($to, 422, 'That page does not open in the app.');
        return response()->json(['open' => route('ra.app.open', [], false), 'header' => RaAppWeb::HEADER, 'pass' => RaAppWeb::pass($u, $s, $to)])->header('Cache-Control', 'no-store');
    }

    public function open(Request $r)
    {
        $to = RaAppWeb::redeem($r);
        return $to ? response('', 302, ['Location' => $to, 'Cache-Control' => 'no-store']) : response()->view('ra.app_ended', [], 401)->header('Cache-Control', 'no-store');
    }
}
