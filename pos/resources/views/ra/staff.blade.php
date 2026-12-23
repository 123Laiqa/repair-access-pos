@extends('ra.layout')
@section('title','Staff & Access')
@section('topbar','Team access')
@section('content')
    <div class="pagehead"><div><div class="eyebrow">People & security</div><h1>Staff management</h1><p class="sub">Control roles, branch access and employee account status.</p></div><div class="actions">@if(\App\Services\Staff\RaStaffRoles::enabled((int) auth()->user()->ra_shop_id))<a class="btn soft" href="{{ route('ra.staff-roles') }}">Staff roles</a>@endif
    @if($stTools = \App\Services\Staff\RaAccountTools::enabled((int) auth()->user()->ra_shop_id))<a class="btn soft" href="{{ route('ra.shop-rules') }}">Shop rules</a>@endif
    <a class="btn" href="#create-staff">＋ Add employee</a></div></div>
    @php($stPhones = $stTools ? \Illuminate\Support\Facades\DB::table('ra_staff_profiles')->whereIn('user_id', $staff->pluck('id'))->pluck('phone', 'user_id')->all() : [])
    @php($stRoles = \Illuminate\Support\Facades\Schema::hasTable('ra_staff_role_users') ? \Illuminate\Support\Facades\DB::table('ra_staff_role_users as m')->join('ra_staff_roles as r', 'r.id', '=', 'm.ra_staff_role_id')->where('r.ra_shop_id', auth()->user()->ra_shop_id)->pluck('r.name', 'm.user_id')->all() : [])
    @if($errors->has('staff_delete'))<div class="notice error">{{ $errors->first('staff_delete') }}</div>@endif
    <div class="card"><h2>Team directory <span class="pill">{{ $staff->count() }} records</span></h2><p class="tiny">Archived records are retained for future transaction history. Owners cannot be edited from this page.</p>
        <div class="table-wrap"><table><thead><tr><th>Employee</th><th>Role</th><th>Assigned branches</th><th>Access</th><th>Management</th></tr></thead><tbody>
        @forelse($staff as $employee)
            <tr>
                <td><div class="table-title">{{ $employee->name }}</div><div class="table-sub">{{ $employee->email }}</div>@if(!empty($stPhones[$employee->id]))<div class="table-sub">{{ $stPhones[$employee->id] }}</div>@endif</td>
                <td>{{ ucwords(str_replace('_', ' ', $employee->ra_role)) }}@if(isset($stRoles[$employee->id]))<div class="table-sub">{{ $stRoles[$employee->id] }}</div>@endif</td>
                <td>
                    @if($employee->ra_role === 'owner')<span class="tiny">All owned branches</span>
                    @elseif($employee->raBranches->isEmpty())<span class="tiny">Not yet assigned</span>
                    @else
                        @foreach($employee->raBranches as $assigned)
                            <span class="pill" style="margin:2px">{{ $assigned->name }}</span>
                        @endforeach
                    @endif
                </td>
                <td><span class="pill {{ $employee->trashed() ? 'archived' : $employee->ra_status }}">{{ $employee->trashed() ? 'Archived' : ucfirst($employee->ra_status) }}</span></td>
                <td style="min-width:275px">
                    @if($employee->ra_role === 'owner')
                        <span class="tiny">Shop owner (protected)</span>
                    @elseif($employee->trashed())
                        <div class="actions">
                        <form method="POST" action="{{ route('ra.staff.restore',$employee->id) }}">@csrf @method('PATCH')<button type="submit" class="btn soft small">Restore employee</button></form>
                            <form method="POST" action="{{ route('ra.staff.permanent',$employee->id) }}" onsubmit="return confirm('PERMANENTLY DELETE this employee account? This cannot be undone. Deletion will be blocked if any business or historical records reference the employee. Archive is safer.');">@csrf @method('DELETE')<button type="submit" class="btn danger small">Permanent Delete</button></form>
                        </div>
                    @else
                        <details class="details"><summary>Edit employee / branches</summary>
                            <form action="{{ route('ra.staff.update',$employee->id) }}" method="POST">@csrf @method('PATCH')
                                <div class="field"><label>Name</label><input name="name" value="{{ $employee->name }}" required></div>
                                <div class="field"><label>Email</label><input name="email" type="email" value="{{ $employee->email }}" required></div>
                                <div class="field"><label>Role</label><select name="ra_role" required>
                                    @foreach(['manager'=>'Manager','cashier'=>'Cashier','technician'=>'Technician'] as $value => $text)
                                        <option value="{{ $value }}" {{ $employee->ra_role === $value ? 'selected' : '' }}>{{ $text }}</option>
                                    @endforeach
                                </select></div>
                                <div class="field"><label>Branch access</label>
                                    <div class="checkbox-grid">
                                        @forelse($branches as $branch)
                                            <label class="check-row"><input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}" {{ $employee->raBranches->contains('id',$branch->id) ? 'checked' : '' }}> {{ $branch->name }}</label>
                                        @empty<span class="tiny">Add an active branch before assigning employee access.</span>
                                        @endforelse
                                    </div>
                                </div>
                                <div class="field"><label>New password (leave blank to keep current)</label><input name="password" type="password" minlength="12" autocomplete="new-password"></div>
                                <div class="field"><label>Confirm new password</label><input name="password_confirmation" type="password" autocomplete="new-password"></div>
                                <button type="submit" class="btn small">Save employee</button>
                            </form>
                        </details>
                        <div class="actions">
                            <form method="POST" action="{{ route('ra.staff.toggle',$employee->id) }}">@csrf @method('PATCH')<button type="submit" class="btn soft small">{{ $employee->ra_status === 'active' ? 'Disable' : 'Enable' }}</button></form>
                            <form method="POST" action="{{ route('ra.staff.archive',$employee->id) }}" onsubmit="return confirm('Archive this employee? Their account will be disabled and historical records retained.')">@csrf @method('DELETE')<button type="submit" class="btn danger small">Archive</button></form>
                            <form method="POST" action="{{ route('ra.staff.permanent',$employee->id) }}" onsubmit="return confirm('PERMANENTLY DELETE this employee account? This cannot be undone. Deletion will be blocked if any business or historical records reference the employee. Archive is safer.');">@csrf @method('DELETE')<button type="submit" class="btn danger small">Permanent Delete</button></form>
                        </div>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="5"><div class="empty"><span class="empty-icon">♧</span><b>No staff accounts yet</b><p>Use the form below to add a team member.</p></div></td></tr>
        @endforelse
        </tbody></table></div>
    </div>
    <div class="card" id="create-staff" style="max-width:950px"><div class="eyebrow">Team invitation</div><h2>Create employee account</h2>
        <form method="POST" action="{{ route('ra.staff.create') }}">@csrf
            <div class="form-grid">
                <div class="field"><label for="employee-name">Employee name</label><input id="employee-name" name="name" value="{{ old('name') }}" required></div>
                <div class="field"><label>Email</label><input name="email" type="email" value="{{ old('email') }}" required></div>
                <div class="field"><label>Role</label><select name="ra_role" required>
                    @foreach(['manager'=>'Manager','cashier'=>'Cashier','technician'=>'Technician'] as $value => $text)
                        <option value="{{ $value }}" {{ old('ra_role') === $value ? 'selected' : '' }}>{{ $text }}</option>
                    @endforeach
                </select></div>
                <div class="field"><label>Initial password (12+ characters)</label><input name="password" type="password" minlength="12" autocomplete="new-password" required></div>
                <div class="field"><label>Confirm password</label><input name="password_confirmation" type="password" minlength="12" autocomplete="new-password" required></div>
                <div class="field"><label>Assign active branches</label><div class="checkbox-grid">
                    @forelse($branches as $branch)
                        <label class="check-row"><input name="branch_ids[]" type="checkbox" value="{{ $branch->id }}" {{ in_array($branch->id, (array) old('branch_ids', [])) ? 'checked' : '' }}> {{ $branch->name }}</label>
                    @empty<span class="tiny">No active branches exist yet.</span>
                    @endforelse
                </div><span class="field-help">Only selected branches will be visible to non-owner users.</span></div>
            </div>
            <button type="submit" class="btn">Create staff account →</button>
        </form>
    </div>
<div class="card"><h2>Customer Service module permissions</h2><p class="sub">Grant or revoke Manager/Cashier access to Customer Complaints, Notifications and Support. Direct URL access is protected server-side.</p><a class="btn" href="{{ route('ra.w118.access.index') }}">Manage Customer Service Access</a></div>
@endsection
