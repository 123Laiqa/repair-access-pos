@extends('ra.layout')
@section('title', 'Shops moving over')
@section('topbar', 'Shops moving over')
@section('content')
<div class="pagehead"><div><h1>Shops moving over</h1><p class="sub">Who is switching to Repair Access, and what they missed from their old system.</p></div>@if(\App\Services\RaBrowserAssist::available())<div class="actions"><a class="btn light" href="{{ route('ra.admin.browser_assist') }}">Browser assist</a></div>@endif</div>
<div class="card"><div class="table-wrap"><table><thead><tr><th>Shop</th><th>From</th><th>Started</th><th>Now</th><th>Shared browser</th><th>Missing here</th></tr></thead><tbody>
@forelse($moves as $m)<tr><td>{{ $m->shop }}</td><td>{{ $systems[$m->source_system] ?? $m->source_system }}</td><td>{{ \Illuminate\Support\Carbon::parse($m->agreed_at)->format('j M Y') }}</td><td>{{ ucfirst($m->status) }}</td>
<td>@if($m->session_id && $m->status === 'open' && \App\Services\RaBrowserAssist::available())<a href="{{ route('ra.admin.browser_assist.show', $m->session_id) }}">Open</a>@endif</td><td>{{ $m->missing }}</td></tr>
@empty<tr><td colspan="6">No shop is moving over yet.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
