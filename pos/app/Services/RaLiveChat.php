<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Website live chat between storefront visitors (retail and trade websites) and the shop's POS staff.
 * Separate from POS Help (Live help screen sharing) and the platform support desk.
 *
 * Human chat is the default. AI replies only happen when the platform gate (config ai_available) is on AND the shop
 * owner has switched "AI Chat Replies" on for the thread's channel and branch AND the thread is still in AI mode.
 * Every AI post re-checks all of that inside a locked transaction, so switching off or a staff takeover stops a
 * queued or in-flight model reply from appearing.
 */
final class RaLiveChat
{
    public const CHANNELS = ['retail', 'trade'];
    public const HANDOFF_REASONS = ['customer_request', 'complex', 'uncertain', 'sensitive', 'tool_failure', 'ai_timeout', 'ai_switched_off', 'staff_takeover'];

    public static function enabled(): bool { return (bool) config('ra_live_chat.enabled'); }
    public static function aiAvailable(): bool { return self::enabled() && (bool) config('ra_live_chat.ai_available'); }

    // ---- settings ------------------------------------------------------------------------------------------

    public static function settings(int $shop): object
    {
        $row = DB::table('ra_live_chat_settings')->where('ra_shop_id', $shop)->first();
        $s = (object) ['enabled' => false, 'ai_replies_enabled' => false, 'ai_channels' => self::CHANNELS, 'ai_branch_ids' => null,
            'welcome_message' => null, 'offline_message' => null];
        if ($row) {
            $s->enabled = (bool) $row->enabled;
            $s->ai_replies_enabled = (bool) $row->ai_replies_enabled;
            $s->ai_channels = array_values(array_intersect(self::CHANNELS, (array) json_decode((string) $row->ai_channels, true)));
            $s->ai_branch_ids = $row->ai_branch_ids === null ? null : array_map('intval', (array) json_decode($row->ai_branch_ids, true));
            $s->welcome_message = $row->welcome_message;
            $s->offline_message = $row->offline_message;
        }
        return $s;
    }

    /** Chat is offered on this shop's website. */
    public static function liveFor(int $shop): bool
    {
        return self::enabled() && self::settings($shop)->enabled
            && (!config('ra_live_chat.test_addresses_only') || \App\Support\RaDedicatedStorefront::testAddress())
            && !\App\Support\RaDedicatedStorefront::previewOnly() // such an address refuses every message
            && DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists();
    }

    /** AI may answer new messages for this shop, branch and channel (the thread's own mode is checked separately). */
    public static function aiEligible(int $shop, int $branch, string $channel): bool
    {
        if (!self::aiAvailable()) return false;
        $s = self::settings($shop);
        return $s->enabled && $s->ai_replies_enabled && in_array($channel, $s->ai_channels, true)
            && ($s->ai_branch_ids === null || in_array($branch, $s->ai_branch_ids, true));
    }

    public function saveSettings($owner, array $in): void
    {
        $shop = (int) $owner->ra_shop_id;
        $branches = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->pluck('id')->map(fn ($i) => (int) $i)->all();
        $before = self::settings($shop);
        $eva = RaLiveChatEva::settings($shop);
        $evaMode = in_array($in['eva_mode'] ?? null, RaLiveChatEva::MODES, true) ? $in['eva_mode'] : $eva->mode;
        $evaTopics = isset($in['eva_mode']) ? array_values(array_intersect(array_keys(RaLiveChatEva::TOPICS), (array) ($in['eva_topics'] ?? []))) : $eva->topics;
        if ($evaMode === 'auto' && !$evaTopics) throw ValidationException::withMessages(['eva_topics' => 'Tick at least one thing Eva may answer by herself, or choose "Ask me first".']);
        $wantAi = (bool) ($in['ai_replies_enabled'] ?? false);
        if ($wantAi && !self::aiAvailable()) {
            throw ValidationException::withMessages(['ai_replies_enabled' => 'AI Chat Replies are not available yet.']);
        }
        $channels = array_values(array_intersect(self::CHANNELS, (array) ($in['ai_channels'] ?? [])));
        if ($wantAi && !$channels) throw ValidationException::withMessages(['ai_channels' => 'Choose at least one website for AI replies.']);
        $branchIds = null;
        if (!empty($in['ai_branch_ids'])) {
            $branchIds = array_values(array_intersect($branches, array_map('intval', (array) $in['ai_branch_ids'])));
            if (!$branchIds) throw ValidationException::withMessages(['ai_branch_ids' => 'Choose a branch from your shop.']);
        }
        $clean = fn ($v) => ($v = trim(self::clean((string) $v, 500))) === '' ? null : $v;
        DB::transaction(function () use ($shop, $owner, $in, $wantAi, $channels, $branchIds, $clean, $before, $evaMode, $evaTopics) {
            DB::table('ra_live_chat_settings')->updateOrInsert(['ra_shop_id' => $shop], [
                'enabled' => (bool) ($in['enabled'] ?? false), 'ai_replies_enabled' => $wantAi,
                'ai_channels' => json_encode($channels ?: self::CHANNELS), 'ai_branch_ids' => $branchIds === null ? null : json_encode($branchIds),
                'welcome_message' => $clean($in['welcome_message'] ?? ''), 'offline_message' => $clean($in['offline_message'] ?? ''),
                'eva_mode' => $evaMode, 'eva_topics' => json_encode($evaTopics),
                'updated_by' => $owner->id, 'updated_at' => now(), 'created_at' => now()]);
            if ($evaMode === 'off') DB::table('ra_live_chat_threads')->where('ra_shop_id', $shop)->whereNotNull('eva_draft')->update(['eva_draft' => null]);
            // Anything no longer in scope goes back to staff, and queued or in-flight model replies are dropped.
            $threads = DB::table('ra_live_chat_threads')->where('ra_shop_id', $shop)->where('mode', 'ai')->lockForUpdate()->get();
            foreach ($threads as $t) {
                if (!self::aiEligible($shop, (int) $t->ra_branch_id, $t->channel)) $this->toHuman($t, 'ai_switched_off', null, false);
            }
            self::audit($shop, null, (int) $owner->id, 'settings_saved', ['enabled' => (bool) ($in['enabled'] ?? false), 'ai_replies' => $wantAi,
                'ai_was' => $before->ai_replies_enabled, 'eva' => $evaMode, 'eva_topics' => $evaTopics, 'channels' => $channels, 'branches' => $branchIds]);
        });
    }

