<?php

namespace App\Console\Commands;

use App\Services\Email\RaEmailDesigns;
use App\Services\RaEmailTemplates;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only release check for the Email Management template designs. Renders every template in every design for each
 * approved shop, in memory, and says whether the shop's logo, colour and footer are there. Prints shop ids and counts
 * only. Sends nothing, saves nothing.
 */
class RaEmailTemplateDesignsCheck extends Command
{
    protected $signature = 'ra:email-template-designs-check';
    protected $description = 'Read-only: do the email templates render in the shop designs';

    public function handle(RaEmailTemplates $lib): int
    {
        $this->line('settings table: '.(Schema::hasTable('ra_shop_email_settings') ? 'present' : 'MISSING'));
        foreach (['library' => 'template designs', 'library_sending' => 'template designs in auto-replies', 'enabled' => 'customer email designs', 'sending' => 'customer email designs sending'] as $k => $label) {
            $this->line($label.': '.(config('ra_email_designs.'.$k) ? 'on' : 'off'));
        }
        if (!RaEmailDesigns::libraryOn()) { $this->line('CHECK=not run, template designs are off'); return self::SUCCESS; }
        $bad = 0;
        foreach (DB::table('ra_shops')->where('status', 'approved')->orderBy('id')->pluck('id') as $shop) {
            $shop = (int) $shop;
            [$n, $fail] = [0, 0];
            try {
                $logo = (string) (RaEmailDesigns::shopVars($shop)['shop_logo_url'] ?? '');
                $colour = RaEmailDesigns::librarySetting($shop)['color'] ?? RaEmailDesigns::brandColor($shop);
                $values = RaEmailTemplates::shopValues($shop);
                foreach ($lib->list($shop) as $t) {
                    foreach (array_keys(RaEmailDesigns::available()) as $d) {
                        $html = RaEmailTemplates::render($t, $values, 'blank', '', $shop, $d, true)['html'];
                        $n++;
                        if (stripos($html, $colour) === false || !str_contains($html, 'Powered by Repair Access POS')
                            || ($logo !== '' && !str_contains($html, e($logo)))) $fail++;
                    }
                }
                $this->line('shop '.$shop.': '.$n.' previews, '.$fail.' failed, logo '.($logo !== '' ? 'shown' : 'none uploaded (shop name shown)'));
            } catch (\Throwable $e) {
                $fail++;
                $this->line('shop '.$shop.': error '.class_basename($e));
            }
            $bad += $fail;
        }
        if (Schema::hasTable('ra_email_auto_reply_rules')) $this->line('auto-reply rules set up: '.DB::table('ra_email_auto_reply_rules')->count());
        $this->line($bad === 0 ? 'CHECK=ok' : 'CHECK=failed');
        return $bad === 0 ? self::SUCCESS : self::FAILURE;
    }
}
