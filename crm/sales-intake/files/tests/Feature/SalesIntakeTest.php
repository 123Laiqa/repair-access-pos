<?php

namespace Tests\Feature;

use App\Models\PosInstallation;
use Illuminate\Support\Str;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SalesIntakeTest extends TestCase
{
    use RefreshDatabase;

    private int $owner;
    private string $key = 'synthetic-installation';

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = DB::table('users')->insertGetId(['name'=>'Synthetic Staff','email'=>'staff@example.test','password'=>'not-a-login','status'=>'active']);
        config(['crm_sales_intake.enabled'=>true,'crm_sales_intake.installation'=>$this->key,'crm_sales_intake.owner_id'=>$this->owner]);
        PosInstallation::create(['key'=>$this->key,'shared_secret'=>'synthetic-secret','active'=>true]);
    }

    private function sendEvent(string $source, string $kind, array $data, bool $bad=false)
    {
        $body=json_encode(['source_id'=>$source,'kind'=>$kind,'data'=>$data]);
        $ts=(string)time();
        return $this->call('POST','/api/v1/sales-intake',[],[],[],[
            'CONTENT_TYPE'=>'application/json','HTTP_ACCEPT'=>'application/json','HTTP_X_RA_INSTALLATION'=>$this->key,
            'HTTP_X_RA_TIMESTAMP'=>$ts,'HTTP_X_RA_SIGNATURE'=>hash_hmac('sha256',"$ts\nPOST\n/api/v1/sales-intake\n".hash('sha256',$body),$bad?'bad':'synthetic-secret'),
        ],$body);
    }

    public function test_enquiry_then_verified_provisioned_signup_and_retries(): void
    {
        $a='70ec092a-644f-4a43-ac10-b6686098f7e1'; $b='70ec092a-644f-4a43-ac10-b6686098f7e2';
        $common=['business'=>'Synthetic Shop','contact'=>'Sample Owner','email'=>'owner@example.test'];
        $this->sendEvent($a,'demo',$common+['message'=>'Show me a demo'],true)->assertUnauthorized();
        $this->sendEvent($a,'demo',$common+['message'=>'Show me a demo'])->assertOk()->assertJson(['result'=>'recorded']);
        $this->sendEvent($a,'demo',$common+['message'=>'Show me a demo'])->assertOk()->assertJson(['result'=>'recorded']);
        $this->sendEvent($a,'demo',$common+['message'=>'changed'])->assertStatus(409);
        $this->assertSame('prospect',DB::table('clients')->sole()->status);
        $this->assertSame(0,DB::table('work_tasks')->count());
        $trial=$common+['shop_id'=>111,'business_mode'=>'retail'];
        $this->sendEvent($b,'trial_provisioned',$trial)->assertOk()->assertJson(['result'=>'recorded']);
        $this->sendEvent($b,'trial_provisioned',$trial)->assertOk()->assertJson(['result'=>'recorded']);
        $this->assertSame('onboarding',DB::table('clients')->sole()->status);
        $this->assertFalse((bool)DB::table('contacts')->sole()->marketing_consent);
        $this->assertFalse((bool)DB::table('pos_mappings')->sole()->portal_enabled);
        $this->assertSame(2,DB::table('activities')->count());
        $this->assertSame(1,DB::table('work_tasks')->count());
        $this->assertSame(2,DB::table('sales_intake_events')->count());
    }

    public function test_ambiguous_match_is_held_and_unauthorized_review_denied(): void
    {
        $a='70ec092a-644f-4a43-ac10-b6686098f7e3'; $b='70ec092a-644f-4a43-ac10-b6686098f7e4';
        $common=['business'=>'Synthetic Shop','contact'=>'Sample Owner','email'=>'owner@example.test'];
        $this->sendEvent($a,'enquiry',$common+['message'=>'Question'])->assertOk();
        $this->sendEvent($b,'trial_provisioned',['business'=>'Another shop','contact'=>'Sample Owner','email'=>'owner@example.test','shop_id'=>112,'business_mode'=>'trade'])->assertOk()->assertJson(['result'=>'review']);
        $this->assertSame(1,DB::table('clients')->count());
        $this->assertSame(0,DB::table('pos_mappings')->count());
        $this->assertSame(0,DB::table('work_tasks')->count());
        $this->assertStringNotContainsString('owner@example.test',DB::table('sales_intake_events')->where('result','review')->value('review_payload'));
        $this->getJson('/office/sales-intake-review')->assertUnauthorized();
    }

    public function test_duplicate_exact_matches_hold_once_without_changing_consent(): void
    {
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Mail::fake();
        $data = ['business'=>'Fixture Store','email'=>'owner@example.test','contact'=>'Synthetic'];
        foreach ([false,true] as $consent) {
            $id = DB::table('clients')->insertGetId(['uuid'=>(string) Str::uuid(), 'legal_name'=>'FIXTURE STORE','status'=>'prospect']);
            DB::table('contacts')->insert(['client_id'=>$id,'name'=>'Synthetic','email'=>$data['email'],
                'marketing_consent'=>$consent,'suppressed'=>!$consent]);
        }
        $before = DB::table('contacts')->orderBy('id')->get()->toArray();
        $source = '70ec092a-644f-4a43-ac10-b6686098f7e5';
        $this->sendEvent($source,'repair_quote',$data+['message'=>'Quote'])->assertStatus(422);
        $this->sendEvent($source,'demo',$data+['message'=>'Demo','marketing_consent'=>true])->assertStatus(422);
        $this->assertDatabaseCount('sales_intake_events',0);
        $trial = $data+['shop_id'=>77,'business_mode'=>'retail'];
        for ($i=0; $i<2; $i++) {
            $this->sendEvent($source,'trial_provisioned',$trial)->assertOk()->assertJson(['result'=>'review']);
        }
        $this->assertDatabaseCount('sales_intake_events',1);
        $this->assertNull(DB::table('sales_intake_events')->sole()->client_id);
        $this->assertSame(2,DB::table('clients')->where('status','prospect')->count());
        $this->assertEquals($before,DB::table('contacts')->orderBy('id')->get()->toArray());
        foreach (['activities','work_tasks','pos_mappings','sales_intake_onboarding'] as $table) {
            $this->assertDatabaseCount($table,0);
        }
        \Illuminate\Support\Facades\Http::assertNothingSent();
        \Illuminate\Support\Facades\Mail::assertNothingOutgoing();
    }

    public function test_new_enquiry_and_independent_trial_get_distinct_stable_client_uuids(): void
    {
        $enquiry = ['business'=>'Fixture One','contact'=>'Owner One','email'=>'one@example.test','message'=>'Demo'];
        $trial = ['business'=>'Fixture Two','contact'=>'Owner Two','email'=>'two@example.test','shop_id'=>24,'business_mode'=>'retail'];
        $ids = [];
        foreach (['enquiry'=>$enquiry, 'trial_provisioned'=>$trial] as $kind=>$data) {
            $source = (string) Str::uuid();
            $this->sendEvent($source, $kind, $data)->assertOk()->assertJson(['result'=>'recorded']);
            $client = DB::table('clients')->where('legal_name', $data['business'])->sole();
            $this->assertTrue(Str::isUuid($client->uuid));
            $this->assertNotSame($source, $client->uuid);
            $ids[] = $client->uuid;
            $this->sendEvent($source, $kind, $data)->assertOk()->assertJson(['result'=>'recorded']);
            $this->assertDatabaseHas('clients', ['id'=>$client->id, 'uuid'=>$client->uuid]);
        }
        $this->assertNotSame($ids[0], $ids[1]);
        $this->assertDatabaseCount('clients', 2);
        $this->assertDatabaseCount('contacts', 2);
        $this->assertDatabaseCount('activities', 2);
        $this->assertDatabaseCount('sales_intake_events', 2);
        $this->assertDatabaseCount('work_tasks', 1);
        $this->assertDatabaseCount('pos_mappings', 1);
    }

    public function test_existing_match_retains_its_client_uuid_and_replay_creates_no_second_task(): void
    {
        $uuid = (string) Str::uuid();
        $id = DB::table('clients')->insertGetId(['uuid'=>$uuid,'legal_name'=>'Fixture Match','status'=>'prospect']);
        DB::table('contacts')->insert(['client_id'=>$id,'name'=>'Owner','email'=>'match@example.test']);
        $source = (string) Str::uuid();
        $trial = ['business'=>'Fixture Match','contact'=>'Owner','email'=>'match@example.test','shop_id'=>24,'business_mode'=>'retail'];
        for ($i=0; $i<2; $i++) {
            $this->sendEvent($source, 'trial_provisioned', $trial)->assertOk()->assertJson(['result'=>'recorded']);
            $this->assertSame($uuid, DB::table('clients')->sole()->uuid);
            $this->assertSame($id, DB::table('pos_mappings')->sole()->client_id);
        }
        $this->assertDatabaseCount('work_tasks', 1);
        $this->assertDatabaseCount('activities', 1);
    }

    public function test_uuid_collision_rolls_back_and_same_source_can_retry_safely(): void
    {
        $taken = Str::uuid();
        $id = DB::table('clients')->insertGetId(['uuid'=>(string) $taken,'legal_name'=>'Unrelated Fixture','status'=>'active']);
        $source = (string) Str::uuid();
        $data = ['business'=>'New Fixture','contact'=>'Owner','email'=>'new@example.test','shop_id'=>24,'business_mode'=>'retail'];
        Str::createUuidsUsing(fn () => $taken);
        try {
            $this->sendEvent($source, 'trial_provisioned', $data)->assertStatus(503);
        } finally {
            Str::createUuidsNormally();
        }
        $this->assertDatabaseCount('clients', 1);
        foreach (['contacts','activities','sales_intake_events','pos_mappings','work_tasks','sales_intake_onboarding'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->sendEvent($source, 'trial_provisioned', $data)->assertOk()->assertJson(['result'=>'recorded']);
        $this->assertDatabaseHas('clients', ['id'=>$id,'uuid'=>(string) $taken,'legal_name'=>'Unrelated Fixture','status'=>'active']);
        $this->assertNotSame($id, DB::table('pos_mappings')->sole()->client_id);
        $this->assertDatabaseCount('clients', 2);
        $this->assertDatabaseCount('sales_intake_events', 1);
    }
}
