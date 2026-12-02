@extends('ra.layout')
@section('title','Margin posting preflight')
@section('topbar','VAT controls — read only')
@section('content')
<style>
.margin-checks .mobile-label{display:none}
@media (max-width:800px){
  .margin-checks{display:block;width:100%;min-width:0;table-layout:auto}
  .margin-checks thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
  .margin-checks tbody{display:block;width:100%;min-width:0}
  .margin-checks tbody tr{display:block;width:100%;min-width:0;padding:9px 0;border-top:1px solid var(--stroke)}
  .margin-checks td,.margin-checks .preview-value{display:block;width:100%;box-sizing:border-box;padding:5px 0;border:0;line-height:1.35;overflow-wrap:anywhere}
  .margin-checks .mobile-label{display:block;font-weight:700;margin:0 0 2px}
  .margin-checks td ul{margin:0;padding-inline-start:18px}
}
</style>
<div class="pagehead"><div><div class="eyebrow">VAT controls</div><h1>Margin posting preflight</h1><p class="sub">Review saved approvals and current checkout prerequisites for margin items.</p></div><a class="btn soft" href="{{ route('ra.tax.margin.index') }}">Review margin evidence</a></div>
<div class="card">
  <h2><label for="preflight-branch">Branch</label></h2>
  <form method="GET" action="{{ route('ra.tax.preflight') }}">
    <div class="field"><select id="preflight-branch" name="branch" required>@foreach($branches as $b)<option value="{{ $b->id }}" @selected($branchId==(int)$b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <button class="btn">Review branch</button>
  </form>
  <p class="sub">Shop VAT status: <b>{{ $shopTax->vat_registration_status ?? 'Not recorded' }}</b> · Margin setting: <b>{{ !empty($shopTax->margin_scheme_enabled) ? 'On' : 'Off' }}</b></p>
  @if($config)<p class="sub">Branch VAT status: <b>{{ $config->vat_registration_status }}</b> · Tax treatment: <b>{{ $config->tax_treatment }}</b></p>@else<p class="sub">No branch tax preferences saved.</p>@endif
  @if(count($configurationIssues))<div class="retail-warning"><strong>Configuration needs review</strong><ul>@foreach($configurationIssues as $issue)<li>{{ $issue }}</li>@endforeach</ul></div>@endif
  <div class="notice">Checkout already supports margin VAT for an eligible, individually tax-approved serialized item. This page is read only: it does not approve evidence, alter a sale or certify tax eligibility. Checkout rechecks the current evidence, stock and price when a sale is recorded.</div>
</div>
<div class="card"><h2>Evidence readiness checks</h2><p class="sub">Showing the latest {{ $rows->count() }} records, up to 100 for this branch. Evidence review and owner tax approval are separate steps. Used evidence stays with its original sale; returned margin devices need a reviewed resale version.</p><div class="table-wrap"><table class="margin-checks" aria-label="Evidence readiness checks"><thead><tr><th scope="col">Evidence</th><th scope="col">Product</th><th scope="col">Saved review stage</th><th scope="col">Price used for preview</th><th scope="col">Margin / internal VAT preview</th><th scope="col">Local checks</th></tr></thead><tbody>
@forelse($rows as $row)
<tr><td><span class="mobile-label" aria-hidden="true">Evidence</span>#{{ $row['e']->id }}<div class="tiny">{{ $row['e']->purchase_reference }}</div></td><td><span class="mobile-label" aria-hidden="true">Product</span>{{ $row['e']->product_name }}<div class="tiny">{{ $row['e']->serial ?: 'No IMEI/serial recorded' }}</div></td><td><span class="mobile-label" aria-hidden="true">Saved review stage</span>{{ $row['review_label'] }}</td><td class="preview-value"><span class="mobile-label" aria-hidden="true">Price used for preview</span>£{{ number_format($row['preview_price']/100,2) }}<div class="tiny">{{ $row['preview_source'] }}</div></td><td class="preview-value"><span class="mobile-label" aria-hidden="true">Margin / internal VAT preview</span>Margin £{{ number_format($row['margin']/100,2) }}<br>Internal VAT £{{ number_format($row['vat']/100,2) }}</td><td><span class="mobile-label" aria-hidden="true">Local checks</span>@if(count($row['reasons']))<ul>@foreach($row['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul>@else<b>No issue found by these local checks.</b><div class="tiny">The saved owner approval remains subject to checkout checks and the underlying acquisition evidence.</div>@endif</td></tr>
@empty<tr><td colspan="6">No evidence records for this branch.</td></tr>@endforelse
</tbody></table></div>
<p class="tiny">This preview uses the existing checkout calculation: positive margin × 1/6, rounded to the nearest penny. When no evidence sale price is saved, it uses the current product price. It is not a historical tax record or a customer invoice. Customer documents do not show VAT separately on margin-scheme goods. Other schemes, pooled treatments and the underlying acquisition eligibility are not decided by this page.</p>
</div>
@endsection
