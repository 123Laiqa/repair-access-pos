@extends('ra.layout')
@section('title','Aged debt')
@section('topbar','Aged debt')
@section('content')
@php $m = fn ($p) => '£'.number_format($p / 100, 2); @endphp
<div class="pagehead"><div><div class="eyebrow">Trade credit</div><h1>Aged debt</h1><p class="sub">What each customer owes on account, by how many days it is past the due date. As at {{ now()->format('j M Y') }}.</p></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.credit-accounts.aged', ['format' => 'csv']) }}">Download CSV</a> <a class="btn soft" href="{{ route('ra.credit-accounts.index') }}">Credit accounts</a></div></div>
<div class="card">
@if(!$report['rows'])<p>Nobody owes anything on account.</p>@else
<div class="table-wrap"><table class="table"><thead><tr><th>Customer</th><th>Not yet due</th><th>1–30 days</th><th>31–60 days</th><th>61–90 days</th><th>Over 90 days</th><th>Total</th></tr></thead><tbody>
@foreach($report['rows'] as $row)<tr><td><a href="{{ route('ra.credit-accounts.show', $row['customer_id']) }}">{{ $row['name'] }}</a></td>@foreach(['current','1_30','31_60','61_90','90_plus'] as $k)<td>{{ $m($row[$k]) }}</td>@endforeach<td><strong>{{ $m($row['total']) }}</strong></td></tr>@endforeach
<tr><th>Total</th>@foreach(['current','1_30','31_60','61_90','90_plus','total'] as $k)<th>{{ $m($report['totals'][$k]) }}</th>@endforeach</tr>
</tbody></table></div>@endif
</div>
@endsection
