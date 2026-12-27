@extends('ra.layout')
@section('title','Repair #'.$ticket->id)
@section('topbar','Repair ticket details')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Repair #RA-R{{ $ticket->id }}</div><h1>{{ $ticket->device_brand }} {{ $ticket->device_model }}</h1><p class="sub">{{ $ticket->customer_name }} · {{ $ticket->customer_phone }} · {{ $ticket->branch_name }}</p></div><a href="{{ route('ra.repairs') }}" class="btn soft">All tickets</a> <a href="{{ route('ra.repair_lifecycle.show', $ticket->id) }}" class="btn light">Lifecycle overview</a>@if(\App\Services\Printing\RaPrintAgent::hasAgent((int) auth()->user()->ra_shop_id, (int) $ticket->ra_branch_id)) <form method="POST" action="{{ route('ra.print-agent.repair', $ticket->id) }}" style="display:inline">@csrf<button type="submit" class="btn light">Print ticket</button></form>@endif
@if(auth()->check() && in_array(auth()->user()->ra_role, ['owner', 'manager'], true))
<a href="{{ route('ra.w142.readiness.show', $ticket->id) }}" class="btn light">Readiness Diagnostic</a>
@if(\App\Services\RaCustomerLinks::available() || \App\Services\RaSms::available() || \App\Services\RaRepairPayLinks::available())<a href="{{ route('ra.comms.repair', $ticket->id) }}" class="btn light">Customer links and texts</a>@endif
@endif
@if(\App\Services\RaRepairAftercare::anyOn((int) auth()->user()->ra_shop_id) && in_array(auth()->user()->ra_role, ['owner','manager','cashier','technician'], true))<a href="{{ route('ra.aftercare.repair', $ticket->id) }}" class="btn light">Passcode, forms and review</a>@endif
@php $raShopNow = (int) auth()->user()->ra_shop_id; @endphp
@if(in_array(auth()->user()->ra_role, ['owner','manager','cashier','technician'], true) && \App\Services\RaRepairPhotos::available())<a href="{{ route('ra.photos.repair', $ticket->id) }}" class="btn light">Device photos</a>@endif
@if(in_array(auth()->user()->ra_role, ['owner','manager','technician'], true) && app(\App\Services\RaDiagnosticImports::class)->enabled($raShopNow))
<a href="{{ route('ra.diagnostics.index', ['repair' => $ticket->id]) }}" class="btn light">Diagnostics reports</a>
@endif
@if(in_array(auth()->user()->ra_role, ['owner','manager','cashier'], true) && app(\App\Services\RaDisplaySignatures::class)->enabled($raShopNow))
<a href="{{ route('ra.displays.signatures.send', ['repair' => $ticket->id]) }}" class="btn light">Customer signature</a>
@endif</div>
@if($ticket->fulfilment_mode === 'postal_repair' && in_array(auth()->user()->ra_role, ['owner','manager'], true) && \Illuminate\Support\Facades\Schema::hasTable('ra_repair_packaging') && \App\Support\RaShopFeatures::allows((int)auth()->user()->ra_shop_id, 'repair-packaging'))
    <a class="btn light" href="{{ route('ra.packaging.show', \App\Support\RaRepairSlug::key($ticket->id)) }}">Protective packaging</a>
