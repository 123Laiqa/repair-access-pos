@extends('ra.layout')
@section('title','Privacy Lock')
@section('topbar','Privacy Lock')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Settings · Security</div><h1>Privacy Lock</h1>
<p class="sub">Close your POS to everyone straight away if you think someone has access who shouldn't. Nothing is deleted. Only Soft Access support can reopen it, after calling you back.</p></div></div>

<div class="card" style="margin-bottom:18px"><h2>What happens when you lock</h2>
<ul class="lock-impact">
<li><b>{{ $impact['staff_accounts'] }}</b> staff accounts, including yours, can't use the POS until it is restored.</li>
<li><b>{{ $impact['sessions'] }}</b> signed-in {{ \Illuminate\Support\Str::plural('session', $impact['sessions']) }} will be ended now.</li>
<li><b>{{ $impact['support_grants'] }}</b> open support {{ \Illuminate\Support\Str::plural('access', $impact['support_grants']) }} will be ended. After a restore, approve a new request if you need help.</li>
<li>Work in progress stays as it is: <b>{{ $impact['open_repairs'] }}</b> open {{ \Illuminate\Support\Str::plural('repair', $impact['open_repairs']) }} and <b>{{ $impact['stock_in_transit'] }}</b> stock {{ \Illuminate\Support\Str::plural('transfer', $impact['stock_in_transit']) }} in transit. Card payments and refunds already in progress still complete and are recorded.</li>
<li>Desktop tills: {{ $impact['desktop_tills'] ? $impact['desktop_tills'] . ' registered.' : 'none registered.' }} A till that is offline can't receive the lock until it reconnects, and stops after {{ $impact['offline_window_hours'] }} hours offline.</li>
<li>Your public website stays online unless you tick the box below.</li>
</ul>
</div>

<div class="card" style="margin-bottom:18px"><h2>Lock the POS</h2>
@if(!$mfaReady)
<p class="notice error">Set up your authenticator app first: the lock needs your password and a code. <a href="{{ route('ra.mfa.setup') }}">Set up two-step sign-in</a></p>
@else
<form method="POST" action="{{ route('ra.privacy_lock.lock') }}" autocomplete="off">@csrf
<div class="field"><label for="pl-name">Type your shop name to confirm: <b>{{ $shop->name }}</b></label><input id="pl-name" name="confirm_name" required maxlength="190" value="{{ old('confirm_name') }}"></div>
<div class="form-grid">
<div class="field"><label for="pl-password">Your password</label><input id="pl-password" type="password" name="password" required autocomplete="current-password"></div>
<div class="field"><label for="pl-code">Authenticator code</label><input id="pl-code" name="code" required inputmode="numeric" maxlength="20" autocomplete="one-time-code"></div>
</div>
<div class="field"><label for="pl-reason">Reason (optional, kept in the audit log)</label><input id="pl-reason" name="reason" maxlength="500" value="{{ old('reason') }}"></div>
<label class="check-row" style="display:flex;gap:8px;margin:10px 0"><input type="checkbox" name="website_offline" value="1" @checked(old('website_offline'))> <span>Also take my public website offline</span></label>
<label class="check-row" style="display:flex;gap:8px;margin:10px 0"><input type="checkbox" name="understood" value="1" required> <span>I understand everyone will be signed out and only Soft Access support can restore access.</span></label>
<button class="btn danger" type="submit">Lock POS now</button>
</form>
@endif
</div>

@if($history->isNotEmpty())
<div class="card"><h2>Previous locks</h2><div class="table-wrap"><table><thead><tr><th>Locked</th><th>Restored</th><th>Website</th></tr></thead><tbody>
@foreach($history as $h)<tr><td>{{ \Carbon\Carbon::parse($h->locked_at)->format('j M Y H:i') }}</td><td>{{ $h->restored_at ? \Carbon\Carbon::parse($h->restored_at)->format('j M Y H:i') : '—' }}</td><td>{{ $h->website_offline ? 'Taken offline' : 'Stayed online' }}</td></tr>@endforeach
</tbody></table></div></div>
@endif
@endsection
