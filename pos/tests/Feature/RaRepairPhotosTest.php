<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\{RaCustomerErasure, RaRepairPhotos};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, File};
use Tests\TestCase;

class RaRepairPhotosTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private int $branch; private int $customer; private int $repair; private string $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = sys_get_temp_dir().'/ra-photos-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->store.'/app/private');
        File::ensureDirectoryExists($this->store.'/framework/views');
        $this->app->useStoragePath($this->store);
        config(['view.compiled' => $this->store.'/framework/views']);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Fix Phones', 'slug' => 'fix-phones-ph', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $this->customer = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sam Sample', 'phone' => '07700 900123'] + $now);
        $this->repair = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_customer_id' => $this->customer,
            'device_brand' => 'Apple', 'device_model' => 'iPhone 13', 'fault' => 'Cracked screen', 'status' => 'pending'] + $now);
        config(['ra_repair_photos.enabled' => true]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->store);
        parent::tearDown();
    }

    private function user(string $role, ?int $shop = null): User
    {
        static $n = 0; $n++;
        $u = User::query()->forceCreate(['name' => ucfirst($role), 'email' => "ph-{$role}{$n}@fix.test", 'password' => bcrypt('x-long-password-1'),
            'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop ?? $this->shop]);
        if ($role !== 'owner') DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function upload(User $u, array $files, string $stage = 'intake')
    {
        return $this->actingAs($u)->post("/pos/repairs/{$this->repair}/photos", ['photos' => $files, 'stage' => $stage, 'caption' => 'Crack top-left']);
    }

    public function test_staff_add_photos_which_are_resized_private_and_audited(): void
    {
        $tech = $this->user('technician');
        $this->actingAs($this->user('owner'))->get(route('ra.repairs.show', \App\Support\RaRepairSlug::key($this->repair)))->assertOk()->assertSee('Device photos');
        $this->upload($tech, [UploadedFile::fake()->image('front.jpg', 3000, 1500), UploadedFile::fake()->image('back.png', 400, 300)])
            ->assertRedirect(route('ra.photos.repair', $this->repair))->assertSessionHas('message', '2 photos added.');
        $photos = DB::table('ra_repair_photos')->orderBy('id')->get();
        $this->assertSame([2000, 1000, 'image/jpeg'], [(int) $photos[0]->width, (int) $photos[0]->height, $photos[0]->mime_type]);
        $this->assertSame('image/png', $photos[1]->mime_type);
        $path = RaRepairPhotos::path($photos[0]);
        $this->assertNotNull($path);
        $this->assertStringStartsWith($this->store.'/app/private/ra_repair_photos/'.$this->shop.'/'.$this->repair.'/', $path);
        $this->assertSame([2000, 1000], array_slice(getimagesize($path), 0, 2));
        $this->assertSame(2, DB::table('ra_audit_logs')->where('action', 'repair.photo_added')->count());
        $this->assertSame(0, DB::table('ra_repair_events')->where('ra_repair_id', $this->repair)->count()); // no fake status change for the SMS/email scanners

        $this->get(route('ra.photos.repair', $this->repair))->assertOk()->assertSee('Booked in (2)')->assertSee('Crack top-left');
        $res = $this->get(route('ra.photos.show', [$this->repair, $photos[0]->id]))->assertOk();
        $this->assertSame('image/jpeg', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
    }

    public function test_files_that_are_not_real_photos_are_refused(): void
    {
        $cashier = $this->user('cashier');
        $this->upload($cashier, [UploadedFile::fake()->createWithContent('photo.jpg', '<?php echo 1;')])->assertSessionHasErrors('photos');
        $this->upload($cashier, [UploadedFile::fake()->create('note.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photos.0');
        $this->upload($cashier, [UploadedFile::fake()->image('a.jpg')], 'whenever')->assertSessionHasErrors('stage');
        $this->assertSame(0, DB::table('ra_repair_photos')->count());
        config(['ra_repair_photos.per_repair' => 1]);
        $this->upload($cashier, [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')])->assertSessionHasErrors('photos');
        $this->assertSame(0, DB::table('ra_repair_photos')->count());
    }

    public function test_only_owners_and_managers_remove_and_the_file_is_deleted(): void
    {
        $tech = $this->user('technician');
        $this->upload($tech, [UploadedFile::fake()->image('a.jpg')]);
        $photo = DB::table('ra_repair_photos')->first();
        $path = RaRepairPhotos::path($photo);
        $this->actingAs($tech)->delete(route('ra.photos.destroy', [$this->repair, $photo->id]), ['reason' => 'Blurry'])->assertForbidden();
        $this->actingAs($this->user('cashier'))->delete(route('ra.photos.destroy', [$this->repair, $photo->id]), ['reason' => 'Blurry'])->assertForbidden();
        $manager = $this->user('manager');
        $this->actingAs($manager)->delete(route('ra.photos.destroy', [$this->repair, $photo->id]), [])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->delete(route('ra.photos.destroy', [$this->repair, $photo->id]), ['reason' => 'Blurry'])->assertRedirect();
        $this->assertFileDoesNotExist($path);
        $this->assertSame('Blurry', DB::table('ra_repair_photos')->value('removed_reason'));
        $this->actingAs($manager)->get(route('ra.photos.show', [$this->repair, $photo->id]))->assertNotFound();
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'repair.photo_removed')->count());
    }

    public function test_other_shops_other_branches_and_switched_off_cannot_reach_photos(): void
    {
        $owner = $this->user('owner');
        $this->upload($owner, [UploadedFile::fake()->image('a.jpg')]);
        $photo = DB::table('ra_repair_photos')->value('id');
        $now = ['created_at' => now(), 'updated_at' => now()];
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other-ph', 'contact_email' => 'x@example.test', 'status' => 'approved'] + $now);
        $outsider = User::query()->forceCreate(['name' => 'Out', 'email' => 'ph-out@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($outsider)->get(route('ra.photos.show', [$this->repair, $photo]))->assertNotFound();
        $this->actingAs($outsider)->post("/pos/repairs/{$this->repair}/photos", ['photos' => [UploadedFile::fake()->image('x.jpg')], 'stage' => 'intake'])->assertNotFound();

        $elsewhere = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Market St', 'is_active' => 1] + $now);
        $cashier = User::query()->forceCreate(['name' => 'C', 'email' => 'ph-c-else@fix.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'cashier', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $elsewhere, 'user_id' => $cashier->id] + $now);
        $this->actingAs($cashier)->get(route('ra.photos.show', [$this->repair, $photo]))->assertForbidden();

        config(['ra_repair_photos.enabled' => false]);
        $this->actingAs($owner)->get(route('ra.photos.repair', $this->repair))->assertNotFound();
        $this->actingAs($owner)->get(route('ra.repairs.show', \App\Support\RaRepairSlug::key($this->repair)))->assertDontSee('Device photos');
    }

    public function test_customer_erasure_deletes_the_photo_files(): void
    {
        $owner = $this->user('owner');
        $this->upload($owner, [UploadedFile::fake()->image('a.jpg')]);
        $path = RaRepairPhotos::path(DB::table('ra_repair_photos')->first());
        $this->assertFileExists($path);
        $this->assertSame(1, RaRepairPhotos::wipeForCustomer($this->shop, $this->customer, $owner->id));
        $this->assertFileDoesNotExist($path);
        $this->assertSame('Customer data erased', DB::table('ra_repair_photos')->value('removed_reason'));
    }
}
