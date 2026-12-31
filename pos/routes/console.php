<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


// APPEND THIS TO routes/console.php via guarded installer. NEVER log or store raw tokens.
Artisan::command('ra:api-key-issue {shopId : Approved shop ID} {name : Client label} {--branch= : Optional branch ID}', function () {
 if (!\Illuminate\Support\Facades\Schema::hasTable('ra_api_clients')) { $this->error('W122 migration required.'); return 1; }
 $shop=(int)$this->argument('shopId');
 if ($shop<1 || !\Illuminate\Support\Facades\DB::table('ra_shops')->where('id',$shop)->where('status','approved')->exists()) { $this->error('Shop not approved.'); return 1; }
 $name=trim((string)$this->argument('name'));
 if($name==='' || mb_strlen($name)>120) { $this->error('Client label must be 1-120 characters.'); return 1; }
 $branch=$this->option('branch');
 $branchId=($branch===null || $branch==='')?null:filter_var($branch,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if ($branchId===false || ($branchId!==null && !\Illuminate\Support\Facades\DB::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branchId)->where('is_active',1)->whereNull('deleted_at')->exists())) { $this->error('Branch not active in approved shop.'); return 1; }
 $token='ra122_'.rtrim(strtr(base64_encode(random_bytes(36)),'+/','-_'),'=');
 $id=\Illuminate\Support\Facades\DB::table('ra_api_clients')->insertGetId([
  'ra_shop_id'=>$shop,'ra_branch_id'=>$branchId,'name'=>$name,'token_hash'=>hash('sha256',$token),'scope'=>'branches:read','created_at'=>now(),'updated_at'=>now()
 ]);
 $this->warn('SAVE THIS SECRET SECURELY; it is displayed once only, never stored in plaintext.');
 $this->line('Client ID: '.$id);
 $this->line('Bearer token: '.$token);
 return 0;
})->purpose('Issue a scoped read-only API key for an approved shop');
Artisan::command('ra:api-key-revoke {clientId : API client ID}', function () {
 if (!\Illuminate\Support\Facades\Schema::hasTable('ra_api_clients')) { $this->error('W122 migration required.'); return 1; }
 $id=(int)$this->argument('clientId');if($id<1){$this->error('Invalid client ID.');return 1;}
 $n=\Illuminate\Support\Facades\DB::table('ra_api_clients')->where('id',$id)->whereNull('revoked_at')->update(['revoked_at'=>now(),'updated_at'=>now()]);
 if(!$n){$this->error('Not found or already revoked.');return 1;}
 $this->info('API client revoked.');return 0;
})->purpose('Revoke an existing W122 API key');


// W123: separate write-only booking token issuance.
Artisan::command('ra:booking-key-issue {shopId : Approved shop ID} {name : Client label} {--branch= : Optional active branch ID}', function () {
 $db=\Illuminate\Support\Facades\DB::class;
 if (!\Illuminate\Support\Facades\Schema::hasTable('ra_api_clients')) { $this->error('W122 migration missing'); return 1; }
 $shop=(int)$this->argument('shopId');
 if($shop<1 || !$db::table('ra_shops')->where('id',$shop)->where('status','approved')->exists()){ $this->error('Shop not approved');return 1; }
 $name=trim((string)$this->argument('name'));
 if($name==='' || mb_strlen($name)>120){$this->error('Invalid client label');return 1;}
 $branch=$this->option('branch');
 $branchId=($branch===null || $branch==='')?null:filter_var($branch,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if($branchId===false || ($branchId!==null && !$db::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branchId)->where('is_active',1)->whereNull('deleted_at')->exists())){$this->error('Invalid branch');return 1;}
 $token='ra122_'.rtrim(strtr(base64_encode(random_bytes(36)),'+/','-_'),'=');
 $id=$db::table('ra_api_clients')->insertGetId(['ra_shop_id'=>$shop,'ra_branch_id'=>$branchId,'name'=>$name,'token_hash'=>hash('sha256',$token),'scope'=>'bookings:write','created_at'=>now(),'updated_at'=>now()]);
 $this->warn('SAVE SECRET PRIVATELY. Shown once; never paste into chat.');
 $this->line('Client ID: '.$id);
 $this->line('Bearer token: '.$token);
 return 0;
})->purpose('Issue a bookings:write token; never use for branches GET');