    /** The name customers see on the website chat icon and panel. */
    public const AGENT_NAME = 'Repair Agent';

    /** Repair Agent asks the owner once before it replies to website chats; "Not now" waits this many days. */
    public const ASK_AGAIN_DAYS = 7;

    public static function shouldAskOwner($owner): bool
    {
        if (!$owner || $owner->ra_role !== 'owner' || !self::aiAvailable()) return false;
        $s = self::settings((int) $owner->ra_shop_id);
        return $s->enabled && !$s->ai_replies_enabled && !\Illuminate\Support\Facades\Cache::has('live-chat-agent-ask:'.$owner->ra_shop_id);
    }

    /** The owner's answer to Repair Agent's request: allow turns AI replies on with the shop's other settings unchanged. */
    public function answerAgentRequest($owner, bool $allow): void
    {
        $shop = (int) $owner->ra_shop_id;
        if (!$allow) {
            \Illuminate\Support\Facades\Cache::put('live-chat-agent-ask:'.$shop, true, now()->addDays(self::ASK_AGAIN_DAYS));
            self::audit($shop, null, (int) $owner->id, 'agent_request_declined', []);
            return;
        }
        $s = self::settings($shop);
        $this->saveSettings($owner, ['enabled' => $s->enabled, 'ai_replies_enabled' => true, 'ai_channels' => $s->ai_channels,
            'ai_branch_ids' => $s->ai_branch_ids, 'welcome_message' => $s->welcome_message, 'offline_message' => $s->offline_message]);
    }

    // ---- staff access ----------------------------------------------------------------------------------------

    /** An active member of an approved shop in a chat role, not a support-access session. */
    public static function staff($u): bool
    {
        return $u && !$u->trashed() && $u->ra_shop_id && $u->ra_status === 'active' && empty($u->ra_support_grant_id)
            && in_array($u->ra_role, (array) config('ra_live_chat.staff_roles'), true)
            && DB::table('ra_shops')->where('id', $u->ra_shop_id)->where('status', 'approved')->exists();
    }

