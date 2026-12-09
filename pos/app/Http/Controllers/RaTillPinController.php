<?php

namespace App\Http\Controllers;

use App\Services\RaDesktopDevices;
use Illuminate\Http\Request;

/** Account > Till PIN: a member of staff sets their own offline till PIN while online (Q-DSK-4). */
class RaTillPinController extends Controller
{
    public function __construct(private RaDesktopDevices $devices) {}

    private function user(Request $r)
    {
        abort_unless($this->devices->enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, config('ra_desktop_devices.pin_roles'), true), 403);
        return $u;
    }

    public function edit(Request $r)
    {
        $u = $this->user($r);
        return view('ra.till-pin.edit', ['pin' => $this->devices->hasPin($u), 'hours' => $this->devices->offlineHours((int) $u->ra_shop_id)]);
    }

    public function update(Request $r)
    {
        $u = $this->user($r);
        $d = $r->validate(['pin' => 'required|string', 'pin_confirmation' => 'required|same:pin', 'password' => 'required|string|max:200'],
            ['pin_confirmation.same' => 'The two PINs do not match.']);
        $this->devices->setPin($u, $d['pin'], $d['password']);
        return redirect()->route('ra.till_pin.edit')->with('message', 'Till PIN saved. Each till picks it up the next time it connects.');
    }

    public function clear(Request $r, int $userId)
    {
        abort_unless($this->devices->enabled(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active', 403);
        $this->devices->clearPin($u, $userId);
        return back()->with('message', 'Till PIN cleared. That person can no longer sign in offline until they set a new one.');
    }
}