// W124: separate read-only booking-status token issuance.
Artisan::command('ra:booking-status-key-issue {shopId : Approved shop ID} {name : Client label} {--branch= : Optional active branch ID}', function () {
 $db=\Illuminate\Support\Facades\DB::class;
 if (!\Illuminate\Support\Facades\Schema::hasTable('ra_api_clients')) { $this->error('W122 migration missing'); return 1; }
 $shop=(int)$this->argument('shopId');
 if ($shop<1 || !$db::table('ra_shops')->where('id',$shop)->where('status','approved')->exists()) { $this->error('Shop not approved'); return 1; }
 $name=trim((string)$this->argument('name'));
 if ($name==='' || mb_strlen($name)>120) { $this->error('Invalid client label'); return 1; }
 $branch=$this->option('branch');
 $branchId=($branch===null || $branch==='')?null:filter_var($branch,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if ($branchId===false || ($branchId!==null && !$db::table('ra_branches')->where('ra_shop_id',$shop)->where('id',$branchId)->where('is_active',1)->whereNull('deleted_at')->exists())) { $this->error('Invalid branch'); return 1; }
 $token='ra122_'.rtrim(strtr(base64_encode(random_bytes(36)),'+/','-_'),'=');
 $id=$db::table('ra_api_clients')->insertGetId(['ra_shop_id'=>$shop,'ra_branch_id'=>$branchId,'name'=>$name,'token_hash'=>hash('sha256',$token),'scope'=>'bookings:read','created_at'=>now(),'updated_at'=>now()]);
 $this->warn('SAVE SECRET PRIVATELY. Shown once; never paste into chat.');
 $this->line('Client ID: '.$id);
 $this->line('Bearer token: '.$token);
 return 0;
})->purpose('Issue a bookings:read token for booking status GET only');


// W126: separate read-only catalogue key issuance.
Artisan::command('ra:catalogue-key-issue {shopId : Approved shop ID} {name : Client label}', function () {
 $db=\Illuminate\Support\Facades\DB::class;
 if (!\Illuminate\Support\Facades\Schema::hasTable('ra_api_clients')) { $this->error('W122 migration missing'); return 1; }
 $shop=(int)$this->argument('shopId');
 if($shop<1 || !$db::table('ra_shops')->where('id',$shop)->where('status','approved')->exists()){ $this->error('Shop not approved');return 1; }
 $name=trim((string)$this->argument('name'));
 if($name==='' || mb_strlen($name)>120){$this->error('Invalid client label');return 1;}
 $token='ra122_'.rtrim(strtr(base64_encode(random_bytes(36)),'+/','-_'),'=');
 $id=$db::table('ra_api_clients')->insertGetId(['ra_shop_id'=>$shop,'ra_branch_id'=>null,'name'=>$name,'token_hash'=>hash('sha256',$token),'scope'=>'catalogue:read','created_at'=>now(),'updated_at'=>now()]);
 $this->warn('SAVE SECRET PRIVATELY. Shown once; never paste into chat.');
 $this->line('Client ID: '.$id);
 $this->line('Bearer token: '.$token);
 return 0;
})->purpose('Issue a shop-scoped catalogue:read token for W126');

// Marketplaces: import orders and messages, push stock and prices, every 10 minutes.
Artisan::command('ra:marketplaces-sync', function () {
    $count = app(\App\Services\Marketplaces\Marketplaces::class)->syncAll();
    $this->info("Synced {$count} marketplace connection(s).");
})->purpose('Sync connected marketplace accounts');
\Illuminate\Support\Facades\Schedule::command('ra:marketplaces-sync')->everyTenMinutes()->withoutOverlapping();

// Test data for the test system: 4 trade-in conditions per shop, sample stock and repairs.
// Everything is tagged so `--remove` deletes only test records.
Artisan::command('ra:test-data {--shops=3,1 : Shop IDs} {--remove : Delete the test products, stock and repairs}', function () {
    $db = \Illuminate\Support\Facades\DB::class;
    $shops = array_filter(array_map('intval', explode(',', (string) $this->option('shops'))));
    if ($this->option('remove')) {
        foreach ($shops as $shop) {
            $ids = $db::table('ra_products')->where('ra_shop_id', $shop)->where('sku', 'like', 'TEST-%')->pluck('id');
            $db::table('ra_catalog_product_details')->where('ra_shop_id', $shop)->whereIn('product_id', $ids)->delete();
            $db::table('ra_stocks')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $ids)->delete();
            $db::table('ra_stock_movements')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $ids)->delete();
            $db::table('ra_products')->whereIn('id', $ids)->whereNotExists(fn ($q) => $q->from('ra_sale_lines')->whereColumn('ra_sale_lines.ra_product_id', 'ra_products.id'))->delete();
            $repairs = $db::table('ra_repairs')->where('ra_shop_id', $shop)->where('notes', '[TEST DATA]')->pluck('id');
            $db::table('ra_repair_events')->whereIn('ra_repair_id', $repairs)->delete();
            $db::table('ra_repairs')->whereIn('id', $repairs)->delete();
        }
        $this->info('Test products, stock and repairs removed. Conditions are kept (shops edit them).');
        return;
    }
    $conditions = [
        'Excellent' => ['Very minor signs of use', 'No dents or cracks', 'Battery health 90% or more', 'All functions working', 'Screen flawless'],
        'Good' => ['Light scratches on body', 'No cracks on screen or back', 'Battery health 85% or more', 'All functions working'],
        'Fair' => ['Visible scratches and small dents', 'No cracks on screen', 'Battery health 80% or more', 'All functions working'],
        'Faulty' => ['Cracked screen or back glass', 'Or a fault such as camera, battery or charging', 'Powers on (we inspect in store)'],
    ];
    foreach ($shops as $shop) {
        $owner = $db::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->value('id');
        if (!$owner) { $this->warn("Shop $shop has no active owner; skipped."); continue; }
        $existingNames = $db::table('ra_trade_conditions')->where('ra_shop_id', $shop)->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->all();
        $existing = 0;
        foreach ($conditions as $name => $bullets) {
            if (in_array(mb_strtolower($name), $existingNames, true)) { $existing++; continue; }
            app(\App\Services\RaTradeConditions::class)->save($shop, $owner, ['name' => $name, 'bullets' => $bullets, 'scope_mode' => 'global', 'scopes' => [], 'active' => true]);
        }
        $branches = $db::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->whereNull('deleted_at')->pluck('id');
        $category = $db::table('ra_catalog_categories')->where('ra_shop_id', $shop)->where('channel', 'accessories')->where('active', 1)->value('id')
            ?? $db::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Accessories', 'channel' => 'accessories', 'active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['TEST-CABLE-USBC', 'TEST USB-C cable 1m', 999], ['TEST-CHARGER-20W', 'TEST 20W fast charger', 1999], ['TEST-CASE-IP15', 'TEST iPhone 15 clear case', 1499], ['TEST-GLASS-IP15', 'TEST iPhone 15 screen protector', 899]] as [$sku, $name, $price]) {
            $id = $db::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->value('id')
                ?? $db::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $name, 'price_pence' => $price, 'cost_pence' => (int) ($price * 0.4),
                    'trade_price_pence' => (int) ($price * 0.8), 'vat_bps' => 2000, 'is_active' => 1, 'publish_website' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $db::table('ra_catalog_product_details')->updateOrInsert(['ra_shop_id' => $shop, 'product_id' => $id], ['channel' => 'accessories', 'category_id' => $category, 'updated_at' => now(), 'created_at' => now()]);
            foreach ($branches as $branch) {
                $db::table('ra_stocks')->updateOrInsert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id], ['quantity' => 10, 'updated_at' => now(), 'created_at' => now()]);
            }
        }
        $customer = $db::table('ra_customers')->where('ra_shop_id', $shop)->where('name', 'TEST Customer')->value('id')
            ?? $db::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => 'TEST Customer', 'created_at' => now(), 'updated_at' => now()]);
        if ($branches->isNotEmpty() && !$db::table('ra_repairs')->where('ra_shop_id', $shop)->where('notes', '[TEST DATA]')->exists()) {
            foreach ([['Apple', 'iPhone 13', 'Cracked screen', 8999, 'in_progress'], ['Samsung', 'Galaxy S22', 'Battery drains fast', 5999, 'completed']] as [$brand, $model, $fault, $quote, $status]) {
                $db::table('ra_repairs')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branches->first(), 'ra_customer_id' => $customer, 'created_by' => $owner,
                    'device_brand' => $brand, 'device_model' => $model, 'fault' => $fault, 'quote_pence' => $quote, 'status' => $status, 'notes' => '[TEST DATA]',
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $this->info("Shop $shop: conditions ".(4 - $existing).' created ('.$existing.' already existed), 4 test products in '.$branches->count().' branch(es), test repairs ready.');
    }
})->purpose('Create (or --remove) test data for the test system');

