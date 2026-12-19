@extends('ra.layout')
@section('title','Email templates')
@section('topbar','Email Management')
@section('content')
<div class="pagehead"><div><div class="eyebrow">Email Management</div><h1>Templates</h1>
<p class="sub">Ready-made emails for repairs, buyback, sales and suppliers. Preview one, make your own copy to edit, then choose where it is used.</p></div></div>
@include('ra.business_email._hub', ['hub' => 'templates'])
{{-- Owner, 19 Dec call: templates as long cards with the name under each and a Select button; search and a category drop-down on top. --}}
<style>.tpl-bar{display:flex;gap:8px;align-items:end;flex-wrap:wrap;position:sticky;top:0;z-index:5}
.tpl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px}
.tpl-card{display:flex;flex-direction:column;border:1px solid var(--stroke,#d6e0ea);border-radius:14px;background:#fff;overflow:hidden}
.tpl-card:hover{border-color:#12568d;box-shadow:0 6px 18px #182f4818}
.tpl-paper{height:260px;margin:12px 12px 0;border:1px solid #eef2f6;border-radius:10px;background:#fff;overflow:hidden;position:relative}
.tpl-paper iframe{position:absolute;left:0;top:0;width:640px;height:960px;border:0;transform-origin:0 0;transform:scale(.36);pointer-events:none;background:#fff}
.tpl-paper:after{content:"";position:absolute;left:0;right:0;bottom:0;height:36px;background:linear-gradient(transparent,#fff)}
.tpl-body{padding:10px 12px 12px;display:flex;flex-direction:column;gap:6px;flex:1}.tpl-name{font-weight:700;color:#102641}
.tpl-meta{font-size:12px;color:#4c5e6b}.tpl-actions{display:flex;gap:6px;flex-wrap:wrap;margin-top:auto;align-items:center}</style>
<form method="get" class="card tpl-bar" data-template-search>
<div style="flex:1;min-width:200px"><label for="q">Search templates</label><input id="q" name="q" type="search" maxlength="100" value="{{ $q }}" placeholder="For example collection or supplier" autocomplete="off"></div>
<div><label for="category">Category</label><select id="category" name="category" onchange="this.form.submit()"><option value="">All templates</option>
@foreach(\App\Services\BusinessEmail\EmailTemplateCatalogue::CATEGORIES as $k => $label)<option value="{{ $k }}" @selected($category===$k)>{{ $label }}</option>@endforeach</select></div>
<button class="btn" type="submit">Search</button>@if($q !== '' || $category !== '')<a class="btn light" href="{{ route('ra.email.templates') }}">Clear</a>@endif</form>
<p class="tiny" data-template-count aria-live="polite">{{ count($list) }} {{ count($list) === 1 ? 'template' : 'templates' }}</p>
<div class="tpl-grid" data-template-cards>
@foreach($list as $t)
@php($used = array_keys($defaults, $t['ref'], true))
<article class="tpl-card" data-template-card data-search="{{ mb_strtolower($t['name'].' '.$t['subject'].' '.(\App\Services\BusinessEmail\EmailTemplateCatalogue::CATEGORIES[$t['category']] ?? $t['category'])) }}">
{{-- Owner, 19 Dec call: show the real HTML design (colours and layout), not plain text. Sandboxed, nothing in it can run. --}}
<div class="tpl-paper" data-template-frame aria-hidden="true"><iframe title="" tabindex="-1" sandbox loading="lazy" src="{{ route('ra.email.templates.frame',['ref'=>$t['ref']]) }}"></iframe></div>
<div class="tpl-body"><div class="tpl-name">{{ $t['name'] }}</div>
<div class="tpl-meta" title="Subject">{{ $t['subject'] ?: '(you write the subject)' }}</div>
<div class="tpl-meta">{{ \App\Services\BusinessEmail\EmailTemplateCatalogue::CATEGORIES[$t['category']] ?? $t['category'] }} · {{ $t['source']==='shop' ? 'Your copy' : 'Standard' }}</div>
@if($used)<div class="tpl-meta"><span class="pill active">Default for: {{ implode(', ', $used) }}</span></div>@endif
<div class="tpl-actions"><a class="btn small" href="{{ route('ra.email.templates.preview',['ref'=>$t['ref']]) }}">Select</a>
@if($t['source']==='shop')<a class="btn light small" href="{{ route('ra.email.templates.edit', substr($t['ref'],5)) }}">Edit</a>@endif
<form method="post" action="{{ route('ra.email.templates.copy') }}" style="display:inline">@csrf<input type="hidden" name="ref" value="{{ $t['ref'] }}"><button class="btn light small" type="submit">Make a copy</button></form></div></div>
</article>
@endforeach
</div>
<div class="card" data-template-empty @if(count($list)) hidden @endif><div class="empty"><b>No templates match</b>Try another word or choose All templates.</div></div>
<script>
(function(){function fit(){[].forEach.call(document.querySelectorAll('[data-template-frame]'),function(w){var f=w.firstElementChild;if(f&&w.clientWidth)f.style.transform='scale('+(w.clientWidth/640)+')';});}
fit();window.addEventListener('resize',fit);})();
(function(){var f=document.querySelector('[data-template-search]');if(!f)return;var q=f.querySelector('#q'),cards=[].slice.call(document.querySelectorAll('[data-template-card]')),
count=document.querySelector('[data-template-count]'),empty=document.querySelector('[data-template-empty]');
q.addEventListener('input',function(){var v=q.value.trim().toLowerCase(),n=0;cards.forEach(function(c){var on=!v||c.getAttribute('data-search').indexOf(v)>-1;c.hidden=!on;if(on)n++;});
count.textContent=n+(n===1?' template':' templates');empty.hidden=n>0;});})();
</script>
@endsection
