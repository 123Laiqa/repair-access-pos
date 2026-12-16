<?php

namespace App\Http\Controllers;

use App\Models\RaBranch;
use App\Services\RaRepairPhotos as P;
use App\Support\RaShopFeatures;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Device photos on a repair ticket. Front-desk staff and technicians add them; owners and managers remove them. */
class RaRepairPhotosController extends Controller
{
    private const STAFF = ['owner', 'manager', 'cashier', 'technician'];

    private function repairFor(Request $r, int $id): object
    {
        abort_unless(P::available(), 404);
        $u = $r->user();
        abort_unless($u && $u->ra_shop_id && $u->ra_status === 'active' && !$u->trashed() && in_array($u->ra_role, self::STAFF, true), 403);
        $shop = (int) $u->ra_shop_id;
        abort_unless(DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists(), 403);
        abort_unless(RaShopFeatures::allows($shop, 'retail-repairs'), 403);
        $repair = DB::table('ra_repairs')->where('ra_shop_id', $shop)->where('id', $id)->first();
        abort_unless($repair, 404);
        abort_unless(RaBranch::availableTo($u)->whereKey($repair->ra_branch_id)->exists(), 403);
        return $repair;
    }

    private function photoFor(object $repair, int $photo): object
    {
        $p = DB::table('ra_repair_photos')->where('id', $photo)->where('ra_shop_id', $repair->ra_shop_id)->where('ra_repair_id', $repair->id)->whereNull('removed_at')->first();
        abort_unless($p, 404);
        return $p;
    }

    public function index(Request $r, int $id)
    {
        $repair = $this->repairFor($r, $id);
        return view('ra.photos.repair', ['repair' => $repair, 'photos' => P::list($repair), 'canRemove' => in_array($r->user()->ra_role, ['owner', 'manager'], true),
            'customer' => DB::table('ra_customers')->where('id', $repair->ra_customer_id)->where('ra_shop_id', $repair->ra_shop_id)->first()]);
    }

    public function store(Request $r, int $id)
    {
        $repair = $this->repairFor($r, $id);
        $max = (int) config('ra_repair_photos.max_kb', 8192);
        $data = $r->validate([
            'photos' => 'required|array|min:1|max:10',
            'photos.*' => 'required|file|max:'.$max.'|mimetypes:image/jpeg,image/png,image/webp',
            'stage' => 'required|in:'.implode(',', array_keys(P::STAGES)),
            'caption' => 'nullable|string|max:200',
        ], ['photos.*.mimetypes' => 'Photos must be JPEG, PNG or WebP. On an iPhone, set Camera > Formats to Most Compatible.']);
        $limit = (int) config('ra_repair_photos.per_repair', 30);
        if (P::count($repair) + count($data['photos']) > $limit) {
            return back()->withErrors(['photos' => "A repair can hold up to {$limit} photos. Remove one first."]);
        }
        $added = 0;
        foreach ($data['photos'] as $file) {
            try {
                P::store($repair, $file, $data['stage'], $data['caption'] ?? null, (int) $r->user()->id);
                $added++;
            } catch (\InvalidArgumentException $e) {
                return redirect()->route('ra.photos.repair', $repair->id)->withErrors(['photos' => $e->getMessage()])
                    ->with('message', $added ? "{$added} photo(s) added before the problem." : null);
            }
        }
        return redirect()->route('ra.photos.repair', $repair->id)->with('message', $added === 1 ? 'Photo added.' : "{$added} photos added.");
    }

    public function show(Request $r, int $id, int $photo)
    {
        $repair = $this->repairFor($r, $id);
        $p = $this->photoFor($repair, $photo);
        $path = P::path($p);
        abort_unless($path, 404);
        return response()->file($path, ['Content-Type' => $p->mime_type, 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    public function destroy(Request $r, int $id, int $photo)
    {
        $repair = $this->repairFor($r, $id);
        abort_unless(in_array($r->user()->ra_role, ['owner', 'manager'], true), 403);
        $data = $r->validate(['reason' => 'required|string|min:3|max:200']);
        P::remove($this->photoFor($repair, $photo), (int) $r->user()->id, $data['reason']);
        return redirect()->route('ra.photos.repair', $repair->id)->with('message', 'Photo removed.');
    }
}
