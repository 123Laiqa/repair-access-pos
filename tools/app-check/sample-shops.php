<?php
// Three made-up shops for the phone check, on an empty throwaway database only.
if (DB::getDriverName() !== 'sqlite' || DB::table('ra_shops')->exists()) { exit('Only for an empty test database.'); }

$mk=function($slug,$name,$people){ $id=(int)RaShop::create(['name'=>$name,'slug'=>$slug,'contact_email'=>"$slug@example.test",'status'=>'approved'])->id;
 $b=(int)DB::table('ra_branches')->insertGetId(array_filter(['ra_shop_id'=>$id,'name'=>'Main','created_at'=>now(),'updated_at'=>now(),'is_active'=>Schema::hasColumn('ra_branches','is_active')?1:null],fn($v)=>$v!==null));
 foreach($people as [$mail,$role]){ $u=User::forceCreate(['name'=>'Sample '.ucfirst($role),'email'=>$mail,'password'=>bcrypt('test-password-123456'),'ra_shop_id'=>$id,'ra_role'=>$role,'ra_status'=>'active','mfa_secret'=>'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP','mfa_enabled_at'=>now()]);
  DB::table('ra_branch_user')->insert(['ra_shop_id'=>$id,'user_id'=>$u->id,'ra_branch_id'=>$b]); } return [$id,$b]; };
[$a]=$mk('parts-x','Sample Parts',[['owner@parts.example.test','owner'],['cashier@parts.example.test','cashier']]);
[$f,$b]=$mk('fix-x','Sample Fix',[['owner@fix.example.test','owner'],['cashier@fix.example.test','cashier'],['technician@fix.example.test','technician']]);
// An owner with no authenticator yet, who may skip it at three sign-ins.
$n=User::forceCreate(['name'=>'Sample New','email'=>'new@fix.example.test','password'=>bcrypt('test-password-123456'),'ra_shop_id'=>$f,'ra_role'=>'owner','ra_status'=>'active']);
DB::table('ra_branch_user')->insert(['ra_shop_id'=>$f,'user_id'=>$n->id,'ra_branch_id'=>$b]);
User::forceCreate(['name'=>'Sample Super','email'=>'super@example.test','password'=>bcrypt('test-password-123456'),'ra_role'=>'super_admin','ra_status'=>'active','mfa_secret'=>'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP','mfa_enabled_at'=>now()]);
$p=DB::table('ra_products')->insertGetId(['ra_shop_id'=>$f,'name'=>'Sample Phone X','sku'=>'SPX','price_pence'=>1000,'serialized'=>1,'is_active'=>1,'created_at'=>now(),'updated_at'=>now()]);
DB::table('ra_stocks')->insert(['ra_shop_id'=>$f,'ra_branch_id'=>$b,'ra_product_id'=>$p,'quantity'=>1,'created_at'=>now(),'updated_at'=>now()]);
DB::table('ra_serial_units')->insert(['ra_shop_id'=>$f,'ra_branch_id'=>$b,'ra_product_id'=>$p,'serial'=>'350000000000001','status'=>'in_stock','created_at'=>now(),'updated_at'=>now()]);
// The phone trader (RA_MOBILE_TRADE_SHOPS=3): three phones with made-up IMEIs.
[$t,$tb]=$mk('trade-x','Sample Trade',[['owner@trade.example.test','owner']]);
App\Services\Phones\PhoneStock::save($t,$tb,(int)User::where('ra_shop_id',$t)->value('id'),array_map(fn($i)=>['imei'=>$i,'type'=>'Phone','make'=>'Apple','model'=>'iPhone 13','capacity'=>'128GB','grade'=>'A','colour'=>'Black','purchase'=>'200','sale'=>'250','tax'=>'standard'],['350000010000012','350000010000020','350000010000038']),['new_supplier'=>'Sample Supplier','received_on'=>date('Y-m-d'),'request_key'=>(string)Illuminate\Support\Str::uuid()]);
// A made-up key, so Eva's buttons show and the phone asks for the microphone. No call can connect with it.
App\Services\RaPlatformAccounts::save('gemini',['api_key'=>'AIza'.str_repeat('x',35)],(int)User::first()->id);
echo "ids $a $f $t\n";
