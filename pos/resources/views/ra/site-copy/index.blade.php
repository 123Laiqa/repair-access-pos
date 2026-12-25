@extends('ra.layout')
@section('title', 'Your old website')
@section('topbar', 'Website Management')
@section('content')
@php $gbp = \App\Services\SiteCopy\SiteCopy::gbp(...); $st = $copy->status ?? 'none'; @endphp
<link rel="stylesheet" href="{{ asset('css/ra-site-copy.css') }}?v=1">
<p><a class="btn light small" href="{{ route('ra.website.themes.golive') }}">← Go live</a></p>
<div class="sc">
<h1>Your old website</h1>
@if($st === 'done')
<div class="sc-card"><h2>Done</h2><p>Prices changed: {{ count($saved['prices']) }}. Items added: {{ count($saved['added']) }}. Shop details updated: {{ count($saved['details']['keys'] ?? []) }}.</p>
@if(collect($saved['added'])->contains(fn ($a) => $a[0] === 'ra_products'))<p>New products have no stock yet and are hidden from your website. Count them first, then show them.</p>@endif
<div class="sc-go"><a class="sc-main" href="{{ route('ra.website.themes.golive') }}">Go to the next step</a><form method="post" action="{{ route('ra.site-copy.undo') }}">@csrf<button class="sc-soft">Undo all of this</button></form></div></div>
@elseif(!$host)
<div class="sc-card"><h2>Nothing to compare</h2><p>We can't see an old website for your shop. Either your new website is already live, or your main domain isn't set up yet.</p></div>
@elseif($st === 'reading')
<div class="sc-card" id="sc-read" data-url="{{ route('ra.site-copy.step') }}"><h2>Reading {{ $host }}</h2><p aria-live="polite"><b id="sc-n">{{ $s['opened'] }}</b> pages read, <b id="sc-p">{{ count($s['items']) }}</b> prices found</p><div class="sc-bar"><i></i></div><p class="sc-sub">This can take a few minutes. Please keep this page open. Your old website isn't changed.</p><p id="sc-err" hidden>It stopped. <a href="{{ route('ra.site-copy') }}">Carry on</a></p></div>
<script>(()=>{const b=document.getElementById('sc-read'),$=i=>document.getElementById(i);let bad=0;const go=async()=>{try{const r=await fetch(b.dataset.url,{method:'POST',headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json'}});if(!r.ok)throw 0;const d=await r.json();bad=0;$('sc-n').textContent=d.pages;$('sc-p').textContent=d.prices;if(d.status!=='reading')return location.reload();setTimeout(go,300)}catch(e){if(++bad>3)$('sc-err').hidden=false;else setTimeout(go,4000)}};go()})()</script>
@elseif($st === 'read')
@php $n = count($c['diff']); $odd = collect($c['diff'])->whereNotNull('odd')->count(); @endphp
<p class="sc-lead">We read {{ $host }} and matched its prices with your POS.</p>
<div class="sc-figs"><div><b>{{ $c['same'] }}</b>the same, nothing to do</div><div class="{{ $n ? 'is-on' : '' }}"><b>{{ $n }}</b>different</div><div><b>{{ count($c['only']) }}</b>only on your old website</div></div>
@if(!empty($s['cut']))<p class="sc-note">Your old website is very big, so we stopped before the end. Some prices may be missing.</p>@endif
<form method="post" action="{{ route('ra.site-copy.save') }}" id="sc-form">@csrf<input type="hidden" name="mark" value="{{ $mark }}"><input type="hidden" name="answers" id="sc-answers">
@if($n)<section class="sc-card"><h2>Which prices do you want to keep?</h2><p>Nothing changes until you press Save. You can choose one by one below.</p>
<div class="sc-ask"><label><input type="radio" name="all" value="web"><span><b>My old website's prices</b>Copy them into the POS</span></label><label><input type="radio" name="all" value="pos"><span><b>My POS prices</b>Use them on the new website</span></label></div>
@if($odd)<p class="sc-odd">{{ $odd }} {{ $odd === 1 ? 'price looks' : 'prices look' }} odd. Please choose {{ $odd === 1 ? 'that one' : 'those' }} yourself.</p>@endif
<table class="sc-t"><thead><tr><th>Item</th><th>Old website</th><th>POS</th><th>Difference</th></tr></thead><tbody>
@foreach($c['diff'] as $r)<tr data-id="{{ $r->id }}" @if($r->odd) data-odd class="is-odd" @endif><th scope="row">{{ $r->name }}@if($r->odd)<small>{{ $r->odd }}</small>@endif</th><td data-l="Old website"><label><input type="radio" name="r{{ $loop->index }}" value="web" aria-label="{{ $r->name }}: keep the old website price, {{ $gbp($r->web) }}">{{ $gbp($r->web) }}</label></td><td data-l="POS"><label><input type="radio" name="r{{ $loop->index }}" value="pos" aria-label="{{ $r->name }}: keep the POS price, {{ $gbp($r->pos) }}">{{ $gbp($r->pos) }}</label></td><td data-l="Difference">{{ $gbp(abs($r->web - $r->pos)) }} {{ $r->web > $r->pos ? 'more' : 'less' }} on the old website</td></tr>
@endforeach</tbody></table><p class="sc-sub">Repair prices are the same on your website and at the till, so both change. For products, only the website price changes.</p></section>
@else<section class="sc-card"><h2>{{ $c['same'] ? 'All matching prices are the same' : 'No matching prices' }}</h2><p>{{ $c['same'] ? 'There is nothing to choose.' : 'None of the prices we found match an item in your POS.' }}</p><input type="radio" name="all" value="pos" checked hidden></section>@endif
@if($c['both'])<section class="sc-card"><h2>Same in both, but it looks odd</h2><ul>@foreach($c['both'] as $r)<li><b>{{ $r->name }}, {{ $gbp($r->pos) }}.</b> {{ $r->usual ? 'You usually charge about '.$gbp($r->usual).' for this.' : '' }}</li>@endforeach</ul><p class="sc-sub">We haven't changed these. You can correct them in your price sheet.</p></section>@endif
@if($c['only'])<section class="sc-card"><h2>Only on your old website</h2><p>Tick what you want in your POS.</p><label class="sc-tick sc-all"><input type="checkbox" id="sc-every">Tick all {{ count($c['only']) }}</label><div class="sc-list">@foreach($c['only'] as $r)<label class="sc-tick"><input type="checkbox" data-add="{{ $r->id }}" @if($r->odd) data-odd @endif><span>{{ $r->name }}<small>{{ $r->odd ?: ($r->kind === 'repair' ? 'Repair' : 'Product') }}</small></span><b>{{ $gbp($r->web) }}</b></label>@endforeach</div><p class="sc-sub">New products come in with no stock and stay hidden from your website until you count them.</p></section>@endif
@if($details)<section class="sc-card"><h2>Shop details that differ</h2><p>Tick the ones to copy from your old website.</p>@foreach($details as $k => [$label, $web, $pos])<label class="sc-tick"><input type="checkbox" data-detail="{{ $k }}"><span><b>{{ $label }}</b>Old website: {{ $web }}<small>POS: {{ $pos ?: 'empty' }}</small></span></label>@endforeach</section>@endif
<section class="sc-card"><h2>Set these up yourself</h2><p><b>Delivery.</b> {{ !empty($s['details']['delivery']) ? 'Your old website mentions '.implode(', ', array_keys($s['details']['delivery'])).'.' : "We didn't find any delivery services." }}</p><p><b>Payments.</b> {{ !empty($s['details']['payment']) ? 'Your old website mentions '.implode(', ', array_keys($s['details']['payment'])).'.' : "We didn't find any payment types." }} We never copy payment accounts or passwords, so connect them again.</p><p><b>Stock numbers.</b> A website doesn't show exact stock, so your POS counts stay as they are.</p>
@if($c['unsure'])<p><b>Not matched.</b> {{ $c['unsure'] }} prices could belong to more than one item, or to a model you don't have, so we left them out.</p>@endif
@if($c['sell'])<p><b>Phones you buy.</b> {{ $c['sell'] }} of your old buying prices aren't in your POS. Add them on the Sell page, because each needs a condition.</p>@endif</section>
<div class="sc-save"><p id="sc-left" aria-live="polite"></p><button class="sc-main" id="sc-go" disabled>Save my choices</button></div></form>
<form method="post" action="{{ route('ra.site-copy.read') }}">@csrf<button class="sc-link">Read my old website again</button></form>
<script>(()=>{const f=document.getElementById('sc-form'),$=i=>document.getElementById(i),rows=[...f.querySelectorAll('tr[data-id]')],pick=t=>t.querySelector('input:checked')?.value,all=()=>f.querySelector('[name=all]:checked')?.value;
const show=()=>{const left=rows.filter(t=>!pick(t)).length;rows.forEach(t=>t.querySelectorAll('td label').forEach(l=>l.classList.toggle('is-on',l.firstElementChild.checked)));$('sc-go').disabled=!all()||left>0;$('sc-left').textContent=!all()?'Choose which prices to keep first.':left?left+(left===1?' price':' prices')+' still to choose.':''};
f.querySelectorAll('[name=all]').forEach(r=>r.addEventListener('change',()=>{rows.filter(t=>!('odd' in t.dataset)).forEach(t=>t.querySelector('[value='+r.value+']').checked=true);show()}));rows.forEach(t=>t.addEventListener('change',()=>{if(!all())f.querySelector('[name=all][value=pos]').checked=true;show()}));
$('sc-every')?.addEventListener('change',e=>f.querySelectorAll('[data-add]').forEach(c=>c.checked=e.target.checked&&!('odd' in c.dataset)));
f.addEventListener('submit',()=>{const o={};rows.forEach(t=>o[t.dataset.id]=pick(t));$('sc-answers').value=JSON.stringify({all:all(),rows:o,add:[...f.querySelectorAll('[data-add]:checked')].map(c=>c.dataset.add),details:[...f.querySelectorAll('[data-detail]:checked')].map(c=>c.dataset.detail)});f.querySelectorAll('input[type=radio],input[type=checkbox]').forEach(i=>i.disabled=true);$('sc-go').disabled=true});show()})()</script>
@else
<div class="sc-card"><h2>{{ $st === 'failed' ? "We couldn't read it" : 'Compare your prices first' }}</h2><p>{{ $st === 'failed' ? "$host didn't answer, or it blocks other programs from reading it. You can try again, or carry on with your POS prices." : "We'll read $host, match its prices with your POS and show you where they differ. Then you choose which to keep." }}</p>
<div class="sc-go"><form method="post" action="{{ route('ra.site-copy.read') }}">@csrf<button class="sc-main">{{ $st === 'failed' ? 'Try again' : 'Read my old website' }}</button></form><form method="post" action="{{ route('ra.site-copy.skip') }}">@csrf<button class="sc-soft">Skip, use my POS prices</button></form></div></div>
@endif
</div>
@endsection
