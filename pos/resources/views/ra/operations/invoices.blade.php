@extends('ra.layout')
@section('title','Sales & receipts')
@section('topbar','Sales & receipts')
@section('content')
@include('ra.operations.partials.retail_nav', ['active' => 'sales'])
@php
    $accountMode = ($filters['mode'] ?? 'all') === 'accounts';
    $hasBranchDateFilters = !empty($filters['branch']) || !empty($filters['from']) || !empty($filters['to']);
    $hasFilters = $hasBranchDateFilters || !empty($filters['show']) || !empty($filters['q']) || $accountMode;
    $selectedBranch = $branches->firstWhere('id', (int)($filters['branch'] ?? 0));
@endphp
<div class="pagehead"><div><div class="eyebrow">Retail records</div><h1>Sales &amp; receipts</h1><p class="sub">Find a customer or receipt to view payments, refunds or a balance.</p></div><a class="btn" href="{{ route('ra.checkout') }}">New sale</a></div>
<div class="card">
    <div class="retail-actions" aria-label="Sales view">
        <a class="btn {{ $accountMode ? 'soft' : '' }}" href="{{ route('ra.invoices.index', array_merge($filters, ['mode' => 'all'])) }}" @unless($accountMode) aria-current="page" @endunless>All sales</a>
        <a class="btn {{ $accountMode ? '' : 'soft' }}" href="{{ route('ra.invoices.index', array_merge($filters, ['mode' => 'accounts'])) }}" @if($accountMode) aria-current="page" @endif>Payment accounts</a>
    </div>
    @if($accountMode)
        <p class="retail-intro">Browse payment accounts, including balances due, settled accounts, refunds and records that need review. Check each record's current status before taking or returning money.</p>
    @endif
    <h2>Find a customer or receipt</h2>
    <form method="GET" action="{{ route('ra.invoices.index') }}">
        <input type="hidden" name="mode" value="{{ $accountMode ? 'accounts' : 'all' }}">
        <div class="form-grid">
            <div class="field"><label for="retail-customer-search">Customer name, phone or email</label><input id="retail-customer-search" name="q" maxlength="160" value="{{ $filters['q'] ?? '' }}" placeholder="Enter part of the customer's details"><small class="field-help">Uses current customer details; receipts keep their original details.</small></div>
            <div class="field"><label for="retail-receipt-reference">Receipt number</label><input id="retail-receipt-reference" name="reference" value="{{ $filters['reference'] ?? '' }}" placeholder="For example, RA-000001" inputmode="text"><small class="field-help">Leave blank to browse. Customer, view, branch and date filters also apply to a receipt number.</small></div>
        </div>
        <details class="retail-details" @if($hasBranchDateFilters || $errors->hasAny(['branch', 'from', 'to'])) open @endif>
            <summary>Filter by branch or date @if($hasBranchDateFilters)<span class="pill">Filters applied</span>@endif</summary>
            <div class="field"><label for="retail-receipt-branch">Branch</label><select id="retail-receipt-branch" name="branch"><option value="">All accessible branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int)($filters['branch']??0)===(int)$branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
            <div class="form-grid"><div class="field"><label for="retail-receipt-from">Sale date from</label><input id="retail-receipt-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></div><div class="field"><label for="retail-receipt-to">Sale date to</label><input id="retail-receipt-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></div></div>
        </details>
        <div class="actions"><button class="btn">Find records</button><a class="btn soft" href="{{ route('ra.invoices.index') }}">Clear all filters</a></div>
    </form>
    @if($hasFilters)
        <div class="retail-filter-tags" aria-label="Applied receipt filters">
            @if($accountMode)<span>Payment accounts — all statuses</span>@endif
            @if(!empty($filters['q']))<span>Current customer details: {{ $filters['q'] }}</span>@endif
            @if($selectedBranch)<span>Branch: {{ $selectedBranch->name }}</span>@endif
            @if(!empty($filters['from']))<span>From: {{ \Carbon\Carbon::parse($filters['from'])->format('j M Y') }}</span>@endif
            @if(!empty($filters['to']))<span>To: {{ \Carbon\Carbon::parse($filters['to'])->format('j M Y') }}</span>@endif
        </div>
    @endif
