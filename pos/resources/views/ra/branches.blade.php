@extends('ra.layout')
@section('title','Branches')
@section('topbar','Branches & locations')
@section('content')
    <div class="pagehead"><div><div class="eyebrow">Shop management</div><h1>Branches</h1><p class="sub">Manage store profiles, opening information and branch availability.</p></div>@if($owner)<a class="btn" href="#create-branch">＋ Add branch</a>@endif</div>
    <div class="card"><h2>Your locations <span class="pill">{{ count($branches) }} records</span></h2>
        <div class="table-wrap"><table><thead><tr><th>Location</th><th>Contact</th><th>Availability</th><th>Actions</th></tr></thead><tbody>
        @forelse($branches as $b)
            <tr><td><div class="table-title">{{ $b->name }}</div><div class="table-sub">{{ implode(', ', array_filter([$b->address,$b->city,$b->postcode])) ?: 'No address yet' }}</div><div class="tiny">Branch #{{ $b->id }}</div></td>
                <td>{{ $b->phone ?: '—' }}<div class="table-sub">{{ $b->email ?: '' }}</div></td>
                <td><span class="pill {{ $b->trashed() ? 'archived' : ($b->is_active ? 'active' : 'disabled') }}">{{ $b->trashed() ? 'Archived' : ($b->is_active ? 'Active' : 'Inactive') }}</span></td>
                <td style="min-width:250px">
                    @if($owner)
                        @if($b->trashed())
                            <form method="POST" action="{{ route('ra.branches.restore',$b->id) }}">@csrf @method('PATCH')<button type="submit" class="btn soft small">Restore branch</button></form>
                            {{-- RA_W50_DELETE: permanently delete only unused archived branch --}}
                            <details class="details" style="margin-top:10px"><summary style="color:#a42332">Permanently delete unused branch</summary>
                                <p class="tiny">Irreversible. Only an archived branch with no linked orders, repairs, sales, stock or other business records can be deleted. Existing business history is never wiped.</p>
                                <form method="POST" action="{{ route('ra.branches.permanent',$b->id) }}" onsubmit="return confirm('Permanently delete this UNUSED branch profile? This cannot be undone. Historical business data is preserved.');">
                                    @csrf @method('DELETE')
                                    <label class="tiny" for="w50-delete-{{ $b->id }}">Type DELETE BRANCH {{ $b->id }} to confirm</label>
                                    <input id="w50-delete-{{ $b->id }}" name="confirmation" required autocomplete="off" placeholder="DELETE BRANCH {{ $b->id }}" pattern="DELETE BRANCH {{ $b->id }}" title="Enter DELETE BRANCH {{ $b->id }} exactly">
                                    <button class="btn danger small" type="submit" style="margin-top:8px">Permanently Delete</button>
                                </form>
                            </details>
                        @else
                            <details class="details"><summary>Edit details</summary>
                                <form action="{{ route('ra.branches.update',$b->id) }}" method="POST">@csrf @method('PATCH')
                                    <div class="field"><label>Branch name</label><input name="name" value="{{ $b->name }}" required></div>
                                    <div class="field"><label>Address</label><input name="address" value="{{ $b->address }}"></div>
                                    <div class="field"><label>City</label><input name="city" value="{{ $b->city }}"></div>
                                    <div class="field"><label>Postcode</label><input name="postcode" value="{{ $b->postcode }}"></div>
                                    <div class="field"><label>Phone</label><input name="phone" value="{{ $b->phone }}"></div>
                                    <div class="field"><label>Email</label><input name="email" type="email" value="{{ $b->email }}"></div>
                                    <div class="field"><label>Opening hours</label><textarea name="opening_hours" placeholder="Mon-Fri: 9am-6pm">{{ $b->opening_hours }}</textarea></div>
                                    <button type="submit" class="btn small">Save branch</button>
                                </form>
                            </details>
                            <div class="actions">
                                <form method="POST" action="{{ route('ra.branches.toggle',$b->id) }}">@csrf @method('PATCH')<button type="submit" class="btn soft small">{{ $b->is_active ? 'Deactivate' : 'Activate' }}</button></form>
                                <form method="POST" action="{{ route('ra.branches.archive',$b->id) }}" onsubmit="return confirm('Archive this branch? Historical records will be retained and the branch will become inactive.')">@csrf @method('DELETE')<button type="submit" class="btn danger small">Archive</button></form>
                            </div>
                        @endif
                    @else
                        <span class="tiny">Read-only access</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="4"><div class="empty"><span class="empty-icon">⌂</span><b>No branches here yet</b><p>@if($owner)Add your first shop location to get started.@else Ask the owner to assign you a branch.@endif</p></div></td></tr>
        @endforelse
        </tbody></table></div>
    </div>
    @if($owner)
    <div class="card" id="create-branch" style="max-width:920px"><div class="eyebrow">New location</div><h2>Add branch</h2>
        <form action="{{ route('ra.branches.create') }}" method="POST">@csrf
            <div class="form-grid">
                <div class="field"><label for="newbranch">Branch name</label><input id="newbranch" name="name" value="{{ old('name') }}" required></div>
                <div class="field"><label>Address</label><input name="address" value="{{ old('address') }}"></div>
                <div class="field"><label>City</label><input name="city" value="{{ old('city') }}"></div>
                <div class="field"><label>Postcode</label><input name="postcode" value="{{ old('postcode') }}"></div>
                <div class="field"><label>Phone</label><input name="phone" value="{{ old('phone') }}"></div>
                <div class="field"><label>Email</label><input type="email" name="email" value="{{ old('email') }}"></div>
                <div class="field full"><label>Opening hours (optional)</label><textarea name="opening_hours" placeholder="Mon–Sat: 9:00–18:00">{{ old('opening_hours') }}</textarea></div>
            </div>
            <button type="submit" class="btn">Create branch →</button>
        </form>
    </div>
    @endif
@endsection
