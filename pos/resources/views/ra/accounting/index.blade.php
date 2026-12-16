@extends('ra.layout')
@section('title','Accounting')
@section('topbar','Accounting')
@section('content')
@php
  $money = fn ($p) => '£' . number_format($p / 100, 2);
  $states = ['ready' => ['Ready to send', 'pill'], 'retry' => ['Failed — can retry', 'pill warn'], 'sent' => ['Sent', 'pill ok'], 'changed' => ['Changed after sending — review', 'pill warn'],
    'needs_mapping' => ['Needs account mapping', 'pill warn'], 'unreconciled' => ['Takings don\'t match sales — check first', 'pill warn'], 'unknown_vat' => ['Refund VAT rate unknown', 'pill warn'],
    'before_start' => ['Before connection date — not sent', 'pill'], 'day_open' => ['Day not finished', 'pill']];
  $label = fn ($k) => match (true) { $k === 'sales' => 'Sales account', $k === 'refunds' => 'Refunds / credit notes account',
    str_starts_with($k, 'vat:') => 'VAT ' . (((int) substr($k, 4)) / 100) . '% tax code', default => 'Payments: ' . ucwords(str_replace('_', ' ', substr($k, 8))) };
@endphp
<div class="pagehead"><div><div class="eyebrow">Settings · Connected accounts</div><h1>Accounting</h1>
<p class="sub">Send each branch's daily sales summary, payments and refund credit notes to your own accounting organisation. You preview first, and each day is sent once. Nothing is shared just because you use the POS.</p></div></div>

@if(!$live)
<div class="card" style="margin-bottom:18px"><h2>Connect an accounting organisation</h2>
@if($conn)<p class="tiny">Previously connected to {{ $conn->organisation_name }}; disconnected {{ \Carbon\Carbon::parse($conn->disconnected_at)->format('j M Y') }}. Days already sent stay in your history and are not sent again.</p>@endif
<form method="POST" action="{{ route('ra.accounting.connect') }}">@csrf
<fieldset style="border:0;padding:0;margin:0 0 12px"><legend class="tiny">Provider (one at a time)</legend>
@foreach($providers as $key => $p)<label class="check-row" style="display:flex;gap:8px;align-items:flex-start;margin:6px 0"><input type="radio" name="provider" value="{{ $key }}" @disabled(!$p['available']) @checked($pendingProvider ? $key === $pendingProvider : ($loop->first && $p['available']))> <span><b>{{ $p['name'] }}</b>@unless($p['available']) <span class="pill">Not available yet</span>@endunless<br><span class="tiny">{{ $p['note'] }}</span></span></label>@endforeach
</fieldset>
@if($organisations)
<div class="form-grid"><div><label for="acc-org">Organisation</label><select id="acc-org" name="organisation_id">@foreach($organisations as $o)<option value="{{ $o['id'] }}">{{ $o['name'] }}</option>@endforeach</select></div>
<div><label for="acc-confirm">Type the organisation name to confirm</label><input id="acc-confirm" name="confirm_name" autocomplete="off" required></div></div>
<p class="tiny">@if($pendingProvider)These are the organisations your {{ $oauth[$pendingProvider] }} login can see.@else With a real provider you would sign in on its own page.@endif Only days from today onwards can be sent; older days need a separate approval.</p>
<button class="btn" type="submit">Connect</button>
@elseif(!$oauth)<p class="tiny">No provider can be connected yet.</p>@endif
</form>
@if($oauth && !$pendingProvider)@foreach($oauth as $key => $label)<p style="margin-top:12px"><a class="btn light" href="{{ route('ra.accounting.'.$key.'.start') }}">Sign in to {{ $label }}</a> <span class="tiny">Opens {{ $label }}'s own sign-in page. Your {{ $label }} password is never seen by the POS.</span></p>@endforeach @endif
</div>
@else
<div class="card" style="margin-bottom:18px"><div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
<div><h2 style="margin:0">{{ $conn->organisation_name }} <span class="pill {{ $conn->status === 'connected' ? 'ok' : 'warn' }}">{{ ucfirst($conn->status) }}</span></h2>
<p class="tiny" style="margin:4px 0 0">{{ $providers[$conn->provider]['name'] ?? $conn->provider }} · confirmed {{ \Carbon\Carbon::parse($conn->organisation_confirmed_at)->format('j M Y') }} · sends days from {{ \Carbon\Carbon::parse($conn->sync_from)->format('j M Y') }}</p></div>
<form method="POST" action="{{ route('ra.accounting.status') }}" style="display:flex;gap:8px">@csrf
@if($conn->status === 'connected')<button class="btn light small" name="action" value="pause">Pause</button>@else<button class="btn light small" name="action" value="resume">Resume</button>@endif
<button class="btn light small" name="action" value="disconnect" onclick="return confirm('Disconnect? No new days will be sent. Your history is kept.')">Disconnect</button></form></div>
@if(isset($oauth[$conn->provider]))<p class="tiny" style="margin:10px 0 0"><a href="{{ route('ra.accounting.'.$conn->provider.'.start') }}">Sign in to {{ $oauth[$conn->provider] }} again</a> · <a href="{{ route('ra.accounting.index', ['codes' => 1]) }}">Show my {{ $oauth[$conn->provider] }} account IDs</a></p>@endif
@if($codes)
<div style="margin-top:12px">@if(isset($codes['error']))<p class="tiny">{{ $oauth[$conn->provider] ?? 'The provider' }} didn't return your accounts: {{ $codes['error'] }}</p>@else
<p class="tiny">Copy these into the mapping below: a sales account for sales and refunds, a tax rate for each VAT rate, and a bank account for each way of paying.</p>
@foreach(['ledger' => $conn->provider === 'xero' ? 'Revenue account codes' : 'Ledger accounts', 'tax' => $conn->provider === 'xero' ? 'Tax types' : 'Tax rates', 'bank' => 'Bank accounts'] as $kind => $title)
<details style="margin:6px 0"><summary>{{ $title }} ({{ count($codes[$kind]) }})</summary><table class="table"><tbody>
@foreach($codes[$kind] as $c)<tr><td>{{ $c['name'] }}</td><td><code>{{ $c['id'] }}</code></td></tr>@endforeach</tbody></table></details>@endforeach
@endif</div>@endif
</div>

