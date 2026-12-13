<?php

namespace App\Http\Controllers;

use App\Services\RaAppearance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * POS Settings → Appearance. Everyone (cashiers included) can save or reset their own look; only the owner and
 * staff the owner ticks can change the shop default. Only the staff POS is affected, never the customer website.
 */
final class RaAppearanceController extends Controller
{
    private function user(Request $request): object
    {
        abort_unless(RaAppearance::enabled(), 404);
        $u = $request->user();
        abort_unless($u && RaAppearance::shopInPilot((int) $u->ra_shop_id), 404);
        abort_unless(RaAppearance::eligible($u), 403);
        return $u;
    }

    private function shopEditor(Request $request): object
    {
        $u = $this->user($request);
        abort_unless(RaAppearance::canEditShop($u), 403, 'Only the shop owner, or staff they allow, can change the shop default.');
        return $u;
    }

    public function index(Request $request)
    {
        $u = $this->user($request);
        $shop = (int) $u->ra_shop_id;
        $mine = RaAppearance::userLook($u);
        $shopLook = RaAppearance::shopLook($shop);
        $owner = $u->ra_role === 'owner';
        return view('ra.settings.appearance', [
            'look' => RaAppearance::effective($u), 'source' => $mine ? 'mine' : ($shopLook ? 'shop' : 'standard'),
            'hasMine' => (bool) $mine, 'hasShop' => (bool) $shopLook, 'canEditShop' => RaAppearance::canEditShop($u), 'owner' => $owner,
            'colours' => RaAppearance::COLOURS, 'presets' => RaAppearance::PRESETS, 'fonts' => RaAppearance::FONTS,
            'hasLogo' => (bool) DB::table('ra_shops')->where('id', $shop)->value('logo_path'),
            'staff' => $owner ? DB::table('users')->where('ra_shop_id', $shop)->where('ra_status', 'active')->where('ra_role', '!=', 'owner')
                ->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'ra_role']) : collect(),
            'editors' => $owner ? DB::table('ra_appearance_editors')->where('ra_shop_id', $shop)->pluck('user_id')->flip() : collect(),
        ]);
    }

    /** Live preview: validates and returns the CSS without saving anything. */
    public function preview(Request $request)
    {
        $this->user($request);
        [$look, $errors] = RaAppearance::normalise($request->all());
        return response()->json(['css' => $look ? RaAppearance::css($look) : '', 'look' => $look, 'errors' => (object) $errors]);
    }

    public function saveMine(Request $request)
    {
        $u = $this->user($request);
        $look = $this->validLook($request);
        RaAppearance::save('ra_user_appearance', ['user_id' => $u->id], $look, (int) $u->id, ['ra_shop_id' => (int) $u->ra_shop_id]);
        return back()->with('message', 'Your colours and font are saved. Only you see them.');
    }

    public function resetMine(Request $request)
    {
        $u = $this->user($request);
        DB::table('ra_user_appearance')->where('user_id', $u->id)->delete();
        return back()->with('message', RaAppearance::shopLook((int) $u->ra_shop_id) ? 'Back to your shop’s default look.' : 'Back to the standard look.');
    }

    public function saveShop(Request $request)
    {
        $u = $this->shopEditor($request);
        $look = $this->validLook($request);
        RaAppearance::save('ra_shop_appearance', ['ra_shop_id' => $u->ra_shop_id], $look, (int) $u->id);
        $this->audit($u, 'appearance.shop_saved', ['font' => $look['font']]);
        return back()->with('message', 'Shop default saved. Staff who haven’t chosen their own look now see it.');
    }

    public function resetShop(Request $request)
    {
        $u = $this->shopEditor($request);
        DB::table('ra_shop_appearance')->where('ra_shop_id', $u->ra_shop_id)->delete();
        $this->audit($u, 'appearance.shop_reset', []);
        return back()->with('message', 'Shop default reset to the standard look.');
    }

    /** Suggests a palette from the logo already saved in Website settings. Nothing is saved. */
    public function matchLogo(Request $request)
    {
        $u = $this->user($request);
        $look = RaAppearance::fromLogo((int) $u->ra_shop_id);
        if (!$look) return response()->json(['message' => 'No readable logo found. Add one in Website settings first, or pick colours by hand.'], 404);
        return response()->json(['look' => $look, 'css' => RaAppearance::css($look)]);
    }

    public function editors(Request $request)
    {
        $u = $this->user($request);
        abort_unless($u->ra_role === 'owner', 403);
        $ids = array_map('intval', (array) $request->input('editors', []));
        $valid = DB::table('users')->where('ra_shop_id', $u->ra_shop_id)->where('ra_role', '!=', 'owner')->whereNull('deleted_at')
            ->whereIn('id', $ids ?: [0])->pluck('id')->all();
        DB::transaction(function () use ($u, $valid) {
            DB::table('ra_appearance_editors')->where('ra_shop_id', $u->ra_shop_id)->whereNotIn('user_id', $valid ?: [0])->delete();
            foreach ($valid as $id) DB::table('ra_appearance_editors')->insertOrIgnore(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $id,
                'granted_by' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->audit($u, 'appearance.editors', ['users' => $valid]);
        return back()->with('message', 'Saved who can change the shop default.');
    }

    private function validLook(Request $request): array
    {
        [$look, $errors] = RaAppearance::normalise($request->all());
        if ($errors) throw ValidationException::withMessages($errors);
        return $look;
    }

    private function audit(object $u, string $action, array $details): void
    {
        if (!Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['actor_id' => $u->id, 'ra_shop_id' => $u->ra_shop_id, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
