@extends('ra.layout')
@section('title','Google Ads campaign')
@section('topbar','Marketing Studio')
@section('content')
@php $gbp = fn($p) => '£'.number_format($p / 100, 2); $act = fn($a) => route('ra.marketing.campaigns.act', [$c->id, $a]); $state = ($live['status'] ?? '') === 'REMOVED' ? 'removed' : $c->status; $month = $gbp($c->daily_pence * 30.4); @endphp
<div class="page-head"><div><div class="eyebrow">GOOGLE ADS</div><h1>{{ $k['name'] }}</h1>
<p class="muted">{{ $s['branch'] }} · {{ ['draft' => 'Draft, not at Google', 'creating' => 'Being created', 'paused' => 'Paused, not spending', 'on' => 'On', 'removed' => 'Removed in Google Ads'][$state] }}</p></div></div>
@include('ra.marketing._tabs')
@if($test)<p class="notice">Test mode: nothing here reaches Google.</p>@endif
@if($c->last_error)<p class="notice error" role="alert">{{ $c->last_error }}</p>@endif
<div class="card"><h2>{{ $state === 'draft' ? 'Read this before you approve' : 'What you approved' }}</h2>
<div class="ads-spec"><style>.ads-spec table{min-width:0!important;width:100%;display:table}.ads-spec th,.ads-spec td{white-space:normal;text-align:left;vertical-align:top;overflow-wrap:anywhere}@media(max-width:600px){.ads-spec table,.ads-spec tbody,.ads-spec tr,.ads-spec th,.ads-spec td{display:block;width:auto}.ads-spec th{border:0;padding-bottom:0}}</style><table class="table"><tbody>
<tr><th>Daily budget</th><td><strong>{{ $gbp($c->daily_pence) }}</strong>, up to about {{ $month }} a month. Google can spend more on a busy day and less on others.</td></tr>
<tr><th>Area</th><td>{{ $s['miles'] }} miles around {{ $s['address']['postalCode'] }}</td></tr>
<tr><th>Call button</th><td>{{ $s['phone'] }}</td></tr><tr><th>Opens</th><td style="word-break:break-word">{{ $s['url'] }}</td></tr>
<tr><th>Headlines</th><td>@foreach($s['headlines'] as $h)<div>{{ $h }}</div>@endforeach</td></tr>
<tr><th>Descriptions</th><td>@foreach($s['descriptions'] as $h)<div>{{ $h }}</div>@endforeach</td></tr>
<tr><th>Shows for searches like</th><td>{{ implode(', ', $s['keywords']) }}</td></tr>
<tr><th>Not shown for</th><td>{{ implode(', ', $s['negatives']) }}</td></tr>
@if(!empty($live['ad_check']))<tr><th>Google's ad check</th><td>{{ ['APPROVED' => 'Approved', 'APPROVED_LIMITED' => 'Approved with limits', 'AREA_OF_INTEREST_ONLY' => 'Approved with limits', 'DISAPPROVED' => 'Refused. Open Google Ads to see why.'][$live['ad_check']] ?? 'Being checked' }}</td></tr>@endif
</tbody></table></div></div>

@if($state === 'draft' || $state === 'creating')
<div class="card"><h2>{{ $state === 'draft' ? 'Approve' : 'Check again' }}</h2>
@if(!$connection)<p>Connect your Google Ads account first.</p><a class="btn primary" href="{{ route('ra.marketing.connect', 'google_ads') }}">Connect Google Ads</a>
@else
<p>It will be created in <strong>{{ $connection->account_name }}</strong> and left paused. Nothing is spent until you press Start.</p>
<form method="POST" action="{{ $act('approve') }}">@csrf<input type="hidden" name="print" value="{{ $print }}">
<label style="display:flex;gap:10px;align-items:flex-start;margin:0 0 12px"><input type="checkbox" name="agree" value="1" required style="width:20px;height:20px;min-height:0;margin:0;flex:none"> <span>I have read it, it is true for my shop, and I approve it.</span></label>
<button class="btn primary" type="submit">{{ $state === 'draft' ? 'Approve and create, paused' : 'Check again' }}</button></form>
@endif
@if($state === 'draft')<div class="actions" style="margin-top:12px"><a class="btn light" href="{{ route('ra.marketing.campaigns.form', ['edit' => $c->id]) }}">Edit</a>
<form method="POST" action="{{ $act('delete') }}">@csrf<button class="btn light" type="submit">Delete draft</button></form></div>@endif
</div>
@elseif($state === 'removed')
<div class="card"><p>This campaign was removed in Google Ads. Prepare a new one if you want to advertise again.</p></div>
@else
@if($live === null)<p class="notice error">Google can't be checked right now, so this page may be out of date. Look in Google Ads to be sure.</p>@endif
<div class="card"><h2>{{ $state === 'on' ? 'Running' : 'Start' }}</h2>
@if($state === 'on')<p>Spending up to {{ $gbp($c->daily_pence) }} a day on average.</p><form method="POST" action="{{ $act('pause') }}">@csrf<button class="btn primary" type="submit">Pause</button></form>
@else<p>Google needs your own card and may ask you to verify who you are. <a href="https://ads.google.com/aw/billing/summary" target="_blank" rel="noopener">Open Google Ads billing</a></p>
<form method="POST" action="{{ $act('start') }}">@csrf<input type="hidden" name="daily" value="{{ $c->daily_pence }}"><button class="btn primary" type="submit">Start, {{ $gbp($c->daily_pence) }} a day</button></form>@endif</div>
<div class="card"><h2>Change the daily budget</h2><form method="POST" action="{{ $act('budget') }}">@csrf<input type="hidden" name="from" value="{{ $c->daily_pence }}">
<div class="field"><label for="c-new">New daily budget (£, up to {{ number_format($max / 100) }})</label><input id="c-new" name="budget" inputmode="decimal" required value="{{ old('budget', number_format($c->daily_pence / 100, 2, '.', '')) }}"></div>
<button class="btn light" type="submit">Change budget</button></form></div>
@endif
@endsection
