<?php

namespace App\Services;

use App\Support\StorefrontTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * 0125 shared customer marketplace app (Option 1).
 *
 * Each participating shop has one seller listing. It moves draft -> pending -> published,
 * with paused and rejected states. Only published listings of approved shops are discoverable.
 * Catalogue, stock, checkout and routing reuse the shop's own storefront code with the
 * shop set from the listing, so orders always land in that shop's POS and never move to
 * another seller.
 */
final class RaCustomerMarket
{
    public const STATUSES = ['draft', 'pending', 'published', 'paused', 'rejected'];
    private const RESERVED = ['admin', 'api', 'app', 'pos', 'login', 'www', 'help', 'support', 'soft-access', 'repair-access'];

    public static function enabled(): bool
    {
        return (bool) config('ra_customer_market.enabled') && Schema::hasTable('ra_app_sellers');
    }

    public function forShop(int $shop): ?object
    {
        return DB::table('ra_app_sellers')->where('ra_shop_id', $shop)->first();
    }

    /** A published listing of an approved shop, or null. */
    public function published(string $slug): ?object
    {
        return DB::table('ra_app_sellers as s')->join('ra_shops as shop', 'shop.id', '=', 's.ra_shop_id')
            ->where('s.slug', strtolower($slug))->where('s.status', 'published')->where('shop.status', 'approved')
            ->first(['s.*']);
    }

