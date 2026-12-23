@extends('ra.layout')
@section('title','Estimate')
@section('topbar','Sell')
@section('content')
@include('ra.estimates._style')
@php
    $N = \App\Services\RaEstimates::class; $no = $N::number($e->id); $gbp = fn ($p) => '£'.number_format($p / 100, 2);
    $day = fn ($d) => \Carbon\Carbon::parse($d)->timezone('Europe/London')->format('j M Y');
    $device = trim($e->device_brand.' '.$e->device_model);
    $text = "Hello {$e->name},\n\nHere is your estimate $no from {$shop->name}".($device ? " for your $device" : '').":\n".$lines->map(fn ($l) => '- '.($l->quantity > 1 ? $l->quantity.' x ' : '').$l->name.': '.$gbp($l->line_pence))->implode("\n").($e->discount_pence ? "\n- Discount: -".$gbp($e->discount_pence) : '')."\n\nTotal: ".$gbp($e->total_pence).($e->valid_until ? "\nValid until ".$day($e->valid_until) : '').($e->notes ? "\n\n".$e->notes : '')."\n\nReply to this message if you would like to go ahead.";
@endphp
<div class="pagehead print-hide"><div><h1>Estimate {{ $no }} @include('ra.estimates._state')</h1><p class="sub">Made by {{ $by ?: 'a former member of staff' }}, {{ $day($e->created_at) }}</p></div>
<div class="actions">@if($e->ra_repair_id)<a class="btn" href="{{ route('ra.repairs.show', $e->ra_repair_id) }}">Open repair #RA-R{{ $e->ra_repair_id }}</a>@else<a class="btn soft" href="{{ route('ra.estimates.edit', $e->id) }}">Edit</a><form method="POST" action="{{ route('ra.estimates.book', $e->id) }}">@csrf<button class="btn" @disabled($e->status === 'declined')>Book it in</button></form>@endif</div></div>
<div class="card print-hide"><div class="actions" style="flex-wrap:wrap">
<button type="button" class="btn light" onclick="raPrintReceipt('a4')">Print A4</button><button type="button" class="btn light" onclick="raPrintReceipt('80')">Print 80mm</button>
@if($e->email)<a class="btn light" href="mailto:{{ rawurlencode($e->email) }}?subject={{ rawurlencode("Your estimate $no from ".$shop->name) }}&body={{ rawurlencode($text) }}">Write email</a>@endif
<button type="button" class="btn light" id="cp">Copy as text</button>
@if(!$e->ra_repair_id)<form method="POST" action="{{ route('ra.estimates.status', $e->id) }}" class="actions" style="flex-wrap:wrap">@csrf @foreach(['sent' => 'Given to customer', 'accepted' => 'Customer said yes', 'declined' => 'Customer said no'] as $k => $n)@if($e->status !== $k)<button class="btn light" name="status" value="{{ $k }}">{{ $n }}</button>@endif @endforeach</form>@endif</div>
<textarea id="tx" hidden readonly rows="8" aria-label="Estimate as text">{{ $text }}</textarea><p class="tiny" style="margin:10px 0 0" id="cs" role="status">The POS does not send this for you. Write email opens your own email app.</p></div>
@include('ra.operations.partials.retail_document_print')
<div class="card ra-sale-receipt" style="max-width:760px;margin:auto"><h1>{{ $shop->name }}</h1><h2>Estimate {{ $no }}</h2><p>Date: {{ $day($e->created_at) }}@if($e->valid_until)<br>Valid until: {{ $day($e->valid_until) }}@endif</p>
<div class="ra-document-identity"><div><strong>From</strong><p>{{ collect([$shop->name, $branch->name, $branch->address, $branch->city, $branch->postcode, $branch->phone])->filter()->unique()->implode("\n") }}</p>@if($vatNumber)<p>VAT registration: {{ $vatNumber }}</p>@endif</div>
<div><strong>For</strong><p>{{ collect([$e->name, $e->phone, $e->email])->filter()->implode("\n") }}</p>@if($device || $e->imei)<p>{{ collect([$device, $e->imei ? 'IMEI or serial '.$e->imei : null])->filter()->implode("\n") }}</p>@endif</div></div>
<div class="table-wrap"><table style="min-width:0"><thead><tr><th>Description</th><th>Qty</th><th>Unit</th><th>Line total</th></tr></thead><tbody>@foreach($lines as $l)<tr><td>{{ $l->name }}</td><td data-label="Qty">{{ $l->quantity }}</td><td data-label="Unit">{{ $gbp($l->unit_pence) }}</td><td data-label="Line total">{{ $gbp($l->line_pence) }}</td></tr>@endforeach</tbody></table></div>
<div class="ra-document-totals">@if($e->discount_pence)<p>Discount <b>-{{ $gbp($e->discount_pence) }}</b></p>@endif @if($e->vat_pence)<p>Before VAT <b>{{ $gbp($e->total_pence - $e->vat_pence) }}</b></p><p>VAT <b>{{ $gbp($e->vat_pence) }}</b></p>@endif<p><strong>Total</strong> <b>{{ $gbp($e->total_pence) }}</b></p></div>
@if($e->notes)<p style="white-space:pre-line">{{ $e->notes }}</p>@endif @if($e->terms)<h3>Terms</h3><p class="tiny" style="white-space:pre-line">{{ $e->terms }}</p>@endif<p class="tiny">This is an estimate, not an invoice.</p></div>
<script>document.getElementById('cp').addEventListener('click',async()=>{const t=document.getElementById('tx'),s=document.getElementById('cs');try{await navigator.clipboard.writeText(t.value);s.textContent='Copied. Paste it into a message.';}catch(e){t.hidden=false;t.focus();t.select();s.textContent='Copy the text above.';}});</script>
@endsection
