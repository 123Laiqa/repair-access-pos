@extends('ra.layout')
@section('title', 'Sell on Facebook')
@section('topbar', 'Marketing / Sell on Facebook')
@section('content')
@php $P = \App\Services\Marketing\Social\Facts::class; @endphp
<div class="mk">
@include('ra.marketing.screens._head', ['icon' => 'bag', 'title' => 'Sell on Facebook', 'sub' => 'Eva writes the listing. You post it on Facebook.'])
@if($all->isNotEmpty())<section class="mk-card"><h2>Your listings</h2><table class="mk-table mk-plain"><thead><tr><th>Phone</th><th>Price</th><th>Marketplace</th><th><span class="mk-sr">Open</span></th></tr></thead><tbody>
@foreach($all as $l)<tr><th scope="row">{{ $l->title }}</th><td>{{ $l->price }}</td><td>@if($l->sold)<span class="mk-tag wait">{{ $l->listed_at ? 'Not in stock: take it off Facebook' : 'Not in stock' }}</span>@elseif($l->listed_at)You posted it {{ \Carbon\Carbon::parse($l->listed_at)->timezone('Europe/London')->format('j M') }}@else Not posted yet @endif</td><td><a class="mk-soft" href="{{ route('ra.social.sell.one', $l->id) }}">Open</a></td></tr>@endforeach</tbody></table></section>@endif
<section class="mk-card"><h2>Phones in stock</h2><form method="get" class="fs-find"><label for="fs-find">Find a phone</label><input id="fs-find" name="find" value="{{ $find }}" maxlength="80" placeholder="iPhone 13"><button class="mk-soft">Find</button></form>
@if($phones->isEmpty())<p class="mk-sub">{{ $find !== '' ? 'No other phone in stock matches that.' : ($all->isEmpty() ? 'No phones in stock with a price. Add one to your stock first.' : 'Every phone in stock has a listing.') }}</p>
@else<table class="mk-table mk-plain"><thead><tr><th>Phone</th><th>Price</th><th><span class="mk-sr">Write</span></th></tr></thead><tbody>@foreach($phones as $p)<tr><th scope="row">{{ $p->name }}<small class="fs-more">{{ implode(', ', array_filter([$p->storage_gb ? $p->storage_gb.'GB' : null, $p->colour, $p->condition])) }}</small></th><td>{{ $P::pounds($p->pence) }}</td><td><form method="post" action="{{ route('ra.social.sell.write') }}">@csrf<input type="hidden" name="phone" value="{{ $p->id }}"><button class="mk-main" aria-label="Write a listing for {{ $p->name }}">Write it</button></form></td></tr>@endforeach</tbody></table>@endif</section>
</div>
@include('ra.marketing.social._sell_style')
@endsection
