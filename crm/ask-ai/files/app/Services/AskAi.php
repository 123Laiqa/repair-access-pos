<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Ask AI": office staff chat with the models on our own server. The server collects questions from the CRM (it calls
 * us, nothing calls it) and posts the answers back. The AI sees only the chat itself and the notes an administrator
 * writes: no clients, tickets or finance, and it cannot change anything.
 */
final class AskAi
{
    public const DAILY_LIMIT = 60;
    public const GIVE_UP_MINUTES = 15;
    private const LEASE_MINUTES = 6;
    private const HISTORY = 12;

    public const DEFAULT_NOTES = <<<'TXT'
You help the office staff of Soft Access. Soft Access makes Repair Access POS, a till, repair and stock system for phone and device repair shops in the UK, and also offers shops websites, Google Ads, social media and SEO.
Help with ideas, planning and writing: video topics, social posts, ad wording, emails, task lists and summaries.
Use simple British English and short answers. Give lists when asked for ideas.
You cannot see the CRM, clients, tickets or money, and you cannot do anything for the person. If you are asked for those, say so and tell them to look in the CRM.
If you are not sure of a fact, a price or a law, say so. Never make up facts, prices, reviews or customers.
TXT;

    public static function enabled(): bool
    {
        return Setting::get('feature.ask_ai', 'off') === 'on' && Schema::hasTable('ask_ai_messages');
    }

    public static function notes(): string
    {
        return Setting::get('ask_ai.notes') ?? self::DEFAULT_NOTES;
    }

    /** The server checks for questions every few seconds, so a gap means it is off. */
    public static function connected(): bool
    {
        return Cache::has('ask-ai-worker');
    }

    public static function usedToday(User $u): int
    {
        return DB::table('ask_ai_messages as m')->join('ask_ai_chats as c', 'c.id', '=', 'm.ask_ai_chat_id')
            ->where('c.user_id', $u->id)->where('m.role', 'user')->where('m.created_at', '>=', now()->startOfDay())->count();
    }

    public static function chats(User $u)
    {
        return DB::table('ask_ai_chats')->where('user_id', $u->id)->orderByDesc('updated_at')->limit(50)->get();
    }

    /** Only ever the person's own chat. */
    public static function chat(User $u, int $id): object
    {
        $c = DB::table('ask_ai_chats')->where('user_id', $u->id)->where('id', $id)->first();
        abort_unless($c, 404);
        return $c;
    }

    public static function messages(int $chat): array
    {
        self::giveUp();
        return DB::table('ask_ai_messages')->where('ask_ai_chat_id', $chat)->orderBy('id')->get(['id', 'role', 'body', 'status'])->all();
    }

    /** Saves the question and a waiting answer. Returns the chat id. */
    public static function ask(User $u, ?int $chatId, string $text): int
    {
        return DB::transaction(function () use ($u, $chatId, $text) {
            DB::table('users')->where('id', $u->id)->lockForUpdate()->first();
            abort_if(self::usedToday($u) >= self::DAILY_LIMIT, 429, 'You have reached today’s limit of '.self::DAILY_LIMIT.' questions.');
            if ($chatId) {
                self::chat($u, $chatId);
                abort_if(DB::table('ask_ai_messages')->where('ask_ai_chat_id', $chatId)->whereIn('status', ['waiting', 'working'])->exists(), 409, 'Wait for the answer first.');
                DB::table('ask_ai_chats')->where('id', $chatId)->update(['updated_at' => now()]);
            } else {
                $chatId = DB::table('ask_ai_chats')->insertGetId(['user_id' => $u->id, 'title' => mb_strimwidth(trim(preg_replace('/\s+/', ' ', $text)), 0, 70, '…'), 'created_at' => now(), 'updated_at' => now()]);
            }
            $row = ['ask_ai_chat_id' => $chatId, 'created_at' => now(), 'updated_at' => now()];
            DB::table('ask_ai_messages')->insert($row + ['role' => 'user', 'body' => $text, 'status' => 'sent']);
            DB::table('ask_ai_messages')->insert($row + ['role' => 'assistant', 'body' => null, 'status' => 'waiting']);
            return (int) $chatId;
        }, 3);
    }

    /** Questions nobody answered in time are closed, so nobody waits for ever and old ones aren't answered late. */
    private static function giveUp(): void
    {
        DB::table('ask_ai_messages')->whereIn('status', ['waiting', 'working'])->where('created_at', '<', now()->subMinutes(self::GIVE_UP_MINUTES))
            ->update(['status' => 'failed', 'body' => null, 'updated_at' => now()]);
    }

    // ---- the server's side ----

    public static function claim(string $run): ?array
    {
        self::seen(2);
        self::giveUp();
        $m = DB::transaction(function () use ($run) {
            $m = DB::table('ask_ai_messages')->where(fn ($q) => $q->where('status', 'waiting')
                ->orWhere(fn ($w) => $w->where('status', 'working')->where('lease_until', '<', now())))->orderBy('id')->lockForUpdate()->first();
            if ($m) DB::table('ask_ai_messages')->where('id', $m->id)->update(['status' => 'working', 'run_id' => $run,
                'lease_until' => now()->addMinutes(self::LEASE_MINUTES), 'updated_at' => now()]);
            return $m;
        }, 3);
        if (!$m) return null;
        self::seen(self::LEASE_MINUTES + 1); // it can't check in while it is writing a long answer
        $history = DB::table('ask_ai_messages')->where('ask_ai_chat_id', $m->ask_ai_chat_id)->where('id', '<', $m->id)->whereIn('status', ['sent', 'done'])
            ->orderByDesc('id')->limit(self::HISTORY)->get(['role', 'body'])->reverse()
            ->map(fn ($x) => ['role' => $x->role, 'content' => (string) $x->body])->values()->all();
        return ['id' => $m->id, 'messages' => array_merge([['role' => 'system', 'content' => self::notes()]], $history)];
    }

    private static function seen(int $minutes): void
    {
        Cache::put('ask-ai-worker', true, now()->addMinutes($minutes));
    }

    /** False when the question was closed or taken by another run: the answer is thrown away. */
    public static function answer(int $id, string $run, ?string $text, ?string $model): bool
    {
        self::seen(2);
        // Reasoning models put their thinking before the answer; staff should only see the answer.
        $text = $text === null ? '' : trim(preg_replace('#^.*?</think>#s', '', preg_replace('#<think>.*?</think>#s', '', $text)));
        return DB::table('ask_ai_messages')->where('id', $id)->where('run_id', $run)->where('status', 'working')->update([
            'status' => $text === '' ? 'failed' : 'done', 'body' => $text === '' ? null : mb_substr($text, 0, 15000),
            'model' => $model, 'updated_at' => now()]) === 1;
    }
}
