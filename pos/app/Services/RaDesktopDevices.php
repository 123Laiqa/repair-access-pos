<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Desktop POS devices, server side (Q-DSK-2, Q-DSK-3).
 *
 * Enrolment: a new till asks for a pairing code and shows it on screen. An owner or a
 * manager of the branch types the code into POS > Devices and approves it. The till
 * then claims its credential once, using the private enrolment secret it was given.
 * The credential is stored only as a hash and can be revoked at any time.
 *
 * Offline window (Q-DSK-2): each check-in grants offline_until = now + the shop's hours
 * (4, 12 or 24; 12 by default). Work recorded offline after that time is refused.
 * A till that is already offline cannot hear about a revoke or Privacy Lock until it
 * reconnects; on reconnect both are checked before anything is accepted.
 *
 * Offline scope (Q-DSK-3): cash sales of untracked catalogue items and basic repair
 * intake. No card payments, refunds, tracked (IMEI) devices or website orders.
 * Every record carries a client UUID; a retry returns the first result and never posts
 * twice. A cash sale that would take stock below zero is held as "needs review" for
 * an owner or manager instead of being merged silently.
 */
class RaDesktopDevices
{
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function enabled(): bool
    {
        return (bool) config('ra_desktop_devices.enabled');
    }

    public function offlineHours(int $shopId): int
    {
        $hours = (int) (DB::table('ra_device_settings')->where('ra_shop_id', $shopId)->value('offline_hours')
            ?: config('ra_desktop_devices.offline_hours_default', 12));
        return in_array($hours, config('ra_desktop_devices.offline_hours_allowed', [4, 12, 24]), true) ? $hours : 12;
    }

    public function setOfflineHours(User $owner, int $hours): void
    {
        abort_unless($owner->ra_role === 'owner', 403, 'Only the shop owner can change the offline window.');
        if (!in_array($hours, config('ra_desktop_devices.offline_hours_allowed', [4, 12, 24]), true)) {
            throw ValidationException::withMessages(['offline_hours' => 'Choose 4, 12 or 24 hours.']);
        }
        DB::table('ra_device_settings')->updateOrInsert(['ra_shop_id' => $owner->ra_shop_id],
            ['offline_hours' => $hours, 'updated_by' => $owner->id, 'updated_at' => now(), 'created_at' => now()]);
        $this->audit((int) $owner->ra_shop_id, $owner->id, 'device.offline_window_changed', ['hours' => $hours]);
    }

