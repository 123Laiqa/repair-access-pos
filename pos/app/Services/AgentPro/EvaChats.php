<?php

namespace App\Services\AgentPro;

use App\Services\Hosting\RaCpanelProvisioner;
use App\Services\RaWebsiteLive;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps a shop's chats with Eva in that shop's own hosting account (owner, 27 Dec 2026), in a private folder beside its websites.
 * The words of a call wait in the POS only until they are in the folder. Typed chats stay in the POS too, where people read them.
 */
final class EvaChats
{
    private const FILES = 20; // written in one go; the rest follow ten minutes later

    public static function live(): bool
    {
        return !in_array(trim((string) config('ra_eva_shop_notes.chats')), ['', '0'], true) && Schema::hasTable('ra_eva_words');
    }

    public static function on(int $shop): bool
    {
        return $shop > 0 && self::live() && EvaVoice::named((string) config('ra_eva_shop_notes.chats'), $shop);
    }

    /** A call has started: only this person may add words to it, also for a while after it ends. */
    public static function open(object $u, string $call, int $seconds): ?string
    {
        if (!self::on((int) $u->ra_shop_id)) return null;
        Cache::put("eva-words:$call", [(int) $u->ra_shop_id, (int) $u->id], $seconds + 3600);
        return route('ra.eva.words', [], false);
    }

    /** @param array<int, array{n: int, who: string, text: string}> $lines */
    public static function add(object $u, string $call, array $lines): bool
    {
        if (!self::on((int) $u->ra_shop_id) || Cache::get("eva-words:$call") !== [(int) $u->ra_shop_id, (int) $u->id]) return false;
        DB::table('ra_eva_words')->insertOrIgnore(array_map(fn ($l) => ['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'call_id' => $call,
            'n' => $l['n'], 'who' => $l['who'], 'text' => self::safe($l['text']), 'created_at' => now()], $lines));
        return true;
    }

    /** Card numbers, passwords and codes never go into the file, whoever said them. */
    public static function safe(string $t): string
    {
        $t = preg_replace_callback('/(?<!\d)\d(?:[ -]?\d){12,18}(?!\d)/', fn ($m) => self::card($m[0]) ? '[card number left out]' : $m[0], $t) ?? $t;
        return preg_replace('/\b(password|passcode|pin|api key|token|secret|code)(\s*(?:is|:|=)\s*)(?=\S*\d)\S+/iu', '$1$2[left out]', $t) ?? $t;
    }

    private static function card(string $s): bool
    {
        $sum = 0;
        foreach (array_reverse(str_split(preg_replace('/\D/', '', $s))) as $i => $d) $sum += $i % 2 ? array_sum(str_split((string) (2 * $d))) : (int) $d;
        // An IMEI passes the same sum, and shops need those.
        return $sum % 10 === 0 && strlen(preg_replace('/\D/', '', $s)) !== 15;
    }

    public static function state(int $shop): object
    {
        return DB::table('ra_eva_chat_copies')->where('ra_shop_id', $shop)->first() ?? (object) ['typed_upto' => 0, 'problem' => null, 'saved_at' => null, 'tried_at' => null];
    }

