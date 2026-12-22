<?php

namespace App\Http\Controllers;

use App\Services\RaBrowserAssist;
use App\Services\RaMoveAgent as A;
use App\Services\RaShopMove as M;
use App\Services\Switching\RaSwitchImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Owner only: move over from another POS, one step at a time. Super Admin sees where each move is and what was missing. */
class RaShopMoveController extends RaOperationsController
{
    private function owner(Request $r): \App\Models\User
    {
        abort_unless(M::enabled(), 404);
        $this->member($r, ['owner']);
        return $r->user();
    }

    private function move(Request $r): object
    {
        $m = M::open((int) $this->owner($r)->ra_shop_id);
        abort_unless($m, 404);
        return $m;
    }

    public function index(Request $r)
    {
        $u = $this->owner($r);
        $m = M::open((int) $u->ra_shop_id);
        return view('ra.shop-move.index', ['m' => $m, 'systems' => RaSwitchImport::SYSTEMS, 'covers' => M::COVERS, 'kinds' => RaSwitchImport::KINDS] + ($m ? [
            'copied' => M::copied($m), 'suggestion' => M::suggestion($u, $m), 'browser' => M::browserReady(), 'session' => M::session($m),
            'code' => session('ra_move_code'), 'agent' => A::offered($m) ? ['okay' => A::agreement($m), 'on' => (bool) $m->agent_agreed_at, 'drafts' => A::drafts($m), 'branches' => DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->orderBy('id')->get(['id', 'name'])] : null,
        ] : ['agreements' => array_map(fn ($k) => M::agreement($k), array_combine(array_keys(RaSwitchImport::SYSTEMS), array_keys(RaSwitchImport::SYSTEMS)))]));
    }

    public function start(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate(['source_system' => ['required', Rule::in(array_keys(RaSwitchImport::SYSTEMS))], 'covers' => 'required|array|min:1', 'covers.*' => [Rule::in(array_keys(M::COVERS))],
            'agreed' => 'accepted', 'agreed_name' => 'required|string|min:2|max:120'],
            ['covers.required' => 'Tick at least one thing to bring over.', 'agreed.accepted' => 'Tick the box to give your okay.', 'agreed_name.required' => 'Type your full name.']);
        M::start($u, $d['source_system'], $d['covers'], trim($d['agreed_name']));
        return redirect()->route('ra.move')->with('message', 'Thank you. Now bring your records over.');
    }

    public function share(Request $r)
    {
        $m = $this->move($r);
        $code = M::share($r->user(), $m);
        return redirect()->to(route('ra.move').'#browser')->with('ra_move_code', $code);
    }

    /** The owner's own okay for a helper to copy lists and note the buttons, on top of the okay for the move. */
    public function agent(Request $r)
    {
        $m = $this->move($r);
        abort_unless(A::offered($m), 404);
        if ($r->boolean('stop')) {
            A::withdraw($r->user(), $m);
            return redirect()->to(route('ra.move').'#agent')->with('message', 'Stopped. The shared browser is closed.');
        }
        $branches = DB::table('ra_branches')->where('ra_shop_id', $m->ra_shop_id)->where('is_active', 1)->pluck('id')->all();
        $d = $r->validate(['agreed' => 'accepted', 'branch_id' => [count($branches) > 1 ? 'required' : 'nullable', 'integer', Rule::in($branches)]], ['agreed.accepted' => 'Tick the box to give your okay.', 'branch_id.required' => 'Choose a branch.']);
        A::agree($r->user(), $m, (int) ($d['branch_id'] ?? $branches[0] ?? 0) ?: null);
        return redirect()->to(route('ra.move').'#browser')->with('message', 'Thank you. Now share your browser.');
    }

    public function unshare(Request $r)
    {
        if ($s = M::session($this->move($r))) app(RaBrowserAssist::class)->end($s, 'customer', $r->user()->id);
        return redirect()->to(route('ra.move').'#browser')->with('message', 'The shared browser is closed.');
    }

    public function layout(Request $r)
    {
        $m = $this->move($r);
        if ($r->boolean('undo')) {
            M::undoLayout($r->user(), $m);
            return redirect()->to(route('ra.move').'#layout')->with('message', 'Your buttons are back as they were.');
        }
        $d = $r->validate(['features' => 'sometimes|array|max:40', 'features.*' => 'string|max:60']);
        M::applyLayout($r->user(), $m, $d['features'] ?? []);
        return redirect()->to(route('ra.move').'#layout')->with('message', 'Your new layout is on. You can undo it below.');
    }

    public function finish(Request $r)
    {
        $m = $this->move($r);
        $d = $r->validate(['stop' => 'sometimes|boolean', 'missing' => 'nullable|string|max:2000']);
        $stop = !empty($d['stop']);
        M::end($r->user(), $m, $stop ? 'stopped' : 'finished', $d['missing'] ?? null);
        return redirect()->route('ra.move')->with('message', $stop
            ? 'Stopped. The shared browser is closed and files you had not imported are deleted. Records already brought over stay in your shop.'
            : 'All done. Welcome to Repair Access. The shared browser is closed and leftover files are deleted.');
    }

    public function admin(Request $r)
    {
        abort_unless(M::enabled(), 404);
        abort_unless(RaBrowserAssist::isSuperAdmin($r->user()), 403);
        return view('ra.shop-move.admin', ['systems' => RaSwitchImport::SYSTEMS, 'moves' => DB::table('ra_shop_moves as m')->join('ra_shops as s', 's.id', '=', 'm.ra_shop_id')
            ->orderByDesc('m.id')->limit(100)->get(['m.*', 's.name as shop'])]);
    }
}
