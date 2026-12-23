@extends('ra.layout')
@section('title','My commission')
@section('content')
@include('ra.customer-tools._style')
@php $m = fn ($p) => ($p < 0 ? '−£' : '£').number_format(abs($p) / 100, 2); @endphp
<div class="pagehead"><div><h1>My commission</h1><p class="sub">{{ $title }}. Worked out before VAT, at the rate on the day of the sale.</p></div><div class="actions"><a class="btn light" href="{{ route('ra.my.commission', ['period' => $before]) }}">Month before</a>@if($after <= now()->format('Y-m'))<a class="btn light" href="{{ route('ra.my.commission', ['period' => $after]) }}">Month after</a>@endif</div></div>
<div class="ct-cards"><div><span>To be paid</span><b>{{ $m($sum->net) }}</b></div><div><span>Earned</span><b>{{ $m($sum->earned) }}</b></div><div><span>Taken back on returns</span><b>{{ $m($sum->net - $sum->earned) }}</b></div><div><span>Sales counted</span><b>{{ $m($sum->sales) }}</b></div></div>
<div class="card">@forelse($rows as $l)<div class="ct-row"><div><b>{{ $l->item }}</b><span class="tiny">Receipt #RA-{{ str_pad($l->ra_sale_id, 6, '0', STR_PAD_LEFT) }}{{ $l->type === 'return' ? ', returned' : '' }}</span></div><span class="tiny">{{ \App\Services\RaStaffHours::local($l->earned_at)->format('j M, H:i') }}</span><span class="tiny ct-num">{{ rtrim(rtrim(number_format($l->rate_bps / 100, 2), '0'), '.') }}% of {{ $m($l->basis_pence) }}</span><span class="ct-num">{{ $m($l->commission_pence) }}</span></div>
@empty<p class="empty">No commission in {{ $title }}.</p>@endforelse</div>
{{ $rows->links() }}
@endsection
