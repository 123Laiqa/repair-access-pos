@extends('ra.layout')
@section('title','New email address')
@section('topbar','Email Management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Email Management</div><h1>Create a new email address</h1>
<p class="sub">{{ $usage['used'] }} of {{ $usage['limit'] }} mailboxes used. New addresses can only be on your shop's own website domain.</p></div></div>
@include('ra.business_email._hub', ['hub' => 'mailboxes'])
@if(session('mailbox_created'))
<div class="card" data-mailbox-password style="border:2px solid var(--green,#16a34a)"><h2>{{ session('mailbox_created')['address'] }} is ready</h2>
<p>Password: <code style="font-size:18px;user-select:all">{{ session('mailbox_created')['password'] }}</code></p>
<p class="tiny">This password is shown only once. Copy it now and keep it safe: you need it to add this address to a phone or computer. The POS is already connected.</p></div>
@endif
@if($domains)
<form method="post" action="{{ route('ra.email.new-address.store') }}" class="card" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap">@csrf
<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key',$key) }}">
<div><label for="local_part">Address</label><input id="local_part" name="local_part" maxlength="64" value="{{ old('local_part', $requests->isEmpty() ? 'pos' : '') }}" placeholder="pos"></div>
<div><label for="domain">&nbsp;</label><select id="domain" name="domain">@foreach($domains as $d)<option value="{{ $d }}">@ {{ $d }}</option>@endforeach</select></div>
<div><label for="password">Password (optional)</label><input id="password" name="password" type="password" maxlength="64" autocomplete="new-password" placeholder="Optional" aria-describedby="password-help"></div>
<button class="btn" type="submit" @disabled($usage['available']<1)>Create address</button>
<p class="tiny" id="password-help" style="flex-basis:100%;margin:0" data-password-help><b>Password:</b> leave it empty and the POS makes a strong password and shows it to you once. If you type your own, use 12 or more characters with a capital letter, a small letter and a number. The new address works in the Mailbox straight away.</p>
@error('password')<div class="alert danger" style="flex-basis:100%">{{ $message }}</div>@enderror</form>
@else<p class="notice">Your shop has no website domain yet. Add your domain first, then come back here.</p>@endif
<div class="card"><h2>Requests</h2><div class="table-wrap"><table><thead><tr><th>Address</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($requests as $q)<tr><td>{{ $q->address }}</td>
<td>{{ ['requested'=>'Requested','working'=>'Being created','blocked'=>'Waiting: not set up yet','failed'=>'Could not be created','created'=>'Created'][$q->status] ?? $q->status }}@if($q->last_error && $q->status!=='created')<div class="table-sub">{{ $q->last_error }}</div>@endif</td>
<td>@if($q->status==='failed' && str_contains((string) $q->last_error,'already exists'))
<form method="post" action="{{ route('ra.email.new-address.retry',$q->id) }}" data-reset-existing onsubmit="return confirm('Reset the password for {{ e($q->address) }} and connect it to the POS? Phones or computers using the old password will be signed out.')">@csrf<input type="hidden" name="reset_existing" value="1"><button class="btn small" type="submit">Reset password and connect</button></form>
@elseif(in_array($q->status,['blocked','failed'],true))<form method="post" action="{{ route('ra.email.new-address.retry',$q->id) }}">@csrf<button class="btn light small" type="submit">Try again</button></form>@endif</td></tr>
@empty<tr><td colspan="3">No requests yet.</td></tr>@endforelse</tbody></table></div></div>
@include('ra.business_email._guide', ['domain' => $domains[0] ?? null, 'open' => false])
@endsection
