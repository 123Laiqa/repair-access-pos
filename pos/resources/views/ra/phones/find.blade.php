@extends('ra.layout')
@section('title', 'IMEI history')
@section('topbar', 'IMEI history')
@section('content')
@php $m = fn ($p) => \App\Services\Phones\PhoneTrade::money($p); @endphp
<div class="pagehead"><div><h1>IMEI history</h1><p class="sub">Where a phone came from, what it cost, and where it went.</p></div></div>
@include('ra.phones._nav')
<form method="get" class="card ph-row ph-hide"><div class="field" style="flex:1;min-width:220px"><label for="q">IMEI or serial number</label><input id="q" name="q" value="{{ $q }}" maxlength="120" autofocus></div><button class="btn">Search</button></form>
@if($q !== '' && !$h)<div class="card">No phone with {{ $q }} at your branches.</div>@endif
@if($h)
@php $u = $h['u']; @endphp
<div class="card"><h2>{{ $u->group }}{{ $u->colour ? ', '.$u->colour : '' }}</h2><div class="ph-grid">
@foreach(['IMEI' => $u->serial, 'Status' => ucfirst(str_replace('_', ' ', $u->status)), 'Place' => $u->branch.($u->box_number ? ', box '.$u->box_number : '').($u->row_number ? ', row '.$u->row_number : ''), 'Supplier' => $u->supplier ?: 'Not recorded', 'In since' => \Carbon\Carbon::parse($u->since)->format('d M Y'), 'Purchase' => $m($u->purchase) ?: 'Not recorded', 'Extra costs' => $m($u->extra), 'Total cost' => $m($u->cost) ?: 'Not known', 'Sale price' => $m($u->price), 'Extra info' => $u->extra_info ?: 'None'] as $k => $x)<div><small class="muted">{{ $k }}</small><div><b>{{ $x }}</b></div></div>@endforeach
</div><div class="ph-row ph-hide" style="margin-top:14px">@if($u->batch)<a class="btn soft" href="{{ route('ra.phones.delivery', $u->batch) }}">Delivery {{ $u->batch }}</a>@endif @if($u->status === 'in_stock')<a class="btn soft" href="{{ route('ra.phones.costs', ['imeis' => $u->serial]) }}">Add a cost or info</a>@endif</div></div>
<div class="card ph-hide"><h2>Label</h2>@include('ra.phones._labels', ['units' => $u->id])</div>
@if($h['costs']->isNotEmpty())<div class="card"><h2>Extra costs</h2><table class="ph-list" style="min-width:0">@foreach($h['costs'] as $c)<tr><td>{{ \Carbon\Carbon::parse($c->created_at)->timezone('Europe/London')->format('d M Y') }}</td><td>{{ $c->what }}{{ $c->past ? ' (before you sold it last time)' : '' }}</td><td class="ph-num">{{ $m((int) $c->pence) }}</td></tr>@endforeach</table></div>@endif
@if($h['sales']->isNotEmpty())<div class="card"><h2>Sales</h2><table class="ph-list" style="min-width:0">@foreach($h['sales'] as $s)<tr><td><a href="{{ route('ra.sales.show', $s->id) }}">#{{ $s->id }}</a></td><td>{{ \Carbon\Carbon::parse($s->created_at)->timezone('Europe/London')->format('d M Y') }}</td><td>{{ $s->customer ?: 'Walk-in' }}</td><td>{{ $s->sale_type }}</td><td class="ph-num">{{ $m((int) $s->line_pence) }}</td></tr>@endforeach</table></div>@endif
<div class="card"><h2>Everything that happened</h2><div class="table-wrap"><table class="ph-list"><thead><tr><th>When</th><th>What</th><th>Details</th><th>Branch</th><th>Who</th></tr></thead><tbody>@foreach($h['line'] as $l)<tr><td style="white-space:nowrap">{{ \Carbon\Carbon::parse($l[0])->timezone('Europe/London')->format('d M Y, H:i') }}</td><td>{{ $l[1] }}</td><td>{{ $l[2] }}@if($l[4]) <a href="{{ route('ra.sales.show', $l[4]) }}">#{{ $l[4] }}</a>@endif</td><td>{{ $l[3] }}</td><td>{{ $l[5] }}</td></tr>@endforeach</tbody></table></div></div>
@endif
@endsection
