@extends('ra.layout')
@section('title','Clear test data')
@section('topbar','Clear test data')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Clear test data</h1>
<p class="sub">Empty one shop's trial orders before you hand its POS over. Choose the shop first. Nothing is cleared until you press the button on the next page.</p></div></div>
<div class="card"><h2>Which shop?</h2>
<label class="sr-only" for="find-shop">Find a shop</label>
<input id="find-shop" type="search" placeholder="Find a shop" autocomplete="off" oninput="var q=this.value.trim().toLowerCase();document.querySelectorAll('#shop-list li').forEach(function(l){l.hidden=l.textContent.toLowerCase().indexOf(q)<0})">
<ul id="shop-list" style="list-style:none;margin:12px 0 0;padding:0">
@foreach($shops as $s)<li><a href="{{ route('ra.admin.clear-test-data.show', $s->id) }}" style="display:block;padding:12px 4px;border-top:1px solid var(--line,#e5e7eb)">{{ $s->name }}</a></li>
@endforeach
</ul></div>
@include('ra.clear_test_data._past')
@endsection
