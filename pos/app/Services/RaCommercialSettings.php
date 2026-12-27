<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Every commercial figure in one place, editable from Super Admin (Taswar, 19 Dec: "all the figures, commissions,
 * fees ... always editable from the super admin"). Code reads figures only through get(); nothing is hard-coded.
 * Types: pence (entered in pounds), bps (entered as a percentage), int, bool, text. A null default means
 * "not decided yet": features that need it stay unavailable until Super Admin fills it in.
 */
final class RaCommercialSettings
{
    /** key => [group, label, type, default, help] */
    public const DEFINITIONS = [
        // Marketplace
        'marketplace_commission_bps' => ['Marketplace', 'Commission on marketplace sales', 'bps', 500, 'Taken from each sale paid through the marketplace.'],
        'marketplace_commission_on_deposits' => ['Marketplace', 'Charge commission on pickup deposits', 'bool', false, 'Off: no commission on deposits.'],
        'marketplace_pickup_deposit_pence' => ['Marketplace', 'Pickup deposit', 'pence', null, 'Paid online to hold a device for pickup. Locked until the customer confirms the purchase.'],
        'marketplace_voucher_pool_bps' => ['Marketplace', 'Voucher pool: share of each sale set aside from the commission', 'bps', 200, 'Of the 5% commission, this part of the sale value funds vouchers and store credit; Repair Access keeps the rest.'],
        'marketplace_voucher_pool_pause_pence' => ['Marketplace', 'Pause new vouchers when the pool falls below', 'pence', 2000, 'Vouchers never spend more than the pool holds. New ones pause automatically below this amount.'],
        'marketplace_first_purchase_bps' => ['Marketplace', 'First purchase discount', 'bps', 200, 'Off a new customer\'s first marketplace order paid through us.'],
        'marketplace_referral_inviter_pence' => ['Marketplace', 'Refer a friend: store credit for the inviter', 'pence', 300, 'Given once the friend\'s first order completes.'],
        'marketplace_referral_invited_pence' => ['Marketplace', 'Refer a friend: store credit for the friend', 'pence', 300, 'Given once their first order completes.'],
        'marketplace_referral_min_order_pence' => ['Marketplace', 'Refer a friend: smallest first order that counts', 'pence', 10000, ''],
        'marketplace_returning_credit_bps' => ['Marketplace', 'Returning customers: store credit back on every order', 'bps', 100, 'Paid into the customer\'s store credit after the order completes.'],
        'marketplace_repair_commission_bps' => ['Marketplace', 'Commission on marketplace repairs', 'bps', null, 'Not decided yet.'],
        'marketplace_repair_flat_fee_pence' => ['Marketplace', 'Flat fee per booked marketplace repair', 'pence', null, 'Not decided yet. Alternative to a percentage.'],
        'marketplace_instant_delivery_note' => ['Marketplace', 'Instant delivery wording', 'text', 'About 20 to 30 minutes. Depends on traffic and rider availability.', 'Shown wherever instant delivery is offered.'],
        // POS sign-up
        'signup_list_on_marketplace_default' => ['POS sign-up', '"List my stock on the marketplace" ticked by default', 'bool', true, ''],
        'perk_free_premium_theme' => ['POS sign-up', 'Perk for staying listed: free premium theme', 'bool', true, ''],
        'perk_nearby_repairs' => ['POS sign-up', 'Perk for staying listed: shown for nearby repairs', 'bool', true, ''],
        'perk_verified_badge' => ['POS sign-up', 'Perk for staying listed: verified shop badge', 'bool', true, ''],
        // Website
        'website_price_pence' => ['Website', 'Website price (same on every plan, no interest)', 'pence', 85000, 'The one-off website licence, including one standard design.'],
        'website_max_instalments' => ['Website', 'Most instalments allowed', 'int', 3, '1 means upfront only.'],
        'website_upfront_premium_theme' => ['Website', 'Paid upfront: free premium theme', 'bool', true, ''],
        'website_upfront_marketing_months' => ['Website', 'Paid upfront: free marketing months', 'int', 1, 'Team time only; ad spend not included.'],
        'website_upfront_marketing_plan' => ['Website', 'Paid upfront: marketing plan given', 'text', 'Premium Plus', ''],
        'website_upfront_pos_free_months' => ['Website', 'Paid upfront: free POS months', 'int', 1, ''],
        'website_2_premium_theme' => ['Website', '2 instalments: free premium theme', 'bool', true, ''],
        'website_2_marketing_months' => ['Website', '2 instalments: free marketing months', 'int', 0, ''],
        'website_2_pos_free_months' => ['Website', '2 instalments: free POS months', 'int', 1, ''],
        'website_3_premium_theme' => ['Website', '3 instalments: free premium theme', 'bool', false, ''],
        'website_3_marketing_months' => ['Website', '3 instalments: free marketing months', 'int', 0, ''],
        'website_3_pos_free_months' => ['Website', '3 instalments: free POS months', 'int', 0, ''],
        // Plans
        'plan_notice_days' => ['Plans', 'Notice to leave any plan (days)', 'int', 30, 'No penalty fees.'],
        'marketing_annual_discount_bps' => ['Plans', 'Discount for paying marketing plans annually', 'bps', null, 'Not decided yet.'],
        'image_storage_addon_pence' => ['Plans', 'Image storage add-on (per month)', 'pence', 200, 'Optional for shops; free until the add-on is switched on. Charging needs Taswar\'s yes.'],
        'agent_extra_video_shared_pence' => ['Plans', 'Repair Agent plans: extra video, shared in the video store', 'pence', 100, 'Up to 15 seconds. The plan prices are under Marketing plans.'],
        'agent_extra_video_unique_pence' => ['Plans', 'Repair Agent plans: extra video, only for that shop', 'pence', 300, 'Up to 15 seconds.'],
        // Trade
        'retail_to_trade_job_bps' => ['Trade', 'Charge on each retail-to-trade job', 'bps', 100, 'Added line by line to the trade supplier\'s monthly POS bill.'],
        'trader_share_bps' => ['Trade', 'Trader\'s share when charging invited shops', 'bps', 7500, 'Repair Access keeps the rest.'],
        'trader_min_shop_monthly_pence' => ['Trade', 'Lowest price a trader may charge an invited shop (per month)', 'pence', 1500, ''],
        'trader_charge_notice_days' => ['Trade', 'Notice before a trader starts charging a free shop (days)', 'int', 30, ''],
        'white_label_fee_pence' => ['Trade', 'White label fee for traders (per month)', 'pence', null, 'Not decided yet.'],
        'trade_commission_bps' => ['Trade', '1% trade commission: rate charged to the trader', 'bps', 100, 'On trade devices, parts and accessories sold between POS shops. Builds up in the trader\'s wallet.'],
        'trade_commission_collect_at_pence' => ['Trade', 'Collect trade commission once it reaches', 'pence', 20000, 'Collected by Direct Debit at this amount or at month end, whichever comes first.'],
        'trade_commission_pause_days' => ['Trade', 'Pause trade sales when a commission payment is unpaid for (days)', 'int', 14, ''],
        'commission_needs_direct_debit' => ['Trade', 'Commission features need a Direct Debit', 'bool', true, 'Still open: Taswar is deciding whether card-only shops get another way (e.g. a card-topped commission wallet).'],
        // Prices page
        'accessories_common' => ['Prices page', 'Common accessories, shown first', 'text', 'Screen protectors, Cases and covers, Plug charger, Cable, Car charger, Car holders, Headphones, Earphones, Power banks, Wireless charger', 'Category or subcategory names with a comma between. Everything else is listed under More.'],
        'price_search_max_sites' => ['Prices page', 'Own price search: most websites for each tab', 'int', 5, 'How many websites a shop may give Eva for one tab.'],
        // Direct Debit
        'perks_need_direct_debit' => ['Direct Debit', 'Best perks only for shops paying by Direct Debit', 'bool', true, 'Verified badge, top spot for nearby repairs and the free premium theme (each switched on under POS sign-up). Card-only shops keep everything they need to run.'],
        'dd_monthly_discount_pence' => ['Direct Debit', 'Direct Debit perk: monthly discount', 'pence', null, 'Not decided yet (discount or extra trial week).'],
        'dd_extra_trial_days' => ['Direct Debit', 'Direct Debit perk: extra trial days', 'int', null, 'Not decided yet (discount or extra trial week).'],
        'white_label_free_after_shops' => ['Trade', 'White label free once a trader has this many invited shops', 'int', null, 'Not decided yet.'],

        'gifts_launch_on' => ['First-year gifts', 'Launch date', 'date', null, 'Shops with a Repair Agent plan get their free gift weeks from this date. Until it is set, no gift starts.'],
        'gifts_early_months' => ['First-year gifts', 'Early shops: joined within this many months of launch', 'int', 6, 'Shops here before launch count as early.'],
        'gifts_early_upgrade_every' => ['First-year gifts', 'Early shops: a week on the next plan up every (months)', 'int', 2, 'In the first year. 0 means none.'],
        'gifts_early_double_weeks' => ['First-year gifts', 'Early shops: double usage weeks in the first year', 'int', 3, ''],
        'gifts_late_upgrade_every' => ['First-year gifts', 'Later shops: a week on the next plan up every (months)', 'int', 3, 'In the first year. 0 means none.'],
        'gifts_late_double_weeks' => ['First-year gifts', 'Later shops: double usage weeks in the first year', 'int', 2, ''],
    ];

    public static function installed(): bool
    {
        return Schema::hasTable('ra_commercial_settings');
    }

    public static function get(string $key): mixed
    {
        abort_unless(isset(self::DEFINITIONS[$key]), 500, 'Unknown commercial setting.');
        [, , $type, $default] = self::DEFINITIONS[$key];
        $all = self::installed() ? DB::table('ra_commercial_settings')->pluck('value', 'key')->all() : [];
        if (!array_key_exists($key, $all)) return $default;
        $v = $all[$key];
        if ($v === null) return null;
        return match ($type) { 'bool' => $v === '1', 'text', 'date' => $v, default => (int) $v };
    }

    /** Formats a value for people: £, %, yes/no, or "Not decided yet". */
    public static function show(string $key): string
    {
        $v = self::get($key);
        if ($v === null) return 'Not decided yet';
        return match (self::DEFINITIONS[$key][2]) {
            'pence' => '£' . number_format($v / 100, 2), 'bps' => rtrim(rtrim(number_format($v / 100, 2), '0'), '.') . '%',
            'bool' => $v ? 'Yes' : 'No', 'date' => date('j F Y', strtotime((string) $v)), default => (string) $v,
        };
    }

    /** Form value: pounds for pence, percent for bps. */
    public static function input(string $key): string
    {
        $v = self::get($key);
        if ($v === null) return '';
        return match (self::DEFINITIONS[$key][2]) {
            'pence' => number_format($v / 100, 2, '.', ''), 'bps' => rtrim(rtrim(number_format($v / 100, 2, '.', ''), '0'), '.'),
            'bool' => $v ? '1' : '0', default => (string) $v,
        };
    }

    /** Saves the submitted figures. Blank means "not decided yet". Every change is audited. Returns the number changed. */
    public static function save(array $in, int $userId): int
    {
        $errors = [];
        $new = [];
        foreach (self::DEFINITIONS as $key => [$group, $label, $type]) {
            if (!array_key_exists($key, $in)) continue;
            $raw = trim((string) ($in[$key] ?? ''));
            if ($type === 'bool') { $new[$key] = $raw !== '' && $raw !== '0' ? '1' : '0'; continue; }
            if ($raw === '') { $new[$key] = null; continue; }
            switch ($type) {
                case 'pence':
                    if (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $raw)) { $errors[$key] = "$label: enter an amount in pounds, e.g. 15 or 15.50."; break; }
                    $new[$key] = (string) (int) round(((float) $raw) * 100);
                    break;
                case 'bps':
                    if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $raw) || (float) $raw > 100) { $errors[$key] = "$label: enter a percentage from 0 to 100."; break; }
                    $new[$key] = (string) (int) round(((float) $raw) * 100);
                    break;
                case 'int':
                    if (!preg_match('/^\d{1,4}$/', $raw)) { $errors[$key] = "$label: enter a whole number."; break; }
                    $new[$key] = (string) (int) $raw;
                    break;
                case 'date':
                    $day = \DateTime::createFromFormat('!Y-m-d', $raw);
                    if (!$day || $day->format('Y-m-d') !== $raw) { $errors[$key] = "$label: choose a date."; break; }
                    $new[$key] = $raw;
                    break;
                default:
                    $new[$key] = mb_substr(strip_tags($raw), 0, 500);
            }
        }
        if (isset($new['website_max_instalments']) && ((int) $new['website_max_instalments'] < 1 || (int) $new['website_max_instalments'] > 3)) {
            $errors['website_max_instalments'] = 'Most instalments allowed: 1, 2 or 3.';
        }
        $pool = array_key_exists('marketplace_voucher_pool_bps', $new) ? $new['marketplace_voucher_pool_bps'] : self::get('marketplace_voucher_pool_bps');
        $commission = array_key_exists('marketplace_commission_bps', $new) ? $new['marketplace_commission_bps'] : self::get('marketplace_commission_bps');
        if ($pool !== null && $commission !== null && (int) $pool > (int) $commission) {
            $errors['marketplace_voucher_pool_bps'] = 'The voucher pool cannot be more than the marketplace commission.';
        }
        if (array_key_exists('website_price_pence', $new) && $new['website_price_pence'] === null) $errors['website_price_pence'] = 'The website price cannot be blank.';
        if ($errors) throw ValidationException::withMessages($errors);

        $changed = 0;
        DB::transaction(function () use ($new, $userId, &$changed) {
            $stored = DB::table('ra_commercial_settings')->pluck('value', 'key')->all();
            foreach ($new as $key => $value) {
                $old = array_key_exists($key, $stored) ? $stored[$key] : self::encode($key, self::DEFINITIONS[$key][3]);
                if ($old === $value) continue;
                DB::table('ra_commercial_settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_by' => $userId, 'updated_at' => now(), 'created_at' => now()]);
                DB::table('ra_commercial_settings_audit')->insert(['key' => $key, 'old_value' => $old, 'new_value' => $value, 'user_id' => $userId, 'created_at' => now()]);
                $changed++;
            }
        });
        return $changed;
    }

    private static function encode(string $key, mixed $v): ?string
    {
        if ($v === null) return null;
        return self::DEFINITIONS[$key][2] === 'bool' ? ($v ? '1' : '0') : (string) $v;
    }

    /** Website payment options with their perks, read from the settings. */
    public static function websiteOptions(): array
    {
        $price = (int) self::get('website_price_pence');
        $max = max(1, min(3, (int) self::get('website_max_instalments')));
        $opts = [];
        foreach ([1 => 'upfront', 2 => '2', 3 => '3'] as $n => $p) {
            if ($n > $max) break;
            $perks = [];
            if (self::get("website_{$p}_premium_theme")) $perks[] = 'Free premium theme';
            if ($m = (int) self::get("website_{$p}_marketing_months")) $perks[] = $m . ' month' . ($m > 1 ? 's' : '') . ' of ' . ($n === 1 ? self::get('website_upfront_marketing_plan') . ' ' : '') . 'marketing (team time; ad spend not included)';
            if ($m = (int) self::get("website_{$p}_pos_free_months")) $perks[] = $m . ' month' . ($m > 1 ? 's' : '') . ' of POS free';
            $first = intdiv($price, $n) + $price % $n;
            $opts[] = ['instalments' => $n, 'label' => $n === 1 ? 'Pay upfront' : "$n instalments", 'total_pence' => $price,
                'payments' => $n === 1 ? [$price] : array_merge([$first], array_fill(0, $n - 1, intdiv($price, $n))), 'perks' => $perks];
        }
        return $opts;
    }
}
