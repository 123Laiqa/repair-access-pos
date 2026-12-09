<?php

namespace App\Http\Controllers;

use App\Services\RaDesktopDevices;
use Illuminate\Http\Request;

/** The desktop till itself: no session, bearer device credential, JSON only. */
class RaDesktopDeviceApiController extends Controller
{
    public function __construct(private RaDesktopDevices $devices) {}

    private function json(array $body, int $status = 200)
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }

    private function device(Request $r): array
    {
        abort_unless($this->devices->enabled(), 404);
        $device = $this->devices->authenticate($r->bearerToken());
        if (!$device) return [null, $this->json(['error' => 'unauthorized'], 401)];
        if ($blocked = $this->devices->blocked($device)) return [null, $this->json($blocked[1], $blocked[0])];
        return [$device, null];
    }

    public function enrol(Request $r)
    {
        abort_unless($this->devices->enabled(), 404);
        $d = $r->validate(['name' => 'required|string|max:80', 'platform' => 'nullable|string|max:40']);
        return $this->json($this->devices->enrol($d['name'], $d['platform'] ?? null), 201);
    }

    public function claim(Request $r)
    {
        abort_unless($this->devices->enabled(), 404);
        $d = $r->validate(['enrol_secret' => ['required', 'string', 'regex:/^raenrol_[A-Za-z0-9_-]{48}$/D']]);
        $result = $this->devices->claim($d['enrol_secret']);
        $status = match ($result['status']) { 'active' => isset($result['device_token']) ? 200 : 409, 'pending' => 202, 'unknown' => 404, default => 410 };
        return $this->json($result, $status);
    }

    public function session(Request $r)
    {
        [$device, $error] = $this->device($r);
        return $error ?? $this->json($this->devices->checkIn($device));
    }

    public function catalogue(Request $r)
    {
        [$device, $error] = $this->device($r);
        return $error ?? $this->json($this->devices->catalogue($device));
    }

    public function sync(Request $r)
    {
        [$device, $error] = $this->device($r);
        if ($error) return $error; // revoked or locked: nothing is accepted; the till keeps its queue
        $d = $r->validate(['records' => 'required|array|min:1|max:'.(int) config('ra_desktop_devices.sync_max_records', 50), 'records.*' => 'array']);
        $results = $this->devices->sync($device, $d['records']);
        $session = $this->devices->checkIn($device);
        return $this->json(['results' => $results, 'session' => $session]);
    }
}
