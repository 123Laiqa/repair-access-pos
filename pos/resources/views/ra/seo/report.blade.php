@extends('ra.layout')
@section('title', 'Monthly profile report')
@section('topbar', 'Website settings')
@section('content')
@include('ra.seo.nav', ['active' => 'report'])

<div class="card">
<h2>Monthly report · {{ $branch->name }} · {{ \Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') }}</h2>
<form method="GET" action="{{ route('ra.seo.report') }}">
@if($branches->count() > 1)<label>Branch <select name="branch">@foreach($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch->id)>{{ $b->name }}</option>@endforeach</select></label>@else<input type="hidden" name="branch" value="{{ $branch->id }}">@endif
<label>Month <select name="month">@foreach($months as $m)<option value="{{ $m }}" @selected($m === $month)>{{ \Carbon\CarbonImmutable::parse($m.'-01')->format('F Y') }}</option>@endforeach</select></label>
<button class="btn">Show</button></form>
</div>

@if(!$snap)
<div class="card"><p class="ra-muted">No report was saved for this month. Reports are saved whenever this page is opened during the month.</p></div>
@else
<div class="card"><h2>Profile</h2>
<p style="font-size:1.4em"><strong>{{ $snap->score }}%</strong> complete</p>
@if($history->count() > 1)<p class="ra-muted">Earlier months: @foreach($history as $h)@if($h->month !== $month){{ \Carbon\CarbonImmutable::parse($h->month.'-01')->format('M Y') }} {{ $h->score }}%@if(!$loop->last) · @endif @endif @endforeach</p>@endif
<table class="stack"><tbody>
<tr><td>Profile changes approved</td><td>{{ $metrics['profile_changes'] ?? 0 }}</td></tr>
<tr><td>Google posts approved</td><td>{{ $metrics['posts'] ?? 0 }}</td></tr>
<tr><td>Promotions approved</td><td>{{ $metrics['promotions'] ?? 0 }}</td></tr>
<tr><td>Customer photos and videos approved</td><td>{{ $metrics['media'] ?? 0 }}</td></tr>
<tr><td>Directory listings live</td><td>{{ $metrics['listings_live'] ?? 0 }}@if(($metrics['listings_mismatched'] ?? 0) > 0) ({{ $metrics['listings_mismatched'] }} with details to fix)@endif</td></tr>
<tr><td>Links to your website (live)</td><td>{{ $metrics['backlinks_live'] ?? 0 }}</td></tr>
</tbody></table>
<p class="ra-muted">Last updated {{ \Carbon\Carbon::parse($snap->updated_at)->format('j M Y H:i') }}.</p>
</div>

<div class="card"><h2>Google performance</h2>
@if(!empty($metrics['google']))
<table class="stack"><tbody>@foreach($metrics['google'] as $k => $v)@if(!is_array($v))<tr><td>{{ ucfirst(str_replace('_', ' ', $k)) }}</td><td>{{ $v }}</td></tr>@endif @endforeach</tbody></table>
@else<p class="ra-muted">Calls, direction requests, website clicks, how many people found you and the words they searched will appear here once the shop's Google profile is connected. That needs Google to approve API access first.</p>@endif
</div>
@endif

<div class="card"><h2>Next steps</h2>
@if(!$tips)<p>Nothing to suggest right now.</p>@else<ol>@foreach($tips as $t)<li><strong>{{ $t['title'] }}</strong> <span class="ra-muted">{{ $t['why'] }}</span></li>@endforeach</ol>
<p><a href="{{ route('ra.seo.google', ['branch' => $branch->id]) }}#gbp-recommendations">Open recommendations</a></p>@endif
</div>
@endsection
