<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaShopLayouts;
use App\Services\RaStarterMenus;
use App\Support\RaShopFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Moving over from another POS: the owner's written okay first, every permission by click, one-tap undo. Synthetic data only. */
class RaShopMoveTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        config(['ra_identity.mfa_enforce' => false, 'ra_starter_menus.enabled' => true, 'ra_switch_import.enabled' => true, 'ra_shop_move.enabled' => true, 'ra_browser_assist.enabled' => true]);
        [$this->shop, $this->owner] = $this->make('a');
    }

    private function make(string $s): array
    {
        $shop = DB::table('ra_shops')->insertGetId(['name' => "Sample $s", 'slug' => "sample-$s", 'contact_email' => "$s@example.test", 'status' => 'approved', 'menu_style' => 'full', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branches')->insert(['ra_shop_id' => $shop, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        return [$shop, $this->user('owner', $s, $shop)];
    }

    private function user(string $role, string $s, ?int $shop): User
    {
        return User::query()->forceCreate(['name' => "Pat $role", 'email' => "$role-$s@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
    }

    private function start(array $with = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->post('/pos/move', $with + ['source_system' => 'eposnow', 'covers' => ['customers', 'products', 'layout'], 'agreed' => 1, 'agreed_name' => 'Pat Owner']);
    }

    public function test_it_is_off_by_default_and_for_owners_only(): void
    {
        $this->assertFalse((require base_path('config/ra_shop_move.php'))['enabled']);
        config(['ra_shop_move.enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/move')->assertNotFound();
        $this->start()->assertNotFound();
        config(['ra_shop_move.enabled' => true]);
        $this->actingAs($this->user('manager', 'a', $this->shop))->get('/pos/move')->assertForbidden();
        $this->actingAs($this->owner)->get('/admin/moves')->assertForbidden();
    }

    public function test_nothing_opens_before_the_owners_written_okay(): void
    {
        $this->actingAs($this->owner)->get('/pos/move')->assertOk()->assertSee('Your okay')->assertDontSee('Add file');
        $this->start(['agreed' => null])->assertSessionHasErrors('agreed');
        $this->start(['agreed_name' => ''])->assertSessionHasErrors('agreed_name');
        $this->start(['covers' => []])->assertSessionHasErrors('covers');
        $this->actingAs($this->owner)->post('/pos/move/share')->assertNotFound();
        $this->start()->assertRedirect('/pos/move');
        $m = DB::table('ra_shop_moves')->first();
        $this->assertStringContainsString('Epos Now', $m->agreed_text);
        $this->assertSame('Pat Owner', $m->agreed_name);
        $this->start()->assertStatus(409);
        // Only what was ticked is offered, and the import page opens ready for it.
        $this->get('/pos/move')->assertSee('kind=customers', false)->assertDontSee('kind=tickets', false);
        $this->get('/pos/switch-import?system=eposnow&kind=products')->assertOk()->assertSee('value="eposnow" selected', false)->assertSee('value="products" selected', false);
    }

    public function test_the_shared_browser_goes_to_support_and_closes_with_the_move(): void
    {
        $this->start();
        DB::table('ra_browser_assist_settings')->insert(['shops_enabled' => true, 'ai_enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->post('/pos/move/share')->assertRedirect();
        $code = session('ra_move_code');
        $this->get('/pos/move')->assertSee(substr($code, 0, 4));
        $s = DB::table('ra_browser_assist_sessions')->first();
        $this->assertNull($s->ra_shop_id);
        $this->assertSame('staff', $s->controller, 'no AI in an old system whose terms have not been confirmed');
        $this->get('/pos/browser-assist/'.$s->id)->assertNotFound();
        $token = $this->postJson('/api/v1/browser-assist/pair', ['code' => $code])->assertOk()->assertJsonPath('session.can_view', false)->assertJsonPath('session.helper', 'Support')->json('token');
        $admin = $this->user('super_admin', 'x', null);
        $this->actingAs($admin)->get('/admin/browser-assist/'.$s->id)->assertOk()->assertSee('Moving Sample a from Epos Now');
        $this->actingAs($admin)->get('/admin/moves')->assertOk()->assertSee('Sample a');
        $file = UploadedFile::fake()->createWithContent('c.csv', "Customer ID,Name,Email\n1,Ann Example,ann@example.test\n");
        $this->actingAs($this->owner)->post('/pos/switch-import', ['kind' => 'customers', 'source_system' => 'eposnow', 'file' => $file])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_switch_imports')->count());
        $this->post('/pos/move/finish', ['missing' => 'Table plan'])->assertRedirect('/pos/move');
        $this->assertSame(0, DB::table('ra_switch_imports')->count(), 'a file that was never imported is deleted');
        $this->assertSame('ended', DB::table('ra_browser_assist_sessions')->value('status'));
        $this->postJson('/api/v1/browser-assist/consent', ['view' => true, 'control' => true], ['Authorization' => 'Bearer '.$token])->assertStatus(410);
        $this->actingAs($admin)->get('/admin/moves')->assertSee('Table plan')->assertSee('Finished');
    }

    public function test_imported_records_are_counted_and_stay_when_the_owner_stops(): void
    {
        $this->start();
        $file = UploadedFile::fake()->createWithContent('c.csv', "Customer ID,Name,Email\n1,Ann Example,ann@example.test\n2,Bob Sample,bob@example.test\n");
        $this->post('/pos/switch-import', ['kind' => 'customers', 'source_system' => 'eposnow', 'file' => $file]);
        $id = DB::table('ra_switch_imports')->value('id');
        preg_match('/name="version" value="([a-f0-9]{64})"/', $this->get("/pos/switch-import/$id")->getContent(), $v);
        $this->post("/pos/switch-import/$id/confirm", ['confirmed' => 1, 'version' => $v[1]])->assertSessionHasNoErrors();
        $this->get('/pos/move')->assertSee('2 brought over');
        $this->post('/pos/move/finish', ['stop' => 1]);
        $this->assertSame('stopped', DB::table('ra_shop_moves')->value('status'));
        $this->assertSame(2, DB::table('ra_customers')->where('ra_shop_id', $this->shop)->count());
    }

    public function test_the_suggested_layout_can_be_undone_exactly(): void
    {
        [$other, $them] = $this->make('b');
        DB::table('ra_feature_preferences')->insert(['ra_shop_id' => $this->shop, 'feature' => 'retail-returns', 'enabled' => false]);
        $states = fn () => array_map(fn ($s) => $s['preferred'], RaShopFeatures::states($this->shop));
        $before = $states();
        $this->start();
        $this->get('/pos/move')->assertOk()->assertSee('Till Express');
        $this->post('/pos/move/layout', ['features' => ['retail-returns']])->assertSessionHasNoErrors();
        $this->assertSame('till', RaShopLayouts::key($this->shop));
        $this->assertTrue($states()['retail-returns']);
        $this->post('/pos/move/layout', [])->assertStatus(409);
        $this->get('/pos/move')->assertSee('Undo');
        $this->actingAs($them)->post('/pos/move/layout', ['undo' => 1])->assertNotFound();
        $this->actingAs($this->owner)->post('/pos/move/layout', ['undo' => 1])->assertSessionHasNoErrors();
        $this->assertSame('standard', RaShopLayouts::key($this->shop));
        $this->assertSame('full', RaStarterMenus::style($this->shop));
        $this->assertSame($before, $states());
        $this->assertSame('standard', RaShopLayouts::key($other));
    }

    public function test_every_system_has_a_real_layout_and_no_unconfirmed_connection_or_ai(): void
    {
        foreach (config('ra_shop_move.layouts') as $system => $layout) {
            $this->assertArrayHasKey($system, \App\Services\Switching\RaSwitchImport::SYSTEMS);
            $this->assertArrayHasKey($layout, config('ra_layouts.list'));
        }
        $this->assertSame([], config('ra_shop_move.connections'));
        $this->assertSame([], config('ra_shop_move.ai_allowed'));
    }

    public function test_owners_can_find_it_and_nobody_else_is_offered_it(): void
    {
        $has = fn ($u) => in_array('Move from another POS', array_column(\App\Services\RaSearchIndex::for($u), 'label'), true);
        $this->assertTrue($has($this->owner));
        $this->assertFalse($has($this->user('manager', 'a', $this->shop)));
        $this->actingAs($this->owner)->get('/pos/move')->assertOk()->assertSee('Move from another POS');
        DB::table('ra_shops')->where('id', $this->shop)->update(['menu_style' => 'starter_retail']);
        $this->followingRedirects()->actingAs($this->owner->fresh())->get(route('ra.starter.section', ['section' => 'settings']))->assertOk()->assertSee('Move from another POS');
        config(['ra_shop_move.enabled' => false]);
        $this->assertFalse($has($this->owner));
    }
}
