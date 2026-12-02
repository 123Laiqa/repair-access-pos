@extends('ra.layout')
@section('title','Repair draft invoice #'.$repair->id)
@section('topbar','Repair invoice draft')
@section('content')
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $repair->id }}</div><h1>Repair charge — draft only</h1><p class="sub">{{ $repair->device_brand }} {{ $repair->device_model }}</p></div><a class="btn light" href="{{ route('ra.w93.repair_settlement_blockers.show',$repair->id) }}">Settlement blockers</a></div>
<div class="notice"><b>NOT AN ISSUED INVOICE. NO PAYMENT OR SETTLEMENT CERTIFIED.</b> W94 stores an Owner-created quote snapshot only. It does not create a receivable journal entry, allocate POS receipts, send an invoice, change repair status or unlock W84 handover.</div>
@if(session('success'))<div class="notice">{{ session('success') }}</div>@endif
@if($errors->any())<div class="card"><b>Draft not created</b><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="card"><h2>Repair quote</h2><p><b>Current repair quote:</b> £{{ number_format(((int)$repair->quote_pence)/100,2) }}</p><p><b>Customer handover:</b> HOLD · <b>Settlement:</b> NOT VERIFIED</p></div>
@if(!$ready)
<div class="card"><h2>Database migration pending</h2><p>No draft can be created until the targeted W94 MySQL migration has run. Do not use unrelated POS payments as proof of repair settlement.</p></div>
@elseif($draft)
<div class="card"><h2>Draft #{{ $draft->id }}</h2><p><b>State:</b> {{ $draft->status }} (NOT issued or approved)</p><p><b>Snapshot amount:</b> £{{ number_format(((int)$draft->quote_snapshot_pence)/100,2) }} {{ $draft->currency }}</p><p><b>Created:</b> {{ $draft->created_at }}</p>
@if((int)$repair->quote_pence !== (int)$draft->quote_snapshot_pence)<p><b>QUOTE CHANGED:</b> Current quote differs from draft. Reconciliation must stop until reviewed.</p>@endif
<p>This draft is immutable through W94. It is not a payment and not customer-ready invoice. No payment allocation or outstanding balance is certified.</p></div>
@else
<div class="card"><h2>Create a draft quote snapshot</h2><p>Owner only. This writes ONE internal, unapproved draft row tied to this repair, its current customer, shop and branch. Nothing is sent to the customer. Only create when the quote is genuine and independently confirmed.</p>
@if(auth()->user()->ra_role==='owner' && (int)$repair->quote_pence>0)
<form method="POST" action="{{ route('ra.w94.repair_invoice_draft.store',$repair->id) }}">@csrf
<label style="display:block;margin-bottom:14px"><input type="checkbox" name="ack" value="1" required> I confirm this quote is real and understand this records only an UNAPPROVED DRAFT, not an invoice or received payment.</label>
<button class="btn" type="submit">Create unapproved draft — no payment</button></form>
@else<p>Only the shop Owner can create a draft. Repair quote must be positive.</p>@endif
</div>
@endif
<div class="card"><h2>Repair receipt register</h2><p>Two-Owner, repair-specific receipt evidence; not issued invoice or final paid settlement.</p><a class="btn light" href="{{ route('ra.w95.receipt_review.show',$repair->id) }}">Open receipt review</a></div>
@endsection
