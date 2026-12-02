@extends('ra.layout')
@section('title','Trade Commission Settings')
@section('topbar','Trade finance settings')
@section('content')
<div class="pagehead"><div><div class="eyebrow">T17 / TRADE FINANCE</div><h1>Commission Settings</h1><p class="sub">Superadmin only. Set percentage of repair charge; delivery is excluded. No invoices or payments are created here.</p></div><a class="btn light" href="{{ route('ra.trade.jobs') }}">Trade jobs</a></div>
@if(session('message'))<div class="notice success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">{{ $errors->first() }}</div>@endif
<div class="card"><h2>Add a commission rate</h2><p class="muted">A provider-specific rate overrides the global rate when a future commission is calculated. No automatic calculation is enabled yet.</p>
<form method="POST" action="{{ route('ra.trade.finance.rates.store') }}">@csrf
<label>Applies to</label><select name="scope" id="t17scope" required><option value="global" {{ old('scope')==='global'?'selected':'' }}>All providers — global default</option><option value="provider" {{ old('scope')==='provider'?'selected':'' }}>One approved provider</option></select>
<div id="t17provider"><label>Approved provider</label><select name="provider_application_id"><option value="">Select a provider</option>@foreach($providers as $p)<option value="{{ $p->id }}" {{ (string)old('provider_application_id')===(string)$p->id?'selected':'' }}>{{ $p->business_name }} (#{{ $p->id }})</option>@endforeach</select></div>
<label>Commission rate (%) — e.g. 8.50</label><input type="number" name="percentage" value="{{ old('percentage') }}" min="0" max="100" step="0.01" required>
<label>Effective from (application local time)</label><input type="datetime-local" name="effective_from" value="{{ old('effective_from',now()->addMinutes(5)->format('Y-m-d\\TH:i')) }}" required>
<label>Reason for rate change</label><textarea name="reason" rows="2" maxlength="500" required>{{ old('reason') }}</textarea>
<p class="muted">Saving a replacement closes the previous open rate at the new effective time. Existing jobs and invoice totals are not recalculated.</p><button class="btn" type="submit">Save rate schedule</button></form></div>
<div class="card"><h2>Rate history</h2><div style="overflow:auto"><table><thead><tr><th>ID</th><th>Scope</th><th>Rate</th><th>Starts</th><th>Ends</th><th>Reason</th></tr></thead><tbody>
@forelse($rules as $rule)<tr><td>#{{ $rule->id }}</td><td>{{ $rule->provider_application_id ? ($rule->business_name ?? 'Provider') . ' (#'.$rule->provider_application_id.')' : 'Global' }}</td><td>{{ number_format($rule->rate_basis_points/100,2) }}%</td><td>{{ $rule->effective_from }}</td><td>{{ $rule->effective_until ?? 'Open-ended' }}</td><td>{{ $rule->reason }}</td></tr>@empty<tr><td colspan="6">No rates configured yet.</td></tr>@endforelse
</tbody></table></div></div>
<script>(function(){var s=document.getElementById('t17scope'),p=document.getElementById('t17provider');function update(){p.style.display=s.value==='provider'?'block':'none';}s.addEventListener('change',update);update();})();</script>
@endsection
