<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaGbpPosts;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RaSeoMediaReportTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $branch;
    private User $owner;
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Media Phones', 'slug' => 'media-phones', 'contact_email' => 'm@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'address' => '1 High St', 'postcode' => 'BB11 1AA',
            'landline' => '01282 000000', 'city' => 'Burnley', 'is_active' => 1] + $now);
        $mk = fn ($role, $email) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => $email, 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->owner = $mk('owner', 'owner@media.test');
        $this->manager = $mk('manager', 'manager@media.test');
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $this->manager->id] + $now);
    }

    private function upload(array $extra = [], ?UploadedFile $file = null)
    {
        return $this->post('/pos/seo/media', $extra + ['branch_id' => $this->branch, 'file' => $file ?? UploadedFile::fake()->image('after.jpg', 600, 400)->size(120),
            'caption' => 'iPhone 13 screen replaced', 'consent' => 1]);
    }

    public function test_upload_needs_consent_and_owner_checks_before_use(): void
    {
        $this->actingAs($this->manager);
        $this->upload(['consent' => null])->assertSessionHasErrors('consent');
        $this->upload([], UploadedFile::fake()->image('tiny.jpg', 100, 100)->size(20))->assertSessionHasErrors('file');
        $this->upload([], UploadedFile::fake()->create('notes.pdf', 50, 'application/pdf'))->assertSessionHasErrors('file');
        $this->upload()->assertSessionHas('message');
        $m = DB::table('ra_seo_media')->first();
        $this->assertSame(['photo', 'pending', 'v1', (int) $this->manager->id], [$m->kind, $m->status, $m->consent_version, (int) $m->consent_recorded_by]);
        $this->assertStringContainsString('Media Phones may use this photo', $m->consent_text);
        Storage::disk('local')->assertExists($m->path);
        $this->post("/pos/seo/media/{$m->id}/decide", ['decision' => 'approve', 'checked' => 1])->assertForbidden();
        $this->actingAs($this->owner)->post("/pos/seo/media/{$m->id}/decide", ['decision' => 'approve'])->assertSessionHasErrors('checked');
        $this->post("/pos/seo/media/{$m->id}/decide", ['decision' => 'approve', 'checked' => 1])->assertRedirect();
        $this->assertSame('approved', DB::table('ra_seo_media')->value('status'));
        $this->get("/pos/seo/media/{$m->id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/pos/seo/media')->assertSee('iPhone 13 screen replaced')->assertSee('Customer withdrew consent');
        // Another shop cannot see or touch it.
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Rival', 'slug' => 'rival', 'contact_email' => 'r@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_branches')->insert(['ra_shop_id' => $other, 'name' => 'R', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $rival = User::query()->forceCreate(['name' => 'R', 'email' => 'r@media.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($rival)->get("/pos/seo/media/{$m->id}")->assertNotFound();
        $this->actingAs($rival)->post("/pos/seo/media/{$m->id}/withdraw")->assertNotFound();
    }

    public function test_reject_and_withdraw_delete_the_file(): void
    {
        $this->actingAs($this->owner);
        $this->upload();
        $this->upload([], UploadedFile::fake()->create('clip.mp4', 900, 'video/mp4'));
        [$photo, $video] = DB::table('ra_seo_media')->orderBy('id')->get()->all();
        $this->assertSame('video', $video->kind);
        $this->post("/pos/seo/media/{$video->id}/decide", ['decision' => 'reject'])->assertRedirect();
        Storage::disk('local')->assertMissing($video->path);
        $this->post("/pos/seo/media/{$photo->id}/decide", ['decision' => 'approve', 'checked' => 1]);
        $this->post('/pos/seo/posts/post', ['branch_id' => $this->branch, 'type' => 'update', 'body' => 'Rejected clip', 'media_id' => $video->id])->assertSessionHasErrors('media_id');
        $this->post('/pos/seo/posts/post', ['branch_id' => $this->branch, 'type' => 'update', 'body' => 'Before and after', 'media_id' => $photo->id])->assertSessionHas('message', 'Post approved.');
        $this->post("/pos/seo/media/{$photo->id}/withdraw")->assertSessionHas('message', 'Withdrawn and deleted. It was attached to 1 approved post(s): remove it from Google by hand too.');
        Storage::disk('local')->assertMissing($photo->path);
        $row = DB::table('ra_seo_media')->find($photo->id);
        $this->assertSame(['withdrawn', null], [$row->status, $row->path]);
        $this->get("/pos/seo/media/{$photo->id}")->assertNotFound();
        $this->post("/pos/seo/media/{$photo->id}/withdraw")->assertStatus(409);
    }

    public function test_a_failed_save_leaves_no_file_behind(): void
    {
        $this->actingAs($this->owner);
        \Illuminate\Support\Facades\Schema::table('ra_seo_media', fn ($t) => $t->dropColumn('consent_text'));
        $this->withoutExceptionHandling();
        try {
            $this->upload();
            $this->fail('The insert should have failed.');
        } catch (\Illuminate\Database\QueryException) {
        }
        $this->assertSame([], Storage::disk('local')->allFiles('seo-media'));
    }

    public function test_review_link_from_place_id(): void
    {
        $this->actingAs($this->owner)->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'place_id' => 'bad id!'])->assertSessionHasErrors('place_id');
        $this->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'place_id' => 'ChIJ_TestPlace123'])->assertRedirect();
        $this->get('/pos/seo/google?branch='.$this->branch)->assertSee('https://search.google.com/local/writereview?placeid=ChIJ_TestPlace123', false)
            ->assertSee('offer discounts or gifts for reviews', false);
    }

    public function test_monthly_report_saves_the_current_month_only(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-13 12:00', 'Europe/London'));
        $this->actingAs($this->owner)->post('/pos/seo/google/profile', ['branch_id' => $this->branch, 'primary_category' => 'Mobile phone repair shop']);
        $this->post('/pos/seo/posts/post', ['branch_id' => $this->branch, 'type' => 'update', 'body' => 'Open late on Thursdays']);
        DB::table('ra_seo_listings')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'kind' => 'directory', 'name' => 'Yell', 'status' => 'live',
            'listed_name' => 'Media Phones', 'listed_address' => '9 Other Road', 'listed_postcode' => 'BB11 1AA', 'listed_phone' => '01282 000000', 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/pos/seo/report')->assertOk()->assertSee('December 2026')->assertSee('1 with details to fix')->assertSee('once the shop')->assertSee('Next steps');
        $snap = DB::table('ra_gbp_monthly')->first();
        $m = json_decode($snap->metrics, true);
        $this->assertSame(['2026-12', 1, 1, 1, 1], [$snap->month, $m['profile_changes'], $m['posts'], $m['listings_live'], $m['listings_mismatched']]);
        $this->get('/pos/seo/report?month=2026-11')->assertOk()->assertSee('No report was saved for this month');
        $this->assertSame(1, DB::table('ra_gbp_monthly')->count());
        $this->get('/pos/seo/report?month=2027-01')->assertNotFound();
        $this->get('/pos/seo/report?month=2026-13')->assertNotFound();
        $cashier = User::query()->forceCreate(['name' => 'C', 'email' => 'c@media.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'cashier', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($cashier)->get('/pos/seo/report')->assertForbidden();
        $this->actingAs($cashier)->get('/pos/seo/media')->assertForbidden();
    }

    public function test_calendar_offers_never_start_in_the_past(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-13 09:00', 'Europe/London'));
        $s = collect(RaGbpPosts::suggestions($this->shop, DB::table('ra_branches')->find($this->branch)))->firstWhere('key', 'christmas-2026');
        $this->assertSame(['2026-12-13', '2026-12-24'], [$s['starts_on'], $s['ends_on']]);
    }
}
