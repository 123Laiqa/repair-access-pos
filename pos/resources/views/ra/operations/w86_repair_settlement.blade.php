@extends('ra.layout')
@section('title', 'Repair settlement evidence #'.$ticket->id)
@section('topbar', 'Repair settlement review')
@section('content')
<div class="pagehead">
 <div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $ticket->id }}</div><h1>Repair payment evidence</h1><p class="sub">{{ $ticket->device_brand }} {{ $ticket->device_model }} · {{ $branch->name }}</p></div>
 <div class="actions"><a class="btn light" href="{{ route('ra.repair_lifecycle.show', $ticket->id) }}">Lifecycle overview</a><a class="btn soft" href="{{ route('ra.repairs.show', \App\Support\RaRepairSlug::key($ticket->id)) }}">Ticket details</a></div>
</div>
<div class="notice"><b>Settlement NOT VERIFIED — customer handover remains locked.</b> This repair has no verified repair-specific sale/payment mapping. Never treat ticket completion, a matching customer, a quote, or another sale as proof of payment.</div>
<div class="grid two">
 <div class="card"><h2>Repair evidence</h2>
  <p><b>Ticket status:</b> {{ ucwords(str_replace('_',' ', $ticket->status)) }}</p>
  <p><b>Original quote:</b> £{{ number_format(((int)$ticket->quote_pence)/100, 2) }}</p>
  <p><b>Latest quote revision:</b> @if($latestQuote) v{{ $latestQuote->version }} · {{ str_replace('_',' ', $latestQuote->decision_status) }} · £{{ number_format(((int)$latestQuote->amount_pence)/100, 2) }} @else Not recorded @endif</p>
  <p><b>Parts:</b> {{ $parts ? $parts->line_count.' issue(s), '.$parts->unit_count.' units' : 'Not available' }}</p>
 </div>
 <div class="card"><h2>Settlement controls</h2>
  <p><b>Explicit sale link:</b> Not verified</p>
  <p><b>Payment allocation:</b> Not verified</p>
  <p><b>Refunds and void adjustments:</b> Not reconciled</p>
  <p><b>Outstanding balance:</b> Unknown — not £0.00</p>
  <p><b>Customer / recipient authorization:</b> Not verified</p>
  <p><b>Handover decision:</b> HOLD</p>
 </div>
</div>
<div class="card"><h2>Evidence requirements before handover unlock</h2>
 <p>Use an explicit shop/repair/sale allocation with amount, currency and audit trail; reconcile posted payments, refunds, returns, credit notes and VOID records; separately verify customer or authorized recipient and approved QC. Do not automatically associate a sale just because it belongs to this customer.</p>
 <p class="tiny">Read-only screen. No payment entry, linking, repair-status change, migrations or stock writes. Existing W84 server-side handover block must remain enabled.</p>
</div>
<div class="card"><h2>Review a specific sale link</h2><p>A separate Owner/Manager evidence review can record a genuine repair-to-sale mapping, but never marks payment verified.</p><a class="btn light" href="{{ route('ra.w89.repair_sale_link.show',$ticket->id) }}">Review repair-to-sale evidence</a></div>
@endsection
