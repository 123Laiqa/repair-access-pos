@extends('ra.layout')
@section('title','Wholesale Fee Estimates')
@section('content')
<div style="max-width:1100px;margin:auto"><div class="eyebrow">W46 / SUPPLIER</div><h1>Wholesale Fee Estimate Visibility</h1><p style="color:#64748b">Read-only indicative estimates from nonbinding enquiries. No actual fee charge, VAT invoice, payout, or financial ledger posting.</p>
@forelse($orders as $o)<section class="card" style="margin:14px 0"><h2>#{{ $o->id }} · {{ $o->product_name }}</h2><p>Buyer {{ $o->buyer_name }} · Supplier {{ $o->supplier_name }}</p><p>Status: <b>{{ $o->fee_status }}</b> · Indicative base £{{ $o->indicative_base }} · Estimate £{{ $o->indicative_fee }} ({{ number_format($o->rate_basis_points/100,2) }}%)</p><p>Informational estimate only, not a debt or commission payable.</p></section>@empty<section class="card">No fee estimate visible for your shop.</section>@endforelse {{ $orders->links() }}</div>
@endsection
