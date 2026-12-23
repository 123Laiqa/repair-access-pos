{{-- Quick dates, then exact dates, branch and staff. $route, $from, $to, $chips, $branch, $branches, $people, $staff --}}
<div class="card">@include('ra.reports._dates', ['route' => $route, 'params' => ['branch' => $branch, 'staff' => $staff ?? null]])
<form method="GET" class="rp-filter"><div class="field"><label for="f-a">From</label><input id="f-a" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="f-b">To</label><input id="f-b" type="date" name="to" value="{{ $to }}"></div>
@if(count($branches) > 1)<div class="field"><label for="f-c">Branch</label><select id="f-c" name="branch"><option value="">All branches</option>@foreach($branches as $id => $n)<option value="{{ $id }}" @selected($branch === $id)>{{ $n }}</option>@endforeach</select></div>@endif
@if(count($people ?? []) > 1)<div class="field"><label for="f-d">Sold by</label><select id="f-d" name="staff"><option value="">Everyone</option>@foreach($people as $id => $n)<option value="{{ $id }}" @selected($staff === $id)>{{ $n }}</option>@endforeach</select></div>@endif
<button class="btn soft">Show</button></form></div>
