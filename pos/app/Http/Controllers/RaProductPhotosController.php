<?php

namespace App\Http\Controllers;

use App\Services\RaCommercialSettings;
use App\Services\RaProductImages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Product photos (phone camera or upload) stored on ImageKit, and Super Admin → Image storage (keys and usage per shop). */
class RaProductPhotosController extends Controller
{
    public function __construct(private RaProductImages $images) {}

    private function shop(Request $r, int $product): object
    {
        abort_unless(RaProductImages::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_status === 'active' && $u->ra_shop_id && in_array($u->ra_role, ['owner', 'manager', 'cashier'], true) && !$u->ra_support_grant_id, 403);
        $p = DB::table('ra_products')->where('ra_shop_id', $u->ra_shop_id)->where('id', $product)->first();
        abort_unless($p, 404);
        return $p;
    }

    public function show(Request $r, int $product)
    {
        $p = $this->shop($r, $product);
        return view('ra.product-photos.show', ['p' => $p, 'photos' => DB::table('ra_product_images')->where('ra_shop_id', $p->ra_shop_id)->where('ra_product_id', $p->id)->orderBy('position')->get()]);
    }

    public function store(Request $r, int $product)
    {
        $p = $this->shop($r, $product);
        $r->validate(['photo' => 'required|file|max:' . (int) (config('ra_image_storage.max_bytes') / 1024)]);
        $f = $r->file('photo');
        $this->images->store((int) $p->ra_shop_id, (int) $p->id, (string) file_get_contents($f->getRealPath()), $f->getClientOriginalName(), $r->boolean('camera') ? 'phone' : 'upload', null, $r->user()->id);
        return back()->with('status', 'Photo added.');
    }

    public function destroy(Request $r, int $product, int $image)
    {
        $p = $this->shop($r, $product);
        abort_unless(in_array($r->user()->ra_role, ['owner', 'manager'], true), 403);
        abort_unless(DB::table('ra_product_images')->where('id', $image)->where('ra_product_id', $p->id)->exists(), 404);
        $this->images->delete((int) $p->ra_shop_id, $image, $r->user()->id);
        return back()->with('status', 'Photo removed.');
    }

    private function superAdmin(Request $r)
    {
        abort_unless(config('ra_image_storage.enabled'), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active', 403);
        return $u;
    }

    public function admin(Request $r)
    {
        $this->superAdmin($r);
        return view('ra.admin.image-storage', ['settings' => RaProductImages::settings(), 'usage' => RaProductImages::usage(),
            'addonPence' => (int) RaCommercialSettings::get('image_storage_addon_pence')]);
    }

    public function saveSettings(Request $r)
    {
        $u = $this->superAdmin($r);
        $d = $r->validate(['public_key' => 'required|string|max:120', 'private_key' => 'nullable|string|max:200', 'url_endpoint' => 'required|string|max:190']);
        $this->images->saveSettings($u->id, $d['public_key'], $d['private_key'] ?? null, $d['url_endpoint']);
        return back()->with('status', 'ImageKit keys saved.');
    }
}
