@extends('ra.layout')
@section('title','Supplier purchase order email')
@section('topbar','Supplier purchase order email')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Purchasing</div><h1>Supplier email · {{ $snapshot['reference'] }}</h1><p class="sub">Review the saved supplier and the order before sending.</p></div><a class="btn soft" href="{{ route('ra.po.show',$o->id) }}">Back to purchase order</a></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error">{{ $errors->first() }}</div>@endif
<div class="notice" style="overflow-wrap:anywhere"><strong>Sending readiness: {{ $mailReadiness['status'] }}</strong>
<p>From: {{ $mailReadiness['sender'] ?: 'Not configured' }} · {{ $mailReadiness['transport_label'] }}</p>
<p>{{ $mailReadiness['detail'] }}</p></div>
@if($dispatch)
<div class="notice">
@if($dispatch->status==='prepared')<strong>Prepared · not sent</strong><br>This saved copy is ready for your review.
@elseif($dispatch->status==='accepted')<strong>Accepted by the mail transport</strong><br>This does not confirm supplier delivery, reading or order acceptance. Accepted at {{ $dispatch->accepted_at }}.
@elseif($dispatch->status==='delivery_unknown')<strong>Delivery outcome unknown</strong><br>The send may have reached the mail service. Check the supplier and mail records before preparing another attempt. This attempt will not be retried.
@else<strong>Send started · outcome not yet recorded</strong><br>Do not send another copy while this attempt is unresolved. Check the mail records if this status persists.
@endif
</div>
@endif
@if($canReviewUnknown ?? false)
<div class="card" style="margin-bottom:18px"><h2>Record the outcome after checking</h2>
<p>This attempt has been unresolved for at least ten minutes. A shop owner may record that delivery is unknown after checking the mail service and supplier. This does not cancel or resend the email.</p>
<form method="POST" action="{{ route('ra.po.dispatch.review',[$o->id,$dispatch->id]) }}">@csrf
<div class="field"><label>What did you check?</label><textarea name="reason" minlength="10" maxlength="1000" required></textarea></div>
<p><label><input type="checkbox" name="confirm_review" value="1" required> I checked this attempt and cannot confirm its delivery outcome.</label></p>
<button class="btn soft">Record delivery outcome as unknown</button></form></div>
@endif
<div class="card" style="margin-bottom:18px"><p><strong>To:</strong> {{ $snapshot['supplier']['name'] }} &lt;{{ $snapshot['supplier']['email'] ?: 'No saved email address' }}&gt;</p><p>The recipient comes from this purchase order's saved supplier record.</p>
@if(!$dispatch)
@if(!$supplierEmailValid)<div class="notice error">A valid email must be recorded for the supplier before an email can be prepared. The purchase order can still be printed.</div>@endif
@if($o->status!=='submitted')<div class="notice">Submit this purchase order before preparing a supplier email.</div>@endif
@if($previous)<div class="notice"><strong>Previous attempt #{{ $previous->id }}: {{ str_replace('_',' ',$previous->status) }}</strong><br><a href="{{ route('ra.po.dispatch.show',[$o->id,$previous->id]) }}">Review the previous attempt</a>. Preparing another copy does not cancel a message already accepted or in transit.</div>@endif
<form method="GET" action="{{ route('ra.po.dispatch.preview',$o->id) }}" style="margin-bottom:12px">
<div class="field"><label>Note to the supplier for this email (optional)</label><textarea name="cover_note" maxlength="1000" rows="3">{{ $coverNote ?? '' }}</textarea></div>
<button class="btn soft">Preview with this note</button> <small>The note shown in the preview below is the wording that will be saved and sent.</small></form>
<form method="POST" action="{{ route('ra.po.dispatch.prepare',$o->id) }}">@csrf
<input type="hidden" name="dispatch_key" value="{{ $dispatchKey }}"><input type="hidden" name="snapshot_sha256" value="{{ $snapshotHash }}">
@if(($coverNote ?? null) !== null)<input type="hidden" name="cover_note" value="{{ $coverNote }}">@endif
@if($previous)<input type="hidden" name="reviewed_previous_dispatch_id" value="{{ $previous->id }}"><p><label><input type="checkbox" name="review_confirmed" value="1" required> I checked the previous attempt and the supplier's receipt, and a new email is needed.</label></p>@endif
<button class="btn" @disabled(!$supplierEmailValid || $o->status!=='submitted' || $previous?->status==='sending')>Prepare this email</button>
<small>Preparation saves a copy. It sends nothing.</small></form>
@else
<div class="quick"><a class="btn soft" href="{{ route('ra.po.dispatch.draft',[$o->id,$dispatch->id]) }}">Download email draft (.eml)</a>
@if(in_array($dispatch->status,['accepted','delivery_unknown'],true))<a class="btn soft" href="{{ route('ra.po.dispatch.preview',$o->id) }}">Review a new attempt</a>@endif</div>
@if($dispatch->status==='prepared')
@if($canSend)<form method="POST" action="{{ route('ra.po.dispatch.send',[$o->id,$dispatch->id]) }}" style="margin-top:16px">@csrf
<input type="hidden" name="dispatch_key" value="{{ $dispatchKey }}"><input type="hidden" name="snapshot_sha256" value="{{ $snapshotHash }}">
<p><label><input type="checkbox" name="confirm_send" value="1" required> I checked the supplier email and this purchase order, and I want to send this copy now.</label></p>
<button class="btn">Send purchase order email</button></form>
@else<div class="notice" style="margin-top:14px">Supplier email sending is currently unavailable. Download the email draft or print the purchase order.</div>@endif
@endif
@endif
<p style="margin-top:18px"><a href="{{ route('ra.po.print',$o->id) }}" target="_blank" rel="noopener">Open current printable purchase order</a></p></div>
<div class="card">@include('ra.operations.purchase_order_document')</div>
@endsection
