@extends('layout')
@section('title', 'Bank payments')
@section('content')
@php($at = fn ($t, $f = 'j M Y') => \Carbon\Carbon::parse($t)->timezone('Europe/London')->format($f))
<style>
.bp{border-top:1px solid var(--line);padding:16px 0;display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px 20px}.bp:first-child{border:0;padding-top:0}.bp:last-child{padding-bottom:0}
.bp h2{font-size:16px;margin:0 0 4px}.bp p{margin:0 0 4px;overflow-wrap:anywhere}.bp-do{display:flex;gap:10px;flex-wrap:wrap;align-content:start}.bp-do .btn{min-height:44px}.bp-pics{display:flex;gap:10px;flex-wrap:wrap;margin:8px 0}
.bp-pics img{display:block;height:150px;max-width:220px;object-fit:cover;object-position:top;border:1px solid var(--line);border-radius:8px}@media(max-width:800px){.bp{grid-template-columns:minmax(0,1fr)}}
</style>
<h1>Bank payments</h1>
<p class="sub">Find the reference and the amount in our bank. A screenshot alone is not proof. Press Received only when the money is there: the top-up or plan starts straight away.</p>
@if(!$data)
<div class="card"><p style="margin:0 0 12px">Bank payments can't be reached right now. Nothing is lost.</p><a class="btn" href="{{ route('bank-payments') }}">Try again</a></div>
@else
<p style="display:flex;gap:10px"><a class="btn {{ $done ? 'ghost' : '' }}" href="{{ route('bank-payments') }}">Waiting ({{ count($data['waiting']) }})</a><a class="btn {{ $done ? '' : 'ghost' }}" href="{{ route('bank-payments', ['show' => 'done']) }}">Answered</a></p>
<section class="card">
@forelse($data[$done ? 'answered' : 'waiting'] as $p)
<article class="bp"><div>
<h2>{{ $p['shop'] }}</h2>
<p><strong>{{ $p['amount'] }}</strong>, reference <strong>{{ $p['reference'] }}</strong></p>
<p class="small muted">{{ $p['name'] }}. Asked {{ $at($p['made']) }}. Shop {{ $p['shop_id'] }}.@if($p['late']) <span class="badge b-high">Late</span>@endif</p>
@if($p['pictures'])<div class="bp-pics">@foreach($p['pictures'] as $pic)<a href="{{ route('bank-payments.picture', [$p['id'], $pic]) }}" target="_blank" rel="noopener"><img src="{{ route('bank-payments.picture', [$p['id'], $pic]) }}" alt="Screenshot {{ $loop->iteration }} of payment {{ $p['reference'] }}" loading="lazy"></a>@endforeach</div>@endif
@foreach($p['log'] as $e)<p class="small muted">{{ $e['what'] }}: {{ $e['who'] }}, {{ $at($e['at'], 'j M Y H:i') }}</p>@endforeach
</div>
@if($p['status'] !== 'received')<div class="bp-do">
<form method="post" action="{{ route('bank-payments.decide', $p['id']) }}" onsubmit="return confirm(this.dataset.ask)" data-ask="Is {{ $p['amount'] }} with reference {{ $p['reference'] }} in our bank? This can't be undone here.">@csrf<input type="hidden" name="answer" value="received"><button class="btn">Received</button></form>
@if($p['status'] === 'waiting')<form method="post" action="{{ route('bank-payments.decide', $p['id']) }}">@csrf<input type="hidden" name="answer" value="not_received"><button class="btn ghost">Not received</button></form>@endif
</div>@endif
</article>
@empty<p class="muted" style="margin:0">{{ $done ? 'Nothing answered yet.' : 'No payments are waiting.' }}</p>
@endforelse
</section>
@endif
@endsection
