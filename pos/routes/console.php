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

// Release stock held by website collection orders that were never collected.
Artisan::command('ra:storefront-expire-orders', function () {
    $count = \App\Services\StorefrontRequests::expireStaleOrders();
    $this->info("Expired {$count} uncollected website order(s).");
})->purpose('Cancel uncollected website orders past the hold period and return their stock');

\Illuminate\Support\Facades\Schedule::command('ra:storefront-expire-orders')->hourly()->withoutOverlapping();
