@extends('ra.layout')
@section('title','Staff commissions')
@section('topbar','Staff commissions')
@section('content')
@include('ra.operations.partials.retail_nav', ['active' => 'reports'])
@php $m = fn ($p) => ($p < 0 ? '−£' : '£') . number_format(abs($p) / 100, 2); @endphp
<div class="pagehead"><div><div class="eyebrow">Reports</div><h1>Staff commissions</h1><p class="sub">Commission is worked out on each sale line before VAT, at the rate in force on the day of the sale. Returns take it back at that same rate.</p></div></div>
<div class="card">
<form method="GET" action="{{ route('ra.staff-commissions.report') }}" class="form-grid" aria-label="Pay period">
<div class="field"><label for="cm-period">Month</label><input id="cm-period" type="month" name="period" value="{{ $period ?? substr($report['from'], 0, 7) }}"></div>
<div class="field"><label for="cm-from">Or from</label><input id="cm-from" type="date" name="from" value="{{ request('from') }}"></div>
<div class="field"><label for="cm-to">to</label><input id="cm-to" type="date" name="to" value="{{ request('to') }}"></div>
<div class="field"><label>&nbsp;</label><button class="btn soft" type="submit">Show</button></div>
</form>
<p class="tiny">Showing {{ \Carbon\Carbon::parse($report['from'])->format('j M Y') }} to {{ \Carbon\Carbon::parse($report['to'])->format('j M Y') }}@unless($owner), for your branches @endunless.</p>
<div class="retail-stats"><div class="retail-stat"><span>Total commission to pay</span><strong>{{ $m($report['total_net_pence']) }}</strong></div><div class="retail-stat"><span>Employees</span><strong>{{ count($report['employees']) }}</strong></div><div class="retail-stat"><span>Sales counted (before VAT)</span><strong>{{ $m(array_sum(array_column($report['employees'], 'sales_basis_pence'))) }}</strong></div></div>
<div class="table-wrap"><table><thead><tr><th>Employee</th><th>Sales (before VAT)</th><th>Earned</th><th>Returns</th><th>To pay</th></tr></thead><tbody>
@forelse($report['employees'] as $e)<tr><td>{{ $e['employee'] ?? 'Former employee' }}</td><td>{{ $m($e['sales_basis_pence']) }}</td><td>{{ $m($e['earned_pence']) }}</td><td>{{ $m($e['returns_pence']) }}</td><td><strong>{{ $m($e['net_pence']) }}</strong></td></tr>
@empty<tr><td colspan="5" class="empty">No commission in this period.</td></tr>@endforelse
</tbody></table></div>
</div>
@if($owner)
<div class="card">
<h2>Commission rates</h2>
<p class="tiny">Set a rate for everyone, then a different rate for any employee who should earn more or less. A new rate applies to sales from now on; past sales keep the rate they were made at.</p>
<div class="table-wrap"><table><thead><tr><th>Applies to</th><th>Sales of</th><th>Rate</th><th>Since</th><th></th></tr></thead><tbody>
@forelse($rules as $r)<tr><td>{{ $r['user_id'] ? ($r['employee'] ?? 'Former employee') : 'Everyone (default)' }}</td><td>{{ \App\Services\RaStaffCommissions::TYPES[$r['sale_type']] ?? 'Everything' }}</td><td>{{ rtrim(rtrim(number_format($r['rate_bps'] / 100, 2), '0'), '.') }}%</td><td>{{ \Carbon\Carbon::parse($r['starts_at'])->format('j M Y H:i') }}</td><td>@if($byType)<form method="POST" action="{{ route('ra.staff-commissions.rules.end', $r['id']) }}">@csrf<button class="btn light small">Remove</button></form>@endif</td></tr>
@empty<tr><td colspan="5" class="empty">No rates yet. Until you set one, no commission is recorded.</td></tr>@endforelse
</tbody></table></div>
<form id="cm-rule" method="POST" action="{{ route('ra.staff-commissions.rules.save') }}" class="form-grid">@csrf
<div class="field"><label for="cm-user">Applies to</label><select id="cm-user" name="user_id"><option value="">Everyone (default)</option>@foreach($staff as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach</select></div>
@if($byType)
<div class="field"><label for="cm-type">Sales of</label><select id="cm-type" name="sale_type"><option value="">Everything</option>@foreach(\App\Services\RaStaffCommissions::TYPES as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select><small class="field-help">An employee's own rate always comes before a rate for everyone.</small></div>
@endif
<div class="field"><label for="cm-rate">Rate (%) *</label><input id="cm-rate" name="rate_percent" inputmode="decimal" pattern="\d{1,2}(\.\d{1,2})?" required placeholder="E.g. 5 or 2.5"><small class="field-help">Up to 50%. Use 0 to stop commission.</small></div>
<div class="field"><label>&nbsp;</label><button class="btn" type="submit">Save rate</button></div>
<p class="tiny" data-status role="status" aria-live="polite"></p>
</form>
</div>
@include('ra.partials.json_form')
<script>raJsonForm(document.getElementById('cm-rule'), () => location.reload());</script>
@endif
@endsection