@endif
@if($sections)
<div id="ts">@endif
<div class="grid two ra-repair-two"><div class="card" id="details"><h2>Ticket details</h2><p><b>Status:</b> @if($tools)@include('ra.tickets._pill', ['statuses' => $ticketStatuses, 'status' => $ticket->status, 'id' => $extra->ra_ticket_status_id ?? null]) @if($extra->rush ?? false)<span class="pill" style="background:#fde2e1;color:#94231f">Rush</span>@endif @else<span class="pill">{{ ucwords(str_replace('_',' ',$ticket->status)) }}</span>@endif</p><p><b>IMEI/serial:</b> {{ $ticket->imei_serial ?: 'Not recorded' }}</p><p><b>Issue:</b> {{ $ticket->fault }}</p><p><b>Quote:</b> £{{ number_format($ticket->quote_pence/100,2) }}</p>
@if($ticket->fulfilment_mode)
<div class="panel" style="margin:14px 0;padding:14px"><h3>Booking summary</h3>
@if(($bookingLines ?? collect())->isNotEmpty())
<div class="table-wrap"><table aria-label="Booked repairs"><thead><tr><th>Booked repair</th><th>Price at booking</th></tr></thead><tbody>
@foreach($bookingLines as $line)<tr><td>{{ $line->repair_name }}</td><td>£{{ number_format($line->price_pence/100,2) }}</td></tr>@endforeach
</tbody></table></div>
@endif
<p><b>Repair price:</b> £{{ number_format(max(0,$ticket->quote_pence-$ticket->fulfilment_charge_pence)/100,2) }}</p>
<p><b>Method:</b> {{ ucwords(str_replace('_',' ',$ticket->fulfilment_mode)) }}</p>
<p><b>Method charge:</b> £{{ number_format($ticket->fulfilment_charge_pence/100,2) }}</p>
<p><b>Total quote:</b> <strong>£{{ number_format($ticket->quote_pence/100,2) }}</strong></p>
<p><b>Technician:</b> {{ $ticket->assigned_to ? ($assignedTechnician ?: 'Staff ID #'.$ticket->assigned_to) : 'Unassigned queue' }}</p>
<p><b>Booking created:</b> {{ $ticket->created_at }}</p>
</div>
@endif<p><b>Due:</b> {{ $ticket->due_date ?: 'Not set' }}{{ $ticket->due_date && ($ticket->due_time ?? null) ? ', '.$ticket->due_time : '' }}</p><p><b>Notes:</b> {{ $ticket->notes ?: 'None' }}</p>@includeWhen(\App\Services\Till\RaTillExtras::enabled((int) $ticket->ra_shop_id), 'ra.till._ticket')</div>
<div class="card" id="status"><h2>Update status</h2><form method="POST" action="{{ route('ra.repairs.status', \App\Support\RaRepairSlug::key($ticket->id)) }}">@csrf @method('PATCH')
<div class="field"><label>Next status</label><select name="status" aria-label="Next status">@if($tools)@include('ra.tickets._options', ['statuses' => $ticketStatuses, 'skip' => ['collected'], 'now' => \App\Services\Tickets\RaTicketTools::show($ticketStatuses, $ticket->status, (int) ($extra->ra_ticket_status_id ?? 0) ?: null)->id])@else @foreach($statuses as $s)<option value="{{ $s }}" @selected($ticket->status===$s)>{{ ucwords(str_replace('_',' ',$s)) }}</option>@endforeach @endif</select></div>
<div class="field"><label>Update note</label><textarea name="note" maxlength="2000"></textarea></div><button class="btn">Save status and history</button></form></div></div>
@includeWhen($sections, 'ra.tickets._sections')
@includeWhen($tools, 'ra.tickets._panel')
@if($canAssignTechnician)
<div class="card" id="technician-assignment">
<h2>Technician assignment</h2>
<p class="tiny">Assign an active technician from this ticket's branch, or return the job to the Unassigned queue.</p>
<p><b>Current technician:</b> {{ $ticket->assigned_to ? ($assignedTechnician ?: 'Staff ID #'.$ticket->assigned_to) : 'Unassigned queue' }}</p>
<form method="POST" action="{{ route('ra.repairs.technician', \App\Support\RaRepairSlug::key($ticket->id)) }}">
@csrf @method('PATCH')
<div class="field"><label for="assigned-technician">Assign technician</label>
<select id="assigned-technician" name="assigned_to">
<option value="" @selected((string)old('assigned_to', (string)($ticket->assigned_to ?? '')) === '')>Unassigned queue</option>
@foreach($technicians as $technician)
<option value="{{ $technician->id }}" @selected((string)old('assigned_to', (string)($ticket->assigned_to ?? '')) === (string)$technician->id)>{{ $technician->name }}</option>
@endforeach
</select>
@error('assigned_to')<p class="tiny" style="color:#b43737">{{ $message }}</p>@enderror
</div>
<div class="field"><label for="assignment-note">Assignment note (optional)</label>
<textarea id="assignment-note" name="note" maxlength="500" placeholder="Reason for assigning or reassigning this job">{{ old('note') }}</textarea>
@error('note')<p class="tiny" style="color:#b43737">{{ $message }}</p>@enderror
</div>
<button type="submit" class="btn">Save technician assignment</button>
</form>
</div>
@endif
<div class="card" id="history"><h2>Activity history</h2><div class="table-wrap"><table><thead><tr><th>Date</th><th>Changed by</th><th>From</th><th>To</th><th>Note</th></tr></thead><tbody>
@foreach($events as $e)<tr><td>{{ $e->created_at }}</td><td>{{ $e->user_name ?: 'System' }}</td><td>{{ $e->old_status ?: '—' }}</td><td>{{ $e->new_status }}</td><td>{{ $e->note }}</td></tr>@endforeach
</tbody></table></div></div>
@if($sections)</div>@include('ra.tickets._sections_script')@endif
@endsection
