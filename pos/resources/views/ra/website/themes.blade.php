@extends('ra.layout')
@section('title', 'Themes')
@section('topbar', 'Website Management')
@section('content')
@php($live = $choice && $choice->published_theme ? $choice->published_theme.'@'.$choice->published_version : null)
@php($draft = $choice && $choice->draft_theme ? $choice->draft_theme.'@'.$choice->draft_version : null)
<div class="pagehead"><div><span class="eyebrow">Website Management</span><h1>Themes</h1>
<p class="sub">Pick a design for your website. Every theme uses your own logo, colours, branches, prices and stock. Preview privately first: nothing on your website changes until you publish.</p></div></div>
@if($errors->any())<p class="notice error" role="alert">⚠ {{ $errors->first() }}</p>@endif

<div class="card">
<p><b>Your website now:</b> {{ $live ? 'published theme '.$live : 'the standard design' }}@if($draft && $draft !== $live) · <b>Chosen, not published:</b> {{ $draft }}@endif</p>
@if($publishEnabled)
<div class="actions">
@if($draft && $draft !== $live)<form method="POST" action="{{ route('ra.website.themes.publish') }}" onsubmit="return confirm('Publish the chosen theme to your connected website?')">@csrf<button class="btn">Publish chosen theme</button></form>@endif
@if($live)<form method="POST" action="{{ route('ra.website.themes.unpublish') }}" onsubmit="return confirm('Go back to the standard design?')">@csrf<button class="btn light">Back to standard design</button></form>@endif
</div>
@else
<p class="tiny">Publishing to your website opens when the theme gallery is released. You can preview and choose now.</p>
@endif
</div>

<nav class="actions" aria-label="Theme type" style="margin-bottom:14px">
@foreach($categories as $key => $label)
<a class="btn {{ $tab === $key ? '' : 'light' }}" href="{{ route('ra.website.themes', ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }} ({{ $counts[$key] ?? 0 }})</a>
@endforeach
</nav>

<div class="grid two">
@forelse($themes as $t)
@php($key = $t['slug'].'@'.$t['version'])
<div class="card" style="margin:0">
<h2>{{ $t['name'] }} <span class="pill">{{ $t['version'] }}</span>
@if($key === $live)<span class="pill approved">✓ Live</span>@elseif($key === $draft)<span class="pill pending">Chosen</span>@endif
@if($t['status'] !== 'ready')<span class="pill pending">Coming soon</span>@endif</h2>
<p>{{ $t['description'] }}</p>
@if($t['source'])<p class="tiny">Design: {{ $t['source'] }}</p>@endif
@if($t['status'] === 'ready')
<div class="actions">
<a class="btn light" href="{{ route('ra.website.themes.preview', [$t['slug'], $t['version']]) }}" target="_blank" rel="noopener">Preview with my shop ↗</a>
@if($key !== $draft)<form method="POST" action="{{ route('ra.website.themes.choose') }}">@csrf<input type="hidden" name="theme" value="{{ $t['slug'] }}"><input type="hidden" name="version" value="{{ $t['version'] }}"><button class="btn">Choose this theme</button></form>@endif
</div>
@else
<p class="tiny">Being prepared. It will appear here ready to preview once it is packaged and tested.</p>
@endif
</div>
@empty
<div class="card empty"><span class="empty-icon">🎨</span><b>No {{ strtolower($categories[$tab]) }} themes yet</b>New designs appear here automatically.</div>
@endforelse
</div>
@endsection
