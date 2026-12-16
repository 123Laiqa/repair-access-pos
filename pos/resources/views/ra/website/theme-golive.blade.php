@extends('ra.layout')
@section('title', 'Go live on my main domain')
@section('topbar', 'Website Management')
@section('content')
<div class="pagehead"><div><span class="eyebrow">Theme Store</span><h1>Go live on my main domain</h1>
<p class="sub">Your main website keeps its current design until every check below passes. Page addresses stay the same: only the design changes.</p></div></div>
@if($errors->any())<p class="notice error" role="alert">⚠ {{ $errors->first() }}</p>
@endif
@if(!$site || $site->status !== 'installed')
<div class="card"><p>Choose a design in the <a href="{{ route('ra.website.themes') }}">Theme Shop</a> first. It is installed on your theme site before it can go live.</p></div>
@elseif(!$domains)
<div class="card"><p>Your shop has no main domain set up yet. Ask Repair Access support to add it.</p></div>
@else
<div class="card" id="golive-target" style="max-width:780px">
<dl>
<dt>Design</dt><dd>{{ $theme['name'] ?? $site->theme_slug }} {{ $site->version }} (now on {{ $site->subdomain }})</dd>
<dt>Main domain</dt><dd>@if(count($domains) > 1)<form method="GET">@foreach($domains as $d)<label><input type="radio" name="domain" value="{{ $d }}" @checked($d === $domain) onchange="this.form.submit()"> {{ $d }}</label> @endforeach</form>@else<b>{{ $domain }}</b>@endif</dd>
<dt>Rolls back to</dt><dd>{{ $rollback['label'] }}</dd>
<dt>Prove you own the domain</dt><dd>Add a TXT record at <code>_repairaccess.{{ $domain }}</code> with the value <code>{{ $token }}</code></dd>
@if($site->live_at)<dt>Live now</dt><dd>{{ $site->live_domain }} since {{ \Illuminate\Support\Carbon::parse($site->live_at)->format('j M Y H:i') }}</dd>
@endif
</dl>
<div class="actions"><a class="btn light" href="{{ route('ra.website.themes.golive', ['domain' => $domain, 'check' => 1]) }}">Run the checks</a></div>
@if($checks)
<table id="golive-checks"><tbody>@foreach($checks as $c)<tr><td>{{ $c['ok'] ? '✅' : '❌' }}</td><td><b>{{ $c['label'] }}</b><br><span class="tiny">{{ $c['detail'] }}</span></td></tr>@endforeach</tbody></table>
@endif
<form method="POST" action="{{ route('ra.website.themes.golive.submit') }}">@csrf
<input type="hidden" name="domain" value="{{ $domain }}">
<label><input type="checkbox" name="confirm" value="1"> Switch <b>{{ $domain }}</b> to {{ $theme['name'] ?? $site->theme_slug }}</label>
<div class="actions"><button class="btn">Go live</button></div>
</form>
@if($site->live_at)
<form method="POST" action="{{ route('ra.website.themes.golive.rollback') }}" onsubmit="return confirm('Put your main domain back on {{ $site->previous_theme === 'standard' ? 'the standard design' : $site->previous_theme }}?')">@csrf<button class="btn light">Roll back</button></form>
@endif
</div>
@endif
@endsection
