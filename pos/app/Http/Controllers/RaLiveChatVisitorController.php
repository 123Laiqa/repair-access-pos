<?php

namespace App\Http\Controllers;

use App\Services\RaLiveChat;
use App\Services\RaLiveChatQuotes;
use App\Services\RaTradeWebsite;
use App\Services\StorefrontRequests;
use App\Support\StorefrontTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Website visitor side of live chat, on the shop's own registered website domain. The shop and branch come from
 * the domain, never from the request. A conversation is read with its public id plus the key handed out when it
 * started (kept by the visitor's browser), so visitors only ever see their own conversation.
 */
final class RaLiveChatVisitorController
{
    public function __construct(private RaLiveChat $chat) {}

    private function shop(): int
    {
        $shop = StorefrontRequests::shop();
        abort_unless(RaLiveChat::liveFor($shop), 404);
        return $shop;
    }

    /** Trade when the visitor is signed in with an approved trade account on this shop's website; retail otherwise. Never taken from the request. */
    private function channel(Request $r): string
    {
        $account = $this->account($r);
        if (!$account || !RaTradeWebsite::accountsEnabled()) return 'retail';
        $buyer = RaTradeWebsite::buyer(StorefrontRequests::shop(), $account);
        return $buyer && $buyer->status === 'approved' ? 'trade' : 'retail';
    }

    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }

    private function thread(Request $r, string $id): object
    {
        return $this->chat->visitorThread($this->shop(), $id, $r->header('X-Chat-Key'));
    }

    private function account(Request $r): ?int
    {
        $id = $r->session()->get(StorefrontAccountController::ACCOUNT);
        if (!$id) return null;
        $ok = DB::table('ra_storefront_accounts')->where('id', $id)->where('ra_shop_id', StorefrontRequests::shop())->whereNotNull('verified_at')->exists();
        return $ok ? (int) $id : null;
    }

    public function status(Request $r): JsonResponse
    {
        $shop = $this->shop();
        return $this->json(RaLiveChat::publicStatus($shop, StorefrontRequests::branch(), $this->channel($r)) + ['csrf' => $r->session()->token()]);
    }

    public function script(Request $r)
    {
        $this->shop();
        return response()->file(resource_path('views/ra/live_chat/widget.js'), [
            'Content-Type' => 'application/javascript; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=300']);
    }

    public function start(Request $r): JsonResponse
    {
        $shop = $this->shop();
        [$t, $key] = $this->chat->start($shop, StorefrontRequests::branch(), $this->channel($r), $r->only(['name', 'email', 'message', 'client_token']),
            $this->account($r), StorefrontTenant::domain());
        return $this->json(['thread' => $t->public_id, 'key' => $key, 'mode' => $t->mode, 'eva' => \App\Services\RaLiveChatEva::mayReply($t), 'messages' => $this->chat->messages($t)], 201);
    }

    public function show(Request $r, string $id): JsonResponse
    {
        $t = $this->thread($r, $id);
        $this->chat->visitorRead($t);
        $online = RaLiveChat::staffOnline((int) $t->ra_shop_id, (int) $t->ra_branch_id);
        return $this->json(['status' => $t->status, 'mode' => $t->mode, 'eva' => \App\Services\RaLiveChatEva::mayReply($t), 'online' => $online,
            'waiting' => $t->mode === 'human' && (bool) $t->waiting,
            'messages' => $this->chat->messages($t, max(0, (int) $r->query('after', 0)))]);
    }

    public function post(Request $r, string $id): JsonResponse
    {
        $t = $this->thread($r, $id);
        return $this->json(['message' => $this->chat->visitorPost($t, $r->only(['body', 'client_token']))], 201);
    }

    public function person(Request $r, string $id): JsonResponse
    {
        $t = $this->thread($r, $id);
        $this->chat->visitorAsksForPerson($t);
        return $this->json(['ok' => true]);
    }

    public function quote(Request $r): JsonResponse
    {
        abort_unless(RaLiveChatQuotes::enabled(), 404);
        $shop = $this->shop();
        $q = $r->validate(['device' => 'nullable|string|max:120', 'repair' => 'nullable|string|max:120', 'part' => 'nullable|string|max:120']);
        return $this->json(app(RaLiveChatQuotes::class)->lookup($shop, StorefrontRequests::branch(), $this->channel($r), $q, $this->account($r)));
    }
}
