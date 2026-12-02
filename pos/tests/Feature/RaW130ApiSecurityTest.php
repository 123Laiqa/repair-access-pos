<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RaW130ApiSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function shop(string $slug): int
    {
        return DB::table('ra_shops')->insertGetId([
            'name' => 'W130 '.$slug,
            'slug' => 'w130-'.$slug,
            'contact_email' => $slug.'@example.test',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function branch(int $shop, string $name): int
    {
        return DB::table('ra_branches')->insertGetId([
            'ra_shop_id' => $shop,
            'name' => $name,
            'city' => 'Test City',
            'postcode' => 'ZZ1 1ZZ',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function key(int $shop, string $scope, ?int $branch = null, bool $revoked = false): string
    {
        $token = 'ra122_'.rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
        DB::table('ra_api_clients')->insert([
            'ra_shop_id' => $shop,
            'ra_branch_id' => $branch,
            'name' => 'W130 isolated test ['.$scope.']',
            'token_hash' => hash('sha256', $token),
            'scope' => $scope,
            'revoked_at' => $revoked ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return $token;
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function booking(int $shop, int $branch, string $reference): void
    {
        DB::table('ra_public_repair_requests')->insert([
            'ra_shop_id' => $shop,
            'ra_branch_id' => $branch,
            'reference' => $reference,
            'customer_name' => 'W130 Test',
            'customer_phone' => '0000000000',
            'device_brand' => 'Test',
            'device_model' => 'Test',
            'issue' => 'Isolated security regression test',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_wrong_scope_is_rejected_for_read_apis(): void
    {
        $shop = $this->shop('wrong-scope');
        $token = $this->key($shop, 'bookings:write');
        $this->withHeaders($this->bearer($token))
            ->getJson('/api/v1/branches')->assertStatus(401);
        $this->withHeaders($this->bearer($token))
            ->getJson('/api/v1/catalog/categories')->assertStatus(401);
        $this->withHeaders($this->bearer($token))
            ->getJson('/api/v1/bookings/WEB-AAAAAAAAAAAA/status')->assertStatus(401);
    }

    public function test_revoked_keys_are_rejected_by_all_read_apis(): void
    {
        $shop = $this->shop('revoked');
        foreach ([
            ['branches:read', '/api/v1/branches'],
            ['catalogue:read', '/api/v1/catalog/categories'],
            ['bookings:read', '/api/v1/bookings/WEB-AAAAAAAAAAAA/status'],
        ] as [$scope, $url]) {
            $token = $this->key($shop, $scope, null, true);
            $this->withHeaders($this->bearer($token))->getJson($url)->assertStatus(401);
        }
    }

    public function test_branches_only_return_the_token_shop_and_active_branches(): void
    {
        $shopA = $this->shop('branches-a');
        $shopB = $this->shop('branches-b');
        $a = $this->branch($shopA, 'W130 A');
        $this->branch($shopB, 'W130 B');
        $token = $this->key($shopA, 'branches:read');

        $response = $this->withHeaders($this->bearer($token))
            ->getJson('/api/v1/branches')->assertOk()->assertJsonPath('meta.count', 1);
        $this->assertSame($a, $response->json('data.0.id'));
        $this->assertSame('W130 A', $response->json('data.0.name'));
    }

    public function test_branch_scoped_key_only_lists_its_branch(): void
    {
        $shop = $this->shop('branch-scope');
        $allowed = $this->branch($shop, 'Allowed');
        $this->branch($shop, 'Other');
        $token = $this->key($shop, 'branches:read', $allowed);
        $this->withHeaders($this->bearer($token))
            ->getJson('/api/v1/branches')
            ->assertOk()->assertJsonPath('meta.count', 1)
            ->assertJsonPath('data.0.id', $allowed);
    }

    public function test_booking_status_cannot_be_read_across_shops_or_branches(): void
    {
        $shopA = $this->shop('status-a');
        $shopB = $this->shop('status-b');
        $branchA = $this->branch($shopA, 'A');
        $branchA2 = $this->branch($shopA, 'A2');
        $this->branch($shopB, 'B');
        $reference = 'WEB-ABCDEF123456';
        $this->booking($shopA, $branchA, $reference);

        $this->withHeaders($this->bearer($this->key($shopB, 'bookings:read')))
            ->getJson('/api/v1/bookings/'.$reference.'/status')->assertNotFound();

        $this->withHeaders($this->bearer($this->key($shopA, 'bookings:read', $branchA2)))
            ->getJson('/api/v1/bookings/'.$reference.'/status')->assertNotFound();

        $this->withHeaders($this->bearer($this->key($shopA, 'bookings:read', $branchA)))
            ->getJson('/api/v1/bookings/'.$reference.'/status')
            ->assertOk()->assertJsonPath('data.reference', $reference);
    }

    public function test_catalogue_is_shop_scoped_and_rejects_branch_scoped_keys(): void
    {
        $shopA = $this->shop('catalog-a');
        $shopB = $this->shop('catalog-b');
        $branchA = $this->branch($shopA, 'A');
        foreach ([[$shopA, 'Visible'], [$shopB, 'Hidden']] as [$shop, $name]) {
            DB::table('ra_catalog_categories')->insert([
                'ra_shop_id' => $shop,
                'name' => $name,
                'channel' => 'repair',
                'active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $token = $this->key($shopA, 'catalogue:read');
        $this->withHeaders($this->bearer($token))
            ->getJson('/api/v1/catalog/categories')
            ->assertOk()->assertJsonPath('meta.count', 1)
            ->assertJsonPath('data.0.name', 'Visible');

        $branchToken = $this->key($shopA, 'catalogue:read', $branchA);
        $this->withHeaders($this->bearer($branchToken))
            ->getJson('/api/v1/catalog/categories')->assertStatus(403);
    }

    public function test_booking_write_rejects_wrong_scope_revoked_key_and_other_shop_branch(): void
    {
        $shopA = $this->shop('write-a');
        $shopB = $this->shop('write-b');
        $this->branch($shopA, 'A');
        $branchB = $this->branch($shopB, 'B');
        $payload = [
            'external_booking_id' => 'W130-ISOLATED-001',
            'branch_id' => $branchB,
            'customer_name' => 'Test User',
            'customer_phone' => '0000000000',
            'device_brand' => 'Test',
            'device_model' => 'Test',
            'issue' => 'W130 isolation test booking',
        ];

        $this->withHeaders($this->bearer($this->key($shopA, 'branches:read')))
            ->postJson('/api/v1/bookings', $payload)->assertStatus(401);
        $this->withHeaders($this->bearer($this->key($shopA, 'bookings:write', null, true)))
            ->postJson('/api/v1/bookings', $payload)->assertStatus(401);
        $this->withHeaders($this->bearer($this->key($shopA, 'bookings:write')))
            ->postJson('/api/v1/bookings', $payload)->assertStatus(403);
        $this->assertSame(0, DB::table('ra_public_repair_requests')->count());
    }

    public function test_w128_non_super_admin_is_forbidden(): void
    {
        $shop = $this->shop('admin-guard');
        $user = new User();
        $user->name = 'W130 Test Owner';
        $user->email = 'w130-owner@example.test';
        $user->password = bcrypt('w130-test-only-password');
        $user->ra_shop_id = $shop;
        $user->ra_role = 'owner';
        $user->ra_status = 'active';
        $user->save();
        $this->actingAs($user)->get('/admin/website-apis')->assertStatus(403);
    }
}
