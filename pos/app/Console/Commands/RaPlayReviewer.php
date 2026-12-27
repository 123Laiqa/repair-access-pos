<?php

namespace App\Console\Commands;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Google's reviewer must be able to sign in to the staff app. This makes one separate shop with sample repairs and stock
 * and one manager login in it. Two-step sign-in stays on: the reviewer gets one code that keeps working
 * (owner, 27 Dec 2026), for this sample login only. Everyone else's codes still work once.
 * The password and codes are written once to a private file on the owner's own hosting and never printed.
 * --remove closes the login and the shop. Preview unless --apply.
 */
class RaPlayReviewer extends Command
{
    protected $signature = 'ra:play-reviewer {--file= : Where to write the login (must not exist)} {--apply : Make it} {--renew : New password and code for the login that is already there; the old ones stop} {--remove : Close the reviewer login and its shop}';

    protected $description = 'Sample shop and login for the app store reviewer (preview unless --apply)';

    public const SLUG = 'app-review-sample-shop';
    public const EMAIL = 'app-review@example.com';

    public function handle(): int
    {
        $shop = RaShop::where('slug', self::SLUG)->first();
        if ($this->option('remove')) return $this->remove($shop);
        $this->line('One sample shop, one branch, 6 sample repairs, 5 sample items, one manager login ('.self::EMAIL.') and one code that keeps working.');
        if (!$this->option('apply')) { $this->line('Preview only: nothing made.'); return self::SUCCESS; }
        $file = (string) $this->option('file');
        if ($file === '' || file_exists($file) || !is_dir(dirname($file)) || str_contains($file, 'public')) { $this->error('Give --file: a new file in an existing private folder.'); return self::FAILURE; }
        $me = $this->option('renew') ? User::where('email', self::EMAIL)->first() : null;
        if ($this->option('renew') && !\App\Services\RaReviewerLogin::is($me)) { $this->error('There is no reviewer login to renew.'); return self::FAILURE; }
        if (!$me && ($shop || User::where('email', self::EMAIL)->exists())) { $this->error('It already exists. Remove it first.'); return self::FAILURE; }

        $password = Str::random(20);
        $code = str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT); // digits only: the app's code box opens a number pad
        $old = umask(0077);
        $wrote = @file_put_contents($file, "Google Play > App content > App access\n\nEmail: ".self::EMAIL."\nPassword: $password\n\nThe app then asks for a code. This one works every time:\n$code\n");
        umask($old);
        if ($wrote === false) { $this->error('Could not write the file. Nothing made.'); return self::FAILURE; }
        try {
            DB::transaction(fn () => $me ? $this->renew($me, $password, $code) : $this->make($password, $code));
        } catch (\Throwable $e) { @unlink($file); throw $e; }
        $this->line('APPLIED. The login is in the private file (not shown here). Close it later: --remove.');
        return self::SUCCESS;
    }

    private function renew(User $u, string $password, string $code): void
    {
        $u->forceFill(['password' => $password, 'mfa_secret' => \App\Services\RaTotp::newSecret(), 'mfa_enabled_at' => now(), 'mfa_recovery_codes' => [hash('sha256', $code)]])->save();
        DB::table('ra_mobile_sessions')->where('user_id', $u->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $u->ra_shop_id, 'actor_id' => null, 'action' => 'app_review.login_renewed', 'details' => json_encode(['user_id' => $u->id]), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function make(string $password, string $code): void
    {
        $t = now();
        $shop = RaShop::create(['name' => 'Sample Phone Shop', 'slug' => self::SLUG, 'contact_email' => self::EMAIL, 'status' => 'approved', 'business_mode' => 'retail']);
        $branch = RaBranch::create(['ra_shop_id' => $shop->id, 'name' => 'High Street', 'is_active' => true]);
        $u = User::create(['name' => 'Alex Sample', 'email' => self::EMAIL, 'password' => $password, 'ra_shop_id' => $shop->id, 'ra_role' => 'manager', 'ra_status' => 'active']);
        // A random authenticator key nobody holds: only the reviewer's code works.
        $u->forceFill(['mfa_secret' => \App\Services\RaTotp::newSecret(), 'mfa_enabled_at' => $t, 'mfa_recovery_codes' => [hash('sha256', $code)]])->save();
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop->id, 'ra_branch_id' => $branch->id, 'user_id' => $u->id, 'created_at' => $t, 'updated_at' => $t]);
        foreach ([['Sam Example', 'Apple', 'iPhone 13', 'Cracked screen', 8900, 'in_progress'], ['Jo Sample', 'Samsung', 'Galaxy S22', 'Battery drains fast', 5500, 'waiting_parts'],
            ['Priya Demo', 'Apple', 'iPhone 12', 'Charging port', 4500, 'ready'], ['Chris Test', 'Google', 'Pixel 7', 'Back glass', 6500, 'pending'],
            ['Lee Sample', 'Apple', 'iPad 9th gen', 'Screen', 9900, 'ready'], ['Max Example', 'Samsung', 'Galaxy A54', 'No sound', 4000, 'diagnosing']] as [$name, $brand, $model, $fault, $pence, $status]) {
            // No phone number or email: nothing can ever be sent to these people.
            $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop->id, 'name' => $name, 'created_at' => $t, 'updated_at' => $t]);
            DB::table('ra_repairs')->insert(['ra_shop_id' => $shop->id, 'ra_branch_id' => $branch->id, 'ra_customer_id' => $c, 'device_brand' => $brand, 'device_model' => $model, 'fault' => $fault,
                'quote_pence' => $pence, 'status' => $status, 'created_at' => $t, 'updated_at' => $t]);
        }
        foreach ([['CASE-12', 'Clear case for iPhone 12', 999, 14], ['CASE-13', 'Clear case for iPhone 13', 999, 9], ['CASE-S22', 'Clear case for Galaxy S22', 899, 6], ['CASE-W13', 'Wallet case for iPhone 13', 1499, 4], ['CABLE-C', 'USB-C cable', 799, 20]] as [$sku, $name, $pence, $qty]) {
            $p = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop->id, 'sku' => $sku, 'name' => $name, 'price_pence' => $pence, 'cost_pence' => 300, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'created_at' => $t, 'updated_at' => $t]);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $shop->id, 'ra_branch_id' => $branch->id, 'ra_product_id' => $p, 'quantity' => $qty, 'created_at' => $t, 'updated_at' => $t]);
        }
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop->id, 'actor_id' => null, 'action' => 'app_review.login_made', 'details' => json_encode(['user_id' => $u->id]), 'created_at' => $t, 'updated_at' => $t]);
    }

    private function remove(?RaShop $shop): int
    {
        if (!$shop) { $this->line('There is no reviewer shop.'); return self::SUCCESS; }
        if (!$this->option('apply')) { $this->line('Would close the reviewer login and suspend its shop. Preview only.'); return self::SUCCESS; }
        DB::transaction(function () use ($shop) {
            $ids = User::where('ra_shop_id', $shop->id)->pluck('id');
            foreach (User::whereIn('id', $ids)->get() as $u) $u->forceFill(['email' => 'closed-'.Str::lower(Str::random(12)).'@example.com', 'password' => Str::random(40), 'ra_status' => 'disabled', 'mfa_recovery_codes' => []])->save();
            DB::table('ra_mobile_sessions')->whereIn('user_id', $ids)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $shop->forceFill(['status' => 'suspended', 'slug' => self::SLUG.'-closed-'.$shop->id])->save();
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop->id, 'actor_id' => null, 'action' => 'app_review.login_closed', 'details' => json_encode(['users' => $ids]), 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->line('CLOSED.');
        return self::SUCCESS;
    }
}