\Illuminate\Support\Facades\Schedule::command('ra:process-support-replies')->everyMinute()->withoutOverlapping(5);
\Illuminate\Support\Facades\Schedule::command('ra:process-storefront-financial-notices')->everyMinute()->withoutOverlapping(5);
\Illuminate\Support\Facades\Schedule::command('ra:process-issued-repair-quotes')->everyMinute()->withoutOverlapping(5);
// A shop's own price search (27 Dec 2026): does nothing until RA_OWN_PRICE_SEARCH_SHOPS names a shop.
\Illuminate\Support\Facades\Schedule::command('ra:own-price-search')->everyTenMinutes()->withoutOverlapping(30);

// Q-STK-3: record expired stock-request holds (they already stop counting at expiry).
Artisan::command('ra:stock-holds:expire', function () {
    $n = \App\Services\RaStockRequests::expireHolds();
    $this->info("Released {$n} expired stock-request holds.");
    return 0;
})->purpose('Release stock-request holds past their expiry');
\Illuminate\Support\Facades\Schedule::command('ra:stock-holds:expire')->hourly()->withoutOverlapping();
// 0753: read-only Drive inbox → Stock drafts (drafts only). Does nothing unless switched on and connected.
\Illuminate\Support\Facades\Schedule::command('ra:stock-drafts:drive-pickup')->everyTenMinutes()->withoutOverlapping(15);
// Product owner request 13 Dec 2026: charge a trial shop's saved card when its free month ends,
// then monthly. Does nothing unless RA_TRIAL_BILLING_ENABLED is on. --dry-run lists what is due.
Artisan::command('ra:trial-billing {--dry-run} {--date=}', function () {
    if (!\App\Services\RaTrialBilling::enabled()) { $this->info('Trial billing is switched off. Nothing charged.'); return 0; }
    $day = $this->option('date') ? \Carbon\CarbonImmutable::parse($this->option('date'), 'Europe/London')->startOfDay() : null;
    if ($day && !$this->option('dry-run') && $day->gt(\App\Services\RaTrialBilling::today())) { $this->error('A future date can only be used with --dry-run.'); return 1; }
    $rows = app(\App\Services\RaTrialBilling::class)->run($day, (bool) $this->option('dry-run'));
    $rows = array_merge($rows, app(\App\Services\RaSubscriptions::class)->run($day ?? \App\Services\RaTrialBilling::today(), (bool) $this->option('dry-run')));
    foreach ($rows as $r) $this->line("shop {$r['shop']} · {$r['period']} · {$r['status']}".($r['error'] ? " · {$r['error']}" : ''));
    $this->info(count($rows).' plan(s) '.($this->option('dry-run') ? 'due' : 'processed').'.');
    return 0;
})->purpose('Take monthly plan payments for trial shops whose free month has ended');
\Illuminate\Support\Facades\Schedule::command('ra:trial-billing')->dailyAt('10:17')->timezone('Europe/London')->withoutOverlapping(60);

// Trader product/price alerts (automatic mode only; nothing happens unless RA_TRADE_NOTIFY_ENABLED is on and a trader chose automatic).
Artisan::command('ra:trade-notify-scan', function () {
    foreach (app(\App\Services\RaTradeNotify::class)->scan() as $trader => $n) $this->line("trader {$trader}: {$n} shops alerted");
})->purpose('Send automatic trade product/price alerts to linked shops');
\Illuminate\Support\Facades\Schedule::command('ra:trade-notify-scan')->hourlyAt(23)->withoutOverlapping(30);

// Theme Store: release designs whose checkout ran out of time (holds also lapse on their own when read).
Artisan::command('ra:theme-holds-expire', function () {
    if (!\App\Services\RaThemeStore::enabled()) { $this->info('Theme Store is off.'); return 0; }
    $this->info('Released '.\App\Services\RaThemeStore::expireHolds().' expired design hold(s).');
    return 0;
})->purpose('Release Theme Store design holds whose checkout expired');

// Feature chat receipts are short-lived. Approved changes remain in the existing POS audit log.
\Illuminate\Support\Facades\Schedule::call(function () {
    \Illuminate\Support\Facades\DB::table('ra_ai_feature_requests')->where('expires_at', '<=', now())->delete();
})->name('ra-ai-feature-chat-expiry')->everyTenMinutes();

// Signup for existing domains: re-checks ownership proof, DNS and certificates. Does nothing while auto-setup is off.
\Illuminate\Support\Facades\Schedule::command('ra:hosting-setup')->everyFifteenMinutes()->withoutOverlapping(30);

// Device buying & selling prices: opt-in recurring rules. Does nothing while RA_REFERENCE_PRICES_ENABLED is off.
Artisan::command('ra:device-prices-recurring', function () {
    if (!\App\Services\DevicePricing\RaReferencePrices::enabled()) { $this->info('Reference prices are off.'); return 0; }
    foreach (app(\App\Services\DevicePricing\RaDevicePricing::class)->runRecurring() as $line) $this->line($line);
    return 0;
})->purpose('Apply opt-in recurring device price rules (pauses on stale references)');
\Illuminate\Support\Facades\Schedule::command('ra:device-prices-recurring')->dailyAt('06:15')->withoutOverlapping(30);

