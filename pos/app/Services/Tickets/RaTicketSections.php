<?php

namespace App\Services\Tickets;

use App\Models\User;
use App\Services\Till\RaTillExtras;
use App\Support\RaShopFeatures;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Ticket sections (switch ticket-sections): what came with the device, one before-and-after check, money and parts at a glance,
 * links to the other ticket pages, moving a ticket to another branch, and sections each person can reorder and close.
 */
final class RaTicketSections
{
    public const SECTIONS = ['details', 'status', 'money', 'supplied', 'checks', 'job', 'timer', 'comments', 'technician', 'more', 'move', 'history'];
    public const CHECKS = ['Powers on', 'Screen and touch', 'Buttons', 'Charging', 'Battery', 'Speaker and microphone', 'Front camera', 'Back camera', 'Wi-Fi and Bluetooth', 'Phone signal', 'Face or fingerprint unlock', 'Body and glass'];
    public const RESULTS = ['ok' => 'Works', 'fault' => 'Fault', 'na' => 'Can’t check'];
    public const QUICK = ['Charger', 'Cable', 'Case', 'SIM card', 'Memory card', 'Box'];

    /** Records that stay correct when their ticket moves: they describe the device, the quote or how to reach the customer. */
    private const MOVES = ['ra_repair_quote_versions', 'ra_repair_quote_decision_evidence', 'ra_repair_quote_email_dispatches', 'ra_repair_diagnostics', 'ra_repair_intake_conditions', 'ra_repair_booking_lines', 'ra_repair_qc_checks', 'ra_repair_qc_approvals',
        'ra_repair_email_preferences', 'ra_sms_preferences', 'ra_repair_customer_links', 'ra_repair_collection_identity_checks'];

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_repair_supplied') && RaShopFeatures::allows($shop, 'ticket-sections');
    }

    // ---- Before-and-after check ---------------------------------------------------------------------

    /** @return list<string> */
    public static function items(int $shop): array
    {
        return json_decode((string) DB::table('ra_ticket_checklists')->where('ra_shop_id', $shop)->value('items'), true) ?: self::CHECKS;
    }

    public static function saveItems(User $u, string $lines): void
    {
        $items = [];
        foreach (preg_split('/\R/', $lines) as $l) if (($l = trim($l)) !== '') $items[mb_strtolower($l)] ??= $l;
        $items = array_values($items);
        if (count($items) < 1 || count($items) > 30) throw ValidationException::withMessages(['lines' => 'Enter between 1 and 30 checks, one on each line.']);
        foreach ($items as $i) if (mb_strlen($i) > 60) throw ValidationException::withMessages(['lines' => 'Keep each check to 60 letters or fewer.']);
        DB::table('ra_ticket_checklists')->updateOrInsert(['ra_shop_id' => $u->ra_shop_id], ['items' => json_encode($items), 'created_at' => now(), 'updated_at' => now()]);
        RaTicketTools::audit($u, 'ticket_checklist.saved', ['items' => $items]);
    }

    /** The latest check for each phase, or null. */
    public static function checks(int $repair): array
    {
        $out = ['before' => null, 'after' => null];
        foreach (DB::table('ra_repair_checks as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->where('c.ra_repair_id', $repair)->orderBy('c.id')->get(['c.*', 'u.name as by_name']) as $c) {
            $c->results = json_decode($c->results, true) ?: [];
            $c->times = ($out[$c->phase]->times ?? 0) + 1;
            $out[$c->phase] = $c;
        }
        return $out;
    }

    /** Every save is kept. Returns false when nothing changed. */
    public static function saveCheck(User $u, object $ticket, string $phase, array $results, ?string $note): bool
    {
        return DB::transaction(function () use ($u, $ticket, $phase, $results, $note) {
            DB::table('ra_repairs')->where('id', $ticket->id)->lockForUpdate()->first();
            $last = self::checks((int) $ticket->id)[$phase];
            $clean = [];
            // Checks saved earlier are kept, even when the shop has changed its list since.
            foreach (array_unique([...array_keys($last->results ?? []), ...self::items((int) $ticket->ra_shop_id)]) as $i) if (isset(self::RESULTS[$results[md5($i)] ?? ''])) $clean[$i] = $results[md5($i)];
            if (!$clean) throw ValidationException::withMessages(['results' => 'Check at least one thing first.']);
            $note = trim((string) $note) ?: null;
            if ($last && $last->results === $clean && $last->note === $note) return false;
            DB::table('ra_repair_checks')->insert(['ra_shop_id' => $ticket->ra_shop_id, 'ra_repair_id' => $ticket->id, 'phase' => $phase, 'results' => json_encode($clean), 'note' => $note, 'user_id' => $u->id, 'created_at' => now()]);
            $bad = array_keys($clean, 'fault', true);
            RaTicketTools::event($u, $ticket, $ticket->status, ($phase === 'before' ? 'Checked before repair: ' : 'Checked after repair: ').($bad ? 'fault with '.mb_strtolower(implode(', ', $bad)) : 'no faults').'.');
            return true;
        });
    }

    // ---- Money and parts ----------------------------------------------------------------------------

    /** @return array{price: int, paid: int, parts: \Illuminate\Support\Collection, cost: int} */
    public static function money(object $ticket): array
    {
        $parts = DB::table('ra_repair_parts as p')->join('ra_products as d', 'd.id', '=', 'p.ra_product_id')->where('p.ra_repair_id', $ticket->id)->where('p.ra_shop_id', $ticket->ra_shop_id)->orderBy('p.id')->get(['d.name', 'p.quantity', 'p.unit_cost_pence']);
        return ['price' => (int) $ticket->quote_pence, 'paid' => RaTillExtras::repairPaid($ticket), 'parts' => $parts, 'cost' => (int) $parts->sum(fn ($p) => $p->quantity * $p->unit_cost_pence)];
    }

    // ---- Other ticket pages -------------------------------------------------------------------------

    /** Pages that belong to this ticket and this person can open: [name, what it says now, address]. */
    public static function pages(User $u, object $ticket): array
    {
        $boss = in_array($u->ra_role, ['owner', 'manager'], true);
        $tech = $boss || $u->ra_role === 'technician';
        $id = (int) $ticket->id;
        $n = fn (string $table) => Schema::hasTable($table) ? DB::table($table)->where('ra_repair_id', $id)->count() : null;
        $out = [];
        $add = function (bool $can, string $table, string $route, string $name, callable $say) use (&$out, $n, $id) {
            if ($can && ($c = $n($table)) !== null) $out[] = [$name, $say($c), route($route, $id)];
        };
        $add(true, 'ra_repair_parts', 'ra.repair.parts_invoice', 'Parts used', fn ($c) => $c ? $c.' added' : 'None yet');
        $add($boss, 'ra_repair_intake_conditions', 'ra.w102.intake.index', 'Condition when it came in', fn ($c) => $c ? 'Recorded' : 'Not recorded');
        $add(true, 'ra_repair_qc_checks', 'ra.w82.qc.show', 'Quality check and handover', fn ($c) => DB::table('ra_repair_qc_approvals')->where('ra_repair_id', $id)->exists() ? 'Approved' : ($c ? 'Tested, not approved' : 'Not tested'));
        $add($tech && in_array($ticket->status, ['completed', 'collected'], true), 'ra_repair_warranty_claims', 'ra.warranty.claim.show', 'Warranty claim', fn ($c) => $c ? $c.($c === 1 ? ' claim' : ' claims') : 'Start a claim');
        $add($boss, 'ra_repair_storage_positions', 'ra.w106.storage.repair', 'Where it is kept', fn ($c) => $c ? 'On a shelf' : 'Not set');
        $add($boss, 'ra_repair_loaner_checkouts', 'ra.w104.loaner.index', 'Phone lent to the customer', fn ($c) => DB::table('ra_repair_loaner_checkouts')->where('ra_repair_id', $id)->where('status', 'out')->exists() ? 'Out now' : ($c ? 'Returned' : 'None'));
        $add($boss, 'ra_repair_internal_custody', 'ra.w103.custody.index', 'Passed between staff', fn ($c) => $c ? $c.' recorded' : 'None');
        return $out;
    }

    // ---- Moving to another branch -------------------------------------------------------------------

    /** Why this ticket has to stay where it is, or null. */
    public static function stays(object $ticket): ?string
    {
        if (in_array($ticket->status, RaTicketTools::CLOSED, true)) return 'This repair is finished, so it stays with this branch.';
        $has = fn (string $table, ?callable $w = null) => Schema::hasTable($table) && DB::table($table)->where('ra_repair_id', $ticket->id)->when($w, $w)->exists();
        if ($has('ra_repair_parts')) return 'Parts from this branch’s stock have been used on it.';
        foreach (['ra_repair_sale_links', 'ra_repair_invoice_drafts', 'ra_repair_charge_authorizations', 'ra_repair_receipt_reviews', 'ra_repair_issued_invoices', 'ra_repair_invoice_allocations'] as $t) if ($has($t)) return 'It has a payment or an invoice at this branch.';
        if ($has('ra_repair_pay_links', fn ($q) => $q->whereNotIn('status', ['cancelled', 'expired']))) return 'A payment link has been sent for it. Cancel the link first.';
        if ($has('ra_till_extras', fn ($q) => $q->where(fn ($w) => $w->whereNotNull('ra_sale_id')->orWhereNotIn('status', ['open', 'done', 'failed'])))) return 'It has a till sale at this branch.';
        if ($has('ra_repair_loaner_checkouts', fn ($q) => $q->where('status', 'out'))) return 'The customer still has a phone you lent them.';
        if ($has('ra_repair_internal_custody', fn ($q) => $q->where('status', 'pending'))) return 'It is being passed between staff. Finish that first.';
        if ($has('ra_repair_pickup_codes', fn ($q) => $q->where('status', 'active')->where('expires_at', '>', now()))) return 'The customer has a pickup code for this branch.';
        if ($has('ra_signature_requests', fn ($q) => $q->where('status', 'pending')->where('expires_at', '>', now()))) return 'A signature is being taken for it now.';
        return null;
    }

    public static function moveTo(User $u, int $repair, int $from, int $to, string $why): void
    {
        DB::transaction(function () use ($u, $repair, $from, $to, $why) {
            $t = DB::table('ra_repairs')->where('ra_shop_id', $u->ra_shop_id)->where('id', $repair)->lockForUpdate()->first();
            abort_unless($t && (int) $t->ra_branch_id === $from, 409, 'This ticket has already been moved.');
            $names = DB::table('ra_branches')->where('ra_shop_id', $u->ra_shop_id)->whereIn('id', [$from, $to])->where('is_active', true)->pluck('name', 'id');
            if ($to === $from || !isset($names[$to])) throw ValidationException::withMessages(['to' => 'Choose another branch.']);
            if ($no = self::stays($t)) throw ValidationException::withMessages(['to' => $no]);
            $keep = $t->assigned_to && DB::table('ra_branch_user')->where('ra_shop_id', $t->ra_shop_id)->where('ra_branch_id', $to)->where('user_id', $t->assigned_to)->exists();
            DB::table('ra_repairs')->where('id', $repair)->update(['ra_branch_id' => $to, 'assigned_to' => $keep ? $t->assigned_to : null, 'updated_at' => now()]);
            foreach (self::MOVES as $table) if (Schema::hasTable($table)) DB::table($table)->where('ra_shop_id', $t->ra_shop_id)->where('ra_repair_id', $repair)->update(['ra_branch_id' => $to]);
            if (Schema::hasTable('ra_repair_storage_positions')) DB::table('ra_repair_storage_positions')->where('ra_repair_id', $repair)->delete(); // the shelf belongs to the old branch; its history stays
            DB::table('ra_repair_times')->where('ra_repair_id', $repair)->whereNull('stopped_at')->update(['stopped_at' => now()]);
            RaTicketTools::event($u, $t, $t->status, 'Moved from '.($names[$from] ?? 'another branch').' to '.$names[$to].'. '.$why.($t->assigned_to && !$keep ? ' (Technician removed: they don’t work there.)' : ''));
            RaTicketTools::audit($u, 'repair.branch_moved', ['repair_id' => $repair, 'from' => $from, 'to' => $to, 'reason' => $why]);
        }, 3);
    }

    // ---- Order of the sections ----------------------------------------------------------------------

    public static function layout(int $user): array
    {
        $l = json_decode((string) DB::table('ra_ticket_layouts')->where('user_id', $user)->value('sections'), true) ?: [];
        return ['order' => array_values(array_intersect($l['order'] ?? [], self::SECTIONS)), 'closed' => array_values(array_intersect($l['closed'] ?? [], self::SECTIONS))];
    }

    public static function saveLayout(int $user, array $order, array $closed): void
    {
        $clean = fn (array $a) => array_values(array_intersect(array_unique($a), self::SECTIONS));
        DB::table('ra_ticket_layouts')->updateOrInsert(['user_id' => $user], ['sections' => json_encode(['order' => $clean($order), 'closed' => $clean($closed)]), 'created_at' => now(), 'updated_at' => now()]);
    }
}