    /** Shop admin: create or update the draft listing. */
    public function saveDraft(object $owner, array $in): object
    {
        $shop = (int) $owner->ra_shop_id;
        $slug = Str::slug((string) $in['slug']);
        if ($slug === '' || strlen($slug) < 3 || in_array($slug, self::RESERVED, true)) {
            throw ValidationException::withMessages(['slug' => 'Choose a link name of at least 3 letters or numbers.']);
        }
        if (DB::table('ra_app_sellers')->where('slug', $slug)->where('ra_shop_id', '!=', $shop)->exists()) {
            throw ValidationException::withMessages(['slug' => 'That link name is already taken. Try another.']);
        }
        $branch = isset($in['branch_id']) ? (int) $in['branch_id'] : null;
        if ($branch && !DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $branch)->where('is_active', 1)->exists()) {
            throw ValidationException::withMessages(['branch_id' => 'Choose one of your active branches.']);
        }
        $row = $this->forShop($shop);
        if ($row && in_array($row->status, ['pending', 'published'], true) && $row->slug !== $slug) {
            throw ValidationException::withMessages(['slug' => 'The link name cannot change while the listing is waiting for approval or live.']);
        }
        $data = ['slug' => $slug, 'display_name' => trim((string) $in['display_name']), 'default_branch_id' => $branch, 'updated_at' => now()];
        if ($row) {
            DB::table('ra_app_sellers')->where('id', $row->id)->update($data);
        } else {
            DB::table('ra_app_sellers')->insert($data + ['ra_shop_id' => $shop, 'status' => 'draft', 'requested_by' => $owner->id, 'created_at' => now()]);
        }
        $this->audit($owner, $shop, $row ? 'customer_app.listing_updated' : 'customer_app.listing_requested', ['slug' => $slug]);
        return $this->forShop($shop);
    }

    /** Shop admin: choose which website items also show in the app. */
    public function setItems(object $owner, array $shown): int
    {
        $shop = (int) $owner->ra_shop_id;
        $ids = DB::table('ra_products')->where('ra_shop_id', $shop)->where('publish_website', 1)->pluck('id')->map(fn ($i) => (int) $i);
        $shown = array_values(array_intersect($ids->all(), array_map('intval', $shown)));
        DB::transaction(function () use ($shop, $ids, $shown) {
            DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $ids)->update(['publish_app' => false]);
            if ($shown) DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $shown)->update(['publish_app' => true]);
        });
        $this->audit($owner, $shop, 'customer_app.items_chosen', ['shown' => count($shown), 'website_items' => $ids->count()]);
        return count($shown);
    }

    public function submit(object $owner): void
    {
        $row = $this->forShop((int) $owner->ra_shop_id);
        abort_unless($row && in_array($row->status, ['draft', 'rejected', 'paused'], true), 422, 'There is no listing ready to send for approval.');
        DB::table('ra_app_sellers')->where('id', $row->id)->update(['status' => 'pending', 'submitted_at' => now(), 'note' => null, 'updated_at' => now()]);
        $this->audit($owner, (int) $row->ra_shop_id, 'customer_app.submitted', ['slug' => $row->slug]);
    }

    /** Soft Access (Super Admin) review. */
    public function review(object $admin, int $id, string $action, ?string $note = null): object
    {
        $row = DB::table('ra_app_sellers')->where('id', $id)->first();
        abort_unless($row, 404);
        $to = ['publish' => 'published', 'pause' => 'paused', 'reject' => 'rejected'][$action] ?? null;
        abort_unless($to, 422);
        $allowed = ['publish' => ['pending', 'paused'], 'pause' => ['published'], 'reject' => ['pending']][$action];
        abort_unless(in_array($row->status, $allowed, true), 422, 'This listing cannot be changed that way now.');
        if ($to === 'published') {
            abort_unless(DB::table('ra_shops')->where('id', $row->ra_shop_id)->where('status', 'approved')->exists(), 422, 'The shop is not approved.');
        }
        DB::table('ra_app_sellers')->where('id', $id)->update(['status' => $to, 'reviewed_by' => $admin->id, 'note' => $note,
            'published_at' => $to === 'published' ? ($row->published_at ?? now()) : $row->published_at, 'updated_at' => now()]);
        $this->audit($admin, (int) $row->ra_shop_id, 'customer_app.'.$to, ['slug' => $row->slug, 'note' => $note]);
        return DB::table('ra_app_sellers')->where('id', $id)->first();
    }

    /** Public card for a listing: name, link name and public branch details. */
    public function card(object $seller): array
    {
        StorefrontTenant::use((int) $seller->ra_shop_id, $seller->default_branch_id ? (int) $seller->default_branch_id : null);
        $profile = StorefrontTenant::publicProfile();
        $shop = (int) $seller->ra_shop_id;
        return ['slug' => $seller->slug, 'name' => $seller->display_name ?: $profile['name'], 'mainBranchId' => $profile['mainBranchId'], 'branches' => $profile['branches'],
            'verified' => RaDirectDebit::perk($shop, 'verified_badge'), 'featured' => RaDirectDebit::perk($shop, 'nearby_repairs')];
    }

    /** Published sellers; optional name or town filter. Nearest-first needs customer location and is left to the app. */
    public function sellers(?string $q = null): array
    {
        $rows = DB::table('ra_app_sellers as s')->join('ra_shops as shop', 'shop.id', '=', 's.ra_shop_id')
            ->where('s.status', 'published')->where('shop.status', 'approved')->orderBy('s.display_name')->get(['s.*']);
        $out = [];
        foreach ($rows as $row) {
            try {
                $card = $this->card($row);
            } catch (\Throwable) {
                continue; // shop has no active branch, is offline (Privacy Lock / renewal) or unavailable
            } finally {
                StorefrontTenant::reset();
            }
            if ($q !== null && $q !== '') {
                $hay = strtolower($card['name'].' '.collect($card['branches'])->map(fn ($b) => $b['name'].' '.$b['address'])->join(' '));
                if (!str_contains($hay, strtolower($q))) continue;
            }
            $out[] = $card;
        }
        // Direct Debit perk: featured shops come first for nearby repairs; the order is otherwise unchanged (stable sort).
        usort($out, fn ($a, $b) => (int) $b['featured'] <=> (int) $a['featured']);
        return $out;
    }

    /** The seller's app catalogue, each item tagged with the seller. */
    public function catalogue(object $seller): array
    {
        StorefrontCatalogue::$channel = 'app';
        $card = $this->card($seller);
        $items = StorefrontCatalogue::items(true);
        $branches = collect($card['branches'])->keyBy('id');
        foreach ($items as &$item) {
            $item['seller'] = ['slug' => $seller->slug, 'name' => $card['name']];
            if (isset($item['branchStock'])) {
                $item['availability'] = collect((array) $item['branchStock'])->map(fn ($qty, $b) => ['branchId' => (int) $b,
                    'branch' => $branches[(int) $b]['name'] ?? null, 'qty' => (int) $qty])->filter(fn ($a) => $a['branch'] !== null)->values()->all();
            }
        }
        unset($item);
        return ['seller' => $card, 'items' => $items, 'homeSections' => StorefrontHomeSections::publicSections((int) $seller->ra_shop_id, $items),
            'delivery' => $this->delivery((int) $seller->ra_shop_id)];
    }

    /** Cross-seller search over published sellers. Every result names its seller; nothing is pooled. */
    public function search(string $q, int $limit = 60): array
    {
        $q = strtolower(trim($q));
        if (mb_strlen($q) < 2) return [];
        $rows = DB::table('ra_app_sellers as s')->join('ra_shops as shop', 'shop.id', '=', 's.ra_shop_id')
            ->where('s.status', 'published')->where('shop.status', 'approved')->orderBy('s.id')
            ->limit((int) config('ra_customer_market.search_sellers', 25))->get(['s.*']);
        $hits = [];
        foreach ($rows as $row) {
            try {
                $cat = $this->catalogue($row);
            } catch (\Throwable) {
                continue;
            } finally {
                StorefrontTenant::reset();
            }
            foreach ($cat['items'] as $item) {
                $hay = strtolower(($item['name'] ?? '').' '.($item['brand'] ?? '').' '.($item['cat'] ?? ''));
                if (!str_contains($hay, $q)) continue;
                $hits[] = ['seller' => $item['seller'], 'id' => $item['id'], 'name' => $item['name'] ?? null, 'brand' => $item['brand'] ?? null,
                    'channel' => $item['channel'] ?? null, 'price' => $item['price'] ?? null, 'stock' => $item['stock'] ?? null,
                    'availability' => $item['availability'] ?? [], 'delivery' => $cat['delivery']];
                if (count($hits) >= $limit) break 2;
            }
        }
        return $hits;
    }

    /** Record that a storefront request came through the app. Idempotent per request. */
    public function attribute(object $seller, string $reference, ?string $link): void
    {
        $req = DB::table('ra_storefront_requests')->where('ra_shop_id', $seller->ra_shop_id)->where('reference', $reference)->first(['id', 'kind']);
        if (!$req) return;
        DB::table('ra_app_attributions')->insertOrIgnore(['ra_shop_id' => $seller->ra_shop_id, 'seller_id' => $seller->id, 'request_id' => $req->id,
            'reference' => $reference, 'kind' => (string) $req->kind, 'link' => $link, 'created_at' => now()]);
    }

    private function delivery(int $shop): array
    {
        $s = WebsiteFulfilment::settings($shop);
        return ['collection' => true, 'ukDelivery' => (bool) (($s?->enabled ?? false) && ($s?->dispatch_branch_id ?? false))];
    }

    private function audit(object $u, int $shop, string $action, array $details): void
    {
        if (!Schema::hasTable('ra_audit_logs')) return;
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $u->id, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
