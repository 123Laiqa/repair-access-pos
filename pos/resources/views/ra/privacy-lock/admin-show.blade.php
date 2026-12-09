@extends('ra.layout')
@section('title','Privacy lock')
@section('topbar','Privacy locks')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super Admin · Privacy lock #{{ $lock->id }}</div><h1>{{ $shop->name }}</h1>
<p class="sub">Locked {{ \Carbon\Carbon::parse($lock->locked_at)->format('j M Y H:i') }} by the owner. Website {{ $lock->website_offline ? 'taken offline' : 'still online' }}. {{ $lock->sessions_ended }} sessions ended, {{ $lock->grants_revoked }} support accesses ended.</p></div>
<a class="btn light" href="{{ route('ra.admin.privacy_locks') }}">All locks</a></div>

@if($lock->status === 'restored')
<div class="card"><p>Restored {{ \Carbon\Carbon::parse($lock->restored_at)->format('j M Y H:i') }} by {{ $names[$lock->restored_by] ?? 'staff' }}, after verification by {{ $names[$lock->verified_by] ?? 'staff' }}.</p></div>
@else
<div class="card" style="margin-bottom:18px"><h2>Step 1 — Call back and verify the owner</h2>
<p>Call the owner back on the number on file, never on a number given in the request: <b>{{ $shop->phone ?: 'No phone number on file' }}</b>.</p>
@if(!$shop->phone)<p class="notice error">There is no phone number on file. Don't restore from an inbound request alone; escalate.</p>@endif
<p class="tiny">Owner account: {{ $owner->name ?? '—' }} · {{ $owner && $owner->mfa_enabled_at ? 'authenticator set up' : 'no authenticator — use the email code' }}</p>
@if($lock->status === 'locked')
<form method="POST" action="{{ route('ra.admin.privacy_locks.email_code', $lock->id) }}" style="margin-bottom:12px">@csrf<button class="btn light small" type="submit">Email a restore code to the owner</button> <span class="tiny">Sent only to the owner's address on file. Expires in 15 minutes.</span></form>
<form method="POST" action="{{ route('ra.admin.privacy_locks.verify', $lock->id) }}" autocomplete="off">@csrf
<label class="check-row" style="display:flex;gap:8px;margin:8px 0"><input type="checkbox" name="callback_confirmed" value="1" required> <span>I called the owner back on the number on file above and spoke to them.</span></label>
<div class="field"><label for="pl-note">Call note (time, who you spoke to)</label><input id="pl-note" name="callback_note" required maxlength="250"></div>
<fieldset style="border:0;padding:0;margin:0 0 10px"><legend class="tiny">Code the owner read to you</legend>
<label class="check-row" style="display:inline-flex;gap:6px;margin-right:14px"><input type="radio" name="method" value="mfa" @checked($owner && $owner->mfa_enabled_at) @disabled(!($owner && $owner->mfa_enabled_at))> Authenticator code</label>
<label class="check-row" style="display:inline-flex;gap:6px"><input type="radio" name="method" value="email_code" @checked(!($owner && $owner->mfa_enabled_at))> Emailed restore code</label></fieldset>
<div class="field"><label for="pl-code">Code</label><input id="pl-code" name="code" required inputmode="numeric" maxlength="20"></div>
<button class="btn" type="submit">Record verification</button></form>
@else
<p><span class="pill ok">Verified</span> by {{ $names[$lock->verified_by] ?? 'staff' }} at {{ \Carbon\Carbon::parse($lock->verified_at)->format('j M Y H:i') }} ({{ $lock->verification_method === 'mfa' ? 'authenticator code' : 'emailed code' }}). Note: {{ $lock->callback_note }}</p>
@endif
</div>

<div class="card"><h2>Step 2 — Second approval and restore</h2>
@if($lock->status !== 'verified')<p class="muted">Available after the owner is verified.</p>
@elseif((int) $lock->verified_by === (int) $staff->id)<p class="muted">You verified the owner, so a different Soft Access staff member must approve the restore.</p>
@else
<form method="POST" action="{{ route('ra.admin.privacy_locks.restore', $lock->id) }}">@csrf
<label class="check-row" style="display:flex;gap:8px;margin:8px 0"><input type="checkbox" name="confirm" value="1" required> <span>I have checked the verification above and approve restoring this shop's POS.</span></label>
<button class="btn" type="submit">Restore POS</button></form>
@endif
</div>
@endif
@endsection
