@extends('ra.layout')
@section('title','Corporate Finance Register')
@section('topbar','Corporate finance register')
@section('content')
<div class="pagehead"><div><div class="eyebrow">C17 / INTERNAL FINANCE HANDOVER</div><h1>Prepared corporate billing register</h1><p class="sub">Preparation records and internal handover audit only. No issued invoices, VAT ledger postings, or payment processing.</p></div><a class="btn light" href="{{ route('ra.corporate.index') }}">Corporate accounts</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="card"><form method="GET" action="{{ route('ra.corporate.finance.register') }}"><label>Search internal reference, billing name, or customer reference</label><input name="q" maxlength="120" value="{{ request('q') }}"><label>Handover status</label><select name="state"><option value="all">All</option><option value="pending" @selected(request('state')==='pending')>Awaiting handover</option><option value="handed_over" @selected(request('state')==='handed_over')>Handed over</option></select><button type="submit" class="btn">Apply</button> <a class="btn light" href="{{ route('ra.corporate.finance.export', request()->only(['q','state'])) }}">Export CSV</a></form></div>
@forelse($records as $p)
<div class="card"><h2>{{ $p->internal_reference }} · Batch #{{ $p->batch_id }}</h2><p>{{ $p->billing_name }} · {{ $p->currency }} {{ number_format($p->gross_minor/100,2) }} indicative gross (net {{ number_format($p->net_minor/100,2) }} + VAT {{ number_format($p->vat_minor/100,2) }})</p><p>Prepared: {{ $p->prepared_at }} · <a href="{{ route('ra.corporate.invoice.preparation', $p->batch_id) }}">View preparation</a></p>
@if($p->handover_id)<div class="notice">Handed to {{ $p->handed_to }} · {{ $p->handed_at }} · Ref: {{ $p->handover_reference }}</div><p>{{ $p->handover_note }}</p>
@else
<form method="POST" action="{{ route('ra.corporate.finance.handover',$p->id) }}">@csrf<label>Finance recipient / team</label><input name="handed_to" maxlength="180" required><label>Unique internal handover reference</label><input name="handover_reference" maxlength="120" required><label>Handover notes (mandatory)</label><textarea name="note" maxlength="2000" required></textarea><button type="submit" class="btn">Log internal handover</button></form>
@endif
</div>
@empty<div class="notice">No prepared billing records match these filters.</div>@endforelse
{{ $records->links() }}
@endsection