// Load the released-device list as draft master catalogue entries (nothing is published).
Artisan::command('ra:device-catalogue-load', function () {
    if (!\App\Services\DevicePricing\RaReferencePrices::enabled()) { $this->info('Reference prices are off.'); return 0; }
    $n = app(\App\Services\DevicePricing\RaReferencePrices::class)->seedCatalogue();
    $this->info("{$n['created']} new draft entries, {$n['filled']} filled.");
    return 0;
})->purpose('Load the released-device list as draft master catalogue entries');

// The full device list for the Super Admin catalogue (owner, 26 Dec 2026). Without --apply it only counts. No shop's own list or price changes.
Artisan::command('ra:full-catalogue {--apply} {--undo=}', function () {
    $make = new \App\Services\Catalogue\FullCatalogue;
    if ($file = $this->option('undo')) {
        $n = $make->undo(json_decode((string) file_get_contents($file), true, 8, JSON_THROW_ON_ERROR));
        $this->info("{$n['removed']} removed, {$n['kept']} kept because a shop uses them or something is inside.");
        return 0;
    }
    $prices = fn () => md5(json_encode(DB::table('ra_products')->selectRaw('COUNT(*) n, SUM(price_pence) p')->first()).DB::table('ra_catalog_devices')->count().DB::table('ra_repair_services')->count());
    $was = $prices();
    DB::beginTransaction();
    $log = $make->load();
    $this->info(count($log['created']).' added, '.count($log['published']).' existing ones published, '.count($log['years']).' years filled.');
    $kinds = DB::table('ra_master_catalogue')->selectRaw('kind, COUNT(*) n, SUM(published) p, SUM(image_url IS NOT NULL) pics')->groupBy('kind')->get();
    foreach ($kinds as $k) $this->line("  $k->kind: $k->n in the catalogue, $k->p published, $k->pics with a picture");
    if ($prices() !== $was) { DB::rollBack(); $this->error('Something in a shop changed. Nothing was saved.'); return 1; }
    if (!$this->option('apply')) { DB::rollBack(); $this->line('Only counted. Nothing was saved.'); return 0; }
    \Illuminate\Support\Facades\File::ensureDirectoryExists(storage_path('app/catalogue'));
    file_put_contents($path = storage_path('app/catalogue/load-'.now()->format('Ymd-His').'.json'), json_encode($log));
    DB::commit();
    $this->info("Saved. To undo: php artisan ra:full-catalogue --undo=$path");
    return 0;
})->purpose('Load the full device list into the Super Admin catalogue');

// Email Management: opt-in auto-replies. Only scheduled when Business Email and Email Management are both switched on.
if (config('ra_business_email.enabled') && config('ra_business_email.management_enabled')) {
    \Illuminate\Support\Facades\Schedule::command('ra:email-auto-replies')->everyFiveMinutes()->withoutOverlapping(15);
}

// Website live chat: hand back AI answers that timed out and remove conversations past the retention period.
// Does nothing while RA_LIVE_CHAT_ENABLED is off.
Artisan::command('ra:live-chat-maintain', function () {
    if (!\App\Services\RaLiveChat::enabled()) { $this->info('Live chat is switched off. Nothing changed.'); return 0; }
    $chat = app(\App\Services\RaLiveChat::class);
    $this->info('Handed '.$chat->expireClaims().' timed-out automated answer(s) to the team; removed '.$chat->purge().' old conversation(s).');
    return 0;
})->purpose('Hand timed-out automated chat answers to staff and remove old conversations');
if (config('ra_live_chat.enabled')) {
    \Illuminate\Support\Facades\Schedule::command('ra:live-chat-maintain')->everyMinute()->withoutOverlapping(5);
}

// SPT Manchester two-way sync (owner, 18 Dec 2026). Runs only when RA_SPT_SYNC_ENABLED and RA_SPT_WRITES_ENABLED are on.
if (config('ra_spt.sync_enabled')) {
    \Illuminate\Support\Facades\Schedule::command('ra:spt-sync')->everyFiveMinutes()->withoutOverlapping(10);
}

// Retail <-> trade tracking (18 Dec 2026): send queued trade job and order emails to the two shops.
// The command does nothing unless RA_TRADE_MAIL_AUTO_SEND is on (off by default).
\Illuminate\Support\Facades\Schedule::command('ra:trade-send-mail --auto')->everyFiveMinutes()->withoutOverlapping(10);

// 18 Dec build list item 8: add invite credit for referred shops that have completed their first month.
// Does nothing unless RA_INVITE_BUTTONS is on and Super Admin has set a credit amount.
Artisan::command('ra:wallet-referrals', function () {
    $this->info('Credited: '.\App\Services\RaWallet::settleReferrals());
})->purpose('Add invite credit for referred shops after their first month');
\Illuminate\Support\Facades\Schedule::command('ra:wallet-referrals')->dailyAt('06:20')->withoutOverlapping();

// Mailchimp audience sync (RA_MAILCHIMP, off by default): does nothing while the switch is off.
Artisan::command('ra:mailchimp-sync', function () {
    $c = \App\Services\Connections\RaMailchimp::sync();
    $this->info("Added {$c['added']}, unsubscribed there {$c['unsubscribed_there']}, unsubscribed here {$c['unsubscribed_here']}, failed {$c['failed']}");
})->purpose('Send newsletter subscribers to connected Mailchimp audiences and bring unsubscribes back');
\Illuminate\Support\Facades\Schedule::command('ra:mailchimp-sync')->everyFifteenMinutes()->withoutOverlapping();

// ShipStation tracking import (RA_SHIPSTATION, off by default): read only; does nothing while the switch is off.
Artisan::command('ra:shipstation-sync', function () {
    $c = \App\Services\Connections\RaShipStation::sync();
    $this->info("Tracking added {$c['tracked']}, shipped {$c['shipped']}, unmatched {$c['unmatched']}.");
})->purpose('Bring ShipStation tracking numbers onto matching web orders');
\Illuminate\Support\Facades\Schedule::command('ra:shipstation-sync')->everyThirtyMinutes()->withoutOverlapping();

