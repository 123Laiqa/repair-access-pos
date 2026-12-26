@extends('ra.layout')
@section('title','Shut down')
@section('topbar','Shut down')
@section('content')
@php
    $website = \App\Services\RaShutdown::WEBSITE; $trade = \App\Services\RaShutdown::TRADE;
    $mode = old('website_mode', $saved->website_mode); $tradeMode = old('trade_mode', $saved->trade_mode);
    $does = ['pause' => 'Customers can still see your website. New bookings, orders, sell requests, quotes and payments are paused.',
        'open' => 'Bookings and orders keep coming in. Nobody can deal with them until you reopen, so they will pile up.',
        'offline' => 'Your website shows a short "not available" page.'];
    $s = fn (int $n, string $one, ?string $many = null) => $n.' '.($n === 1 ? $one : ($many ?? $one.'s'));
@endphp
<style>
.sd{max-width:760px;display:grid;grid-template-columns:minmax(0,1fr);gap:18px}.sd h2{margin-top:0}.sd ul{margin:0;padding-left:20px;display:grid;gap:6px}.sd .check{display:flex;gap:10px;align-items:flex-start;margin:12px 0}.sd .check input{width:20px;height:20px;min-height:0;flex:none;margin:1px 0 0}
.sd .does{background:#f3f7fb;border-radius:10px;padding:10px 12px;margin:8px 0 0}.sd .warn{background:#fff4e5}.sd select{width:100%;min-width:0;max-width:100%;text-overflow:ellipsis}.sd .row{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.sd summary{cursor:pointer;font-weight:700;min-height:44px;display:flex;align-items:center}
.sd .code{font:700 26px/1.3 ui-monospace,monospace;letter-spacing:.06em;user-select:all;overflow-wrap:anywhere}.sd .btn.danger{background:#b3261e;border-color:#b3261e;color:#fff}
</style>
<div class="pagehead"><div><div class="eyebrow">Settings · Security</div><h1>Shut down my POS</h1>
<p class="sub">Closes your POS for everyone in {{ $shop->name }} straight away. Nothing is deleted, and you can reopen it yourself at any time.</p></div></div>
<div class="sd">
<form method="POST" action="{{ route('ra.shutdown.shut') }}" autocomplete="off" class="card" data-shutdown>@csrf
<h2>1. Your website while the POS is shut</h2>
@if($saved->skip_choice && !$errors->any())
<div class="row" data-chosen><p style="margin:0;flex:1 1 260px"><b>{{ $website[$mode] }}</b>@if($trades)<br>{{ $trade[$tradeMode] }}@endif</p><button type="button" class="btn light small" data-change>Change</button></div>
@endif
<div data-choice @if($saved->skip_choice && !$errors->any()) hidden @endif>
<div class="field"><label for="sd-web">Choose one</label><select id="sd-web" name="website_mode">@foreach($website as $k => $label)<option value="{{ $k }}" @selected($mode === $k)>{{ $loop->iteration }}. {{ $label }}</option>@endforeach</select></div>
@if($trades)<div class="field"><label for="sd-trade">Orders from your invited shops</label><select id="sd-trade" name="trade_mode">@foreach($trade as $k => $label)<option value="{{ $k }}" @selected($tradeMode === $k)>{{ $label }}</option>@endforeach</select></div>@endif
</div>
@foreach($does as $k => $text)<p class="does {{ $k === 'open' ? 'warn' : '' }}" data-does="{{ $k }}" @if($mode !== $k) hidden @endif>{{ $text }}</p>@endforeach

<h2 style="margin-top:24px">2. What happens now</h2>
<ul>
<li><b>{{ $s(count($impact['branches']), 'branch', 'branches') }}</b>: {{ implode(', ', $impact['branches']) ?: 'none' }}</li>
<li><b>{{ $s($impact['staff_accounts'], 'person', 'people') }}</b> can't use the POS, including you. {{ $s($impact['sessions'], 'signed-in computer') }} and {{ $s($impact['phones'], 'phone') }} are signed out now.</li>
@if($impact['desktop_tills'])<li>{{ $s($impact['desktop_tills'], 'desktop till') }}. A till that is offline carries on for up to {{ $impact['offline_window_hours'] }} hours, until it connects again.</li>@endif
@if($impact['support_grants'] || $impact['live_support'])<li>Support access ends: {{ $impact['support_grants'] }} open, {{ $s($impact['live_support'], 'live session') }}.</li>@endif
<li>Waiting for you when you reopen: {{ $s($impact['open_repairs'], 'open repair') }}, {{ $s($impact['web_orders'], 'website request') }}, {{ $s($impact['stock_in_transit'], 'stock transfer') }}@if($trades), {{ $s($impact['trade_orders'], 'trade order') }}@endif.</li>
<li>@if($impact['payments']){{ $s($impact['payments'], 'card payment') }} in progress. @endif Payments and refunds already started still finish and are recorded.</li>
@if($trades)<li>Your {{ $s($impact['invited_shops'], 'invited shop') }} keep their own POS. Nothing changes for them except new orders to you, if you pause those.</li>@endif
</ul>

<h2 style="margin-top:24px">3. Confirm</h2>
<div class="field"><label for="sd-name">Type your shop name: <b>{{ $shop->name }}</b></label><input id="sd-name" name="confirm_name" required maxlength="190" value="{{ old('confirm_name') }}"></div>
<div class="form-grid">
<div class="field"><label for="sd-pass">Your password</label><input id="sd-pass" type="password" name="password" required autocomplete="current-password"></div>
@if($mfa)<div class="field"><label for="sd-code">Authenticator code</label><input id="sd-code" name="code" required maxlength="40" autocomplete="one-time-code"></div>@endif
</div>
<div class="field"><label for="sd-why">Reason (optional)</label><input id="sd-why" name="reason" maxlength="500" value="{{ old('reason') }}"></div>
<label class="check"><input type="checkbox" name="understood" value="1" required> <span>I understand everyone in {{ $shop->name }} is signed out and nobody can use the POS until it is reopened. I have my backup code.</span></label>
@unless($saved->passcode_hash)<p class="does warn">You need a backup code first. <a href="#passcode">Get my backup code</a></p>@endunless
<div class="row"><button class="btn danger" type="submit" @disabled(!$saved->passcode_hash)>Shut down my POS now</button><a class="btn light" href="{{ route('ra.home') }}">Cancel</a></div>
</form>

<div class="card"><h2>How to reopen</h2><p>Any one of these is enough:</p><ul>
<li>Go to <b>{{ preg_replace('~^https?://~', '', route('ra.reopen')) }}</b> and type your backup code.</li>
<li>Go to the same page and sign in with your owner email and password{{ $mfa ? ', and your two-step code' : '' }}.</li>
<li>Contact support and give them your backup code.</li></ul></div>

<div class="card" id="passcode"><h2>Your backup code</h2>
@if($passcode)
<p>Write this down now. It is shown only once, and we have emailed it to you.</p><p class="code" data-private>{{ $passcode }}</p>
@else
<p>{{ $saved->passcode_hash ? 'You have a backup code, sent on '.\Carbon\Carbon::parse($saved->passcode_made_at)->format('j M Y').'.' : 'You have no backup code yet.' }} It opens your POS again after a shutdown, even if you forget your sign-in. It works once. We don't send it when you shut down, so keep it somewhere safe.</p>
@endif
<details @if(!$saved->passcode_hash || ($errors->any() && !old('confirm_name'))) open @endif><summary>{{ $saved->passcode_hash ? 'Lost it? Get a new backup code' : 'Get my backup code' }}</summary>
<form method="POST" action="{{ route('ra.shutdown.passcode') }}" autocomplete="off">@csrf
<div class="form-grid"><div class="field"><label for="pc-pass">Your password</label><input id="pc-pass" type="password" name="password" required autocomplete="current-password"></div>
@if($mfa)<div class="field"><label for="pc-code">Authenticator code</label><input id="pc-code" name="code" required maxlength="40" autocomplete="one-time-code"></div>@endif</div>
<button class="btn light" type="submit">Email it to me</button></form></details></div>

<div class="card"><h2>Shutdown preferences</h2>
<form method="POST" action="{{ route('ra.shutdown.settings') }}">@csrf
<div class="field"><label for="pf-web">My usual website choice</label><select id="pf-web" name="website_mode">@foreach($website as $k => $label)<option value="{{ $k }}" @selected($saved->website_mode === $k)>{{ $label }}</option>@endforeach</select></div>
@if($trades)<div class="field"><label for="pf-trade">My usual choice for invited shops</label><select id="pf-trade" name="trade_mode">@foreach($trade as $k => $label)<option value="{{ $k }}" @selected($saved->trade_mode === $k)>{{ $label }}</option>@endforeach</select></div>@endif
<input type="hidden" name="skip_choice" value="0"><label class="check"><input type="checkbox" name="skip_choice" value="1" @checked($saved->skip_choice)> <span>Don't ask me to choose again. You still type your shop name and password each time.</span></label>
<button class="btn light" type="submit">Save preferences</button></form></div>

@if($history->isNotEmpty())
<div class="card"><h2>Earlier shutdowns</h2><div class="table-wrap"><table><thead><tr><th>Shut down</th><th>Reopened</th><th>How</th></tr></thead><tbody>
@foreach($history as $h)<tr><td>{{ \Carbon\Carbon::parse($h->locked_at)->timezone('Europe/London')->format('j M Y H:i') }}</td><td>{{ $h->restored_at ? \Carbon\Carbon::parse($h->restored_at)->timezone('Europe/London')->format('j M Y H:i') : '—' }}</td><td>{{ ['login' => 'Owner sign-in', 'passcode' => 'Backup code', 'support' => 'Support, with the backup code'][$h->restored_how] ?? 'Support' }}</td></tr>@endforeach
</tbody></table></div></div>
@endif
</div>
<script>
(() => {
    const f = document.querySelector('[data-shutdown]'), web = f.querySelector('#sd-web');
    const show = () => f.querySelectorAll('[data-does]').forEach(p => p.hidden = p.dataset.does !== web.value);
    web.addEventListener('change', show); show();
    f.querySelector('[data-change]')?.addEventListener('click', () => { f.querySelector('[data-chosen]').remove(); f.querySelector('[data-choice]').hidden = false; web.focus(); });
    f.addEventListener('submit', () => { const b = f.querySelector('.btn.danger'); b.disabled = true; b.textContent = 'Shutting down…'; });
})();
</script>
@endsection
