@extends('ra.layout')
@section('title','Supplier returns')
@section('topbar','Purchase orders')
@section('content')
@include('ra.buying._tabs')
@php($N = ['requested' => 'Asked for', 'approved' => 'Agreed', 'dispatched' => 'Sent back', 'rejected' => 'Refused'])
<div class="pagehead"><div><h1>Supplier returns</h1><p class="sub">Everything going back to a supplier. Start a return from its purchase order.</p></div></div>
<nav class="es-c" aria-label="Status"><a href="{{ route('ra.buying.returns') }}" @if(!$status) aria-current="page" @endif><span>All</span><b>{{ array_sum($counts) }}</b></a>@foreach($N as $k => $n)<a href="{{ route('ra.buying.returns', ['status' => $k]) }}" @if($status === $k) aria-current="page" @endif><span>{{ $n }}</span><b>{{ $counts[$k] ?? 0 }}</b></a>@endforeach</nav>
<div class="card">@forelse($rows as $m)<a class="es-r" href="{{ route('ra.rma.index', $m->ra_purchase_order_id) }}"><div><b>{{ $m->quantity }} x {{ $m->product ?: 'Removed product' }}</b><span class="tiny">{{ \Illuminate\Support\Str::limit($m->reason, 90) }}@if($m->serial), {{ $m->serial }}@endif</span></div><div>{{ $m->supplier }}<span class="tiny">{{ $m->reference }}@if(count($branches) > 1), {{ $branches[$m->ra_branch_id] ?? '' }}@endif</span></div><div class="es-n tiny">{{ \Carbon\Carbon::parse($m->created_at)->timezone('Europe/London')->format('j M Y') }}</div><div><span class="es-s {{ ['dispatched' => 'ok', 'approved' => 'wait', 'rejected' => 'no'][$m->status] ?? '' }}">{{ $N[$m->status] ?? $m->status }}</span></div></a>
@empty<p class="empty">No supplier returns.</p>@endforelse
{{ $rows->links() }}</div>
@endsection
