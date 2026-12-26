@extends('ra.layout')
@section('title', 'Go live')
@section('topbar', 'Website Management')
@section('content')
<p><a class="btn light small" href="{{ route('ra.website.hub') }}">← Website Management</a></p>
<div class="pagehead"><div><span class="eyebrow">Website Management</span><h1>Go live</h1>
<p class="sub">Choose a theme, look at it on your preview address, then put it on your main website.</p></div></div>
@if($errors->any())<p class="notice error" role="alert">⚠ {{ $errors->first() }}</p>
@endif
<style>.gl{max-width:780px}.gl h2{margin:0 0 6px;font-size:18px}.gl .actions{margin-top:12px}.gl ul{margin:8px 0 0;padding-left:20px}.gl li{margin:4px 0;overflow-wrap:anywhere}.gl label{display:flex;gap:10px;align-items:flex-start;margin-top:12px}.gl label input{width:auto;margin-top:4px;flex:none}.gl b{overflow-wrap:anywhere}</style>

<div class="card gl" data-step="theme"><h2>1. Your theme</h2>
@if($s['theme'])<p><b>{{ $s['theme']['name'] }}</b></p>
@else<p>You have not added a theme yet.</p>
@endif
<div class="actions"><a class="btn {{ $s['theme'] ? 'light' : '' }}" href="{{ route('ra.website.themes') }}">{{ $s['theme'] ? 'Change theme' : 'Choose a theme' }}</a></div></div>

<div class="card gl" data-step="preview"><h2>2. Check your preview</h2>
@if(!$s['theme'])<p>Your theme shows here once you have chosen it.</p>
@elseif($s['preview'] && $shows === false)<p><b>{{ $s['preview'] }}</b> does not show {{ $s['theme']['name'] }} yet. An older website may still be there.</p>
<form method="POST" action="{{ route('ra.website.themes.golive.preview') }}" onsubmit="var b=this.querySelector('button');b.disabled=true;b.textContent='Working. This can take a minute…'">@csrf
<div class="actions"><button class="btn">Show my theme on my preview address</button> <a class="btn light" href="{{ route('ra.website.themes.preview', [$s['theme']['slug'], $s['theme']['version']]) }}" target="_blank" rel="noopener">Preview with my shop ↗</a></div></form>
<p class="tiny">The files that are there now are kept, and they go back by themselves if a check fails. Your main website is not changed.</p>
@elseif($s['preview'])<p><b>{{ $s['preview'] }}</b> shows {{ $s['theme']['name'] }} with your own shop details. Customers do not see this address.</p>
<div class="actions"><a class="btn light" href="https://{{ $s['preview'] }}/" target="_blank" rel="noopener">Open my preview ↗</a></div>
@else<p>Your shop has no preview address yet. Ask Repair Access support to set one up. You can still see the theme with your shop details here.</p>
<div class="actions"><a class="btn light" href="{{ route('ra.website.themes.preview', [$s['theme']['slug'], $s['theme']['version']]) }}" target="_blank" rel="noopener">Preview with my shop ↗</a></div>
@endif</div>

@if($oldSite ?? null)<div class="card gl" data-step="old-website"><h2>Your old website's prices</h2>
@if($oldSite === 'ask')<p>Before you go live, choose which prices to keep: the ones on your old website or the ones in your POS.</p>
<div class="actions"><a class="btn" href="{{ route('ra.site-copy') }}">Compare my prices</a></div>
@else<p>You have chosen your prices.</p><div class="actions"><a class="btn light" href="{{ route('ra.site-copy') }}">See them again</a></div>
@endif</div>
@endif
<div class="card gl" id="golive" data-step="live"><h2>3. Your main website</h2>
@if($s['connected'])
<p><b>{{ $s['domain'] }}</b> now shows: <b>{{ $s['live'] }}</b></p>
@if($s['theme'])
<form method="POST" action="{{ route('ra.website.themes.golive.submit') }}">@csrf
<input type="hidden" name="confirm" value="1">
<div class="actions"><button class="btn">{{ $s['same'] ? 'Update my website' : 'Put '.$s['theme']['name'].' on my website' }}</button></div>
@if($s['same'])<p class="tiny">Use this after you change your logo, colours or font.</p>
@endif
</form>
@endif
@elseif(!$s['domain'])
<p>Your main domain is not ready to connect yet. Repair Access support first sets up a preview address on your domain. After that you can go live here yourself.</p>
@elseif($s['record'] && $s['record']->status === 'needs_help')
<p class="notice error">The last change on {{ $s['domain'] }} did not finish. Please contact Repair Access support. The backup of your old website is safe.</p>
@else
<p><b>{{ $s['domain'] }}</b> still shows your old website. Going live puts your theme there.</p>
<ul><li>Your old website is kept, and you can put it back on this page.</li><li>Your email is not changed.</li><li>If a check fails, your old website goes back by itself.</li><li>Links to pages of your old website will open the new one.</li><li>Real orders and bookings from the new website come into your POS.</li></ul>
@if($check)<ul data-checks>@foreach($check['checks'] as $c)<li>{{ $c['ok'] ? '✅' : '❌' }} {{ $c['label'] }}@if(!$c['ok'])<br><span class="tiny">{{ $c['detail'] }}</span>@endif</li>@endforeach</ul>
@if($check['ok'])<p class="notice">Everything is ready.</p>
@endif
@endif
@if($s['theme'])
<form method="POST" action="{{ route('ra.website.themes.golive.submit') }}" onsubmit="var b=this.querySelector('button');b.disabled=true;b.textContent='Going live. This can take a minute…'">@csrf
<label><input type="checkbox" name="confirm" value="1" required> <span>I have checked my preview. Replace the website on {{ $s['domain'] }} with {{ $s['theme']['name'] }}.</span></label>
<div class="actions"><button class="btn">Go live</button> <a class="btn light" href="{{ route('ra.website.themes.golive', ['check' => 1]) }}#golive">Check if I’m ready</a></div></form>
@endif
@endif
</div>

@if($s['connected'] && ($s['previous'] || $s['restorable']))
<div class="card gl" data-step="back"><h2>Go back</h2>
<div class="actions">
@if($s['previous'])<form method="POST" action="{{ route('ra.website.themes.golive.rollback') }}" onsubmit="return confirm(this.dataset.ask)" data-ask="Put your main website back on {{ $s['previous'] }}?">@csrf<button class="btn light">Back to {{ $s['previous'] }}</button></form>
@endif
@if($s['restorable'])<form method="POST" action="{{ route('ra.website.themes.golive.rollback') }}" onsubmit="return confirm('Put your old website back on your main domain?')">@csrf<input type="hidden" name="what" value="old_website"><button class="btn light">Put my old website back</button></form>
@endif
</div></div>
@endif
@endsection
