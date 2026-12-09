@extends('ra.layout')
@section('title', 'Website renewals')
@section('topbar', 'Website renewals')
@section('content')
@php($labels = ['none' => 'No website subscription', 'active' => 'Active', 'past_due' => 'Payment failed · grace', 'suspended' => 'Website unavailable', 'cancelled' => 'Cancelled'])
<div class="pagehead"><div><div class="eyebrow">Super Admin · Websites</div><h1>Website renewals</h1>
<p class="sub">After a failed renewal the shop has {{ $grace }} days to fix payment. Then their public website shows a neutral "Temporarily unavailable" page. Their POS always keeps working.</p></div></div>
@unless($enforce)<div class="notice" role="status"><b>Enforcement is off on this server.</b> States are recorded and shown to shops, but no website is taken offline.</div>@endunless
<div class="card" style="margin-bottom:18px"><h2>Shops</h2><div class="table-wrap"><table class="rn-table"><thead><tr><th>Shop</th><th>State</th><th>Paid until</th><th>Grace ends</th><th>Record an outcome</th></tr></thead><tbody>
@foreach($shops as $s)@php($st = $s->sub->status ?? 'none')
<tr><td>{{ $s->name }}<div class="table-sub">ID {{ $s->id }}</div></td>
<td><span class="pill {{ $st === 'active' ? 'ok' : (in_array($st, ['past_due', 'suspended'], true) ? 'warn' : '') }}">{{ $labels[$st] ?? $st }}</span></td>
<td>{{ $s->sub?->paid_until ? \Illuminate\Support\Carbon::parse($s->sub->paid_until)->format('j M Y') : '—' }}</td>
<td>{{ $s->sub?->grace_ends_at ? \Illuminate\Support\Carbon::parse($s->sub->grace_ends_at)->format('j M Y H:i') : '—' }}</td>
<td><form method="POST" action="{{ route('ra.admin.website_renewals.record', $s->id) }}" class="rn-form">@csrf
<select name="outcome" aria-label="Outcome for {{ $s->name }}"><option value="paid">Payment received</option><option value="failed">Renewal failed</option></select>
<input type="date" name="paid_until" aria-label="Paid until" min="{{ now()->toDateString() }}">
<input name="note" placeholder="Reference or reason" aria-label="Note" minlength="5" maxlength="500" required>
<button class="btn small">Record</button></form></td></tr>
@endforeach
</tbody></table></div></div>
<div class="card"><h2>History</h2><div class="table-wrap"><table><thead><tr><th>When</th><th>Shop</th><th>Change</th><th>By</th><th>Note</th></tr></thead><tbody>
@forelse($events as $e)<tr><td>{{ \Illuminate\Support\Carbon::parse($e->created_at)->format('j M Y H:i') }}</td><td>{{ $e->shop_name }}</td>
<td>{{ $labels[$e->from_status ?? 'none'] ?? $e->from_status }} → {{ $labels[$e->to_status] ?? $e->to_status }}</td>
<td>{{ $e->source === 'system' ? 'Automatic' : ($e->actor_name ?? ucfirst($e->source)) }}</td><td>{{ $e->note }}</td></tr>
@empty<tr><td colspan="5" class="empty">No changes yet.</td></tr>@endforelse
</tbody></table></div></div>
<style>.rn-form{display:flex;flex-wrap:wrap;gap:6px;margin:0}.rn-form select,.rn-form input[type=date]{width:auto}.rn-form input[name=note]{width:180px}@media (max-width:760px){table.rn-table{min-width:0}table.rn-table thead{display:none}table.rn-table tr{display:block;border-bottom:1px solid #e5e7eb;padding:8px 0}table.rn-table td{display:block;border:0;padding:4px 0}}</style>
@endsection