    /** Every ten minutes. Returns how many files were written. */
    public static function copy(?RaCpanelProvisioner $cp = null): int
    {
        if (!self::live()) return 0;
        $n = 0; $cp ??= RaWebsiteLive::hosting();
        foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->get(['id', 'name', 'slug']) as $s) {
            $shop = (int) $s->id;
            if (!self::on($shop)) continue;
            $was = self::state($shop);
            if ($was->problem === 'not_connected' && $was->tried_at > now()->subDay()->toDateTimeString()) continue;
            $calls = self::calls($s); [$typed, $upto] = self::typed($s, (int) $was->typed_upto);
            if (!$calls && !$typed) continue;
            $save = fn (array $v) => DB::table('ra_eva_chat_copies')->updateOrInsert(['ra_shop_id' => $shop], $v + ['tried_at' => now(), 'updated_at' => now()]);
            try {
                if (!$cp || !($user = EvaShopNotes::account($cp, $shop))) { $save(['problem' => 'not_connected']); continue; }
                $top = (string) config('ra_eva_shop_notes.folder');
                $cp->ensureDir($user, $top);
                $cp->privateDir($user, $top); // only the hosting account itself can look inside
                $put = function (string $month, string $name, string $words) use ($cp, $user, $top, $s, &$n) {
                    $dir = "$top/$s->slug/chats/$month";
                    $cp->ensureDir($user, $dir);
                    $cp->writeFile($user, $dir, $name, $words);
                    if (trim((string) $cp->readFile($user, $dir, $name)) !== trim($words)) throw new \RuntimeException('The copy did not read back.');
                    $n++;
                };
                foreach ($calls as $c) {
                    $put($c['month'], $c['name'], $c['words']);
                    DB::table('ra_eva_words')->whereIn('id', $c['ids'])->delete();
                }
                foreach ($typed as $c) $put($c['month'], $c['name'], $c['words']);
                $save(['typed_upto' => $upto, 'problem' => null, 'saved_at' => now()]);
            } catch (\Throwable $e) {
                report(new \RuntimeException("Eva's chats for shop $shop were not saved (".class_basename($e).').')); // never the hosting's own words, never the chat's
                $save(['problem' => 'not_saved']);
            }
        }
        return $n;
    }

    /** Calls that have gone quiet, one file each. */
    private static function calls(object $s): array
    {
        $ready = DB::table('ra_eva_words')->where('ra_shop_id', $s->id)->groupBy('call_id')->havingRaw('MAX(created_at) < ?', [now()->subMinutes(5)->toDateTimeString()])
            ->orderByRaw('MIN(id)')->limit(self::FILES)->pluck('call_id');
        $out = [];
        foreach ($ready as $call) {
            $rows = DB::table('ra_eva_words')->where('ra_shop_id', $s->id)->where('call_id', $call)->orderBy('n')->get();
            $who = self::person($rows[0]->user_id); $at = self::uk($rows->min('created_at'));
            // The first line's number is in the name, so words that arrive late get a file of their own.
            $out[] = ['ids' => $rows->pluck('id')->all(), 'month' => $at->format('Y-m'), 'name' => $at->format('Y-m-d-Hi').'-call-'.substr($call, 0, 8).($rows[0]->n ? '-'.$rows[0]->n : '').'.txt',
                'words' => "Call with Eva\n$s->name\n".$at->format('l j F Y, g:i A')."\n\n".$rows->map(fn ($r) => ($r->who === 'me' ? $who : 'Eva').': '.$r->text)->implode("\n\n")."\n"];
        }
        return $out;
    }

    /** Typed chats with something new, one file for each chat and day, written whole. @return array{0: array, 1: int} */
    private static function typed(object $s, int $upto): array
    {
        $q = fn () => DB::table('ra_support_chat_messages as m')->join('ra_support_chat_threads as t', 't.id', '=', 'm.thread_id')->where('t.ra_shop_id', $s->id);
        if (!Schema::hasTable('ra_support_chat_messages')) return [[], $upto];
        $files = [];
        foreach ($q()->where('m.id', '>', $upto)->orderBy('m.id')->limit(500)->get(['m.id', 'm.thread_id', 'm.created_at']) as $m) {
            $day = self::uk($m->created_at)->format('Y-m-d'); $key = $m->thread_id.' '.$day;
            if (!isset($files[$key]) && count($files) >= self::FILES) break;
            $files[$key] = [(int) $m->thread_id, $day]; $upto = (int) $m->id;
        }
        $out = [];
        foreach ($files as [$thread, $day]) {
            $from = \Carbon\Carbon::parse($day, 'Europe/London');
            $rows = $q()->where('m.thread_id', $thread)->where('m.created_at', '>=', $from->copy()->utc()->toDateTimeString())->where('m.created_at', '<', $from->copy()->addDay()->utc()->toDateTimeString())
                ->orderBy('m.id')->get(['m.sender', 'm.user_id', 'm.body', 'm.created_at']);
            $name = fn ($r) => match ($r->sender) { 'shop' => self::person($r->user_id), 'system' => 'Repair Agent', default => 'Support team' };
            $out[] = ['month' => substr($day, 0, 7), 'name' => "$day-typed-chat-$thread.txt", 'words' => "Typed chat\n$s->name\n".$from->format('l j F Y')."\n\n"
                .$rows->filter(fn ($r) => trim((string) $r->body) !== '')->map(fn ($r) => self::uk($r->created_at)->format('g:i A').' '.$name($r).': '.self::safe(trim($r->body)))->implode("\n\n")."\n"];
        }
        return [$out, $upto];
    }

    private static function person(?int $id): string
    {
        return trim((string) ($id ? DB::table('users')->where('id', $id)->value('name') : '')) ?: 'Someone in the shop';
    }

    private static function uk(string $at): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse($at, 'UTC')->tz('Europe/London');
    }
}
