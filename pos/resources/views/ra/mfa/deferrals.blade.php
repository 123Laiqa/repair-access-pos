@extends('ra.layout')
@section('title', 'Authenticator setup window')
@section('topbar', 'Authenticator setup window')
@section('content')
@php($uk = fn ($t) => \Illuminate\Support\Carbon::parse($t, 'UTC')->setTimezone('Europe/London')->format('j M Y H:i'))
@php($ends = ['enrolled' => 'Set up', 'revoked' => 'Ended by Soft Access', 'expired' => 'Deadline reached'])
<div class="pagehead"><div><div class="eyebrow">Super Admin · Sign-in</div><h1>Authenticator setup window</h1>
<p class="sub">Let a new shop owner or manager sign in and set up their authenticator later, for up to {{ \App\Services\RaMfaDeferral::DAYS }} days from when the account was created. The deadline never moves. Adding staff, changing sign-in emails and giving access still need the authenticator. Super Admin, support identities and accounts that set up or reset an authenticator before always keep the normal rule.</p></div></div>
<div class="card" style="margin-bottom:18px"><h2>New accounts without an authenticator</h2><div class="table-wrap"><table class="mw-table"><thead><tr><th>Account</th><th>Shop</th><th>Created</th><th>Deadline if given</th><th></th></tr></thead><tbody>
@forelse($eligible as $e)@php($u = $e['user'])
<tr><td>{{ $u->name }}<div class="table-sub">{{ $u->email }} · {{ ucfirst($u->ra_role) }}</div></td><td>{{ $shops[$u->ra_shop_id] ?? '—' }}</td><td>{{ $uk($u->created_at) }}</td>
<td>{{ $uk(\Illuminate\Support\Carbon::parse($u->created_at)->addDays(\App\Services\RaMfaDeferral::DAYS)) }}</td>
<td>@if($e['why'])<span class="table-sub">{{ $e['why'] }}</span>@else
<form method="POST" action="{{ route('ra.admin.mfa_windows.grant') }}" class="mw-form">@csrf<input type="hidden" name="user_id" value="{{ $u->id }}">
<input name="reason" maxlength="300" placeholder="Reason (optional)" aria-label="Reason for {{ $u->name }}"><button class="btn small">Allow setup later</button></form>@endif</td></tr>
@empty<tr><td colspan="5" class="empty">No new shop owner or manager accounts without an authenticator.</td></tr>@endforelse
</tbody></table></div></div>
<div class="card"><h2>Windows given</h2><div class="table-wrap"><table class="mw-table"><thead><tr><th>Account</th><th>Shop</th><th>Given by</th><th>From</th><th>Deadline</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($rows as $w)
<tr><td>{{ $w->user_name }}<div class="table-sub">{{ $w->user_email }}</div></td><td>{{ $w->shop_name }}</td><td>{{ $w->granted_name }}@if($w->reason)<div class="table-sub">{{ $w->reason }}</div>@endif</td>
<td>{{ $uk($w->starts_at) }}</td><td>{{ $uk($w->expires_at) }}</td>
<td>@if($w->ended_at){{ $ends[$w->end_reason] ?? 'Ended' }}<div class="table-sub">{{ $uk($w->ended_at) }}@if($w->ended_name && $w->end_reason === 'revoked') · {{ $w->ended_name }}@endif</div>@else<span class="pill warn">Open</span>@endif</td>
<td>@unless($w->ended_at)<form method="POST" action="{{ route('ra.admin.mfa_windows.revoke', $w->id) }}">@csrf<button class="btn light small">End now</button></form>@endunless</td></tr>
@empty<tr><td colspan="7" class="empty">No windows given yet.</td></tr>@endforelse
</tbody></table></div></div>
<style>.mw-form{display:flex;flex-wrap:wrap;gap:6px;margin:0}.mw-form input{width:170px}@media (max-width:760px){table.mw-table{min-width:0}table.mw-table thead{display:none}table.mw-table tr{display:block;border-bottom:1px solid #e5e7eb;padding:8px 0}table.mw-table td{display:block;border:0;padding:4px 0}}</style>
@endsection
