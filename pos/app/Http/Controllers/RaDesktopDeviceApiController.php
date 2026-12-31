<?php

namespace App\Http\Controllers;

use App\Services\Computers\{Computers, ScreenHelp};
use App\Services\RaDesktopDevices;
use App\Support\RaWindowsTill;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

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

    /** What Eva and screen help may do on this computer now. */
    public function computer(Request $r)
    {
        [$device, $error] = $this->device($r);
        if ($error) return $error;
        $c = Computers::forApp($device); abort_unless($c, 404);
        // Told here too, not only when it looks for a newer version: that is Windows only, and waits six hours after a failed try.
        $v = (string) $r->query('version');
        if (preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,4}$/D', $v) && $v !== Computers::rules($device)->app_version) Computers::write($device, ['app_version' => $v]);
        return $this->json($c);
    }

    public function computerLog(Request $r)
    {
        [$device, $error] = $this->device($r);
        if ($error) return $error;
        abort_unless(Computers::on((int) $device->ra_shop_id), 404);
        $d = $r->validate(['lines' => 'required|array|min:1|max:50', 'lines.*.id' => 'required|uuid', 'lines.*.part' => ['required', Rule::in(array_keys(Computers::PARTS))],
            'lines.*.words' => 'required|string|max:300', 'lines.*.site' => 'nullable|string|max:120', 'lines.*.at' => 'required|date']);
        return $this->json(['kept' => Computers::fromApp($device, $d['lines'])]);
    }

    // ---------- Screen help. The computer's own key is needed for all three. ----------

    public function helpAllow(Request $r, string $uid)
    {
        [$device, $error] = $this->device($r);
        if ($error) return $error;
        abort_unless(ScreenHelp::on((int) $device->ra_shop_id), 404);
        $d = $r->validate(['proof' => 'required|string|size:48', 'what' => 'required|in:window,screen']);
        return $this->json(ScreenHelp::allow($device, $uid, $d['proof'], $d['what']));
    }

    /** The body is one encrypted picture, or nothing with a word on why. It is not a form, so nothing of it can end up in the session or a log. */
    public function helpPicture(Request $r, string $uid)
    {
        [$device, $error] = $this->device($r);
        if ($error) return $error;
        abort_unless(ScreenHelp::on((int) $device->ra_shop_id), 404);
        $q = validator($r->query(), ['n' => 'required|integer|min:1', 'note' => 'nullable|in:paused,private,none'])->validate();
        $body = (string) $r->getContent();
        abort_if(strlen($body) > (int) config('ra_computer.picture_max_bytes'), 413);
        $left = ScreenHelp::picture($device, $uid, (int) $q['n'], $body, $q['note'] ?? null);
        return $left === null ? $this->json(['state' => 'ended'], 410) : $this->json(['state' => 'live', 'left' => $left]);
    }

    public function helpEnd(Request $r, string $uid)
    {
        [$device, $error] = $this->device($r);
        if ($error) return $error;
        abort_unless(ScreenHelp::on((int) $device->ra_shop_id), 404);
        $d = $r->validate(['why' => ['required', Rule::in(ScreenHelp::APP_WHY)], 'proof' => 'nullable|string|size:48']);
        ScreenHelp::appEnds($device, $uid, $d['why'], $d['proof'] ?? null);
        return $this->json(['state' => 'ended']);
    }

    /** A newer Windows app for this shop, with a link that lasts ten minutes. The app checks the size and SHA-256 before it runs it. */
    public function update(Request $r)
    {
        [$device, $error] = $this->device($r);
        if ($error) return $error;
        $v = $r->validate(['version' => ['required', 'regex:/^\d{1,3}\.\d{1,3}\.\d{1,4}$/D'], 'platform' => 'required|in:win32,darwin,linux']);
        $shop = (int) $device->ra_shop_id;
        if (!Computers::on($shop)) return $this->json(['newer' => false]);
        Computers::write($device, ['app_version' => $v['version']]);
        $b = $v['platform'] === 'win32' ? RaWindowsTill::build($shop) : null;
        if (!$b || !version_compare($b['version'], $v['version'], '>')) return $this->json(['newer' => false]);
        return $this->json(['newer' => true, 'version' => $b['version'], 'bytes' => (int) $b['bytes'], 'sha256' => $b['sha256'], 'url' => RaWindowsTill::link(0, $shop)]);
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
