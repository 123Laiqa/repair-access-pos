<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Owner, 22 Dec 2026: Stock In and Stock Out on Overview follow the shop type. Synthetic data only. */
class RaOverviewStockCardsTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private User $owner; private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_starter_menus.enabled' => true, 'ra_pos_tools.stock_wizard' => true]);
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample', 'slug' => 'sample', 'contact_email' => 's@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'High Street', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $u = fn ($role) => User::query()->forceCreate(['name' => ucfirst($role), 'email' => "$role@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        [$this->owner, $this->cashier] = [$u('owner'), $u('cashier')];
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $branch, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Card title => action labels; every action link must open. */
    private function cards(User $u): array
    {
        $html = $this->actingAs($u)->get('/pos')->assertOk()->getContent();
        $out = [];
        foreach (array_slice(explode('data-action-card', $html), 1) as $c) {
            $c = substr($c, 0, strpos($c, 'class="more"') ?: null);
            preg_match('~<strong[^>]*>([^<]+)</strong>~', $c, $t);
            preg_match_all('~<a class="start[^"]*" href="([^"]+)">([^<]+?) <svg~', $c, $m);
            $out[$t[1]] = $m[2];
            foreach ($m[1] as $url) $this->actingAs($u)->get(html_entity_decode($url))->assertOk();
        }
        return $out;
    }

    private function mode(string $m): void { DB::table('ra_shops')->where('id', $this->shop)->update(['business_mode' => $m, 'menu_style' => 'starter_'.$m]); }
    private function off(string $f): void { $this->actingAs($this->owner)->post(route('ra.features.preference', $f), ['enabled' => 0, 'confirmed' => 1]); }

    public function test_each_shop_type_gets_its_own_actions(): void
    {
        $retail = [['Add parts and accessories', 'Buy a device from a customer'], ['Start a sale']];
        $trade = [['Bulk add stock', 'Receive purchase orders'], ['Trade orders', 'Bulk sale']];
        foreach (['retail' => $retail, 'trade' => $trade, 'both' => [array_merge($retail[0], $trade[0]), array_merge($retail[1], $trade[1])]] as $mode => [$in, $out]) {
            $this->mode($mode);
            $c = $this->cards($this->owner);
            $this->assertSame($in, $c['Stock In'], $mode);
            $this->assertSame($out, $c['Stock Out'], $mode);
        }
        $this->get('/pos/checkout?bulk=1')->assertOk()->assertSee("getElementById('ra-bulk-lines');d.open=true", false);
        $this->get('/pos/checkout')->assertOk()->assertDontSee("getElementById('ra-bulk-lines');d.open=true", false);
    }

    public function test_switched_off_features_are_hidden_and_an_empty_card_goes(): void
    {
        $this->mode('both');
        $this->off('retail-buyback'); $this->off('retail-procurement'); $this->off('retail-trade'); $this->off('retail-wholesale'); config(['ra_trade_tracking.enabled' => false]);
        $c = $this->cards($this->owner);
        $this->assertSame(['Add parts and accessories', 'Bulk add stock'], $c['Stock In']);
        $this->assertSame(['Start a sale', 'Bulk sale'], $c['Stock Out']);
        $this->mode('retail'); $this->off('retail-checkout'); $this->off('retail-stock');
        $this->assertSame(['Book Repair'], array_keys($this->cards($this->owner)));
    }

    public function test_a_cashier_only_gets_what_they_may_open(): void
    {
        $this->mode('both');
        $c = $this->cards($this->cashier);
        $this->assertSame([], $c['Stock In']);
        $this->assertSame(['Start a sale', 'Bulk sale'], $c['Stock Out']);
        $this->actingAs($this->cashier)->get('/pos')->assertSee('Owner or manager access needed');
    }
}
