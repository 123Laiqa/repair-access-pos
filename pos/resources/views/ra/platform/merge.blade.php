@extends('ra.layout')
@section('title','Merge customers')
@section('topbar','Merge customers')
@section('content')
<div class="page-head"><div><div class="eyebrow">CUSTOMERS</div><h1>Merge #{{ $merge->id }} into #{{ $keep->id }}</h1>
<p class="muted">This can't be undone from the POS. The merged record stays as an empty placeholder so old invoices still open.</p></div>
<div class="actions"><a class="btn light" href="{{ route('ra.customers.duplicates') }}">Back</a></div></div>
<div class="grid">
<div class="card"><h2>Keep</h2><p><strong>{{ $keep->name }}</strong> #{{ $keep->id }}<br>{{ $keep->phone }}<br>{{ $keep->email }}</p></div>
<div class="card"><h2>Merge and empty</h2><p><strong>{{ $merge->name }}</strong> #{{ $merge->id }}<br>{{ $merge->phone }}<br>{{ $merge->email }}</p></div>
</div>
<div class="card"><h2>What moves to #{{ $keep->id }}</h2>
@if($moves)<ul>@foreach($moves as $label => $n)<li>{{ $label }}: {{ $n }}</li>@endforeach</ul>@else<p class="muted">No linked records. Only the contact details are combined.</p>@endif
@foreach($notes as $n)<p>{{ $n }}</p>@endforeach</div>
@if($blockers)<div class="alert danger">@foreach($blockers as $b)<div>{{ $b }}</div>@endforeach</div>
@else<div class="card"><form method="POST" action="{{ route('ra.customers.merge.do') }}">@csrf
<input type="hidden" name="keep" value="{{ $keep->id }}"><input type="hidden" name="merge" value="{{ $merge->id }}">
<label><input type="checkbox" name="confirm" value="1" required> I've checked these are the same person</label>
<button class="btn primary" type="submit">Merge customers</button></form></div>@endif
@endsection
