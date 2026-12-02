<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * C19 isolated HTTP regression checks. Never connects to production MySQL.
 * Database is a separate in-memory SQLite connection with fixture-only records.
 */
class RaCorporateC19WorkflowTest extends TestCase
{
    private User $owner;
    private User $reviewer;
    private User $outsider;
    private int $batchId;
    private int $deviceId;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');
        if (DB::connection('sqlite')->getDriverName() !== 'sqlite' ||
            DB::connection('sqlite')->getDatabaseName() !== ':memory:') {
            throw new \RuntimeException('C19 refuses non-memory database.');
        }
        Schema::create('ra_shops', function (Blueprint $t) {
            $t->id(); $t->string('status', 40);
        });
        DB::table('ra_shops')->insert([['id'=>1,'status'=>'approved'],['id'=>2,'status'=>'approved']]);
        foreach ([
            '2026_11_02_230000_create_ra_corporate_pilot.php',
            '2026_11_02_230300_create_ra_corporate_closeouts.php',
            '2026_11_02_230400_create_ra_corporate_billing_decisions.php',
            '2026_11_02_230500_create_ra_corporate_invoice_preparations.php',
            '2026_11_02_230600_create_ra_corporate_finance_handovers.php',
        ] as $migration) {
            $path = database_path('migrations/'.$migration);
            if (!is_file($path)) throw new \RuntimeException('Required migration missing: '.$migration);
            (require $path)->up();
        }
        $this->owner = $this->testUser(101, 1);
        $this->reviewer = $this->testUser(102, 1);
        $this->outsider = $this->testUser(103, 2);
        $accountId = DB::table('ra_corporate_accounts')->insertGetId([
            'shop_id'=>1,'name'=>'C19 synthetic test only','created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->batchId = DB::table('ra_corporate_batches')->insertGetId([
            'shop_id'=>1,'account_id'=>$accountId,'status'=>'draft','created_by'=>101,
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->deviceId = DB::table('ra_corporate_devices')->insertGetId([
            'batch_id'=>$this->batchId,'device_label'=>'C19 synthetic device','status'=>'awaiting_approval',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function testUser(int $id, int $shop): User
    {
        $u = new User();
        $u->id = $id; $u->ra_shop_id = $shop;
        $u->ra_status = 'active'; $u->ra_role = 'owner';
        $u->exists = true;
        return $u;
    }

    private function makeDraft(): int
    {
        $this->actingAs($this->owner)->post('/pos/corporate/batches/'.$this->batchId.'/billing-draft', [
            'reference'=>'QA-C19','description'=>'Synthetic batch for internal testing',
            'amount_ex_vat'=>'100.00','vat_rate'=>'20.00',
        ])->assertRedirect();
        $this->assertSame(1, DB::table('ra_corporate_billing_drafts')->count());
        return (int) DB::table('ra_corporate_billing_drafts')->value('id');
    }

    private function approve(): void
    {
        $this->actingAs($this->reviewer)->post('/pos/corporate/batches/'.$this->batchId.'/billing-review', [
            'decision'=>'approved','reason'=>'Independent C19 synthetic QA approval',
        ])->assertRedirect();
    }

    public function test_closeout_blocks_open_devices_and_allows_finished_batch(): void
    {
        $url='/pos/corporate/batches/'.$this->batchId.'/closeout';
        $this->actingAs($this->owner)->post($url,[
            'handover_reference'=>'C19-HANDOVER-1',
        ])->assertStatus(422);
        $this->assertSame(0, DB::table('ra_corporate_closeouts')->count());
        DB::table('ra_corporate_devices')->where('id',$this->deviceId)->update(['status'=>'returned']);
        $this->actingAs($this->owner)->post($url,[
            'handover_reference'=>'C19-HANDOVER-1',
        ])->assertRedirect();
        $this->assertSame(1, DB::table('ra_corporate_closeouts')->count());
        $this->actingAs($this->owner)->post($url,[
            'handover_reference'=>'C19-HANDOVER-2',
        ])->assertStatus(422);
    }

    public function test_billing_requires_separate_review_and_preparation_is_immutable(): void
    {
        $this->makeDraft();
        $review='/pos/corporate/batches/'.$this->batchId.'/billing-review';
        $this->actingAs($this->owner)->post($review,[
            'decision'=>'approved','reason'=>'Self review must be rejected',
        ])->assertStatus(422);
        $this->approve();
        $this->assertSame('approved',DB::table('ra_corporate_billing_drafts')->value('status'));
        $this->actingAs($this->reviewer)->post($review,[
            'decision'=>'approved','reason'=>'Duplicate review must be rejected',
        ])->assertStatus(422);
        $url='/pos/corporate/batches/'.$this->batchId.'/invoice-preparation';
        $data=['billing_name'=>'C19 synthetic company','billing_address'=>'C19 test address, London'];
        $this->actingAs($this->owner)->post($url,$data)->assertRedirect();
        $p=DB::table('ra_corporate_invoice_preparations')->first();
        $this->assertNotNull($p);
        $this->assertSame(10000,(int)$p->net_minor);
        $this->assertSame(2000,(int)$p->vat_minor);
        $this->assertSame(12000,(int)$p->gross_minor);
        $this->assertSame('prepared_not_issued',$p->status);
        $this->actingAs($this->owner)->post($url,$data)->assertStatus(422);
        $this->assertSame(1,DB::table('ra_corporate_invoice_preparations')->count());
    }

    public function test_cross_shop_requests_are_not_authorised(): void
    {
        $this->actingAs($this->outsider)->get('/pos/corporate/batches/'.$this->batchId.'/closeout')->assertNotFound();
        $this->actingAs($this->outsider)->post('/pos/corporate/batches/'.$this->batchId.'/billing-draft',[
            'description'=>'Unauthorized draft','amount_ex_vat'=>'1.00','vat_rate'=>'20',
        ])->assertNotFound();
        $this->assertSame(0,DB::table('ra_corporate_billing_drafts')->count());
    }

    public function test_finance_handover_is_unique_and_non_posting(): void
    {
        $this->makeDraft(); $this->approve();
        $this->actingAs($this->owner)->post('/pos/corporate/batches/'.$this->batchId.'/invoice-preparation', [
            'billing_name'=>'C19 synthetic company','billing_address'=>'C19 test address, London',
        ])->assertRedirect();
        $id=(int) DB::table('ra_corporate_invoice_preparations')->value('id');
        $data=['handed_to'=>'C19 QA Finance','handover_reference'=>'C19-TEST-REF','note'=>'Synthetic handover for isolated QA'];
        $url='/pos/corporate/finance-register/'.$id.'/handover';
        $this->actingAs($this->reviewer)->post($url,$data)->assertRedirect();
        $this->actingAs($this->reviewer)->post($url,$data)->assertStatus(422);
        $this->assertSame(1,DB::table('ra_corporate_finance_handovers')->count());
        $this->assertSame('prepared_not_issued',DB::table('ra_corporate_invoice_preparations')->value('status'));
    }
}
