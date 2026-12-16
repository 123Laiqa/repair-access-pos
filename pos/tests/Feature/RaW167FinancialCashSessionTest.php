<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaW167FinancialCashSessionTest extends TestCase
{
    use RefreshDatabase;

    // The refund / cash-session routes this test drives sit behind ra_financial.actions_enabled,
    // which is off by default. Routes are registered while the app boots, so the flag has to be
    // set before parent::setUp(), and is cleared again in tearDown so other tests are unaffected.
    protected function setUp(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED=true');
        parent::setUp();
    }

    protected function tearDown(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED');
        parent::tearDown();
    }

    private function setupShop(string $suffix): array
    {
        $shop = RaShop::create([
            'name' => 'Financial QA '.$suffix,
            'slug' => 'financial-qa-'.$suffix,
            'contact_email' => $suffix.'@example.test',
            'status' => 'approved',
        ]);

        $owner = User::create([
            'name' => 'Owner '.$suffix,
            'email' => 'owner-'.$suffix.'@example.test',
            'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id,
            'ra_role' => 'owner',
            'ra_status' => 'active',
        ]);

        $branch = RaBranch::create([
            'ra_shop_id' => $shop->id,
            'name' => 'Main '.$suffix,
            'is_active' => true,
        ]);

        return [$shop, $owner, $branch];
    }

    private function openSession(User $owner, RaBranch $branch): int
    {
        $response = $this->actingAs($owner)->postJson(
            route('ra.financial.cash.open'),
            [
                'branch_id' => $branch->id,
                'opening_pence' => 10000,
            ]
        );

        $response->assertStatus(201)->assertJsonPath('status', 'open');

        return (int) $response->json('session_id');
    }

    public function test_owner_can_open_cash_session(): void
    {
        [$shop, $owner, $branch] = $this->setupShop('a');

        $id = $this->openSession($owner, $branch);

        $this->assertDatabaseHas('ra_cash_sessions', [
            'id' => $id,
            'ra_shop_id' => $shop->id,
            'ra_branch_id' => $branch->id,
            'opening_pence' => 10000,
            'status' => 'open',
        ]);
    }

    public function test_duplicate_open_session_is_rejected(): void
    {
        [$shop, $owner, $branch] = $this->setupShop('a');

        $this->openSession($owner, $branch);

        $this->actingAs($owner)->postJson(
            route('ra.financial.cash.open'),
            [
                'branch_id' => $branch->id,
                'opening_pence' => 5000,
            ]
        )->assertStatus(409);

        $this->assertDatabaseCount('ra_cash_sessions', 1);
    }

    public function test_cashier_cannot_open_cash_session(): void
    {
        [$shop, $owner, $branch] = $this->setupShop('a');

        $cashier = User::create([
            'name' => 'Cashier QA',
            'email' => 'cashier-qa@example.test',
            'password' => 'example-secure-password-1234',
            'ra_shop_id' => $shop->id,
            'ra_role' => 'cashier',
            'ra_status' => 'active',
        ]);

        $this->actingAs($cashier)->postJson(
            route('ra.financial.cash.open'),
            [
                'branch_id' => $branch->id,
                'opening_pence' => 1000,
            ]
        )->assertForbidden();

        $this->assertDatabaseCount('ra_cash_sessions', 0);
    }

    public function test_cross_shop_branch_cannot_be_opened(): void
    {
        [$shopA, $ownerA, $branchA] = $this->setupShop('a');
        [$shopB, $ownerB, $branchB] = $this->setupShop('b');

        $this->actingAs($ownerA)->postJson(
            route('ra.financial.cash.open'),
            [
                'branch_id' => $branchB->id,
                'opening_pence' => 1000,
            ]
        )->assertForbidden();

        $this->assertDatabaseCount('ra_cash_sessions', 0);
    }

    public function test_owner_can_close_cash_session_with_variance(): void
    {
        [$shop, $owner, $branch] = $this->setupShop('a');

        $id = $this->openSession($owner, $branch);

        $this->actingAs($owner)->postJson(
            route('ra.financial.cash.close', ['id' => $id]),
            [
                'counted_pence' => 9500,
                'notes' => 'QA cash count',
            ]
        )->assertOk()
         ->assertJsonPath('status', 'closed')
         ->assertJsonPath('expected_pence', 10000)
         ->assertJsonPath('variance_pence', -500);

        $this->assertDatabaseHas('ra_cash_sessions', [
            'id' => $id,
            'status' => 'closed',
            'expected_pence' => 10000,
            'counted_pence' => 9500,
            'variance_pence' => -500,
        ]);
    }

    public function test_closed_cash_session_cannot_be_closed_again(): void
    {
        [$shop, $owner, $branch] = $this->setupShop('a');

        $id = $this->openSession($owner, $branch);

        $url = route('ra.financial.cash.close', ['id' => $id]);

        $this->actingAs($owner)->postJson($url, [
            'counted_pence' => 10000,
        ])->assertOk();

        $this->actingAs($owner)->postJson($url, [
            'counted_pence' => 5000,
        ])->assertStatus(409);

        $this->assertDatabaseCount('ra_cash_sessions', 1);

        $this->assertDatabaseHas('ra_cash_sessions', [
            'id' => $id,
            'status' => 'closed',
            'counted_pence' => 10000,
        ]);
    }
}
