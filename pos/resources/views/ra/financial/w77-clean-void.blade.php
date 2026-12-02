@extends('ra.layout')
@section('title', 'Clean Sale VOID Request')
@section('topbar', 'Clean Sale VOID Review')
@section('content')
<div class="pagehead"><div>
  <div class="eyebrow">W77 / POS FINANCE / OWNER ONLY / PRODUCTION READ-ONLY</div>
  <h1>Sale #{{ $sale->id }} — Clean VOID request check</h1>
  <p class="sub">Shop #{{ $sale->ra_shop_id }} · Branch #{{ $sale->ra_branch_id }} · Sale status: {{ $sale->status }} · £{{ number_format($sale->total_pence / 100, 2) }}</p>
</div><a class="btn light" href="{{ route('ra.financial.void-impact',$sale->id) }}">Back to VOID impact review</a></div>
<div class="notice" style="background:#fff6dc;color:#654700;border-color:#f0dfac"><b>Not a reversal or a refund.</b><p style="margin:6px 0 0">This screen never restores inventory, serials, VAT, cash or payment status. Existing VOID request endpoint only records a pending request. Completed reversal and accounting approval are separate work.</p></div>
<div class="card"><h2>Eligibility checks</h2>
@if(count($reasons))<p><strong>BLOCKED — {{ count($reasons) }} conflict(s):</strong></p><ul>@foreach($reasons as $reason)<li>{{ $reason }}</li>@endforeach</ul>
@else<p><strong>Initial sale-record checks PASS.</strong> Payment settlement and complete accounting reversal are still unverified.</p>@endif
</div>
<div class="card" style="background:{{ $canStagePost ? '#effaf2' : '#fff8e6' }};border-color:{{ $canStagePost ? '#c9e6d2' : '#f0dfac' }}"><h2>Staging VOID request</h2>
@if($canStagePost)
<p>Allowed only on the fixed isolated staging application path. Use a synthetic staging sale. Submission creates a <strong>pending request only</strong>.</p>
<form method="post" action="{{ route('ra.financial.clean-void.request',$sale->id) }}">@csrf
<div class="field"><label for="reason">Reason (10–1000 characters)</label><textarea name="reason" id="reason" minlength="10" maxlength="1000" required placeholder="Explain reason for synthetic staging void request"></textarea></div>
<button type="submit" class="btn">Create staging pending VOID request</button></form>
@else<p><strong>Submission disabled.</strong> This is production or the sale failed clean-sale checks. No financial action can be submitted here.</p>@endif
</div>
@endsection
