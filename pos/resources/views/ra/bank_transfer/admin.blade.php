@extends('ra.layout')
@section('title','Bank payments')
@section('topbar','Bank payments')
@section('content')
@php $B = \App\Services\RaBankTransfer::class; $at = fn ($d, $f = 'j M Y') => \Carbon\Carbon::parse($d)->timezone('Europe/London')->format($f); @endphp
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Bank payments</h1><p class="sub">Look for the reference and the amount in our bank. Press Received only when the money is there: the top-up or plan starts straight away.</p></div>
@if($super)<div class="actions"><a class="btn light" href="{{ route('ra.admin.billing.bank.setup') }}">Bank details and top-ups</a></div>@endif</div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
@if($missing)<div class="card"><h2>Before shops can use this</h2><ul style="margin:0;padding-left:18px">@foreach($missing as $m)<li>{{ $m }}</li>@endforeach</ul></div>@endif
<div class="actions" style="margin-bottom:14px"><a class="btn {{ $done || $find !== '' ? 'light' : '' }}" href="{{ route('ra.admin.billing.bank') }}">Waiting</a><a class="btn {{ $done && $find === '' ? '' : 'light' }}" href="{{ route('ra.admin.billing.bank', ['show' => 'done']) }}">Answered</a>
<form method="GET" style="display:flex;gap:7px"><input name="find" value="{{ $find }}" maxlength="18" placeholder="Find a reference" aria-label="Find a reference"><button class="btn light">Find</button></form></div>
<div class="card">@if($rows->isEmpty())<p class="muted">{{ $find !== '' ? 'No payment has that reference.' : ($done ? 'Nothing answered yet.' : 'No payments are waiting.') }}</p>@else
<div class="table-wrap"><table><thead><tr><th>Shop</th><th>For</th><th>Amount</th><th>Reference</th><th>Date</th><th>Status</th><th></th></tr></thead><tbody>
@foreach($rows as $p)
<tr><td><strong>{{ $p->shop ?? 'Shop removed' }}</strong><div class="table-sub">Shop {{ $p->ra_shop_id }}</div></td>
<td>{{ $p->name }}@if($p->covers_from)<div class="table-sub">{{ $at($p->covers_from) }} to {{ \Carbon\Carbon::parse($p->covers_to)->subDay()->format('j M Y') }}</div>@endif</td>
<td><strong>{{ $B::money((int) $p->amount_pence) }}</strong>@if($p->vat_pence)<div class="table-sub">with {{ $B::money((int) $p->vat_pence) }} VAT</div>@endif</td><td><strong>{{ $p->reference }}</strong></td><td>{{ $at($p->created_at) }}</td>
<td>@include('ra.bank_transfer._status', ['status' => $p->status, 'words' => $B::STAFF_SAYS]) @if($B::late($p))<span class="pill rejected">Late</span>@endif
@foreach($p->log as $e)@if($e->action !== 'made')<div class="table-sub">{{ $B::STAFF_SAYS[$e->action] ?? $e->action }}: {{ $e->who ?? 'the system' }}, {{ $at($e->created_at, 'j M Y H:i') }}</div>@endif @endforeach
@foreach($p->pictures as $pic)<div class="table-sub"><a href="{{ route('ra.admin.billing.bank.picture', [$p->id, $pic->id]) }}" target="_blank" rel="noopener">Open screenshot{{ $p->pictures->count() > 1 ? ' '.$loop->iteration : '' }}</a></div>@endforeach</td>
<td>@if($p->status !== 'received')<div class="actions">
<form method="POST" action="{{ route('ra.admin.billing.bank.decide', $p->id) }}" onsubmit="return confirm(this.dataset.ask)" data-ask="Is {{ $B::money((int) $p->amount_pence) }} with reference {{ $p->reference }} in our bank? This can’t be undone here.">@csrf<input type="hidden" name="answer" value="received"><button class="btn small">Received</button></form>
@if($p->status === 'waiting')<form method="POST" action="{{ route('ra.admin.billing.bank.decide', $p->id) }}">@csrf<input type="hidden" name="answer" value="not_received"><button class="btn light small">Not received</button></form>@endif</div>@endif</td></tr>
@endforeach</tbody></table></div>@endif</div>
@endsection
