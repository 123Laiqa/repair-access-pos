<?php
namespace App\Http\Controllers;

use App\Models\{User, RaShop, RaBranch};
use App\Support\RaPortalHosts;
use App\Support\RaDedicatedStorefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Hash, RateLimiter};
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RaController extends Controller
{
    private function shop(Request $request): RaShop
    {
        return RaShop::findOrFail($request->user()->ra_shop_id);
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()?->ra_role === 'super_admin' &&
            $request->user()?->ra_status === 'active' && !$request->user()?->trashed(), 403);
    }

    private function member(Request $request): void
    {
        abort_unless(
            $request->user()?->ra_shop_id &&
            $request->user()?->ra_status === 'active' &&
            !$request->user()?->trashed() &&
            in_array($request->user()->ra_role, ['owner', 'manager', 'cashier', 'technician'], true), 403
        );
        abort_unless($this->shop($request)->status === 'approved', 403, 'Shop account is not approved.');
    }

    private function owner(Request $request): void
    {
        $this->member($request);
        abort_unless($request->user()->ra_role === 'owner', 403);
    }

    private function branchForOwner(Request $request, int $id): RaBranch
    {
        $this->owner($request);
        return RaBranch::withTrashed()
            ->where('ra_shop_id', $request->user()->ra_shop_id)->findOrFail($id);
    }

    private function employeeForOwner(Request $request, int $id): User
    {
        $this->owner($request);
        return User::withTrashed()->where('ra_shop_id', $request->user()->ra_shop_id)
            ->whereIn('ra_role', ['manager', 'cashier', 'technician'])->findOrFail($id);
    }

    private function audit(?int $actor, ?int $shop, string $action, array $details = []): void
    {
        DB::table('ra_audit_logs')->insert([
            'actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()
        ]);
    }

    public function home(Request $request)
    {
        if ($request->attributes->get(RaDedicatedStorefront::CUSTOMER) === true) {
            return app(RaDedicatedStorefrontController::class)->home($request);
        }
        if (!Auth::check()) {
            // Public Repair Access website on the platform address only (flag off: unchanged sign-in redirect).
            if (\App\Services\RaTrialSignup::enabled() && $request->attributes->get(\App\Support\RaPortalHosts::REQUEST_KEY) === null) {
                return app(RaTrialSignupController::class)->home();
            }
            return redirect()->route('ra.login');
        }
        if ($request->user()->ra_status !== 'active') {
            Auth::logout();
            return redirect()->route('ra.login');
        }
        if ($request->user()->ra_role === 'super_admin') return redirect()->route('ra.admin');
        if (!$request->user()->ra_shop_id) abort(403);
        if (($h = \App\Services\RaCustomerHandover::row($request->user())) && \App\Services\RaCustomerHandover::admitted($request,$request->user(),$h)) {
            return redirect()->route('ra.pos');
        }
        return $this->shop($request)->status === 'approved'
            ? redirect()->to(\App\Services\RaShopLayouts::startPage($request->user()) ?? route('ra.pos')) : redirect()->route('ra.pending');
    }

    public function loginForm() { return view('ra.login'); }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'ra-login:' . Str::lower($data['email']) . ':' . $request->ip();
        // A confirmed extra sign-in address signs in to the same account (same password and authenticator).
        if (!\App\Models\User::whereRaw('lower(email) = ?', [Str::lower($data['email'])])->exists()) {
            $alias = \App\Http\Controllers\RaAccountController::userFor($data['email']);
            if ($alias) $data['email'] = $alias->email;
        }
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withErrors(['email' => 'Too many attempts. Please try again later.']);
        }
        $portal = $request->attributes->get(RaPortalHosts::REQUEST_KEY);
        // 0815: opt-in "Keep me signed in" with a bounded lifetime (RA_REMEMBER_DAYS, at most 30 days).
        $remember = \App\Services\RaSignInMemory::rememberEnabled() && $request->boolean('remember');
        if ($remember) Auth::guard()->setRememberDuration(\App\Services\RaSignInMemory::rememberMinutes());
        $valid = $portal === null
            ? Auth::attempt($data, $remember)
            : Auth::attemptWhen($data, fn (User $user) => RaPortalHosts::allowsActor($portal, $user)
                && RaDedicatedStorefront::staffMaySignIn($request, $user), $remember);
        if (!$valid) {
            RateLimiter::hit($key, 60);
            return back()->withErrors(['email' => 'Invalid credentials.'])->onlyInput('email');
        }
        if ($request->user()->ra_status !== 'active' || $request->user()->trashed()) {
            Auth::logout();
            return back()->withErrors(['email' => 'Account is disabled.']);
        }
        if ($request->user()->ra_support_grant_id) { Auth::logout(); return back()->withErrors(['email' => 'Invalid credentials.']); } // support identities only enter via an approved handoff
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->forget('ra_mfa_passed');
        $request->session()->forget([\App\Services\RaCustomerHandover::KEY,\App\Services\RaCustomerHandover::VERIFIED]);
        $handover = \App\Services\RaCustomerHandover::row($request->user());
        if ($handover) {
            if (!app(\App\Services\RaCustomerHandover::class)->login($request,$request->user(),$data['password'])) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return back()->withErrors(['email'=>'This temporary sign-in is no longer available. Contact authorised support.']);
            }
            return redirect()->route($handover->state === 'armed' ? 'ra.customer_handover.password' :
                ($request->user()->hasMfa() ? 'ra.mfa.challenge' : 'ra.mfa.setup'));
        }
        // "Go live with this website" on a trade test website: after signing in, carry on to the page that asks for the yes.
        $next = (string) $request->session()->get('url.intended');
        if (in_array(parse_url($next, PHP_URL_PATH), [route('ra.spt.website', [], false), route('ra.shutdown', [], false)], true)) return redirect()->intended(route('ra.home'));
        if (RaDedicatedStorefront::brandedStaff($request)) return $this->home($request);
        return redirect()->route('ra.home');
    }

    public function logout(Request $request)
    {
        // Signing out also ends "Keep me signed in" (Laravel cycles the remember token) and this device's trust.
        app(\App\Services\RaSignInMemory::class)->forgetThisDevice($request, $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('ra.login');
    }

    public function registerForm(Request $request)
    {
        // Item 8: remember an invite code from ?ref= so the shop that invited them gets credit later.
        if (\App\Services\RaWallet::invitesOn() && ($ref = \App\Services\RaWallet::validCode($request->query('ref')))) $request->session()->put('ra_referral_code', $ref);
        return view('ra.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'shop_name' => 'required|string|max:160', 'name' => 'required|string|max:100',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:40',
            'password' => 'required|string|min:12|confirmed',
            'business_mode' => 'nullable|in:retail,trade,both',
            'company_number' => 'nullable|string|max:20', 'postcode' => 'nullable|string|max:12',
        ]);
        $shopId = DB::transaction(function () use ($data) {
            $shop = RaShop::create([
                'name' => $data['shop_name'],
                'slug' => Str::slug($data['shop_name']) . '-' . Str::lower(Str::random(6)),
                'contact_email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'status' => 'pending',
            ] + (\Illuminate\Support\Facades\Schema::hasColumn('ra_shops', 'business_mode') ? ['business_mode' => $data['business_mode'] ?? 'retail'] : []));
            User::create([
                'name' => $data['name'], 'email' => $data['email'],
                'password' => Hash::make($data['password']), 'ra_role' => 'owner',
                'ra_shop_id' => $shop->id, 'ra_status' => 'active'
            ]);
            $this->audit(null, $shop->id, 'shop.applied');
            return $shop->id;
        });
        \App\Services\RaWallet::attachReferral((int) $shopId, $request->input('ref') ?: $request->session()->pull('ra_referral_code'));
        // Brief 14 Dec: a verified retail shop is approved straight away; anything else waits for the team.
        $v = app(\App\Services\RaShopVerification::class)->check($shopId, $data['company_number'] ?? null, $data['postcode'] ?? null, 'register');
        return redirect()->route('ra.login')
            ->with('message', $v && $v->outcome === 'auto_approved' ? 'Your business details were verified. Your shop is ready: please sign in.'
                : 'Application submitted. Our team will review your shop.');
    }

    public function pending(Request $request)
    {
        abort_unless($request->user()->ra_shop_id, 403);
        return view('ra.pending', ['shop' => $this->shop($request)]);
    }

    public function adminDashboard(Request $request)
    {
        $this->admin($request);
        $query = RaShop::query()->withCount(['branches', 'staff']);
        $status = $request->query('status', 'all');
        if (in_array($status, ['pending','approved','rejected','suspended'], true)) {
            $query->where('status', $status);
        }
        $q = trim((string)$request->query('q', ''));
        if ($q !== '') {
            $query->where(function ($query) use ($q) {
                $query->where('name', 'like', '%' . $q . '%')
                    ->orWhere('contact_email', 'like', '%' . $q . '%');
            });
        }
        $counts = RaShop::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total','status');
        return view('ra.admin', [
            'shops' => $query->latest()->paginate(12)->withQueryString(),
            'counts' => $counts,
            'totalShops' => RaShop::count(),
            'totalBranches' => RaBranch::count(),
            'totalAccounts' => User::whereNotNull('ra_shop_id')->count(),
            'q' => $q, 'statusFilter' => $status,
            'recentActions' => DB::table('ra_audit_logs')->latest('id')->limit(8)->get()
        ]);
    }

    public function review(Request $request, RaShop $shop)
    {
        $this->admin($request);
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending','approved','rejected','suspended'])],
            'note' => 'nullable|string|max:1000'
        ]);
        DB::transaction(function () use ($request, $shop, $data) {
            $before = $shop->status;
            $shop->update([
                'status' => $data['status'], 'review_note' => $data['note'] ?? null,
                'reviewed_by' => $request->user()->id, 'reviewed_at' => now()
            ]);
            $this->audit($request->user()->id, $shop->id, 'shop.status_changed',
                ['from' => $before, 'to' => $data['status']]);
        });
        return back()->with('message', 'Shop status updated.');
    }

    public function updateShop(Request $request, RaShop $shop)
    {
        $this->admin($request);
        $data = $request->validate([
            'name' => 'required|string|max:160',
            'contact_email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:40'
        ]);
        DB::transaction(function () use ($request, $shop, $data) {
            $shop->update($data);
            $this->audit($request->user()->id, $shop->id, 'shop.profile_updated');
        });
        return back()->with('message', 'Shop profile saved.');
    }

    public function createShop(Request $request)
    {
        $this->admin($request);
        $data = $request->validate([
            'shop_name' => 'required|string|max:160', 'owner_name' => 'required|string|max:100',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:40',
            'password' => 'required|string|min:12|confirmed',
            'status' => ['required', Rule::in(['pending','approved'])]
        ]);
        DB::transaction(function () use ($request, $data) {
            $shop = RaShop::create([
                'name' => $data['shop_name'],
                'slug' => Str::slug($data['shop_name']) . '-' . Str::lower(Str::random(6)),
                'contact_email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'status' => $data['status']
            ]);
            User::create([
                'name' => $data['owner_name'], 'email' => $data['email'],
                'password' => Hash::make($data['password']), 'ra_role' => 'owner',
                'ra_shop_id' => $shop->id, 'ra_status' => 'active'
            ]);
            $this->audit($request->user()->id, $shop->id, 'shop.created_by_admin');
        });
        return back()->with('message', 'Shop and owner account created.');
    }

    public function pos(Request $request)
    {
        $this->member($request);
        $h = \App\Services\RaCustomerHandover::row($request->user());
        $grace = $h && \App\Services\RaCustomerHandover::admitted($request,$request->user(),$h);
        // A customised landing page is not a reason to run an MFA-restricted feature while signed in on grace.
        if (!$grace && \App\Services\AgentChat\RaAgentChat::startsHere($request->user())) return redirect()->route('ra.agent');
        if (!$grace && \App\Support\TestCopy::here() && \App\Services\Phones\PhoneTrade::for($request->user())) return redirect()->route('ra.phones.home');
        $shop = $this->shop($request);
        $branchCount = $shop->branches()->where('is_active', true)->count();
        $staffCount = $shop->staff()->where('ra_status', 'active')->count();
        $branchIds = $request->user()->ra_role === 'owner'
            ? $shop->branches()->where('is_active',true)->pluck('id')
            : $request->user()->raBranches()->where('ra_branches.ra_shop_id',$shop->id)
                ->wherePivot('ra_shop_id',$shop->id)->where('ra_branches.is_active',true)->pluck('ra_branches.id');
        $dailySalesPence = in_array($request->user()->ra_role,['owner','manager','cashier'],true)
            ? DB::table('ra_sales')->where('ra_shop_id',$shop->id)->whereIn('ra_branch_id',$branchIds)
                ->where('status','completed')->whereDate('created_at',today())->sum('total_pence') : null;
        $openRepairs = DB::table('ra_repairs')->where('ra_shop_id',$shop->id)
            ->whereIn('ra_branch_id',$branchIds)
            ->whereNotIn('status',['completed','collected','cancelled'])->count();
        $customerCount = DB::table('ra_customers')->where('ra_shop_id',$shop->id)->count();
        $source = array_key_exists((string) $request->query('source'), \App\Services\RaTodayActivity::SOURCES) ? (string) $request->query('source') : 'all';
        $today = in_array($request->user()->ra_role,['owner','manager','cashier'],true)
            ? app(\App\Services\RaTodayActivity::class)->build((int) $shop->id, $branchIds->map(fn ($v) => (int) $v)->all(), $source) : null;
        return view('ra.pos', compact('shop','branchCount','staffCount','dailySalesPence','openRepairs','customerCount','today'));
    }

    public function branches(Request $request)
    {
        $this->member($request);
        $shop = $this->shop($request);
        $owner = $request->user()->ra_role === 'owner';
        $query = $owner ? $shop->branches()->withTrashed() :
            $request->user()->raBranches()->where('ra_branches.ra_shop_id', $shop->id);
        $branches = $query->orderBy('name')->get();
        return view('ra.branches', compact('branches','owner'));
    }

    private function validateBranch(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:150', 'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100', 'postcode' => 'nullable|string|max:20',
            'phone' => 'nullable|string|max:40', 'email' => 'nullable|email|max:255',
            'opening_hours' => 'nullable|string|max:1000'
        ]);
    }

    public function saveBranch(Request $request)
    {
        $this->owner($request);
        $data = $this->validateBranch($request);
        DB::transaction(function () use ($request, $data) {
            $branch = $this->shop($request)->branches()->create($data);
            $shop = DB::table('ra_shops')->where('id', $branch->ra_shop_id)->lockForUpdate()->first();
            if ($shop && !$shop->main_branch_id) DB::table('ra_shops')->where('id', $shop->id)->update(['main_branch_id' => $branch->id]);
            $this->audit($request->user()->id, $request->user()->ra_shop_id,
                'branch.created', ['branch_id' => $branch->id]);
        });
        return back()->with('message', 'Branch created.');
    }

    public function updateBranch(Request $request, int $branchId)
    {
        $branch = $this->branchForOwner($request, $branchId);
        abort_if($branch->trashed(), 409, 'Restore this branch before editing.');
        $data = $this->validateBranch($request);
        DB::transaction(function () use ($request, $branch, $data) {
            $branch->update($data);
            $this->audit($request->user()->id, $branch->ra_shop_id,
                'branch.updated', ['branch_id' => $branch->id]);
        });
        return back()->with('message', 'Branch details updated.');
    }

    public function toggleBranch(Request $request, int $branchId)
    {
        $branch = $this->branchForOwner($request, $branchId);
        abort_if($branch->trashed(), 409);
        if ($branch->is_active) app(\App\Services\RaWebsiteSettings::class)->assertNotMain((int) $branch->ra_shop_id, (int) $branch->id);
        DB::transaction(function () use ($request, $branch) {
            $branch->update(['is_active' => !$branch->is_active]);
            $this->audit($request->user()->id, $branch->ra_shop_id,
                'branch.status_changed', ['branch_id' => $branch->id, 'active' => $branch->is_active]);
        });
        return back()->with('message', 'Branch availability changed.');
    }

    public function archiveBranch(Request $request, int $branchId)
    {
        $branch = $this->branchForOwner($request, $branchId);
        abort_if($branch->trashed(), 409);
        app(\App\Services\RaWebsiteSettings::class)->assertNotMain((int) $branch->ra_shop_id, (int) $branch->id);
        DB::transaction(function () use ($request, $branch) {
            $branch->is_active = false;
            $branch->save();
            $branch->delete();
            $this->audit($request->user()->id, $branch->ra_shop_id,
                'branch.archived', ['branch_id' => $branch->id]);
        });
        return back()->with('message', 'Branch archived. Historical records are preserved.');
    }

    public function restoreBranch(Request $request, int $branchId)
    {
        $branch = $this->branchForOwner($request, $branchId);
        abort_unless($branch->trashed(), 409);
        DB::transaction(function () use ($request, $branch) {
            $branch->restore(); // remains inactive until explicitly activated
            $this->audit($request->user()->id, $branch->ra_shop_id,
                'branch.restored', ['branch_id' => $branch->id]);
        });
        return back()->with('message', 'Branch restored as inactive. Activate when ready.');
    }

    public function staff(Request $request)
    {
        $this->owner($request);
        $shop = $this->shop($request);
        $staff = $shop->staff()->withTrashed()->with('raBranches')->orderBy('name')->get();
        $branches = $shop->branches()->where('is_active', true)->orderBy('name')->get();
        return view('ra.staff', compact('staff','branches'));
    }

    private function staffBranchIds(Request $request): array
    {
        $data = $request->validate([
            'branch_ids' => 'nullable|array', 'branch_ids.*' => 'integer|distinct'
        ]);
        $ids = array_map('intval', $data['branch_ids'] ?? []);
        if (count($ids) !== RaBranch::query()->where('ra_shop_id', $request->user()->ra_shop_id)
            ->where('is_active', true)->whereIn('id', $ids)->count()) {
            throw ValidationException::withMessages(['branch_ids' => 'Choose only active branches from your shop.']);
        }
        return $ids;
    }

    private function syncStaffBranches(User $staff, int $shopId, array $branchIds): void
    {
        $staff->raBranches()->syncWithPivotValues($branchIds, ['ra_shop_id' => $shopId]);
    }

    public function saveStaff(Request $request)
    {
        $this->owner($request);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:12|confirmed',
            'ra_role' => ['required', Rule::in(['manager','cashier','technician'])]
        ]);
        $branchIds = $this->staffBranchIds($request);
        DB::transaction(function () use ($request, $data, $branchIds) {
            $employee = User::create([
                'name' => $data['name'], 'email' => $data['email'],
                'password' => Hash::make($data['password']), 'ra_role' => $data['ra_role'],
                'ra_shop_id' => $request->user()->ra_shop_id, 'ra_status' => 'active'
            ]);
            $this->syncStaffBranches($employee, $request->user()->ra_shop_id, $branchIds);
            $this->audit($request->user()->id, $request->user()->ra_shop_id,
                'staff.created', ['staff_id' => $employee->id, 'role' => $employee->ra_role]);
        });
        return back()->with('message', 'Staff account created.');
    }

    public function updateStaff(Request $request, int $userId)
    {
        $employee = $this->employeeForOwner($request, $userId);
        abort_if($employee->trashed(), 409);
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => ['required','email','max:255', Rule::unique('users','email')->ignore($employee->id)],
            'ra_role' => ['required', Rule::in(['manager','cashier','technician'])],
            'password' => 'nullable|string|min:12|confirmed'
        ]);
        $branchIds = $this->staffBranchIds($request);
        DB::transaction(function () use ($request, $employee, $data, $branchIds) {
            $formerRole = $employee->ra_role;
            $changes = ['name' => $data['name'], 'email' => $data['email'], 'ra_role' => $data['ra_role']];
            if (!empty($data['password'])) $changes['password'] = Hash::make($data['password']);
            $employee->update($changes);
            $this->syncStaffBranches($employee, $request->user()->ra_shop_id, $branchIds);
            $this->audit($request->user()->id, $request->user()->ra_shop_id,
                'staff.updated', ['staff_id' => $employee->id, 'role_from' => $formerRole, 'role_to' => $employee->ra_role]);
        });
        return back()->with('message', 'Staff details updated.');
    }

    public function toggleStaff(Request $request, int $userId)
    {
        $employee = $this->employeeForOwner($request, $userId);
        abort_if($employee->trashed(), 409);
        DB::transaction(function () use ($request, $employee) {
            $employee->update(['ra_status' => $employee->ra_status === 'active' ? 'disabled' : 'active']);
            $this->audit($request->user()->id, $request->user()->ra_shop_id,
                'staff.status_changed', ['staff_id' => $employee->id, 'status' => $employee->ra_status]);
        });
        return back()->with('message', 'Staff access updated.');
    }

    public function archiveStaff(Request $request, int $userId)
    {
        $employee = $this->employeeForOwner($request, $userId);
        abort_if($employee->trashed(), 409);
        DB::transaction(function () use ($request, $employee) {
            $employee->ra_status = 'disabled';
            $employee->save();
            $employee->delete();
            $this->audit($request->user()->id, $request->user()->ra_shop_id,
                'staff.archived', ['staff_id' => $employee->id]);
        });
        return back()->with('message', 'Staff archived. Historical records are preserved.');
    }

    public function permanentlyDeleteStaff(Request $request, int $userId)
    {
        $employee = $this->employeeForOwner($request, $userId); // owner only; never owner accounts
        $shopId = (int) $request->user()->ra_shop_id;
        try {
            DB::transaction(function () use ($request, $employee, $shopId) {
                $target = User::withTrashed()
                    ->where('ra_shop_id', $shopId)
                    ->whereIn('ra_role', ['manager', 'cashier', 'technician'])
                    ->whereKey($employee->id)->lockForUpdate()->firstOrFail();

                $fkReferences = DB::select(
                    'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name
                       FROM information_schema.KEY_COLUMN_USAGE
                      WHERE TABLE_SCHEMA = DATABASE()
                        AND REFERENCED_TABLE_SCHEMA = DATABASE()
                        AND REFERENCED_TABLE_NAME = ?
                        AND REFERENCED_COLUMN_NAME = ?',
                    ['users', 'id']
                );
                // Check possible historical references even if an older table lacks a foreign key.
                $otherReferences = DB::select(
                    "SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name
                       FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE()
                        AND DATA_TYPE IN ('tinyint','smallint','mediumint','int','bigint')
                        AND COLUMN_NAME IN (
                          'user_id','actor_id','staff_id','employee_id','technician_id',
                          'assigned_to','assigned_by','created_by','updated_by',
                          'last_updated_by','reviewed_by','approved_by','junked_by',
                          'restored_by','deleted_by','handled_by','processed_by',
                          'received_by','cashier_id','owner_id'
                        )"
                );

                $checked = [];
                foreach (array_merge($fkReferences, $otherReferences) as $reference) {
                    $table = (string) $reference->table_name;
                    $column = (string) $reference->column_name;
                    if ($table === 'users') continue;
                    if ($table === 'ra_branch_user' && $column === 'user_id') continue;
                    $key = $table . '.' . $column;
                    if (isset($checked[$key])) continue;
                    $checked[$key] = true;
                    if (DB::table($table)->where($column, $target->id)->exists()) {
                        throw ValidationException::withMessages([
                            'staff_delete' => 'Permanent deletion is blocked: this employee has linked ' .
                                'business or history records. Use Archive instead.'
                        ]);
                    }
                }

                // The sole automatically removable relationship is branch membership.
                DB::table('ra_branch_user')->where('ra_shop_id', $shopId)
                    ->where('user_id', $target->id)->delete();
                $wasArchived = $target->trashed();
                $targetId = (int) $target->id;
                $target->forceDelete();
                $this->audit($request->user()->id, $shopId, 'staff.permanently_deleted', [
                    'staff_id' => $targetId,
                    'was_archived' => $wasArchived,
                ]);
            });
        } catch (\Illuminate\Database\QueryException $error) {
            // The database is the final guard against concurrent or unmapped references.
            if ((int) ($error->errorInfo[1] ?? 0) === 1451) {
                throw ValidationException::withMessages([
                    'staff_delete' => 'This employee has linked records and cannot be permanently deleted. Archive instead.'
                ]);
            }
            throw $error;
        }
        return redirect()->route('ra.staff')->with('message', 'Staff account permanently deleted.');
    }

    public function restoreStaff(Request $request, int $userId)
    {
        $employee = $this->employeeForOwner($request, $userId);
        abort_unless($employee->trashed(), 409);
        DB::transaction(function () use ($request, $employee) {
            $employee->restore(); // remains disabled until explicitly activated
            $this->audit($request->user()->id, $request->user()->ra_shop_id,
                'staff.restored', ['staff_id' => $employee->id]);
        });
        return back()->with('message', 'Staff restored as disabled. Enable after verification.');
    }
}
