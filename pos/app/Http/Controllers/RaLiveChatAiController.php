<?php

namespace App\Http\Controllers;

use App\Services\RaLiveChat;
use App\Services\RaLiveChatQuotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Integration contract for the AI worker (Dot's Ollama runtime). See docs/specs/live-chat-ai-contract-20261217.md.
 * 404 unless live chat and the AI platform gate are on and a server-only worker token is configured.
 * Model replies still only appear where a shop owner switched AI Chat Replies on; every post is re-checked.
 */
final class RaLiveChatAiController
{
    public function __construct(private RaLiveChat $chat) {}

    private function authorise(Request $r): void
    {
        $token = (string) config('ra_live_chat.ai_worker_token');
        abort_unless(RaLiveChat::aiAvailable() && strlen($token) >= 32, 404);
        abort_unless(hash_equals($token, (string) $r->bearerToken()), 401);
    }

    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store');
    }

    public function claim(Request $r): JsonResponse
    {
        $this->authorise($r);
        return $this->json(['jobs' => $this->chat->claim((int) $r->input('limit', 5))]);
    }

    public function reply(Request $r, int $job): JsonResponse
    {
        $this->authorise($r);
        [$status, $message] = $this->chat->aiReply($job, $r->only(['body', 'idempotency_key']));
        return match ($status) {
            'posted' => $this->json(['status' => 'posted', 'message' => $message], 201),
            'conflict' => $this->json(['status' => 'conflict', 'error' => 'This job was already answered with another idempotency_key.'], 409),
            default => $this->json(['status' => 'dropped', 'error' => 'Do not post: the conversation is no longer answered by AI.'], 409),
        };
    }

    public function handoff(Request $r, int $job): JsonResponse
    {
        $this->authorise($r);
        $d = $r->validate(['reason' => 'required|in:customer_request,complex,uncertain,sensitive,tool_failure']);
        $this->chat->aiHandoff($job, $d['reason']);
        return $this->json(['status' => 'handed_off']);
    }

    public function quote(Request $r, int $job): JsonResponse
    {
        $this->authorise($r);
        abort_unless(RaLiveChatQuotes::enabled(), 404);
        $x = RaLiveChat::job($job);
        abort_unless($x->job->status === 'claimed', 409, 'Claim the job first.');
        $q = $r->validate(['device' => 'nullable|string|max:120', 'repair' => 'nullable|string|max:120', 'part' => 'nullable|string|max:120']);
        return $this->json(app(RaLiveChatQuotes::class)->lookup((int) $x->thread->ra_shop_id, (int) $x->thread->ra_branch_id, $x->thread->channel, $q,
            $x->thread->storefront_account_id ? (int) $x->thread->storefront_account_id : null));
    }
}