// Klaviyo list sync (RA_KLAVIYO, off by default): does nothing while the switch is off.
Artisan::command('ra:klaviyo-sync', function () {
    $c = \App\Services\Connections\RaKlaviyo::sync();
    $this->info("Added {$c['added']}, unsubscribed there {$c['unsubscribed_there']}, unsubscribed here {$c['unsubscribed_here']}, failed {$c['failed']}");
})->purpose('Send newsletter subscribers to connected Klaviyo lists and bring unsubscribes back');
\Illuminate\Support\Facades\Schedule::command('ra:klaviyo-sync')->everyFifteenMinutes()->withoutOverlapping();

// Google Drive and Sheets (19 Dec): read shops' sheet edits every five minutes. Only scheduled while RA_GOOGLE_DRIVE is on.
\Illuminate\Support\Facades\Artisan::command('ra:google-drive-sync', function () {
    if (!\App\Services\RaGoogleDrive::available()) return 0;
    $sheets = app(\App\Services\RaGoogleDriveSheets::class);
    foreach (\Illuminate\Support\Facades\DB::table('ra_google_drive_connections')->where('ra_shop_id', '>', 0)->whereNotNull('folder_id')->orderBy('id')->get() as $c) {
        try {
            $n = $sheets->sync($c);
            $this->line("shop {$c->ra_shop_id}: {$n['applied']} updated, {$n['held']} held, {$n['rejected']} rejected");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\DB::table('ra_google_drive_connections')->where('id', $c->id)
                ->update(['last_error' => \Illuminate\Support\Str::limit($e->getMessage(), 250, '')]);
            $this->warn("shop {$c->ra_shop_id}: " . $e->getMessage());
        }
    }
    return 0;
})->purpose('Read Google Sheets edits for shops connected to Google Drive');
if (config('ra_google_drive.enabled')) {
    \Illuminate\Support\Facades\Schedule::command('ra:google-drive-sync')->everyFiveMinutes()->withoutOverlapping(15);
}

// Trade credit (19 Dec): overdue reminders to customers by email. Customer email needs the owner's approval,
// so this only runs while both RA_TRADE_CREDIT and RA_TRADE_CREDIT_EMAILS are on (both off by default).
// Each overdue invoice is reminded at most once every 7 days.
\Illuminate\Support\Facades\Artisan::command('ra:trade-credit-reminders {--dry-run}', function () {
    $dry = (bool) $this->option('dry-run');
    if (!config('ra_trade_credit.enabled') || (!$dry && !config('ra_trade_credit.emails'))) { $this->info('Trade credit emails are switched off.'); return 0; }
    $credit = app(\App\Services\RaTradeCredit::class);
    $db = \Illuminate\Support\Facades\DB::class;
    $sent = 0;
    $groups = $db::table('ra_credit_invoices')->where('due_on', '<', now()->toDateString())
        ->where(fn ($q) => $q->whereNull('reminded_at')->orWhere('reminded_at', '<', now()->subDays(7)))
        ->select('ra_shop_id', 'ra_customer_id')->distinct()->get();
    foreach ($groups as $g) {
        if (!$credit->enabled((int) $g->ra_shop_id)) continue;
        $customer = $db::table('ra_customers')->where('ra_shop_id', $g->ra_shop_id)->where('id', $g->ra_customer_id)->first();
        if (!$customer || !filter_var($customer->email ?? '', FILTER_VALIDATE_EMAIL)) continue;
        $overdue = $credit->invoices((int) $g->ra_shop_id, (int) $g->ra_customer_id, true)->filter(fn ($i) => $i->overdue);
        if ($overdue->isEmpty()) continue;
        $shop = $db::table('ra_shops')->where('id', $g->ra_shop_id)->value('name');
        $total = (int) $overdue->sum('balance_pence');
        $body = "Hello {$customer->name},\n\nThis is a reminder from {$shop} that £".number_format($total / 100, 2)." on your account is past its due date:\n\n"
            .$overdue->map(fn ($i) => '- Sale #'.$i->ra_sale_id.', due '.\Carbon\Carbon::parse($i->due_on)->format('j M Y').': £'.number_format($i->balance_pence / 100, 2))->implode("\n")
            ."\n\nPlease contact us to arrange payment. If you have already paid, thank you, and please ignore this message.\n\n{$shop}";
        if ($dry) { $this->line("Would remind customer {$customer->id} of shop {$g->ra_shop_id}: £".number_format($total / 100, 2)); continue; }
        \Illuminate\Support\Facades\Mail::raw($body, fn ($m) => $m->to($customer->email)->subject("Payment reminder from {$shop}"));
        $db::table('ra_credit_invoices')->whereIn('id', $overdue->pluck('id'))->update(['reminded_at' => now()]);
        $sent++;
    }
    $this->info("Reminders sent: {$sent}");
    return 0;
})->purpose('Email overdue trade credit reminders (only when RA_TRADE_CREDIT_EMAILS is on)');
if (config('ra_trade_credit.enabled') && config('ra_trade_credit.emails')) {
    \Illuminate\Support\Facades\Schedule::command('ra:trade-credit-reminders')->dailyAt('09:13')->withoutOverlapping(30);
}

// Direct Debit (RA_DIRECT_DEBIT): collects open Repair Access statements from shops paying by Direct Debit, and trade
// commission at the threshold or month end. Takes real money, so it is scheduled only while RA_DD_COLLECTIONS is on
// (off by default) and still does nothing unless platform charging is on and "Keep it free" is off.
\Illuminate\Support\Facades\Artisan::command('ra:direct-debit-run', function () {
    $dd = app(\App\Services\RaDirectDebit::class);
    if (!$dd->collecting()) { $this->info('Direct Debit collections are switched off.'); return 0; }
    $out = $dd->run();
    $this->info('Started '.$out['statements'].' statement and '.$out['commission'].' commission collection(s).');
    return 0;
})->purpose('Collect Repair Access bills and trade commission by Direct Debit (only when RA_DD_COLLECTIONS is on)');
if (config('ra_direct_debit.enabled') && config('ra_direct_debit.collections')) {
    \Illuminate\Support\Facades\Schedule::command('ra:direct-debit-run')->dailyAt('10:17')->withoutOverlapping(30);
}

