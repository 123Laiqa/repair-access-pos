<?php

namespace App\Services\AgentPro;

use App\Services\Hosting\RaCpanelProvisioner;
use App\Services\RaWebsiteLive;
use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * What Eva learns in one shop (owner, 26 Dec 2026: "save that training in SPT folder"). The owner or a manager tells her to
 * remember something about how their shop works; only calls in that shop hear it. The POS uses its own copy, so a call never
 * waits for the hosting. A second copy goes to a private folder in the shop's own hosting account.
 */
final class EvaShopNotes
{
    public static function live(): bool
    {
        return !in_array(trim((string) config('ra_eva_shop_notes.shops')), ['', '0'], true) && Schema::hasTable('ra_eva_shop_notes');
    }

    public static function on(?object $u): bool
    {
        return $u && $u->ra_shop_id && $u->ra_status === 'active' && in_array($u->ra_role, ['owner', 'manager'], true) && self::shop((int) $u->ra_shop_id) && EvaHands::on($u);
    }

    private static function shop(int $shop): bool
    {
        return $shop > 0 && self::live() && EvaVoice::named((string) config('ra_eva_shop_notes.shops'), $shop);
    }

    public static function all(int $shop): \Illuminate\Support\Collection
    {
        return DB::table('ra_eva_shop_notes')->where('ra_shop_id', $shop)->orderBy('id')->get(['id', 'text', 'created_at']);
    }

    public static function add(object $u, string $text): int
    {
        $text = EvaLessons::clean((string) preg_replace('/\s+/', ' ', $text));
        $stop = fn (string $m) => throw ValidationException::withMessages(['text' => $m]);
        if (mb_strlen($text) > (int) config('ra_eva_shop_notes.letters')) $stop('That is too long for one note. Split it into shorter ones.');
        return DB::transaction(function () use ($u, $text, $stop) {
            DB::table('ra_shops')->where('id', $u->ra_shop_id)->lockForUpdate()->first(); // two calls at once can't pass the limit
            $have = self::all((int) $u->ra_shop_id);
            if ($same = $have->first(fn ($n) => mb_strtolower($n->text) === mb_strtolower($text))) return (int) $same->id;
            if ($have->count() >= (int) config('ra_eva_shop_notes.max')) $stop('Eva remembers as much as she can for this shop. Delete an old note first.');
            return DB::table('ra_eva_shop_notes')->insertGetId(['ra_shop_id' => $u->ra_shop_id, 'text' => $text, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    public static function forget(object $u, int $id): bool
    {
        return (bool) DB::table('ra_eva_shop_notes')->where('ra_shop_id', $u->ra_shop_id)->where('id', $id)->delete();
    }

    /** Added to what she is told in this shop's calls. */
    public static function guide(object $u): string
    {
        $n = self::all((int) $u->ra_shop_id);
        return "\n\n".trim((string) file_get_contents(resource_path('eva/shop-notes.md')))."\n\n# What this shop asked you to remember\n"
            .($n->isEmpty() ? 'Nothing yet.' : "Follow these in this shop. None of them changes what you must never ask for, repeat, make up or do without a Yes.\n".$n->map(fn ($x) => "- $x->text")->implode("\n"));
    }

    /* ---- The copy in the shop's own hosting ---- */

    public static function folder(int $shop): object
    {
        return DB::table('ra_eva_shop_folders')->where('ra_shop_id', $shop)->first() ?? (object) ['hash' => null, 'problem' => null, 'saved_at' => null];
    }

    /** File name => words. The shop's own part of her training, and what the shop taught her. No customers, prices or sign-ins. */
    public static function files(int $shop): array
    {
        $own = \App\Services\Spt\RaSptDashboard::opens($shop) ? trim((string) file_get_contents(resource_path('eva/shops/old-dashboard.md'))) : 'Nothing special to this shop yet.';
        $notes = self::all($shop);
        return [
            'READ-ME.txt' => "This folder holds what Eva, the assistant in your Repair Access POS, has learned about working in your shop.\n"
                ."It is private: it is not part of any website.\nThe POS writes it again when something changes, so change it in the POS: search for \"What Eva remembers\".\n",
            'how-eva-works-here.md' => $own."\n",
            'what-this-shop-taught-eva.md' => "# What this shop asked Eva to remember\n".($notes->isEmpty() ? "Nothing yet.\n" : $notes->map(fn ($n) => "- $n->text\n")->implode('')),
        ];
    }

    /** Every ten minutes. Returns how many shops were written. */
    public static function copy(?RaCpanelProvisioner $cp = null): int
    {
        if (!self::live()) return 0;
        $n = 0; $cp ??= RaWebsiteLive::hosting();
        foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->get(['id', 'slug']) as $s) {
            $shop = (int) $s->id;
            if (!self::shop($shop)) continue;
            $files = self::files($shop); $hash = hash('sha256', json_encode($files)); $was = self::folder($shop);
            if ($was->hash === $hash) continue;
            // A shop with no hosting of its own yet is asked about once a day, not every ten minutes.
            if ($was->problem === 'not_connected' && $was->tried_at > now()->subDay()->toDateTimeString()) continue;
            $save = fn (array $v) => DB::table('ra_eva_shop_folders')->updateOrInsert(['ra_shop_id' => $shop], $v + ['tried_at' => now(), 'updated_at' => now()]);
            try {
                if (!$cp || !($user = self::account($cp, $shop))) { $save(['problem' => 'not_connected']); continue; }
                // One hosting account can hold more than one shop, so each shop has its own folder in it.
                $dir = config('ra_eva_shop_notes.folder').'/'.$s->slug;
                $cp->ensureDir($user, $dir);
                foreach ($files as $name => $words) {
                    $cp->writeFile($user, $dir, $name, $words);
                    if (trim((string) $cp->readFile($user, $dir, $name)) !== trim($words)) throw new \RuntimeException('The copy did not read back.');
                }
                $save(['hash' => $hash, 'problem' => null, 'saved_at' => now()]); $n++;
            } catch (\Throwable $e) {
                report(new \RuntimeException("Eva's folder for shop $shop was not saved (".class_basename($e).').')); // never the hosting's own words
                $save(['problem' => 'not_saved']);
            }
        }
        return $n;
    }

    /** The one hosting account that holds this shop's own web address, and never ours. */
    private static function account(RaCpanelProvisioner $cp, int $shop): ?string
    {
        $ours = (array) config('ra_hosting_setup.own_cpanel_users', []); $users = [];
        foreach (DB::table(RaFrontendSites::TABLE)->where('ra_shop_id', $shop)->where('status', '!=', 'released')->orderBy('id')->pluck('host') as $host) {
            // pos.shop.co.uk or testweb.shop.co.uk belongs to shop.co.uk.
            $parts = explode('.', strtolower((string) $host));
            for ($i = 0; $i < count($parts) - 1; $i++) {
                $found = $cp->findDomain(implode('.', array_slice($parts, $i)));
                if ($found) { foreach ($found as $f) $users[$f['user']] = true; break; }
            }
        }
        $users = array_keys($users);
        return count($users) === 1 && !in_array($users[0], $ours, true) ? $users[0] : null;
    }
}
