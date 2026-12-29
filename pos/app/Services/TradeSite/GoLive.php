<?php

namespace App\Services\TradeSite;

use App\Services\Hosting\{PublicNetProbe, RaNetProbe};
use App\Services\Phones\PhoneTrade;
use App\Services\RaWebsiteLive;
use App\Support\RaFrontendSites;
use Illuminate\Support\Facades\{Cache, Crypt, DB};
use RuntimeException;
use Throwable;

/**
 * Puts the trade website on the shop's main address, in a new folder called "trade". Nothing that is already on the main website is
 * replaced: the folder must not exist yet, or hold only files this class put there. A failed check takes the new files away again.
 */
final class GoLive
{
    private const FILES = ['ra-config.php', 'index.php', '.htaccess'];

    public static function mark(int $design): string
    {
        return '<meta name="ra-trade-site" content="'.$design.'">';
    }

    private static function probe(): RaNetProbe
    {
        return app()->bound(RaNetProbe::class) ? app(RaNetProbe::class) : new PublicNetProbe();
    }

    public static function go(object $site, int $user, int $design): string
    {
        abort_unless(in_array($design, [1, 2], true), 404);
        $lock = Cache::lock('ra-website-live-'.$site->web_shop_id, 600);
        if (!$lock->get()) self::fail('Going live is already running. Please wait a minute and look again.');
        try {
            $site = DB::table('ra_trade_sites')->find($site->id);
            if (!$site->live_design) { @set_time_limit(300); self::connect($site, $user, $design); }
            else DB::table('ra_trade_sites')->where('id', $site->id)->update(['live_design' => $design, 'live_at' => now(), 'live_by' => $user, 'updated_at' => now()]);
            PhoneTrade::audit((int) $site->stock_shop_id, $user, 'trade_site.live', ['design' => $design]);
            return 'Trade design '.$design.' is live on '.DB::table('ra_trade_sites')->where('id', $site->id)->value('live_host').'/trade.';
        } finally {
            $lock->release();
        }
    }