// Admin phone app push notifications (RA_MOBILE_PUSH, off by default): new repairs, low stock, trade orders.
\Illuminate\Support\Facades\Artisan::command('ra:mobile-push', function () {
    if (!\App\Services\RaMobilePush::enabled()) { $this->info('Phone push notifications are switched off.'); return 0; }
    $this->info('Pushed '.\App\Services\RaMobilePush::run().' event(s).');
    return 0;
})->purpose('Send admin phone app push notifications (only when RA_MOBILE_PUSH is on)');
if (config('ra_mobile_staff.enabled') && config('ra_mobile_staff.push')) {
    \Illuminate\Support\Facades\Schedule::command('ra:mobile-push')->everyFiveMinutes()->withoutOverlapping(10);
}

// Page help (RA_PAGE_HELP, off by default): a post the owner said Yes to goes out by itself within five minutes.
if (config('ra_page_help.enabled') && config('ra_marketing.enabled')) {
    \Illuminate\Support\Facades\Schedule::command('ra:marketing-run')->everyFiveMinutes()->withoutOverlapping(10);
}
// Google Ads figures, once each morning. It only reads: posts keep to their own switch above.
if (config('ra_marketing.enabled') && config('ra_marketing.google_ads.enabled')) {
    \Illuminate\Support\Facades\Schedule::call(fn () => \App\Services\RaMarketing::syncAds())->name('ra-ads-morning-read')->dailyAt('06:23')->timezone('Europe/London')->withoutOverlapping(30);
}

// WhatsApp offers (RA_WHATSAPP_PROMOS, off by default): sends offers the shop owner has approved, in small batches.
\Illuminate\Support\Facades\Artisan::command('ra:whatsapp-promos', function () {
    if (!\App\Services\WhatsApp\RaWhatsAppPromos::enabled()) { $this->info('WhatsApp offers are switched off.'); return 0; }
    $this->info('Sent '.\App\Services\WhatsApp\RaWhatsAppPromos::run()['sent'].' offer message(s).');
    return 0;
})->purpose('Send owner-approved WhatsApp offers (only when RA_WHATSAPP_PROMOS is on)');
if (config('ra_whatsapp.promos') && config('ra_whatsapp.shop_numbers')) {
    \Illuminate\Support\Facades\Schedule::command('ra:whatsapp-promos')->everyMinute()->withoutOverlapping(10);
}

// Apple Pay and Google Pay choice (22 Dec 2026): follow what each shop switches on or off in its own Stripe account.
Artisan::command('ra:website-wallets-refresh', function () {
    if (!\App\Services\RaWebsiteWallets::enabled()) return;
    foreach (\Illuminate\Support\Facades\DB::table('ra_website_wallets')->where('mode', (string) config('ra_stripe.mode'))->pluck('ra_shop_id') as $id) {
        try { app(\App\Services\RaWebsiteWallets::class)->refresh((int) $id); } catch (\Throwable $e) { $this->warn("shop $id: not refreshed"); }
    }
})->purpose('Copy each shop\'s Stripe payment methods into its website wallet choice');
if (config('ra_stripe.website_wallets')) \Illuminate\Support\Facades\Schedule::command('ra:website-wallets-refresh')->dailyAt('04:17')->withoutOverlapping(30);

// Public sales website price (23 Dec 2026): also hourly, in case the pages were uploaded again.
Artisan::command('ra:sales-site', function () {
    foreach (\App\Services\RaSalesSite::sync() ?: ['sales site' => 'switched off or not found'] as $f => $r) $this->line("$f: $r");
})->purpose('Put the shop website price, or Free, on the public sales pages');
if (config('ra_trial.sales_site_price')) \Illuminate\Support\Facades\Schedule::command('ra:sales-site')->hourlyAt(23)->withoutOverlapping(30);

// Keep what each sold item cost, so later cost changes never alter past profit (detailed reports, 23 Dec 2026).
Artisan::command('ra:sale-costs', function () {
    $this->line('Costs kept: '.\App\Services\Reports\RaSaleCosts::stamp());
})->purpose('Keep the cost of each sold item as it was when sold');
\Illuminate\Support\Facades\Schedule::command('ra:sale-costs')->hourlyAt(37)->withoutOverlapping(30);

// Repeat bills (23 Dec 2026): put baskets that are due on the till. Nobody is charged and nothing is sent.
Artisan::command('ra:repeat-bills', function () {
    $this->line('Bills ready: '.\App\Services\Customers\RaRepeatBills::run(now('Europe/London')->toDateString()));
})->purpose('Make the repeat bills that are due today');
\Illuminate\Support\Facades\Schedule::command('ra:repeat-bills')->hourlyAt(11)->withoutOverlapping(30);

// Video maker (24 Dec 2026): unfinished videos, and the customer clips in them, go after a day.
Artisan::command('ra:videos-tidy', function () {
    $this->line('Unfinished videos removed: '.\App\Services\Videos\RaVideos::tidy());
})->purpose('Remove video clips that were never finished');
\Illuminate\Support\Facades\Schedule::command('ra:videos-tidy')->hourlyAt(47)->withoutOverlapping(30);

// Sample orders from the test websites (31 Dec 2026) go after 30 days, also for a shop whose samples were switched off.
Artisan::command('ra:sample-orders-tidy', function () {
    $this->line('Sample orders deleted: '.\App\Services\RaTestSamples::tidy());
})->purpose('Delete old test orders for sample stock');
\Illuminate\Support\Facades\Schedule::command('ra:sample-orders-tidy')->dailyAt('04:41')->withoutOverlapping(30);

// Seller ID and photo (25 Dec 2026): pictures whose time is up are deleted, for every shop, also one that switched the feature off.
Artisan::command('ra:seller-ids-tidy', function () {
    $this->line('Seller records deleted: '.\App\Services\RaSellerIds::tidy());
})->purpose('Delete seller ID pictures when their time is up');
\Illuminate\Support\Facades\Schedule::command('ra:seller-ids-tidy')->hourlyAt(52)->withoutOverlapping(30);

