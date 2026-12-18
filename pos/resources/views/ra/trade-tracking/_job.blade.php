@if(\App\Services\RaTradeTracking::enabled())
@include('ra.trade-tracking._style')
@php
 $ttRepair = $job->retail_repair_id && $sender ? \Illuminate\Support\Facades\DB::table('ra_repairs')->where('id',$job->retail_repair_id)->where('ra_shop_id',$job->sender_shop_id)->first() : null;
 $ttRepairs = $sender ? \App\Services\RaTradeTracking::linkableRepairs((int) $job->sender_shop_id) : collect();
 $ttSuggest = \App\Services\RaTradeTracking::CUSTOMER_STATUS[$job->status] ?? null;
@endphp
<div class="card" id="ra-tt-job"><h2>Tracking</h2>
@include('ra.trade-tracking._stages', ['stages'=>\App\Services\RaTradeTracking::JOB_STAGES,'stage'=>\App\Services\RaTradeTracking::jobStage($job->status)])
<form method="POST" action="{{ route('ra.trade.tracking.job.details',$job->id) }}" style="margin-top:12px">@csrf
<div class="grid two">
 <div><label>IMEI</label><input name="imei" value="{{ old('imei',$job->imei) }}" inputmode="numeric" maxlength="16" placeholder="15 digits"></div>
 <div><label>Courier</label><input name="courier" value="{{ old('courier',$job->courier) }}" maxlength="40" placeholder="Royal Mail, DPD…"></div>
 <div><label>Tracking number</label><input name="tracking_number" value="{{ old('tracking_number',$job->tracking_number) }}" maxlength="60"></div>
 @if($sender)<div><label>Your repair ticket</label><select name="retail_repair_id"><option value="">Not linked</option>
  @if($ttRepair && !$ttRepairs->contains('id',$ttRepair->id))<option value="{{ $ttRepair->id }}" selected>#{{ $ttRepair->id }} {{ $ttRepair->device_brand }} {{ $ttRepair->device_model }}</option>@endif
  @foreach($ttRepairs as $rr)<option value="{{ $rr->id }}" @selected((int)$job->retail_repair_id===(int)$rr->id)>#{{ $rr->id }} {{ $rr->customer_name }} · {{ $rr->device_brand }} {{ $rr->device_model }} · {{ str_replace('_',' ',$rr->status) }}</option>@endforeach
 </select></div>@endif
</div><button class="btn light">Save tracking details</button></form>
@if($sender)
<h3 style="margin-top:16px">Update your customer</h3>
@if(!$ttRepair)<p class="muted">Link your repair ticket above to update the customer from here.</p>
@else
<p class="sub">Repair ticket #{{ $ttRepair->id }} is <strong>{{ str_replace('_',' ',$ttRepair->status) }}</strong>.@if($job->customer_updated_at) Last updated from this job {{ $job->customer_updated_at }}.@endif The customer gets your usual repair status message, if status messages are on for your shop. Trade prices and the trade shop's name are not shared.</p>
<form method="POST" action="{{ route('ra.trade.tracking.job.customer',$job->id) }}">@csrf
<div class="grid two"><div><label>Set repair status to</label><select name="status">@foreach(\App\Services\RaTradeTracking::RETAIL_STATUSES as $s)<option value="{{ $s }}" @selected($s===$ttSuggest)>{{ ucfirst(str_replace('_',' ',$s)) }}</option>@endforeach</select></div>
<div><label>Note on the repair (optional)</label><input name="note" maxlength="1000"></div></div>
<button class="btn">Update repair and customer</button></form>@endif
@endif
</div>
@endif
