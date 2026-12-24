<?php

namespace App\Http\Controllers;

use App\Services\AgentPro\EvaVoice;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
        return response()->view($r->boolean('window') ? 'ra.eva.window' : 'ra.eva', ['ready' => EvaVoice::hasKey(), 'left' => $this->left($u), 'limits' => EvaVoice::limits((int) $u->ra_shop_id)])->header('Cache-Control', 'no-store, private');
    }

    public function start(Request $r)
    {
        $u = $this->owner($r);
        $mode = $r->validate(['mode' => ['nullable', Rule::in(array_keys(EvaVoice::MODES))]])['mode'] ?? 'live';
        return response()->json(EvaVoice::start($u, $mode))->header('Cache-Control', 'no-store, private');
    }

    public function end(Request $r)
    {
        $u = $this->owner($r);
        $d = $r->validate(['call' => 'required|uuid', 'talked' => 'nullable|integer|min:0|max:3600']);
        EvaVoice::finish($u, $d['call'], $d['talked'] ?? null);
        return response()->json(['left' => $this->left($u), 'limits' => EvaVoice::limits((int) $u->ra_shop_id)]);
    }

    /** @return array{live: int, ptt: int} seconds left for each way of talking */
    private function left(object $u): array
    {
        return ['live' => EvaVoice::secondsLeft((int) $u->ra_shop_id), 'ptt' => EvaVoice::secondsLeft((int) $u->ra_shop_id, 'ptt')];
    }
}
