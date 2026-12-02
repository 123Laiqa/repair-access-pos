@extends('ra.layout')
@section('title','Repair QC and Handover #'.$ticket->id)
@section('topbar','Repair quality check and handover')
@section('content')
<style>.form-grid>.btn,.form-grid>button{grid-column:1/-1;justify-self:start;width:auto}.ra-check{display:flex!important;align-items:center;gap:10px;font-weight:600;margin:4px 0}.ra-check input{width:18px!important;height:18px!important;margin:0;flex:none}</style>
<div class="pagehead"><div><div class="eyebrow">RETAIL REPAIR · #RA-R{{ $ticket->id }}</div><h1>Quality check &amp; handover</h1><p class="sub">{{ $ticket->device_brand }} {{ $ticket->device_model }} · Status: {{ $ticket->status }}</p></div><div class="actions"><a class="btn light" href="{{ route('ra.repair_lifecycle.show',$ticket->id) }}">Lifecycle overview</a><a class="btn light" href="{{ route('ra.repairs.show',\App\Support\RaRepairSlug::key($ticket->id)) }}">Ticket details</a></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if(!$ready)
<div class="card"><h2>Database migration pending</h2><p>W82 code installed, but required MySQL tables are not present. This page is read-only. Do not submit QC or handover until migration and role testing are approved.</p></div>
@else
<div class="card"><h2>Current audit status</h2><p><b>Latest QC:</b> {{ $checks->first()->result ?? 'Not recorded' }}</p><p><b>QC approval:</b> {{ $approval ? 'Approved (record #'.$approval->id.')' : 'Not approved' }}</p><p><b>Customer handover:</b> {{ $handover ? 'Recorded (record #'.$handover->id.')' : 'Not recorded' }}</p><p class="tiny">Historical completed status alone does not mean QC was approved or device collected. QC and handover do not alter repair status or inventory.</p></div>
@if(!$approval && !$handover && in_array(auth()->user()->ra_role,['owner','manager','technician'],true) && !in_array($ticket->status,['cancelled','collected'],true))
<div class="card"><h2>1 · Record QC test</h2><form method="post" action="{{ route('ra.w82.qc.record',$ticket->id) }}">@csrf
<div class="grid two"><div><label>Overall result</label><select name="result" required><option value="pass">Pass</option><option value="fail">Fail / rework needed</option></select></div>
@foreach(['power'=>'Power / boot','display'=>'Display','charging'=>'Charging','fault_retest'=>'Original fault retest'] as $field=>$text)
<div><label>{{ $text }}</label><select name="{{ $field }}" required><option value="pass">Pass</option><option value="fail">Fail</option><option value="na">Not applicable</option></select></div>
@endforeach</div><label>Tester notes (required)</label><textarea name="notes" required minlength="5" maxlength="2000" rows="3" style="width:100%"></textarea><button class="btn" type="submit">Record QC test</button></form></div>
@endif
@if(!$approval && $checks->isNotEmpty() && $checks->first()->result==='pass' && in_array(auth()->user()->ra_role,['owner','manager'],true) && !in_array($ticket->status,['cancelled','collected'],true))
<div class="card"><h2>2 · Approve latest passed QC</h2><p class="sub">A different staff member must approve the latest passed QC. An approval is immutable and can only be recorded once.</p><form method="post" action="{{ route('ra.w82.qc.approve',$ticket->id) }}">@csrf<label>Approval note</label><textarea name="notes" maxlength="1000" rows="2" style="width:100%"></textarea><button class="btn" type="submit">Approve latest QC</button></form></div>
@endif
@if(!$handover && in_array(auth()->user()->ra_role,['owner','manager','cashier'],true) && $ticket->status==='completed')
<div class="card"><h2>3 · Hand over to customer</h2>
<p><b>Repair price:</b> £{{ number_format($due/100,2) }} · <b>Still to pay:</b> £{{ number_format($outstanding/100,2) }}
@if(!$approval) · <span class="badge">Quality check not approved (optional)</span>@endif</p>
<form method="post" action="{{ route('ra.w82.handover',$ticket->id) }}" class="form-grid">@csrf
<label>Recipient name<input name="receiver_name" required minlength="2" maxlength="160" value="{{ old('receiver_name') }}"></label>
<label>Handover method<select name="method" required><option value="customer_collection">Customer collected in store</option><option value="authorized_representative">Authorised representative</option><option value="courier">Courier / delivery</option></select></label>
<label>Payment<select name="payment_basis" required>
@if($outstanding>0)<option value="pay_now" @selected(old('payment_basis','pay_now')==='pay_now')>Take £{{ number_format($outstanding/100,2) }} now</option>@endif
<option value="paid_sale" @selected(old('payment_basis',$outstanding>0?'pay_now':'paid_sale')==='paid_sale')>Already paid (linked POS sale)</option>
@if($canRelease)<option value="no_charge" @selected(old('payment_basis')==='no_charge')>No charge (warranty / goodwill) — reason required</option>@endif
</select></label>
<label>Paid by (when taking payment now)<select name="payment_method"><option value="">—</option><option value="cash" @selected(old('payment_method')==='cash')>Cash</option><option value="card_recorded" @selected(old('payment_method')==='card_recorded')>Card (card machine)</option><option value="bank_transfer_recorded" @selected(old('payment_method')==='bank_transfer_recorded')>Bank transfer</option></select></label>
<label>Notes / no-charge reason<textarea name="notes" maxlength="1000">{{ old('notes') }}</textarea></label>
<label class="ra-check"><input type="checkbox" name="identity_checked" value="1" required> I checked the recipient is the customer or their authorised representative</label>
<label class="ra-check"><input type="checkbox" name="confirmed" value="1" required> The device has been physically handed over</label>
<button class="btn primary" type="submit">Record handover &amp; mark Collected</button>
</form></div>
@endif
<div class="card"><h2>QC audit trail</h2><div class="table-wrap"><table><thead><tr><th>Record</th><th>Result</th><th>Staff ID</th><th>Time</th></tr></thead><tbody>@forelse($checks as $check)<tr><td>#{{ $check->id }}</td><td>{{ $check->result }}</td><td>#{{ $check->recorded_by }}</td><td>{{ $check->created_at }}</td></tr>@empty<tr><td colspan="4">No QC tests recorded</td></tr>@endforelse</tbody></table></div></div>
@endif
@endsection
