@extends('ra.layout')
@section('title','Buyback verification')
@section('topbar','Buyback verification')
@section('content')
<div class="pagehead"><h1>Pending buyback review</h1></div>
<p>Review physical ownership declaration and genuine payout evidence before approving. Recording a reference does not send money.</p>
@foreach($rows as $row)
<div class="card"><h2>Intake #{{ $row->ra_catalog_buy_intake_id }} · {{ $row->imei_serial }}</h2>
<p>Agreed payout: £{{ number_format($row->acquisition_pence / 100,2) }} · Recorded method: {{ $row->payment_method }}</p>
<p>Seller declaration reference: {{ $row->seller_declaration_reference }}</p>
@if(\App\Services\Connections\RaDeviceChecks::available())@php($imeiCheck = \App\Services\Connections\RaDeviceChecks::latest((int) auth()->user()->ra_shop_id, $row->imei_serial))
<p class="{{ $imeiCheck && $imeiCheck->result === 'clear' ? 'muted' : 'alert warning' }}">IMEI check: {{ $imeiCheck ? \App\Services\Connections\RaDeviceChecks::RESULTS[$imeiCheck->result].' ('.\Carbon\Carbon::parse($imeiCheck->created_at)->setTimezone('Europe/London')->format('j M H:i').')' : 'not checked yet. Run an IMEI check before approving.' }}</p>@endif
@if((int)$row->intake_actor_id === (int)auth()->id())
<p>Independent owner review required; the intake recorder cannot approve this device.</p>
@else
<form method="POST" action="{{ route('ra.buyback.release',$row->ra_catalog_buy_intake_id) }}">@csrf
<label>Actual payout receipt or transfer reference <input type="text" name="payout_evidence_reference" minlength="5" maxlength="160" required></label>
<label>Review notes <textarea name="payout_review_note" minlength="10" maxlength="500" required></textarea></label>
<label><input type="checkbox" name="seller_ownership_verified" value="1" required> I independently reviewed the seller ownership declaration and supporting evidence</label>
<label><input type="checkbox" name="payout_evidence_verified" value="1" required> I independently checked actual payout evidence against the agreed purchase amount and payment method</label>
<button class="btn primary" type="submit">Approve and release stock</button>
</form>
@endif
</div>
@endforeach
@if($rows->isEmpty())<div class="card">No pending buyback review records.</div>@endif
@endsection
