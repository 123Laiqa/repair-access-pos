<?php

namespace App\Http\Controllers;

use App\Services\RaSeo;
use App\Services\RaSeoListings;
use App\Services\RaWebsiteSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** SEO A3: directory listings with a name/address/phone check, backlinks, and the Google services/products kit. */
final class RaSeoListingsController extends Controller
{
    public function index(Request $request)
    {
        $u = RaSeoSettingsController::admin($request);
        $shop = (int) $u->ra_shop_id;
        $branches = RaGbpController::branchesFor($u, $shop);
        abort_if($branches->isEmpty(), 403, 'No branch to manage.');
        $id = (int) $request->query('branch', $branches->keys()->first());
        abort_unless($branches->has($id), 403, 'Branch access denied.');
        $branch = $branches[$id];
        $shopName = (string) DB::table('ra_shops')->where('id', $shop)->value('name');
        $nap = RaSeoListings::nap($shopName, $branch);
        $rows = DB::table('ra_seo_listings')->where('ra_shop_id', $shop)->where('kind', 'directory')->where('ra_branch_id', $id)->orderBy('id')->get();
        $named = $rows->keyBy(fn ($r) => mb_strtolower($r->name));
        $directories = [];
        foreach (RaSeoListings::DIRECTORIES as $name => $signup) {
            $directories[] = ['row' => $named->pull(mb_strtolower($name)), 'name' => $name, 'signup' => $signup];
        }
        foreach ($named as $r) $directories[] = ['row' => $r, 'name' => $r->name, 'signup' => null];
        foreach ($directories as &$d) $d['issues'] = $d['row'] && $d['row']->status !== 'todo' ? RaSeoListings::compare($nap, $d['row']) : [];
        unset($d);
        $backlinks = DB::table('ra_seo_listings')->where('ra_shop_id', $shop)->where('kind', 'backlink')->orderBy('id')->get();
        $live = collect($directories)->filter(fn ($d) => $d['row'] && $d['row']->status === 'live')->count();
        $mismatched = collect($directories)->filter(fn ($d) => $d['row'] && $d['row']->status === 'live' && array_filter($d['issues'], fn ($i) => !str_ends_with($i, 'not recorded.')))->count();
        return view('ra.seo.listings', compact('branches', 'branch', 'nap', 'directories', 'backlinks', 'live', 'mismatched')
            + ['statuses' => RaSeoListings::STATUSES, 'ideas' => RaSeoListings::BACKLINK_IDEAS, 'owner' => $u->ra_role === 'owner']);
    }

    public function save(Request $request)
    {
        $u = RaSeoSettingsController::admin($request);
        $shop = (int) $u->ra_shop_id;
        $branches = RaGbpController::branchesFor($u, $shop);
        $d = $request->validate([
            'id' => ['nullable', 'integer'],
            'kind' => ['required', Rule::in(['directory', 'backlink'])],
            'branch_id' => ['required_if:kind,directory', 'nullable', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'url' => ['nullable', 'url:http,https', 'max:255'],
            'status' => ['required', Rule::in(array_keys(RaSeoListings::STATUSES))],
            'listed_name' => ['nullable', 'string', 'max:160'], 'listed_address' => ['nullable', 'string', 'max:255'],
            'listed_postcode' => ['nullable', 'string', 'max:12'], 'listed_phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $branch = $d['kind'] === 'directory' ? (int) $d['branch_id'] : null;
        abort_if($branch !== null && !$branches->has($branch), 403, 'Branch access denied.');
        // Backlinks are shop-wide: any manager may add one, but only the owner or whoever saved it last may change it.
        $values = ['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'kind' => $d['kind'], 'name' => trim($d['name']), 'url' => $d['url'] ?? null,
            'status' => $d['status'], 'notes' => $d['notes'] ?? null, 'checked_on' => now()->toDateString(), 'updated_by' => $u->id, 'updated_at' => now()];
        if ($d['kind'] === 'directory') {
            foreach (['listed_name', 'listed_address', 'listed_postcode', 'listed_phone'] as $k) $values[$k] = trim((string) ($d[$k] ?? '')) ?: null;
        }
        if (!empty($d['id'])) {
            $row = DB::table('ra_seo_listings')->where('id', $d['id'])->where('ra_shop_id', $shop)->first();
            abort_unless($row && $row->kind === $d['kind'] && ($row->ra_branch_id === null ? $u->ra_role === 'owner' || (int) $row->updated_by === (int) $u->id : $branches->has((int) $row->ra_branch_id)), 404);
            DB::table('ra_seo_listings')->where('id', $row->id)->update($values);
        } else {
            DB::table('ra_seo_listings')->insert($values + ['created_at' => now()]);
        }
        return redirect()->route('ra.seo.listings', ['branch' => $branch ?? $request->input('return_branch')])->with('message', 'Saved.');
    }

    public function destroy(Request $request, int $listing)
    {
        $u = RaSeoSettingsController::admin($request);
        abort_unless($u->ra_role === 'owner', 403, 'Only the shop owner can remove entries.');
        $row = DB::table('ra_seo_listings')->where('id', $listing)->where('ra_shop_id', $u->ra_shop_id)->first();
        abort_unless($row, 404);
        DB::table('ra_seo_listings')->where('id', $row->id)->delete();
        return redirect()->route('ra.seo.listings', ['branch' => $row->ra_branch_id])->with('message', 'Removed.');
    }

    /** Google services and products kit: what to type into the profile until the Google connection is approved. */
    public function kit(Request $request)
    {
        [$services, $products, $error, $host] = $this->kitData($request);
        return view('ra.seo.kit', compact('services', 'products', 'error', 'host'));
    }

    public function kitCsv(Request $request, string $list)
    {
        abort_unless(in_array($list, ['services', 'products'], true), 404);
        [$services, $products] = $this->kitData($request);
        $rows = $list === 'services'
            ? array_merge([['Service', 'From price (GBP)', 'Models', 'Description']], array_map(fn ($s) => [$s['name'], number_format($s['from'], 2, '.', ''), $s['models'], $s['description']], $services))
            : array_merge([['Product', 'Price (GBP)', 'Category', 'Description', 'Link']], array_map(fn ($p) => [$p['name'], number_format($p['price'], 2, '.', ''), $p['category'], $p['description'], $p['url']], $products));
        $out = fopen('php://temp', 'r+');
        foreach ($rows as $r) fputcsv($out, array_map([self::class, 'cell'], $r), ',', '"', '');
        rewind($out);
        return response(stream_get_contents($out), 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="google-'.$list.'.csv"', 'Cache-Control' => 'no-store']);
    }

    /** Stops spreadsheet formula injection from product or service names. */
    public static function cell(mixed $v): string
    {
        $v = (string) $v;
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }

    private function kitData(Request $request): array
    {
        $u = RaSeoSettingsController::admin($request);
        $shop = (int) $u->ra_shop_id;
        $site = app(RaWebsiteSettings::class)->publicSite($shop);
        $items = RaSeoSettingsController::catalogue($shop, $site);
        $host = RaSeoSettingsController::hosts($shop)[0] ?? null;
        if ($items === null) return [[], [], 'The website catalogue is not available for this shop yet.', $host];
        $seo = RaSeo::settings($shop);
        $pages = RaSeo::pages($shop, $site, $items);
        return [RaSeoListings::services($items, (string) $site['name']), RaSeoListings::products($pages, $items, $host, $seo->enabled), null, $host];
    }
}
