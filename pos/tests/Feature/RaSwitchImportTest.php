<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\Switching\RaSwitchImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Moving customers and tickets over from another repair POS. Synthetic data only. */
class RaSwitchImportTest extends TestCase
{
    use RefreshDatabase;

    private RaShop $shop; private RaBranch $branch; private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_identity.mfa_enforce' => false, 'ra_switch_import.enabled' => true]);
        $this->travelTo('2027-01-20 10:00:00');
        $this->shop = RaShop::create(['name' => 'Fix Phones', 'slug' => 'switch-shop', 'contact_email' => 'switch@example.test', 'status' => 'approved']);
        $this->branch = RaBranch::create(['name' => 'High Street', 'ra_shop_id' => $this->shop->id, 'is_active' => true]);
        $this->owner = $this->user('owner', $this->shop);
    }

    private const CUSTOMERS = "Code,First Name,Last Name,Email,Phone,Mobile,Address,Post Code,City,Organization,Driving License\n"
        ."C-1,Ann,Example,ann@example.test,,07700 900001,1 High St,AB1 2CD,Leeds,,DL-SECRET-1\n"
        ."C-2,Bob,Sample,BOB@example.test,0113 496 0000,07700 900002,,,,Bob Ltd,\n"
        ."C-3,Cara,Known,not-an-email,,07700 900003,,,,,\n"
        .",No,Code,,,,,,,,\n";

    private const TICKETS = "Ticket ID,Customer,Devices,Tasks,IMEI/ Serial,Status,Created Time,Price,Total,Device Passcode\n"
        ."T-100,Ann Example,iPhone 12 Pro,Screen replacement,356938035643809,Picked Up,03/11/2026 14:30,£89.00,\"£1,089.50\",1234\n"
        ."T-101,Dana New,Samsung Galaxy S21,Battery,,Waiting for Parts,15/12/2026,45,45.00,\n"
        ."T-102,Dana New,Pixel 7,Charging port,,Some odd status,16/12/2026,20,20,\n"
        ."T-103,,,No device,,Open,17/12/2026,10,10,\n"
        ."T-104,Ann Example,iPad Air,Glass,,Open,12/31/2026,10,10,\n";

    public function test_repairdesk_customers_are_mapped_previewed_and_imported_once(): void
    {
        DB::table('ra_customers')->insert(['ra_shop_id' => $this->shop->id, 'name' => 'Robert Sample', 'email' => 'bob@example.test', 'phone' => null, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->get(route('ra.switch.index'))->assertOk()->assertSee('Move from another system');
        $id = $this->upload('customers', 'repairdesk', self::CUSTOMERS);

        $import = DB::table('ra_switch_imports')->find($id);
        $this->assertSame(['Driving License'], json_decode($import->dropped_columns, true));
        $this->assertStringNotContainsString('DL-SECRET-1', $import->rows);
        $mapping = json_decode($import->mapping, true);
        $headings = json_decode($import->headings, true);
        $this->assertSame('Code', $headings[$mapping['source_id']]);
        $this->assertSame('Mobile', $headings[$mapping['mobile']]);

        $page = $this->get(route('ra.switch.show', $id))->assertOk()->assertSee('Ann Example')->assertSee('Driving License');
        $plan = $page->viewData('plan');
        $this->assertSame(['new' => 2, 'matched' => 1, 'already' => 0, 'problems' => 1], $plan['counts']);
        $this->assertDatabaseCount('ra_customers', 1);

        $this->post(route('ra.switch.confirm', $id), ['confirmed' => '1', 'version' => $page->viewData('version')])
            ->assertRedirect(route('ra.switch.show', $id))->assertSessionHas('message', 'Imported 2 new customers, 1 customers matched to ones you already had.');
        $ann = DB::table('ra_customers')->where('email', 'ann@example.test')->first();
        $this->assertSame('Ann Example', $ann->name);
        $this->assertSame('07700 900001', $ann->phone);
        $this->assertSame('1 High St, Leeds, AB1 2CD', $ann->address);
        $this->assertStringContainsString('Brought over from RepairDesk (customer C-1)', $ann->notes);
        $cara = DB::table('ra_customers')->where('name', 'Cara Known')->first();
        $this->assertNull($cara->email);
        $this->assertStringContainsString('Email in old system: not-an-email', $cara->notes);
        $this->assertSame(1, DB::table('ra_customers')->where('email', 'bob@example.test')->count());
        $this->assertSame('[]', DB::table('ra_switch_imports')->where('id', $id)->value('rows'));
        $this->assertSame(3, DB::table('ra_switch_links')->where('kind', 'customer')->count());
        $this->assertDatabaseHas('ra_audit_logs', ['ra_shop_id' => $this->shop->id, 'action' => 'switch_import.customers']);

        // Confirming twice, or uploading the same file again, adds nothing.
        $this->post(route('ra.switch.confirm', $id), ['confirmed' => '1', 'version' => $page->viewData('version')])->assertSessionHasErrors('confirmed');
        $again = $this->upload('customers', 'repairdesk', self::CUSTOMERS);
        $this->assertSame(3, $this->get(route('ra.switch.show', $again))->viewData('plan')['counts']['already']);
        $this->assertSame(3, DB::table('ra_customers')->count());
    }

    public function test_tickets_join_imported_customers_and_carry_status_price_and_dates(): void
    {
        $this->actingAs($this->owner);
        $customers = $this->upload('customers', 'repairdesk', self::CUSTOMERS);
        $this->confirm($customers);

        $id = $this->upload('tickets', 'repairdesk', self::TICKETS);
        $import = DB::table('ra_switch_imports')->find($id);
        $this->assertSame(['Device Passcode'], json_decode($import->dropped_columns, true));
        $page = $this->get(route('ra.switch.show', $id))->assertOk();
        $this->assertEquals(['Picked Up' => 'collected', 'Waiting for Parts' => 'waiting_parts', 'Some odd status' => 'pending', 'Open' => 'pending'],
            array_intersect_key($page->viewData('statusMap'), array_flip(['Picked Up', 'Waiting for Parts', 'Some odd status', 'Open'])));
        $plan = $page->viewData('plan');
        $this->assertSame(['new' => 3, 'matched' => 0, 'already' => 0, 'problems' => 2], $plan['counts']);
        $this->assertStringContainsString('day/month/year', collect($plan['issues'])->firstWhere('line', 6)['reason']);

        // The owner moves the unknown status to "In progress" before importing.
        $mapping = $page->viewData('mapping');
        $statuses = array_keys($page->viewData('statusMap'));
        $pairs = array_map(fn ($s) => ['source' => $s, 'state' => $s === 'Some odd status' ? 'in_progress' : $page->viewData('statusMap')[$s]], $statuses);
        $this->post(route('ra.switch.mapping', $id), ['map' => $mapping, 'status_map' => $pairs])->assertRedirect(route('ra.switch.show', $id));
        $stale = $page->viewData('version');
        $this->post(route('ra.switch.confirm', $id), ['confirmed' => '1', 'version' => $stale])->assertSessionHasErrors('confirmed');
        $this->confirm($id);

        $ann = DB::table('ra_customers')->where('email', 'ann@example.test')->value('id');
        $iphone = DB::table('ra_repairs')->where('device_model', 'iPhone 12 Pro')->first();
        $this->assertSame('Apple', $iphone->device_brand);
        $this->assertSame($ann, $iphone->ra_customer_id);
        $this->assertSame('collected', $iphone->status);
        $this->assertSame(108950, (int) $iphone->quote_pence);
        $this->assertSame('356938035643809', $iphone->imei_serial);
        $this->assertSame('2026-11-03 14:30:00', (string) $iphone->created_at);
        $this->assertSame($this->branch->id, $iphone->ra_branch_id);
        $this->assertStringContainsString('status there: Picked Up', $iphone->notes);
        $samsung = DB::table('ra_repairs')->where('device_model', 'Galaxy S21')->first();
        $this->assertSame(['Samsung', 'waiting_parts', 4500], [$samsung->device_brand, $samsung->status, (int) $samsung->quote_pence]);
        $pixel = DB::table('ra_repairs')->where('device_model', 'Pixel 7')->first();
        $this->assertSame(['Google', 'in_progress'], [$pixel->device_brand, $pixel->status]);
        // Dana had no customer record, so one was made once and both tickets share it.
        $this->assertSame(1, DB::table('ra_customers')->where('name', 'Dana New')->count());
        $this->assertSame($samsung->ra_customer_id, $pixel->ra_customer_id);
        $this->assertSame(3, DB::table('ra_repair_events')->count());
        $this->assertStringNotContainsString('1234', (string) DB::table('ra_repairs')->pluck('notes')->implode(' '));
    }

    public function test_helpers_read_uk_dates_prices_and_devices(): void
    {
        $s = app(RaSwitchImport::class);
        $this->assertSame('2026-02-03', $s->date('03/02/2026')->format('Y-m-d'));
        $this->assertSame('2026-12-15 09:05', $s->date('15 Dec 2026 9:05 AM')->format('Y-m-d H:i'));
        $this->assertNull($s->date('12/31/2026'));
        $this->assertSame(123456, $s->pence('£1,234.56'));
        $this->assertSame(500, $s->pence('5'));
        $this->assertNull($s->pence('-5.00'));
        $this->assertSame(['Apple', 'iPhone 13'], $s->device('', '', 'iPhone 13'));
        $this->assertSame(['Samsung', 'Galaxy A52'], $s->device('', '', 'Samsung Galaxy A52'));
        $this->assertSame(['Other', 'Tablet X1'], $s->device('', '', 'Tablet X1'));
        $this->assertSame(['Motorola', 'G8'], $s->device('Motorola', 'G8', 'ignored'));
    }

    public function test_only_owners_of_the_same_shop_can_use_it_and_it_can_be_switched_off(): void
    {
        $this->actingAs($this->user('manager', $this->shop))->get(route('ra.switch.index'))->assertForbidden();
        $this->actingAs($this->owner);
        $id = $this->upload('customers', 'other', "customer id,name\n1,Test Person\n");
        $other = RaShop::create(['name' => 'Other', 'slug' => 'other-shop', 'contact_email' => 'o@example.test', 'status' => 'approved']);
        $this->actingAs($this->user('owner', $other, 'other-owner'))->get(route('ra.switch.show', $id))->assertNotFound();
        $this->actingAs($this->owner)->post(route('ra.switch.discard', $id))->assertRedirect(route('ra.switch.index'));
        $this->assertDatabaseCount('ra_switch_imports', 0);
        $this->assertDatabaseCount('ra_customers', 0);
        config(['ra_switch_import.enabled' => false]);
        $this->get(route('ra.switch.index'))->assertNotFound();
    }

    public function test_tickets_need_a_branch_of_this_shop_and_a_readable_file(): void
    {
        $this->actingAs($this->owner);
        $peer = RaBranch::create(['name' => 'Peer', 'ra_shop_id' => RaShop::create(['name' => 'P', 'slug' => 'peer', 'contact_email' => 'p@example.test', 'status' => 'approved'])->id, 'is_active' => true]);
        $this->post(route('ra.switch.upload'), ['kind' => 'tickets', 'source_system' => 'orderry', 'branch_id' => $peer->id,
            'file' => UploadedFile::fake()->createWithContent('t.csv', self::TICKETS)])->assertForbidden();
        $this->post(route('ra.switch.upload'), ['kind' => 'customers', 'source_system' => 'orderry',
            'file' => UploadedFile::fake()->createWithContent('t.csv', "only one heading\n")])->assertSessionHasErrors('file');
        $this->get(route('ra.switch.template', 'tickets'))->assertOk()->assertDownload('switch-tickets-template.csv');
    }

    private function upload(string $kind, string $system, string $csv): int
    {
        $this->post(route('ra.switch.upload'), ['kind' => $kind, 'source_system' => $system, 'branch_id' => $this->branch->id,
            'file' => UploadedFile::fake()->createWithContent($kind.'.csv', $csv)])->assertSessionHasNoErrors();
        return (int) DB::table('ra_switch_imports')->max('id');
    }

    private function confirm(int $id): void
    {
        $version = $this->get(route('ra.switch.show', $id))->viewData('version');
        $this->post(route('ra.switch.confirm', $id), ['confirmed' => '1', 'version' => $version])->assertSessionHasNoErrors();
    }

    private function user(string $role, RaShop $shop, ?string $email = null): User
    {
        return User::forceCreate(['name' => ucfirst($role), 'email' => ($email ?? $role).'@example.test', 'password' => bcrypt('synthetic-password-12'),
            'ra_shop_id' => $shop->id, 'ra_role' => $role, 'ra_status' => 'active']);
    }
}
