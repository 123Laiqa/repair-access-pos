@extends('ra.layout')
@section('title','Email')
@section('topbar','My emails')
@section('content')
<style>.me{max-width:820px;display:grid;grid-template-columns:minmax(0,1fr);gap:16px}.me>*{margin:0}.me .btn{min-height:44px}.me .words{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.55}.me textarea{width:100%;min-height:190px}.me label{display:grid;gap:6px;font-weight:700}.me .acts{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px}.me h1{overflow-wrap:anywhere}</style>
<div class="me">
<a href="{{ route('ra.my_email') }}">Back to my emails</a>
@if($errors->any())<p role="alert" class="notice">{{ $errors->first() }}</p>@endif
<div><h1>{{ $m->subject }}</h1><p class="sub">{{ $m->from_name }}, {{ $m->from_email }}<br>{{ \Carbon\Carbon::parse($m->came_at, 'UTC')->tz('Europe/London')->format('l j F, g:i A') }}</p></div>
@if($m->matters === 'Could be a trick')<p class="notice" role="note"><b>This could be a trick.</b> Don't give out passwords, codes or card details.</p>@endif
<section class="card"><div class="words">{{ $m->body }}</div></section>
<section class="card">@if($m->sent_at)<h2>Your reply</h2><div class="words">{{ $m->reply }}</div>
<p class="tiny">This is a made-up email, so nothing left the POS.</p>
@else<form method="POST" action="{{ route('ra.my_email.send', $m->id) }}">@csrf
<label>Your reply<textarea name="reply" required maxlength="5000">{{ old('reply', $m->reply) }}</textarea></label>
<div class="acts"><button class="btn">Send</button><button class="btn light" formaction="{{ route('ra.my_email.draft', $m->id) }}">Save draft</button></div>
<p class="tiny" style="margin-bottom:0">Ask Eva to write it, or type it yourself. This is a made-up email, so Send goes nowhere.</p></form>@endif</section>
</div>
@endsection
