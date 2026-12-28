@extends('ra.layout')
@php $title = ['in' => 'Receive a payment', 'out' => 'Make a payment', 'journal' => 'Journal'][$way]; $m = fn ($p) => \App\Services\Phones\PhoneTrade::money($p); $today = now('Europe/London')->format('Y-m-d'); $j = $way === 'journal';
$pick = $j ? $accounts : $accounts->where('kind', '!=', 'bank'); $label = fn ($a) => $a->name.($a->phone ? ' · '.$a->phone : '').' · #'.$a->id; @endphp
@section('title', $title)
@section('topbar', $title)
@section('content')
<div class="pagehead"><div><h1>{{ $title }}</h1><p class="sub">{{ $j ? 'Moves an amount from one account to another.' : 'This writes the payment down. It doesn\'t move any money.' }}</p></div></div>
@include('ra.phones._nav')
<form class="card" method="post" id="p-f" action="" style="max-width:860px">@csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
@if($j)<input type="hidden" name="kind" value="journal"><input type="hidden" name="way" value="owe_us"><input type="hidden" name="other_id" id="p-other">@else<input type="hidden" name="direction" value="{{ $way }}">@endif
<div class="ph-grid" style="grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr))">
<div class="field"><label for="p-d">Date</label><input id="p-d" type="date" name="{{ $j ? 'entry_on' : 'paid_on' }}" max="{{ $today }}" value="{{ $today }}" required></div>
@if($branches->count() > 1 && !$j)<div class="field"><label for="p-br">Branch</label><select id="p-br" name="branch_id">@foreach($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>@elseif(!$j)<input type="hidden" name="branch_id" value="{{ $branches->first()?->id }}">@endif
<div class="field"><label for="p-a">{{ $j ? 'Goes up: they owe you more, or the bank gets more' : 'Account' }}</label><input id="p-a" list="p-l" autocomplete="off" required placeholder="Search by name" value="{{ $one ? $label($one) : '' }}"><div class="tiny" id="p-ab" role="status"></div></div>
@if($j)<div class="field"><label for="p-b">Goes down: they owe you less, or the bank has less</label><input id="p-b" list="p-l" autocomplete="off" required placeholder="Search by name"><div class="tiny" id="p-bb" role="status"></div></div>@endif
<div class="field"><label for="p-n">Note</label><input id="p-n" name="note" maxlength="300"></div>
@if(!$j && \App\Services\Phones\Currency::on())@include('ra.phones._currency', ['id' => 'p', 'now' => old('currency', $one->currency ?? ''), 'rate' => old('rate', $rates[$one->currency ?? ''] ?? '')])@endif
<div class="field"><label for="p-m">Amount</label><input id="p-m" name="amount" inputmode="decimal" required><div class="tiny" id="p-gbp" role="status"></div></div>
@if(!$j)<div class="field"><label for="p-h">Paid by</label><select id="p-h" name="method">@foreach(\App\Services\Phones\Accounts::METHODS as $k => $t)<option value="{{ $k }}" @selected($k === 'bank')>{{ $t }}</option>@endforeach</select></div>
<div class="field" id="p-bw"><label for="p-ba">Bank account</label><select id="p-ba" name="bank_account_id"><option value="">Not chosen</option>@foreach($banks as $b)<option value="{{ $b->id }}" @selected($banks->count() === 1)>{{ $b->name }}</option>@endforeach</select></div>@endif
</div><p id="p-bad" role="alert" style="color:#b32020;min-height:22px;margin:12px 0 0"></p><button class="btn">{{ $j ? 'Save journal' : 'Save payment' }}</button></form>
<datalist id="p-l">@foreach($pick as $a)<option value="{{ $label($a) }}">@endforeach</datalist>
<script type="application/json" id="p-set">{!! json_encode($pick->mapWithKeys(fn ($a) => [$a->id => [3 => $a->currency ?? '', 0 => $label($a), 1 => $a->kind === 'bank' ? 'In the bank: '.$m($a->balance) : ($a->balance > 0 ? 'They owe you '.$m($a->balance) : ($a->balance < 0 ? 'You owe them '.$m(-$a->balance) : 'Nothing owed'))]]), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
<script>(function(){var all=JSON.parse(document.getElementById('p-set').textContent),g=function(i){return document.getElementById(i)},url=@json(url('/pos/accounts'));
function id(i){var m=/#(\d+)$/.exec(i.value.trim());return m&&all[m[1]]&&all[m[1]][0]===i.value.trim()?m[1]:null}function say(i,b){var x=id(i);g(b).textContent=x?all[x][1]:''}
g('p-a').addEventListener('input',function(){say(g('p-a'),'p-ab')});say(g('p-a'),'p-ab');var cur=raMoney();function raMoney(){if(!g('p-cur'))return null;var c=raCurrency('p',function(){sum()});function sum(){var v=g('p-m').value.replace(/[,\s]/g,'');var m=/^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(v),p=m?c.gbp(Number(m[1])*100+Number(((m[2]||'')+'00').slice(0,2))):NaN;g('p-gbp').textContent=c.code()&&p===p?'£'+(p/100).toFixed(2)+' in pounds':''}g('p-m').addEventListener('input',sum);g('p-a').addEventListener('change',function(){var x=id(g('p-a'));if(x)c.set(all[x][3]||'');sum()});return c}if(g('p-b'))g('p-b').addEventListener('input',function(){say(g('p-b'),'p-bb')});
if(g('p-h')){var h=function(){g('p-bw').hidden=g('p-h').value==='cash'};g('p-h').addEventListener('change',h);h()}
g('p-f').addEventListener('submit',function(e){var a=id(g('p-a')),b=g('p-b')?id(g('p-b')):null;if(!a||(g('p-b')&&!b)){e.preventDefault();g('p-bad').textContent='Pick the account from the list.';(!a?g('p-a'):g('p-b')).focus();return}
if(b&&a===b){e.preventDefault();g('p-bad').textContent='Choose two different accounts.';return}if(b)g('p-other').value=b;this.action=url+'/'+a+(b?'/entry':'/money')})})()</script>
@endsection
