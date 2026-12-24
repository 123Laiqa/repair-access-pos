<?php

namespace App\Http\Controllers;

use App\Services\AgentPro\EvaVoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Talk to Eva. The owner of a named test shop only; every other shop gets "not found". */
class RaEvaController extends Controller
{
    private function owner(Request $r): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && EvaVoice::on((int) $u->ra_shop_id), 404);
        abort_unless($u->ra_role === 'owner' && $u->ra_status === 'active' && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    public function show(Request $r)
    {
        $u = $this->owner($r);
        return response()->view('ra.eva', ['ready' => EvaVoice::hasKey(), 'left' => EvaVoice::secondsLeft((int) $u->ra_shop_id)])->header('Cache-Control', 'no-store, private');
    }

    public function start(Request $r)
    {
        return response()->json(EvaVoice::start($this->owner($r)))->header('Cache-Control', 'no-store, private');
    }

    public function end(Request $r)
    {
        $u = $this->owner($r);
        EvaVoice::finish($u, $r->validate(['call' => 'required|uuid'])['call']);
        return response()->json(['left' => EvaVoice::secondsLeft((int) $u->ra_shop_id)]);
    }
}
