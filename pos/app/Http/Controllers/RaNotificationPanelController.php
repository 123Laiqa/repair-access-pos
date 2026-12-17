<?php

namespace App\Http\Controllers;

use App\Services\RaNotificationPanel;
use App\Support\RaSoundAlerts;
use Illuminate\Http\Request;

final class RaNotificationPanelController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless(RaNotificationPanel::available($request->user()), 404);
    }

    public function open(Request $request, int $id)
    {
        $this->guard($request);
        return redirect(RaNotificationPanel::open($request->user(), $id));
    }

    public function readAll(Request $request)
    {
        $this->guard($request);
        RaNotificationPanel::readAll($request->user());
        return back()->with('message', 'Notifications marked as read.');
    }

    public function settings(Request $request)
    {
        $this->guard($request);
        return view('ra.notifications.settings', ['prefs' => RaNotificationPanel::prefs($request->user()),
            'kinds' => RaNotificationPanel::KINDS, 'sounds' => RaSoundAlerts::available($request->user())]);
    }

    public function saveSettings(Request $request)
    {
        $this->guard($request);
        $data = $request->validate(['in_bell' => 'nullable|array', 'in_bell.*' => 'nullable|boolean']);
        RaNotificationPanel::savePrefs($request->user(), array_intersect_key($data['in_bell'] ?? [], RaNotificationPanel::KINDS));
        return redirect()->route('ra.notifications.settings')->with('message', 'Notification settings saved.');
    }
}
