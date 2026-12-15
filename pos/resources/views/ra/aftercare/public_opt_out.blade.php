@extends('ra.comms.public_layout')
@section('title', 'Review requests')
@section('body')
<div class="card"><div class="muted">{{ $shop->name ?? '' }}</div>
@if($done)<h1>Done</h1><p>{{ $shop->name ?? 'The shop' }} won't ask you for reviews again.</p>
@else<h1>Stop review requests?</h1><p>{{ $shop->name ?? 'The shop' }} will stop asking you to leave reviews. Repair updates are not affected.</p>
<form method="POST" action="{{ request()->fullUrl() }}">@csrf<button class="btn primary" type="submit">Stop review requests</button></form>@endif
</div>
@endsection
