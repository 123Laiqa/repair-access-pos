@extends('ra.layout')
@section('content')
<div style="max-width:1100px;margin:24px auto;padding:12px">
 <h1>W110 · Repair invoice receipt allocation</h1>
 <p>Repair #{{ $repair->id }} · @if(auth()->user()->ra_role!=='cashier')<a href="{{ route('ra.w109.invoice.show',$repair->id) }}">Issued invoice</a> · @endif<a href="{{ route('ra.w95.receipt_review.show',$repair->id) }}">W95 receipt evidence</a></p>
 <div style="padding:18px;border:1px solid #c8d9e7;border-radius:12px;margin:16px 0">Link an owner-reviewed receipt to the issued repair invoice. A different owner then reviews the allocation. The collection screen checks the full repair evidence before release.</div>
 @if(session('success'))<p style="color:#166534">{{session('success')}}</p>@endif
 @if($errors->any())<div style="color:#991b1b">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
 @if(!$ready)
 <h2>W110 migration pending</h2><p>No writes available until targeted migration is applied.</p>
 @elseif(!$invoice)
 <h2>No issued invoice</h2><p>An owner must issue the repair invoice before staff can request an allocation.</p>
 @else
 <section style="border:1px solid #dbe5ef;border-radius:12px;padding:20px;margin:15px 0">
  <h2>Invoice {{ $invoice->invoice_number }}</h2>
  <p>Issued gross: £{{ number_format($invoice->gross_pence/100,2) }} · Independently reviewed allocation evidence: £{{ number_format($verified/100,2) }} · Pending review: £{{ number_format($pending/100,2) }}</p>
  @if($blocked)<p style="color:#9a3412"><strong>Reversal evidence conflict:</strong> reviewed allocation evidence cannot establish a reliable net amount. Independent reconciliation required.</p>@endif
  <p><strong>Amounts above reflect reviewed receipt records. Check collection readiness before releasing the device.</strong></p>
 </section>
 @if(auth()->user()->ra_role === 'owner' || config('ra_financial.actions_enabled',false))
 <section style="border:1px solid #dbe5ef;border-radius:12px;padding:20px;margin:15px 0"><h2>Request a genuine receipt allocation</h2><p>A different owner reviews each allocation.</p>
 <form method="POST" action="{{route('ra.w110.allocations.allocate',$repair->id)}}">@csrf
 <label>Verified W95 receipt evidence <select name="receipt_id" required style="display:block;width:100%;padding:12px;margin:8px 0">
 <option value="">Select verified receipt</option>
 @foreach($receipts as $r)<option value="{{$r->id}}">Receipt #{{$r->id}} — £{{number_format($r->amount_pence/100,2)}} — {{ $r->evidence_reference }}</option>@endforeach
 </select></label>
 <label>Evidence allocation reason <textarea name="evidence_note" required minlength="12" maxlength="500" style="display:block;width:100%;padding:10px;margin:8px 0"></textarea></label>
 <label><input type="checkbox" name="ack" value="1" required> I reviewed genuine source documents; this is NOT certified payment settlement.</label>
 <div style="margin-top:12px"><button type="submit">Request allocation review</button></div></form></section>
 @endif
 <section style="border:1px solid #dbe5ef;border-radius:12px;padding:20px;margin:15px 0"><h2>Permanent allocation review history</h2>
 @forelse($entries as $a)
 <div style="border-top:1px solid #eee;padding:12px 0"><strong>#{{ $a->id }} · £{{ number_format($a->amount_pence/100,2) }} · {{str_replace('_',' ',$a->status)}}</strong>
 <p>W95 receipt #{{$a->ra_repair_receipt_review_id}} · Requested by staff #{{$a->allocated_by}} · Reviewed by: {{$a->reviewed_by ?? 'pending'}}</p>
 <p>{{ $a->evidence_note }}</p>
 @if($a->status==='pending_review' && auth()->user()->ra_role==='owner' && (int)$a->allocated_by !== (int)auth()->id())
 <form method="POST" action="{{route('ra.w110.allocations.review',[$repair->id,$a->id])}}">@csrf
 <label>Review note <input type="text" name="review_note" required minlength="10" maxlength="500" style="display:block;width:100%;padding:10px;margin:8px 0"></label>
 <label><input type="checkbox" name="ack" value="1" required> I independently checked the receipt and invoice evidence.</label>
 <div style="margin-top:12px"><button name="decision" value="accept" type="submit">Accept evidence allocation</button> <button name="decision" value="reject" type="submit">Reject</button></div></form>
 @endif
 </div>
 @empty <p>No allocation requests recorded.</p> @endforelse
 </section>
 @endif
</div>
@endsection