<form class="card" method="POST" action="{{ route('ra.accounting.mappings') }}" style="margin-bottom:18px">@csrf
<h2>Account mapping</h2><p class="tiny">Use the codes from your accounting organisation. A day can't be sent until everything it uses is mapped. VAT comes from each sale as recorded; it is never worked out here.</p>
<table class="table"><thead><tr><th scope="col">POS</th><th scope="col">Account or tax code</th></tr></thead><tbody>
@foreach($keys as $k)<tr><td><label for="map-{{ $loop->index }}">{{ $label($k) }}</label></td><td><input id="map-{{ $loop->index }}" name="map[{{ $k }}]" value="{{ $map[$k] ?? '' }}" maxlength="60" style="max-width:220px"></td></tr>@endforeach
</tbody></table><button class="btn" type="submit">Save mapping</button></form>

<div class="card" style="margin-bottom:18px"><h2>Preview and send</h2>
<form method="GET" action="{{ route('ra.accounting.index') }}" class="form-grid" style="align-items:end"><div><label for="acc-from">From</label><input id="acc-from" type="date" name="from" value="{{ $from }}"></div>
<div><label for="acc-to">To</label><input id="acc-to" type="date" name="to" value="{{ $to }}"></div><div><button class="btn light" type="submit">Preview</button></div></form>
@if($preview !== null)
<table class="table" style="margin-top:12px"><thead><tr><th scope="col">Day</th><th scope="col">Branch</th><th scope="col">Sales by VAT rate</th><th scope="col">Refund credit notes</th><th scope="col">Payments</th><th scope="col">Status</th></tr></thead><tbody>
@forelse($preview as $s)<tr><td>{{ \Carbon\Carbon::parse($s['date'])->format('D j M') }}</td><td>{{ $branches[$s['branch_id']] ?? 'Branch ' . $s['branch_id'] }}<div class="tiny">{{ count($s['sale_ids']) }} sale(s)</div></td>
<td>@foreach($s['sales'] as $bps => $v)<div>{{ $bps / 100 }}%: {{ $money($v['net']) }} + VAT {{ $money($v['vat']) }}</div>@endforeach</td>
<td>@forelse($s['credits'] as $bps => $v)<div>{{ $bps < 0 ? 'Unknown' : ($bps / 100) . '%' }}: −{{ $money($v['net'] + $v['vat']) }}</div>@empty<span class="tiny">None</span>@endforelse</td>
<td>@foreach($s['payments'] as $m => $p)<div>{{ ucwords(str_replace('_', ' ', $m)) }} {{ $money($p) }}</div>@endforeach @foreach($s['refunds'] as $m => $p)<div class="tiny">Refunded {{ ucwords(str_replace('_', ' ', $m)) }} −{{ $money($p) }}</div>@endforeach</td>
<td><span class="{{ $states[$s['state']][1] }}">{{ $states[$s['state']][0] }}</span>@if($s['missing'] && $s['state'] === 'needs_mapping')<div class="tiny">Missing: {{ implode(', ', array_map($label, $s['missing'])) }}</div>@endif
@if($s['state'] === 'unreconciled')<div class="tiny">Difference {{ $money($s['totals']['unreconciled']) }}</div>@endif @if($s['item']?->provider_reference)<div class="tiny">Ref {{ $s['item']->provider_reference }}</div>@endif</td></tr>
@empty<tr><td colspan="6" class="tiny">No sales or refunds in these days.</td></tr>@endforelse</tbody></table>
@if(collect($preview)->whereIn('state', ['ready', 'retry'])->isNotEmpty() && $conn->status === 'connected')
<form method="POST" action="{{ route('ra.accounting.sync') }}">@csrf<input type="hidden" name="from" value="{{ $from }}"><input type="hidden" name="to" value="{{ $to }}">
<button class="btn" type="submit">Send {{ collect($preview)->whereIn('state', ['ready', 'retry'])->count() }} ready day(s)</button></form>
@elseif($conn->status !== 'connected')<p class="tiny">Export is paused. Resume to send.</p>@endif
@endif
</div>

<div class="card"><h2>Sync history</h2>
<table class="table"><thead><tr><th scope="col">Day</th><th scope="col">Branch</th><th scope="col">Result</th><th scope="col">Reference</th><th scope="col">Attempts</th></tr></thead><tbody>
@forelse($history as $h)<tr><td>{{ \Carbon\Carbon::parse($h->business_date)->format('j M Y') }}</td><td>{{ $branches[$h->ra_branch_id] ?? $h->ra_branch_id }}</td>
<td><span class="pill {{ $h->status === 'sent' ? 'ok' : 'warn' }}">{{ ucfirst($h->status) }}</span>@if($h->last_error)<div class="tiny">{{ $h->last_error }}</div>@endif</td><td>{{ $h->provider_reference ?? '—' }}</td><td>{{ $h->attempts }}</td></tr>
@empty<tr><td colspan="5" class="tiny">Nothing sent yet.</td></tr>@endforelse</tbody></table></div>
@endif
@endsection
