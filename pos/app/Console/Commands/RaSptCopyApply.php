<?php

namespace App\Console\Commands;

use App\Services\Spt\RaSptImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Applies the saved "Copy SPT into the POS" preview when the owner approved it in words rather than with the button.
 * The reference must match the saved preview exactly (first 12+ characters of its fingerprint); the copy is recorded
 * as made by the shop's owner. Same checks, same transaction and same undo as the button.
 */
class RaSptCopyApply extends Command
{
    protected $signature = 'ra:spt-copy-apply {shop : POS shop id} {reference : The preview reference the owner approved}';

    protected $description = 'Apply the saved SPT copy preview the owner approved (reference must match)';

    public function handle(RaSptImport $import): int
    {
        $shop = (int) $this->argument('shop');
        $ref = strtolower((string) $this->argument('reference'));
        $plan = $import->saved($shop);
        if (!$plan || strlen($ref) < 12 || !preg_match('/^[a-f0-9]+$/', $ref) || !str_starts_with($plan['sha'], $ref)) {
            $this->line('NOT APPLIED: no saved preview with that reference. Nothing changed.');
            return self::FAILURE;
        }
        $owner = (int) DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->whereNull('deleted_at')->orderBy('id')->value('id');
        if (!$owner) { $this->line('NOT APPLIED: the shop has no active owner. Nothing changed.'); return self::FAILURE; }
        foreach (RaSptImport::summary($plan) as $k => $v) $this->line('preview '.$k.': '.(is_array($v) ? json_encode($v) : $v));
        [$ok, $msg] = $import->apply($shop, $owner, $plan['sha']);
        $this->line(($ok ? 'APPLIED: ' : 'NOT APPLIED: ').$msg);
        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
