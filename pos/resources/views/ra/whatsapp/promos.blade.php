@extends('ra.layout')
@section('title','WhatsApp offers')
@section('topbar','WhatsApp offers')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Messages</div><h1>WhatsApp offers</h1>
<p class="sub">Promotions, discounts and giveaways on WhatsApp. They go only to customers who agreed to WhatsApp offers, and only after the owner approves each send. Every message has a stop link.</p></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.whatsapp') }}">WhatsApp inbox</a></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif
<div class="card"><p><b id="promo-audience">{{ $audience }}</b> {{ $audience === 1 ? 'customer has' : 'customers have' }} agreed to WhatsApp offers.</p>
<p class="tiny">Customers agree by ticking the marketing box at the till or when booking a repair, or when you record their choice on their customer page.</p></div>
<div class="card"><h2>New offer</h2><form method="POST" action="{{ route('ra.whatsapp.promos.store') }}">@csrf
@include('ra.whatsapp._promo_form', ['p' => null])<button class="btn">Save draft</button></form></div>
<div class="card"><h2>Offers</h2>
@if($promos->isEmpty())<p class="muted">No offers yet.</p>@else
<table class="table"><thead><tr><th>Name</th><th>Type</th><th>Status</th><th>Sent</th><th></th></tr></thead><tbody>
@foreach($promos as $p)<tr><td>{{ $p->title }}</td><td>{{ $kinds[$p->kind] ?? $p->kind }}</td><td>{{ ucfirst($p->status) }}</td><td>{{ $p->sent }} / {{ $p->audience }}</td>
<td><a class="btn soft" href="{{ route('ra.whatsapp.promos.show', $p->id) }}">Open</a></td></tr>@endforeach
</tbody></table>@endif</div>
@endsection
