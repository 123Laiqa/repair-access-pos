@extends('ra.layout')
@section('title', $l->title)
@section('topbar', 'Academy')
@section('content')
<div class="pagehead"><div><p style="margin:0"><a href="{{ route('ra.academy') }}">All lessons</a></p><h1>{{ $l->title }}</h1></div></div>
<div class="card"><div style="max-width:66ch;font-size:16px;line-height:1.65">@foreach(preg_split('/\n{2,}/', $l->body) as $p)<p>{!! nl2br(e($p)) !!}</p>@endforeach
@if($town)<p><b>Your shop:</b> we have {{ $town }} as your town. If that is wrong, change it in your branch details.</p>@endif</div>
<div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:20px">@if(!$done)<form method="POST" action="{{ route('ra.academy.done', $l->id) }}" style="margin:0">@csrf<button class="btn">I've finished this</button></form>@else<span style="align-self:center">You have finished this lesson.</span>@endif
@if($next)<a class="btn light" href="{{ route('ra.academy.lesson', $next->id) }}">Next: {{ $next->title }}</a>@endif</div></div>
@if($l->ra_shop_id)<div class="card"><details @if($errors->any()) open @endif><summary style="cursor:pointer;font-weight:600">Change this lesson</summary>@include('ra.grow._lesson_form', ['action' => route('ra.academy.save'), 'topics' => \App\Services\Grow\Academy::TOPICS, 'pick' => 'shop'])
<form method="POST" action="{{ route('ra.academy.delete', $l->id) }}" style="margin-top:14px" onsubmit="return confirm('Delete this lesson for good?')">@csrf @method('DELETE')<button class="btn light">Delete this lesson</button></form></details></div>@endif
@endsection
