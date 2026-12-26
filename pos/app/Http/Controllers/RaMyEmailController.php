<?php

namespace App\Http\Controllers;

use App\Services\MyEmail\MyEmail;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A person's own emails beside the POS, and Eva's tool for them. Made-up emails only for now. */
class RaMyEmailController extends Controller
{
    private function person(Request $r): object
    {
        abort_unless(MyEmail::on($r->user()), 404);
        return $r->user();
    }

    public function index(Request $r)
    {
        return response()->view('ra.my_email.index', ['mails' => MyEmail::all($this->person($r))])->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $r, int $id)
    {
        abort_unless($m = MyEmail::one($this->person($r), $id), 404);
        return response()->view('ra.my_email.show', ['m' => $m])->header('Cache-Control', 'no-store, private');
    }

    public function samples(Request $r)
    {
        $u = $this->person($r);
        $r->boolean('off') ? MyEmail::clear($u) : MyEmail::samples($u);
        return redirect()->route('ra.my_email')->with('message', $r->boolean('off') ? 'The made-up emails are gone.' : 'Here are some made-up emails to try.');
    }

    public function draft(Request $r, int $id)
    {
        $ok = MyEmail::draft($this->person($r), $id, $this->words($r));
        abort_unless($ok, 404);
        return back()->with('message', 'Draft saved. Nothing has been sent.');
    }

    public function send(Request $r, int $id)
    {
        abort_unless(MyEmail::send($this->person($r), $id, $this->words($r)), 404);
        return redirect()->route('ra.my_email.show', $id)->with('message', 'Marked as sent. This is a made-up email, so nothing left the POS.');
    }

    private function words(Request $r): string
    {
        return trim((string) $r->validate(['reply' => 'required|string|max:5000'], ['reply.required' => 'Write your reply first.'])['reply']);
    }

    /** Eva: list, read, or put a draft on the screen. She has no way to send. */
    public function eva(Request $r)
    {
        $u = $this->person($r);
        abort_unless(MyEmail::forEva($u), 404);
        $d = $r->validate(['do' => ['required', Rule::in(['list', 'read', 'draft'])], 'id' => 'required_unless:do,list|nullable|integer|min:1', 'reply' => 'required_if:do,draft|nullable|string|max:5000']);
        if ($d['do'] === 'list') $out = ['emails' => MyEmail::toEva($u), 'note' => 'These are made-up emails for trying it out.'];
        else {
            $out = MyEmail::toEva($u, (int) $d['id']);
            if (!$out) return response()->json(['ok' => false, 'message' => 'That email is not there any more.'], 404);
            if ($d['do'] === 'draft') {
                if (!MyEmail::draft($u, (int) $d['id'], trim($d['reply']))) return response()->json(['ok' => false, 'message' => 'That email has been answered already.'], 409);
                $out = ['result' => 'The draft is on their screen. It is not sent: they press Send themselves.', 'url' => route('ra.my_email.show', (int) $d['id'], false)];
            }
        }
        return response()->json(['ok' => true] + $out)->header('Cache-Control', 'no-store, private');
    }
}
