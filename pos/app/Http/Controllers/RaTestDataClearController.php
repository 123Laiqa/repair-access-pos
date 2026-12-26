<?php

namespace App\Http\Controllers;

use App\Services\RaTestDataClear;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Super Admin → Clear test data: one shop at a time, before its POS is handed over. Nothing is cleared until the button is pressed. */
class RaTestDataClearController extends Controller
{
    public function __construct(private RaTestDataClear $clears) {}

    private function admin(Request $r): int
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'super_admin' && $u->ra_status === 'active' && !$u->trashed(), 403);
        abort_unless(RaTestDataClear::enabled(), 404);

        return (int) $u->id;
    }

    public function index(Request $r)
    {
        $this->admin($r);

        return view('ra.clear_test_data.index', ['shops' => DB::table('ra_shops')->orderBy('name')->get(['id', 'name']), 'past' => $this->past(null)]);
    }

    public function show(Request $r, int $shop)
    {
        $this->admin($r);
        $row = DB::table('ra_shops')->find($shop) ?? abort(404);

        return view('ra.clear_test_data.show', ['shop' => $row, 'now' => $this->clears->look($shop), 'refused' => $this->clears->refused($shop), 'days' => (int) config('ra_clear_test_data.undo_days'), 'past' => $this->past($shop)]);
    }

    public function clear(Request $r, int $shop)
    {
        $staff = $this->admin($r);
        $row = DB::table('ra_shops')->find($shop) ?? abort(404);
        $d = $r->validate(['what' => 'required|in:'.implode(',', array_keys(RaTestDataClear::CHOICES)), 'chats' => 'nullable|boolean', 'name' => 'required|string|max:200'],
            ['what.required' => 'Choose what to clear.', 'name.required' => 'Type the shop\'s name to confirm.']);
        $plain = fn (string $s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
        if ($plain($d['name']) !== $plain($row->name)) throw ValidationException::withMessages(['name' => 'That is not this shop\'s name, so nothing was cleared.']);
        $c = $this->clears->clear($shop, $staff, $d['what'], (bool) ($d['chats'] ?? false));

        return redirect()->route('ra.admin.clear-test-data.show', $shop)->with('message', number_format(array_sum(json_decode($c->counts, true))).' records cleared from '.$row->name.'. You can put them back until '.\Carbon\CarbonImmutable::parse($c->undo_until)->format('j F Y').'.');
    }

    public function undo(Request $r, int $clear)
    {
        $c = $this->clears->undo($clear, $this->admin($r));

        return redirect()->route('ra.admin.clear-test-data.show', $c->ra_shop_id)->with('message', 'Everything from that clear is back.');
    }

    private function past(?int $shop)
    {
        return DB::table('ra_test_data_clears as c')->leftJoin('ra_shops as s', 's.id', '=', 'c.ra_shop_id')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->when($shop, fn ($q) => $q->where('c.ra_shop_id', $shop))->orderByDesc('c.id')->limit(20)->get(['c.*', 's.name as shop', 'u.name as who']);
    }
}
