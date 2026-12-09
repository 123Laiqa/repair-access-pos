<?php

namespace App\Services;

use App\Models\User;
use App\Support\RaShopFeatures;
use App\Support\RaStockRequestHolds;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Stock requests between branches of one shop (docs/specs/stock-requests.md).
 *
 * requested → approved → in_transit → received
 *     ├→ rejected / cancelled        └→ disputed → received (resolved)
 *
 * Stock moves only at dispatch (source −) and receipt (destination +). Every step
 * runs in one transaction with row locks and is safe to repeat: a replay of a step
 * that already happened returns the request unchanged.
 */
final class RaStockRequests
{
    public const MAX_LINES = 50;
    private const STAFF_ROLES = ['owner', 'manager', 'cashier', 'technician'];

    // ---- access -------------------------------------------------------------

    /** @return array{0:int,1:\Illuminate\Support\Collection<int,int>} shop id and the active branch ids this user works at */
    public function actor(?User $u): array
    {
        if (!$u || !$u->ra_shop_id || $u->ra_status !== 'active' || (method_exists($u, 'trashed') && $u->trashed())
            || !in_array($u->ra_role, self::STAFF_ROLES, true)) {
            throw new HttpException(403, 'Not allowed.');
        }
        $shop = (int) $u->ra_shop_id;
        if (!DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->exists()) throw new HttpException(403, 'Not allowed.');
        $q = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', true)->whereNull('deleted_at');
        if ($u->ra_role !== 'owner') {
            $q->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $shop)->where('user_id', $u->id)->select('ra_branch_id'));
        }
        return [$shop, $q->pluck('id')->map(fn ($id) => (int) $id)];
    }

    public function features(int $shop): array
    {
        $s = RaShopFeatures::states($shop);
        $on = fn ($k) => (bool) ($s[$k]['enabled'] ?? false);
        $base = $on('retail-stock') && $on('stock-requests');
        return ['requests' => $base, 'warehouses' => $base && $on('stock-warehouses'), 'peer' => $base && $on('stock-requests-peer')];
    }

    private function requireOn(int $shop): array
    {
        $f = $this->features($shop);
        if (!$f['requests']) throw new HttpException(403, 'Stock requests are switched off for this shop.');
        return $f;
    }

    /** Branches this shop may request from, given its switches. @return list<int> */
    public function allowedSources(int $shop, int $destination): array
    {
        $f = $this->features($shop);
        if (!$f['requests']) return [];
        $active = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', true)->whereNull('deleted_at')
            ->where('id', '!=', $destination)->get(['id', 'is_warehouse']);
        $main = (int) DB::table('ra_shops')->where('id', $shop)->value('main_branch_id');
        return $active->filter(fn ($b) => (int) $b->id === $main || ($f['warehouses'] && $b->is_warehouse) || $f['peer'])
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    private function canApprove(User $u, $branchIds, int $source): bool
    {
        return $u->ra_role === 'owner' || ($u->ra_role === 'manager' && $branchIds->contains($source));
    }

    // ---- create -------------------------------------------------------------

    /** @param array{token:string,requesting_branch_id:int,source_branch_id:int,note?:?string,lines:list<array{product_id:int,quantity:int}>} $d */
    public function create(User $u, array $d): object
    {
        [$shop, $mine] = $this->actor($u);
        $this->requireOn($shop);
        $dest = (int) $d['requesting_branch_id']; $source = (int) $d['source_branch_id'];
        if (!$mine->contains($dest)) throw new HttpException(403, 'You can only request stock for your own branch.');
        if (!in_array($source, $this->allowedSources($shop, $dest), true)) {
            throw ValidationException::withMessages(['source_branch_id' => 'Choose a branch this shop can request stock from.']);
        }
        $lines = collect($d['lines'] ?? [])->map(fn ($l) => ['product_id' => (int) $l['product_id'], 'quantity' => (int) $l['quantity']]);
        if ($lines->isEmpty() || $lines->count() > self::MAX_LINES || $lines->pluck('product_id')->duplicates()->isNotEmpty()
            || $lines->contains(fn ($l) => $l['quantity'] < 1 || $l['quantity'] > 100000)) {
            throw ValidationException::withMessages(['lines' => 'Add 1 to '.self::MAX_LINES.' different products, each with a quantity from 1.']);
        }
        $known = DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $lines->pluck('product_id'))->count();
        if ($known !== $lines->count()) throw ValidationException::withMessages(['lines' => 'A product is not part of this shop.']);
        $fingerprint = hash('sha256', json_encode([$dest, $source, $lines->sortBy('product_id')->values(), trim((string) ($d['note'] ?? ''))]));

        return DB::transaction(function () use ($u, $shop, $d, $dest, $source, $lines, $fingerprint) {
            $token = substr((string) $d['token'], 0, 64);
            $existing = DB::table('ra_stock_requests')->where('ra_shop_id', $shop)->where('request_token', $token)->lockForUpdate()->first();
            if ($existing) {
                if ((int) $existing->created_by !== (int) $u->id || $this->fingerprintOf($existing) !== $fingerprint) {
                    throw ValidationException::withMessages(['token' => 'This form was already used for a different request. Refresh and try again.']);
                }
                return $this->load($shop, (int) $existing->id);
            }
            $id = DB::table('ra_stock_requests')->insertGetId([
                'ra_shop_id' => $shop, 'request_token' => $token, 'reference' => 'SR-'.strtoupper(bin2hex(random_bytes(4))),
                'requesting_branch_id' => $dest, 'source_branch_id' => $source, 'state' => 'requested',
                'note' => ($n = trim((string) ($d['note'] ?? ''))) !== '' ? mb_substr($n, 0, 500) : null,
                'created_by' => $u->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($lines as $l) {
                DB::table('ra_stock_request_lines')->insert(['ra_stock_request_id' => $id, 'ra_product_id' => $l['product_id'],
                    'requested_qty' => $l['quantity'], 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->audit($shop, $u, 'stock.request.created', ['request_id' => $id, 'from' => $source, 'to' => $dest, 'lines' => $lines->count()]);
            return $this->load($shop, $id);
        }, 3);
    }

    private function fingerprintOf(object $r): string
    {
        $lines = DB::table('ra_stock_request_lines')->where('ra_stock_request_id', $r->id)->orderBy('ra_product_id')
            ->get(['ra_product_id', 'requested_qty'])->map(fn ($l) => ['product_id' => (int) $l->ra_product_id, 'quantity' => (int) $l->requested_qty]);
        return hash('sha256', json_encode([(int) $r->requesting_branch_id, (int) $r->source_branch_id, $lines->values(), trim((string) $r->note)]));
    }

    // ---- decisions ----------------------------------------------------------

    /** @param array<int,int> $approved product_id => quantity (missing = full) ; $reasons product_id => text */
    public function approve(User $u, int $id, array $approved = [], array $reasons = []): object
    {
        return $this->step($u, $id, 'approve', function ($r, $shop) use ($u, $approved, $reasons) {
            if ($r->state === 'approved') return;
            $this->expect($r, ['requested']);
            $lines = DB::table('ra_stock_request_lines')->where('ra_stock_request_id', $r->id)->lockForUpdate()->get();
            $total = 0;
            foreach ($lines as $l) {
                $qty = array_key_exists($l->ra_product_id, $approved) ? (int) $approved[$l->ra_product_id] : (int) $l->requested_qty;
                if ($qty < 0 || $qty > (int) $l->requested_qty) throw ValidationException::withMessages(['approved' => 'Approve between 0 and the requested quantity.']);
                $reason = trim((string) ($reasons[$l->ra_product_id] ?? ''));
                if ($qty < (int) $l->requested_qty && $reason === '') throw ValidationException::withMessages(['reasons' => 'Give a reason when sending fewer than requested.']);
                DB::table('ra_stock_request_lines')->where('id', $l->id)->update(['approved_qty' => $qty, 'approval_reason' => $reason !== '' ? mb_substr($reason, 0, 250) : null, 'updated_at' => now()]);
                $total += $qty;
                if ($qty > 0) $this->hold($shop, $r, (int) $l->ra_product_id, $qty);
            }
            if ($total === 0) throw ValidationException::withMessages(['approved' => 'Approve at least one unit, or reject the request.']);
            $this->move($r, 'approved', $u);
            $this->audit($shop, $u, 'stock.request.approved', ['request_id' => $r->id, 'units' => $total]);
        }, source: true);
    }

    public function reject(User $u, int $id, string $reason): object
    {
        return $this->step($u, $id, 'reject', function ($r, $shop) use ($u, $reason) {
            if ($r->state === 'rejected') return;
            $this->expect($r, ['requested', 'approved']);
            if (trim($reason) === '') throw ValidationException::withMessages(['reason' => 'Give a reason for rejecting.']);
            $this->close($r, 'rejected', $u, $reason);
            $this->release($r, 'rejected');
            $this->audit($shop, $u, 'stock.request.rejected', ['request_id' => $r->id]);
        }, source: true);
    }

    public function cancel(User $u, int $id, string $reason = ''): object
    {
        return $this->step($u, $id, 'cancel', function ($r, $shop, $mine) use ($u, $reason) {
            if ($r->state === 'cancelled') return;
            $this->expect($r, ['requested', 'approved']);
            $own = $mine->contains((int) $r->requesting_branch_id) && ((int) $r->created_by === (int) $u->id || in_array($u->ra_role, ['owner', 'manager'], true));
            if (!$own && $u->ra_role !== 'owner') throw new HttpException(403, 'Only the requesting branch can cancel.');
            $this->close($r, 'cancelled', $u, $reason !== '' ? $reason : 'Cancelled by requester');
            $this->release($r, 'cancelled');
            $this->audit($shop, $u, 'stock.request.cancelled', ['request_id' => $r->id]);
        });
    }

    // ---- stock movement -----------------------------------------------------

    /** @param array<int,list<string>> $serials product_id => serials for serial-tracked lines */
    public function dispatch(User $u, int $id, array $serials = []): object
    {
        return $this->step($u, $id, 'dispatch', function ($r, $shop) use ($u, $serials) {
            if (in_array($r->state, ['in_transit', 'received', 'disputed'], true)) return;
            $this->expect($r, ['approved']);
            $lines = DB::table('ra_stock_request_lines')->where('ra_stock_request_id', $r->id)->where('approved_qty', '>', 0)->orderBy('ra_product_id')->lockForUpdate()->get();
            foreach ($lines as $l) {
                $qty = (int) $l->approved_qty;
                $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $l->ra_product_id)->lockForUpdate()->first();
                if (!$p) throw ValidationException::withMessages(['lines' => 'A product no longer exists.']);
                $stock = $this->stockRow($shop, (int) $r->source_branch_id, (int) $p->id);
                $held = (int) DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('ra_branch_id', $r->source_branch_id)
                    ->where('ra_product_id', $p->id)->where('status', 'reserved')->lockForUpdate()->sum('quantity')
                    + RaStockRequestHolds::held($shop, (int) $r->source_branch_id, (int) $p->id, (int) $r->id, true);
                if ((int) $stock->quantity - $held < $qty) {
                    throw ValidationException::withMessages(['lines' => "Not enough {$p->name} at the sending branch (available ".max(0, (int) $stock->quantity - $held).", needed {$qty})."]);
                }
                $list = null;
                if ($p->serialized) {
                    $list = array_values(array_unique(array_filter(array_map('trim', (array) ($serials[$p->id] ?? [])), 'strlen')));
                    if (count($list) !== $qty) throw ValidationException::withMessages(['serials' => "Give exactly {$qty} different serial numbers for {$p->name}."]);
                    foreach ($list as $serial) {
                        $unit = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('ra_branch_id', $r->source_branch_id)
                            ->where('ra_product_id', $p->id)->where('serial', $serial)->where('status', 'in_stock')->lockForUpdate()->first();
                        if (!$unit) throw ValidationException::withMessages(['serials' => "Serial {$serial} is not in stock at the sending branch."]);
                        DB::table('ra_serial_units')->where('id', $unit->id)->update(['status' => 'in_transit', 'updated_at' => now()]);
                    }
                }
                DB::table('ra_stocks')->where('id', $stock->id)->decrement('quantity', $qty, ['updated_at' => now()]);
                $this->movement($shop, (int) $r->source_branch_id, (int) $p->id, $u, -$qty, 'transfer_out');
                $transfer = DB::table('ra_stock_transfers')->insertGetId([
                    'ra_shop_id' => $shop, 'source_branch_id' => $r->source_branch_id, 'destination_branch_id' => $r->requesting_branch_id,
                    'ra_product_id' => $p->id, 'created_by' => $u->id, 'quantity' => $qty, 'status' => 'in_transit',
                    'serials_json' => $list ? json_encode($list) : null, 'dispatched_at' => now(), 'ra_stock_request_id' => $r->id,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('ra_stock_request_lines')->where('id', $l->id)->update(['ra_stock_transfer_id' => $transfer, 'updated_at' => now()]);
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('ra_stock_request_holds')) DB::table('ra_stock_request_holds')->where('ra_stock_request_id', $r->id)
                ->where('status', 'held')->update(['status' => 'consumed', 'updated_at' => now()]);
            $this->move($r, 'in_transit', $u, 'dispatched');
            $this->audit($shop, $u, 'stock.request.dispatched', ['request_id' => $r->id, 'units' => (int) $lines->sum('approved_qty')]);
        }, source: true, sourceRoles: ['owner', 'manager']);
    }

    public function receive(User $u, int $id): object
    {
        return $this->step($u, $id, 'receive', function ($r, $shop) use ($u) {
            if ($r->state === 'received') return;
            $this->expect($r, ['in_transit']);
            foreach ($this->transferLines($r) as [$l, $t]) $this->arrive($shop, $r, $l, $t, $u, (int) $t->quantity);
            $this->move($r, 'received', $u);
            $this->audit($shop, $u, 'stock.request.received', ['request_id' => $r->id]);
        }, destination: true, windDown: true);
    }

    public function reportProblem(User $u, int $id, string $note): object
    {
        return $this->step($u, $id, 'problem', function ($r, $shop) use ($u, $note) {
            if ($r->state === 'disputed') return;
            $this->expect($r, ['in_transit']);
            if (trim($note) === '') throw ValidationException::withMessages(['note' => 'Say what was wrong with the delivery.']);
            DB::table('ra_stock_requests')->where('id', $r->id)->update(['problem_note' => mb_substr(trim($note), 0, 500)]);
            $this->move($r, 'disputed', $u);
            $this->audit($shop, $u, 'stock.request.disputed', ['request_id' => $r->id]);
        }, destination: true, windDown: true);
    }

    /**
     * Owner settles a disputed delivery. Per product: how many arrived (added to the receiving
     * branch); the rest goes back to the sender ('return') or is written off with a reason.
     * Serial-tracked lines are settled whole: all received, all returned or all written off.
     * @param array<int,int> $arrived product_id => units received
     */
    public function resolve(User $u, int $id, array $arrived, string $remainder, string $reason): object
    {
        if ($u->ra_role !== 'owner') throw new HttpException(403, 'Only the shop owner can settle a delivery problem.');
        if (!in_array($remainder, ['return', 'write_off'], true)) throw ValidationException::withMessages(['remainder' => 'Choose return or write off.']);
        return $this->step($u, $id, 'resolve', function ($r, $shop) use ($u, $arrived, $remainder, $reason) {
            if ($r->state === 'received') return;
            $this->expect($r, ['disputed']);
            if (trim($reason) === '') throw ValidationException::withMessages(['reason' => 'Record why the delivery was settled this way.']);
            foreach ($this->transferLines($r) as [$l, $t]) {
                $sent = (int) $t->quantity;
                $got = (int) ($arrived[$l->ra_product_id] ?? $sent);
                $serialized = (bool) DB::table('ra_products')->where('id', $l->ra_product_id)->value('serialized');
                if ($got < 0 || $got > $sent || ($serialized && $got !== 0 && $got !== $sent)) {
                    throw ValidationException::withMessages(['arrived' => 'Enter between 0 and the units sent (serial items: all or none).']);
                }
                if ($got > 0) $this->arrive($shop, $r, $l, $t, $u, $got);
                $rest = $sent - $got;
                if ($rest > 0) {
                    if ($remainder === 'return') {
                        $stock = $this->stockRow($shop, (int) $r->source_branch_id, (int) $l->ra_product_id);
                        DB::table('ra_stocks')->where('id', $stock->id)->increment('quantity', $rest, ['updated_at' => now()]);
                        $this->movement($shop, (int) $r->source_branch_id, (int) $l->ra_product_id, $u, $rest, 'transfer_return');
                        if ($serialized) $this->serials($shop, $t, (int) $r->source_branch_id, 'in_stock');
                    } else {
                        $this->movement($shop, (int) $r->source_branch_id, (int) $l->ra_product_id, $u, 0, 'transfer_write_off');
                        if ($serialized) $this->serials($shop, $t, (int) $r->source_branch_id, 'written_off');
                    }
                    DB::table('ra_stock_request_lines')->where('id', $l->id)->update([$remainder === 'return' ? 'returned_qty' : 'written_off_qty' => $rest, 'updated_at' => now()]);
                }
                DB::table('ra_stock_transfers')->where('id', $t->id)->update(['status' => 'received', 'received_at' => now(), 'updated_at' => now()]);
            }
            DB::table('ra_stock_requests')->where('id', $r->id)->update(['close_reason' => mb_substr(trim($reason), 0, 500)]);
            $this->move($r, 'received', $u, 'resolved');
            $this->audit($shop, $u, 'stock.request.resolved', ['request_id' => $r->id, 'remainder' => $remainder]);
        }, windDown: true);
    }

    // ---- reading ------------------------------------------------------------

    public function load(int $shop, int $id): object
    {
        $r = DB::table('ra_stock_requests')->where('ra_shop_id', $shop)->where('id', $id)->first();
        if (!$r) throw new HttpException(404, 'Not found.');
        $r->lines = DB::table('ra_stock_request_lines as l')->join('ra_products as p', 'p.id', '=', 'l.ra_product_id')
            ->where('l.ra_stock_request_id', $id)->orderBy('l.id')->get(['l.*', 'p.name as product_name', 'p.sku', 'p.serialized'])->all();
        $r->holds = DB::table('ra_stock_request_holds')->where('ra_stock_request_id', $id)->get(['ra_product_id', 'quantity', 'status', 'released_reason', 'expires_at'])->keyBy('ra_product_id')->all();
        unset($r->request_token);
        return $r;
    }

    /** Requests visible to the user, grouped by what they need to do. */
    public function inbox(User $u): array
    {
        [$shop, $mine] = $this->actor($u);
        $all = DB::table('ra_stock_requests')->where('ra_shop_id', $shop)->when($u->ra_role !== 'owner', fn ($q) => $q->where(fn ($w) => $w
            ->whereIn('source_branch_id', $mine)->orWhereIn('requesting_branch_id', $mine)))->orderByDesc('id')->limit(500)->get()
            ->map(function ($r) { unset($r->request_token); return $r; });
        $approver = fn ($r) => $this->canApprove($u, $mine, (int) $r->source_branch_id);
        $receiver = fn ($r) => $u->ra_role === 'owner' || $mine->contains((int) $r->requesting_branch_id);
        return [
            'features' => $this->features($shop),
            'needs_approval' => $all->filter(fn ($r) => $r->state === 'requested' && $approver($r))->values(),
            'to_send' => $all->filter(fn ($r) => $r->state === 'approved' && $approver($r))->values(),
            'on_the_way' => $all->filter(fn ($r) => in_array($r->state, ['in_transit', 'disputed'], true) && $receiver($r))->values(),
            'my_requests' => $all->filter(fn ($r) => in_array($r->state, ['requested', 'approved'], true) && $receiver($r))->values(),
            'history' => $all->filter(fn ($r) => in_array($r->state, ['received', 'rejected', 'cancelled'], true))->values(),
        ];
    }

    /** What this user may do with a request right now (mirrors the checks in each step). @return list<string> */
    public function abilities(User $u, object $r): array
    {
        [$shop, $mine] = $this->actor($u);
        $on = $this->features($shop)['requests'];
        $sender = in_array($u->ra_role, ['owner', 'manager'], true) && $this->canApprove($u, $mine, (int) $r->source_branch_id);
        $receiver = $u->ra_role === 'owner' || $mine->contains((int) $r->requesting_branch_id);
        $canCancel = $u->ra_role === 'owner' || ($mine->contains((int) $r->requesting_branch_id)
            && ((int) $r->created_by === (int) $u->id || in_array($u->ra_role, ['owner', 'manager'], true)));
        $out = [];
        if ($on && $sender && $r->state === 'requested') $out[] = 'approve';
        if ($on && $sender && in_array($r->state, ['requested', 'approved'], true)) $out[] = 'reject';
        if ($on && $sender && $r->state === 'approved') $out[] = 'dispatch';
        if ($on && $canCancel && in_array($r->state, ['requested', 'approved'], true)) $out[] = 'cancel';
        if ($receiver && $r->state === 'in_transit') { $out[] = 'receive'; $out[] = 'problem'; }
        if ($u->ra_role === 'owner' && $r->state === 'disputed') $out[] = 'resolve';
        return $out;
    }

    /** Sidebar: [shown, waiting count]. Never breaks a page: any failure hides the link. @return array{0:bool,1:int} */
    public function nav(User $u): array
    {
        try {
            if (!$u->ra_shop_id || !$this->features((int) $u->ra_shop_id)['requests']) return [false, 0];
            return [true, $this->badge($u)];
        } catch (\Throwable) {
            return [false, 0];
        }
    }

    /** Sidebar count: requests waiting on this user's branches. 0 when the switch is off. */
    public function badge(User $u): int
    {
        try { [$shop, $mine] = $this->actor($u); } catch (HttpException) { return 0; }
        if (!$this->features($shop)['requests']) return 0;
        $q = DB::table('ra_stock_requests')->where('ra_shop_id', $shop);
        $owner = $u->ra_role === 'owner';
        $approver = in_array($u->ra_role, ['owner', 'manager'], true);
        return (int) $q->where(function ($w) use ($owner, $approver, $mine) {
            if ($approver) $w->orWhere(fn ($x) => $x->whereIn('state', ['requested', 'approved'])->when(!$owner, fn ($y) => $y->whereIn('source_branch_id', $mine)));
            $w->orWhere(fn ($x) => $x->where('state', 'in_transit')->when(!$owner, fn ($y) => $y->whereIn('requesting_branch_id', $mine)));
            if ($owner) $w->orWhere('state', 'disputed');
        })->count();
    }

    /** Units on their way into each branch, by product: [branch_id => [product_id => units]]. */
    public function inTransit(int $shop): array
    {
        $out = [];
        foreach (DB::table('ra_stock_transfers')->where('ra_shop_id', $shop)->where('status', 'in_transit')
            ->selectRaw('destination_branch_id as b, ra_product_id as p, SUM(quantity) as q')->groupBy('destination_branch_id', 'ra_product_id')->get() as $row) {
            $out[(int) $row->b][(int) $row->p] = (int) $row->q;
        }
        return $out;
    }

    // ---- internals ----------------------------------------------------------

    private function step(User $u, int $id, string $what, callable $fn, bool $source = false, bool $destination = false, bool $windDown = false, array $sourceRoles = ['owner', 'manager']): object
    {
        [$shop, $mine] = $this->actor($u);
        if (!$windDown) $this->requireOn($shop);
        return DB::transaction(function () use ($u, $shop, $mine, $id, $fn, $source, $destination, $sourceRoles) {
            $r = DB::table('ra_stock_requests')->where('ra_shop_id', $shop)->where('id', $id)->lockForUpdate()->first();
            if (!$r) throw new HttpException(404, 'Not found.');
            if ($source && !(in_array($u->ra_role, $sourceRoles, true) && $this->canApprove($u, $mine, (int) $r->source_branch_id))) {
                throw new HttpException(403, 'Only the sending branch can do this.');
            }
            if ($destination && !($u->ra_role === 'owner' || $mine->contains((int) $r->requesting_branch_id))) {
                throw new HttpException(403, 'Only the receiving branch can do this.');
            }
            $fn($r, $shop, $mine);
            return $this->load($shop, $id);
        }, 3);
    }

    private function expect(object $r, array $states): void
    {
        if (!in_array($r->state, $states, true)) throw new HttpException(409, "This request is {$r->state}.");
    }

    private function move(object $r, string $state, User $u, ?string $stamp = null): void
    {
        $stamp ??= $state;
        DB::table('ra_stock_requests')->where('id', $r->id)->update(['state' => $state, $stamp.'_by' => $u->id, $stamp.'_at' => now(), 'updated_at' => now()]);
    }

    private function close(object $r, string $state, User $u, string $reason): void
    {
        DB::table('ra_stock_requests')->where('id', $r->id)->update(['state' => $state, 'closed_by' => $u->id, 'closed_at' => now(),
            'close_reason' => mb_substr(trim($reason), 0, 500), 'updated_at' => now()]);
    }

    /**
     * Q-STK-3: hold the approved quantity at the sending branch now, so sales, online orders and
     * other requests cannot take it before dispatch. Fails if that much is not free.
     */
    private function hold(int $shop, object $r, int $product, int $qty): void
    {
        $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $product)->lockForUpdate()->first();
        if (!$p) throw ValidationException::withMessages(['lines' => 'A product no longer exists.']);
        $stock = $this->stockRow($shop, (int) $r->source_branch_id, $product);
        $online = (int) DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('ra_branch_id', $r->source_branch_id)
            ->where('ra_product_id', $product)->where('status', 'reserved')->lockForUpdate()->sum('quantity');
        $free = (int) $stock->quantity - $online - RaStockRequestHolds::held($shop, (int) $r->source_branch_id, $product, (int) $r->id, true);
        if ($free < $qty) {
            throw ValidationException::withMessages(['approved' => "Only ".max(0, $free)." {$p->name} free at the sending branch. Approve fewer with a reason, or reject."]);
        }
        DB::table('ra_stock_request_holds')->updateOrInsert(['ra_stock_request_id' => $r->id, 'ra_product_id' => $product], [
            'ra_shop_id' => $shop, 'ra_branch_id' => $r->source_branch_id, 'quantity' => $qty, 'status' => 'held', 'released_reason' => null,
            'expires_at' => now()->addDays(max(1, (int) config('ra_stock_requests.hold_days', 7))), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function release(object $r, string $why): void
    {
        DB::table('ra_stock_request_holds')->where('ra_stock_request_id', $r->id)->where('status', 'held')
            ->update(['status' => 'released', 'released_reason' => $why, 'updated_at' => now()]);
    }

    /** Record releases for holds whose time ran out. They already stopped counting at expires_at. */
    public static function expireHolds(): int
    {
        $rows = DB::table('ra_stock_request_holds')->where('status', 'held')->where('expires_at', '<=', now())->get(['id', 'ra_shop_id', 'ra_stock_request_id']);
        foreach ($rows as $h) {
            $n = DB::table('ra_stock_request_holds')->where('id', $h->id)->where('status', 'held')->update(['status' => 'released', 'released_reason' => 'expired', 'updated_at' => now()]);
            if ($n) DB::table('ra_audit_logs')->insert(['ra_shop_id' => $h->ra_shop_id, 'actor_id' => null, 'action' => 'stock.request.hold_expired',
                'details' => json_encode(['request_id' => (int) $h->ra_stock_request_id, 'hold_id' => (int) $h->id]), 'created_at' => now(), 'updated_at' => now()]);
        }

        return $rows->count();
    }

    /** @return list<array{0:object,1:object}> */
    private function transferLines(object $r): array
    {
        $pairs = [];
        foreach (DB::table('ra_stock_request_lines')->where('ra_stock_request_id', $r->id)->whereNotNull('ra_stock_transfer_id')->orderBy('ra_product_id')->lockForUpdate()->get() as $l) {
            $t = DB::table('ra_stock_transfers')->where('id', $l->ra_stock_transfer_id)->where('ra_stock_request_id', $r->id)->lockForUpdate()->first();
            if (!$t || $t->status !== 'in_transit') throw new HttpException(409, 'A transfer for this request is not on its way.');
            $pairs[] = [$l, $t];
        }
        return $pairs;
    }

    private function arrive(int $shop, object $r, object $l, object $t, User $u, int $qty): void
    {
        $stock = $this->stockRow($shop, (int) $r->requesting_branch_id, (int) $l->ra_product_id);
        DB::table('ra_stocks')->where('id', $stock->id)->increment('quantity', $qty, ['updated_at' => now()]);
        $this->movement($shop, (int) $r->requesting_branch_id, (int) $l->ra_product_id, $u, $qty, 'transfer_in');
        if ($t->serials_json) $this->serials($shop, $t, (int) $r->requesting_branch_id, 'in_stock');
        DB::table('ra_stock_transfers')->where('id', $t->id)->update(['status' => 'received', 'received_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stock_request_lines')->where('id', $l->id)->update(['received_qty' => $qty, 'updated_at' => now()]);
    }

    private function serials(int $shop, object $t, int $branch, string $status): void
    {
        foreach ((array) json_decode((string) $t->serials_json, true) as $serial) {
            DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('ra_branch_id', $t->source_branch_id)->where('ra_product_id', $t->ra_product_id)
                ->where('serial', $serial)->where('status', 'in_transit')->update(['ra_branch_id' => $branch, 'status' => $status, 'updated_at' => now()]);
        }
    }

    private function stockRow(int $shop, int $branch, int $product): object
    {
        DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_product_id', $product)->lockForUpdate()->first();
    }

    private function movement(int $shop, int $branch, int $product, User $u, int $change, string $reason): void
    {
        DB::table('ra_stock_movements')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'user_id' => $u->id,
            'quantity_change' => $change, 'reason' => $reason, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function audit(int $shop, User $u, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $u->id, 'action' => $action, 'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Owner marks or unmarks a warehouse. A warehouse can never be the main branch. */
    public function setWarehouse(User $u, int $branch, bool $warehouse): void
    {
        [$shop] = $this->actor($u);
        if ($u->ra_role !== 'owner') throw new HttpException(403, 'Only the shop owner can change this.');
        if ($warehouse && !$this->features($shop)['warehouses']) throw new HttpException(403, 'Warehouse branches are switched off for this shop.');
        DB::transaction(function () use ($u, $shop, $branch, $warehouse) {
            $b = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $branch)->whereNull('deleted_at')->lockForUpdate()->first();
            if (!$b) throw new HttpException(404, 'Not found.');
            $main = (int) DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->value('main_branch_id');
            if ($warehouse && $main === $branch) throw ValidationException::withMessages(['branch' => 'The main branch cannot be a warehouse. Choose another main branch first.']);
            foreach (['ra_frontend_sites', 'ra_storefront_domains'] as $t) {
                if ($warehouse && \Illuminate\Support\Facades\Schema::hasTable($t) && DB::table($t)->where('ra_shop_id', $shop)->where('default_branch_id', $branch)->exists()) {
                    throw ValidationException::withMessages(['branch' => 'A website uses this branch as its default branch. Choose another default first.']);
                }
            }
            DB::table('ra_branches')->where('id', $branch)->update(['is_warehouse' => $warehouse, 'updated_at' => now()]);
            $this->audit($shop, $u, 'stock.warehouse.'.($warehouse ? 'set' : 'unset'), ['branch_id' => $branch]);
        });
    }
}
