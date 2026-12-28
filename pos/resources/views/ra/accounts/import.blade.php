@extends('ra.layout')
@section('title', 'Import accounts')
@section('topbar', 'Import accounts')
@section('content')
<div class="pagehead"><div><h1>Import accounts</h1><p class="sub">Add customers and suppliers from Excel, with what is owed today.</p></div></div>
@include('ra.phones._nav')
@if($rows)@php $bad = count(array_filter($rows, fn ($r) => $r['why'] !== '')); $good = count($rows) - $bad; @endphp
<div class="card"><h2>{{ $good }} ready{{ $bad ? ", $bad to fix" : '' }}</h2><p>Nothing is saved yet.</p><div class="table-wrap"><table class="ph-list"><thead><tr><th>Row</th><th>Name</th><th>Type</th><th>Phone</th><th>Email</th><th>VAT number</th><th class="ph-num">Balance</th><th>Check</th></tr></thead><tbody>
@foreach($rows as $r)<tr @if($r['why']) style="background:#fdecec" @endif><td>{{ $r['row'] }}</td><td>{{ $r['name'] }}</td><td>{{ $r['kind'] === 'both' ? 'Customer and supplier' : (\App\Services\Phones\Accounts::KINDS[$r['kind']] ?? $r['kind']) }}</td><td>{{ $r['phone'] }}</td><td>{{ $r['email'] }}</td><td>{{ $r['vat_number'] }}</td><td class="ph-num">{{ $r['why'] ? $r['balance'] : \App\Services\Phones\PhoneTrade::money($r['pence']) }}</td><td>{{ $r['why'] ?: 'Ready' }}</td></tr>@endforeach</tbody></table></div>
@if($good)<form method="post" action="{{ route('ra.accounts.import.save') }}" style="margin-top:14px">@csrf<input type="hidden" name="key" value="{{ $key }}"><button class="btn">{{ $bad ? "Leave out the red rows and add $good" : "Add $good" }}</button></form>@endif</div>@endif
<form class="card" method="post" action="{{ route('ra.accounts.import.check') }}" enctype="multipart/form-data">@csrf<p>One row for each account. Only Name is needed. A balance with a minus means you owe them.</p><p><a class="btn soft" href="{{ route('ra.accounts.import.example') }}">Download the example</a></p>
<div class="ph-row"><div class="field"><label for="i-f">Excel or CSV file</label><input id="i-f" type="file" name="file" accept=".xlsx,.csv" required></div><div class="field"><label for="i-d">Balances are from</label><input id="i-d" type="date" name="entry_on" required value="{{ $on ?? now('Europe/London')->format('Y-m-d') }}" max="{{ now('Europe/London')->format('Y-m-d') }}"></div><button class="btn">Check the file</button></div></form>
@endsection
