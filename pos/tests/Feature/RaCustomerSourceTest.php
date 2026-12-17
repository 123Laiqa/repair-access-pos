<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaCustomerRecords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Customer source: the first channel a customer came from, kept apart from later visits. Synthetic data only. */
class RaCustomerSourceTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Source Phones', 'slug' => 'source-phones', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'src-owner@fix.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
    }

    private function create(array $over = []): int
    {
        $this->actingAs($this->owner)->post(route('ra.customers.create'), $over + ['name' => 'Sam Sample', 'phone' => '07700 900111'])
            ->assertRedirect();
        return (int) DB::table('ra_customers')->where('ra_shop_id', $this->shop)->orderByDesc('id')->value('id');
    }

    public function test_staff_can_choose_walk_in_when_creating_and_the_record_shows_it(): void
    {
        $this->actingAs($this->owner)->get(route('ra.customers'))->assertOk()
            ->assertSee('How did this customer first find you?')->assertSee('Walk-in');
        $id = $this->create(['customer_source' => 'walk_in']);
        $this->assertSame('walk_in', DB::table('ra_customers')->where('id', $id)->value('first_source'));
        $this->get(route('ra.customer-records.show', $id))->assertOk()
            ->assertSee('Customer source')->assertSee('Walk-in')->assertSee('It stays the same on later visits');
    }

    public function test_no_choice_means_unknown_and_website_or_app_cannot_be_picked_by_staff(): void
    {
        $id = $this->create();
        $this->assertNull(DB::table('ra_customers')->where('id', $id)->value('first_source'));
        $this->get(route('ra.customer-records.show', $id))->assertOk()->assertSee('Unknown')->assertDontSee('<option value="website"', false);

        $this->actingAs($this->owner)->post(route('ra.customers.create'), ['name' => 'Pat Sample', 'phone' => '07700 900222', 'customer_source' => 'website'])
            ->assertSessionHasErrors('customer_source');
        $this->assertSame(0, DB::table('ra_customers')->where('name', 'Pat Sample')->count());
    }

    public function test_an_unknown_source_can_be_set_once_and_is_never_overwritten(): void
    {
        $id = $this->create();
        $customer = DB::table('ra_customers')->where('id', $id)->first();
        $records = app(RaCustomerRecords::class);
        $version = fn () => (fn ($c) => $this->customerVersion($c))->call($records, DB::table('ra_customers')->where('id', $id)->first());

        $this->patch(route('ra.customers.update', $id), ['name' => $customer->name, 'phone' => $customer->phone,
            'customer_version' => $version(), 'customer_source' => 'referral'])->assertRedirect();
        $this->assertSame('referral', DB::table('ra_customers')->where('id', $id)->value('first_source'));

        $this->patch(route('ra.customers.update', $id), ['name' => 'Sam Sample Jr', 'phone' => $customer->phone,
            'customer_version' => $version(), 'customer_source' => 'advert'])->assertRedirect();
        $row = DB::table('ra_customers')->where('id', $id)->first();
        $this->assertSame('Sam Sample Jr', $row->name);
        $this->assertSame('referral', $row->first_source);
        $this->get(route('ra.customer-records.show', $id))->assertDontSee('id="customer-source-select"', false);

        // A verified channel only fills an Unknown source.
        $this->assertFalse($records->markVerifiedSource($this->shop, $id, 'website'));
        $this->assertSame('referral', DB::table('ra_customers')->where('id', $id)->value('first_source'));
    }

    public function test_verified_website_or_app_source_fills_unknown_only_within_the_shop(): void
    {
        $id = $this->create();
        $records = app(RaCustomerRecords::class);
        $this->assertFalse($records->markVerifiedSource($this->shop + 1, $id, 'app'));
        $this->assertFalse($records->markVerifiedSource($this->shop, $id, 'walk_in'));
        $this->assertTrue($records->markVerifiedSource($this->shop, $id, 'app'));
        $this->assertSame('app', DB::table('ra_customers')->where('id', $id)->value('first_source'));
        $this->assertSame('App', RaCustomerRecords::sourceLabel('app'));
        $this->assertSame('Unknown', RaCustomerRecords::sourceLabel(null));
    }
}
