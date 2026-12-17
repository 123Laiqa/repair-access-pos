<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\RaBranch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RaRetailFinalAcceptanceTest extends TestCase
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

    private function setupRetail(): array
    {
        $shop = RaShop::create([
            'name' => 'Retail Acceptance Shop',
            'slug' => 'retail-acceptance-shop',
            'contact_email' => 'retail-acceptance@example.test',
            'status' => 'approved',
        ]);

        $owner = User::create([
            'name' => 'Retail Owner',
            'email' => 'retail-owner@example.test',
            'password' => 'test-password-123456',
            'ra_shop_id' => $shop->id,
            'ra_role' => 'owner',
            'ra_status' => 'active',
        ]);

        $branch = RaBranch::create([
            'ra_shop_id' => $shop->id,
            'name' => 'Retail Main Branch',
            'is_active' => true,
        ]);

        $product = DB::table('ra_products')->insertGetId([
            'ra_shop_id' => $shop->id,
            'sku' => 'RETAIL-QA-001',
            'name' => 'Retail QA Product',
            'price_pence' => 1200,
            'cost_pence' => 300,
            'vat_bps' => 2000,
            'serialized' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ra_stocks')->insert([
            'ra_shop_id' => $shop->id,
            'ra_branch_id' => $branch->id,
            'ra_product_id' => $product,
            'quantity' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$shop, $owner, $branch, $product];
    }

    private function makeSale(
        User $owner,
        RaBranch $branch,
        int $product,
        ?string $token = null
    ): array {
        $token ??= (string) Str::uuid();

        $payload = [
            'checkout_token' => $token,
            'branch_id' => $branch->id,
            'payment_method' => 'cash',
            'tendered' => '30.00',
            'items' => [
                ['product_id' => $product, 'quantity' => 2],
            ],
        ];

        $response = $this->actingAs($owner)
            ->post('/pos/checkout', $payload);

        $response->assertRedirect();

        $sale = DB::table('ra_sales')->latest('id')->first();

        $this->assertNotNull($sale);

        return [$sale, $payload];
    }

    public function test_checkout_displays_stock_after_online_reservations(): void
    {
        [$shop, $owner, $branch, $product] = $this->setupRetail();

        DB::table('ra_stocks')
            ->where('ra_shop_id', $shop->id)
            ->where('ra_branch_id', $branch->id)
            ->where('ra_product_id', $product)
            ->update(['quantity' => 10]);

        $token = (string) Str::uuid();

        $attemptId = DB::table('ra_stripe_payment_attempts')->insertGetId([
            'ra_shop_id' => $shop->id,
            'ra_branch_id' => $branch->id,
            'user_id' => $owner->id,
            'checkout_token' => $token,
            'request_hash' => hash('sha256', $token),
            'mode' => 'test',
            'amount_pence' => 3600,
            'currency' => 'gbp',
            'cart_snapshot' => json_encode([
                ['product_id' => $product, 'quantity' => 3]
            ]),
            'status' => 'initiating',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ra_stripe_stock_reservations')->insert([
            'ra_stripe_payment_attempt_id' => $attemptId,
            'ra_shop_id' => $shop->id,
            'ra_branch_id' => $branch->id,
            'ra_product_id' => $product,
            'serial' => null,
            'quantity' => 3,
            'status' => 'reserved',
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($owner)->get('/pos/checkout');

        $response->assertOk();

        $stock = $response->viewData('checkoutStock');

        $this->assertSame(
            7,
            (int) ($stock[$branch->id][$product] ?? -1)
        );

        $this->assertDatabaseHas('ra_stocks', [
            'ra_shop_id' => $shop->id,
            'ra_branch_id' => $branch->id,
            'ra_product_id' => $product,
            'quantity' => 10,
        ]);

        $this->assertDatabaseCount('ra_sales', 0);
    }

    public function test_checkout_replay_does_not_duplicate_sale(): void
    {
        [$shop, $owner, $branch, $product] = $this->setupRetail();

        [$sale, $payload] = $this->makeSale(
            $owner, $branch, $product
        );

        $this->actingAs($owner)
            ->post('/pos/checkout', $payload)
            ->assertRedirect('/pos/sales/'.$sale->id);

        $this->assertSame(
            1,
            DB::table('ra_sales')
                ->where('ra_shop_id', $shop->id)
                ->count()
        );

        $this->assertDatabaseHas('ra_stocks', [
            'ra_product_id' => $product,
            'quantity' => 3,
        ]);
    }

    public function test_receipt_displays_correct_total_and_vat(): void
    {
        [$shop, $owner, $branch, $product] = $this->setupRetail();

        [$sale] = $this->makeSale($owner, $branch, $product);

        $this->assertSame(2400, (int) $sale->total_pence);
        $this->assertSame(400, (int) $sale->vat_pence);

        $this->actingAs($owner)
            ->get('/pos/sales/'.$sale->id)
            ->assertOk()
            ->assertSee('£24.00', false)
            ->assertSee('£4.00', false);
    }

    public function test_return_requires_inspection_before_approval(): void
    {
        [$shop, $owner, $branch, $product] = $this->setupRetail();

        [$sale] = $this->makeSale($owner, $branch, $product);

        $saleLine = DB::table('ra_sale_lines')
            ->where('ra_sale_id', $sale->id)
            ->first();

        $this->actingAs($owner)
            ->post('/pos/returns', [
                'sale_id' => $sale->id,
                'reason' => 'Customer requested return',
                'reason_category' => 'unwanted',
                'receipt_verified' => '1',
                'items' => [
                    [
                        'sale_line_id' => $saleLine->id,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertRedirect();

        $return = DB::table('ra_sale_returns')
            ->where('ra_sale_id', $sale->id)
            ->first();

        $this->assertNotNull($return);

        $this->actingAs($owner)
            ->post('/pos/returns/'.$return->id.'/approve', [
                'condition_verified' => '1',
            ])
            ->assertStatus(409);

        $this->assertDatabaseHas('ra_sale_returns', [
            'id' => $return->id,
            'status' => 'pending',
        ]);

        $returnLine = DB::table('ra_sale_return_lines')
            ->where('ra_sale_return_id', $return->id)
            ->first();

        $this->actingAs($owner)
            ->post(
                '/pos/returns/lines/'.$returnLine->id.'/condition',
                [
                    'condition' => 'good',
                    'notes' => 'Item inspected',
                ]
            )
            ->assertRedirect();

        $this->actingAs($owner)
            ->post('/pos/returns/'.$return->id.'/approve', [
                'condition_verified' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('ra_sale_returns', [
            'id' => $return->id,
            'status' => 'approved',
        ]);
    }

    public function test_reconciliation_reports_completed_sale(): void
    {
        [$shop, $owner, $branch, $product] = $this->setupRetail();

        [$sale] = $this->makeSale($owner, $branch, $product);

        $this->actingAs($owner)
            ->getJson('/pos/financial/reconciliation?'.http_build_query([
                'branch_id' => $branch->id,
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('sales_pence', 2400)
            ->assertJsonPath('completed_refunds_pence', 0)
            ->assertJsonPath('credit_notes_pence', 0);
    }

    public function test_refund_completion_creates_one_credit_note(): void
    {
        [$shop, $owner, $branch, $product] = $this->setupRetail();
        [$sale] = $this->makeSale($owner, $branch, $product);

        $line = DB::table('ra_sale_lines')
            ->where('ra_sale_id', $sale->id)->first();

        $this->actingAs($owner)->post('/pos/returns', [
            'sale_id' => $sale->id,
            'reason' => 'Customer returned unwanted product',
            'reason_category' => 'unwanted',
            'receipt_verified' => '1',
            'items' => [
                ['sale_line_id' => $line->id, 'quantity' => 1],
            ],
        ])->assertRedirect();

        $return = DB::table('ra_sale_returns')
            ->where('ra_sale_id', $sale->id)->first();

        $this->assertNotNull($return);

        $returnLine = DB::table('ra_sale_return_lines')
            ->where('ra_sale_return_id', $return->id)->first();

        $this->actingAs($owner)->post(
            '/pos/returns/lines/'.$returnLine->id.'/condition',
            ['condition' => 'good', 'notes' => 'Checked']
        )->assertRedirect();

        $this->actingAs($owner)->post(
            '/pos/returns/'.$return->id.'/approve',
            ['condition_verified' => '1']
        )->assertRedirect();

        $this->actingAs($owner)->postJson(
            '/pos/returns/'.$return->id.'/refund-request',
            [
                'method' => 'cash',
                'amount_pence' => 1201,
                'idempotency_key' => (string) Str::uuid(),
            ]
        )->assertStatus(409);

        $this->actingAs($owner)->postJson(
            '/pos/returns/'.$return->id.'/refund-request',
            [
                'method' => 'cash',
                'amount_pence' => 1200,
                'idempotency_key' => (string) Str::uuid(),
            ]
        )->assertSuccessful();

        $refund = DB::table('ra_sale_refunds')
            ->where('ra_sale_return_id', $return->id)->first();

        $this->assertNotNull($refund);
        $this->assertSame('pending', $refund->status);

        $confirmation = [
            'settlement_reference' => 'TEST-CASH-REFUND-001',
            'settlement_evidence' => 'Test-only external cash settlement confirmation',
            'confirmed_externally' => '1',
        ];

        $this->actingAs($owner)->postJson(
            '/pos/refunds/'.$refund->id.'/complete',
            $confirmation
        )->assertOk()->assertJsonPath('status', 'completed');

        $this->actingAs($owner)->postJson(
            '/pos/refunds/'.$refund->id.'/complete',
            $confirmation
        )->assertOk()->assertJsonPath('replayed', true);

        $this->assertSame(
            1,
            DB::table('ra_credit_notes')
                ->where('ra_sale_refund_id', $refund->id)
                ->count()
        );

        $this->actingAs($owner)->getJson(
            '/pos/financial/reconciliation?'.http_build_query([
                'branch_id' => $branch->id,
                'from' => now()->toDateString(),
                'to' => now()->toDateString(),
            ])
        )
        ->assertOk()
        ->assertJsonPath('sales_pence', 2400)
        ->assertJsonPath('completed_refunds_pence', 1200)
        ->assertJsonPath('credit_notes_pence', 1200);
    }

}
