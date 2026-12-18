<?php

namespace App\Console\Commands;

use App\Services\Spt\RaSptDashboard;
use Illuminate\Console\Command;

/**
 * Read-only check of the SPT App dashboard against SPT's live API, for the release runner. For every page it prints
 * whether SPT answered, how many records came back, how many rows each column could fill, and the field names SPT
 * sent. It never prints a value from SPT (no names, emails, phones, order numbers) and never changes anything.
 */
class RaSptCheck extends Command
{
    protected $signature = 'ra:spt-check {--copy-preview= : Also make the copy-into-POS preview for this shop id and print its counts} {--writes : Also list the last 15 catalogue changes sent to SPT (action, result and HTTP status only)}';

    protected $description = 'Read-only: check each SPT App dashboard page against SPT (counts and field names only)';

    public function handle(RaSptDashboard $spt): int
    {
        if ($this->option('writes') && \Illuminate\Support\Facades\Schema::hasTable('ra_audit_logs')) {
            foreach (\Illuminate\Support\Facades\DB::table('ra_audit_logs')->where('action', 'like', 'spt.%')->orderByDesc('id')->limit(15)->get(['created_at', 'action', 'details']) as $a) {
                $d = json_decode((string) $a->details, true) ?: [];
                $this->line('write: '.$a->created_at.' '.$a->action.' ok='.json_encode($d['ok'] ?? null).' status='.json_encode($d['status'] ?? null).' count='.json_encode($d['count'] ?? null));
            }
        }
        $this->line('enabled='.(RaSptDashboard::enabled() ? 'yes' : 'no').' writes='.(RaSptDashboard::writesEnabled() ? 'yes' : 'no')
            .' shops='.implode(',', array_map('intval', (array) config('ra_spt.shop_ids', []))).' address='.(str_starts_with(strtolower((string) config('ra_spt.base_url')), 'https://') ? 'https' : 'missing')
            .' sign-in='.((string) config('ra_spt.token') !== '' ? 'token' : (((string) config('ra_spt.admin_email') !== '' && (string) config('ra_spt.admin_password') !== '') ? 'email+password' : 'missing')));
        if (!RaSptDashboard::configured()) { $this->line('not configured: nothing to check'); return self::SUCCESS; }

        foreach (array_keys(RaSptDashboard::PAGES) as $page) {
            $p = $spt->probe($page);
            $r = $spt->fetch($page, ['per_page' => 100]);
            $line = sprintf('%-22s http=%s %s rows=%d total=%d', $page, $p['status'], $r['ok'] ? 'OK' : 'ERROR', count($r['rows']), $r['total']);
            if ($r['rows'] && isset($r['rows'][0]['cells'])) {
                $fill = [];
                foreach (array_keys($r['rows'][0]['cells']) as $col) {
                    $fill[] = $col.' '.count(array_filter($r['rows'], fn ($row) => ($row['cells'][$col] ?? '') !== '' && ($row['cells'][$col] ?? '') !== '—')).'/'.count($r['rows']);
                }
                $line .= ' | '.implode('; ', $fill);
            }
            if ($r['rows'] && isset($r['rows'][0]['card'])) {
                $c = $r['rows'][0]['card'];
                $line .= ' | card: title '.($c['title'] !== '' ? 'yes' : 'no').', text '.($c['text'] !== '' ? 'yes' : 'no').', badges '.count($c['badges']).', meta '.($c['meta'] !== '' ? 'yes' : 'no');
            }
            if ($r['stats']) $line .= ' | stats: '.implode(', ', array_map(fn ($k, $v) => $k.'='.(is_numeric($v) ? $v : 'set'), array_keys($r['stats']), $r['stats']));
            $this->line($line);
            if (!empty($p['top'])) $this->line('    top: '.implode(',', $p['top']));
            if (!empty($p['keys'])) $this->line('    fields: '.implode(',', $p['keys']));
        }
        if ($shop = (int) $this->option('copy-preview')) {
            $plan = app(\App\Services\Spt\RaSptImport::class)->preview($shop);
            foreach (\App\Services\Spt\RaSptImport::summary($plan) as $kind => $counts) {
                $this->line('copy '.$kind.': '.(is_array($counts) ? implode(', ', array_map(fn ($k, $v) => "$k=$v", array_keys($counts), $counts)) : $counts));
            }
            $this->line('copy reference '.substr($plan['sha'], 0, 12).' (nothing copied; the owner approves in the POS)');
        }
        return self::SUCCESS;
    }
}
