<?php

namespace App\Http\Controllers;

use App\Services\BrowserAssist\EvaBrowser;
use App\Services\RaBrowserAssist;
use Illuminate\Http\Request;

final class EvaBrowserController extends Controller
{
    public function __construct(private EvaBrowser $eva, private RaBrowserAssist $assist) {}

    public function approve(Request $request)
    {
        abort_unless(EvaBrowser::available($request->user()), 404);
        $d = $request->validate(['approval' => 'required|uuid', 'approved' => 'accepted', 'target' => 'required|string|max:255',
            'kind' => 'required|in:read_page,scroll', 'mode' => 'required|in:tab,cloud']);
        [$id,$code] = $this->eva->approve($request->user(), $d);
        $result = $code ? ['code' => $code] : $this->eva->run($id, 'cloud', $d['target'], false);
        if ($request->expectsJson()) {
            return response()->json(['id' => $id] + $result)->header('Cache-Control', 'no-store');
        }

        return redirect()->route('ra.browser_assist.show', $id)->with('ra_ba_code', $code)->with('ra_ba_code_for', $id);
    }

    public function device(Request $request, string $op)
    {
        abort_unless(RaBrowserAssist::available(), 404);
        if ($op === 'pair') {
            abort_unless(config('eva_browser.enabled') === true && config('eva_browser.tab') === true, 404);
            $response = $this->eva->pair($request->validate(['code' => 'required|string|max:20'])['code']);
        } else {
            $s = $this->assist->byDeviceToken($request->bearerToken());
            abort_unless($s && $s->controller === 'eva_tab', 401);
            $response = ['ok' => true];
            if ($op === 'stop') {
                $this->assist->end($s, 'customer');
            } elseif ($op === 'run') {
                $d = $request->validate(['view' => 'accepted', 'control' => 'required|boolean', 'target' => 'required|string|max:255']);
                $response = $this->eva->run($s->id, 'tab', $d['target'], (bool) $d['control']);
            } else {
                abort_unless($op === 'finish', 404);
                $rows = $request->input('rows');
                abort_unless($rows === null || is_int($rows), 422);
                $this->eva->finish($s->id, $rows);
            }
        }

        return response()->json($response)->header('Cache-Control','no-store');
    }
}
