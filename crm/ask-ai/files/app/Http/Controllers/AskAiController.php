<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\AskAi;
use Illuminate\Http\Request;

final class AskAiController extends Controller
{
    private function guard(): void
    {
        abort_unless(AskAi::enabled(), 404);
    }

    public function show(Request $r, ?int $chat = null)
    {
        $this->guard();
        $c = $chat ? AskAi::chat($r->user(), $chat) : null;
        return response()->view('ask-ai.index', ['chats' => AskAi::chats($r->user()), 'chat' => $c, 'messages' => $c ? AskAi::messages($c->id) : [],
            'connected' => AskAi::connected(), 'left' => max(0, AskAi::DAILY_LIMIT - AskAi::usedToday($r->user()))])->header('Cache-Control', 'no-store');
    }

    public function ask(Request $r)
    {
        $this->guard();
        $d = $r->validate(['text' => 'required|string|max:4000', 'chat' => 'nullable|integer']);
        abort_unless(AskAi::connected(), 503, 'The AI is not connected right now. Nothing was sent.');
        return response()->json(['chat' => AskAi::ask($r->user(), $d['chat'] ?? null, trim($d['text']))], 201);
    }

    public function messages(Request $r, int $chat)
    {
        $this->guard();
        return response()->json(['messages' => AskAi::messages(AskAi::chat($r->user(), $chat)->id)])->header('Cache-Control', 'no-store');
    }

    public function delete(Request $r, int $chat)
    {
        $this->guard();
        \Illuminate\Support\Facades\DB::table('ask_ai_chats')->where('id', AskAi::chat($r->user(), $chat)->id)->delete();
        return redirect()->route('ask-ai')->with('ok', 'Chat deleted.');
    }

    // ---- administrators (admin.users) ----

    public function admin()
    {
        return view('ask-ai.admin', ['on' => Setting::get('feature.ask_ai', 'off') === 'on', 'saved' => Setting::get('ask_ai.key') !== null,
            'connected' => AskAi::connected(), 'notes' => AskAi::notes()]);
    }

    public function save(Request $r)
    {
        $d = $r->validate(['on' => 'nullable|boolean', 'notes' => 'required|string|max:8000', 'fingerprint' => ['nullable', 'regex:/^\s*[a-fA-F0-9]{64}\s*$/']],
            ['fingerprint.regex' => 'The fingerprint is 64 letters and numbers. Do not paste the token itself.']);
        $on = $r->boolean('on');
        Setting::put('feature.ask_ai', $on ? 'on' : 'off', false, $r->user());
        Setting::put('ask_ai.notes', trim($d['notes']), false, $r->user());
        if (!empty($d['fingerprint'])) Setting::put('ask_ai.key', strtolower(trim($d['fingerprint'])), false, $r->user());
        AuditLog::record('feature.ask_ai', null, ['enabled' => $on, 'key_changed' => !empty($d['fingerprint'])], $r->user());
        return back()->with('ok', 'Saved.');
    }

    // ---- our AI server ----

    private function worker(Request $r): void
    {
        $key = (string) Setting::get('ask_ai.key');
        abort_unless(AskAi::enabled() && preg_match('/^[a-f0-9]{64}$/D', $key), 404);
        $token = (string) $r->bearerToken();
        abort_unless($token !== '' && hash_equals($key, hash('sha256', $token)), 401);
    }

    public function claim(Request $r)
    {
        $this->worker($r);
        $job = AskAi::claim($r->validate(['run_id' => 'required|uuid'])['run_id']);
        return $job ? response()->json($job)->header('Cache-Control', 'no-store') : response()->noContent();
    }

    public function answer(Request $r, int $id)
    {
        $this->worker($r);
        $d = $r->validate(['run_id' => 'required|uuid', 'text' => 'nullable|string|max:60000', 'model' => 'nullable|string|max:80']);
        return response()->json(['saved' => AskAi::answer($id, $d['run_id'], $d['text'] ?? null, $d['model'] ?? null)]);
    }
}