// Marketing screens (RA_MARKETING_SCREENS_SHOPS, off by default): after the last reminder to staff goes unanswered, the owner is told.
\Illuminate\Support\Facades\Artisan::command('ra:staff-reminders', function () {
    $this->info(\App\Services\Marketing\Screens\StaffReminders::run().' passed on to owners.');
    return 0;
})->purpose('Tell the owner about calls and jobs nobody has answered for');
if (!in_array(trim((string) config('ra_marketing.screens')), ['', '0'], true)) \Illuminate\Support\Facades\Schedule::command('ra:staff-reminders')->everyFiveMinutes()->withoutOverlapping(10);

// Shops to watch and buyer messages: one small reading an hour, only where a shop or Super Admin has them.
if (config('ra_social_screens.watch_admin') || !in_array(trim((string) config('ra_social_screens.shops')), ['', '0'], true)) \Illuminate\Support\Facades\Schedule::command('ra:shops-to-watch')->hourlyAt(23)->withoutOverlapping(30);

// Eva's reminders and alerts (RA_EVA_REMINDERS_SHOPS, off by default): due reminders every minute, old dashboards every five.
\Illuminate\Support\Facades\Artisan::command('ra:eva-reminders {--count}', function () {
    $this->info(\App\Services\AgentPro\EvaReminders::run($this->option('count') || now()->minute % 5 === 0).' alert(s).');
})->purpose('Tell people about due reminders and what is waiting');
\Illuminate\Support\Facades\Artisan::command('ra:eva-folders', function () {
    $this->info(\App\Services\AgentPro\EvaShopNotes::copy().' folder(s) saved. '.\App\Services\AgentPro\EvaChats::copy().' chat file(s) saved.');
})->purpose("Copy what Eva learned in each shop to that shop's own hosting");
if (array_diff([trim((string) config('ra_eva_shop_notes.shops')), trim((string) config('ra_eva_shop_notes.chats'))], ['', '0'])) \Illuminate\Support\Facades\Schedule::command('ra:eva-folders')->everyTenMinutes()->withoutOverlapping(30);
\Illuminate\Support\Facades\Artisan::command('ra:website-speed', function () {
    $this->info(\App\Services\RaWebsiteChecks::measure().' website(s) checked.');
})->purpose('Run the website speed checks shops asked for');
\Illuminate\Support\Facades\Artisan::command('ra:website-news', function () {
    $this->info(\App\Services\RaWebsiteChecks::tell().' page(s) told.');
})->purpose('Tell Bing and other search engines which pages changed');
if (!in_array(trim((string) config('ra_website_checks.shops')), ['', '0'], true)) {
    \Illuminate\Support\Facades\Schedule::command('ra:website-speed')->everyMinute()->withoutOverlapping(15);
    \Illuminate\Support\Facades\Schedule::command('ra:website-news')->everyFifteenMinutes()->withoutOverlapping(30);
}
if (!in_array(trim((string) config('ra_eva_reminders.shops')), ['', '0'], true)) \Illuminate\Support\Facades\Schedule::command('ra:eva-reminders')->everyMinute()->withoutOverlapping(10);

// The five set jobs in the Repair Agent plans (RA_SHOP_JOBS_SHOPS, off by default).
\Illuminate\Support\Facades\Artisan::command('ra:shop-jobs', function () {
    foreach (\App\Services\ShopJobs\ShopJobs::run() as $job => $n) $this->info("$job: $n");
})->purpose('Collection reminders, low stock, daily summary, late repairs and review requests');
if (!in_array(trim((string) config('ra_shop_jobs.shops')), ['', '0'], true)) \Illuminate\Support\Facades\Schedule::command('ra:shop-jobs')->everyTenMinutes()->withoutOverlapping(30);

// Super Admin's Clear test data: the copies kept for putting things back go when their time is over.
\Illuminate\Support\Facades\Artisan::command('ra:cleared-test-data-tidy', fn () => $this->info(\App\Services\RaTestDataClear::tidy().' old copies removed.'))->purpose('Removes copies of cleared test data after their time');
\Illuminate\Support\Facades\Schedule::command('ra:cleared-test-data-tidy')->dailyAt('03:41')->withoutOverlapping(30);

// Automatic SEO work (RA_SEO_WORK_SHOPS, off by default), only for shops Super Admin gave a level to.
\Illuminate\Support\Facades\Artisan::command('ra:seo-work', fn () => $this->info(\App\Services\Grow\SeoWork::run().' shop(s) worked on.'))->purpose('Titles, website checks, profile reminders and draft Google posts');
if (!in_array(trim((string) config('ra_grow.seo')), ['', '0'], true)) \Illuminate\Support\Facades\Schedule::command('ra:seo-work')->dailyAt('03:23')->withoutOverlapping(120);

// What happened on shops' computers (Eva and screen help) is kept for the days in config/ra_computer.php.
\Illuminate\Support\Facades\Artisan::command('ra:computer-record-tidy', fn () => $this->info(\App\Services\Computers\Computers::tidy().' old line(s) removed.'))->purpose("Removes old lines from the record of shops' computers");
\Illuminate\Support\Facades\Schedule::command('ra:computer-record-tidy')->dailyAt('03:47')->withoutOverlapping(30);
// Screen help: ends what nobody is looking after and clears the memory. And a check of this server before it is switched on.
\Illuminate\Support\Facades\Artisan::command('ra:screen-help-tidy', fn () => $this->info(\App\Services\Computers\ScreenHelp::tidy().' left-over picture(s) cleared.'))->purpose('Ends screen help that nobody is looking after');
\Illuminate\Support\Facades\Schedule::command('ra:screen-help-tidy')->everyMinute()->withoutOverlapping(5); // also with the shops switched off: that is when something could be left behind
\Illuminate\Support\Facades\Artisan::command('ra:screen-help-check', function () {
    $this->line('Pictures can be kept in memory: '.(\App\Services\Computers\Pictures::folder() ? 'yes' : 'NO, screen help will not start'));
    $this->line('Switched on for a shop: '.(\App\Services\Computers\ScreenHelp::anywhere() ? 'yes' : 'no'));
    $this->line('Two-step sign-in is enforced for staff: '.(config('ra_identity.mfa_enforce') ? 'yes' : 'NO. Screen help still asks for it'));
    $named = \App\Models\User::whereIn('id', array_map('intval', explode(',', (string) config('ra_computer.helpers'))))->get();
    $this->line('Named staff who can help: '.$named->filter(fn ($u) => \App\Services\Computers\ScreenHelp::helper($u))->count().', with an authenticator set up: '.$named->filter(fn ($u) => \App\Services\Computers\ScreenHelp::helper($u) && $u->hasMfa())->count());
})->purpose('Says whether this server is ready for screen help');

