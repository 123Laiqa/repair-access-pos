@extends('ra.layout')
@section('title','Sales ledger')
@section('topbar','Sales ledger')
@section('content')
@php $m = fn ($p) => '£'.number_format($p / 100, 2); @endphp
<div class="pagehead"><div><div class="eyebrow">Trade credit</div><h1>Sales ledger</h1><p class="sub">Every invoice, return credit and payment on account from {{ \Carbon\Carbon::parse($ledger['from'])->format('j M Y') }} to {{ \Carbon\Carbon::parse($ledger['to'])->format('j M Y') }}.</p></div>
<div class="actions"><a class="btn soft" href="{{ route('ra.credit-accounts.ledger', ['from' => $ledger['from'], 'to' => $ledger['to'], 'format' => 'csv']) }}">Download CSV</a> <a class="btn soft" href="{{ route('ra.credit-accounts.index') }}">Credit accounts</a></div></div>
@if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif
<form method="GET" class="card"><label>From <input type="date" name="from" value="{{ $ledger['from'] }}"></label> <label>To <input type="date" name="to" value="{{ $ledger['to'] }}"></label> <button class="btn">Show</button></form>
<div class="card"><h2>Trade debtors (balance sheet)</h2>
<table class="table"><tbody>
<tr><td>Owed at the start</td><td>{{ $m($ledger['opening_pence']) }}</td></tr>
<tr><td>Sold on account</td><td>+ {{ $m($ledger['invoiced']) }}</td></tr>
<tr><td>Return credits</td><td>− {{ $m($ledger['credited']) }}</td></tr>
<tr><td>Payments received</td><td>− {{ $m($ledger['received']) }}</td></tr>
<tr><th>Owed at the end (trade debtors)</th><th>{{ $m($ledger['closing_pence']) }}</th></tr>
</tbody></table></div>
<div class="card"><h2>Entries</h2>
@if(!$ledger['lines'])<p>No entries in this period.</p>@else
<div class="table-wrap"><table class="table"><thead><tr><th>Date</th><th>Customer</th><th>Type</th><th>Reference</th><th>Due</th><th>Debit</th><th>Credit</th></tr></thead><tbody>
@foreach($ledger['lines'] as $l)<tr><td>{{ \Carbon\Carbon::parse($l['date'])->format('j M Y') }}</td><td>{{ $l['name'] }}</td><td>{{ $l['type'] }}</td><td>{{ $l['ref'] }}</td><td>{{ $l['due_on'] ? \Carbon\Carbon::parse($l['due_on'])->format('j M Y') : '' }}</td><td>{{ $l['debit'] ? $m($l['debit']) : '' }}</td><td>{{ $l['credit'] ? $m($l['credit']) : '' }}</td></tr>@endforeach
</tbody></table></div>@endif
</div>
@endsection
