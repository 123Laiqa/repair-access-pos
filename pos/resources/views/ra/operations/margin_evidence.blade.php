@extends('ra.layout')
@section('content')
<div style="max-width:1100px;margin:24px auto;padding:22px;background:#fff;border-radius:14px">
<h1>Second-hand margin evidence</h1>
<p>Keep the purchase evidence for each device and review its eligibility before authorizing a future margin sale. Preparing a record does not authorize checkout or change an existing sale.</p>
@if(session('message'))<p style="color:green">{{ session('message') }}</p>@endif
@if($errors->any())<div style="color:#b00">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
<section id="margin-resale-history" aria-labelledby="margin-resale-heading" style="margin:22px 0;padding:18px;background:#f5f9ff;border:1px solid #dbe8f7;border-radius:12px">
<h2 id="margin-resale-heading">Returned devices for resale</h2>
<p>Complete the required credit or refund, settle any payment account, and inspect and restock the device before preparing a new evidence version. Then approve it for review and explicitly authorize the future margin sale. The original purchase cost and sale history stay attached to the previous record.</p>
<p class="tiny">{{ $resaleCandidates->total() }} returned devices · Page {{ $resaleCandidates->currentPage() }} of {{ $resaleCandidates->lastPage() }} · 25 per page</p>
@forelse($resaleCandidates as $candidate)
<article style="margin:14px 0;padding:14px;background:#fff;border:1px solid #dbe3ed;border-radius:9px">
<h3 style="margin:0 0 8px">{{ $candidate->product_name }} · {{ $candidate->serial }}</h3>
<p>Return #{{ $candidate->return_id }} · Original sale #{{ $candidate->ra_sale_id }} · Purchase cost £{{ number_format($candidate->purchase_pence/100,2) }} · @if(isset($evidenceLinks[$candidate->source_id]))<a href="{{ $evidenceLinks[$candidate->source_id] }}">Original evidence #{{ $candidate->source_id }}</a>@else<span>Original evidence unavailable for this shop.</span>@endif</p>
@if($candidate->existing)
<p>@if(isset($evidenceLinks[$candidate->existing->id]))<a href="{{ $evidenceLinks[$candidate->existing->id] }}">Open resale evidence #{{ $candidate->existing->id }}</a> — {{ str_replace('_',' ',$candidate->existing->eligibility_status) }}.@else<span>Resale evidence needs review; its product is unavailable for this shop.</span>@endif</p>
@elseif($candidate->blocked_reason)
<p role="note" style="color:#92400e">{{ $candidate->blocked_reason }}</p>
@else
<form method="post" action="{{ route('ra.tax.margin.resale.prepare',$candidate->id) }}">@csrf
<label style="display:block;margin:10px 0">Proposed resale price (£, optional)
<input name="proposed_sale_price" inputmode="decimal" pattern="[0-9]{1,7}(\.[0-9]{1,2})?" value="{{ number_format($candidate->price_pence/100,2,'.','') }}" style="display:block;padding:9px;max-width:220px;width:100%"></label>
<p style="font-size:13px;color:#475569">If set, checkout must match this price. Leave it blank to use the price from the normal checkout process.</p>
<label style="display:block;margin:10px 0">Review note
<textarea name="review_note" required minlength="20" maxlength="1000" rows="2" placeholder="Record why the original purchase evidence remains applicable to this returned device." style="display:block;width:100%;padding:9px"></textarea></label>
<label class="check-row" style="display:flex;gap:9px;align-items:flex-start;margin:12px 0"><input type="checkbox" name="confirmed_original_cost" value="1" required>I have checked the original purchase evidence and unchanged acquisition cost.</label>
<button style="background:#1677e8;color:#fff;border:0;border-radius:8px;padding:10px 16px">Prepare resale evidence</button>
</form>
@endif
</article>
@empty<p>{{ $resaleCandidates->total() ? 'No returned devices on this page.' : 'No approved returns from margin sales to review.' }}</p>@endforelse
<nav class="quick" aria-label="Returned device pages">@if($resaleCandidates->currentPage()>1)<a class="btn soft" href="{{ $resaleCandidates->url(1) }}#margin-resale-history">First page</a>@endif @if($resaleCandidates->previousPageUrl())<a class="btn soft" href="{{ $resaleCandidates->previousPageUrl() }}#margin-resale-history">Previous page</a>@endif @if($resaleCandidates->nextPageUrl())<a class="btn soft" href="{{ $resaleCandidates->nextPageUrl() }}#margin-resale-history">Next page</a>@endif</nav>
<p style="font-size:13px;color:#475569">This workflow covers the same shop, product and original branch. Partial refunds, quarantined devices and transferred devices need further review.</p>
</section>
<h2>Add purchase evidence</h2>
<form method="post" action="{{ route('ra.tax.margin.store') }}">@csrf
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px">
<label>Branch<select name="ra_branch_id" required style="display:block;width:100%;padding:9px">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
<label>Product<select name="ra_product_id" required style="display:block;width:100%;padding:9px">@foreach($products as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select></label>
<label>Supplier type<select name="supplier_type" required style="display:block;width:100%;padding:9px"><option value="private_individual">Private individual</option><option value="non_vat_registered_business">Non-VAT-registered business</option><option value="eligible_margin_dealer">Eligible margin dealer — verify invoice</option><option value="other_review">Other — accountant review</option></select></label>
<label>Purchase reference<input name="purchase_reference" required maxlength="120" style="display:block;width:100%;padding:9px" value="{{ old('purchase_reference') }}"></label>
<label>Purchase date<input type="date" name="purchase_date" required max="{{ now()->toDateString() }}" style="display:block;width:100%;padding:9px"></label>
<label>Purchase cost (pence)<input type="number" min="0" name="purchase_pence" required style="display:block;width:100%;padding:9px"></label>
<label>Proposed / recorded sale (pence, optional)<input type="number" min="0" name="proposed_sale_pence" style="display:block;width:100%;padding:9px"></label>
<label>IMEI / serial (optional)<input data-camera-scan name="serial" maxlength="120" style="display:block;width:100%;padding:9px"></label>
<label>Existing Buy From Us intake ID (optional)<input type="number" min="1" name="ra_catalog_buy_intake_id" style="display:block;width:100%;padding:9px"></label>
<label>Existing sale line ID (optional; quantity 1)<input type="number" min="1" name="ra_sale_line_id" style="display:block;width:100%;padding:9px"></label>
</div><p><label>Notes <textarea name="notes" maxlength="1000" rows="2" style="display:block;width:100%"></textarea></label></p>
<button style="background:#1677e8;color:white;border:0;border-radius:8px;padding:11px 18px">Save evidence (no stock/tax changes)</button>
</form>
<h2 id="margin-evidence-history" style="margin-top:28px">Evidence register</h2><p>Approve the evidence for review first. Only the separate owner action to authorize a future margin sale enables its use at checkout. Keep supplier documentation and the required tax review with the record.</p>
<p class="tiny">{{ $records->total() }} evidence records · Page {{ $records->currentPage() }} of {{ $records->lastPage() }} · 100 per page</p>
<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse"><thead><tr><th>ID</th><th>Product</th><th>Reference</th><th>Cost</th><th>Sale</th><th>Illustrative margin</th><th>Illustrative VAT at 20%</th><th>Status</th><th>Review</th></tr></thead><tbody>
@forelse($records as $e)
@php $margin=is_null($e->proposed_sale_pence)?null:max(0,(int)$e->proposed_sale_pence-(int)$e->purchase_pence); $tax=is_null($margin)?null:(int)round($margin/6); @endphp
<tr id="evidence-{{ $e->id }}" style="border-top:1px solid #ddd"><td>{{ $e->id }}@if($e->resale_source_evidence_id)<br><small>Resale of @if(isset($evidenceLinks[$e->resale_source_evidence_id]))<a href="{{ $evidenceLinks[$e->resale_source_evidence_id] }}">#{{ $e->resale_source_evidence_id }}</a>@else<span>unavailable evidence</span>@endif<br>Return line #{{ $e->resale_return_line_id }}</small>@endif</td><td>{{ $e->product_name }}</td><td>{{ $e->purchase_reference }}</td><td>£{{ number_format($e->purchase_pence/100,2) }}</td><td>{{ is_null($e->proposed_sale_pence)?'—':'£'.number_format($e->proposed_sale_pence/100,2) }}</td><td>{{ is_null($margin)?'—':'£'.number_format($margin/100,2) }}</td><td>{{ is_null($tax)?'—':'£'.number_format($tax/100,2) }}</td><td>{{ $e->eligibility_status }}</td><td>
@if($e->ra_sale_line_id)
<span>Used by sale line #{{ $e->ra_sale_line_id }}. Original evidence preserved.</span>
@else
<form method="post" action="{{ route('ra.tax.margin.review',$e->id) }}" style="min-width:220px">@csrf
<select name="decision" required style="padding:7px;width:100%"><option value="">Select review action</option><option value="approve">Approve for review (NO tax posting)</option><option value="reject">Reject</option><option value="reset">{{ $e->resale_source_evidence_id ? 'Revise resale price and review again' : 'Reset to pending' }}</option><option value="tax_approve">Authorize future margin sale (requires verified records)</option></select>
@if($e->resale_source_evidence_id)<label style="display:block;margin:6px 0">Resale price (£, used only when revising)
<input name="proposed_sale_price" inputmode="decimal" pattern="[0-9]{1,7}(\.[0-9]{1,2})?" value="{{ $e->proposed_sale_pence===null?'':number_format($e->proposed_sale_pence/100,2,'.','') }}" style="padding:7px;width:100%"></label>@endif
<input name="review_note" required minlength="6" maxlength="1000" placeholder="Required review reason" style="padding:7px;width:100%;margin:5px 0">
<button style="background:#1677e8;color:white;border:0;border-radius:5px;padding:7px 12px">Save review</button></form>
@endif</td></tr>
@empty<tr><td colspan="9">{{ $records->total() ? 'No evidence records on this page.' : 'No evidence records yet.' }}</td></tr>@endforelse
</tbody></table></div>
<nav class="quick" aria-label="Evidence register pages">@if($records->currentPage()>1)<a class="btn soft" href="{{ $records->url(1) }}#margin-evidence-history">First page</a>@endif @if($records->previousPageUrl())<a class="btn soft" href="{{ $records->previousPageUrl() }}#margin-evidence-history">Previous page</a>@endif @if($records->nextPageUrl())<a class="btn soft" href="{{ $records->nextPageUrl() }}#margin-evidence-history">Next page</a>@endif</nav>
<p><small>Preview assumes an eligible item under the UK standard 20% margin scheme. Negative margins are shown as zero for this per-item preview; scheme-level treatment, rounding and eligibility must be checked by an accountant. Do not use this page as a VAT return.</small></p>
<p><a href="{{ route('ra.tax.settings') }}">VAT Settings</a> · <a href="{{ route('ra.tax.review') }}">VAT Review</a></p>
</div>
@endsection
