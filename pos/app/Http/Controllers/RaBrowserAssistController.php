<?php

namespace App\Http\Controllers;

use App\Services\RaBrowserAssist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Browser assist, helper side: Super Admin (Soft Access support) and, when allowed, a shop's owner or manager. */
class RaBrowserAssistController extends Controller
{
    public function __construct(private RaBrowserAssist $ba) {}

    private function helper(Request $r)
    {
        abort_unless(RaBrowserAssist::available(), 404);
        abort_unless(RaBrowserAssist::canHelp($r->user()), 403);
        abort_if($r->is('admin/*', 'admin') && !RaBrowserAssist::isSuperAdmin($r->user()), 403);
        view()->share('rn', $this->rn($r));
        return $r->user();
    }

    private function rn(Request $r): string
    {
        return $r->is('admin/*', 'admin') ? 'ra.admin.browser_assist' : 'ra.browser_assist';
    }

    public function index(Request $r)
    {
        $u = $this->helper($r);
        return view('ra.browser-assist.index', ['sessions' => $this->ba->listFor($u), 'settings' => RaBrowserAssist::settings(),
            'admin' => RaBrowserAssist::isSuperAdmin($u), 'code' => session('ra_ba_code'), 'codeFor' => session('ra_ba_code_for'),
            'hardware' => (bool) config('ra_browser_assist.internal_browser_hardware')]);
    }

    public function create(Request $r)
    {
        $u = $this->helper($r);
        $d = $r->validate(['controller' => 'required|in:staff,ai', 'label' => 'nullable|string|max:120']);
        abort_if($d['controller'] === 'ai' && \App\Services\BrowserAssist\EvaBrowser::scoped($u), 403);
        [$s, $code] = $this->ba->create($u, $d['controller'], $d['label'] ?? null);
        return redirect()->route($this->rn($r).'.show', $s->id)->with('ra_ba_code', $code)->with('ra_ba_code_for', $s->id);
    }

    public function show(Request $r, int $id)
    {
        $u = $this->helper($r);
        $s = $this->ba->forHelper($u, $id);
        [$commands, $events] = $this->ba->log($s->id);
        $code = session('ra_ba_code_for') === $s->id && $s->status === 'waiting' ? session('ra_ba_code') : null;
        $m = \App\Services\RaMoveAgent::moveFor($s->id);
        return view('ra.browser-assist.show', ['s' => $s, 'move' => $m && \App\Services\RaMoveAgent::offered($m) && $m->agent_agreed_at ? $m : null, 'code' => $code, 'commands' => $commands, 'events' => $events,
            'helper' => DB::table('users')->where('id', $s->created_by)->value('name')]);
    }

    public function state(Request $r, int $id)
    {
        $s = $this->ba->forHelper($this->helper($r), $id);
        return response()->json(['status' => $s->status, 'can_view' => $s->can_view, 'can_control' => $s->can_control,
            'can_screen' => $s->can_screen, 'frame' => $this->ba->frame($s), 'screen' => $this->ba->frame($s, 'screen'), 'commands' => $this->ba->log($s->id)[0]->take(10)->map(fn ($c) => [
                'id' => $c->id, 'kind' => $c->kind, 'status' => $c->status, 'by_ai' => (bool) $c->by_ai,
                'result' => $c->result !== null ? mb_substr($c->result, 0, 400) : null])->values()])
            ->header('Cache-Control', 'no-store');
    }

    public function command(Request $r, int $id)
    {
        $u = $this->helper($r);
        $s = $this->ba->forHelper($u, $id);
        abort_if($s->controller !== 'staff', 403, 'This session is driven by the Repair Agent.');
        $d = $r->validate(['kind' => 'required|string|max:20', 'url' => 'nullable|string|max:2000', 'selector' => 'nullable|string|max:300',
            'text' => 'nullable|string|max:500', 'dy' => 'nullable|integer', 'key' => 'nullable|string|max:20', 'x' => 'nullable|integer', 'y' => 'nullable|integer', 'fx' => 'nullable|numeric|between:0,1', 'fy' => 'nullable|numeric|between:0,1', 'record' => 'nullable|string|max:20', 'screen' => 'nullable|string|max:20', 'table' => 'nullable|integer|between:0,4']);
        $this->ba->queue($s, $u, false, $d['kind'], $d);
        return $r->expectsJson() ? response()->json(['ok' => true]) : back()->with('status', 'Sent to the customer\'s browser.');
    }

    public function end(Request $r, int $id)
    {
        $u = $this->helper($r);
        $this->ba->end($this->ba->forHelper($u, $id), 'helper', $u->id);
        return back()->with('status', 'Session ended.');
    }

    public function settings(Request $r)
    {
        $u = $this->helper($r);
        abort_unless(RaBrowserAssist::isSuperAdmin($u), 403);
        $d = $r->validate(['shops_enabled' => 'nullable|boolean', 'ai_enabled' => 'nullable|boolean', 'internal_browser_on' => 'nullable|boolean',
            'internal_browser_url' => 'nullable|string|max:255', 'internal_browser_domains' => 'nullable|string|max:5000',
            'internal_browser_max_minutes' => 'nullable|integer|min:5|max:240']);
        $this->ba->saveSettings($u, $d);
        return back()->with('status', 'Browser assist settings saved.');
    }
}
