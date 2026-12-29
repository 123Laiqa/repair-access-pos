<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Services\RaLocalBookingPage;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RaPhoneLabsCollectionUiTest extends TestCase
{
    use RefreshDatabase, \Tests\Support\BindsSignedCollectionScope;

    protected function tearDown(): void
    {
        $this->collectionScope(null);
        StorefrontTenant::reset();
        parent::tearDown();
    }

    public function test_corrected_flow_only_in_bound_phone_labs_testweb_and_never_partial(): void
    {
        $shop = RaShop::query()->forceCreate([
            'id' => 3, 'name' => 'Synthetic PhoneLabs', 'slug' => 'synthetic-phonelabs',
            'contact_email' => 'synthetic-phonelabs@example.test', 'status' => 'approved',
        ]);
        $other = RaShop::query()->forceCreate([
            'id' => 27, 'name' => 'Synthetic other', 'slug' => 'synthetic-other',
            'contact_email' => 'synthetic-other@example.test', 'status' => 'approved',
        ]);
        $branch = RaBranch::create(['ra_shop_id' => $shop->id, 'name' => 'Main', 'is_active' => true]);
        $otherBranch = RaBranch::create(['ra_shop_id' => $other->id, 'name' => 'Main', 'is_active' => true]);
        config(['ra_postcode.local_enabled' => true, 'ra_postcode.local_shops' => '3,27']);
        $page = file_get_contents(resource_path('views/ra/website/dedicated-shop.html'));

        StorefrontTenant::use(3, $branch->id, 'phonelabs.co.uk');
        $unchangedLocal = RaLocalBookingPage::apply($page, 3);
        $this->assertStringContainsString('data-address-pick', $unchangedLocal);
        $this->assertStringNotContainsString('function raCollectionPopup()', $unchangedLocal);
        StorefrontTenant::use(27, $otherBranch->id, 'testweb.mobileboothsheffield.co.uk');
        $this->assertSame($unchangedLocal, RaLocalBookingPage::apply($page, 27));
        StorefrontTenant::reset();
        $this->assertSame($unchangedLocal, RaLocalBookingPage::apply($page, 3));

        \Illuminate\Support\Facades\DB::table('ra_frontend_sites')->insert(['host'=>'testweb.phonelabs.co.uk','slug'=>'synthetic-pilot','ra_shop_id'=>3,'default_branch_id'=>$branch->id,'secret'=>'synthetic-only','status'=>'active','storefront_enabled'=>true,'preview_only'=>false,'created_at'=>now(),'updated_at'=>now()]);
        $this->collectionScope('testweb.phonelabs.co.uk');
        StorefrontTenant::use(3, $branch->id, 'testweb.phonelabs.co.uk');
        $pilot = RaLocalBookingPage::apply($page, 3);
        $this->assertStringContainsString('function raCollectionPopup()', $pilot);
        $this->assertStringContainsString('function raCollectionRouteAllowed(step)', $pilot);
        $this->assertStringContainsString('Continue to collection time', $pilot);
        $this->assertStringContainsString('Continue to payment', $pilot);
        $this->assertStringContainsString('d.collection_payment=S.collectionPaymentChoice', $pilot);
        $this->assertStringContainsString('d.collection_window_version=raCollectionWindowVersion()', $pilot);
        $this->assertStringContainsString('Select your address', $pilot);
        $this->assertStringContainsString('My address is not listed', $pilot);
        $this->assertStringContainsString("f?.paymentRequired===true&&f.onlinePaymentAvailable===true", $pilot);
        $this->assertStringContainsString('Online payment setup is not ready', $pilot);
        $this->assertStringContainsString('raCollectionDue(S.collectionPaymentChoice)>=30', $pilot);
        $this->assertStringContainsString("location.assign('/shop-paid.php?ref='+encodeURIComponent(r.ref))", $pilot);
        $this->assertLessThan(strpos($pilot, 'S.records.push(r);S.flow=type;'), strpos($pilot, 'if(requiresCollectionPayment){if(r.paid===true'));
        $this->assertStringContainsString("pay.hostname!=='checkout.stripe.com'", $pilot);
        $this->assertStringNotContainsString('__RA_LOCAL_BOOKING__', $pilot);

        // Missing exact base syntax must not leave a partially injected flow.
        $unexpected = str_replace('S.records.push(r);S.flow=type;', 'S.records.push(r); S.flow=type;', $page);
        $this->assertSame($unexpected, RaLocalBookingPage::apply($unexpected, 3));
        config(['ra_postcode.local_enabled' => false]);
        $this->assertSame($page, RaLocalBookingPage::apply($page, 3));
    }
}
