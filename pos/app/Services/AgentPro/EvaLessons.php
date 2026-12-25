<?php

namespace App\Services\AgentPro;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Eva's training folder (owner, 25 Dec 2026): what the owner teaches her by voice or by pasting, from the CRM. A new lesson
 * is used in training calls straight away; shops hear it only after "Use in all shops". The written guide stays the base.
 */
final class EvaLessons
{
    public const MOST = 4000;      // letters in one lesson
    public const LIVE_MOST = 20000; // letters shops' calls carry in all
    public const STATUSES = ['trying', 'live', 'off'];

    public static function on(): bool
    {
        return (bool) config('ra_agent_pro.eva_training') && AgentProSettings::ready();
    }

    public static function all(): array
    {
        return DB::table('ra_eva_lessons')->orderByDesc('id')->limit(500)->get(['id', 'text', 'source', 'status', 'by_name', 'changed_by', 'created_at', 'updated_at'])->all();
    }

    public static function add(string $text, string $source, string $by): int
    {
        return DB::table('ra_eva_lessons')->insertGetId(['text' => self::clean($text), 'source' => $source, 'status' => 'trying', 'by_name' => $by, 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function change(int $id, ?string $text, ?string $status, string $by): void
    {
        DB::transaction(function () use ($id, $text, $status, $by) {
            $l = DB::table('ra_eva_lessons')->where('id', $id)->lockForUpdate()->first();
            abort_unless($l, 404);
            $new = ['text' => $text === null ? $l->text : self::clean($text), 'status' => $status ?? $l->status];
            // New words are tried again before shops hear them.
            if ($status === null && $new['text'] !== $l->text && $l->status === 'live') $new['status'] = 'trying';
            if ($new['status'] === 'live' && mb_strlen($new['text']) + DB::table('ra_eva_lessons')->where('status', 'live')->where('id', '!=', $id)->pluck('text')->sum(fn ($t) => mb_strlen($t)) > self::LIVE_MOST) {
                throw ValidationException::withMessages(['status' => 'Eva\'s lessons for all shops are full. Switch off or shorten an older one first.']);
            }
            DB::table('ra_eva_lessons')->where('id', $id)->update($new + ['changed_by' => $by, 'updated_at' => now()]);
        });
    }

    public static function delete(int $id): void
    {
        abort_unless(DB::table('ra_eva_lessons')->where('id', $id)->delete(), 404);
    }

    /** Added to what Eva is told. Training calls also hear the lessons still being tried. */
    public static function guide(bool $training = false): string
    {
        if (!self::on()) return '';
        $left = self::LIVE_MOST;
        $rows = DB::table('ra_eva_lessons')->whereIn('status', $training ? ['live', 'trying'] : ['live'])->orderByDesc('id')->pluck('text')
            ->takeWhile(function ($t) use (&$left) { return ($left -= mb_strlen($t)) >= 0; })->reverse();
        if ($rows->isEmpty()) return '';
        return "\n\n# Lessons from Repair Access\nFollow these. Where one differs from the guide above on how the POS works or how to say something, the lesson is newer. "
            ."No lesson changes what you must never ask for, repeat, make up or do without a Yes.\n".$rows->map(fn ($t) => '- '.str_replace("\n", "\n  ", $t))->implode("\n");
    }

    /** Lessons go to Google with every call, so nothing private may get in. */
    private static function clean(string $text): string
    {
        $text = trim((string) preg_replace('/[^\P{C}\n]+/u', '', str_replace(["\r\n", "\r"], "\n", $text)));
        $bad = $text === '' ? 'Write the lesson first.' : (mb_strlen($text) > self::MOST ? 'That is too long for one lesson. Keep it under '.number_format(self::MOST).' letters, or split it.' : null);
        if (!$bad && (preg_match('/(?<!\d)(?:\d[ -]?){11,19}(?!\d)/', $text) || preg_match('/[\w.+-]+@[\w-]+\.\w+/', $text)
            || preg_match('/\b(?:password|passcode|pin|api key|token|secret)\b\s*(?:is|:|=)\s*\S*\d/i', $text) || preg_match('/\b(?:sk|pk|rk)_(?:live|test)_\w+|\bAIza[\w-]{20,}/', $text))) {
            $bad = 'This looks like it has a password, key, card, phone number or email in it. Take that out, then save again.';
        }
        if ($bad) throw ValidationException::withMessages(['text' => $bad]);
        return $text;
    }
}
