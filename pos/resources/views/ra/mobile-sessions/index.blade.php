@extends('ra.layout')
@section('title','Signed-in phones')
@section('topbar','Signed-in phones')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Account</div><h1>Signed-in phones</h1><p class="sub">{{ $isOwner ? 'Phones signed in to the Repair Access app for anyone in your shop.' : 'Phones signed in to the Repair Access app with your account.' }} Signing a phone out takes effect the next time it connects.</p></div></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
<section class="card"><p class="tiny">Phones also sign out automatically when the password or two-step sign-in changes, the role changes, the account is archived, or after 14 days without use (60 days at most).</p>
<div class="table-wrap"><table><thead><tr>@if($isOwner)<th>Staff</th>@endif<th>Phone</th><th>Signed in</th><th>Last used</th><th></th></tr></thead><tbody>
@forelse($sessions as $s)<tr>@if($isOwner)<td>{{ $s->staff_name }}<div class="table-sub">{{ ucfirst($s->ra_role) }}</div></td>@endif<td>{{ $s->device_name }}<div class="table-sub">{{ str_starts_with($s->platform, 'ios') ? 'iPhone / iPad' : 'Android' }}</div></td>
<td>{{ \Illuminate\Support\Carbon::parse($s->created_at)->format('j M Y H:i') }}</td><td>{{ $s->last_used_at ? \Illuminate\Support\Carbon::parse($s->last_used_at)->format('j M H:i') : '—' }}</td>
<td><form method="post" action="{{ route('ra.mobile_sessions.revoke',$s->id) }}" onsubmit="return confirm('Sign this phone out?')">@csrf<button class="btn danger small" type="submit">Sign out</button></form></td></tr>
@empty<tr><td colspan="{{ $isOwner ? 5 : 4 }}" class="empty">No phones are signed in.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
