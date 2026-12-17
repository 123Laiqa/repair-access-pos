<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Sample shops for an isolated Theme Store test install (xyzmart.shop test launch, 17 Dec 2026).
 * Made-up names, example.test emails and Ofcom drama phone numbers only. It refuses to run on a
 * database that holds any shop it did not create, so it can never touch a live POS, and it refuses
 * unless the Theme Store uses the simulated gateway with live payments off.
 */
class RaThemeStoreDemoSeed extends Command
{
    protected $signature = 'ra:theme-store-demo-seed';
    protected $description = 'Create sample shops and owner logins on an isolated Theme Store test install';

    private const SHOPS = [
        ['slug' => 'demo-phone-repairs', 'name' => 'Demo Phone Repairs', 'mode' => 'retail', 'branch' => 'Demo High Street', 'address' => '1 Sample Street', 'city' => 'Testtown', 'postcode' => 'AB1 2CD', 'phone' => '01632 960001'],
        ['slug' => 'demo-trade-parts', 'name' => 'Demo Trade Parts', 'mode' => 'trade', 'branch' => 'Demo Trade Counter', 'address' => '2 Example Road', 'city' => 'Testtown', 'postcode' => 'AB1 3EF', 'phone' => '01632 960002'],
        ['slug' => 'demo-rival-shop', 'name' => 'Demo Rival Shop', 'mode' => 'retail', 'branch' => 'Demo Market Place', 'address' => '3 Placeholder Lane', 'city' => 'Testtown', 'postcode' => 'AB1 4GH', 'phone' => '01632 960003'],
    ];

    public function handle(): int
    {
        if (config('ra_storefront_themes.gateway') !== 'simulated' || config('ra_storefront_themes.live_payments')) {
            $this->error('Refused: set RA_THEME_GATEWAY=simulated and RA_THEME_LIVE_PAYMENTS=false on this test install.');
            return self::FAILURE;
        }
        $foreign = DB::table('ra_shops')->where('slug', 'not like', 'demo-%')->count();
        if ($foreign > 0) {
            $this->error("Refused: this database already holds {$foreign} shop(s) that are not demo shops. Use a separate, empty test database.");
            return self::FAILURE;
        }

        $now = ['created_at' => now(), 'updated_at' => now()];
        $rows = [];
        foreach (self::SHOPS as $s) {
            if (DB::table('ra_shops')->where('slug', $s['slug'])->exists()) {
                $rows[] = [$s['name'], 'already there', '-'];
                continue;
            }
            $email = 'owner@'.$s['slug'].'.example.test';
            DB::transaction(function () use ($s, $email, $now, &$rows) {
                $shop = DB::table('ra_shops')->insertGetId([
                    'name' => $s['name'], 'slug' => $s['slug'], 'contact_email' => 'hello@'.$s['slug'].'.example.test',
                    'phone' => $s['phone'], 'status' => 'approved', 'business_mode' => $s['mode'],
                ] + $now);
                $branch = DB::table('ra_branches')->insertGetId([
                    'ra_shop_id' => $shop, 'name' => $s['branch'], 'address' => $s['address'], 'city' => $s['city'],
                    'postcode' => $s['postcode'], 'phone' => $s['phone'], 'email' => 'hello@'.$s['slug'].'.example.test', 'is_active' => 1,
                ] + $now);
                DB::table('ra_shops')->where('id', $shop)->update(['main_branch_id' => $branch]);
                $password = Str::password(16, symbols: false);
                User::query()->forceCreate([
                    'name' => $s['name'].' Owner', 'email' => $email, 'password' => Hash::make($password),
                    'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop,
                ]);
                $rows[] = [$s['name'], $email, $password];
            });
        }
        $this->table(['Sample shop', 'Owner sign-in', 'Password (shown once)'], $rows);
        $this->info('Sample data only. Payments are simulated; nothing is charged or emailed.');
        return self::SUCCESS;
    }
}
