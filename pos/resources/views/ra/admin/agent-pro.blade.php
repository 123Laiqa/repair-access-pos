@extends('ra.layout')
@section('title', 'Repair Agent Pro')
@section('topbar', 'Repair Agent Pro')
@section('content')
@php
    $S = \App\Services\AgentPro\AgentProSettings::class;
@endphp
<div class="pagehead"><div><h1>Repair Agent Pro</h1><p class="sub">The owner's assistant app. Choose who has it, how much they can use, and what it may change.</p></div><div class="actions">@if(\Illuminate\Support\Facades\Schema::hasTable('ra_shop_job_plans'))<a class="btn light" href="{{ route('ra.admin.shop_jobs') }}">Jobs in each plan</a> @endif<a class="btn light" href="{{ route('ra.admin.ai-guide') }}">"How it works" wording</a></div></div>
@if(session('status'))<div class="alert success">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert error">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

<div class="card"><h2>Requests from owners</h2>
@forelse($leads as $l)
<form method="POST" action="{{ route('ra.admin.agent-pro.lead', $l->id) }}" style="border-top:1px solid #dce8f4;padding:12px 0">@csrf
<b>{{ $l->shop }}: {{ $l->need }}</b> <span class="tiny">{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('j M H:i') }}</span><p style="white-space:pre-line;overflow-wrap:anywhere">{{ $l->brief }}</p>
<select name="status" aria-label="Status">@foreach(['new' => 'New', 'contacted' => 'Contacted', 'closed' => 'Closed'] as $k => $n)<option value="{{ $k }}" @selected($l->status === $k)>{{ $n }}</option>@endforeach</select> <button class="btn light">Save</button></form>
@empty<p class="sub">No requests yet.</p>@endforelse
</div>

<div class="card"><h2>Shops this month</h2><div class="table-wrap"><table><thead><tr><th>Shop</th><th>Plan</th><th>Messages</th><th>Live calls</th><th>Push to talk</th><th>AI cost</th></tr></thead><tbody>
@foreach($shops as $s1)
@php
    $x = $use->get($s1->id);
    $eva = \App\Services\AgentPro\EvaVoice::on((int) $s1->id) ? \App\Services\AgentPro\EvaVoice::limits((int) $s1->id) : null;
@endphp
<tr><td>{{ $s1->name }}</td><td><form method="POST" action="{{ route('ra.admin.agent-pro.shop') }}" style="display:flex;gap:8px">@csrf<input type="hidden" name="shop" value="{{ $s1->id }}">
<select name="tier" aria-label="Plan for {{ $s1->name }}"><option value="">Off</option>@foreach($S::TIERS as $k => $n)<option value="{{ $k }}" @selected($s1->tier === $k)>{{ $n }}</option>@endforeach</select><button class="btn light">Save</button></form></td>
<td>{{ $x->messages ?? 0 }}</td>@foreach(['live' => $x->voice ?? 0, 'ptt' => $x->ptt ?? 0] as $mode => $sec)<td>{{ (int) ceil($sec / 60) }} min @if($eva)<div class="tiny">{{ $eva[$mode]['off'] ? 'Limit reached, off until '.$eva[$mode]['back'] : 'Today: '.$eva[$mode]['used'].' of '.$eva[$mode]['limit'].' min' }}</div>@endif</td>@endforeach<td>£{{ number_format(($x->cost ?? 0) / 100000000, 2) }}</td></tr>
@endforeach
</tbody></table></div></div>

<form method="POST" action="{{ route('ra.admin.agent-pro.save') }}">@csrf
<div class="card"><h2>Allowances</h2><div class="table-wrap"><table><thead><tr><th>Plan</th><th>Messages a day</th><th>Live call minutes a month</th><th>Push to talk minutes a month</th><th>Can use the stronger AI</th></tr></thead><tbody>
@foreach($S::TIERS as $k => $n)<tr><td>{{ $n }}</td><td><input name="{{ $k }}_messages" value="{{ old($k.'_messages', $s[$k.'_messages']) }}" inputmode="numeric" style="width:100px" aria-label="{{ $n }}: messages a day"></td>
<td><input name="{{ $k }}_voice" value="{{ old($k.'_voice', $s[$k.'_voice']) }}" inputmode="numeric" style="width:100px" aria-label="{{ $n }}: live call minutes a month"></td>
<td><input name="{{ $k }}_ptt" value="{{ old($k.'_ptt', $s[$k.'_ptt']) }}" inputmode="numeric" style="width:100px" aria-label="{{ $n }}: push to talk minutes a month"></td><td><input type="checkbox" name="{{ $k }}_strong" value="1" @checked($s[$k.'_strong']) aria-label="{{ $n }}: stronger AI"></td></tr>@endforeach
</tbody></table></div>
<p><label>Most voice in one day <input name="voice_day_percent" value="{{ old('voice_day_percent', $s['voice_day_percent']) }}" inputmode="numeric" style="width:80px">% of the month, for live calls and push to talk each</label></p><p class="tiny">0 means push to talk is off for that plan.</p>
<p><label>Most AI cost for one shop in a month £<input name="month_cap_pounds" value="{{ old('month_cap_pounds', number_format($s['month_cap_pence'] / 100, 2, '.', '')) }}" inputmode="decimal" style="width:100px"></label></p></div>

<div class="card"><h2>AI companies</h2>
@if(!config('ra_agent_pro.paid_ai'))<div class="alert">Paid AI is locked off for now. The agent answers from the POS only, which costs nothing.</div>@endif
<p class="sub">Prices are pence for a million tokens, from the company's own price page. A model with no price is never used.</p>
<p><label>Ask first <select name="first">@foreach($S::PROVIDERS as $p => $n)<option value="{{ $p }}" @selected($s['first'] === $p)>{{ $n }}</option>@endforeach</select></label></p>
<div class="table-wrap"><table><thead><tr><th>Company</th><th>Key</th><th>Use it</th><th>Everyday model</th><th>In</th><th>Out</th><th>Stronger model</th><th>In</th><th>Out</th></tr></thead><tbody>
@foreach($S::PROVIDERS as $p => $n)<tr><td>{{ $n }}</td><td>{{ $keys[$p] ? 'Saved' : 'Not added' }}</td><td><input type="checkbox" name="{{ $p }}_on" value="1" @checked($s[$p.'_on']) aria-label="Use {{ $n }}"></td>
@foreach([$p.'_', $p.'_strong_'] as $x)<td><input name="{{ $x }}model" value="{{ old($x.'model', $s[$x.'model']) }}" style="width:170px" aria-label="{{ $n }} {{ $loop->first ? 'everyday' : 'stronger' }} model"></td><td><input name="{{ $x }}in" value="{{ old($x.'in', $s[$x.'in']) }}" style="width:70px" aria-label="Price in"></td><td><input name="{{ $x }}out" value="{{ old($x.'out', $s[$x.'out']) }}" style="width:70px" aria-label="Price out"></td>@endforeach</tr>@endforeach
</tbody></table></div></div>

<div class="card"><h2>What it may switch on or off</h2><p class="sub">Always after the owner taps Yes. Payments, tax, customer messages and anything that costs money are never on this list.</p>
<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:8px">@foreach($switches as $k => $f)<label><input type="checkbox" name="switches[]" value="{{ $k }}" @checked(in_array($k, $picked, true))> {{ $f['name'] }}</label>@endforeach</div></div>
<div class="card"><button class="btn">Save</button></div></form>
@endsection
