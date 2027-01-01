@extends('ra.layout')
@section('title','Google Ads calls and visits')
@section('topbar','Marketing Studio')
@section('content')
@php $dashboard = $dashboard ?? false; @endphp
<style>
.ra-ads-head{display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap}
.ra-ads-logo{width:56px;height:56px;border-radius:12px;background:#eef2f7;color:#4b5563;font-size:11px;display:flex;align-items:center;justify-content:center;text-align:center;flex:none}
.ra-ads-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:16px 0}
.ra-ads-stat{border:1px solid #e5e7eb;border-radius:12px;padding:12px 14px}
.ra-ads-stat b{display:block;font-size:24px}
.ra-ads-box{overflow-x:auto}
.ra-ads{width:100%;min-width:980px;border-collapse:separate;border-spacing:0;border:1px solid #e5e7eb;border-radius:12px;overflow:clip;font-size:14px}
.ra-ads th{padding:12px 14px;text-align:left;font-size:12px;font-weight:600;color:#4b5563;text-transform:uppercase;letter-spacing:.04em;background:#f9fafb;border-bottom:1px solid #e5e7eb}
.ra-ads td{padding:12px 14px;border-bottom:1px solid #eef0f3;vertical-align:middle}
.ra-ads tbody tr:last-child td{border-bottom:none}
.ra-ads .num{text-align:right;font-variant-numeric:tabular-nums}
.ra-ads-chip{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:13px;font-weight:600;white-space:nowrap}
.ra-ads-chip.call{background:#e8f0fe;color:#1a4fb4}
.ra-ads-chip.dir{background:#fdefe3;color:#9a4a0b}
.ra-ads-tipwrap{position:relative;display:inline-block}
.ra-ads-tip{position:absolute;right:calc(100% + 8px);top:50%;transform:translateY(-50%);width:200px;padding:8px 10px;border-radius:8px;background:#111827;color:#fff;font-size:12px;line-height:1.4;text-align:left;opacity:0;pointer-events:none;transition:opacity .15s;z-index:5}
.ra-ads-tipwrap:hover .ra-ads-tip,.ra-ads-tipwrap:focus-within .ra-ads-tip{opacity:1}
@media (prefers-reduced-motion: reduce){.ra-ads-tip{transition:none}}
</style>
<div class="page-head"><div><div class="eyebrow">MARKETING</div><h1>Google Ads calls and visits</h1>
<p class="muted">@if($dashboard){{ $period }} · All branches · Saved call records @else Every call and “Get directions” tap from your ads, with what the customer searched for. @endif</p></div></div>
@include('ra.marketing._tabs')
<div class="card" {{ $dashboard ? 'data-ra-ads-dashboard' : 'data-ra-ads-sample' }}>
  <div class="ra-ads-head">
    <div style="display:flex;align-items:center;gap:14px">
      <div class="ra-ads-logo" aria-hidden="true">Google Ads</div>
      @if($dashboard)
      <span class="badge">{{ $delayed ? 'Daily report delayed' : 'Daily totals through yesterday' }}</span>
      @else
      <span class="badge" data-sample-badge>Sample data, not connected</span>
      @endif
    </div>
    @if($dashboard)
      <span>All campaigns · Caller report pending</span>
    @else
    <div style="display:flex;align-items:flex-end;gap:12px;flex-wrap:wrap">
      <div><label for="ra-ads-campaign" style="display:block;font-size:13px;font-weight:600;margin-bottom:6px">Campaign</label>
      <select id="ra-ads-campaign" style="min-height:44px;min-width:240px">@foreach($campaigns as $c)<option>{{ $c }}</option>@endforeach</select></div>
      @if($canConnect && $isOwner)<a class="btn primary" style="min-height:44px" href="{{ route('ra.marketing.connect', 'google_ads') }}">Connect Google Ads</a>
      @else<button class="btn primary" type="button" disabled title="Google Ads connection isn’t switched on yet">Connect Google Ads</button>@endif
    </div>
    @endif
  </div>
  <div class="ra-ads-stats">
    <div class="ra-ads-stat"><span class="muted">Calls</span><b>{{ $calls }}</b></div>
    @if($dashboard)
    <div class="ra-ads-stat"><span class="muted">Get directions</span><b>–</b></div>
    <div class="ra-ads-stat"><span class="muted">Account spend</span><b>{{ $spend ?? '–' }}</b></div>
    <div class="ra-ads-stat"><span class="muted">Marked as visited</span><b>–</b></div>
    @else
    <div class="ra-ads-stat"><span class="muted">Get directions</span><b>{{ $directions }}</b></div>
    <div class="ra-ads-stat"><span class="muted">Spent on these {{ count($rows) }}</span><b>£{{ number_format($spentPence / 100, 2) }}</b></div>
    <div class="ra-ads-stat"><span class="muted">Marked as visited</span><b>0</b></div>
    @endif
  </div>
  <div class="ra-ads-box">
  <table class="ra-ads">
    <thead><tr>
      <th scope="col" style="width:10%">Date / time</th><th scope="col" style="width:18%">Searched for</th><th scope="col" style="width:12%">Postcode / area</th>
      <th scope="col" style="width:15%">Action</th><th scope="col" style="width:13%">Caller</th><th scope="col" style="width:9%">Call length</th>
      <th scope="col" class="num" style="width:7%">Cost</th><th scope="col" class="num" style="width:16%">Visit</th>
    </tr></thead>
    <tbody>
    @foreach($rows as $row)
    <tr data-ads-row>
      <td><b>{{ $row['date'] }}</b><br><span class="muted" style="font-variant-numeric:tabular-nums">{{ $row['time'] }}</span></td>
      <td>@if($dashboard)–@else“{{ $row['keyword'] }}”@endif</td>
      <td>{{ $row['area'] ?? '–' }}</td>
      <td>@if($row['action'] === 'call')<span class="ra-ads-chip call">Call</span>@else<span class="ra-ads-chip dir">Get directions</span>@endif</td>
      <td style="font-variant-numeric:tabular-nums">@if($dashboard)Unavailable @elseif($row['caller']){{ $row['caller'] }}@else<span class="muted">No call</span>@endif</td>
      <td style="font-variant-numeric:tabular-nums">@if($row['seconds'] !== null){{ intdiv($row['seconds'], 60) }}m {{ sprintf('%02d', $row['seconds'] % 60) }}s@else<span class="muted">–</span>@endif</td>
      @if($dashboard)
      <td class="num">–</td><td class="num">–</td>
      @else
      <td class="num"><b>{{ $row['cost_pence'] }}p</b></td>
      <td class="num"><span class="ra-ads-tipwrap"><button type="button" class="btn light small" data-mark-visited>Mark as visited</button><span class="ra-ads-tip" role="tooltip">Confirm this customer visited you yesterday</span></span></td>
    @endif
    </tr>
    @endforeach
    @if($dashboard && !$calls)<tr><td colspan="8">No calls saved for this period. Call reporting may be incomplete.</td></tr>@endif
    </tbody>
  </table>
  </div>
  @if($dashboard)
  {{ $rows->links() }}
  <p class="muted">Latest daily total in this period: {{ $lastDay ?? 'Unavailable' }}. Call records update separately. Caller numbers require a verified Call Details report. A dash means the information is unavailable.</p>
  @else
  <p class="muted" style="margin:12px 0 0">Sample rows only. Phone numbers are from the Ofcom drama range and reach no one. Real calls show here once Google Ads is connected.</p>
  @endif
</div>
@endsection
