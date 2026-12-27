<?php

namespace App\Http\Controllers;

use App\Services\AgentPro\{EvaChats, EvaShopNotes};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What Eva remembers about one shop: the page, and her tool during a call. */
class RaEvaShopNotesController extends Controller
{
    private function person(Request $r): object
    {
        abort_unless(EvaShopNotes::on($r->user()), 404);
        return $r->user();
    }

    public function index(Request $r)
    {
        $shop = (int) $this->person($r)->ra_shop_id;
        return response()->view('ra.eva.notes', ['notes' => EvaShopNotes::all($shop), 'folder' => EvaShopNotes::folder($shop), 'chats' => EvaChats::on($shop) ? EvaChats::state($shop) : null])->header('Cache-Control', 'no-store, private');
    }

    public function change(Request $r)
    {
        $u = $this->person($r);
        $d = $r->validate(['do' => ['required', Rule::in(['add', 'forget', 'list'])], 'text' => 'required_if:do,add|nullable|string|max:2000', 'id' => 'required_if:do,forget|nullable|integer|min:1'], ['text.required_if' => 'Write what Eva should remember.']);
        $ok = true; $said = 'Here is what you remember.';
        if ($d['do'] === 'add') { EvaShopNotes::add($u, $d['text']); $said = 'Saved. Eva will remember it from the next call.'; }
        if ($d['do'] === 'forget') { $ok = EvaShopNotes::forget($u, (int) $d['id']); $said = $ok ? 'Eva has forgotten that.' : 'That note is not there any more.'; }
        if ($r->expectsJson()) return response()->json(['ok' => $ok, 'message' => $said, 'notes' => EvaShopNotes::all((int) $u->ra_shop_id)->map(fn ($n) => ['id' => (int) $n->id, 'note' => $n->text])], $ok ? 200 : 404)->header('Cache-Control', 'no-store, private');
        return back()->with($ok ? 'message' : 'error', $said);
    }
}
