<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaHelpGuides;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Help guides (switch off by default). Synthetic shop and staff only. */
class RaHelpGuidesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => 'Guide Phones', 'slug' => 'guide-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $make = fn ($role, $shopId) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "help-$role@fix.test", 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shopId]);
        $this->admin = $make('super_admin', null);
        $this->cashier = $make('cashier', $shop);
    }

    public function test_switched_off_by_default(): void
    {
        $this->actingAs($this->admin)->get('/admin/help-guides')->assertNotFound();
        $this->actingAs($this->cashier)->get('/pos/help')->assertNotFound();
    }

    public function test_email_reports_is_the_first_article_and_marked_untested(): void
    {
        config(['ra_help_guides.enabled' => true]);
        $this->actingAs($this->admin)->get('/admin/help-guides')->assertOk()->assertSee('Email reports')->assertSee('delivery not tested')
            ->assertSee('Features with no guide yet');
        $a = DB::table('ra_help_articles')->where('slug', 'email-reports')->first();
        $this->assertSame('draft', $a->status);
        $this->assertFalse((bool) $a->delivery_verified);
        // Opening the list again adds nothing more.
        $this->actingAs($this->admin)->get('/admin/help-guides')->assertOk();
        $this->assertSame(1, DB::table('ra_help_articles')->count());
    }

    public function test_only_super_admin_edits_and_shops_see_only_the_approved_customer_guide(): void
    {
        config(['ra_help_guides.enabled' => true]);
        $this->actingAs($this->cashier)->get('/admin/help-guides')->assertForbidden();
        $this->actingAs($this->cashier)->post('/admin/help-guides', ['title' => 'x', 'customer_body' => 'x'])->assertForbidden();

        $this->actingAs($this->admin)->post('/admin/help-guides', ['title' => 'Gift cards', 'feature_key' => 'gift-cards',
            'customer_body' => 'Sell a gift card from the till.', 'backend_notes' => 'Table ra_gift_cards SECRETNOTE'])->assertRedirect();
        $a = DB::table('ra_help_articles')->where('slug', 'gift-cards')->first();

        // A draft isn't shown to shops.
        $this->actingAs($this->cashier)->get('/pos/help')->assertOk()->assertDontSee('Gift cards');
        $this->actingAs($this->cashier)->get('/pos/help/gift-cards')->assertNotFound();

        $this->actingAs($this->admin)->post("/admin/help-guides/{$a->id}/approve", ['release_tag' => '2026.12'])->assertRedirect();
        $this->actingAs($this->cashier)->get('/pos/help?q=till')->assertOk()->assertSee('Gift cards');
        $this->actingAs($this->cashier)->get('/pos/help/gift-cards')->assertOk()->assertSee('Sell a gift card from the till.')->assertDontSee('SECRETNOTE');
        // Handover notes aren't searchable by shops either.
        $this->actingAs($this->cashier)->get('/pos/help?q=SECRETNOTE')->assertOk()->assertDontSee('Gift cards');
        $this->actingAs($this->admin)->get('/admin/help-guides?q=SECRETNOTE')->assertOk()->assertSee('Gift cards');

        // An edit makes a new version; shops keep the approved one until it's approved again.
        $this->actingAs($this->admin)->post("/admin/help-guides/{$a->id}", ['title' => 'Gift cards', 'feature_key' => 'gift-cards',
            'customer_body' => 'New wording.', 'change_note' => 'Reworded'])->assertRedirect();
        $this->actingAs($this->cashier)->get('/pos/help/gift-cards')->assertOk()->assertSee('Sell a gift card from the till.')->assertDontSee('New wording.');
        $this->assertSame(2, (int) DB::table('ra_help_articles')->where('id', $a->id)->value('current_version'));

        // Restoring version 1 adds version 3 and keeps the history.
        $this->actingAs($this->admin)->post("/admin/help-guides/{$a->id}/restore/1")->assertRedirect();
        $this->assertSame(3, DB::table('ra_help_article_versions')->where('ra_help_article_id', $a->id)->count());
        $this->actingAs($this->admin)->get("/admin/help-guides/{$a->id}")->assertOk()->assertSee('Restored version 1');
    }

    public function test_release_export_has_approved_customer_guides_only(): void
    {
        config(['ra_help_guides.enabled' => true]);
        $id = RaHelpGuides::save(null, ['title' => 'Loyalty points', 'customer_body' => 'Give points on each sale.', 'backend_notes' => 'INTERNAL'], $this->admin->id);
        RaHelpGuides::save(null, ['title' => 'Draft guide', 'customer_body' => 'Not ready.'], $this->admin->id);
        RaHelpGuides::approve($id, $this->admin->id, '2026.12');
        $path = sys_get_temp_dir().'/ra-help-'.uniqid().'.md';
        $this->artisan('ra:help-guides-export', ['path' => $path, '--release' => '2026.12'])->assertSuccessful();
        $md = file_get_contents($path);
        @unlink($path);
        $this->assertStringContainsString('Give points on each sale.', $md);
        $this->assertStringNotContainsString('INTERNAL', $md);
        $this->assertStringNotContainsString('Not ready.', $md);
    }
}
