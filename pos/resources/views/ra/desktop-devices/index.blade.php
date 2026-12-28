@extends('ra.layout')
@section('title','Desktop tills')
@section('topbar','Desktop tills')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Shop admin</div><h1>Desktop tills</h1><p class="sub">Approve a new till, see when each one last connected, and remove a till you no longer trust.</p></div></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
@includeWhen($windows, 'ra.desktop-devices._windows', ['b' => $windows])
<div class="grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:20px;align-items:start">
<section class="card" aria-labelledby="pair-heading"><h2 id="pair-heading">Approve a new till</h2>
<p>Open the desktop app on the new computer. It shows an 8-character code. Enter it here within 15 minutes.</p>
<form method="post" action="{{ route('ra.devices.approve') }}">@csrf
<div class="field"><label for="pairing-code">Code shown on the till</label><input id="pairing-code" name="pairing_code" maxlength="12" required autocomplete="off" placeholder="ABCD-2345" value="{{ old('pairing_code') }}" style="text-transform:uppercase;letter-spacing:2px"></div>
<div class="field"><label for="pair-branch">Branch this till works at</label><select id="pair-branch" name="branch_id" required>@foreach($branches as $b)<option value="{{ $b->id }}" @selected((int)old('branch_id')===(int)$b->id)>{{ $b->name }}</option>@endforeach</select></div>
<button class="btn" type="submit">Approve till</button></form></section>
<section class="card" aria-labelledby="window-heading"><h2 id="window-heading">Offline window</h2>
<p>A till that loses its connection can keep taking cash sales and repair bookings for this long after it last connected. After that it stops until it reconnects.</p>
<p class="notice" style="background:#fff7e6;border-color:#f5c26b;color:#7a4b00">A till that is already offline only learns about a removal or a Privacy Lock when it reconnects, so a shorter window reaches it sooner. Shops that need an immediate lockout should keep tills online.</p>
@if(auth()->user()->ra_role==='owner')
<form method="post" action="{{ route('ra.devices.settings') }}">@csrf<fieldset style="border:0;padding:0;margin:0"><legend class="tiny">Hours offline</legend>
@foreach([4,12,24] as $h)<label class="check-row" style="margin-right:16px"><input type="radio" name="offline_hours" value="{{ $h }}" @checked($hours===$h)> {{ $h }} hours{{ $h===12 ? ' (default)' : '' }}</label>@endforeach</fieldset>
<button class="btn soft small" type="submit">Save offline window</button></form>
@else<p><strong>{{ $hours }} hours.</strong> Only the shop owner can change this.</p>@endif
<p class="tiny">Offline tills can take cash sales of untracked items and basic repair bookings only: no card payments, refunds or IMEI devices.</p></section>
</div>
<section class="card" aria-labelledby="devices-heading"><h2 id="devices-heading">Tills</h2>
<div class="table-wrap"><table><thead><tr><th>Till</th><th>Branch</th><th>Status</th><th>Last connected</th><th>Offline until</th><th></th></tr></thead><tbody>
@forelse($devices as $d)<tr><td>{{ $d->name }}<div class="table-sub">{{ $d->platform ?: 'Desktop' }} · #{{ $d->id }}</div></td><td>{{ $d->branch_name ?: '—' }}</td>
<td>{{ ['active'=>'Active','revoked'=>'Removed','pending'=>'Waiting','expired'=>'Expired'][$d->status] ?? $d->status }}@if($d->status==='active' && !$d->token_issued)<div class="table-sub">Approved, finishing setup</div>@endif @if($d->status==='revoked' && $d->revoke_reason)<div class="table-sub">{{ $d->revoke_reason }}</div>@endif</td>
<td>{{ $d->last_seen_at ? \Illuminate\Support\Carbon::parse($d->last_seen_at)->format('j M H:i') : 'Not yet' }}</td><td>{{ $d->status==='active' && $d->offline_until ? \Illuminate\Support\Carbon::parse($d->offline_until)->format('j M H:i') : '—' }}</td>
<td>@if($helper && $d->status==='active')<a class="btn soft small" href="{{ route('ra.computer',$d->id) }}" style="margin-bottom:6px">This computer</a> @endif @if($d->status==='active')<form method="post" action="{{ route('ra.devices.revoke',$d->id) }}" onsubmit="return confirm('Remove this till? It stops working the next time it connects.')">@csrf<input name="reason" required minlength="3" maxlength="200" placeholder="Reason" aria-label="Reason for removing {{ $d->name }}" style="max-width:150px"> <button class="btn danger small" type="submit">Remove</button></form>@endif</td></tr>
@empty<tr><td colspan="6" class="empty">No tills yet. Approve one above.</td></tr>@endforelse
</tbody></table></div></section>
<section class="card" aria-labelledby="pins-heading"><h2 id="pins-heading">Offline till PINs</h2>
<p>Staff sign in on an offline till with their own six-digit PIN. Each person sets it under <a href="{{ route('ra.till_pin.edit') }}">Account &rsaquo; Till PIN</a> while online, and a till picks it up the next time it connects. Clear a PIN if it is forgotten or someone leaves.</p>
<div class="table-wrap"><table><thead><tr><th>Staff</th><th>Role</th><th>Till PIN</th><th></th></tr></thead><tbody>
@forelse($pins as $p)<tr><td>{{ $p->name }}</td><td>{{ ucfirst($p->role) }}</td><td>@if($p->pin_set_at)<span class="pill active">Set</span><div class="table-sub">{{ \Illuminate\Support\Carbon::parse($p->pin_set_at)->format('j M Y H:i') }}</div>@else<span class="pill pending">Not set</span>@endif</td>
<td>@if($p->pin_set_at && (auth()->user()->ra_role==='owner' || $p->role!=='owner'))<form method="post" action="{{ route('ra.devices.pin_clear',$p->id) }}" onsubmit="return confirm('Clear this PIN? The person cannot sign in offline until they set a new one.')">@csrf<button class="btn danger small" type="submit">Clear PIN</button></form>@endif</td></tr>
@empty<tr><td colspan="4" class="empty">No staff can use the till yet.</td></tr>@endforelse
</tbody></table></div></section>
<section class="card" aria-labelledby="review-heading"><h2 id="review-heading">Offline work to review ({{ $review->count() }})</h2>
<p>These cash sales were taken offline when the branch did not have enough stock on record, for example the last unit sold at two tills. They are not posted until you choose.</p>
@forelse($review as $o)@php $p=json_decode($o->payload,true); @endphp
<div class="panel" style="padding:14px 16px;margin:10px 0"><strong>{{ $o->device_name }}</strong> · {{ \Illuminate\Support\Carbon::parse($o->created_offline_at)->format('j M H:i') }} · {{ count($p['items'] ?? []) }} {{ count($p['items'] ?? [])===1 ? 'item' : 'items' }} · £{{ number_format(collect($p['items'] ?? [])->sum(fn($i)=>$i['unit_pence']*$i['quantity'])/100,2) }}
<p class="tiny" style="color:#b42318">{{ $o->message }}</p>
<form method="post" action="{{ route('ra.devices.review',$o->id) }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">@csrf<input name="note" required minlength="5" maxlength="500" placeholder="What you checked" aria-label="Review note" style="flex:1;min-width:200px">
<button class="btn small" name="action" value="post" type="submit">Post sale (stock stops at zero)</button><button class="btn light small" name="action" value="resolve" type="submit">Resolve without posting</button></form></div>
@empty<p class="empty">Nothing to review.</p>@endforelse</section>
<section class="card" aria-labelledby="recent-heading"><h2 id="recent-heading">Recent offline work</h2>
<div class="table-wrap"><table><thead><tr><th>Till</th><th>Recorded offline</th><th>Type</th><th>Result</th></tr></thead><tbody>
@forelse($recent as $o)<tr><td>{{ $o->device_name }}</td><td>{{ \Illuminate\Support\Carbon::parse($o->created_offline_at)->format('j M H:i') }}</td><td>{{ $o->kind==='cash_sale' ? 'Cash sale' : ($o->kind==='repair_intake' ? 'Repair booking' : $o->kind) }}</td>
<td>@if($o->ra_sale_id)<a href="{{ route('ra.sales.show',$o->ra_sale_id) }}">Receipt #RA-{{ str_pad($o->ra_sale_id,6,'0',STR_PAD_LEFT) }}</a>@elseif($o->ra_repair_id)Repair #RA-R{{ $o->ra_repair_id }}@else{{ ucfirst(str_replace('_',' ',$o->status)) }}@endif @if($o->message)<div class="table-sub">{{ $o->message }}</div>@endif @if($o->review_note)<div class="table-sub">Review: {{ $o->review_note }}</div>@endif</td></tr>
@empty<tr><td colspan="4" class="empty">No offline work synced yet.</td></tr>@endforelse
</tbody></table></div></section>
@endsection
