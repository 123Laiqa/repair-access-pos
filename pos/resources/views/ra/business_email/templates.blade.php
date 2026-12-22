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
.tpl-meta{font-size:12px;color:#4c5e6b}.tpl-actions{display:flex;gap:6px;flex-wrap:wrap;margin-top:auto;align-items:center}
.tpl-design{display:flex;gap:8px;align-items:end;flex-wrap:wrap}.tpl-design form{display:flex;gap:8px;align-items:end;flex-wrap:wrap;margin:0}
.tpl-view{position:fixed;inset:0;z-index:1000;background:#0f1a2acc;display:flex;flex-direction:column}
.tpl-view[hidden]{display:none}
.tpl-view-bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:10px 14px;background:#fff;border-bottom:1px solid #d6e0ea}
.tpl-view-bar b{flex:1;min-width:160px;color:#102641}
.tpl-view-stage{flex:1;overflow:auto;display:flex;justify-content:center;padding:18px}
.tpl-view-sheet{margin:0 auto}
.tpl-view-sheet iframe{display:block;width:640px;height:1400px;border:0;border-radius:10px;background:#fff;box-shadow:0 10px 30px #0006}
.tpl-view.phone .tpl-view-sheet iframe{width:375px}</style>
<form method="get" class="card tpl-bar" data-template-search>
<div style="flex:1;min-width:200px"><label for="q">Search templates</label><input id="q" name="q" type="search" maxlength="100" value="{{ $q }}" placeholder="For example collection or supplier" autocomplete="off"></div>
<div><label for="category">Category</label><select id="category" name="category" onchange="this.form.submit()"><option value="">All templates</option>
@foreach(\App\Services\BusinessEmail\EmailTemplateCatalogue::CATEGORIES as $k => $label)<option value="{{ $k }}" @selected($category===$k)>{{ $label }}</option>@endforeach</select></div>
<button class="btn" type="submit">Search</button>@if($q !== '' || $category !== '')<a class="btn light" href="{{ route('ra.email.templates') }}">Clear</a>@endif</form>
@if($designsOn)
{{-- Owner, 21 Dec call: the templates must use the four designs (Classic, Modern, Minimal, Bold). Behind RA_EMAIL_TEMPLATE_DESIGNS. --}}
<div class="card tpl-design" data-template-design>
<form method="get" action="{{ route('ra.email.templates') }}">
@if($q !== '')<input type="hidden" name="q" value="{{ $q }}">@endif
@if($category !== '')<input type="hidden" name="category" value="{{ $category }}">@endif
<div><label for="tpl-design">Design</label><select id="tpl-design" name="design" onchange="this.form.submit()">
@foreach($designs as $dk => $dn)<option value="{{ $dk }}" @selected($design===$dk)>{{ $dn }}@if($savedDesign===$dk) (in use)@endif</option>@endforeach</select></div>
<noscript><button class="btn light" type="submit">Show</button></noscript></form>
@if($design !== $savedDesign)
<form method="post" action="{{ route('ra.email.templates.design') }}">@csrf<input type="hidden" name="design" value="{{ $design }}">
<input type="hidden" name="q" value="{{ $q }}"><input type="hidden" name="category" value="{{ $category }}">
<button class="btn" type="submit">Use {{ $designs[$design] }} for my templates</button></form>
<span class="tiny">You're looking at {{ $designs[$design] }}. Your emails still use {{ $designs[$savedDesign] }} until you choose this one.</span>
@else
<span class="tiny">All your templates use this design, with your logo, brand colour and contact details.</span>
@endif
</div>
@endif
<p class="tiny" data-template-count aria-live="polite">{{ count($list) }} {{ count($list) === 1 ? 'template' : 'templates' }}</p>
<div class="tpl-grid" data-template-cards>
@foreach($list as $t)
@php($used = array_keys($defaults, $t['ref'], true))
<article class="tpl-card" data-template-card data-search="{{ mb_strtolower($t['name'].' '.$t['subject'].' '.(\App\Services\BusinessEmail\EmailTemplateCatalogue::CATEGORIES[$t['category']] ?? $t['category'])) }}">
{{-- Owner, 19 Dec call: show the real HTML design (colours and layout), not plain text. Sandboxed, nothing in it can run. --}}
<div class="tpl-paper" data-template-frame aria-hidden="true"><iframe title="" tabindex="-1" sandbox loading="lazy" src="{{ route('ra.email.templates.frame', array_filter(['ref'=>$t['ref'], 'design'=>$designsOn ? $design : null])) }}"></iframe></div>
<div class="tpl-body"><div class="tpl-name">{{ $t['name'] }}</div>
<div class="tpl-meta" title="Subject">{{ $t['subject'] ?: '(you write the subject)' }}</div>
<div class="tpl-meta">{{ \App\Services\BusinessEmail\EmailTemplateCatalogue::CATEGORIES[$t['category']] ?? $t['category'] }} · {{ $t['source']==='shop' ? 'Your copy' : 'Standard' }}</div>
@if($used)<div class="tpl-meta"><span class="pill active">Default for: {{ implode(', ', $used) }}</span></div>@endif
<div class="tpl-actions">@if($designsOn)<button class="btn light small" type="button" data-template-view="{{ route('ra.email.templates.frame', ['ref'=>$t['ref'], 'design'=>$design]) }}" data-template-name="{{ $t['name'] }}">View</button>@endif
<a class="btn small" href="{{ route('ra.email.templates.preview', array_filter(['ref'=>$t['ref'], 'design'=>$designsOn ? $design : null])) }}">Select</a>
@if($t['source']==='shop')<a class="btn light small" href="{{ route('ra.email.templates.edit', substr($t['ref'],5)) }}">Edit</a>@endif
<form method="post" action="{{ route('ra.email.templates.copy') }}" style="display:inline">@csrf<input type="hidden" name="ref" value="{{ $t['ref'] }}"><button class="btn light small" type="submit">Make a copy</button></form></div></div>
</article>
@endforeach
</div>
@if($designsOn)
{{-- Owner, 21 Dec call: open a template full page, with zoom, before choosing it. --}}
<div class="tpl-view" data-template-viewer hidden role="dialog" aria-modal="true" aria-labelledby="tpl-view-title">
<div class="tpl-view-bar"><b id="tpl-view-title" data-view-title></b>
<button class="btn light small" type="button" data-view-zoom="-1" aria-label="Zoom out">&minus;</button>
<span class="tiny" data-view-level aria-live="polite">100%</span>
<button class="btn light small" type="button" data-view-zoom="1" aria-label="Zoom in">+</button>
<button class="btn light small" type="button" data-view-device aria-pressed="false">Phone view</button>
<a class="btn light small" data-view-open target="_blank" rel="noopener" href="#">Open in new tab</a>
<a class="btn small" data-view-select href="#">Select</a>
<button class="btn light small" type="button" data-view-close>Close</button></div>
<div class="tpl-view-stage"><div class="tpl-view-sheet" data-view-sheet><iframe title="Full email preview" sandbox data-view-frame></iframe></div></div>
</div>
@endif
<div class="card" data-template-empty @if(count($list)) hidden @endif><div class="empty"><b>No templates match</b>Try another word or choose All templates.</div></div>
<script>
(function(){function fit(){[].forEach.call(document.querySelectorAll('[data-template-frame]'),function(w){var f=w.firstElementChild;if(f&&w.clientWidth)f.style.transform='scale('+(w.clientWidth/640)+')';});}
fit();window.addEventListener('resize',fit);})();
(function(){var f=document.querySelector('[data-template-search]');if(!f)return;var q=f.querySelector('#q'),cards=[].slice.call(document.querySelectorAll('[data-template-card]')),
count=document.querySelector('[data-template-count]'),empty=document.querySelector('[data-template-empty]');
q.addEventListener('input',function(){var v=q.value.trim().toLowerCase(),n=0;cards.forEach(function(c){var on=!v||c.getAttribute('data-search').indexOf(v)>-1;c.hidden=!on;if(on)n++;});
count.textContent=n+(n===1?' template':' templates');empty.hidden=n>0;});})();
@if($designsOn)
(function(){var v=document.querySelector('[data-template-viewer]');if(!v)return;
var frame=v.querySelector('[data-view-frame]'),sheet=v.querySelector('[data-view-sheet]'),level=v.querySelector('[data-view-level]'),
title=v.querySelector('[data-view-title]'),open=v.querySelector('[data-view-open]'),sel=v.querySelector('[data-view-select]'),
dev=v.querySelector('[data-view-device]'),steps=[0.5,0.75,1,1.25,1.5],z=2,last=null;
function zoom(){sheet.style.zoom=steps[z];level.textContent=Math.round(steps[z]*100)+'%';}
function close(){v.hidden=true;frame.removeAttribute('src');document.body.style.overflow='';if(last)last.focus();}
[].forEach.call(document.querySelectorAll('[data-template-view]'),function(b){b.addEventListener('click',function(){
last=b;var src=b.getAttribute('data-template-view');frame.src=src;open.href=src;title.textContent=b.getAttribute('data-template-name');
var s=b.closest('[data-template-card]').querySelector('a.btn.small:not(.light)');sel.href=s?s.href:'#';
z=window.innerWidth<700?1:2;zoom();v.hidden=false;document.body.style.overflow='hidden';v.querySelector('[data-view-close]').focus();});});
[].forEach.call(v.querySelectorAll('[data-view-zoom]'),function(b){b.addEventListener('click',function(){z=Math.max(0,Math.min(steps.length-1,z+parseInt(b.getAttribute('data-view-zoom'),10)));zoom();});});
dev.addEventListener('click',function(){var on=v.classList.toggle('phone');dev.setAttribute('aria-pressed',on?'true':'false');dev.textContent=on?'Desktop view':'Phone view';});
v.querySelector('[data-view-close]').addEventListener('click',close);
v.addEventListener('click',function(e){if(e.target===v||e.target.classList.contains('tpl-view-stage'))close();});
document.addEventListener('keydown',function(e){if(e.key==='Escape'&&!v.hidden)close();});})();
@endif
</script>
@endsection