// Part views: the list of parts on the shop's own parts website, so a view is counted without waiting for that website's server.
\Illuminate\Support\Facades\Artisan::command('ra:part-views-list', fn () => $this->info(app(\App\Services\Spt\RaSptPartViews::class)->refresh().' parts.'))->purpose('Fetches the parts website\'s list for counting views');
if (config('ra_spt.part_views')) \Illuminate\Support\Facades\Schedule::command('ra:part-views-list')->everyThirtyMinutes()->withoutOverlapping(10);

// Reconcile only already-created collection payment holds for the configured pilot.
Artisan::command('ra:collection-payment-reconcile', function () {
    $summary=app(\App\Services\RaCollectionOnlinePay::class)->reconcileExpired();
    $summary['receipts']=\App\Services\RaPaidReceiptRecovery::sweep();
    $this->line(json_encode($summary));
})->purpose('Reconcile expired collection checkout holds without initiating payment');
\Illuminate\Support\Facades\Schedule::command('ra:collection-payment-reconcile')->everyFiveMinutes()->withoutOverlapping(10);

// Read existing session IDs only. The recovery switch is independent of new exchange intake.
Artisan::command('ra:exchange-payment-reconcile', function () {
    $stats = app(\App\Services\RaExchangeCheckout::class)->sweep();
    $stats['bank_details_deleted'] = \App\Services\RaExchangePayouts::tidy();
    $this->line(json_encode($stats, JSON_THROW_ON_ERROR));
    return $stats['errors'] ? 1 : 0;
})->purpose('Verify exchange balances and delete old bank details, without initiating payment or payout');
// Also runs while an exchange from before a switch went off still has an open payment or saved bank details.
\Illuminate\Support\Facades\Schedule::command('ra:exchange-payment-reconcile')->everyFiveMinutes()->withoutOverlapping(15)
    ->when(fn () => config('ra_exchange.reconcile') === true || \App\Services\RaPilotExchange::shops() !== [] || \App\Services\RaExchangePayouts::left());

Artisan::command('ra:exchange-release-check {key} {value} {pin}', function () {
    $flag = match ($this->argument('key')) {
        'RA_PHONELABS_EXCHANGE_ENABLED' => 'enabled',
        'RA_PHONELABS_EXCHANGE_RECONCILE' => 'reconcile',
        default => null,
    };
    $value = $this->argument('value');
    $pin = $this->argument('pin');
    if (!$flag || !in_array($value, ['true','false'], true)) return 1;
    if ($pin === 'applied') {
        return config("ra_exchange.$flag") === ($value === 'true')
            && !(config('ra_exchange.enabled') && !config('ra_exchange.reconcile')) ? 0 : 1;
    }
    try {
        $host = 'testweb.phonelabs.co.uk';
        if ($value !== 'true' || \App\Services\RaPilotExchange::HOST !== $host
            || \App\Services\RaPilotExchange::mode() !== 'live'
            || \App\Services\RaExchangeCheckout::accountPin() !== $pin
            || (\App\Services\RaCollectionRollout::pairs()[$host] ?? null) !== 3
            || !\App\Services\RaLocalPostcodeLookup::enabledFor(3)
            || !config('ra_stripe.checkout_enabled') || !config('ra_financial.actions_enabled')
            || !\App\Services\Phones\Accounts::on(3)
            || ($flag === 'enabled' && config('ra_exchange.reconcile') !== true)) return 1;
        $site = \Illuminate\Support\Facades\DB::table('ra_frontend_sites')->where('host',$host)->sole();
        $domain = \Illuminate\Support\Facades\DB::table('ra_storefront_domains')->where('domain',$host)->sole();
        if ((int)$site->ra_shop_id !== 3 || (int)$domain->ra_shop_id !== 3
            || $site->status !== 'active' || !$site->storefront_enabled || $site->preview_only
            || trim(\Illuminate\Support\Facades\Crypt::decryptString($site->secret)) === ''
            || !\Illuminate\Support\Facades\DB::table('ra_shops')->where('id',3)->where('status','approved')->exists()
            || !\Illuminate\Support\Facades\DB::table('ra_branches')->where('ra_shop_id',3)
                ->where('id',$site->default_branch_id)->where('is_active',true)->exists()) return 1;
        $stripe = app(\App\Services\RaStripePaymentService::class);
        return ($stripe->localReadiness(3,'live')['available'] ?? false)
            && $stripe->clientForShop(3,'live')->accounts->retrieve()->id === $pin ? 0 : 1;
    } catch (\Throwable) {
        return 1;
    }
})->purpose('Check PhoneLabs exchange release prerequisites without creating a payment');

// Bank transfer plans (RA_BANK_TRANSFER_SHOPS, off by default): the next month's payment and its new reference. Nothing is charged by it.
\Illuminate\Support\Facades\Artisan::command('ra:bank-renewals', fn () => $this->info(\App\Services\RaBankTransfer::renew().' payment(s) made.'))->purpose("Makes each plan's next bank transfer payment, with a new reference");
if (!in_array(trim((string) config('ra_bank_transfer.shops')), ['', '0'], true)) \Illuminate\Support\Facades\Schedule::command('ra:bank-renewals')->dailyAt('06:13')->withoutOverlapping(30);
