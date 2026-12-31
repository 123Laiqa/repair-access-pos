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
<div class="card"><h2>Current audit status</h2><p><b>Latest QC:</b> {{ $checks->first()->result ?? 'Not recorded' }}</p><p><b>QC approval:</b> {{ $approval ? 'Approved (record #'.$approval->id.')' : 'Not approved' }}</p><p><b>Customer handover:</b> {{ $handover ? 'Recorded (record #'.$handover->id.')' : 'Not recorded' }}</p><p class="tiny">Completing a repair and recording collection are separate steps. Recording handover marks the ticket Collected.</p></div>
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
<p><b>Agreed repair total:</b> £{{ number_format($due/100,2) }}
@if(!$approval) · <span class="badge">QC and independent identity/receipt evidence required</span>@endif</p>
@php $paidTill = \App\Services\Till\RaTillExtras::paidAtTill($ticket); @endphp
@if($paidTill)<p>Paid in full at the till. <a href="{{ route('ra.sales.show', $paidTill) }}">Receipt #RA-{{ str_pad($paidTill, 6, '0', STR_PAD_LEFT) }}</a></p>@else<p>Collection requires an issued invoice and owner-reviewed payment evidence covering the agreed total.</p>@endif
@php
  $pickupCodes = app(\App\Services\RaRepairPickupCodes::class);
  $pickupOn = $pickupCodes->enabled((int) $ticket->ra_shop_id);
  $pickup = $pickupOn ? $pickupCodes->status($ticket) : null;
  $pickupLabels = ['active' => 'Active', 'expired' => 'Expired', 'used' => 'Used', 'replaced' => 'Replaced', 'locked' => 'Locked after too many wrong tries'];
@endphp
@if($pickupOn)
<div class="panel" id="pc-panel" style="padding:16px;margin:12px 0"><h3>Pickup code</h3>
<p class="tiny" id="pc-state">@if($pickup)Current code: {{ $pickupLabels[$pickup['status']] ?? $pickup['status'] }} · for {{ $pickup['collector_name'] }} · expires {{ \Carbon\Carbon::parse($pickup['expires_at'])->format('j M Y H:i') }}@if($pickup['failed_attempts']) · {{ $pickup['failed_attempts'] }} wrong {{ $pickup['failed_attempts'] === 1 ? 'try' : 'tries' }}@endif @else No pickup code issued yet. Issue one and give it to the customer before they collect. @endif</p>
<form id="pc-issue" method="POST" action="{{ route('ra.pickup-code.issue', $ticket->id) }}" class="form-grid">@csrf
<label>Name of the person collecting<input name="collector_name" maxlength="160" placeholder="Leave blank for the customer on the ticket"></label>
<label>Valid for (hours)<input name="valid_hours" type="number" min="1" max="336" value="{{ \App\Services\RaRepairPickupCodes::DEFAULT_HOURS }}"></label>
<button class="btn soft" type="submit">{{ $pickup ? 'Issue a new code' : 'Issue pickup code' }}</button>
<p class="tiny" data-status role="status" aria-live="polite"></p>
</form>
<div id="pc-new" data-ra-sensitive class="retail-next-step" hidden><p>Pickup code: <strong id="pc-new-code" style="font-family:monospace;font-size:20px;letter-spacing:2px"></strong></p><p class="tiny" id="pc-new-detail"></p><p class="tiny">Give this code to the collector now. It is not shown again. Issuing a new code cancels the old one.</p></div>
</div>
@include('ra.partials.json_form')
<script>raJsonForm(document.getElementById('pc-issue'), j => { document.getElementById('pc-new').hidden = false; document.getElementById('pc-new-code').textContent = j.code; document.getElementById('pc-new-detail').textContent = 'For ' + j.collector_name + ', expires ' + new Date(j.expires_at).toLocaleString('en-GB') + (j.replaced ? '. The previous code no longer works.' : '.'); document.getElementById('pc-state').textContent = 'Current code: Active · for ' + j.collector_name; });</script>
@endif
<form method="post" action="{{ route('ra.w82.handover',$ticket->id) }}" class="form-grid">@csrf
<label>Recipient name<input name="receiver_name" required minlength="2" maxlength="160" value="{{ old('receiver_name') }}"></label>
<label>Handover method<select name="method" required><option value="customer_collection">Customer collected in store</option><option value="authorized_representative">Authorised representative</option><option value="courier">Courier / delivery</option></select></label>
<label>Payment evidence<select name="payment_basis" required><option value="verified_invoice">{{ $paidTill ? 'Paid at the till' : 'Issued invoice / independently reviewed full payment allocation' }}</option></select></label>

@if($pickupOn)<label>Customer's pickup code<input name="pickup_code" required maxlength="12" inputmode="numeric" autocomplete="off" value=""><small class="field-help">The recipient name must match the name the code was issued for. After 5 wrong tries the code locks and a new one is needed.</small></label>@endif
<label>Handover notes (optional)<textarea name="notes" maxlength="1000">{{ old('notes') }}</textarea></label>
<label class="ra-check"><input type="checkbox" name="identity_checked" value="1" required> I checked the recipient is the customer or their authorised representative</label>
<label class="ra-check"><input type="checkbox" name="confirmed" value="1" required> The device has been physically handed over</label>
<button class="btn primary" type="submit">Record handover &amp; mark Collected</button>
</form></div>
@endif
<div class="card"><h2>QC audit trail</h2><div class="table-wrap"><table><thead><tr><th>Record</th><th>Result</th><th>Staff ID</th><th>Time</th></tr></thead><tbody>@forelse($checks as $check)<tr><td>#{{ $check->id }}</td><td>{{ $check->result }}</td><td>#{{ $check->recorded_by }}</td><td>{{ $check->created_at }}</td></tr>@empty<tr><td colspan="4">No QC tests recorded</td></tr>@endforelse</tbody></table></div></div>
@endif
@endsection
