@extends('ra.layout')
@php // The old POS: the title its list has (OldWords), and the buttons of a row in its words and order (OldTradePages).
$raTitle = \App\Services\Phones\OldWords::title(auth()->user(), 'deliveries'.($state ? '-'.$state : ''), 'Deliveries'); $T = \App\Services\Phones\OldTradePages::class;
if ($T::on(auth()->user())) $list->setCollection($list->getCollection()->map(function ($x) use ($T) {
    $x['_do'] = $T::buttons(auth()->user(), 'deliveries-row', $x['_do'] ?? []);
    if (($x['state'] ?? '') === 'Open') array_unshift($x['_do'], [$T::MORE['more'], route('ra.phones.add', ['delivery' => $x['id']]), 'cost', []]);
    return $x;
})); @endphp
@section('title', $raTitle)
@section('topbar', $raTitle)
@section('content')
<div class="pagehead"><div><h1>{{ $raTitle }}</h1><p class="sub">{{ ['open' => 'Still waiting for some of the phones.', 'finished' => 'Everything has arrived.'][$state] ?? 'Every time phones came into stock.' }}</p></div><div class="actions"><a class="btn" href="{{ route('ra.phones.add') }}">Add a delivery</a></div></div>
@include('ra.phones._nav')
@include('ra.phones._list')
@endsection
