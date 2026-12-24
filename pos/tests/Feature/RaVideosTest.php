<?php

namespace Tests\Feature;

use App\Models\{RaShop, User};
use App\Services\Videos\RaVideos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Storage};
use Tests\TestCase;

/** The video maker's records, filming link and files. Sample shops only; no outside service is ever called. */
class RaVideosTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
        [$this->owner, $this->other] = [$this->person('one'), $this->person('two')];
        config(['ra_videos.shops' => $this->owner->ra_shop_id.', '.$this->other->ra_shop_id]);
    }

    private function person(string $n, string $role = 'owner', ?int $shop = null): User
    {
        $shop ??= RaShop::create(['name' => "Video Shop $n", 'slug' => "video-$n", 'contact_email' => "$n@example.test", 'status' => 'approved'])->id;
        return User::create(['name' => "Person $n", 'email' => "video-$n@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function mp4(int $size = 3000): string
    {
        return str_pad(pack('N', 24).'ftypisom'.pack('N', 512).'isomiso2'.pack('N', 8).'mdat', $size, 'x');
    }

    private function piece(string $url, string $bytes, int $at = 0, bool $last = true)
    {
        return $this->post($url, ['piece' => UploadedFile::fake()->createWithContent('piece', $bytes), 'at' => $at, 'last' => $last ? 1 : 0], ['Accept' => 'application/json']);
    }

    private function begin(?User $u = null): array
    {
        $j = $this->actingAs($u ?? $this->owner)->postJson('/pos/videos', ['template' => 'happy-customer'])->assertOk()->json();
        return [$j['id'], parse_url($j['film'], PHP_URL_PATH)];
    }

    private function signOut(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    public function test_only_owners_and_managers_of_named_shops_can_open_it(): void
    {
        $this->get('/pos/videos')->assertRedirect();
        $this->actingAs($this->owner)->get('/pos/videos')->assertOk()->assertSee('Choose a video')->assertSee('Happy customer')->assertSee('Video Shop one');
        $this->actingAs($this->person('boss', 'manager', $this->owner->ra_shop_id))->get('/pos/videos')->assertOk();
        $this->actingAs($this->person('till', 'cashier', $this->owner->ra_shop_id))->get('/pos/videos')->assertForbidden();
        $this->actingAs($this->owner)->postJson('/pos/videos', ['template' => 'drone-view'])->assertStatus(422); // coming soon
        config(['ra_videos.shops' => '0']);
        $this->actingAs($this->owner)->get('/pos/videos')->assertNotFound();
        config(['ra_videos.shops' => 'all']);
        $this->actingAs($this->owner)->get('/pos/videos')->assertOk();
    }

    public function test_a_phone_films_without_signing_in_and_the_link_can_only_send_one_clip(): void
    {
        [$id, $film] = $this->begin();
        $this->assertStringStartsWith('/pos/film/', $film);
        $this->assertStringNotContainsString(basename($film), json_encode(DB::table('ra_videos')->get()));
        $this->signOut();
        $this->get($film)->assertOk()->assertSee('What did we fix?')->assertSee('Customer OK with filming?')->assertDontSee('Video Shop one')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertGuest();
        $clip = $this->mp4(3000);
        $this->piece($film, substr($clip, 0, 1000), 0, false)->assertOk()->assertJson(['have' => 1000]);
        $this->piece($film, substr($clip, 0, 1000), 0, false)->assertOk()->assertJson(['have' => 1000]); // starting again is fine
        $this->piece($film, substr($clip, 2000), 2000)->assertOk()->assertJson(['have' => 1000]);          // a gap: carry on from 1000
        $this->piece($film, substr($clip, 1000), 1000)->assertOk()->assertJson(['have' => 3000]);
        $this->piece($film, substr($clip, 1000), 1000)->assertOk()->assertJson(['have' => 3000]);          // answer lost, sent again
        $this->get($film)->assertStatus(410)->assertSee('This clip has been sent');
        $this->get("/pos/videos/$id/clip")->assertRedirect(); // sending is all the link can do
        $this->actingAs($this->owner)->getJson("/pos/videos/$id")->assertOk()->assertJson(['clip' => true, 'opened' => true]);
        $this->assertSame($clip, $this->actingAs($this->owner)->get("/pos/videos/$id/clip")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff')->streamedContent());
    }

    public function test_the_link_runs_out_and_a_new_one_stops_the_old_one(): void
    {
        [$id, $film] = $this->begin();
        $new = parse_url($this->actingAs($this->owner)->postJson("/pos/videos/$id/link")->assertOk()->json('film'), PHP_URL_PATH);
        $this->piece($film, $this->mp4())->assertStatus(410);
        $this->get($new)->assertOk();
        $this->travel(16)->minutes();
        $this->get($new)->assertStatus(410)->assertSee('This link has run out');
        $this->piece($new, $this->mp4())->assertStatus(410);
        $this->actingAs($this->owner)->getJson("/pos/videos/$id")->assertJson(['clip' => false, 'expired' => true]);
        $fresh = parse_url($this->actingAs($this->owner)->postJson("/pos/videos/$id/link")->json('film'), PHP_URL_PATH);
        config(['ra_videos.shops' => (string) $this->other->ra_shop_id]); // the shop is switched off meanwhile
        $this->get($fresh)->assertStatus(410);
    }

    public function test_only_real_videos_of_a_sensible_size_are_kept(): void
    {
        [$id, $film] = $this->begin();
        $this->piece($film, str_pad('<?php echo 1;', 2000, ' '))->assertStatus(422);
        config(['ra_videos.clip_max_mb' => 0]);
        $this->piece($film, $this->mp4())->assertStatus(422);
        $this->assertNull(DB::table('ra_videos')->where('id', $id)->value('clip_mime'));
        $this->assertSame([], array_filter(Storage::disk('local')->allFiles('ra-videos'), fn ($f) => !str_ends_with($f, '.part')));
    }

    public function test_the_finished_video_is_private_to_the_shop_and_the_raw_clip_goes(): void
    {
        [$id, $film] = $this->begin();
        $this->piece($film, $this->mp4())->assertOk();
        $this->actingAs($this->owner);
        $this->piece("/pos/videos/$id/final", $this->mp4(4000))->assertOk();
        $this->assertSame(["ra-videos/{$this->owner->ra_shop_id}/$id-final"], Storage::disk('local')->allFiles('ra-videos'));
        $this->get($film)->assertStatus(410);
        $this->actingAs($this->owner)->get('/pos/videos')->assertSee('"mine":[{"id":'.$id, false);
        $this->assertStringContainsString("happy-customer-$id.mp4", $this->actingAs($this->owner)->get("/pos/videos/$id/final?download=1")->assertOk()->headers->get('Content-Disposition'));
        foreach (["/pos/videos/$id", "/pos/videos/$id/final"] as $url) $this->actingAs($this->other)->getJson($url)->assertNotFound();
        $this->actingAs($this->other)->deleteJson("/pos/videos/$id")->assertNotFound();
        $this->actingAs($this->other)->postJson("/pos/videos/$id/stars", ['stars' => 1])->assertNotFound();
        $this->actingAs($this->other)->postJson("/pos/videos/$id/link")->assertNotFound();
        $this->actingAs($this->owner)->deleteJson("/pos/videos/$id")->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles('ra-videos'));
    }

    public function test_stars_are_real_and_shown_only_once_there_are_a_few(): void
    {
        foreach ([5, 4, 5] as $i => $n) {
            $this->assertNull(RaVideos::templates()->firstWhere('key', 'happy-customer')['stars']);
            $id = DB::table('ra_videos')->insertGetId(['ra_shop_id' => $this->owner->ra_shop_id, 'user_id' => $this->owner->id, 'template' => 'happy-customer', 'final_mime' => 'video/mp4', 'created_at' => now(), 'updated_at' => now()]);
            $this->actingAs($this->owner)->postJson("/pos/videos/$id/stars", ['stars' => $n])->assertOk();
        }
        $this->assertSame(4.7, RaVideos::templates()->firstWhere('key', 'happy-customer')['stars']);
        $this->actingAs($this->owner)->postJson("/pos/videos/$id/stars", ['stars' => 6])->assertStatus(422);
        [$draft] = $this->begin();
        $this->actingAs($this->owner)->postJson("/pos/videos/$draft/stars", ['stars' => 5])->assertStatus(409);
        config(['ra_videos.keep_videos' => 3]);
        $this->actingAs($this->owner)->postJson('/pos/videos', ['template' => 'happy-customer'])->assertStatus(422);
    }

    public function test_unfinished_clips_go_after_a_day_and_finished_videos_stay(): void
    {
        [$id, $film] = $this->begin();
        $this->piece($film, $this->mp4())->assertOk();
        [$kept] = $this->begin($this->other);
        $this->actingAs($this->other);
        $this->piece("/pos/videos/$kept/final", $this->mp4())->assertOk();
        $this->artisan('ra:videos-tidy')->assertSuccessful();
        $this->assertNotNull(RaVideos::find($this->owner->ra_shop_id, $id));
        $this->travel(25)->hours();
        $this->artisan('ra:videos-tidy')->assertSuccessful();
        $this->assertNull(RaVideos::find($this->owner->ra_shop_id, $id));
        $this->assertSame(["ra-videos/{$this->other->ra_shop_id}/$kept-final"], Storage::disk('local')->allFiles('ra-videos'));
    }

    public function test_a_new_start_replaces_the_same_persons_unfinished_video(): void
    {
        [$first] = $this->begin();
        [$theirs] = $this->begin($this->other);
        [$second] = $this->begin();
        $this->assertSame([$theirs, $second], DB::table('ra_videos')->orderBy('id')->pluck('id')->all());
        $this->assertNotSame($first, $second);
    }
}
