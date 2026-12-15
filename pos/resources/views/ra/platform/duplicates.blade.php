@extends('ra.layout')
@section('title','Duplicate customers')
@section('topbar','Duplicate customers')
@section('content')
<div class="page-head"><div><div class="eyebrow">CUSTOMERS</div><h1>Duplicate customers</h1>
<p class="muted">These customers share a phone number or an email address. Pick the record to keep and merge the other into it. Repairs, sales, devices, invoices, loyalty points and messages all move across.</p></div></div>
@if(session('message'))<div class="alert success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert danger">{{ $errors->first() }}</div>@endif

@forelse($groups as $g)
<div class="card"><table><thead><tr><th>Customer</th><th>Phone</th><th>Email</th><th>Added</th><th></th></tr></thead><tbody>
@php $keep = $g[0]; @endphp
@foreach($g as $c)<tr><td><strong>{{ $c->name }}</strong> <span class="muted">#{{ $c->id }}</span></td><td>{{ $c->phone }}</td><td>{{ $c->email }}</td>
<td>{{ substr((string) $c->created_at, 0, 10) }}</td>
<td>@if($c->id !== $keep->id)<a class="btn light small" href="{{ route('ra.customers.merge', ['keep' => $keep->id, 'merge' => $c->id]) }}">Merge into #{{ $keep->id }}</a>
<a class="btn light small" href="{{ route('ra.customers.merge', ['keep' => $c->id, 'merge' => $keep->id]) }}">Keep this one</a>@else<span class="muted">oldest</span>@endif</td></tr>@endforeach
</tbody></table></div>
@empty<div class="card"><p class="muted">No customers share a phone number or email address.</p></div>@endforelse

@if(count($recent))<div class="card"><h2>Recent merges</h2><table><thead><tr><th>When</th><th>Merged</th><th>Into</th><th>By</th></tr></thead><tbody>
@foreach($recent as $m)<tr><td>{{ substr((string) $m->created_at, 0, 16) }}</td><td>#{{ $m->merged_id }}</td><td>{{ $m->keeper_name }} #{{ $m->keeper_id }}</td><td>{{ $m->actor }}</td></tr>@endforeach
</tbody></table></div>@endif
@endsection
