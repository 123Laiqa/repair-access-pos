<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * 18 Dec: a page per repair service, page photos and Buy/Book links into the website (RA_SEO_SERVICE_PAGES_ENABLED).
 * Reuses the SEO A1 fixtures and reruns those tests with the switch on, so the existing pages are unchanged.
 */
class RaSeoServicePagesTest extends RaSeoWebsiteTest
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_seo_pages.enabled' => true]);
        Storage::fake('local');
    }

    private function owner(int $shop): User
    {
        return User::create(['name' => 'Owner', 'email' => 'o'.$shop.'@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    public function test_switch_off_keeps_pages_as_before(): void
    {
        config(['ra_seo_pages.enabled' => false]);
        $this->actingAs($this->owner($this->shop))->get('/pos/seo/photos')->assertNotFound();
        $this->enable();
        $this->signedGet('/repairs/apple/iphone-15/screen')->assertNotFound();
        $this->signedGet('/repairs/apple/iphone-15')->assertOk()->assertDontSee('/repairs/apple/iphone-15/screen');
        $this->signedGet('/shop/clear-case-'.$this->product)->assertOk()->assertSee('See it in our shop');
    }

    public function test_service_page_has_price_schema_and_book_link(): void
    {
        $this->enable(['area' => 'Burnley']);
        $dev = DB::table('ra_catalog_devices')->where('ra_shop_id', $this->shop)->where('model', 'iPhone 15')->value('id');
        $res = $this->signedGet('/repairs/apple/iphone-15/screen')->assertOk();
        $res->assertSee('<title>iPhone 15 Screen in Burnley – £89 | Seo Phones</title>', false)
            ->assertSee('<link rel="canonical" href="https://www.seoshop.example/repairs/apple/iphone-15/screen">', false)
            ->assertSee('"@type":"Service"', false)->assertSee('"price":"89.00"', false)->assertSee('"serviceType":"Screen"', false)
            ->assertSee('href="/#/repair/product/repair-'.$dev.'"', false)->assertSee('Battery · £59');
        $this->signedGet('/repairs/apple/iphone-15')->assertOk()->assertSee('href="/repairs/apple/iphone-15/screen"', false);
        $this->signedGet('/repairs/apple/iphone-14/hidden-fix')->assertNotFound();
        $this->signedGet('/repairs/apple/iphone-13/screen')->assertNotFound();
        $xml = $this->signedGet('/sitemap.xml')->getContent();
        $this->assertStringContainsString('<loc>https://www.seoshop.example/repairs/apple/iphone-15/battery</loc>', $xml);
        // A shop booking page setting wins over the built-in link.
        $this->enable(['booking_path' => '/book']);
        $this->signedGet('/repairs/apple/iphone-15/screen')->assertSee('href="/book"', false);
    }

    public function test_photos_show_on_pages_and_in_schema(): void
    {
        $this->enable();
        $owner = $this->owner($this->shop);
        $this->actingAs($owner)->get('/pos/seo/photos')->assertOk()->assertSee('Clear Case');
        $this->actingAs($owner)->post('/pos/seo/photos', ['subject' => 'product', 'subject_id' => $this->product, 'alt' => 'Clear case front',
            'photo' => UploadedFile::fake()->image('case.jpg', 600, 600)])->assertRedirect()->assertSessionHasNoErrors();
        $photo = DB::table('ra_catalogue_photos')->first();
        $this->assertMatchesRegularExpression('~^'.$this->shop.'/photo-[a-z0-9]{16}\.jpg$~', $photo->path);
        Storage::disk('local')->assertExists('website-media/'.$photo->path);
        $page = $this->signedGet('/shop/clear-case-'.$this->product)->assertOk();
        $page->assertSee('alt="Clear case front"', false)->assertSee('Buy now')
            ->assertSee('href="/#/accessories/product/stock-'.$this->product.'"', false)->assertSee('"image":["', false);
        // Served by the existing public media route (its filename rule must accept the new photo names).
        $this->assertMatchesRegularExpression('/^[a-z]+-[a-z0-9]{16}\.(png|jpg|webp|ico)$/', basename($photo->path));

        $this->flushHeaders()->actingAs($owner)->post(config('app.url').'/pos/seo/photos/'.$photo->id.'/remove')->assertRedirect();
        $this->assertSame(0, DB::table('ra_catalogue_photos')->count());
        Storage::disk('local')->assertMissing('website-media/'.$photo->path);
    }

    public function test_photo_rules_roles_and_other_shops(): void
    {
        $owner = $this->owner($this->shop);
        $rivalOwner = $this->owner($this->other);
        $this->actingAs($owner)->post('/pos/seo/photos', ['subject' => 'product', 'subject_id' => $this->product,
            'photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertSessionHasErrors('photo');
        // Another shop cannot attach photos to this shop's product or remove this shop's photo.
        $this->actingAs($rivalOwner)->post('/pos/seo/photos', ['subject' => 'product', 'subject_id' => $this->product,
            'photo' => UploadedFile::fake()->image('x.jpg')])->assertNotFound();
        $this->actingAs($owner)->post('/pos/seo/photos', ['subject' => 'product', 'subject_id' => $this->product, 'photo' => UploadedFile::fake()->image('x.jpg')]);
        $id = (int) DB::table('ra_catalogue_photos')->value('id');
        $this->actingAs($rivalOwner)->post('/pos/seo/photos/'.$id.'/remove')->assertNotFound();
        $this->assertSame(1, DB::table('ra_catalogue_photos')->count());
        $cashier = User::create(['name' => 'C', 'email' => 'c@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->actingAs($cashier)->get('/pos/seo/photos')->assertForbidden();
        config(['ra_seo_pages.photos_per_item' => 1]);
        $this->actingAs($owner)->post('/pos/seo/photos', ['subject' => 'product', 'subject_id' => $this->product, 'photo' => UploadedFile::fake()->image('y.jpg')])
            ->assertSessionHasErrors('photo');
    }
}
