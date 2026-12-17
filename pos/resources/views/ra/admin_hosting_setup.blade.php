@extends('ra.layout')
@section('title','Signup auto-setup')
@section('topbar','Signup auto-setup')
@section('content')
<style>.ra-actions{display:flex;flex-wrap:wrap;gap:6px}.ra-actions form{margin:0}.ra-muted{color:#64748b;font-size:13px}.ra-steps{margin:6px 0 0 18px;padding:0}.ra-steps li{margin:2px 0}</style>
<div class="pagehead"><div><div class="eyebrow">Super admin</div><h1>Signup auto-setup</h1>
<p class="sub">When a new trial shop gives its domain, its POS is queued at pos.&lt;domain&gt;. With the WHM connection, the shop's ownership of the domain is checked first, then pos. and testweb. are set up in that shop's own cPanel account and checked from outside. Each address stays switched off until its checks pass, and the main site and mail are never changed.</p></div></div>
@if(session('message'))<div class="notice">{{ session('message') }}</div>@endif
@if($errors->any())<div class="notice">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="notice" id="hosting-state">Auto-setup is {{ $enabled ? 'on' : 'off' }}. Hosting connection: {{ $driver === 'manual' ? 'manual (an operator does the hosting steps)' : $driver }}.</div>

<div class="card"><h2>Setups</h2><div class="table-wrap"><table class="stack"><thead><tr><th>POS address</th><th>Shop</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse($setups as $s)<tr>
<td>{{ $s->pos_host }}@if($s->testweb_host ?? null) and {{ $s->testweb_host }}@endif
<div class="ra-muted">Queued {{ \Illuminate\Support\Carbon::parse($s->created_at)->diffForHumans() }}@if($s->last_message) · {{ $s->last_message }}@endif</div>
@if(($s->verification_status ?? null) !== null)
<div class="ra-muted">Ownership: {{ ['pending' => 'not checked yet', 'verified' => 'confirmed', 'review' => 'needs a decision', 'rejected' => 'not accepted'][$s->verification_status] ?? $s->verification_status }}@if($s->verification_method) ({{ ['contact_email' => 'hosting account email matches the owner', 'dns_txt' => 'DNS record', 'operator' => 'approved by a Super Admin'][$s->verification_method] ?? $s->verification_method }})@endif @if($s->cpanel_user) · cPanel account {{ $s->cpanel_user }}@endif</div>
@if($s->verification_status === 'review')<div class="ra-muted">{{ $s->verification_note }} The owner can prove it with a DNS TXT record {{ \App\Services\RaExistingDomainSetup::txtName($s->domain) }} = {{ \App\Services\RaExistingDomainSetup::txtValue($s) }}. Approve only when you know this shop owns {{ $s->domain }}.</div>@endif
@php $st = \App\Services\RaExistingDomainSetup::steps($s); @endphp
@if($st)<ol class="ra-steps">@foreach($labels as $k => $l)@if(isset($st[$k]))<li>{{ $l }}: {{ ['ok' => 'done', 'waiting' => 'waiting', 'failed' => 'stopped'][$st[$k]['status']] ?? $st[$k]['status'] }}. {{ $st[$k]['message'] }}</li>@endif @endforeach</ol>@endif
@elseif(in_array($s->status, ['queued','waiting_for_operator','failed'], true))
<ol class="ra-steps">
<li>In the reseller account, open the hosting for {{ $s->domain }} (create it if it is missing).</li>
<li>Add the subdomain {{ $s->pos_host }} with its own folder.</li>
<li><a href="{{ route('ra.admin.frontend.package', $s->ra_frontend_site_id) }}">Download the install package</a> and upload it to that folder.</li>
<li>Check DNS for {{ $s->pos_host }} points at the hosting and the SSL certificate is issued.</li>
<li>Open https://{{ $s->pos_host }}/login, check it shows {{ $s->shop_name }}, then press Mark done.</li>
</ol>
@endif</td>
<td>{{ $s->shop_name }}</td>
<td>{{ ['queued' => 'Queued', 'needs_review' => 'Needs ownership decision', 'waiting_for_operator' => 'Waiting for hosting steps', 'done' => 'Done', 'failed' => 'Stopped', 'cancelled' => 'Cancelled'][$s->status] ?? $s->status }}</td>
<td><div class="ra-actions">@if(!in_array($s->status, ['done','cancelled'], true))
@php $acts = ($s->verification_status ?? null) === null ? [['done','Mark done'],['retry','Try again'],['cancel','Cancel']]
    : array_merge($s->verification_status === 'verified' ? [] : [['approve','Approve ownership'],['reject','Reject']], [['retry','Try again'],['cancel','Cancel']]); @endphp
@foreach($acts as [$a,$l])<form method="POST" action="{{ route('ra.admin.hosting.update', $s->id) }}">@csrf<button class="btn" name="action" value="{{ $a }}">{{ $l }}</button></form>@endforeach
@endif</div></td>
</tr>@empty<tr><td colspan="4" class="ra-muted">No setups yet.</td></tr>@endforelse
</tbody></table></div></div>

<div class="card"><h2>Domains in the reseller account</h2>
<p class="ra-muted">Only these domains are recognised at signup. Adding one here buys nothing and changes nothing on the hosting.</p>
<form method="POST" action="{{ route('ra.admin.hosting.domain') }}" class="form-grid">@csrf
<div class="field"><label for="rd-domain">Domain</label><input id="rd-domain" name="domain" value="{{ old('domain') }}" placeholder="yourshop.co.uk" required maxlength="190"></div>
<div class="field"><label for="rd-note">Note (optional)</label><input id="rd-note" name="note" value="{{ old('note') }}" maxlength="300"></div>
<button class="btn">Add domain</button></form>
<form method="POST" action="{{ route('ra.admin.hosting.sync') }}" style="margin-top:8px">@csrf<button class="btn">Read domains from the reseller account</button></form>
<div class="table-wrap"><table class="stack"><thead><tr><th>Domain</th><th>From</th><th></th></tr></thead><tbody>
@forelse($domains as $d)<tr><td>{{ $d->domain }}@if($d->note)<div class="ra-muted">{{ $d->note }}</div>@endif</td><td>{{ $d->source === 'reseller' ? 'Reseller account' : 'Added by hand' }}</td>
<td><form method="POST" action="{{ route('ra.admin.hosting.domain.remove', $d->id) }}">@csrf<button class="btn">Remove</button></form></td></tr>
@empty<tr><td colspan="3" class="ra-muted">No domains yet.</td></tr>@endforelse
</tbody></table></div></div>
@endsection
