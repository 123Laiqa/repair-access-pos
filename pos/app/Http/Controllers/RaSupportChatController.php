<?php

namespace App\Http\Controllers;

use App\Services\RaSupportChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Repair Agent support chat: the POS icon (JSON) and the Super Admin inbox. Off unless RA_SUPPORT_CHAT_ENABLED. */
class RaSupportChatController extends Controller
{
    public function __construct(private RaSupportChat $chat) {}

    private function shop(Request $r)
    {
        abort_unless(RaSupportChat::enabled(), 404);
        $u = $r->user();
        abort_unless(RaSupportChat::shopUser($u), 403);
        return $u;
    }

    private function support(Request $r)
    {
        abort_unless(RaSupportChat::enabled(), 404);
        $u = $r->user();
        abort_unless(RaSupportChat::supportUser($u), 403);
        RaSupportChat::markTeamOnline();
        return $u;
    }

    // ---- POS user ----

    public function state(Request $r): JsonResponse
    {
        $u = $this->shop($r);
        $t = $this->chat->latest($u);
        $after = max(0, (int) $r->query('after', 0));
        if ($t && $r->boolean('read')) $this->chat->shopRead($t);
        return response()->json(['agentName' => RaSupportChat::agentName(), 'online' => RaSupportChat::teamOnline(),
            'unread' => $this->chat->unreadFor($u), 'status' => $t->status ?? null, 'messages' => $t ? $this->chat->messages($t, $after) : []])
            ->header('Cache-Control', 'no-store');
    }

    public function send(Request $r): JsonResponse
    {
        $u = $this->shop($r);
        $d = $r->validate(['body' => 'required|string|max:4000', 'client_token' => 'required|string|min:8|max:64']);
        [$t] = $this->chat->shopMessage($u, $d['body'], $d['client_token']);
        return response()->json(['status' => $t->status, 'messages' => $this->chat->messages($t, max(0, (int) $r->input('after', 0)))], 201);
    }

    // ---- Repair Access support team (Super Admin) ----

    public function index(Request $r)
    {
        $this->support($r);
        $filter = $r->query('filter') === 'closed' ? 'closed' : 'open';
        return view('ra.support_chat.admin_index', ['threads' => $this->chat->inbox($filter), 'filter' => $filter]);
    }

    public function show(Request $r, int $id)
    {
        $this->support($r);
        $t = $this->chat->thread($id);
        $this->chat->supportRead($t);
        return view('ra.support_chat.admin_thread', ['t' => $t, 'messages' => $this->chat->messages($t)]);
    }

    public function reply(Request $r, int $id)
    {
        $u = $this->support($r);
        $d = $r->validate(['body' => 'required|string|max:4000', 'client_token' => 'required|string|min:8|max:64']);
        $this->chat->supportReply($u, $id, $d['body'], $d['client_token']);
        return redirect()->route('ra.support_chat.show', $id)->with('message', 'Reply sent.');
    }

    public function close(Request $r, int $id)
    {
        $u = $this->support($r);
        $this->chat->close($u, $id);
        return redirect()->route('ra.support_chat.index')->with('message', 'Conversation closed.');
    }
}
