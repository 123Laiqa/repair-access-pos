@extends('ra.layout')
@section('title', $name)
@section('topbar','Reports')
@section('content')
@include('ra.reports._style')
@php($R = \App\Services\Reports\RaShopReports::class)
@php($num = ['int', 'money', 'pct'])
@php($when = \Carbon\Carbon::parse($from)->format('j M Y').($from === $to ? '' : ' to '.\Carbon\Carbon::parse($to)->format('j M Y')))
<p class="rp-noprint" style="margin:0 0 8px"><a href="{{ route('ra.reports.all') }}">← All reports</a></p>
<div class="pagehead"><div><h1>{{ $name }}</h1><p class="sub">{{ $about }}</p><p class="rp-print">{{ $shopName }}. {{ $dated ? $when : now('Europe/London')->format('j M Y') }}. {{ $branch ? $branches[$branch] : 'All branches' }}.</p></div>
<form class="rp-noprint" method="POST" action="{{ route('ra.reports.star', $report) }}">@csrf<button class="btn soft small" aria-pressed="{{ $starred ? 'true' : 'false' }}">{{ $starred ? '★ Starred' : '☆ Star this report' }}</button></form></div>
@if($dated || count($branches) > 1)
<div class="card rp-noprint">
@if($dated)@include('ra.reports._dates', ['route' => 'ra.reports.view', 'params' => ['report' => $report, 'branch' => $branch]])@endif
<form method="GET" class="rp-filter">
@if($dated)<div class="field"><label for="r-from">From</label><input id="r-from" type="date" name="from" value="{{ $from }}"></div><div class="field"><label for="r-to">To</label><input id="r-to" type="date" name="to" value="{{ $to }}"></div>@endif
@if(count($branches) > 1)<div class="field"><label for="r-b">Branch</label><select id="r-b" name="branch"><option value="">All branches</option>@foreach($branches as $id => $b)<option value="{{ $id }}" @selected($branch === $id)>{{ $b }}</option>@endforeach</select></div>@endif
<button class="btn soft">Show</button></form></div>
@endif
<div class="card">
@if($dated)<h2>{{ $when }}</h2>@endif
@if(!$data['rows'])<p class="empty">Nothing recorded{{ $dated ? ' for these dates' : '' }}.</p>@else
@if(count($data['chart'] ?? []) > 1)<div class="rp-noprint" style="margin-bottom:22px">@include('ra.reports._chart', ['chart' => $data['chart'], 'title' => $name, 'across' => $report === 'types'])</div>@endif
<div class="table-wrap"><table @style(['min-width:0' => count($data['columns']) < 4])><thead><tr>@foreach($data['columns'] as [$label, $type])<th scope="col" @class(['rp-num' => in_array($type, $num, true)])>{{ $label }}</th>@endforeach</tr></thead>
<tbody>@foreach($data['rows'] as $i => $row)<tr @class(['rp-strong' => in_array($i, $data['strong'] ?? [], true)])>@foreach($row as $c => $v)<td @class(['rp-num' => in_array($data['columns'][$c][1], $num, true)])>{{ $R::show($v, $data['columns'][$c][1]) }}</td>@endforeach</tr>@endforeach
@if($data['total'])<tr class="rp-strong">@foreach($data['total'] as $c => $v)<td @class(['rp-num' => in_array($data['columns'][$c][1], $num, true)])>{{ $c ? $R::show($v, $data['columns'][$c][1]) : $v }}</td>@endforeach</tr>@endif
</tbody></table></div>@endif
@if($data['notes'])<ul class="tiny" style="padding-left:18px;margin:14px 0 0">@foreach($data['notes'] as $n)<li>{{ $n }}</li>@endforeach</ul>@endif
</div>
@php($q = array_filter(['report' => $report, 'from' => $dated ? $from : null, 'to' => $dated ? $to : null, 'branch' => $branch]))
@if($data['rows'])<div class="rp-row rp-noprint"><button class="btn soft" type="button" onclick="print()">Print or save as PDF</button><a class="btn soft" href="{{ route('ra.reports.view', $q + ['format' => 'xlsx']) }}">Download for Excel</a><a class="btn soft" href="{{ route('ra.reports.view', $q + ['format' => 'csv']) }}">Download CSV</a></div>@endif
@endsection
