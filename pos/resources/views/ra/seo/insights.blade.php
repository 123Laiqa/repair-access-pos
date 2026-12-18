@extends('ra.layout')
@section('title', 'Search & visitors')
@section('topbar', 'Website settings')
@section('content')
@include('ra.seo.nav', ['active' => 'insights'])
@if(session('message'))<p class="notice" role="status">{{ session('message') }}</p>@endif
@if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif

@if(!$c)
<div class="card">
<h2>Search & visitors</h2>
<p>See how many people visit your website and how often it appears in Google searches, from Google Analytics and Google Search Console.
Repair Access only reads these figures. It cannot change anything in your Google account.</p>
@if($owner)
<form method="POST" action="{{ route('ra.seo.insights.connect') }}">@csrf<button class="btn btn-primary">Connect Google</button></form>
@else<p class="ra-muted">Ask the shop owner to connect Google.</p>@endif
</div>
@else
@if($c->provider === 'fake')<p class="notice" role="note"><strong>Sample figures.</strong> These are not your real numbers. They become real once the live Google connection is switched on.</p>@endif
@if($error)<p role="alert">{{ $error }}</p>@endif

@if($choices)
<form method="POST" action="{{ route('ra.seo.insights.choose') }}" class="card">@csrf
<h2>Choose your website</h2>
<label>Google Analytics property
<select name="property"><option value="">None</option>@foreach($choices['properties'] as $p)<option value="{{ $p['id'] }}" @selected($c->ga_property === $p['id'])>{{ $p['name'] }}</option>@endforeach</select></label>
@if(!$choices['properties'])<p class="ra-muted">No Analytics property was found for this Google account.</p>@endif
<label>Search Console site
<select name="site"><option value="">None</option>@foreach($choices['sites'] as $s)<option value="{{ $s['id'] }}" @selected($c->sc_site === $s['id'])>{{ $s['name'] }}</option>@endforeach</select></label>
@if(!$choices['sites'])<p class="ra-muted">No verified Search Console site was found for this Google account.</p>@endif
@if($owner)<button class="btn btn-primary">Save</button>@endif
</form>
@endif

@if($report)
<nav class="ra-actions" aria-label="Date range">
@foreach($ranges as $k => $label)<a class="btn{{ $range === $k ? ' btn-primary' : '' }}" href="{{ route('ra.seo.insights', ['range' => $k, 'tab' => $tab]) }}" @if($range === $k) aria-current="page" @endif>{{ $label }}</a>@endforeach
<a class="btn{{ $tab === 'countries' ? ' btn-primary' : '' }}" href="{{ route('ra.seo.insights', ['range' => $range, 'tab' => $tab === 'countries' ? 'overview' : 'countries']) }}">{{ $tab === 'countries' ? 'Overview' : 'Countries' }}</a>
</nav>
<p class="ra-muted">{{ $report['from'] === $report['to'] ? \Carbon\Carbon::parse($report['from'])->format('j M Y') : \Carbon\Carbon::parse($report['from'])->format('j M').' – '.\Carbon\Carbon::parse($report['to'])->format('j M Y') }}.
@if($report['search'] !== null) Google search figures usually arrive two to three days late, so Today and Yesterday may show little.@endif</p>
@foreach($report['errors'] ?? [] as $e)<p role="alert">{{ $e }}</p>@endforeach

@if($tab === 'overview')
<div class="card"><h2>Website visitors</h2>
@if($report['analytics'])
<div class="ra-actions"><div><strong style="font-size:24px">{{ number_format($report['analytics']['visitors']) }}</strong><div class="ra-muted">visitors</div></div>
<div><strong style="font-size:24px">{{ number_format($report['analytics']['visits']) }}</strong><div class="ra-muted">visits</div></div>
<div><strong style="font-size:24px">{{ number_format($report['analytics']['pageViews']) }}</strong><div class="ra-muted">pages viewed</div></div></div>
@else<p class="ra-muted">No Analytics property chosen.</p>@endif
</div>
<div class="card"><h2>Google search</h2>
@if($report['search'])
<div class="ra-actions"><div><strong style="font-size:24px">{{ number_format($report['search']['clicks']) }}</strong><div class="ra-muted">clicks to your site</div></div>
<div><strong style="font-size:24px">{{ number_format($report['search']['impressions']) }}</strong><div class="ra-muted">times shown in Google</div></div>
<div><strong style="font-size:24px">{{ $report['search']['ctr'] }}%</strong><div class="ra-muted">click rate</div></div>
<div><strong style="font-size:24px">{{ $report['search']['position'] ?: '–' }}</strong><div class="ra-muted">average position</div></div></div>
@if($report['search']['queries'])<h3>Top searches</h3><table><thead><tr><th>Search</th><th>Clicks</th><th>Shown</th></tr></thead><tbody>
@foreach($report['search']['queries'] as $q)<tr><td>{{ $q['query'] }}</td><td>{{ number_format($q['clicks']) }}</td><td>{{ number_format($q['impressions']) }}</td></tr>@endforeach</tbody></table>@endif
@else<p class="ra-muted">No Search Console site chosen.</p>@endif
</div>
@else
<div class="card"><h2>Countries</h2>
@if($report['analytics'] && $report['analytics']['countries'])<h3>Visitors</h3><table><thead><tr><th>Country</th><th>Visitors</th><th>Visits</th></tr></thead><tbody>
@foreach($report['analytics']['countries'] as $row)<tr><td>{{ $row['country'] ?: 'Unknown' }}</td><td>{{ number_format($row['visitors']) }}</td><td>{{ number_format($row['visits']) }}</td></tr>@endforeach</tbody></table>@endif
@if($report['search'] && $report['search']['countries'])<h3>Google search</h3><table><thead><tr><th>Country</th><th>Clicks</th><th>Shown</th></tr></thead><tbody>
@foreach($report['search']['countries'] as $row)<tr><td>{{ $row['country'] }}</td><td>{{ number_format($row['clicks']) }}</td><td>{{ number_format($row['impressions']) }}</td></tr>@endforeach</tbody></table>@endif
@if(!($report['analytics']['countries'] ?? null) && !($report['search']['countries'] ?? null))<p class="ra-muted">No country figures for this period.</p>@endif
</div>
@endif
@endif

@if($owner)
<div class="card ra-actions">
@if($c->ga_property || $c->sc_site)<a class="btn" href="{{ route('ra.seo.insights', ['change' => 1]) }}">Change website</a>@endif
<form method="POST" action="{{ route('ra.seo.insights.disconnect') }}">@csrf<button class="btn">Disconnect Google</button></form>
</div>
@endif
@endif
@endsection
