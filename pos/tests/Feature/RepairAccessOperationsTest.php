<?php

namespace Tests\Feature;

use App\Models\{RaShop,RaBranch,User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RepairAccessOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function shopOwner(string $suffix): array
    {
        $shop=RaShop::create(['name'=>'Pilot '.$suffix,'slug'=>'pilot-'.$suffix,
            'contact_email'=>$suffix.'@example.test','status'=>'approved']);
        $owner=User::create(['name'=>'Owner '.$suffix,'email'=>'owner'.$suffix.'@example.test',
            'password'=>'example-secure-password-1234','ra_shop_id'=>$shop->id,'ra_role'=>'owner','ra_status'=>'active']);
        $branch=RaBranch::create(['ra_shop_id'=>$shop->id,'name'=>'Main '.$suffix,'is_active'=>true]);
        return [$shop,$owner,$branch];
    }

    private function createProduct(int $shopId, string $sku='SKU1', int $pence=1200, bool $serialized=false): int
    {
        return DB::table('ra_products')->insertGetId([
            'ra_shop_id'=>$shopId,'sku'=>$sku,'name'=>'Test Device','price_pence'=>$pence,
            'cost_pence'=>300,'vat_bps'=>2000,'serialized'=>$serialized,'is_active'=>true,
            'created_at'=>now(),'updated_at'=>now()
        ]);
    }

    public function test_owner_can_complete_cash_sale_and_stock_decreases(): void
    {
        [$shop,$owner,$branch]=$this->shopOwner('a');
        $product=$this->createProduct($shop->id);
        DB::table('ra_stocks')->insert(['ra_shop_id'=>$shop->id,'ra_branch_id'=>$branch->id,
            'ra_product_id'=>$product,'quantity'=>5,'created_at'=>now(),'updated_at'=>now()]);
        $response=$this->actingAs($owner)->post('/pos/checkout',[
            'checkout_token'=>(string) Str::uuid(),
            'branch_id'=>$branch->id,'payment_method'=>'cash','tendered'=>'30.00',
            'items'=>[['product_id'=>$product,'quantity'=>2]]
        ]);
        $response->assertRedirect();
        $this->assertDatabaseHas('ra_stocks',['ra_product_id'=>$product,'quantity'=>3]);
        $this->assertDatabaseHas('ra_sales',['ra_shop_id'=>$shop->id,'total_pence'=>2400,
            'vat_pence'=>400,'subtotal_pence'=>2000,'paid_pence'=>2400,'change_pence'=>600]);
        $this->assertDatabaseHas('ra_stock_movements',['ra_product_id'=>$product,'quantity_change'=>-2,'reason'=>'sale']);
    }

    public function test_insufficient_stock_prevents_sale(): void
    {
        [$shop,$owner,$branch]=$this->shopOwner('a');
        $product=$this->createProduct($shop->id);
        DB::table('ra_stocks')->insert(['ra_shop_id'=>$shop->id,'ra_branch_id'=>$branch->id,
            'ra_product_id'=>$product,'quantity'=>1,'created_at'=>now(),'updated_at'=>now()]);
        $this->actingAs($owner)->from('/pos/checkout')->post('/pos/checkout',[
            'checkout_token'=>(string) Str::uuid(),
            'branch_id'=>$branch->id,'payment_method'=>'card_recorded',
            'items'=>[['product_id'=>$product,'quantity'=>2]]
        ])->assertRedirect('/pos/checkout')->assertSessionHasErrors('items');
        $this->assertDatabaseCount('ra_sales',0);
        $this->assertDatabaseHas('ra_stocks',['ra_product_id'=>$product,'quantity'=>1]);
    }

    public function test_one_shop_cannot_read_or_edit_other_shop_customers_products_or_receipts(): void
    {
        [$a,$ownerA,$branchA]=$this->shopOwner('a');
        [$b,$ownerB,$branchB]=$this->shopOwner('b');
        $customer=DB::table('ra_customers')->insertGetId(['ra_shop_id'=>$b->id,'name'=>'Private',
            'created_at'=>now(),'updated_at'=>now()]);
        $product=$this->createProduct($b->id,'SECURE');
        $this->actingAs($ownerA)->patch('/pos/customers/'.$customer,['name'=>'Attempted edit'])
            ->assertNotFound();
        $this->actingAs($ownerA)->patch('/pos/products/'.$product,[
            'name'=>'Attack','sku'=>'ATTACK','price'=>'9.00','cost'=>'1.00','vat_bps'=>'2000',
            'is_active'=>'1'
        ])->assertNotFound();
        $this->actingAs($ownerA)->post('/pos/inventory/adjust',[
            'branch_id'=>$branchA->id,'product_id'=>$product,'change'=>1,'reason'=>'opening_stock'
        ])->assertNotFound();
        $this->actingAs($ownerA)->post('/pos/checkout',[
            'checkout_token'=>(string) Str::uuid(),
            'branch_id'=>$branchB->id,'payment_method'=>'cash','tendered'=>'20.00',
            'items'=>[['product_id'=>$product,'quantity'=>1]]
        ])->assertForbidden();
        $this->assertDatabaseHas('ra_customers',['id'=>$customer,'name'=>'Private']);
    }

    public function test_admin_cannot_access_shop_checkout(): void
    {
        $admin=User::create(['name'=>'Platform Admin','email'=>'admin@example.test',
            'password'=>'a-very-long-private-password','ra_role'=>'super_admin','ra_status'=>'active']);
        $this->actingAs($admin)->get('/pos/checkout')->assertForbidden();
    }

    public function test_serial_unit_can_be_received_and_sold_once(): void
    {
        [$shop,$owner,$branch]=$this->shopOwner('a');
        $product=$this->createProduct($shop->id,'SERIAL',12000,true);
        $this->actingAs($owner)->post('/pos/inventory/adjust',[
            'branch_id'=>$branch->id,'product_id'=>$product,'change'=>1,
            'reason'=>'opening_stock','serial'=>'IMEI0123456789'
        ])->assertRedirect();
        $this->assertDatabaseHas('ra_serial_units',['serial'=>'IMEI0123456789','status'=>'in_stock']);
        $this->actingAs($owner)->post('/pos/checkout',[
            'checkout_token'=>(string) Str::uuid(),
            'branch_id'=>$branch->id,'payment_method'=>'card_recorded',
            'items'=>[['product_id'=>$product,'quantity'=>1,'serial'=>'IMEI0123456789']]
        ])->assertRedirect();
        $this->assertDatabaseHas('ra_serial_units',['serial'=>'IMEI0123456789','status'=>'sold']);
        $this->assertDatabaseHas('ra_stocks',['ra_product_id'=>$product,'quantity'=>0]);
    }

    public function test_shop_owner_does_not_see_super_admin_internal_support_note(): void
    {
        [$shop,$owner,$branch]=$this->shopOwner('a');
        $admin=User::create(['name'=>'Admin','email'=>'admin@example.test',
            'password'=>'very-long-secure-password','ra_role'=>'super_admin','ra_status'=>'active']);
        $ticket=DB::table('ra_support_tickets')->insertGetId(['ra_shop_id'=>$shop->id,
            'created_by'=>$owner->id,'subject'=>'Question','priority'=>'normal',
            'status'=>'open','created_at'=>now(),'updated_at'=>now()]);
        DB::table('ra_support_messages')->insert(['ra_support_ticket_id'=>$ticket,'user_id'=>$admin->id,
            'body'=>'Private note only for platform','internal'=>true,'created_at'=>now(),'updated_at'=>now()]);
        $this->actingAs($owner)->get('/support/'.$ticket)->assertOk()->assertDontSee('Private note only for platform');
    }

    public function test_zero_stock_prevents_checkout_sale(): void
    {
        [$shop,$owner,$branch]=$this->shopOwner('zero');
        $product=$this->createProduct($shop->id,'ZERO');
        DB::table('ra_stocks')->insert([
            'ra_shop_id'=>$shop->id,'ra_branch_id'=>$branch->id,
            'ra_product_id'=>$product,'quantity'=>0,
            'created_at'=>now(),'updated_at'=>now()
        ]);

        $this->actingAs($owner)->from('/pos/checkout')->post('/pos/checkout',[
            'checkout_token'=>(string) Str::uuid(),
            'branch_id'=>$branch->id,
            'payment_method'=>'cash',
            'tendered'=>'20.00',
            'items'=>[['product_id'=>$product,'quantity'=>1]]
        ])->assertRedirect('/pos/checkout')->assertSessionHasErrors('items');

        $this->assertDatabaseCount('ra_sales',0);
        $this->assertDatabaseHas('ra_stocks',[
            'ra_shop_id'=>$shop->id,'ra_branch_id'=>$branch->id,
            'ra_product_id'=>$product,'quantity'=>0
        ]);
    }

    public function test_same_shop_other_branch_stock_cannot_be_sold(): void
    {
        [$shop,$owner,$branchA]=$this->shopOwner('branch');
        $branchB=RaBranch::create([
            'ra_shop_id'=>$shop->id,'name'=>'Second branch','is_active'=>true
        ]);
        $product=$this->createProduct($shop->id,'OTHER-BRANCH');

        DB::table('ra_stocks')->insert([
            'ra_shop_id'=>$shop->id,'ra_branch_id'=>$branchA->id,
            'ra_product_id'=>$product,'quantity'=>0,
            'created_at'=>now(),'updated_at'=>now()
        ]);
        DB::table('ra_stocks')->insert([
            'ra_shop_id'=>$shop->id,'ra_branch_id'=>$branchB->id,
            'ra_product_id'=>$product,'quantity'=>5,
            'created_at'=>now(),'updated_at'=>now()
        ]);

        $this->actingAs($owner)->from('/pos/checkout')->post('/pos/checkout',[
            'checkout_token'=>(string) Str::uuid(),
            'branch_id'=>$branchA->id,
            'payment_method'=>'cash',
            'tendered'=>'20.00',
            'items'=>[['product_id'=>$product,'quantity'=>1]]
        ])->assertRedirect('/pos/checkout')->assertSessionHasErrors('items');

        $this->assertDatabaseCount('ra_sales',0);
        $this->assertDatabaseHas('ra_stocks',[
            'ra_branch_id'=>$branchA->id,
            'ra_product_id'=>$product,'quantity'=>0
        ]);
        $this->assertDatabaseHas('ra_stocks',[
            'ra_branch_id'=>$branchB->id,
            'ra_product_id'=>$product,'quantity'=>5
        ]);
    }

}
