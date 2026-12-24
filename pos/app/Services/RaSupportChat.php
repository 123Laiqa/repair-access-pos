<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Repair Agent support chat (18 Dec 2026): a POS user chats with the Repair Access support team, answered in
 * Super Admin. Each user sees only their own conversations; nothing is emailed or sent anywhere else.
 */
class RaSupportChat
{
    public static function enabled(): bool
    {
        return (bool) config('ra_support_chat.enabled') && Schema::hasTable('ra_support_chat_threads');
    }

    /** An active shop user in a chat role, not a support-access session. */
    public static function shopUser($u): bool
    {
        return $u && !$u->trashed() && $u->ra_shop_id && $u->ra_status === 'active' && empty($u->ra_support_grant_id)
            && in_array($u->ra_role, (array) config('ra_support_chat.shop_roles'), true);
    }

    public static function supportUser($u): bool
    {
        return $u && $u->ra_role === 'super_admin' && $u->ra_status === 'active';
    }

    public static function agentName(): string
    {
        return (string) config('ra_support_chat.agent_name', 'Repair Agent');
    }

    public static function teamOnline(): bool
    {
        return Cache::has('support-chat-team-online');
    }

    public static function markTeamOnline(): void
    {
        Cache::put('support-chat-team-online', true, now()->addSeconds((int) config('ra_support_chat.presence_seconds', 180)));
    }

