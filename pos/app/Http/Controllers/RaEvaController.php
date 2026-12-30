<?php

namespace App\Http\Controllers;

use App\Services\AgentChat\{RaAgentChat, RaAgentShares};
use App\Services\AgentPro\{EvaChats, EvaHands, EvaTopups, EvaVoice};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

/** Talk to Eva, in named test shops only; every other shop gets "not found". The owner, and in the new chat any employee the owner gave minutes to. */
class RaEvaController extends Controller
{
    private function person(Request $r, ?string $mode = null): object
    {
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && EvaVoice::on((int) $u->ra_shop_id), 404);
        abort_unless(($u->ra_role === 'owner' || ($mode && RaAgentChat::for($u) && ($mode === 'end' || RaAgentShares::limit($u, $mode) > 0))) && $u->ra_status === 'active' && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists(), 403);
        return $u;
    }

    public function show(Request $r)
    {
        $u = $this->person($r);
        if ((!$r->boolean('window') || EvaChats::on((int) $u->ra_shop_id)) && RaAgentChat::for($u)) return redirect()->route('ra.agent'); // she lives in the chat there
        return response()->view($r->boolean('window') ? 'ra.eva.window' : 'ra.eva', ['ready' => EvaVoice::hasKey(), 'left' => $this->left($u), 'limits' => EvaVoice::limits((int) $u->ra_shop_id)])->header('Cache-Control', 'no-store, private');
    }

    public function start(Request $r)
    {
        $mode = $r->validate(['mode' => ['nullable', Rule::in(array_keys(EvaVoice::MODES))]])['mode'] ?? 'live';
        $u = $this->person($r, $mode);
        return response()->json(EvaVoice::start($u, $mode))->header('Cache-Control', 'no-store, private');
    }

    /** Which of these page texts are our own wording. Only those may be told to Google; a customer's or product's name is not. */
    public function labels(Request $r)
    {
        abort_unless(\App\Services\AgentChat\RaAgentTyped::on($r->user()) || EvaHands::on($this->person($r, 'end')), 404); // a typed job needs them too
        $d = $r->validate(['texts' => 'required|array|max:200', 'texts.*' => 'string|max:80']);
        return response()->json(['known' => EvaHands::known($d['texts'])])->header('Cache-Control', 'no-store, private');
    }

    /** Words of this person's own call, for the shop's own folder. Only shops that keep their chats. */
    public function words(Request $r)
    {
        $u = $this->person($r, 'end');
        $d = $r->validate(['call' => 'required|uuid', 'lines' => 'required|array|min:1|max:40', 'lines.*.n' => 'required|integer|min:0|max:5000', 'lines.*.who' => ['required', Rule::in(['me', 'eva'])], 'lines.*.text' => 'required|string|max:4000']);
        abort_unless(EvaChats::add($u, $d['call'], $d['lines']), 404);
        return response()->json(['ok' => true])->header('Cache-Control', 'no-store, private');
    }

    public function end(Request $r)
    {
        $u = $this->person($r, 'end');
        $d = $r->validate(['call' => 'required|uuid', 'talked' => 'nullable|integer|min:0|max:3600']);
        EvaVoice::finish($u, $d['call'], $d['talked'] ?? null);
        return response()->json(['left' => $this->left($u), 'limits' => EvaVoice::limits((int) $u->ra_shop_id)]);
    }

    /** @return array{live: int, ptt: int} seconds left for each way of talking */
    private function left(object $u): array
    {
        $extra = EvaTopups::forPerson($u);
        return ['live' => EvaVoice::personLeft($u) + $extra, 'ptt' => EvaVoice::personLeft($u, 'ptt') + $extra];
    }
}
