@extends('ra.layout')
@section('title', 'Supplier invitation')
@section('topbar', 'Supplier invitation')
@section('content')
@php $offer = (int) ($invite->offer_monthly_pence ?? 0); $label = \App\Services\RaTradeInviteTerms::label($offer); @endphp
<div class="pagehead"><div><span class="eyebrow">Trade</span><h1>{{ $trader }} invites {{ $invite->shop_name }}</h1>
<p class="sub">Accept to add {{ $trader }} as your trade supplier, so you can order from them in POS. Your shop, plan, till, stock and records stay exactly as they are, and {{ $trader }} does not see your stock.</p></div></div>
@if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ route('ra.trade-supplier.accept', ['token' => $token]) }}" class="card">@csrf
@if($sponsor)
<div class="card" id="ts-sponsor"><h2>Optional: sponsorship by {{ $trader }}</h2>
<p>Only if you want it. Your core POS would be {{ $label }} ({{ \App\Services\RaTradeInviteTerms::terms($offer) }}) and {{ $trader }} could pause or restore your counter sales. Your website, marketing, apps and paid add-ons stay with Repair Access. You can switch back to direct management yourself at any time.</p>
<input type="hidden" name="offer_pence" value="{{ $offer }}">
<label><input type="checkbox" name="sponsor" value="1"> Yes, I want {{ $trader }} to sponsor my POS</label>
@if($offer > 0)<br><label><input type="checkbox" name="accept_terms" value="1"> I accept {{ $label }} for the core POS if I choose sponsorship.</label>@endif
</div>
@endif
<button class="btn" type="submit">Accept {{ $trader }} as my supplier</button>
</form>
@endsection