    /** Branches whose chats this person may read and answer: every active branch for the owner, assigned ones otherwise. */
    public static function branchIds($u): array
    {
        if (!self::staff($u)) return [];
        $q = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->where('is_active', 1)->whereNull('deleted_at');
        if ($u->ra_role !== 'owner') {
            $q->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $u->ra_shop_id)->where('user_id', $u->id)->select('ra_branch_id'));
        }
        return $q->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /** The thread if this person may see it; 404 otherwise so other shops' and branches' ids are not confirmed. */
    public function staffThread($u, int $id, bool $lock = false): object
    {
        abort_unless(self::staff($u), 403);
        $q = DB::table('ra_live_chat_threads')->where('id', $id)->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_branch_id', self::branchIds($u));
        $t = ($lock ? $q->lockForUpdate() : $q)->first();
        abort_unless($t, 404);
        return $t;
    }

    public function inbox($u, string $filter = 'open')
    {
        $q = DB::table('ra_live_chat_threads as t')->leftJoin('ra_branches as b', 'b.id', '=', 't.ra_branch_id')
            ->leftJoin('users as a', 'a.id', '=', 't.assigned_user_id')
            ->where('t.ra_shop_id', $u->ra_shop_id)->whereIn('t.ra_branch_id', self::branchIds($u));
        match ($filter) {
            'unread' => $q->where('t.status', 'open')->where('t.staff_unread', '>', 0),
            'mine' => $q->where('t.status', 'open')->where('t.assigned_user_id', $u->id),
            'unassigned' => $q->where('t.status', 'open')->whereNull('t.assigned_user_id'),
            'waiting' => $q->where('t.status', 'open')->where('t.mode', 'human')->where('t.waiting', true),
            'ai' => $q->where('t.status', 'open')->where('t.mode', 'ai'),
            'closed' => $q->where('t.status', 'closed'),
            default => $q->where('t.status', 'open'),
        };
        return $q->orderByDesc('t.last_message_at')->limit(200)
            ->get(['t.*', 'b.name as branch_name', 'a.name as assigned_name']);
    }

    public static function unreadCount($u): int
    {
        if (!self::enabled() || !self::staff($u)) return 0;
        return (int) DB::table('ra_live_chat_threads')->where('ra_shop_id', $u->ra_shop_id)->whereIn('ra_branch_id', self::branchIds($u))
            ->where('status', 'open')->where(fn ($q) => $q->where('staff_unread', '>', 0)->orWhere(fn ($w) => $w->where('mode', 'human')->where('waiting', true)))->count();
    }

    public static function touchPresence($u): void
    {
        DB::table('ra_live_chat_presence')->updateOrInsert(['user_id' => $u->id], ['ra_shop_id' => $u->ra_shop_id, 'seen_at' => now()]);
    }

    /** Someone who may answer this branch's chats had the inbox open recently. */
    public static function staffOnline(int $shop, int $branch): bool
    {
        $since = now()->subSeconds((int) config('ra_live_chat.presence_seconds', 180));
        return DB::table('ra_live_chat_presence as p')->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('p.ra_shop_id', $shop)->where('p.seen_at', '>=', $since)
            ->where('u.ra_shop_id', $shop)->where('u.ra_status', 'active')->whereNull('u.deleted_at')
            ->whereIn('u.ra_role', (array) config('ra_live_chat.staff_roles'))
            ->where(fn ($q) => $q->where('u.ra_role', 'owner')->orWhereExists(fn ($e) => $e->selectRaw('1')->from('ra_branch_user as bu')
                ->whereColumn('bu.user_id', 'u.id')->where('bu.ra_shop_id', $shop)->where('bu.ra_branch_id', $branch)))
            ->exists();
    }

    // ---- messages ----------------------------------------------------------------------------------------------

    /** Plain text only: control characters removed (except new lines), trimmed and capped. */
    public static function clean(string $text, ?int $max = null): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[^\P{C}\n]+/u', '', $text) ?? '';
        $text = preg_replace("/\n{3,}/", "\n\n", trim($text)) ?? '';
        return mb_substr($text, 0, $max ?? (int) config('ra_live_chat.max_message_chars', 2000));
    }

    private static function token(?string $token): ?string
    {
        $token = (string) $token;
        return preg_match('/^[A-Za-z0-9_-]{16,64}$/', $token) ? $token : null;
    }

    /** Insert a message once per (thread, client token); returns [message, created]. */
    private function insertMessage(object $t, string $sender, string $body, ?string $token, ?int $userId = null, ?string $label = null): array
    {
        if ($token !== null && ($prior = DB::table('ra_live_chat_messages')->where('thread_id', $t->id)->where('client_token', $token)->first())) {
            return [$prior, false];
        }
        $id = DB::table('ra_live_chat_messages')->insertGetId(['thread_id' => $t->id, 'ra_shop_id' => $t->ra_shop_id, 'sender' => $sender,
            'user_id' => $userId, 'sender_label' => $label, 'body' => $body, 'client_token' => $token, 'created_at' => now()]);
        return [DB::table('ra_live_chat_messages')->find($id), true];
    }

    private function system(object $t, string $body): void
    {
        $this->insertMessage($t, 'system', $body, null);
        DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['visitor_unread' => DB::raw('visitor_unread + 1'), 'last_message_at' => now(), 'updated_at' => now()]);
    }

    public static function present(object $m, string $viewer = 'visitor'): array
    {
        $who = match ($m->sender) {
            'visitor' => $viewer === 'visitor' ? 'You' : 'Customer',
            'staff' => ($m->sender_label ?: 'Team member').' (team)',
            'ai' => $m->sender_label && !RaAppWeb::noEva() ? $m->sender_label.' (automated)' : 'Automated assistant',
            default => 'Update',
        };
        $body = $m->body;
        if (in_array($m->sender, ['ai', 'system'], true) && RaAppWeb::noEva()) $body = strtr($body, ['Eva, our automated assistant,' => 'Our automated assistant', 'Eva is our automated' => 'This is our automated', "I'm Eva, the shop's" => "I'm the shop's"]);
        return ['id' => (int) $m->id, 'sender' => $m->sender, 'label' => $who, 'body' => $body, 'at' => \Illuminate\Support\Carbon::parse($m->created_at)->toIso8601String()];
    }

    public function messages(object $t, int $after = 0, string $viewer = 'visitor'): array
    {
        return DB::table('ra_live_chat_messages')->where('thread_id', $t->id)->where('id', '>', $after)->orderBy('id')->limit(200)->get()
            ->map(fn ($m) => self::present($m, $viewer))->all();
    }

    // ---- visitor side ------------------------------------------------------------------------------------------

    /** Start a conversation. Returns [thread, key]; the key is shown once and lets this visitor alone read the thread. */
    public function start(int $shop, int $branch, string $channel, array $in, ?int $accountId, ?string $host): array
    {
        abort_unless(self::liveFor($shop), 404);
        if (!in_array($channel, self::CHANNELS, true)) throw ValidationException::withMessages(['channel' => 'Unknown website.']);
        $name = self::clean((string) ($in['name'] ?? ''), 60);
        if ($name === '') throw ValidationException::withMessages(['name' => 'Tell us your name.']);
        $email = trim((string) ($in['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw ValidationException::withMessages(['email' => 'Enter a valid email address or leave it empty.']);
        $body = self::clean((string) ($in['message'] ?? ''));
        if ($body === '') throw ValidationException::withMessages(['message' => 'Type a message.']);
        $token = self::token($in['client_token'] ?? null);
        if (!$token) throw ValidationException::withMessages(['message' => 'Please reload the page and try again.']);

        $key = Str::random(48);
        $ai = self::aiEligible($shop, $branch, $channel);
        $t = DB::transaction(function () use ($shop, $branch, $channel, $name, $email, $accountId, $host, $key, $ai, $body, $token) {
            $id = DB::table('ra_live_chat_threads')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'channel' => $channel,
                'public_id' => Str::lower(Str::random(32)), 'visitor_key_hash' => hash('sha256', $key), 'visitor_name' => $name,
                'visitor_email' => $email ?: null, 'storefront_account_id' => $accountId, 'mode' => $ai ? 'ai' : 'human', 'waiting' => !$ai,
                'origin_host' => $host ? mb_substr($host, 0, 190) : null, 'created_at' => now(), 'updated_at' => now()]);
            $t = DB::table('ra_live_chat_threads')->find($id);
            $this->welcome($t);
            $this->visitorMessage($t, $body, $token);
            DB::table('ra_live_chat_threads')->where('id', $id)->update(['visitor_unread' => 0]);
            self::audit($shop, $id, null, 'thread_started', ['channel' => $channel, 'branch' => $branch, 'mode' => $t->mode, 'signed_in' => (bool) $accountId]);
            return DB::table('ra_live_chat_threads')->find($id);
        });
        return [$t, $key];
    }

    /** One-time welcome: AI disclosure in AI mode, otherwise an honest online/offline note. */
    private function welcome(object $t): void
    {
        $s = self::settings((int) $t->ra_shop_id);
        if ($t->mode === 'ai') {
            $this->system($t, "You're chatting with an automated assistant. It can help with prices and common questions, and you can ask for a person at any time.");
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['ai_disclosed' => true]);
            return;
        }
        if (RaLiveChatEva::mayReply($t)) {
            $this->system($t, 'Eva, our automated assistant, can answer repair prices and opening hours. Our team answers everything else, and you can ask for a person at any time.');
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['ai_disclosed' => true]);
            return;
        }
        $this->system($t, self::staffOnline((int) $t->ra_shop_id, (int) $t->ra_branch_id)
            ? ($s->welcome_message ?: 'Thanks for your message. A member of the team will reply here shortly.')
            : ($s->offline_message ?: "We're offline right now. Leave your message and the team will reply here when they're back."));
    }

    /** The visitor's thread, checked against its key (constant-time); 404 for anything else. */
    public function visitorThread(int $shop, string $publicId, ?string $key): object
    {
        abort_unless(self::liveFor($shop) && preg_match('/^[a-z0-9]{32}$/', $publicId) && is_string($key) && $key !== '', 404);
        $t = DB::table('ra_live_chat_threads')->where('public_id', $publicId)->where('ra_shop_id', $shop)->first();
        abort_unless($t && hash_equals($t->visitor_key_hash, hash('sha256', $key)), 404);
        return $t;
    }

    public function visitorPost(object $t, array $in): array
    {
        $body = self::clean((string) ($in['body'] ?? ''));
        if ($body === '') throw ValidationException::withMessages(['body' => 'Type a message.']);
        $token = self::token($in['client_token'] ?? null);
        if (!$token) throw ValidationException::withMessages(['body' => 'Please reload the page and try again.']);
        $recent = DB::table('ra_live_chat_messages')->where('thread_id', $t->id)->where('sender', 'visitor')->where('created_at', '>=', now()->subMinute())->count();
        if ($recent >= (int) config('ra_live_chat.visitor_messages_per_minute', 12)
            && !DB::table('ra_live_chat_messages')->where('thread_id', $t->id)->where('client_token', $token)->exists()) {
            throw ValidationException::withMessages(['body' => 'You are sending messages very quickly. Please wait a moment.']);
        }
        return DB::transaction(function () use ($t, $body, $token) {
            $t = DB::table('ra_live_chat_threads')->where('id', $t->id)->lockForUpdate()->first();
            return $this->visitorMessage($t, $body, $token);
        });
    }

    /** Inside a transaction. Reopens a closed thread, counts it unread, and queues an AI job when AI may answer. */
    private function visitorMessage(object $t, string $body, string $token): array
    {
        [$m, $created] = $this->insertMessage($t, 'visitor', $body, $token);
        if (!$created) return self::present($m);
        DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['status' => 'open', 'staff_unread' => DB::raw('staff_unread + 1'),
            'waiting' => $t->mode === 'human', 'last_message_at' => now(), 'last_visitor_message_at' => now(), 'updated_at' => now()]);
        if ($t->mode === 'ai' && preg_match('/\b(human|person|real person|agent|someone|staff|team member)\b/i', $body)) {
            $this->toHuman(DB::table('ra_live_chat_threads')->find($t->id), 'customer_request', null);
        } elseif ($t->mode === 'ai' && self::aiEligible((int) $t->ra_shop_id, (int) $t->ra_branch_id, $t->channel)) {
            // Only the newest message is answered: older queued jobs for this thread are superseded.
            DB::table('ra_live_chat_ai_jobs')->where('thread_id', $t->id)->where('status', 'queued')
                ->update(['status' => 'dropped', 'dropped_reason' => 'superseded', 'updated_at' => now()]);
            DB::table('ra_live_chat_ai_jobs')->insertOrIgnore(['thread_id' => $t->id, 'ra_shop_id' => $t->ra_shop_id, 'trigger_message_id' => $m->id,
                'status' => 'queued', 'created_at' => now(), 'updated_at' => now()]);
        } elseif ($t->mode === 'ai') {
            $this->toHuman(DB::table('ra_live_chat_threads')->find($t->id), 'ai_switched_off', null);
        } elseif (RaLiveChatEva::on((int) $t->ra_shop_id, (int) $t->ra_branch_id, $t->channel)) {
            $this->evaLooks(DB::table('ra_live_chat_threads')->find($t->id), $body, (int) $m->id);
        }
        return self::present($m);
    }

    /** Eva answers by herself where the owner allows it; otherwise her answer waits for a tap. Anything she can't answer stays with the team. */
    private function evaLooks(object $t, string $body, int $message): void
    {
        try { $a = app(RaLiveChatEva::class)->answer($t, $body); } catch (\Throwable $e) { report($e); $a = null; }
        $may = RaLiveChatEva::mayReply($t);
        $s = RaLiveChatEva::settings((int) $t->ra_shop_id);
        if ($a && $may && !array_diff($a['topics'], $s->topics)) {
            $this->evaSays($t, $a['text'], 'eva-'.$message);
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['eva_state' => json_encode($a['state']), 'eva_draft' => null, 'waiting' => false, 'staff_unread' => DB::raw('CASE WHEN staff_unread > 0 THEN staff_unread - 1 ELSE 0 END')]);
            return;
        }
        DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['eva_draft' => $a['text'] ?? null] + ($a ? ['eva_state' => json_encode($a['state'])] : []));
        // Tell the customer once that this one is for the team, so nobody is left waiting for Eva.
        if ($may && ($state = json_decode((string) $t->eva_state, true) ?: []) !== null && empty($state['told'])) {
            $this->system($t, self::staffOnline((int) $t->ra_shop_id, (int) $t->ra_branch_id) ? "I've passed this to our team. A member of staff will reply here shortly."
                : "I've passed this to our team. We're offline right now, so a member of staff will reply here when they're back.");
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['eva_state' => json_encode(['told' => true] + (($a['state'] ?? null) ?: $state))]);
        }
    }

    private function evaSays(object $t, string $body, string $token): array
    {
        if (!$t->ai_disclosed) {
            $this->system($t, 'Eva is our automated assistant. You can ask for a person at any time.');
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['ai_disclosed' => true]);
        }
        [$m, $new] = $this->insertMessage($t, 'ai', $body, $token, null, RaLiveChatEva::NAME);
        if ($new) {
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['visitor_unread' => DB::raw('visitor_unread + 1'), 'last_message_at' => now(), 'updated_at' => now()]);
            self::audit((int) $t->ra_shop_id, (int) $t->id, null, 'eva_replied', []);
        }
        return self::present($m, 'staff');
    }

    /** Staff tapped "Send this": Eva's waiting reply goes to the customer as Eva's. */
    public function sendDraft($u, int $id, string $seen): array
    {
        return DB::transaction(function () use ($u, $id, $seen) {
            $t = $this->staffThread($u, $id, true);
            abort_unless($t->eva_draft && $t->status === 'open' && hash_equals(md5($t->eva_draft), $seen), 409, 'This suggestion has changed. Look at the chat again.');
            $m = $this->evaSays($t, $t->eva_draft, 'eva-ok-'.md5($t->eva_draft.$t->last_visitor_message_at));
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['eva_draft' => null, 'waiting' => false, 'staff_unread' => 0]);
            self::audit((int) $t->ra_shop_id, (int) $t->id, (int) $u->id, 'eva_reply_allowed', []);
            return $m;
        });
    }

    public function visitorRead(object $t): void
    {
        DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['visitor_unread' => 0]);
    }

    /** Status shown on the widget before a conversation starts. */
    public static function publicStatus(int $shop, int $branch, string $channel): array
    {
        $s = self::settings($shop);
        $online = self::staffOnline($shop, $branch);
        $eva = RaLiveChatEva::on($shop, $branch, $channel) && RaLiveChatEva::settings($shop)->mode === 'auto';
        $automated = $eva || self::aiEligible($shop, $branch, $channel);
        // Short messages the chat icon shows one at a time on each visit (plain text; the widget writes them with textContent).
        $tips = [$s->welcome_message ?: 'Hi, I\'m '.self::AGENT_NAME.'. How can we help?',
            $automated ? 'Ask me for a repair price, for example a screen or battery.' : 'Ask about repairs, prices or your order.',
            $online ? 'Our team is online now.' : 'Leave a message and the team will reply here.'];
        return ['enabled' => true, 'online' => $online, 'automated' => $automated, 'agentName' => self::AGENT_NAME, 'tips' => $tips,
            'note' => $online ? 'A member of the team is online.' : ($s->offline_message ?: "We're offline right now. Leave a message and the team will reply here when they're back.")];
    }

    // ---- staff side ---------------------------------------------------------------------------------------------

    public function staffRead($u, object $t): void
    {
        DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['staff_unread' => 0]);
    }

    /** A staff reply. Takes the thread over from AI first, so no model reply can appear after it. */
    public function staffReply($u, int $id, array $in): array
    {
        $body = self::clean((string) ($in['body'] ?? ''));
        if ($body === '') throw ValidationException::withMessages(['body' => 'Type a reply.']);
        $token = self::token($in['client_token'] ?? null);
        if (!$token) throw ValidationException::withMessages(['body' => 'Please reload the page and try again.']);
        return DB::transaction(function () use ($u, $id, $body, $token) {
            $t = $this->staffThread($u, $id, true);
            if ($t->mode === 'ai') $t = $this->toHuman($t, 'staff_takeover', (int) $u->id, false);
            [$m, $created] = $this->insertMessage($t, 'staff', $body, $token, (int) $u->id, self::firstName((string) $u->name));
            if ($created) {
                DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['status' => 'open', 'waiting' => false, 'staff_unread' => 0, 'eva_draft' => null,
                    'visitor_unread' => DB::raw('visitor_unread + 1'), 'assigned_user_id' => $t->assigned_user_id ?: $u->id,
                    'last_message_at' => now(), 'last_staff_message_at' => now(), 'updated_at' => now()]);
                self::audit((int) $t->ra_shop_id, (int) $t->id, (int) $u->id, 'staff_replied', []);
            }
            return self::present($m, 'staff');
        });
    }

    private static function firstName(string $name): string
    {
        return mb_substr(trim(strtok(trim($name), ' ') ?: 'Team member'), 0, 40);
    }

    public function assign($u, int $id, ?int $userId): void
    {
        DB::transaction(function () use ($u, $id, $userId) {
            $t = $this->staffThread($u, $id, true);
            if ($userId !== null) {
                $ok = DB::table('users')->where('id', $userId)->where('ra_shop_id', $u->ra_shop_id)->where('ra_status', 'active')->whereNull('deleted_at')
                    ->whereIn('ra_role', (array) config('ra_live_chat.staff_roles'))->first();
                if (!($ok && ($ok->ra_role === 'owner' || DB::table('ra_branch_user')->where('user_id', $userId)
                    ->where('ra_shop_id', $u->ra_shop_id)->where('ra_branch_id', $t->ra_branch_id)->exists()))) {
                    throw ValidationException::withMessages(['user_id' => 'That person does not work at this branch, so they cannot answer its chats.']);
                }
            }
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['assigned_user_id' => $userId, 'updated_at' => now()]);
            self::audit((int) $t->ra_shop_id, (int) $t->id, (int) $u->id, $userId ? 'assigned' : 'unassigned', ['to' => $userId]);
        });
    }

    public function setStatus($u, int $id, string $status): void
    {
        DB::transaction(function () use ($u, $id, $status) {
            $t = $this->staffThread($u, $id, true);
            if ($status === 'closed') {
                $this->dropJobs($t, 'closed');
                DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['status' => 'closed', 'mode' => 'human', 'waiting' => false, 'staff_unread' => 0, 'eva_draft' => null, 'updated_at' => now()]);
            } else {
                DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['status' => 'open', 'updated_at' => now()]);
            }
            self::audit((int) $t->ra_shop_id, (int) $t->id, (int) $u->id, $status === 'closed' ? 'closed' : 'reopened', []);
        });
    }

    public function takeOver($u, int $id): void
    {
        DB::transaction(function () use ($u, $id) {
            $t = $this->staffThread($u, $id, true);
            if ($t->mode === 'ai') $this->toHuman($t, 'staff_takeover', (int) $u->id);
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['assigned_user_id' => $t->assigned_user_id ?: $u->id, 'updated_at' => now()]);
        });
    }

    /** Explicit return to AI by staff, only while AI replies are allowed for this thread. */
    public function returnToAi($u, int $id): void
    {
        DB::transaction(function () use ($u, $id) {
            $t = $this->staffThread($u, $id, true);
            abort_unless(in_array($u->ra_role, ['owner', 'manager'], true), 403);
            if (!self::aiEligible((int) $t->ra_shop_id, (int) $t->ra_branch_id, $t->channel)) {
                throw ValidationException::withMessages(['mode' => 'AI Chat Replies are switched off for this website or branch.']);
            }
            if ($t->status !== 'open' || $t->mode === 'ai') return;
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['mode' => 'ai', 'waiting' => false, 'handoff_reason' => null, 'updated_at' => now()]);
            if (!$t->ai_disclosed) {
                DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['ai_disclosed' => true]);
                $this->system($t, "You're now chatting with an automated assistant. You can ask for a person at any time.");
            }
            self::audit((int) $t->ra_shop_id, (int) $t->id, (int) $u->id, 'returned_to_ai', []);
        });
    }

    // ---- AI and handoff --------------------------------------------------------------------------------------

    private function dropJobs(object $t, string $reason): int
    {
        return DB::table('ra_live_chat_ai_jobs')->where('thread_id', $t->id)->whereIn('status', ['queued', 'claimed'])
            ->update(['status' => 'dropped', 'dropped_reason' => $reason, 'updated_at' => now()]);
    }

    /**
     * Hand the same thread to people: AI mode off, pending model jobs dropped, the team alerted (unread and waiting),
     * and an honest note to the visitor. Call inside a transaction with the thread locked.
     */
    public function toHuman(object $t, string $reason, ?int $actor, bool $tellVisitor = true): object
    {
        $reason = in_array($reason, self::HANDOFF_REASONS, true) ? $reason : 'uncertain';
        $dropped = $this->dropJobs($t, $reason);
        $wasAi = $t->mode === 'ai';
        DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['mode' => 'human', 'handoff_reason' => $reason, 'waiting' => $reason !== 'staff_takeover',
            'staff_unread' => DB::raw('staff_unread + '.($reason === 'staff_takeover' ? 0 : 1)), 'updated_at' => now()]);
        if ($tellVisitor && $reason !== 'staff_takeover') {
            $this->system($t, self::staffOnline((int) $t->ra_shop_id, (int) $t->ra_branch_id)
                ? "I've passed your conversation to the team. A member of staff will reply here shortly."
                : "I've passed your conversation to the team. We're offline right now, so a member of staff will reply here when they're back.");
        }
        self::audit((int) $t->ra_shop_id, (int) $t->id, $actor, 'handoff', ['reason' => $reason, 'was_ai' => $wasAi, 'jobs_dropped' => $dropped]);
        return DB::table('ra_live_chat_threads')->find($t->id);
    }

    public function visitorAsksForPerson(object $t): void
    {
        DB::transaction(function () use ($t) {
            $t = DB::table('ra_live_chat_threads')->where('id', $t->id)->lockForUpdate()->first();
            $eva = RaLiveChatEva::mayReply($t);
            if ($t->mode === 'ai' || $eva || !$t->waiting) $this->toHuman($t, 'customer_request', null, $t->mode === 'ai' || $eva);
        });
    }

    /** Claimed jobs not answered in time go to staff (also run from the inbox poll and the worker claim). */
    public function expireClaims(): int
    {
        $n = 0;
        $old = DB::table('ra_live_chat_ai_jobs')->where('status', 'claimed')->where('claimed_at', '<', now()->subSeconds((int) config('ra_live_chat.ai_claim_ttl', 45)))->pluck('thread_id')->unique();
        foreach ($old as $threadId) {
            DB::transaction(function () use ($threadId, &$n) {
                $t = DB::table('ra_live_chat_threads')->where('id', $threadId)->lockForUpdate()->first();
                if ($t && $t->mode === 'ai') { $this->toHuman($t, 'ai_timeout', null); $n++; }
                elseif ($t) $this->dropJobs($t, 'ai_timeout');
            });
        }
        return $n;
    }

    /** Worker: claim up to $limit queued jobs whose thread may still be answered by AI. */
    public function claim(int $limit): array
    {
        $this->expireClaims();
        $out = [];
        foreach (DB::table('ra_live_chat_ai_jobs')->where('status', 'queued')->orderBy('id')->limit(max(1, min(20, $limit)))->pluck('id') as $jobId) {
            DB::transaction(function () use ($jobId, &$out) {
                $job = DB::table('ra_live_chat_ai_jobs')->where('id', $jobId)->lockForUpdate()->first();
                if (!$job || $job->status !== 'queued') return;
                $t = DB::table('ra_live_chat_threads')->where('id', $job->thread_id)->lockForUpdate()->first();
                if (!$t || $t->mode !== 'ai' || $t->status !== 'open' || RaPrivacyLock::websitePaused((int) $t->ra_shop_id) || RaPrivacyLock::websiteOffline((int) $t->ra_shop_id) || !self::aiEligible((int) $t->ra_shop_id, (int) $t->ra_branch_id, $t->channel)) {
                    DB::table('ra_live_chat_ai_jobs')->where('id', $jobId)->update(['status' => 'dropped', 'dropped_reason' => 'not_eligible', 'updated_at' => now()]);
                    return;
                }
                DB::table('ra_live_chat_ai_jobs')->where('id', $jobId)->update(['status' => 'claimed', 'claimed_at' => now(), 'updated_at' => now()]);
                // Minimal model context: no names, emails or account ids; only the conversation text and its scope.
                $history = DB::table('ra_live_chat_messages')->where('thread_id', $t->id)->whereIn('sender', ['visitor', 'staff', 'ai'])
                    ->orderByDesc('id')->limit(20)->get(['sender', 'body'])->reverse()->map(fn ($m) => ['role' => $m->sender === 'visitor' ? 'customer' : $m->sender, 'text' => $m->body])->values()->all();
                $out[] = ['job' => (int) $job->id, 'channel' => $t->channel, 'shop' => (string) DB::table('ra_shops')->where('id', $t->ra_shop_id)->value('name'),
                    'branch' => (string) DB::table('ra_branches')->where('id', $t->ra_branch_id)->value('name'), 'messages' => $history,
                    'answer_within_seconds' => (int) config('ra_live_chat.ai_claim_ttl', 45)];
                self::audit((int) $t->ra_shop_id, (int) $t->id, null, 'ai_job_claimed', ['job' => (int) $job->id]);
            });
        }
        return $out;
    }

    /** Worker: the job and its thread, for the quote lookup. */
    public static function job(int $jobId): object
    {
        $job = DB::table('ra_live_chat_ai_jobs')->where('id', $jobId)->first();
        abort_unless($job, 404);
        $t = DB::table('ra_live_chat_threads')->find($job->thread_id);
        abort_unless($t, 404);
        return (object) ['job' => $job, 'thread' => $t];
    }

    /**
     * Worker: post the model's answer. Re-checks the current opt-in, thread mode and job state under lock; a retry
     * with the same key returns the message already posted. Returns [status, message|null].
     */
    public function aiReply(int $jobId, array $in): array
    {
        $body = self::clean((string) ($in['body'] ?? ''));
        $key = self::token($in['idempotency_key'] ?? null);
        if ($body === '' || !$key) throw ValidationException::withMessages(['body' => 'A reply body and an idempotency_key (16 to 64 letters, digits, - or _) are required.']);
        return DB::transaction(function () use ($jobId, $body, $key) {
            $job = DB::table('ra_live_chat_ai_jobs')->where('id', $jobId)->lockForUpdate()->first();
            abort_unless($job, 404);
            if ($job->status === 'posted') {
                return $job->reply_key === $key ? ['posted', self::present(DB::table('ra_live_chat_messages')->find($job->reply_message_id))] : ['conflict', null];
            }
            if ($job->status !== 'claimed') return ['dropped', null];
            $t = DB::table('ra_live_chat_threads')->where('id', $job->thread_id)->lockForUpdate()->first();
            if (!$t || $t->mode !== 'ai' || $t->status !== 'open' || RaPrivacyLock::websitePaused((int) $t->ra_shop_id) || RaPrivacyLock::websiteOffline((int) $t->ra_shop_id) || !self::aiEligible((int) $t->ra_shop_id, (int) $t->ra_branch_id, $t->channel)) {
                DB::table('ra_live_chat_ai_jobs')->where('id', $job->id)->update(['status' => 'dropped', 'dropped_reason' => 'not_eligible', 'updated_at' => now()]);
                return ['dropped', null];
            }
            if (!$t->ai_disclosed) {
                // Never post a model reply that the visitor was not told about.
                $this->system($t, "You're chatting with an automated assistant. You can ask for a person at any time.");
                DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['ai_disclosed' => true]);
            }
            [$m] = $this->insertMessage($t, 'ai', $body, 'ai-job-'.$job->id);
            DB::table('ra_live_chat_ai_jobs')->where('id', $job->id)->update(['status' => 'posted', 'reply_key' => $key, 'reply_message_id' => $m->id, 'updated_at' => now()]);
            DB::table('ra_live_chat_threads')->where('id', $t->id)->update(['visitor_unread' => DB::raw('visitor_unread + 1'), 'last_message_at' => now(), 'updated_at' => now()]);
            self::audit((int) $t->ra_shop_id, (int) $t->id, null, 'ai_replied', ['job' => (int) $job->id]);
            return ['posted', self::present($m)];
        });
    }

    /** Worker: hand the thread to staff (complex, uncertain, sensitive, tool failure, customer request). */
    public function aiHandoff(int $jobId, string $reason): void
    {
        DB::transaction(function () use ($jobId, $reason) {
            $job = DB::table('ra_live_chat_ai_jobs')->where('id', $jobId)->lockForUpdate()->first();
            abort_unless($job, 404);
            $t = DB::table('ra_live_chat_threads')->where('id', $job->thread_id)->lockForUpdate()->first();
            if ($t && $t->mode === 'ai') $this->toHuman($t, $reason, null);
            elseif ($t) $this->dropJobs($t, 'already_human');
        });
    }

    // ---- housekeeping ----------------------------------------------------------------------------------------

    /** Delete closed conversations older than the retention period. Returns the number removed. */
    public function purge(): int
    {
        $cut = now()->subDays(max(1, (int) config('ra_live_chat.retention_days', 365)));
        $n = 0;
        DB::table('ra_live_chat_threads')->where('status', 'closed')->where('last_message_at', '<', $cut)->orderBy('id')
            ->chunkById(200, function ($rows) use (&$n) {
                $ids = $rows->pluck('id')->all();
                DB::table('ra_live_chat_messages')->whereIn('thread_id', $ids)->delete();
                DB::table('ra_live_chat_ai_jobs')->whereIn('thread_id', $ids)->delete();
                DB::table('ra_live_chat_threads')->whereIn('id', $ids)->delete();
                $n += count($ids);
            });
        return $n;
    }

    public static function audit(int $shop, ?int $thread, ?int $user, string $action, array $details): void
    {
        DB::table('ra_live_chat_audit')->insert(['ra_shop_id' => $shop, 'thread_id' => $thread, 'user_id' => $user, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now()]);
    }
}