</div>
@if($insights ?? null)@include('ra.customer-tools._insights')@endif
<div class="card">
    <h2>{{ $accountMode ? 'Payment accounts' : (!empty($filters['reference']) || !empty($filters['q']) ? 'Search results' : 'Recent sales') }}</h2>
    <p class="tiny">{{ $invoices->total() }} matching {{ $accountMode ? 'payment accounts' : 'sales' }}. Amounts below belong to each individual record.</p>
    @if($referenceHint ?? null)
        <div class="retail-warning" role="status">
            <strong>This receipt is hidden by the selected filters.</strong>
            <p>
                {{ $referenceHint['reference'] }}
                @if($referenceHint['issued_date'])
                    was recorded on {{ $referenceHint['issued_date'] }}
                @else
                    has no saved sale date
                @endif
                @if($referenceHint['branch_name'])
                    at {{ $referenceHint['branch_name'] }}.
                @endif
            </p>
            @if($referenceHint['different_customer'] ?? false)<p>This receipt does not match the current customer details entered.</p>@endif
            @if($referenceHint['outside_account_mode'] ?? false)<p>This receipt is outside the Payment accounts view. Use All sales to review it.</p>@endif
            <a class="btn soft" href="{{ route('ra.invoices.index', ['reference' => $referenceHint['reference']]) }}">Show this receipt without filters</a>
        </div>
    @endif
    @if($invoices->isEmpty())
        @if($invoices->total() > 0)
            <div class="retail-empty">No receipts on this page. Use the page controls below to return to your results.</div>
        @else
            <div class="retail-empty">No retail documents match these filters in your accessible branches. @if($hasFilters)Try clearing the customer, view, branch or date filters.@else Check the receipt number, or leave it blank to browse sales.@endif</div>
        @endif
    @else
        <div class="table-wrap"><table><thead><tr><th>Receipt</th><th>Original receipt customer / branch</th><th>Sale total</th><th>Refunds recorded</th><th>Status</th><th>Open</th></tr></thead><tbody>
        @foreach($invoices as $invoice)
            <tr><td><a href="{{ route('ra.invoices.show',$invoice['sale_id']) }}">{{ $invoice['reference'] }}</a><div class="tiny">{{ $invoice['document_type'] }} · {{ $invoice['issued_at'] }}</div>@if($invoice['document_source']!=='issued_snapshot')<div class="tiny">{{ $invoice['document_source']==='legacy_no_snapshot' ? 'Historical record — original identity snapshot unavailable' : 'Document integrity review needed' }}</div>@endif</td>
            <td>{{ $invoice['customer'] }}<div class="tiny">{{ $invoice['branch'] }}</div></td><td>£{{ number_format($invoice['gross_pence']/100,2) }}</td><td>{{ $invoice['refunded_pence']===null ? 'Not verified' : '£'.number_format($invoice['refunded_pence']/100,2) }}@if($invoice['pending_refund_pence'])<div class="tiny">£{{ number_format($invoice['pending_refund_pence']/100,2) }} pending</div>@endif</td><td><strong>{{ $invoice['state_label'] }}</strong>@if($invoice['is_account'] && $invoice['can_reconcile'])<div class="tiny">Balance due £{{ number_format($invoice['balance_due_pence']/100,2) }}@if($invoice['refund_due_pence']>0) · Refund due £{{ number_format($invoice['refund_due_pence']/100,2) }}@endif</div>@endif @if($invoice['issues'] || $invoice['document_review'])<div class="tiny">Open the receipt to see what needs review.</div>@endif</td><td><a class="btn soft small" href="{{ route('ra.invoices.show',$invoice['sale_id']) }}">View receipt</a>@if($invoice['is_account'])<div><a href="{{ route('ra.payment-accounts.show',$invoice['sale_id']) }}">Payments &amp; balance</a></div>@endif</td></tr>
        @endforeach
        </tbody></table></div>
    @endif
    <div style="margin-top:14px">{{ $invoices->links() }}</div>
    <details class="retail-details"><summary>How to read these records</summary><p class="tiny">Payments are recorded against their original sale. Card and bank-transfer entries show staff-recorded payment, not a bank or processor settlement confirmation. Pending refunds are shown separately from completed refunds. Original documents keep their issued details.</p></details>
</div>
@endsection
