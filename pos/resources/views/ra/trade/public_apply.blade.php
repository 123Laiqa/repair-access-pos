@extends('ra.layout')
@section('title','Apply as a Trade Repair Workshop')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Verified workshop registration</div><h1>Offer Trade Repairs</h1><p class="sub">For physical repair shop/workshop businesses only — not individual freelancer profiles.</p></div></div>
<div class="card" style="max-width:850px"><h2>Workshop application</h2><p class="muted">All applications require manual Super Admin verification. Submitting does not activate a listing, account or booking privileges. Trade methods are shop drop-off, postal and device collection only.</p>
<form method="POST" action="{{ route('ra.trade.apply.submit') }}">@csrf @include('ra.trade.fields',['defaults'=>[]])<button class="btn" type="submit">Submit application for review</button></form></div>
@endsection