@extends('ra.layout')
@section('title', 'SPT Manchester app · '.$def['label'])
@section('topbar', 'App Management · SPT Manchester app')
@section('content')
<div class="pagehead"><div><div class="eyebrow">APP MANAGEMENT</div><h1>SPT Manchester app · {{ $def['label'] }}</h1>
<p class="sub">A read-only view of the SPT Manchester app admin. Stock shown here can't be changed from the POS. To add, edit or send anything, use SPT's own admin.</p></div></div>
<div class="grid" style="grid-template-columns:220px 1fr;gap:16px;align-items:start">
<nav class="card" aria-label="SPT menu">
@foreach($menu as $group => $pages)
<div class="nav-label tiny"><strong>{{ $group }}</strong></div>
@foreach($pages as $p)<div><a href="{{ $p['key'] === 'dashboard' ? route('ra.spt') : route('ra.spt.page', $p['key']) }}" @if($p['key'] === $page) aria-current="page" style="font-weight:600" @endif>{{ $p['label'] }}</a>@unless($p['connected'])<span class="tiny"> · not connected</span>@endunless</div>@endforeach
@endforeach
</nav>
<section class="card">
@if(!$configured)
<div class="notice">Not connected. SPT's API address and access token haven't been set up on this server yet, so there's nothing to show.</div>
@elseif(!$connected)
<div class="notice">Not connected. This page is waiting for SPT's API documentation to confirm where its data comes from.</div>
@elseif($result['error'])
<div class="notice error" role="alert">{{ $result['error'] }}</div>
@elseif(($def['kind'] ?? null) === 'summary')
<div class="grid three">@forelse($result['summary'] as $k => $v)<div class="card"><div class="tiny">{{ \Illuminate\Support\Str::headline($k) }}</div><h2>{{ $v }}</h2></div>@empty<p class="tiny">SPT returned no figures.</p>@endforelse</div>
@else
<form method="GET" action="{{ route('ra.spt.page', $page) }}" class="field">
<input name="q" value="{{ $search }}" placeholder="Search {{ strtolower($def['label']) }}" aria-label="Search" maxlength="100">
@if(!empty($def['statuses']))<select name="status" aria-label="Status"><option value="">All statuses</option>@foreach($def['statuses'] as $s)<option @selected($status === $s)>{{ $s }}</option>@endforeach</select>@endif
<button class="btn soft">Search</button></form>
@if(empty($result['rows']))<p class="tiny">Nothing to show.</p>@else
<table class="table"><thead><tr>@foreach(array_keys($result['rows'][0]) as $h)<th>{{ $h }}</th>@endforeach</tr></thead><tbody>
@foreach($result['rows'] as $row)<tr>@foreach($row as $v)<td>{{ $v !== '' ? $v : '—' }}</td>@endforeach</tr>@endforeach
</tbody></table>
<p class="tiny">@if($result['total'] !== null){{ number_format($result['total']) }} in SPT. @endif
@if($pageNo > 1)<a href="{{ route('ra.spt.page', [$page, 'page' => $pageNo - 1, 'q' => $search ?: null, 'status' => $status ?: null]) }}">Previous</a>@endif
@if(count($result['rows']) >= (int) config('ra_spt.page_size', 50))<a href="{{ route('ra.spt.page', [$page, 'page' => $pageNo + 1, 'q' => $search ?: null, 'status' => $status ?: null]) }}">Next</a>@endif</p>
@endif
@endif
</section>
</div>
@endsection
