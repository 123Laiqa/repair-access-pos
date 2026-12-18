<?php

namespace App\Http\Controllers;

use App\Services\RaCataloguePhotos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Website SEO → Page photos: owners and managers add up to six photos to each website product and repair model. */
final class RaCataloguePhotosController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(RaCataloguePhotos::enabled(), 404);
        $u = RaSeoSettingsController::admin($request);
        $shop = (int) $u->ra_shop_id;
        $kind = $request->query('kind') === 'model' ? 'model' : 'product';
        $q = trim((string) $request->query('q', ''));
        $rows = $kind === 'product'
            ? DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->where('publish_website', 1)
                ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('sku', 'like', '%'.$q.'%')))
                ->orderBy('name')->paginate(25, ['id', 'name', 'sku'])->withQueryString()
            : DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('active', 1)
                ->when($q !== '', fn ($x) => $x->where('model', 'like', '%'.$q.'%'))
                ->orderBy('model')->paginate(25, ['id', 'model as name'])->withQueryString();
        $photos = DB::table('ra_catalogue_photos')->where('ra_shop_id', $shop)->where('subject', $kind)
            ->whereIn('subject_id', collect($rows->items())->pluck('id'))->orderBy('position')->orderBy('id')->get()->groupBy('subject_id');
        return view('ra.seo.photos', ['kind' => $kind, 'q' => $q, 'rows' => $rows, 'photos' => $photos,
            'max' => (int) config('ra_seo_pages.photos_per_item', 6)]);
    }

    public function store(Request $request)
    {
        abort_unless(RaCataloguePhotos::enabled(), 404);
        $u = RaSeoSettingsController::admin($request);
        $d = $request->validate(['subject' => 'required|in:product,model', 'subject_id' => 'required|integer|min:1',
            'photo' => 'required|file', 'alt' => 'nullable|string|max:160'], ['photo.required' => 'Choose a photo to add.']);
        app(RaCataloguePhotos::class)->add((int) $u->ra_shop_id, $d['subject'], (int) $d['subject_id'], $request->file('photo'), $d['alt'] ?? null, (int) $u->id);
        return back()->with('message', 'Photo added. It shows on the website page straight away.');
    }

    public function destroy(Request $request, int $photo)
    {
        abort_unless(RaCataloguePhotos::enabled(), 404);
        $u = RaSeoSettingsController::admin($request);
        app(RaCataloguePhotos::class)->remove((int) $u->ra_shop_id, $photo, (int) $u->id);
        return back()->with('message', 'Photo removed.');
    }
}
