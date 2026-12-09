@extends('ra.layout')
@section('title', 'Switch off VAT controls?')
@section('topbar', 'Manage Features')
@section('content')
<h1>Switch off VAT controls?</h1>
<div class="card">
<h2>What changes</h2>
<ul>
<li>VAT review, VAT settings and branch VAT screens leave the menu and can no longer be edited.</li>
<li><strong>Tax on sales does not change.</strong> Your saved settings keep applying: {{ $tax ? ucfirst(str_replace('_', ' ', $tax->vat_registration_status ?? 'not set')) . ($tax->default_vat_rate !== null ? ', default rate ' . rtrim(rtrim(number_format((float) $tax->default_vat_rate, 2), '0'), '.') . '%' : '') . ($tax->margin_scheme_enabled ? ', margin scheme on' : '') : 'no shop VAT settings saved' }}{{ $branchTax ? ' (and ' . $branchTax . ' branch override' . ($branchTax > 1 ? 's' : '') . ')' : '' }}.</li>
<li>Past invoices and receipts keep the tax they were issued with.</li>
<li>Margin-scheme evidence records stay available.</li>
</ul>
<p>To change how much tax you charge, update VAT settings first, then switch the controls off.</p>
<form method="POST" action="{{ route('ra.features.preference', 'retail-vat') }}" style="display:inline">@csrf<input type="hidden" name="enabled" value="0"><input type="hidden" name="confirmed" value="1"><button class="btn">Switch off VAT controls</button></form>
<a class="btn light" href="{{ route('ra.features.shop') }}">Keep them on</a>
</div>
@endsection
