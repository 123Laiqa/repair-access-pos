@extends('layout')
@section('title', 'Menu')
@section('content')
<div class="p-wide">
<label class="p-find">@include('phone._icon', ['i' => 'find', 'w' => 18])<input type="search" id="p-find" placeholder="Find a page" aria-label="Find a page" autocomplete="off"></label>
@foreach($groups as $name => $rows)
<section class="p-group"><h2>{{ $name }}</h2><div class="p-card">@foreach($rows as $x)<a class="p-row" href="{{ route($x[2]) }}">@include('phone._icon', ['i' => $x[3], 'w' => 20])<b>{{ $x[1] }}</b>@if($x[4] ?? null)<span class="p-pill warn">{{ $x[4] }}</span>@else @include('phone._icon', ['i' => 'go', 'w' => 17, 'sw' => 2.2])@endif</a>@endforeach</div></section>
@endforeach
<p class="p-none" id="p-nopage" hidden>No page with that name.</p>
<form method="post" action="{{ route('logout') }}">@csrf<button class="p-btn">Sign out</button></form>
</div>
<script>document.getElementById('p-find').addEventListener('input', e => { const q = e.target.value.trim().toLowerCase(); let n = 0;
document.querySelectorAll('.p-group').forEach(g => { let m = 0; g.querySelectorAll('.p-row').forEach(a => { a.hidden = !a.textContent.toLowerCase().includes(q); m += !a.hidden; }); g.hidden = !m; n += m; }); document.getElementById('p-nopage').hidden = n > 0; });</script>
@endsection
