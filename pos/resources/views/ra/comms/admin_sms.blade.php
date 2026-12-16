@extends('ra.layout')
@section('title','SMS credits')
@section('topbar','SMS credits')
@section('content')
<div class="page-head"><div><div class="eyebrow">SUPER ADMIN</div><h1>SMS bundles and credits</h1><p class="muted">Provider: {{ $provider }}</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Bundles shops can buy</h2>
<table class="table"><thead><tr><th>Name</th><th>Texts</th><th>Price</th><th>Active</th><th></th></tr></thead><tbody>
@foreach($bundles as $b)<tr><td>{{ $b->name }}</td><td>{{ $b->credits }}</td><td>£{{ number_format($b->price_pence/100,2) }}</td><td>{{ $b->active ? 'Yes' : 'No' }}</td>
<td><form method="POST" action="{{ route('ra.admin.sms.bundle-toggle',$b->id) }}">@csrf<button class="btn light" type="submit">{{ $b->active ? 'Hide' : 'Show' }}</button></form></td></tr>@endforeach
</tbody></table>
<form method="POST" action="{{ route('ra.admin.sms.bundle') }}">@csrf
<input name="name" placeholder="Name" required> <input type="number" name="credits" placeholder="Texts" min="1" required> <input type="number" name="price" step="0.01" min="0" placeholder="Price £" required>
<button class="btn primary" type="submit">Add bundle</button></form></div>
<div class="card"><h2>Add credits to a shop</h2>
<form method="POST" action="{{ route('ra.admin.sms.credit') }}">@csrf
<select name="shop_id" required>@foreach($shops as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ $s->balance }} credits)</option>@endforeach</select>
<select name="bundle_id"><option value="">Custom amount</option>@foreach($bundles->where('active',true) as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
<input type="number" name="credits" placeholder="Credits (custom)"> <input name="note" placeholder="Invoice or reason" required>
<button class="btn primary" type="submit">Update credits</button></form></div>
@endsection
