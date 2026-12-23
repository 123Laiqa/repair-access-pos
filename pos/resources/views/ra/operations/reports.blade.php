@extends('ra.layout')
@section('title','Reports')
@section('topbar','Reports')
@section('content')
@include('ra.operations.partials.retail_nav', ['active'=>'reports'])
@php
    $periodFrom = \Illuminate\Support\Carbon::parse($from)->format('d M Y');
    $periodTo = \Illuminate\Support\Carbon::parse($to)->format('d M Y');
@endphp
<div class="pagehead"><div><div class="eyebrow">Shop activity</div><h1>Reports</h1><p class="retail-intro">View sales and issued credits for the dates and branches you choose.</p></div></div>
<div class="card"><h2>Choose dates and branch</h2><form method="GET" action="{{ route('ra.reports') }}"><div class="form-grid"><div class="field"><label for="ra-report-from">From</label><input type="date" id="ra-report-from" name="from" value="{{ $from }}" required></div><div class="field"><label for="ra-report-to">To</label><input type="date" id="ra-report-to" name="to" value="{{ $to }}" required></div><div class="field"><label for="ra-report-branch">Branch</label><select id="ra-report-branch" name="branch"><option value="">All accessible branches</option>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($selected===$b->id)>{{ $b->name }}</option>@endforeach</select></div></div><button class="btn">View reports</button></form></div>
@if(\App\Services\Reports\RaShopReports::enabled((int) auth()->user()->ra_shop_id))<p><a class="btn soft" href="{{ route('ra.reports.all') }}">See all reports</a></p>@endif
@if($empty)<div class="card"><p>No accessible active branches.</p></div>@else
<div class="card"><h2>{{ $periodFrom }}{{ $from === $to ? '' : ' to '.$periodTo }}</h2><p class="retail-muted">{{ $selected ? (optional($branches->firstWhere('id',$selected))->name ?? 'Branch '.$selected) : 'All accessible branches' }} · {{ $totals['count'] }} completed {{ $totals['count'] === 1 ? 'sale' : 'sales' }}</p>
<div class="retail-stats">
<div class="retail-stat"><span>Sales before credits</span><strong>£{{ number_format($totals['gross']/100,2) }}</strong><span>Recorded VAT £{{ number_format($totals['vat']/100,2) }}</span></div>
<div class="retail-stat"><span>Credits issued</span><strong>£{{ number_format($net['credit_gross']/100,2) }}</strong><span>Credit VAT £{{ number_format($net['credit_vat']/100,2) }}</span></div>
<div class="retail-stat"><span>Sales after credits</span><strong>£{{ number_format($net['gross']/100,2) }}</strong><span>Net recorded VAT £{{ number_format($net['vat']/100,2) }}</span></div>
</div>
@if($totals['count'] === 0)<p class="retail-empty">No completed sales from {{ $periodFrom }} to {{ $periodTo }}. Change the dates above to look for earlier sales.</p>@endif
<p class="retail-muted">Sales use the sale date; credits use their issue date. This is a management report, not a VAT filing or a bank reconciliation.</p>
</div>
<details class="retail-details"><summary>Sales and credits by branch</summary>
<h2>Sales summary</h2><div class="table-wrap"><table><thead><tr><th>Branch</th><th>Sales</th><th>Gross</th><th>VAT</th></tr></thead><tbody>@forelse($sales as $s)<tr><td>{{ optional($branches->firstWhere('id',$s->ra_branch_id))->name ?? 'Branch '.$s->ra_branch_id }}</td><td>{{ $s->sale_count }}</td><td>£{{ number_format($s->gross/100,2) }}</td><td>£{{ number_format($s->vat/100,2) }}</td></tr>@empty<tr><td colspan="4">No completed sales.</td></tr>@endforelse</tbody></table></div>
<h2>Issued credit notes</h2><div class="table-wrap"><table><thead><tr><th>Branch</th><th>Notes</th><th>Credit gross</th><th>Credit VAT</th></tr></thead><tbody>@forelse($credits as $c)<tr><td>{{ optional($branches->firstWhere('id',$c->ra_branch_id))->name ?? 'Branch '.$c->ra_branch_id }}</td><td>{{ $c->credit_count }}</td><td>£{{ number_format($c->credit_gross/100,2) }}</td><td>£{{ number_format($c->credit_vat/100,2) }}</td></tr>@empty<tr><td colspan="4">No issued credit notes in this date range.</td></tr>@endforelse</tbody></table></div></details>
<details class="retail-details"><summary>How these figures are counted</summary>
<p>Credit notes are counted by <strong>issue date</strong> in the chosen period, even if their original sales were on different dates. Gross sales are based on <strong>sale creation date</strong>. Net totals are a management view, not a tax return or payment reconciliation.</p>
<p>Completed sales include any balance still owed by the customer. Later payments do not create another sale. Account goods credits reduce sales value when issued; their money refunds are not deducted a second time.</p>
</details>
<details class="retail-details"><summary>Download CSV files</summary><p>Exports respect the same date and branch filters; inventory is a current snapshot.</p><div class="retail-actions">
<a class="btn soft" href="{{ route('ra.reports', array_merge(request()->only('from','to','branch'), ['export'=>'sales'])) }}">Sales CSV</a>
<a class="btn soft" href="{{ route('ra.reports', array_merge(request()->only('from','to','branch'), ['export'=>'customers'])) }}">Customers CSV</a>
<a class="btn soft" href="{{ route('ra.reports', array_merge(request()->only('from','to','branch'), ['export'=>'inventory'])) }}">Full inventory CSV</a></div></details>
<details class="retail-details"><summary>Customers (top 30 by completed sales value)</summary><p>Walk-in sales without a customer are excluded from this section, not from sales totals.</p><div class="table-wrap"><table><thead><tr><th>Customer</th><th>Sales</th><th>Gross</th></tr></thead><tbody>@forelse($customers as $c)<tr><td>{{ $c->name }}</td><td>{{ $c->orders }}</td><td>£{{ number_format($c->gross/100,2) }}</td></tr>@empty<tr><td colspan="3">No linked customer sales.</td></tr>@endforelse</tbody></table></div></details>
<details class="retail-details" id="retail-report-stock" @if($stocks->currentPage()>1) open @endif><summary>Current inventory ({{ $stocks->total() }} rows)</summary><p>50 rows per page. Use the Full inventory CSV to export all accessible stock rows. Current quantities are a present-time snapshot, not historical stock at the selected dates. Valuation uses stored unit cost, not selling price.</p><div class="table-wrap"><table><thead><tr><th>Branch</th><th>Product</th><th>SKU</th><th>Qty</th><th>Cost value</th></tr></thead><tbody>@forelse($stocks as $st)<tr><td>{{ optional($branches->firstWhere('id',$st->ra_branch_id))->name ?? 'Branch '.$st->ra_branch_id }}</td><td>{{ $st->name }}</td><td>{{ $st->sku }}</td><td>{{ $st->quantity }}</td><td>£{{ number_format(($st->quantity*$st->cost_pence)/100,2) }}</td></tr>@empty<tr><td colspan="5">No inventory rows.</td></tr>@endforelse</tbody></table></div><div style="margin-top:14px">{{ $stocks->fragment('retail-report-stock')->links() }}</div></details>
@endif
@endsection
