@extends('ra.layout')
@php // The old POS: the title its list has (OldWords), and the buttons of a row of "Sale Returns" in its words and order (OldTradePages).
$raTitle = \App\Services\Phones\OldWords::title(auth()->user(), 'phone-returns'.($kind ? '-'.$kind : ''), 'Returns'); $T = \App\Services\Phones\OldTradePages::class;
if ($kind === 'customer' && $T::on(auth()->user())) $list->setCollection($list->getCollection()->map(function ($x) use ($T) { $x['_do'] = $T::buttons(auth()->user(), 'returns-row', $x['_do'] ?? []); return $x; })); @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">{{ ['customer' => 'Phones back from customers.', 'supplier' => 'Phones you sent back to suppliers.'][$kind] ?? 'Phones back from customers, and phones you sent back to suppliers.' }}</p></div><div class="actions">@if($kind !== 'customer')<a class="btn soft" href="{{ route('ra.phones.return', 'supplier') }}">Return to supplier</a>@endif @if($kind !== 'supplier')<a class="btn" href="{{ route('ra.phones.return', 'customer') }}">Customer return</a>@endif</div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