    /** A new till asks to be enrolled. Returns the code to show and the secret to keep. */
    public function enrol(string $name, ?string $platform): array
    {
        $code = '';
        for ($i = 0; $i < 8; $i++) $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        $secret = 'raenrol_'.rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
        $expires = now()->addMinutes((int) config('ra_desktop_devices.pairing_minutes', 15));
        $id = DB::table('ra_devices')->insertGetId(['kind' => 'desktop', 'name' => mb_substr(trim($name), 0, 80),
            'platform' => $platform !== null ? mb_substr(trim($platform), 0, 40) : null, 'status' => 'pending',
            'pairing_code_hash' => $this->codeHash($code), 'enrol_secret_hash' => hash('sha256', $secret),
            'pairing_expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);
        return ['device_id' => $id, 'pairing_code' => substr($code, 0, 4).'-'.substr($code, 4), 'enrol_secret' => $secret,
            'expires_at' => $expires->toIso8601String()];
    }

    public function approve(User $approver, string $code, int $branchId): object
    {
        abort_unless(\App\Services\RaCustomerHandover::nativeAllowed($approver) && in_array($approver->ra_role, ['owner', 'manager'], true), 403);
        $shopId = (int) $approver->ra_shop_id;
        $this->assertBranch($approver, $branchId);
        $approved = DB::transaction(function () use ($approver, $code, $branchId, $shopId) {
            $device = DB::table('ra_devices')->where('pairing_code_hash', $this->codeHash($code))->where('status', 'pending')
                ->lockForUpdate()->first();
            if (!$device || now()->greaterThan($device->pairing_expires_at)) return null;
            DB::table('ra_devices')->where('id', $device->id)->update(['ra_shop_id' => $shopId, 'ra_branch_id' => $branchId,
                'status' => 'active', 'pairing_code_hash' => null, 'approved_by' => $approver->id, 'approved_at' => now(), 'updated_at' => now()]);
            $this->audit($shopId, $approver->id, 'device.approved', ['device_id' => $device->id, 'branch_id' => $branchId]);
            return DB::table('ra_devices')->find($device->id);
        });
        if (!$approved) {
            $this->audit($shopId, $approver->id, 'device.pairing_failed', []);
            throw ValidationException::withMessages(['pairing_code' => 'That code is not valid or has expired. Ask the till for a new code.']);
        }
        return $approved;
    }

    /** The till collects its credential once, after approval. */
    public function claim(string $secret): array
    {
        return DB::transaction(function () use ($secret) {
            $device = DB::table('ra_devices')->where('enrol_secret_hash', hash('sha256', $secret))->lockForUpdate()->first();
            if (!$device) return ['status' => 'unknown'];
            if ($device->status === 'pending') {
                if (now()->greaterThan($device->pairing_expires_at)) {
                    DB::table('ra_devices')->where('id', $device->id)->update(['status' => 'expired', 'pairing_code_hash' => null, 'enrol_secret_hash' => null, 'updated_at' => now()]);
                    return ['status' => 'expired'];
                }
                return ['status' => 'pending'];
            }
            if ($device->status !== 'active' || $device->token_issued) return ['status' => $device->status];
            $token = 'radev_'.rtrim(strtr(base64_encode(random_bytes(36)), '+/', '-_'), '=');
            DB::table('ra_devices')->where('id', $device->id)->update(['token_hash' => hash('sha256', $token), 'token_issued' => true,
                'enrol_secret_hash' => null, 'updated_at' => now()]);
            $this->audit((int) $device->ra_shop_id, null, 'device.credential_issued', ['device_id' => $device->id]);
            return ['status' => 'active', 'device_token' => $token, 'device_id' => (int) $device->id];
        });
    }

    public function authenticate(?string $bearer): ?object
    {
        if (!is_string($bearer) || !preg_match('/^radev_[A-Za-z0-9_-]{48}$/D', $bearer)) return null;
        return DB::table('ra_devices')->where('token_hash', hash('sha256', $bearer))->first();
    }

    /**
     * Revoke, shop and Privacy Lock checks. Returns [http status, body] when the till must stop.
     */
    public function blocked(object $device): ?array
    {
        if ($device->status === 'revoked') return [401, ['error' => 'revoked', 'message' => 'This till has been removed from the shop. Ask the owner to enrol it again.']];
        if ($device->status !== 'active') return [401, ['error' => 'not_active']];
        if (!DB::table('ra_shops')->where('id', $device->ra_shop_id)->where('status', 'approved')->exists()) return [403, ['error' => 'shop_unavailable']];
        if (!DB::table('ra_branches')->where('id', $device->ra_branch_id)->where('ra_shop_id', $device->ra_shop_id)->where('is_active', true)->exists()) return [403, ['error' => 'branch_unavailable']];
        if (RaPrivacyLock::active((int) $device->ra_shop_id)) return [423, ['error' => 'locked', 'message' => 'POS unavailable.']];
        return null;
    }

    /** A successful check-in renews the offline window. */
    public function checkIn(object $device): array
    {
        $hours = $this->offlineHours((int) $device->ra_shop_id);
        $until = now()->addHours($hours);
        DB::table('ra_devices')->where('id', $device->id)->update(['last_seen_at' => now(), 'offline_until' => $until, 'updated_at' => now()]);
        $branch = DB::table('ra_branches')->where('id', $device->ra_branch_id)->value('name');
        return ['device_id' => (int) $device->id, 'name' => $device->name, 'shop_id' => (int) $device->ra_shop_id,
            'branch_id' => (int) $device->ra_branch_id, 'branch_name' => $branch, 'offline_hours' => $hours,
            'offline_until' => $until->toIso8601String(), 'server_time' => now()->toIso8601String(),
            // A trader pausing an invited shop's till stops new offline cash sales from the next check-in.
            // Sales already taken offline still sync, so no record is lost.
            'offline_scope' => RaTradeInvites::posPaused((int) $device->ra_shop_id) ? ['repair_intake'] : ['cash_sale', 'repair_intake'],
            'counter_sales_paused' => RaTradeInvites::posPaused((int) $device->ra_shop_id),
            'computer' => \App\Services\Computers\Computers::forApp($device),
            'staff' => $this->pinRoster($device),
            'pending_review' => DB::table('ra_device_outbox')->where('ra_device_id', $device->id)->where('status', 'needs_review')->count()];
    }

    /** The minimum the till needs to sell and book offline: no customer records. */
    public function catalogue(object $device): array
    {
        $stock = DB::table('ra_stocks')->where('ra_shop_id', $device->ra_shop_id)->where('ra_branch_id', $device->ra_branch_id)->pluck('quantity', 'ra_product_id');
        $products = DB::table('ra_products')->where('ra_shop_id', $device->ra_shop_id)->where('is_active', true)->orderBy('name')
            ->get(['id', 'name', 'sku', 'barcode', 'price_pence', 'vat_bps', 'serialized'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'name' => $p->name, 'sku' => $p->sku, 'barcode' => $p->barcode,
                'price_pence' => (int) $p->price_pence, 'vat_bps' => (int) $p->vat_bps,
                'offline_sellable' => !$p->serialized, 'branch_quantity' => (int) ($stock[$p->id] ?? 0)])->all();
        return ['generated_at' => now()->toIso8601String(), 'products' => $products];
    }

    /** @param array<int, array> $records */
    public function sync(object $device, array $records): array
    {
        // The window that applied while the till was offline is the one granted at its last check-in.
        $windowEnd = $device->offline_until ? \Illuminate\Support\Carbon::parse($device->offline_until) : null;
        $results = [];
        foreach ($records as $record) $results[] = $this->syncOne($device, $windowEnd, $record);
        return $results;
    }

    private function syncOne(object $device, $windowEnd, array $record): array
    {
        $uuid = strtolower((string) ($record['client_uuid'] ?? ''));
        $kind = (string) ($record['kind'] ?? '');
        $payload = is_array($record['payload'] ?? null) ? $record['payload'] : [];
        $hash = hash('sha256', json_encode([$kind, $record['created_offline_at'] ?? null, $payload], JSON_UNESCAPED_SLASHES));
        if (!Str::isUuid($uuid)) return ['client_uuid' => $uuid, 'status' => 'rejected', 'message' => 'Each record needs a client UUID.'];

        return DB::transaction(function () use ($device, $windowEnd, $uuid, $kind, $payload, $hash, $record) {
            $prior = DB::table('ra_device_outbox')->where('ra_device_id', $device->id)->where('client_uuid', $uuid)->lockForUpdate()->first();
            if ($prior) {
                if (!hash_equals($prior->payload_hash, $hash)) return ['client_uuid' => $uuid, 'status' => 'conflict', 'message' => 'This record was already sent with different details.'];
                return $this->result($prior) + ['replayed' => true];
            }
            $base = ['ra_shop_id' => $device->ra_shop_id, 'ra_branch_id' => $device->ra_branch_id, 'ra_device_id' => $device->id,
                'client_uuid' => $uuid, 'kind' => mb_substr($kind, 0, 24), 'payload_hash' => $hash,
                'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES), 'created_at' => now(), 'updated_at' => now()];
            try {
                $at = \Illuminate\Support\Carbon::parse((string) ($record['created_offline_at'] ?? ''));
            } catch (\Throwable $e) {
                $at = null;
            }
            $base['created_offline_at'] = $at ?? now();
            $problem = null;
            if (!$at) $problem = 'The record has no valid time.';
            elseif ($at->greaterThan(now()->addMinutes(5))) $problem = 'The record is dated in the future. Check the till clock.';
            elseif ($device->approved_at && $at->lessThan(\Illuminate\Support\Carbon::parse($device->approved_at))) $problem = 'The record is older than this till’s enrolment.';
            elseif (!$windowEnd || $at->greaterThan($windowEnd)) $problem = 'Recorded after the till’s offline window ended. It was not accepted.';
            elseif (!in_array($kind, ['cash_sale', 'repair_intake'], true)) $problem = 'Only cash sales and repair intake can be recorded offline.';
            if ($problem === null) {
                try {
                    $staff = $this->staff($device, (int) ($payload['staff_user_id'] ?? 0));
                    if ($kind === 'cash_sale') return $this->result($this->cashSale($device, $staff, $payload, $base));
                    return $this->result($this->repairIntake($device, $staff, $payload, $base));
                } catch (ValidationException $e) {
                    $problem = collect($e->errors())->flatten()->first();
                }
            }
            $id = DB::table('ra_device_outbox')->insertGetId($base + ['status' => 'rejected', 'message' => mb_substr((string) $problem, 0, 500)]);
            return $this->result(DB::table('ra_device_outbox')->find($id));
        });
    }

    private function result(object $row): array
    {
        return array_filter(['client_uuid' => $row->client_uuid, 'status' => $row->status, 'message' => $row->message,
            'sale_id' => $row->ra_sale_id ? (int) $row->ra_sale_id : null, 'repair_id' => $row->ra_repair_id ? (int) $row->ra_repair_id : null],
            fn ($v) => $v !== null);
    }

    private function staff(object $device, int $userId): User
    {
        $user = User::where('id', $userId)->where('ra_shop_id', $device->ra_shop_id)->where('ra_status', 'active')
            ->whereIn('ra_role', ['owner', 'manager', 'cashier'])->first();
        $assigned = $user && ($user->ra_role === 'owner' || DB::table('ra_branch_user')->where('ra_shop_id', $device->ra_shop_id)
            ->where('ra_branch_id', $device->ra_branch_id)->where('user_id', $user->id)->exists());
        if (!$assigned || !\App\Services\RaCustomerHandover::nativeAllowed($user)) throw ValidationException::withMessages(['staff_user_id' => 'The member of staff is not active at this branch.']);
        return $user;
    }

    private function cashSale(object $device, User $staff, array $payload, array $base): object
    {
        $items = is_array($payload['items'] ?? null) ? array_values($payload['items']) : [];
        if (!$items || count($items) > 50) throw ValidationException::withMessages(['items' => 'A sale needs 1 to 50 items.']);
        $clean = [];
        foreach ($items as $item) {
            $pid = (int) ($item['product_id'] ?? 0); $qty = (int) ($item['quantity'] ?? 0); $unit = $item['unit_pence'] ?? null;
            if ($pid < 1 || $qty < 1 || $qty > 100 || !is_int($unit) || $unit < 0 || $unit > 99999999) throw ValidationException::withMessages(['items' => 'Each item needs a product, a quantity from 1 to 100 and the price charged.']);
            if (isset($clean[$pid])) throw ValidationException::withMessages(['items' => 'Each product must appear once in an offline sale.']);
            $clean[$pid] = ['product_id' => $pid, 'quantity' => $qty, 'unit_pence' => $unit, 'serial' => ''];
        }
        $products = DB::table('ra_products')->where('ra_shop_id', $device->ra_shop_id)->whereIn('id', array_keys($clean))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($products->count() !== count($clean)) throw ValidationException::withMessages(['items' => 'One or more products are not in this shop.']);
        foreach ($products as $p) if ($p->serialized) throw ValidationException::withMessages(['items' => 'Tracked devices (IMEI) cannot be sold offline.']);
        $customerId = isset($payload['customer_id']) ? (int) $payload['customer_id'] : null;
        if ($customerId && !DB::table('ra_customers')->where('ra_shop_id', $device->ra_shop_id)->where('id', $customerId)->exists()) $customerId = null;
        $base['payload'] = json_encode(['staff_user_id' => $staff->id, 'customer_id' => $customerId, 'items' => array_values($clean),
            'tendered_pence' => $payload['tendered_pence'] ?? null], JSON_UNESCAPED_SLASHES);
        $short = $this->shortfall($device, $clean);
        if ($short) {
            $id = DB::table('ra_device_outbox')->insertGetId($base + ['status' => 'needs_review', 'message' => 'Not enough stock recorded: '.$short.' Held for an owner or manager to review.']);
            $this->audit((int) $device->ra_shop_id, $staff->id, 'device.sale_needs_review', ['device_id' => $device->id, 'outbox_id' => $id]);
            return DB::table('ra_device_outbox')->find($id);
        }
        $id = DB::table('ra_device_outbox')->insertGetId($base + ['status' => 'posted']);
        $sale = $this->postSale($device, $staff, $id, false);
        DB::table('ra_device_outbox')->where('id', $id)->update(['ra_sale_id' => $sale['id'], 'message' => $sale['note'], 'updated_at' => now()]);
        return DB::table('ra_device_outbox')->find($id);
    }

    private function shortfall(object $device, array $clean): ?string
    {
        $parts = [];
        foreach ($clean as $pid => $line) {
            $qty = (int) DB::table('ra_stocks')->where('ra_shop_id', $device->ra_shop_id)->where('ra_branch_id', $device->ra_branch_id)->where('ra_product_id', $pid)->lockForUpdate()->value('quantity');
            $held = (int) DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $device->ra_shop_id)->where('ra_branch_id', $device->ra_branch_id)
                ->where('ra_product_id', $pid)->where('status', 'reserved')->sum('quantity') + \App\Support\RaStockRequestHolds::held((int) $device->ra_shop_id, (int) $device->ra_branch_id, $pid);
            if ($qty - $held < $line['quantity']) {
                $name = DB::table('ra_products')->where('id', $pid)->value('name');
                $parts[] = $name.' — sold '.$line['quantity'].', '.max(0, $qty - $held).' available.';
            }
        }
        return $parts ? implode(' ', $parts) : null;
    }

    /** Posts one held or fresh offline cash sale. With $force, stock stops at zero and the shortfall is audited. */
    private function postSale(object $device, User $staff, int $outboxId, bool $force): array
    {
        $row = DB::table('ra_device_outbox')->find($outboxId);
        $data = json_decode($row->payload, true);
        $items = $data['items'];
        $products = DB::table('ra_products')->where('ra_shop_id', $device->ra_shop_id)->whereIn('id', array_column($items, 'product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $changed = [];
        foreach ($items as $item) {
            $p = $products[$item['product_id']];
            if ((int) $p->price_pence !== $item['unit_pence']) $changed[] = $p->name;
            $p->price_pence = $item['unit_pence']; // record the price the customer actually paid
        }
        $priced = app(\App\Http\Controllers\RaOperationsController::class)->priceStripeCart((int) $device->ra_shop_id, (int) $device->ra_branch_id, $items, $products);
        $total = $priced['total']; $vat = $priced['vat'];
        if ($total <= 0) throw ValidationException::withMessages(['items' => 'A sale must have a positive total.']);
        $tendered = is_int($data['tendered_pence'] ?? null) && $data['tendered_pence'] >= $total ? $data['tendered_pence'] : $total;
        $saleId = DB::table('ra_sales')->insertGetId(['ra_shop_id' => $device->ra_shop_id, 'ra_branch_id' => $device->ra_branch_id,
            'ra_customer_id' => $data['customer_id'] ?? null, 'user_id' => $staff->id, 'subtotal_pence' => $total - $vat, 'vat_pence' => $vat,
            'total_pence' => $total, 'paid_pence' => $total, 'tendered_pence' => $tendered, 'change_pence' => $tendered - $total,
            'payment_method' => 'cash', 'status' => 'completed', 'created_at' => $row->created_offline_at, 'updated_at' => now()]);
        DB::table('ra_payments')->insert(['ra_sale_id' => $saleId, 'method' => 'cash', 'amount_pence' => $total, 'created_at' => $row->created_offline_at, 'updated_at' => now()]);
        $shortfalls = [];
        foreach ($priced['lines'] as $line) {
            $p = $line['product'];
            DB::table('ra_sale_lines')->insert(['ra_sale_id' => $saleId, 'ra_product_id' => $p->id, 'ra_serial_unit_id' => null,
                'product_name' => $p->name, 'sku' => $p->sku, 'quantity' => $line['qty'], 'unit_pence' => $p->price_pence,
                'line_pence' => $line['line'], 'vat_bps' => $line['rate'], 'vat_pence' => $line['vat'], 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_stocks')->insertOrIgnore(['ra_shop_id' => $device->ra_shop_id, 'ra_branch_id' => $device->ra_branch_id, 'ra_product_id' => $p->id, 'quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $stock = DB::table('ra_stocks')->where('ra_shop_id', $device->ra_shop_id)->where('ra_branch_id', $device->ra_branch_id)->where('ra_product_id', $p->id)->lockForUpdate()->first();
            $take = $force ? min($line['qty'], (int) $stock->quantity) : $line['qty'];
            if ($take < $line['qty']) $shortfalls[] = ['product_id' => (int) $p->id, 'sold' => $line['qty'], 'deducted' => $take];
            if ($take > 0) DB::table('ra_stocks')->where('id', $stock->id)->decrement('quantity', $take, ['updated_at' => now()]);
            DB::table('ra_stock_movements')->insert(['ra_shop_id' => $device->ra_shop_id, 'ra_branch_id' => $device->ra_branch_id,
                'ra_product_id' => $p->id, 'ra_sale_id' => $saleId, 'user_id' => $staff->id, 'quantity_change' => -$take, 'reason' => 'sale',
                'serial' => null, 'created_at' => now(), 'updated_at' => now()]);
        }
        \App\Support\RaRetailCashLedger::recordSale((int) $device->ra_shop_id, $saleId, $staff->id);
        app(RaRetailDocuments::class)->recordSale((int) $device->ra_shop_id, $saleId);
        $this->audit((int) $device->ra_shop_id, $staff->id, 'sale.completed', ['sale_id' => $saleId, 'total_pence' => $total,
            'source' => 'desktop_offline', 'device_id' => $device->id, 'outbox_id' => $outboxId] + ($shortfalls ? ['stock_shortfall' => $shortfalls] : []));
        $note = $changed ? 'Posted at the price charged offline; the current price differs for: '.implode(', ', $changed).'.' : null;
        return ['id' => $saleId, 'note' => $note];
    }

    private function repairIntake(object $device, User $staff, array $payload, array $base): object
    {
        $v = validator($payload, [
            'customer_id' => 'nullable|integer|min:1', 'customer.name' => 'required_without:customer_id|nullable|string|max:120',
            'customer.phone' => 'required_without:customer_id|nullable|string|max:40', 'device_brand' => 'required|string|max:100',
            'device_model' => 'required|string|max:130', 'imei_serial' => 'nullable|string|max:120', 'fault' => 'required|string|max:3000',
            'quote_pence' => 'required|integer|min:0|max:99999999',
        ]);
        if ($v->fails()) throw ValidationException::withMessages(['payload' => 'Repair intake: '.$v->errors()->first()]);
        $customerId = isset($payload['customer_id']) ? (int) $payload['customer_id'] : null;
        if ($customerId && !DB::table('ra_customers')->where('ra_shop_id', $device->ra_shop_id)->where('id', $customerId)->exists()) {
            throw ValidationException::withMessages(['customer_id' => 'Customer not found in this shop.']);
        }
        // A customer first met offline is always a new record: offline work never edits an existing one.
        if (!$customerId) $customerId = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $device->ra_shop_id,
            'name' => trim($payload['customer']['name']), 'phone' => trim($payload['customer']['phone']), 'created_at' => now(), 'updated_at' => now()]);
        $repairId = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $device->ra_shop_id, 'ra_branch_id' => $device->ra_branch_id,
            'ra_customer_id' => $customerId, 'created_by' => $staff->id, 'device_brand' => $payload['device_brand'],
            'device_model' => $payload['device_model'], 'imei_serial' => $payload['imei_serial'] ?? null, 'fault' => $payload['fault'],
            'quote_pence' => (int) $payload['quote_pence'], 'status' => 'pending', 'created_at' => $base['created_offline_at'], 'updated_at' => now()]);
        DB::table('ra_repair_events')->insert(['ra_repair_id' => $repairId, 'user_id' => $staff->id, 'old_status' => null, 'new_status' => 'pending',
            'note' => 'Ticket created offline on till "'.$device->name.'"', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('ra_device_outbox')->insertGetId($base + ['status' => 'posted', 'ra_repair_id' => $repairId]);
        $this->audit((int) $device->ra_shop_id, $staff->id, 'repair.created', ['repair_id' => $repairId, 'source' => 'desktop_offline', 'device_id' => $device->id]);
        return DB::table('ra_device_outbox')->find($id);
    }

    public function review(User $reviewer, int $outboxId, string $action, string $note): object
    {
        abort_unless(in_array($reviewer->ra_role, ['owner', 'manager'], true), 403);
        return DB::transaction(function () use ($reviewer, $outboxId, $action, $note) {
            $row = DB::table('ra_device_outbox')->where('id', $outboxId)->where('ra_shop_id', $reviewer->ra_shop_id)->lockForUpdate()->first();
            abort_unless($row, 404);
            $this->assertBranch($reviewer, (int) $row->ra_branch_id);
            if ($row->status !== 'needs_review') throw ValidationException::withMessages(['action' => 'This record has already been reviewed.']);
            if ($blocked = RaPrivacyLock::active((int) $row->ra_shop_id)) abort(423);
            $device = DB::table('ra_devices')->find($row->ra_device_id);
            if ($action === 'post') {
                $staff = User::find(json_decode($row->payload, true)['staff_user_id']) ?? $reviewer;
                $sale = $this->postSale($device, $staff, (int) $row->id, true);
                DB::table('ra_device_outbox')->where('id', $row->id)->update(['status' => 'posted', 'ra_sale_id' => $sale['id'],
                    'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note, 'updated_at' => now()]);
            } else {
                DB::table('ra_device_outbox')->where('id', $row->id)->update(['status' => 'resolved', 'reviewed_by' => $reviewer->id,
                    'reviewed_at' => now(), 'review_note' => $note, 'updated_at' => now()]);
            }
            $this->audit((int) $row->ra_shop_id, $reviewer->id, 'device.outbox_reviewed', ['outbox_id' => $row->id, 'action' => $action]);
            return DB::table('ra_device_outbox')->find($row->id);
        });
    }

    public function revoke(User $actor, int $deviceId, string $reason): void
    {
        abort_unless(in_array($actor->ra_role, ['owner', 'manager'], true), 403);
        $device = DB::table('ra_devices')->where('id', $deviceId)->where('ra_shop_id', $actor->ra_shop_id)->where('status', 'active')->first();
        abort_unless($device, 404);
        $this->assertBranch($actor, (int) $device->ra_branch_id);
        // The credential hash is kept so the till is told it was removed; blocked() refuses it for good.
        DB::table('ra_devices')->where('id', $device->id)->update(['status' => 'revoked', 'revoked_by' => $actor->id,
            'revoked_at' => now(), 'revoke_reason' => mb_substr($reason, 0, 200), 'updated_at' => now()]);
        $this->audit((int) $actor->ra_shop_id, $actor->id, 'device.revoked', ['device_id' => $device->id]);
    }

    // ---- Q-DSK-4: offline till PINs ---------------------------------------------------

    /** Whether a six-digit PIN is too easy to guess (one repeated digit, or a straight run up or down). */
    public static function weakPin(string $pin): bool
    {
        if (count(array_unique(str_split($pin))) === 1) return true;
        return str_contains('0123456789', $pin) || str_contains('9876543210', $pin);
    }

    /** A member of staff sets or changes their own PIN while signed in online. Needs the current password. */
    public function setPin(User $user, string $pin, string $password, ?array $roles = null): void
    {
        abort_unless(\App\Services\RaCustomerHandover::nativeAllowed($user) && $user->ra_shop_id && $user->ra_status === 'active' && in_array($user->ra_role, $roles ?? config('ra_desktop_devices.pin_roles'), true), 403);
        if (!\Illuminate\Support\Facades\Hash::check($password, (string) $user->password)) {
            throw ValidationException::withMessages(['password' => 'Your password is not correct.']);
        }
        if (!preg_match('/^[0-9]{6}$/D', $pin)) throw ValidationException::withMessages(['pin' => 'The PIN must be exactly six digits.']);
        if (self::weakPin($pin)) throw ValidationException::withMessages(['pin' => 'Choose a PIN that is harder to guess (not one repeated digit or a straight run).']);
        $iterations = (int) config('ra_desktop_devices.pin_iterations', 210000);
        $salt = bin2hex(random_bytes(16));
        $verifier = hash_pbkdf2('sha256', $pin, hex2bin($salt), $iterations, 64);
        DB::transaction(function () use ($user,$password,$roles,$salt,$iterations,$verifier) {
            // Serialize with owner handover arming and recheck credentials after the slow hash calculation.
            $fresh=User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless(\App\Services\RaCustomerHandover::nativeAllowed($fresh) && $fresh->ra_shop_id && $fresh->ra_status === 'active'
                && in_array($fresh->ra_role,$roles ?? config('ra_desktop_devices.pin_roles'),true),403);
            if (!\Illuminate\Support\Facades\Hash::check($password,(string)$fresh->password)) throw ValidationException::withMessages(['password'=>'Your password is not correct.']);
            $prior=DB::table('ra_till_pins')->where('user_id',$fresh->id)->first();
            DB::table('ra_till_pins')->updateOrInsert(['user_id'=>$fresh->id],['ra_shop_id'=>$fresh->ra_shop_id,'salt'=>$salt,
                'iterations'=>$iterations,'verifier'=>$verifier,'version'=>$prior ? $prior->version+1 : 1,'set_at'=>now(),
                'updated_at'=>now(),'created_at'=>$prior->created_at ?? now()]);
            $this->audit((int)$fresh->ra_shop_id,$fresh->id,$prior ? 'till_pin.changed' : 'till_pin.set',['user_id'=>$fresh->id]);
        },3);
    }

    /** An owner, or a manager of a shared branch, clears someone's PIN (forgotten, or the person has left). */
    public function clearPin(User $actor, int $userId): void
    {
        abort_unless(in_array($actor->ra_role, ['owner', 'manager'], true), 403);
        $target = User::where('id', $userId)->where('ra_shop_id', $actor->ra_shop_id)->first();
        abort_unless($target, 404);
        if ($actor->ra_role !== 'owner' && $actor->id !== $target->id) {
            abort_if($target->ra_role === 'owner', 403);
            $mine = DB::table('ra_branch_user')->where('user_id', $actor->id)->where('ra_shop_id', $actor->ra_shop_id)->pluck('ra_branch_id');
            abort_unless(DB::table('ra_branch_user')->where('user_id', $target->id)->whereIn('ra_branch_id', $mine)->exists(), 403);
        }
        DB::table('ra_till_pins')->where('user_id', $target->id)->delete();
        $this->audit((int) $actor->ra_shop_id, $actor->id, 'till_pin.cleared', ['user_id' => $target->id]);
    }

    public function hasPin(User $user): ?object
    {
        return DB::table('ra_till_pins')->where('user_id', $user->id)->first(['version', 'set_at']);
    }

    /** Staff of a set of branches, with whether each has a PIN, for POS > Desktop tills. */
    public function pinStatus(int $shopId, array $branchIds, bool $owner): array
    {
        $q = User::where('ra_shop_id', $shopId)->where('ra_status', 'active')->whereIn('ra_role', config('ra_desktop_devices.pin_roles'));
        if (!$owner) $q->where(fn ($w) => $w->whereIn('id', DB::table('ra_branch_user')->where('ra_shop_id', $shopId)->whereIn('ra_branch_id', $branchIds ?: [0])->select('user_id')));
        $pins = DB::table('ra_till_pins')->where('ra_shop_id', $shopId)->pluck('set_at', 'user_id');
        return $q->orderBy('name')->limit(200)->get(['id', 'name', 'ra_role'])
            ->map(fn ($u) => (object) ['id' => (int) $u->id, 'name' => $u->name, 'role' => $u->ra_role, 'pin_set_at' => $pins[$u->id] ?? null])->all();
    }

    /**
     * Who may sign in on this till offline: active staff of its branch (or the owner) who have set a PIN.
     * The till keeps this list inside its encrypted state and checks the PIN locally.
     */
    public function pinRoster(object $device): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('ra_till_pins')) return [];
        $q=DB::table('ra_till_pins as p')->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('p.ra_shop_id', $device->ra_shop_id)->where('u.ra_shop_id', $device->ra_shop_id)->where('u.ra_status', 'active')
            ->whereIn('u.ra_role', config('ra_desktop_devices.pin_roles'))
            ->where(fn ($w) => $w->where('u.ra_role', 'owner')->orWhereExists(fn ($s) => $s->selectRaw('1')->from('ra_branch_user as bu')
                ->whereColumn('bu.user_id', 'u.id')->where('bu.ra_shop_id', $device->ra_shop_id)->where('bu.ra_branch_id', $device->ra_branch_id)))
            ->orderBy('u.name')->limit(200);
        if (RaCustomerHandover::installed()) $q->whereNotExists(fn ($h) => $h->selectRaw('1')->from(RaCustomerHandover::TABLE.' as h')
            ->whereColumn('h.user_id','u.id')->where(fn($w)=>$w->where('h.state','!=','enrolled')->orWhereNull('u.mfa_enabled_at')->orWhereNull('u.mfa_secret')));
        return $q->get(['u.id', 'u.name', 'u.ra_role', 'u.ra_shop_id', 'p.salt', 'p.iterations', 'p.verifier', 'p.version'])
            ->reject(fn ($r) => \App\Services\Staff\RaStaffRoles::blocks((new User)->forceFill(['id' => $r->id, 'ra_role' => $r->ra_role, 'ra_shop_id' => $r->ra_shop_id]), '/pos/checkout'))->values()
            ->map(fn ($r) => ['user_id' => (int) $r->id, 'name' => $r->name, 'role' => $r->ra_role, 'salt' => $r->salt,
                'iterations' => (int) $r->iterations, 'verifier' => $r->verifier, 'version' => (int) $r->version])->all();
    }

    public function assertBranch(User $user, int $branchId): void
    {
        $q = DB::table('ra_branches')->where('id', $branchId)->where('ra_shop_id', $user->ra_shop_id)->where('is_active', true);
        if ($user->ra_role !== 'owner') {
            $q->whereExists(fn ($s) => $s->selectRaw('1')->from('ra_branch_user')->whereColumn('ra_branch_user.ra_branch_id', 'ra_branches.id')
                ->where('ra_branch_user.user_id', $user->id)->where('ra_branch_user.ra_shop_id', $user->ra_shop_id));
        }
        abort_unless($q->exists(), 403, 'Branch is unavailable or not assigned to you.');
    }

    private function codeHash(string $code): string
    {
        $normal = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        return hash_hmac('sha256', $normal, (string) config('app.key'));
    }

    private function audit(int $shopId, ?int $actorId, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shopId ?: null, 'actor_id' => $actorId, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
