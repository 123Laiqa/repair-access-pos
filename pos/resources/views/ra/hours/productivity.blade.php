@extends('ra.layout')
@section('title','Staff productivity')
@section('topbar','Staff hours')
@section('content')
@php($m = fn ($p) => ($p < 0 ? '−£' : '£').number_format(abs($p) / 100, 2))
@include('ra.hours._head', ['tab' => 'productivity', 'title' => 'Productivity', 'intro' => 'What each person sold, booked in and finished, next to the hours they worked.'])
<div class="card">
<form method="GET" class="hr-filter">@include('ra.hours._dates')
@if($branches->count() > 1)<div class="field"><label for="p-b">Branch</label><select id="p-b" name="branch"><option value="">All branches</option>@foreach($branches as $id => $name)<option value="{{ $id }}" @selected($branch === $id)>{{ $name }}</option>@endforeach</select></div>@endif<button class="btn soft">Show</button></form>
<div class="table-wrap"><table><thead><tr><th>Name</th><th class="hr-num">Hours</th><th class="hr-num">Sales</th><th class="hr-num">Sales less refunds</th><th class="hr-num">Per hour</th><th class="hr-num">Repairs booked in</th><th class="hr-num">Repairs finished</th></tr></thead><tbody>
@forelse($rows as $r)<tr><td><strong>{{ $r['person'] }}</strong></td><td class="hr-num">{{ \App\Services\RaStaffHours::hm($r['minutes']) }}</td><td class="hr-num">{{ $r['sales'] }}</td><td class="hr-num">{{ $m($r['net_pence']) }}</td><td class="hr-num">{{ $r['per_hour_pence'] === null ? 'No hours' : $m($r['per_hour_pence']) }}</td><td class="hr-num">{{ $r['booked'] }}</td><td class="hr-num">{{ $r['finished'] }}</td></tr>
@empty<tr><td colspan="7" class="empty">Nothing recorded for these dates.</td></tr>@endforelse
</tbody></table></div>
<p class="tiny">Sales include VAT and belong to whoever rang them up. A finished repair counts once, for the person it was assigned to.</p>
</div>
@endsection
