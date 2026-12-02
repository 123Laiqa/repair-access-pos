@extends('ra.layout')
@section('title','Trade Invoice Previews')
@section('topbar','Trade finance · Preview')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T17 / TRADE FINANCE</div><h1>Invoice previews</h1><p class="sub">Superadmin only · read-only calculation. Nothing here issues invoices or collects payments.</p></div><a class="btn light" href="{{ route('ra.trade.finance.rates') }}">Commission settings</a></div>
<div class="card"><h2>Trade jobs</h2><div style="overflow:auto"><table><thead><tr><th>Job</th><th>Sending shop</th><th>Provider</th><th>Repair</th><th>Status</th><th>Action</th></tr></thead><tbody>
@forelse($jobs as $job)<tr><td>#{{ $job->id }}</td><td>{{ $job->sender_name ?? '—' }}</td><td>{{ $job->provider_name }}</td><td>{{ $job->device_type }} — {{ $job->repair_name }}</td><td>{{ ucwords(str_replace('_',' ',$job->status)) }}</td><td><a href="{{ route('ra.trade.finance.preview.show',$job->id) }}">Preview</a></td></tr>@empty<tr><td colspan="6">No trade jobs found.</td></tr>@endforelse
</tbody></table></div>{{ $jobs->links() }}</div>
@endsection