    private static function connect(object $site, int $user, int $design): void
    {
        $shop = (int) $site->web_shop_id;
        $c = RaWebsiteLive::check($shop);
        if (!$c['ok']) self::fail('Not changed: '.collect($c['checks'])->firstWhere('ok', false)['detail']);
        $cp = RaWebsiteLive::hosting();
        $dir = $c['rel'].'/trade';
        try {
            $there = $cp->listFiles($c['user'], $dir);
        } catch (Throwable $e) { report($e); self::fail('Your hosting did not answer. Nothing has changed. Please try again in a few minutes.'); }
        if (array_diff($there ?? [], ['.well-known', 'cgi-bin'])) self::fail('Your main website already has something at /trade, so nothing was changed. Ask Repair Access support.');
        $table = RaFrontendSites::TABLE;
        $row = DB::table($table)->where('host', $c['host'])->first();
        $id = $row->id ?? DB::table($table)->insertGetId(['host' => $c['host'], 'slug' => RaFrontendSites::slug($c['host']), 'ra_shop_id' => $shop, 'default_branch_id' => DB::table($table)->where('host', RaWebsiteLive::previewHost($shop))->value('default_branch_id'),
            'secret' => Crypt::encryptString(RaFrontendSites::newSecret()), 'status' => 'disabled', 'storefront_enabled' => false, 'notes' => 'Trade website only', 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
        RaFrontendSites::forgetInstalled();
        $before = $row->status ?? 'disabled';
        try {
            DB::table($table)->where('id', $id)->update(['status' => 'active', 'updated_at' => now()]);
            DB::table('ra_trade_sites')->where('id', $site->id)->update(['live_design' => $design, 'live_host' => $c['host'], 'live_files' => json_encode(['user' => $c['user'], 'dir' => $dir, 'site' => (int) $id]), 'live_at' => now(), 'live_by' => $user, 'updated_at' => now()]);
            $files = RaWebsiteLive::files(DB::table($table)->find($id), (string) RaWebsiteLive::domain($shop), (string) $cp->readFile($c['user'], $c['rel'], '.htaccess'));
            $cp->ensureDir($c['user'], $dir);
            foreach (self::FILES as $name) $cp->writeFile($c['user'], $dir, $name, $files[$name]);
            for ($i = 0; $i < 4; $i++) {
                if ($i && !app()->runningUnitTests()) sleep(3);
                $page = self::probe()->https('https://'.$c['host'].'/trade/');
                if ($ok = $page['ok'] && $page['status'] === 200 && str_contains($page['body'], self::mark($design))) break;
            }
            if (!$ok) throw new RuntimeException('The trade website did not answer as expected ('.$page['status'].').');
        } catch (Throwable $e) {
            report($e);
            $left = self::remove($cp, $c['user'], $dir);
            DB::table($table)->where('id', $id)->update(['status' => $before, 'updated_at' => now()]);
            DB::table('ra_trade_sites')->where('id', $site->id)->update(['live_design' => null, 'live_host' => null, 'live_files' => null, 'live_at' => null, 'live_by' => null, 'updated_at' => now()]);
            PhoneTrade::audit((int) $site->stock_shop_id, $user, 'trade_site.live_failed', ['reason' => mb_substr($e->getMessage(), 0, 200), 'left' => $left]);
            self::fail($left ? 'Going live stopped. Your main website has not changed, but some new files in /trade could not be taken away. Please contact Repair Access support.' : 'Going live did not pass its check, so the new files were taken away. Your main website has not changed.');
        }
    }

    /** Takes the trade website off the main address. It stays on the test address. */
    public static function off(object $site, int $user): string
    {
        $f = json_decode((string) $site->live_files, true);
        if (!$site->live_design || !is_array($f)) self::fail('The trade website is not live.');
        $cp = RaWebsiteLive::hosting();
        if (!$cp) self::fail('The hosting connection is not set up. Ask Repair Access support.');
        if (self::remove($cp, $f['user'], $f['dir'])) self::fail('Your hosting did not let us take every file away. Please try again.');
        // The address may also be the shop's main website by now: then it stays on.
        DB::table(RaFrontendSites::TABLE)->where('id', $f['site'])->where('storefront_enabled', false)->update(['status' => 'disabled', 'updated_at' => now()]);
        DB::table('ra_trade_sites')->where('id', $site->id)->update(['live_design' => null, 'live_host' => null, 'live_files' => null, 'live_at' => null, 'live_by' => null, 'updated_at' => now()]);
        PhoneTrade::audit((int) $site->stock_shop_id, $user, 'trade_site.off', []);
        return 'The trade website is off '.$site->live_host.'. It is still on your test address.';
    }

    /** @return list<string> files that are still there */
    private static function remove(object $cp, string $user, string $dir): array
    {
        $left = [];
        foreach (array_reverse(self::FILES) as $name) {
            try {
                if (in_array($name, $cp->listFiles($user, $dir) ?? [], true)) $cp->removeOwnFile($user, $dir, $name);
                if (in_array($name, $cp->listFiles($user, $dir) ?? [], true)) $left[] = $name;
            } catch (Throwable $e) { report($e); $left[] = $name; }
        }
        return $left;
    }

    /** The shop took its old main website back: the address goes on serving the trade folder and nothing else. */
    public static function keep(int $frontendSite): bool
    {
        if (!TradeSite::on()) return false;
        return DB::table('ra_trade_sites')->whereNotNull('live_design')->get(['live_files'])->contains(fn ($s) => (int) (json_decode((string) $s->live_files, true)['site'] ?? 0) === $frontendSite)
            && DB::table(RaFrontendSites::TABLE)->where('id', $frontendSite)->update(['status' => 'active', 'storefront_enabled' => false, 'updated_at' => now()]) >= 0;
    }

    private static function fail(string $t): never
    {
        PhoneTrade::no($t, 'golive');
    }
}