    /** The user's open conversation, if any. */
    public function current($u): ?object
    {
        return DB::table('ra_support_chat_threads')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)
            ->where('status', 'open')->orderByDesc('id')->first();
    }

    /** The user's latest conversation, open or closed, so they can read the support team's last reply. */
    public function latest($u): ?object
    {
        return DB::table('ra_support_chat_threads')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->orderByDesc('id')->first();
    }

    public function messages(object $t, int $after = 0): array
    {
        return DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->where('id', '>', $after)->orderBy('id')->limit(200)->get()
            ->map(function ($m) {
                $label = match ($m->sender) {
                    'shop' => 'You',
                    'support' => 'Repair Access support',
                    default => self::agentName(),
                };
                return ['id' => (int) $m->id, 'sender' => $m->sender, 'label' => $label, 'body' => $m->body.(($f = json_decode($m->data ?? '', true)) && $f['type'] === 'file' ? "\n[File: {$f['name']}]" : ''), 'at' => (string) $m->created_at];
            })->all();
    }

    public static function clean(string $body): string
    {
        $body = trim(preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", $body)) ?? '');
        $max = (int) config('ra_support_chat.max_message_chars', 2000);
        if ($body === '') throw ValidationException::withMessages(['body' => 'Type a message.']);
        if (mb_strlen($body) > $max) throw ValidationException::withMessages(['body' => "Keep messages under $max characters."]);
        return $body;
    }

    /** A shop user's message. Starts a conversation when none is open; the same client token never posts twice. */
    public function shopMessage($u, string $body, string $token): array
    {
        $body = self::clean($body);
        $key = 'support-chat:'.$u->id;
        if (RateLimiter::tooManyAttempts($key, (int) config('ra_support_chat.messages_per_minute', 12))) {
            throw ValidationException::withMessages(['body' => 'Too many messages. Please wait a moment.']);
        }
        RateLimiter::hit($key, 60);
        return DB::transaction(function () use ($u, $body, $token) {
            $t = $this->current($u);
            if (!$t) {
                $id = DB::table('ra_support_chat_threads')->insertGetId(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'status' => 'open',
                    'created_at' => now(), 'updated_at' => now()]);
                $t = DB::table('ra_support_chat_threads')->find($id);
                DB::table('ra_support_chat_messages')->insert(['thread_id' => $id, 'sender' => 'system', 'created_at' => now(),
                    'body' => "Hi, I'm ".self::agentName().". I can point you to the right page, and the Repair Access support team reads this chat too. Please don't share passwords or card details in chat."]);
            }
            $done = DB::table('ra_support_chat_messages')->where('thread_id', $t->id)->where('client_token', $token)->first();
            if (!$done) {
                DB::table('ra_support_chat_messages')->insert(['thread_id' => $t->id, 'sender' => 'shop', 'user_id' => $u->id, 'body' => $body,
                    'client_token' => $token, 'created_at' => now()]);
                DB::table('ra_support_chat_threads')->where('id', $t->id)->update(['support_unread' => DB::raw('support_unread + 1'),
                    'last_message_at' => now(), 'updated_at' => now()]);
                $this->instantAnswer($u, $t, $body);
            }
            return [DB::table('ra_support_chat_threads')->find($t->id), !$done];
        });
    }

    /** Answers at once, unless a person from support has replied in this conversation: then they carry on without interruptions. */
    private function instantAnswer($u, object $t, string $body): void
    {
        if (!config('ra_support_chat.instant_answers')) return;
        $m = DB::table('ra_support_chat_messages')->where('thread_id', $t->id);
        if ((clone $m)->where('sender', 'support')->exists()) return;
        $told = (clone $m)->where('sender', 'system')->where('body', 'like', '%support team%')->count() > 1; // the opening message is the first
        DB::table('ra_support_chat_messages')->insert(['thread_id' => $t->id, 'sender' => 'system', 'created_at' => now(),
            'body' => RaSupportAnswers::reply($u, $body, $told)]);
    }

    public function shopRead(object $t): void
    {
        DB::table('ra_support_chat_threads')->where('id', $t->id)->update(['shop_unread' => 0]);
    }

    public function unreadFor($u): int
    {
        return (int) DB::table('ra_support_chat_threads')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->sum('shop_unread');
    }

    // ---- support team ----------------------------------------------------------------------------------------

    public function inbox(string $filter)
    {
        return DB::table('ra_support_chat_threads as t')->join('ra_shops as s', 's.id', '=', 't.ra_shop_id')->join('users as u', 'u.id', '=', 't.user_id')
            ->where('t.status', $filter === 'closed' ? 'closed' : 'open')
            ->orderByDesc(DB::raw('COALESCE(t.last_message_at, t.created_at)'))->limit(200)
            ->get(['t.*', 's.name as shop_name', 'u.name as user_name', 'u.ra_role as user_role']);
    }

    /** Open conversations with messages support has not read, for the Super Admin menu. */
    public static function waiting(): int
    {
        return DB::table('ra_support_chat_threads')->where('status', 'open')->where('support_unread', '>', 0)->count();
    }

    public function thread(int $id): object
    {
        $t = DB::table('ra_support_chat_threads as t')->join('ra_shops as s', 's.id', '=', 't.ra_shop_id')->join('users as u', 'u.id', '=', 't.user_id')
            ->where('t.id', $id)->first(['t.*', 's.name as shop_name', 'u.name as user_name', 'u.ra_role as user_role']);
        abort_unless($t, 404);
        return $t;
    }

    public function supportRead(object $t): void
    {
        DB::table('ra_support_chat_threads')->where('id', $t->id)->update(['support_unread' => 0]);
    }

    public function supportReply($admin, int $id, string $body, string $token): void
    {
        $body = self::clean($body);
        DB::transaction(function () use ($admin, $id, $body, $token) {
            $t = DB::table('ra_support_chat_threads')->where('id', $id)->lockForUpdate()->first();
            abort_unless($t, 404);
            abort_unless($t->status === 'open', 409, 'This conversation is closed.');
            if (DB::table('ra_support_chat_messages')->where('thread_id', $id)->where('client_token', $token)->exists()) return;
            DB::table('ra_support_chat_messages')->insert(['thread_id' => $id, 'sender' => 'support', 'user_id' => $admin->id, 'body' => $body,
                'client_token' => $token, 'created_at' => now()]);
            DB::table('ra_support_chat_threads')->where('id', $id)->update(['shop_unread' => DB::raw('shop_unread + 1'), 'assigned_to' => $t->assigned_to ?: $admin->id,
                'last_message_at' => now(), 'updated_at' => now()]);
        });
    }

    public function close($admin, int $id): void
    {
        $t = DB::table('ra_support_chat_threads')->where('id', $id)->first();
        abort_unless($t, 404);
        if ($t->status === 'closed') return;
        DB::table('ra_support_chat_messages')->insert(['thread_id' => $id, 'sender' => 'system', 'created_at' => now(),
            'body' => 'The support team closed this conversation. Send a new message any time to start another.']);
        DB::table('ra_support_chat_threads')->where('id', $id)->update(['status' => 'closed', 'closed_at' => now(), 'shop_unread' => DB::raw('shop_unread + 1'), 'updated_at' => now()]);
    }
}
