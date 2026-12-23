<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RaStaffCommissions;
use App\Services\RaStaffHours;
use App\Services\Staff\RaAccountTools as A;
use App\Services\Staff\RaStaffRoles as Roles;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Own profile and commission, the shop's sign-in and deposit rules, and named staff roles. */
class RaAccountToolsController extends Controller
{
    private function me(Request $r): User
    {
        abort_unless(A::on($r->user()), 403, 'Account tools are switched off for this shop.');
        return $r->user();
    }

    private function owner(Request $r): User
    {
        $u = $r->user();
        abort_unless($u && $u->ra_role === 'owner' && $u->ra_shop_id && $u->ra_status === 'active' && !$u->ra_support_grant_id, 403);
        return $u;
    }

    public function profile(Request $r)
    {
        $u = $this->me($r);
        return view('ra.account.profile', ['u' => $u, 'phone' => DB::table('ra_staff_profiles')->where('user_id', $u->id)->value('phone'), 'branches' => $u->ra_role === 'owner' ? null : $u->raBranches->pluck('name')->all(),
            'role' => DB::table('ra_staff_role_users as m')->join('ra_staff_roles as r', 'r.id', '=', 'm.ra_staff_role_id')->where('m.user_id', $u->id)->value('r.name')]);
    }

    public function saveProfile(Request $r)
    {
        $u = $this->me($r);
        $d = $r->validate(['name' => 'required|string|max:100', 'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +()\-]{6,40}$/']], ['phone.regex' => 'Enter a phone number, such as 07700 900123.']);
        $name = trim(preg_replace('/\s+/u', ' ', strip_tags($d['name'])));
        if ($name === '') throw ValidationException::withMessages(['name' => 'Enter your name.']);
        DB::transaction(function () use ($u, $name, $d) {
            $old = $u->name;
            DB::table('ra_staff_profiles')->updateOrInsert(['user_id' => $u->id], ['phone' => $d['phone'] ?? null, 'updated_at' => now()]);
            if ($name !== $old) $u->update(['name' => $name]);
            A::log($u, 'profile.saved', $name !== $old ? ['name_from' => $old, 'name_to' => $name] : []);
        }, 3);
        return back()->with('message', 'Profile saved.');
    }

    public function commission(Request $r, RaStaffCommissions $c)
    {
        $u = $this->me($r); $shop = (int) $u->ra_shop_id;
        $c->requireOn($shop);
        $period = $r->validate(['period' => 'nullable|date_format:Y-m'])['period'] ?? CarbonImmutable::now(RaStaffHours::TZ)->format('Y-m');
        $first = CarbonImmutable::parse($period.'-01');
        [$a, $b] = RaStaffHours::range($first->toDateString(), $first->endOfMonth()->toDateString());
        $q = fn () => DB::table('ra_staff_commission_lines as l')->where('l.ra_shop_id', $shop)->where('l.user_id', $u->id)->where('l.earned_at', '>=', $a)->where('l.earned_at', '<', $b);
        $sum = $q()->selectRaw("COALESCE(SUM(CASE WHEN l.type = 'sale' THEN l.basis_pence ELSE 0 END), 0) AS sales, COALESCE(SUM(CASE WHEN l.type = 'sale' THEN l.commission_pence ELSE 0 END), 0) AS earned, COALESCE(SUM(l.commission_pence), 0) AS net")->first();
        $rows = $q()->join('ra_sale_lines as s', 's.id', '=', 'l.ra_sale_line_id')->orderByDesc('l.earned_at')->orderByDesc('l.id')->select('l.*', 's.product_name as item')->paginate(50)->withQueryString();
        return view('ra.account.commission', compact('period', 'sum', 'rows') + ['before' => $first->subMonth()->format('Y-m'), 'after' => $first->addMonth()->format('Y-m'), 'title' => $first->format('F Y')]);
    }

    // ---- Shop rules (owner) ------------------------------------------------------------------------

    public function rules(Request $r)
    {
        $u = $this->owner($r); $this->me($r);
        $staff = User::where('ra_shop_id', $u->ra_shop_id)->where('ra_status', 'active')->whereIn('ra_role', array_keys(A::EXTRA_ROLES))->get();
        return view('ra.account.rules', ['on' => DB::table('ra_two_step_rules')->where('ra_shop_id', $u->ra_shop_id)->pluck('role')->all(), 'deposit' => A::depositRule((int) $u->ra_shop_id),
            'counts' => $staff->groupBy('ra_role')->map(fn ($g) => [$g->count(), $g->reject->hasMfa()->count()])->all()]);
    }

    public function saveTwoStep(Request $r)
    {
        $u = $this->owner($r); $this->me($r);
        $d = $r->validate(['roles' => 'nullable|array', 'roles.*' => Rule::in(array_keys(A::EXTRA_ROLES))]);
        A::saveTwoStep($u, $d['roles'] ?? []);
        return back()->with('message', empty($d['roles']) ? 'Saved. Owners and managers still use two-step sign-in.' : 'Saved. Anyone without it is asked to set it up on their next page.');
    }

    public function saveDeposit(Request $r)
    {
        $u = $this->owner($r); $this->me($r);
        $d = $r->validate(['kind' => 'required|in:off,fixed,percent', 'amount' => ['required_unless:kind,off', 'nullable', 'regex:/^\d{1,4}(\.\d{1,2})?$/']], ['amount.regex' => 'Enter an amount such as 20 or 12.50.', 'amount.required_unless' => 'Enter the amount.']);
        $n = $d['kind'] === 'off' ? 0 : (int) round((float) $d['amount'] * 100);
        if ($d['kind'] !== 'off' && $n < 1) throw ValidationException::withMessages(['amount' => 'Enter more than 0, or choose No deposit.']);
        if ($d['kind'] === 'percent' && $n > 10000) throw ValidationException::withMessages(['amount' => 'A percentage can be at most 100.']);
        A::saveDeposit($u, $d['kind'], $n);
        return back()->with('message', $n ? 'Repair deposit saved.' : 'No deposit is asked for now.');
    }

    // ---- Named roles (owner) -----------------------------------------------------------------------

    private function rolesOwner(Request $r): User
    {
        $u = $this->owner($r);
        abort_unless(Roles::enabled((int) $u->ra_shop_id), 403, 'Named staff roles are switched off for this shop.');
        return $u;
    }

    public function roles(Request $r)
    {
        $shop = (int) $this->rolesOwner($r)->ra_shop_id;
        return view('ra.account.roles', ['roles' => DB::table('ra_staff_roles')->where('ra_shop_id', $shop)->orderBy('name')->get(), 'mine' => DB::table('ra_staff_role_users as m')->join('ra_staff_roles as r', 'r.id', '=', 'm.ra_staff_role_id')->where('r.ra_shop_id', $shop)->pluck('m.ra_staff_role_id', 'm.user_id')->all(),
            'staff' => User::where('ra_shop_id', $shop)->whereIn('ra_role', array_keys(Roles::BASES))->whereNull('ra_support_grant_id')->orderBy('name')->get(['id', 'name', 'ra_role', 'ra_status'])]);
    }

    public function role(Request $r, ?int $role = null)
    {
        $shop = (int) $this->rolesOwner($r)->ra_shop_id;
        return view('ra.account.role', ['role' => $role ? Roles::find($shop, $role) : null]);
    }

    public function saveRole(Request $r, ?int $role = null)
    {
        $u = $this->rolesOwner($r);
        $d = $r->validate(['name' => 'required|string|max:60', 'base_role' => ['required', Rule::in(array_keys(Roles::BASES))], 'open' => 'nullable|array', 'open.*' => Rule::in(array_keys(Roles::AREAS))]);
        Roles::save($u, $role, $d['name'], $d['base_role'], $d['open'] ?? []);
        return redirect()->route('ra.staff-roles')->with('message', $role ? 'Role saved. It applies from the next page each person opens.' : 'Role added. Now choose who has it.');
    }

    public function deleteRole(Request $r, int $role)
    {
        Roles::delete($this->rolesOwner($r), $role);
        return redirect()->route('ra.staff-roles')->with('message', 'Role deleted.');
    }

    public function assign(Request $r, int $user)
    {
        $u = $this->rolesOwner($r);
        $d = $r->validate(['role' => 'nullable|integer']);
        Roles::assign($u, $user, empty($d['role']) ? null : (int) $d['role']);
        return back()->with('message', 'Saved. It applies from the next page they open.');
    }
}
