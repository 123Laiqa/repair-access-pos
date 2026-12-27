@extends('ra.layout')
@section('title', 'SEO work done for you')
@section('topbar', 'SEO work done for you')
@section('content')
<div class="pagehead"><div><h1>SEO work done for you</h1><p class="sub">{{ $level }}. We check your website each night, fix what we can and tell you what needs you.</p></div></div>
@include('ra.seo.nav', ['active' => 'work'])
<div class="card"><h2>What needs you</h2>@if(!$w->ran_at)<p>The first check runs tonight.</p>@else<p class="muted">Checked {{ \Illuminate\Support\Carbon::parse($w->ran_at)->timezone('Europe/London')->format('j M, H:i') }}</p>
@forelse($needs as [$say, $to])<p style="border-top:1px solid #dce8f4;margin:0;padding:12px 0;display:flex;gap:16px;justify-content:space-between;align-items:center"><span style="overflow-wrap:anywhere;min-width:0">{{ $say }}</span><a href="{{ route($to) }}" aria-label="Open: {{ $say }}">Open</a></p>@empty<p>Nothing. Everything we check is in order.</p>@endforelse @endif</div>
<div class="card"><h2>What we did</h2>
@forelse($log as $x)<div style="border-top:1px solid #dce8f4;padding:12px 0;display:flex;gap:16px;justify-content:space-between;align-items:center"><span style="overflow-wrap:anywhere;min-width:0">{{ $x->what }}<br><small class="muted">{{ \Illuminate\Support\Carbon::parse($x->created_at)->timezone('Europe/London')->format('j M Y') }}</small></span>
@if($x->kind === 'page')@if($x->undone)<small class="muted">Put back</small>@else<form method="POST" action="{{ route('ra.seo.work.undo', $x->id) }}" style="margin:0">@csrf<button class="btn light small">Undo</button></form>@endif @elseif($x->kind === 'post')<a href="{{ route('ra.seo.posts') }}">See the post</a>@endif</div>
@empty<p>Nothing yet.</p>@endforelse</div>
@if($plus)<p class="muted">Google posts wait for you. Nothing is posted until you approve it.</p>@endif
@endsection
