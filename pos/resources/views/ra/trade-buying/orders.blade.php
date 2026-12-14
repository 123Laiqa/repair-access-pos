@extends('ra.layout')
@section('title', $title)
@section('topbar', $title)
@section('content')
<div class="pagehead"><div><span class="eyebrow">Trade</span><h1>{{ $title }}</h1>
<p class="sub">{{ $side === 'buyer' ? 'Every order you have sent to '.$other.'.' : 'Every order your invited shops have sent you.' }} Both sides see the same reference, items, prices and status. Orders never move stock, raise invoices or take payments.</p></div>
<a class="btn light" href="{{ $side === 'buyer' ? route('ra.trade-buying.index') : route('ra.trade-invites.index') }}">{{ $side === 'buyer' ? 'Order more' : 'Invited shops' }}</a></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<div class="card">
@include('ra.trade-buying._history')
</div>
@endsection
