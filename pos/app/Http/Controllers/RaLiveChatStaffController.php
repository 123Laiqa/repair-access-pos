<?php

namespace App\Http\Controllers;

use App\Services\RaLiveChat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** POS: Live Chat Inbox for website conversations. Staff see only their shop and the branches they work at. */
final class RaLiveChatStaffController extends Controller
{
    public const FILTERS = ['open' => 'All open', 'unread' => 'Unread', 'waiting' => 'Waiting for a person', 'mine' => 'Assigned to me',
        'unassigned' => 'Unassigned', 'ai' => 'Automated', 'closed' => 'Closed'];

    public function __construct(private RaLiveChat $chat)
    {
        abort_unless(RaLiveChat::enabled(), 404);
    }

    private function staff(Request $r)
    {
        $u = $r->user();
        abort_unless(RaLiveChat::staff($u), 403);
        abort_unless(RaLiveChat::branchIds($u), 403, 'You are not assigned to a branch yet.');
        RaLiveChat::touchPresence($u);
        return $u;
    }

    public function index(Request $r)
    {
        $u = $this->staff($r);
        $this->chat->expireClaims();
        $filter = array_key_exists($r->query('filter'), self::FILTERS) ? $r->query('filter') : 'open';
        return view('ra.live_chat.index', ['threads' => $this->chat->inbox($u, $filter), 'filter' => $filter, 'filters' => self::FILTERS,
            'owner' => $u->ra_role === 'owner', 'settings' => RaLiveChat::settings((int) $u->ra_shop_id), 'askAgent' => RaLiveChat::shouldAskOwner($u)]);
    }

    public function show(Request $r, int $id)
    {
        $u = $this->staff($r);
        $t = $this->chat->staffThread($u, $id);
        $this->chat->staffRead($u, $t);
        $staff = DB::table('users')->where('ra_shop_id', $u->ra_shop_id)->where('ra_status', 'active')->whereNull('deleted_at')
            ->whereIn('ra_role', (array) config('ra_live_chat.staff_roles'))
            ->where(fn ($q) => $q->where('ra_role', 'owner')->orWhereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $u->ra_shop_id)->where('ra_branch_id', $t->ra_branch_id)->select('user_id')))
            ->orderBy('name')->get(['id', 'name']);
        return view('ra.live_chat.thread', ['t' => $t, 'messages' => $this->chat->messages($t, 0, 'staff'), 'staff' => $staff,
            'branch' => DB::table('ra_branches')->where('id', $t->ra_branch_id)->value('name'), 'token' => Str::random(40),
            'canReturnToAi' => in_array($u->ra_role, ['owner', 'manager'], true) && $t->mode === 'human' && $t->status === 'open'
                && RaLiveChat::aiEligible((int) $t->ra_shop_id, (int) $t->ra_branch_id, $t->channel)]);
    }

    /** Polled by the open thread page: new messages since an id, plus thread state. */
    public function poll(Request $r, int $id)
    {
        $u = $this->staff($r);
        $this->chat->expireClaims();
        $t = $this->chat->staffThread($u, $id);
        $this->chat->staffRead($u, $t);
        return response()->json(['mode' => $t->mode, 'status' => $t->status, 'waiting' => (bool) $t->waiting, 'draft' => $d = \App\Services\RaAppWeb::noEva() ? null : $t->eva_draft, 'seen' => $d ? md5($t->eva_draft) : null,
            'messages' => $this->chat->messages($t, max(0, (int) $r->query('after', 0)), 'staff')])->header('Cache-Control', 'no-store');
    }

    /** Polled by the inbox list and the menu badge. */
    public function counts(Request $r)
    {
        $u = $this->staff($r);
        return response()->json(['unread' => RaLiveChat::unreadCount($u)])->header('Cache-Control', 'no-store');
    }

    public function reply(Request $r, int $id)
    {
        $u = $this->staff($r);
        $m = $this->chat->staffReply($u, $id, $r->only(['body', 'client_token']));
        return $r->expectsJson() ? response()->json(['message' => $m], 201) : redirect()->route('ra.live_chat.show', $id);
    }

    /** One tap sends the reply Eva has ready. */
    public function sendDraft(Request $r, int $id)
    {
        $m = $this->chat->sendDraft($this->staff($r), $id, (string) $r->input('seen'));
        return $r->expectsJson() ? response()->json(['message' => $m], 201) : redirect()->route('ra.live_chat.show', $id);
    }

    public function assign(Request $r, int $id)
    {
        $u = $this->staff($r);
        $to = $r->input('user_id');
        $this->chat->assign($u, $id, $to === 'me' ? (int) $u->id : ($to ? (int) $to : null));
        return back()->with('message', $to ? 'Conversation assigned.' : 'Conversation unassigned.');
    }

    public function status(Request $r, int $id)
    {
        $u = $this->staff($r);
        $s = $r->validate(['status' => 'required|in:open,closed'])['status'];
        $this->chat->setStatus($u, $id, $s);
        return back()->with('message', $s === 'closed' ? 'Conversation closed. It reopens if the customer writes again.' : 'Conversation reopened.');
    }

    public function takeOver(Request $r, int $id)
    {
        $this->chat->takeOver($this->staff($r), $id);
        return back()->with('message', 'You have taken over. The automated assistant will not reply in this conversation.');
    }

    public function returnToAi(Request $r, int $id)
    {
        $this->chat->returnToAi($this->staff($r), $id);
        return back()->with('message', 'The automated assistant will answer new messages in this conversation.');
    }

    public function settings(Request $r)
    {
        $u = $this->staff($r);
        abort_unless($u->ra_role === 'owner', 403);
        return view('ra.live_chat.settings', ['s' => RaLiveChat::settings((int) $u->ra_shop_id), 'aiAvailable' => RaLiveChat::aiAvailable(), 'eva' => \App\Services\RaLiveChatEva::settings((int) $u->ra_shop_id),
            'branches' => DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name'])]);
    }

    /** Repair Agent's request to reply to website chats: the owner allows it or asks again later. */
    public function agentRequest(Request $r)
    {
        $u = $this->staff($r);
        abort_unless($u->ra_role === 'owner', 403);
        abort_unless(RaLiveChat::aiAvailable(), 404);
        $d = $r->validate(['decision' => 'required|in:allow,later']);
        $this->chat->answerAgentRequest($u, $d['decision'] === 'allow');
        return back()->with('message', $d['decision'] === 'allow' ? 'Repair Agent will reply to website chats. Your team can take over any conversation.' : 'Repair Agent will ask again in '.RaLiveChat::ASK_AGAIN_DAYS.' days.');
    }

    public function saveSettings(Request $r)
    {
        $u = $this->staff($r);
        abort_unless($u->ra_role === 'owner', 403);
        $d = $r->validate(['enabled' => 'nullable|boolean', 'ai_replies_enabled' => 'nullable|boolean', 'ai_channels' => 'nullable|array',
            'ai_channels.*' => 'string', 'ai_branch_ids' => 'nullable|array', 'ai_branch_ids.*' => 'integer',
            'welcome_message' => 'nullable|string|max:500', 'offline_message' => 'nullable|string|max:500',
            'eva_mode' => 'nullable|in:off,ask,auto', 'eva_topics' => 'nullable|array', 'eva_topics.*' => 'in:price,link,hours']);
        // The short form in Website settings sends only the switch and Eva's part: everything else stays as it is.
        if ($r->boolean('short')) $d += (array) RaLiveChat::settings((int) $u->ra_shop_id);
        $this->chat->saveSettings($u, $d);
        return back()->with('message', 'Live chat settings saved.');
    }
}
