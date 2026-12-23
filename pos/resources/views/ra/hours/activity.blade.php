@extends('ra.layout')
@section('title','Staff activity log')
@section('topbar','Staff hours')
@section('content')
@php($H = \App\Services\RaStaffHours::class)
@include('ra.hours._head', ['tab' => 'activity', 'title' => 'Activity log', 'intro' => 'Settings, stock, till and staff changes, and who made them.'])
<div class="card">
<form method="GET" class="hr-filter">@include('ra.hours._dates')
<div class="field"><label for="a-p">Name</label><select id="a-p" name="person"><option value="">Everyone</option>@foreach($team as $p)<option value="{{ $p->id }}" @selected($person === (int) $p->id)>{{ $p->name }}</option>@endforeach</select></div><button class="btn soft">Show</button></form>
<div class="table-wrap"><table><thead><tr><th>When</th><th>Name</th><th>Area</th><th>What happened</th></tr></thead><tbody>
@forelse($rows as $r)@php([$area, $what] = $H::words($r->action))<tr><td style="white-space:nowrap">{{ $H::local($r->created_at)->format('D j M, H:i') }}</td><td>{{ $r->person }}</td><td>{{ $area }}</td><td>{{ $what }}</td></tr>
@empty<tr><td colspan="4" class="empty">Nothing recorded for these dates.</td></tr>@endforelse
</tbody></table></div>
<div class="hr-row" style="margin-top:12px">@if($rows->previousPageUrl())<a class="btn soft small" href="{{ $rows->previousPageUrl() }}">Newer</a>@endif @if($rows->nextPageUrl())<a class="btn soft small" href="{{ $rows->nextPageUrl() }}">Older</a>@endif</div>
</div>
@endsection
