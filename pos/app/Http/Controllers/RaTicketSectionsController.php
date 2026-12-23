<?php

namespace App\Http\Controllers;

use App\Services\RaGiftCards;
use App\Services\Tickets\RaTicketSections as S;
use App\Services\Tickets\RaTicketTools as T;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** What came with the device, the before-and-after check, moving a ticket and the order of its sections. */
class RaTicketSectionsController extends Controller
{
    private const ALL = ['owner', 'manager', 'cashier', 'technician'];

    public function __construct(private RaGiftCards $access) {}

    private function actor(Request $r, array $roles = self::ALL): array
    {
        [$shop, $ids] = $this->access->actor($r->user(), $roles);
        abort_unless(S::enabled($shop), 403, 'Ticket sections are switched off for this shop.');
        return [$shop, $ids->all()];
    }

    /** Their branches, and only their own jobs for technicians. */
    private function ticket(Request $r, int $id, array $roles = self::ALL): object
    {
        [$shop, $branches] = $this->actor($r, $roles);
        return DB::table('ra_repairs')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('id', $id)
            ->when($r->user()->ra_role === 'technician', fn ($q) => $q->where('assigned_to', $r->user()->id))->first() ?? abort(404);
    }

    private function to(object $t, string $section, string $message)
    {
        return redirect()->to(route('ra.repairs.show', \App\Support\RaRepairSlug::key($t->id)).'#'.$section)->with('message', $message);
    }

    public function layout(Request $r)
    {
        $this->actor($r);
        $d = $r->validate(['order' => 'present|array|max:30', 'order.*' => 'string|max:20', 'closed' => 'present|array|max:30', 'closed.*' => 'string|max:20']);
        S::saveLayout((int) $r->user()->id, $d['order'], $d['closed']);
        return response()->json(['ok' => true]);
    }

    public function checklist(Request $r)
    {
        $this->actor($r, ['owner', 'manager']);
        S::saveItems($r->user(), $r->validate(['lines' => 'required|string|max:3000'])['lines']);
        return back()->with('message', 'Your checklist is saved. It is used on every ticket.');
    }

    public function addSupplied(Request $r, int $repair)
    {
        $t = $this->ticket($r, $repair);
        $d = $r->validate(['name' => 'required|string|max:80', 'quantity' => 'nullable|integer|min:1|max:99', 'note' => 'nullable|string|max:200'], ['name.required' => 'Say what they left.']);
        abort_if(in_array($t->status, ['collected', 'cancelled'], true), 409, 'This ticket is closed.');
        abort_if(DB::table('ra_repair_supplied')->where('ra_repair_id', $repair)->count() >= 40, 422, 'You can list up to 40 things on a ticket.');
        DB::table('ra_repair_supplied')->insert(['ra_shop_id' => $t->ra_shop_id, 'ra_repair_id' => $repair, 'name' => trim($d['name']), 'quantity' => $d['quantity'] ?? 1, 'note' => trim((string) ($d['note'] ?? '')) ?: null, 'user_id' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        return $this->to($t, 'supplied', 'Added.');
    }

    /** Given back, not given back after all, or added by mistake. */
    public function supplied(Request $r, int $repair, int $item)
    {
        $t = $this->ticket($r, $repair);
        $do = $r->validate(['do' => 'required|in:back,undo,remove'])['do'];
        $row = DB::table('ra_repair_supplied')->where('ra_repair_id', $repair)->where('id', $item)->first() ?? abort(404);
        if ($do === 'remove') {
            abort_if($row->returned_at !== null, 409, 'This was already given back, so it stays on the record.');
            DB::table('ra_repair_supplied')->where('id', $item)->delete();
            T::audit($r->user(), 'repair.supplied_removed', ['repair_id' => $repair, 'name' => $row->name, 'quantity' => $row->quantity]);
            return $this->to($t, 'supplied', 'Removed.');
        }
        DB::table('ra_repair_supplied')->where('id', $item)->update(['returned_at' => $do === 'back' ? now() : null, 'returned_by' => $do === 'back' ? $r->user()->id : null, 'updated_at' => now()]);
        return $this->to($t, 'supplied', $do === 'back' ? 'Marked as given back.' : 'Marked as still with you.');
    }

    public function check(Request $r, int $repair)
    {
        $t = $this->ticket($r, $repair);
        $d = $r->validate(['phase' => 'required|in:before,after', 'results' => 'nullable|array|max:80', 'results.*' => ['nullable', Rule::in(array_keys(S::RESULTS))], 'note' => 'nullable|string|max:500']);
        abort_if(in_array($t->status, ['collected', 'cancelled'], true), 409, 'This ticket is closed.');
        return $this->to($t, 'checks', S::saveCheck($r->user(), $t, $d['phase'], $d['results'] ?? [], $d['note'] ?? null) ? 'Check saved.' : 'Nothing had changed.');
    }

    public function move(Request $r, int $repair)
    {
        $t = $this->ticket($r, $repair, ['owner', 'manager']);
        $d = $r->validate(['to' => 'required|integer', 'from' => 'required|integer', 'why' => 'required|string|min:3|max:200'], ['to.required' => 'Choose a branch.', 'why.*' => 'Say why, in a few words.']);
        S::moveTo($r->user(), $repair, (int) $d['from'], (int) $d['to'], trim($d['why']));
        [, $mine] = $this->actor($r);
        // Someone who doesn't work at the new branch can no longer open the ticket.
        return in_array((int) $d['to'], array_map('intval', $mine), true) ? $this->to($t, 'move', 'Moved.') : redirect()->route('ra.repairs')->with('message', 'Ticket RA-R'.$repair.' was moved. Staff at that branch can see it now.');
    }
}
