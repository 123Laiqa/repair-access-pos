@extends('ra.layout')
@section('title','Customer displays')
@section('topbar','Customer displays')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Shop counter</div><h1>Customer displays</h1><p class="sub">Pair a tablet or second screen at the counter so customers can read and sign a repair quote on it.</p></div></div>
<div class="retail-checkout-grid">
<div class="card">
<h2>Paired displays</h2>
<div class="table-wrap"><table><thead><tr><th>Name</th><th>Branch</th><th>Status</th><th></th></tr></thead><tbody>
@php $branchNames = $branches->pluck('name', 'id'); @endphp
@forelse($displays as $d)<tr><td>{{ $d->name }}</td><td>{{ $branchNames[$d->ra_branch_id] ?? '' }}</td>
<td>{{ $d->paired_at ? ('Paired'.($d->last_seen_at ? ', last seen '.\Carbon\Carbon::parse($d->last_seen_at)->diffForHumans() : '')) : 'Waiting for pairing' }}</td>
<td><form class="ds-revoke" method="POST" action="{{ route('ra.displays.revoke', $d->id) }}">@csrf<button class="btn light small" type="submit">Unpair</button><span class="tiny" data-status></span></form></td></tr>
@empty<tr><td colspan="4" class="empty">No displays paired yet.</td></tr>@endforelse
</tbody></table></div>
</div>
<div class="card">
<h2>Pair a new display</h2>
<form id="ds-pair" method="POST" action="{{ route('ra.displays.pair') }}">@csrf
<div class="field"><label for="ds-branch">Branch *</label><select id="ds-branch" name="branch_id" required>@if($branches->count() !== 1)<option value="">Select branch</option>@endif @foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
<div class="field"><label for="ds-name">Display name *</label><input id="ds-name" name="name" maxlength="80" required placeholder="E.g. Front counter tablet"></div>
<button class="btn" type="submit">Get pairing code</button> <span class="tiny" data-status role="status" aria-live="polite"></span>
</form>
<div id="ds-code" class="retail-next-step" hidden><p>Pairing code: <strong id="ds-code-value" style="font-family:monospace;font-size:22px;letter-spacing:3px"></strong></p><p class="tiny" id="ds-code-expiry"></p><p class="tiny">Enter this code on the display. It works once.</p></div>
</div>
</div>
@include('ra.partials.json_form')
<script>
raJsonForm(document.getElementById('ds-pair'), j => { document.getElementById('ds-code').hidden = false; document.getElementById('ds-code-value').textContent = j.pairing_code; document.getElementById('ds-code-expiry').textContent = 'Expires at ' + new Date(j.expires_at).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }) + '.'; });
document.querySelectorAll('.ds-revoke').forEach(f => raJsonForm(f, () => location.reload()));
</script>
@endsection
