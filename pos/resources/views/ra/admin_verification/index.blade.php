@extends('ra.layout')
@section('title','Shop verification')
@section('topbar','Shop verification')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Super Admin</div><h1>Shop verification</h1>
<p class="sub">Business checks for new shops. Retail shops that pass are approved automatically. Trade applicants and shops that did not pass stay pending for you to review on the shop list.</p></div></div>
@if(session('message'))<div class="notice" role="status">{{ session('message') }}</div>
@endif
<div class="card" id="ver-settings"><p>Status: <b>{{ $enabled ? 'On' : 'Off' }}</b> · Provider: <b>{{ $provider === 'sandbox' ? 'Sandbox (sample rules, nothing is called)' : 'Not available' }}</b></p>
<p class="tiny">No live verification service is chosen yet. The options are listed for review in the staging notes.</p></div>
<div class="card"><table id="ver-list"><thead><tr><th>Shop</th><th>Type</th><th>Check</th><th>Evidence</th><th>Outcome</th><th>When</th><th></th></tr></thead><tbody>
@forelse($rows as $v)
<tr><td>{{ $v->shop_name }} <span class="pill {{ $v->shop_status }}">{{ ucfirst($v->shop_status) }}</span></td><td>{{ ucfirst($v->business_mode ?? 'retail') }}</td>
<td>{{ ['verified' => 'Passed', 'failed' => 'Did not pass', 'needs_review' => 'Needs review'][$v->status] ?? $v->status }}<br><span class="tiny">{{ $v->provider }} · {{ $v->source }}</span></td>
<td><ul class="tiny">@foreach(json_decode($v->checks ?? '[]', true) ?: [] as $c)<li>{{ $c }}</li>@endforeach</ul></td>
<td>{{ str_replace('_', ' ', (string) $v->outcome) }}</td><td>{{ \Carbon\Carbon::parse($v->created_at)->format('j M Y H:i') }}</td>
<td>@if($enabled && $v->shop_status === 'pending')<form method="post" action="{{ route('ra.admin.verifications.recheck', $v->ra_shop_id) }}">@csrf<button class="btn small">Run again</button></form>
@endif</td></tr>
@empty<tr><td colspan="7" class="tiny">No checks yet.</td></tr>
@endforelse
</tbody></table></div>
@endsection
